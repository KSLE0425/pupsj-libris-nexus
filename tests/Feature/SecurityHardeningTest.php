<?php

namespace Tests\Feature;

use App\Http\Controllers\KioskOnlyController;
use App\Models\Book;
use App\Models\BookUsage;
use App\Models\LibraryDamageReport;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Regression tests for the security audit fixes.
 * Runs on the in-memory SQLite database from phpunit.xml, never on library_db.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-9';

    // ─── Helpers ──────────────────────────────────────────────────────────

    private function makeStudent(array $overrides = []): Student
    {
        static $n = 0;
        $n++;

        return Student::create(array_merge([
            'student_number' => "2024-0000{$n}-SJ-0",
            'first_name'     => 'Test',
            'last_name'      => "Student{$n}",
            'program'        => 'BSIT',
            'year_level'     => '1',
            'email'          => "student{$n}@example.com",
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

    /**
     * Simulates switching to another browser: no cookies, no cached login,
     * and only the session with the given ID (if any).
     */
    private function asDevice(?string $sessionId): static
    {
        Auth::forgetGuards();
        $this->app['session.store']->flush();
        $this->defaultCookies = [];
        $this->withCredentials(); // getJson() only sends cookies when this is on

        if ($sessionId) {
            $this->withCookie(config('session.cookie'), $sessionId);
        }

        return $this;
    }

    private function makeBook(string $barcode): Book
    {
        $attributes = ['title' => 'Book', 'author' => 'Author', 'barcode' => $barcode, 'copies' => 1, 'status' => 'available'];
        if (\Illuminate\Support\Facades\Schema::hasColumn('books', 'location')) {
            $attributes['location'] = 'Shelf A';
        }

        return Book::forceCreate($attributes);
    }

    private function sessionIdFrom($response): string
    {
        return $response->getCookie(config('session.cookie'))->getValue();
    }

    // ─── 1. Single active session (logoutOtherDevices) ────────────────────

    public function test_student_login_on_a_second_device_signs_out_the_first(): void
    {
        $student = $this->makeStudent();
        $credentials = ['student_number' => $student->student_number, 'password' => self::PASSWORD];

        $deviceA = $this->asDevice(null)->post('/student/login', $credentials);
        $deviceA->assertRedirect(route('student.dashboard'));
        $sessionA = $this->sessionIdFrom($deviceA);

        $this->asDevice($sessionA)->getJson('/student/active-borrow')->assertOk();

        $deviceB = $this->asDevice(null)->post('/student/login', $credentials);
        $deviceB->assertRedirect(route('student.dashboard'));
        $sessionB = $this->sessionIdFrom($deviceB);

        // Device A is now signed out, with an explanation...
        $this->asDevice($sessionA)->get('/student/active-borrow')
            ->assertRedirect(route('student.login'))
            ->assertSessionHasErrors('session');

        // ...while device B stays signed in.
        $this->asDevice($sessionB)->getJson('/student/active-borrow')->assertOk();

        // The password itself still works (it was only rehashed).
        $this->assertTrue(Hash::check(self::PASSWORD, $student->fresh()->password));
    }

    public function test_admin_login_on_a_second_device_signs_out_the_first(): void
    {
        $admin = $this->makeAdmin();
        $credentials = ['email' => $admin->email, 'password' => self::PASSWORD];

        $sessionA = $this->sessionIdFrom($this->asDevice(null)->post('/admin/login', $credentials));
        $this->asDevice($sessionA)->getJson('/admin/report-presets')->assertOk();

        $sessionB = $this->sessionIdFrom($this->asDevice(null)->post('/admin/login', $credentials));

        $this->asDevice($sessionA)->get('/admin/report-presets')->assertRedirect(route('admin.login'));
        $this->asDevice($sessionB)->getJson('/admin/report-presets')->assertOk();
    }

    public function test_faculty_login_on_a_second_device_signs_out_the_first(): void
    {
        $faculty = \App\Models\Faculty::create([
            'employee_id' => 'EMP-001',
            'first_name'  => 'Test',
            'last_name'   => 'Faculty',
            'email'       => 'faculty@example.com',
            'password'    => Hash::make(self::PASSWORD),
            'status'      => 'approved',
        ]);
        $credentials = ['employee_id' => 'EMP-001', 'password' => self::PASSWORD];

        $sessionA = $this->sessionIdFrom($this->asDevice(null)->post('/faculty/login', $credentials));
        $this->asDevice($sessionA)->getJson('/faculty/active-borrows')->assertOk();

        $sessionB = $this->sessionIdFrom($this->asDevice(null)->post('/faculty/login', $credentials));

        $this->asDevice($sessionA)->get('/faculty/active-borrows')->assertRedirect(route('faculty.login'));
        $this->asDevice($sessionB)->getJson('/faculty/active-borrows')->assertOk();
        $this->assertTrue(Hash::check(self::PASSWORD, $faculty->fresh()->password));
    }

    public function test_login_regenerates_the_session_id(): void
    {
        $student = $this->makeStudent();

        $before = $this->sessionIdFrom($this->asDevice(null)->get('/student/login'));
        $after  = $this->sessionIdFrom($this->asDevice($before)->post('/student/login', [
            'student_number' => $student->student_number,
            'password'       => self::PASSWORD,
        ]));

        $this->assertNotSame($before, $after);
    }

    public function test_repeated_failed_logins_are_throttled(): void
    {
        $student = $this->makeStudent();

        foreach (range(1, 5) as $_) {
            $this->post('/student/login', ['student_number' => $student->student_number, 'password' => 'wrong'])
                ->assertSessionHasErrors('student_number');
        }

        $this->post('/student/login', ['student_number' => $student->student_number, 'password' => 'wrong'])
            ->assertSessionHasErrors('throttle');
    }

    // ─── 2. API lock-down ────────────────────────────────────────────────

    public function test_api_routes_require_a_token(): void
    {
        $student = $this->makeStudent();

        $this->getJson('/api/students')->assertUnauthorized();
        $this->getJson("/api/students/{$student->id}")->assertUnauthorized();
        $this->deleteJson("/api/students/{$student->id}")->assertUnauthorized();
        $this->postJson('/api/students', [])->assertUnauthorized();
        $this->postJson('/api/book-usage/start', [])->assertUnauthorized();
        $this->postJson('/api/ai/book-lookup', ['title' => 'x'])->assertUnauthorized();
        $this->getJson('/api/activity-logs')->assertUnauthorized();

        $this->assertNotNull($student->fresh(), 'Unauthenticated DELETE must not remove the student');
    }

    public function test_api_registration_needs_admin_approval(): void
    {
        $this->postJson('/api/register', [
            'student_number' => '2024-99999-SJ-0',
            'first_name'     => 'Api',
            'last_name'      => 'User',
            'program'        => 'BSIT',
            'year_level'     => '1',
            'email'          => 'api@example.com',
            'password'       => self::PASSWORD,
        ])->assertOk();

        $this->assertSame('pending', Student::where('email', 'api@example.com')->value('status'));

        $this->postJson('/api/login', ['email' => 'api@example.com', 'password' => self::PASSWORD])
            ->assertForbidden();
    }

    // ─── 3. Borrow/return only at the kiosk ──────────────────────────────

    public function test_students_cannot_borrow_or_return_from_the_web_portal(): void
    {
        $student = $this->makeStudent();
        $book = $this->makeBook('GEN-1');

        $this->actingAs($student, 'student')
            ->postJson('/student/borrow', ['book_id' => $book->id])
            ->assertForbidden()
            ->assertJson(['message' => KioskOnlyController::MESSAGE]);

        $this->actingAs($student, 'student')
            ->postJson('/student/return', ['book_id' => $book->id])
            ->assertForbidden();

        $this->assertSame(0, BookUsage::count());
    }

    public function test_former_public_endpoints_now_require_an_admin(): void
    {
        $book = $this->makeBook('GEN-2');

        $this->post('/return-scanner/return', ['book_id' => $book->id])->assertRedirect(route('admin.login'));
        $this->get("/books/{$book->id}/usage-history")->assertRedirect(route('admin.login'));
        $this->get("/books/json/{$book->id}")->assertRedirect(route('admin.login'));

        $this->actingAs($this->makeAdmin(), 'web')
            ->getJson("/books/{$book->id}/usage-history")->assertOk();
    }

    // ─── 4. Kiosk terminal restriction ───────────────────────────────────

    public function test_kiosk_is_blocked_on_unregistered_devices(): void
    {
        $this->get('/kiosk/sign-in')->assertForbidden()->assertViewIs('kiosk.not-terminal');
        $this->post('/kiosk/login', ['identifier' => 'x', 'password' => 'y'])->assertForbidden();
        $this->post('/kiosk/return-public', ['book_id' => 'GEN-1'])->assertForbidden();
    }

    public function test_registered_kiosk_browser_can_use_the_kiosk_until_revoked(): void
    {
        $admin = $this->makeAdmin();

        $register = $this->actingAs($admin, 'web')->post('/admin/kiosk-terminal/register');
        $register->assertRedirect();
        $terminalCookie = $register->getCookie(config('kiosk.cookie'))->getValue();

        // A different browser without the cookie is still blocked.
        $this->asDevice(null)->get('/kiosk/sign-in')->assertForbidden();

        // The registered browser gets in, without an admin login.
        $this->asDevice(null)->withCookie(config('kiosk.cookie'), $terminalCookie)
            ->get('/kiosk/sign-in')->assertOk();

        // "Revoke all terminals" invalidates the cookie.
        $this->asDevice(null)->actingAs($admin, 'web')->post('/admin/kiosk-terminal/revoke-all');
        $this->asDevice(null)->withCookie(config('kiosk.cookie'), $terminalCookie)
            ->get('/kiosk/sign-in')->assertForbidden();
    }

    public function test_kiosk_ip_allowlist_and_admin_bypass(): void
    {
        config(['kiosk.allowed_ips' => ['127.0.0.1']]);
        $this->get('/kiosk/sign-in')->assertOk();

        config(['kiosk.allowed_ips' => ['10.0.0.0/8']]);
        $this->get('/kiosk/sign-in')->assertForbidden();

        $this->actingAs($this->makeAdmin(), 'web')->get('/kiosk/sign-in')->assertOk();
    }

    public function test_kiosk_damage_report_must_belong_to_the_signed_in_patron(): void
    {
        config(['kiosk.allowed_ips' => ['127.0.0.1']]);
        $patron = $this->makeStudent();
        $victim = $this->makeStudent();
        $book = $this->makeBook('GEN-3');
        $victimLoan = BookUsage::create(['student_id' => $victim->id, 'book_id' => $book->id, 'status' => 'completed', 'time_in' => now()]);

        $this->withSession([
            'kiosk_authenticated' => true,
            'kiosk_user_id'       => $patron->id,
            'kiosk_guard'         => 'student',
            'kiosk_last_activity' => now()->timestamp,
        ])->post('/kiosk/report-damage', [
            'book_id'         => $book->id,
            'usage_id'        => $victimLoan->id,
            'condition_flags' => ['torn_pages'],
        ])->assertSessionHas('kiosk_error');

        $this->assertSame(0, LibraryDamageReport::count());
    }

    public function test_idle_kiosk_session_is_signed_out(): void
    {
        config(['kiosk.allowed_ips' => ['127.0.0.1'], 'kiosk.idle_minutes' => 5]);
        $patron = $this->makeStudent();

        $this->withSession([
            'kiosk_authenticated' => true,
            'kiosk_user_id'       => $patron->id,
            'kiosk_guard'         => 'student',
            'kiosk_last_activity' => now()->subMinutes(6)->timestamp,
        ])->get('/kiosk/dashboard')
            ->assertRedirect(route('kiosk.sign-in'))
            ->assertSessionMissing('kiosk_authenticated');
    }

    // ─── 5. XSS ──────────────────────────────────────────────────────────

    public function test_student_name_cannot_inject_script_into_the_pending_accounts_page(): void
    {
        $payload = "x');alert(document.cookie);//";
        $this->makeStudent(['first_name' => $payload, 'status' => 'pending', 'cor_file_path' => 'cor_uploads/a.pdf']);

        $html = $this->actingAs($this->makeAdmin(), 'web')
            ->get(route('admin.account.requests'))
            ->assertOk()
            ->getContent();

        // Inside the onclick attribute the name must stay inside a JS string: its
        // quote is escaped as backslash-u0027, so it can't close the string and run
        // code. (The old output, &#039;, turns back into a real quote in an attribute.)
        // (Elsewhere the page shows the name as plain text, escaped as &#039;, which is
        // safe there, so only the onclick attribute is checked.)
        $this->assertSame(1, preg_match('/onclick="(viewDocument\([^"]*)"/', $html, $m), 'COR button not rendered');
        $onclick = $m[1];

        $escapedQuote = chr(92) . 'u0027';
        $this->assertStringNotContainsString("x');alert", $onclick);
        $this->assertStringNotContainsString('x&#039;);alert', $onclick);
        $this->assertStringContainsString('x' . $escapedQuote . ');alert(document.cookie);', $onclick);
    }

    // ─── Pages touched by the fixes still render ─────────────────────────

    public function test_edited_admin_pages_render(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'web')->get('/admin/operations/config')
            ->assertOk()
            ->assertSee('Kiosk Terminal Access')
            ->assertSee('Register this browser as a kiosk');

        $this->actingAs($admin, 'web')->get('/admin/courses')->assertOk();
        $this->actingAs($admin, 'web')->get('/admin/programs')->assertOk();
    }

    public function test_kiosk_dashboard_renders_with_idle_sign_out_script(): void
    {
        config(['kiosk.allowed_ips' => ['127.0.0.1'], 'kiosk.idle_minutes' => 5]);
        $patron = $this->makeStudent();

        $this->withSession([
            'kiosk_authenticated' => true,
            'kiosk_user_id'       => $patron->id,
            'kiosk_guard'         => 'student',
            'kiosk_last_activity' => now()->timestamp,
        ])->get('/kiosk/dashboard')
            ->assertOk()
            ->assertSee('id="kiosk-logout-form"', false)
            ->assertSee('resetIdleTimer', false);
    }

    // ─── 6. Data exposure ────────────────────────────────────────────────

    public function test_book_json_hides_the_last_borrower(): void
    {
        $book = $this->makeBook('GEN-4');
        $book->forceFill(['last_borrower_info' => 'Juan Dela Cruz'])->save();

        $this->assertArrayNotHasKey('last_borrower_info', $book->fresh()->toArray());
    }

    // ─── 7. Security headers (OWASP ZAP findings) ────────────────────────

    public function test_pages_send_security_headers_and_a_content_security_policy(): void
    {
        $response = $this->get('/student/login')->assertOk();

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeaderMissing('X-Powered-By');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString('https://cdn.jsdelivr.net', $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
    }

    public function test_api_responses_send_headers_without_a_page_policy(): void
    {
        $response = $this->getJson('/api/students')->assertUnauthorized();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeaderMissing('Content-Security-Policy');
    }

    // ─── Expired login form (CSRF token mismatch) ────────────────────────

    public function test_expired_form_token_sends_the_user_back_with_a_message_not_a_419_page(): void
    {
        // CSRF checks are skipped while tests run, so throw the same exception the check would.
        \Illuminate\Support\Facades\Route::middleware('web')->post('/_test/expired-form', function () {
            throw new \Illuminate\Session\TokenMismatchException('CSRF token mismatch.');
        });

        $this->from('/admin/login')
            ->post('/_test/expired-form', ['email' => 'admin@example.com', 'password' => 'secret'])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors('session')
            ->assertSessionHasInput('email', 'admin@example.com')
            ->assertSessionMissing('_old_input.password');

        $this->postJson('/_test/expired-form')
            ->assertStatus(419)
            ->assertJsonPath('errors.session.0', 'Your session has expired. Please refresh the page and try again.');
    }

    public function test_other_http_errors_still_render_normally(): void
    {
        $this->get('/this-page-does-not-exist')->assertNotFound();
    }
}
