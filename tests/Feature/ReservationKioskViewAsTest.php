<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookUsage;
use App\Models\Faculty;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Reservation settings, kiosk return ownership, and View As safety.
 * Runs on the in-memory SQLite database from phpunit.xml, never on library_db.
 */
class ReservationKioskViewAsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-9';

    private const TEST_ACCOUNT_EMAIL = 'pupsjlibrisnexus@gmail.com';

    // ─── Helpers ──────────────────────────────────────────────────────────

    private function makeStudent(array $overrides = []): Student
    {
        static $n = 0;
        $n++;

        return Student::create(array_merge([
            'student_number' => "2025-0000{$n}-SJ-0",
            'first_name'     => 'Test',
            'last_name'      => "Student{$n}",
            'program'        => 'BSIT',
            'year_level'     => '1',
            'email'          => "rk-student{$n}@example.com",
            'password'       => Hash::make(self::PASSWORD),
            'status'         => 'approved',
        ], $overrides));
    }

    private function makeAdmin(): User
    {
        return User::forceCreate([
            'name'     => 'Admin',
            'email'    => 'admin@example.com',
            'password' => Hash::make(self::PASSWORD),
            'role'     => 'admin',
        ]);
    }

    private function makeBook(string $barcode): Book
    {
        $attributes = ['title' => "Book {$barcode}", 'author' => 'Author', 'barcode' => $barcode, 'copies' => 0, 'status' => 'borrowed'];
        if (Schema::hasColumn('books', 'location')) {
            $attributes['location'] = 'Shelf A';
        }

        return Book::forceCreate($attributes);
    }

    private function lend(Book $book, Student $student): BookUsage
    {
        return BookUsage::create([
            'student_id' => $student->id,
            'book_id'    => $book->id,
            'status'     => 'active',
            'time_in'    => now(),
        ]);
    }

    private function asKioskPatron(Student $student): static
    {
        config(['kiosk.allowed_ips' => ['127.0.0.1']]);

        return $this->withSession([
            'kiosk_authenticated' => true,
            'kiosk_user_id'       => $student->id,
            'kiosk_guard'         => 'student',
            'kiosk_last_activity' => now()->timestamp,
        ]);
    }

    private function reservation(Student $student, Book $book, array $overrides = []): Reservation
    {
        return Reservation::create(array_merge([
            'book_id'     => $book->id,
            'student_id'  => $student->id,
            'status'      => 'pending',
            'position'    => 1,
            'reserved_at' => now(),
            'expires_at'  => now()->addMinutes(5),
        ], $overrides));
    }

    // ─── 1. Reservation settings ──────────────────────────────────────────

    public function test_admin_can_save_reservation_settings_without_touching_other_switches(): void
    {
        Setting::setValue('book_requests_enabled', '1');
        $admin = $this->makeAdmin();

        // Same fields the Transactions → Configuration tab posts (it has no requisitions switch).
        $this->actingAs($admin, 'web')
            ->post(route('admin.settings.update'), [
                'reservations_enabled'       => '0',
                'reservation_expiry_minutes' => 15,
                'student_take_home_allowed'  => '1',
                'overdue_fines_enabled'      => '0',
            ])->assertRedirect();

        $this->assertSame('0', Setting::getValue('reservations_enabled'));
        $this->assertSame('15', (string) Setting::getValue('reservation_expiry_minutes'));
        $this->assertSame('1', Setting::getValue('book_requests_enabled'), 'saving one form must not switch off a toggle it does not show');

        $this->actingAs($admin, 'web')
            ->post(route('admin.settings.update'), ['reservation_expiry_minutes' => 0])
            ->assertSessionHasErrors('reservation_expiry_minutes');
    }

    public function test_config_page_shows_the_reservation_fields(): void
    {
        $this->actingAs($this->makeAdmin(), 'web')
            ->get(route('admin.operations.index', ['tab' => 'config']))
            ->assertOk()
            ->assertSee('Enable Reservations')
            ->assertSee('name="reservation_expiry_minutes"', false);
    }

    public function test_new_reservations_use_the_configured_expiry(): void
    {
        Setting::setValue('reservation_expiry_minutes', '15');
        $student = $this->makeStudent();
        $book = $this->makeBook('RES-1');

        $this->actingAs($student, 'student')
            ->post(route('student.reservations.store'), ['book_id' => $book->id])
            ->assertSessionHas('success', 'Reservation placed! You have 15 minutes to arrive and pick up the book.');

        $reservation = Reservation::sole();
        $this->assertEqualsWithDelta(15, $reservation->reserved_at->diffInMinutes($reservation->expires_at), 0.1);
    }

    public function test_reservations_are_refused_when_turned_off(): void
    {
        Setting::setValue('reservations_enabled', '0');
        $student = $this->makeStudent();
        $book = $this->makeBook('RES-2');

        $this->actingAs($student, 'student')
            ->post(route('student.reservations.store'), ['book_id' => $book->id])
            ->assertSessionHas('error');

        $this->assertSame(0, Reservation::count());
    }

    public function test_cron_expires_reservations_by_the_current_setting(): void
    {
        Setting::setValue('reservation_expiry_minutes', '5');
        $student = $this->makeStudent();

        $fresh   = $this->reservation($student, $this->makeBook('RES-3'));
        $stale   = $this->reservation($student, $this->makeBook('RES-4'), ['reserved_at' => now()->subMinutes(6), 'expires_at' => now()->addMinutes(54)]);
        $overdue = $this->reservation($student, $this->makeBook('RES-5'), ['status' => 'ready', 'expires_at' => now()->subMinute()]);

        Artisan::call('reservations:expire');

        $this->assertSame('pending', $fresh->fresh()->status);
        $this->assertSame('expired', $stale->fresh()->status, 'a shortened expiry time applies to existing holds');
        $this->assertSame('expired', $overdue->fresh()->status, 'ready reservations expire at their deadline');
    }

    public function test_cron_releases_every_open_reservation_when_turned_off(): void
    {
        $student = $this->makeStudent();
        $pending = $this->reservation($student, $this->makeBook('RES-6'));
        $ready   = $this->reservation($student, $this->makeBook('RES-7'), ['status' => 'ready', 'expires_at' => now()->addDay()]);

        Setting::setValue('reservations_enabled', '0');
        Artisan::call('reservations:expire');

        $this->assertSame('expired', $pending->fresh()->status);
        $this->assertSame('expired', $ready->fresh()->status);
    }

    // ─── 2. Kiosk returns: signed-in patron, own loans only ──────────────

    public function test_kiosk_return_page_requires_sign_in_and_comes_back_after_it(): void
    {
        config(['kiosk.allowed_ips' => ['127.0.0.1']]);
        $student = $this->makeStudent();
        $book = $this->makeBook('RET-1');
        $loan = $this->lend($book, $student);

        $this->get('/kiosk/return-public')->assertRedirect(route('kiosk.sign-in'));
        $this->post('/kiosk/return-public', ['book_id' => 'RET-1'])->assertRedirect(route('kiosk.sign-in'));
        $this->assertSame('active', $loan->fresh()->status, 'no return without a signed-in patron');

        $this->post('/kiosk/login', ['identifier' => $student->student_number, 'password' => self::PASSWORD])
            ->assertRedirect('/kiosk/return-public');
    }

    public function test_patron_cannot_return_someone_elses_book(): void
    {
        $borrower = $this->makeStudent();
        $other = $this->makeStudent();
        $book = $this->makeBook('RET-2');
        $loan = $this->lend($book, $borrower);

        $this->asKioskPatron($other)
            ->post('/kiosk/return-public', ['book_id' => 'RET-2'])
            ->assertSessionHas('kiosk_error', 'This book is not currently borrowed by you.');
        $this->assertSame('active', $loan->fresh()->status);

        $this->asKioskPatron($other)
            ->post('/kiosk/return', ['book_id' => 'RET-2'])
            ->assertSessionHas('kiosk_error', 'This book is not currently borrowed by you.');
        $this->assertSame('active', $loan->fresh()->status);

        $this->asKioskPatron($other)
            ->getJson('/kiosk/return-lookup?book_id=RET-2')
            ->assertJson(['found' => false, 'message' => 'This book is not currently borrowed by you.'])
            ->assertDontSee($borrower->last_name);
    }

    public function test_patron_can_return_their_own_book_by_barcode(): void
    {
        $borrower = $this->makeStudent();
        $book = $this->makeBook('RET-3');
        $loan = $this->lend($book, $borrower);

        $this->asKioskPatron($borrower)
            ->post('/kiosk/return-public', ['book_id' => 'RET-3'])
            ->assertSessionHas('kiosk_success');

        $this->assertSame('completed', $loan->fresh()->status);
        $this->assertSame(1, $book->fresh()->copies);
    }

    public function test_returned_book_is_held_for_the_next_reserver_for_the_configured_minutes(): void
    {
        Mail::fake();
        Setting::setValue('reservation_expiry_minutes', '15');
        $borrower = $this->makeStudent();
        $waiting = $this->makeStudent();
        $book = $this->makeBook('RET-4');
        $this->lend($book, $borrower);
        $reservation = $this->reservation($waiting, $book);

        $this->asKioskPatron($borrower)
            ->post('/kiosk/return-public', ['book_id' => 'RET-4'])
            ->assertSessionHas('kiosk_success');

        $reservation->refresh();
        $this->assertSame('ready', $reservation->status);
        $this->assertEqualsWithDelta(15, now()->diffInMinutes($reservation->expires_at), 0.1);

        Mail::assertSent(\App\Mail\ReservationReadyMail::class, function ($mail) use ($waiting) {
            return $mail->hasTo($waiting->email) && str_contains($mail->render(), 'It is held for you until');
        });
    }

    // ─── 3. View As ───────────────────────────────────────────────────────

    public function test_view_as_404s_without_the_test_account_and_never_uses_a_real_patron(): void
    {
        $realStudent = $this->makeStudent();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'web')->get(route('admin.impersonate.test'))->assertNotFound();
        $this->actingAs($admin, 'web')->get(route('admin.impersonate.faculty'))->assertNotFound();

        $this->assertGuest('student');
        $this->assertGuest('faculty');
        $this->assertSame(0, ActivityLog::where('action', 'like', 'auth_view_as_%')->count());
        $this->assertNotNull($realStudent->fresh());
    }

    public function test_view_as_signs_into_the_test_account_and_writes_an_audit_entry(): void
    {
        $testStudent = $this->makeStudent(['email' => self::TEST_ACCOUNT_EMAIL]);
        $testFaculty = Faculty::create([
            'employee_id' => 'PUPSJ-ADMIN-F',
            'first_name'  => 'PUPSJ',
            'last_name'   => 'Libris (Test Faculty)',
            'department'  => 'Library Services',
            'email'       => self::TEST_ACCOUNT_EMAIL,
            'password'    => Hash::make(self::PASSWORD),
            'status'      => 'approved',
        ]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'web')->get(route('admin.impersonate.test'))->assertRedirect('/student/dashboard');
        $this->assertAuthenticatedAs($testStudent, 'student');

        $this->actingAs($admin, 'web')->get(route('admin.impersonate.faculty'))->assertRedirect('/faculty/dashboard');
        $this->assertAuthenticatedAs($testFaculty, 'faculty');

        $student = ActivityLog::where('action', 'auth_view_as_student')->sole();
        $this->assertSame('admin', $student->performed_by_type);
        $this->assertSame($admin->id, (int) $student->performed_by_id);
        $this->assertSame($testStudent->id, $student->metadata['target_id']);
        $this->assertSame('auth', $student->metadata['module']);

        $this->assertSame(1, ActivityLog::where('action', 'auth_view_as_faculty')->count());

        // "Return to Admin" signs the test account out and is logged too.
        $this->post(route('admin.impersonate.stop'))->assertRedirect('/dashboard');
        $this->assertGuest('student');
        $this->assertGuest('faculty');
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertSame(1, ActivityLog::where('action', 'auth_view_as_ended')->count());
    }
}
