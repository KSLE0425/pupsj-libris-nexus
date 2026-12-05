<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookUsage;
use App\Models\CollectionType;
use App\Models\Student;
use App\Models\User;
use App\Services\QrCryptoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Ver 42: every physical copy has its own accession number, call number,
 * barcode and QR; the kiosk lends a specific copy; Add/Edit share one form.
 * Runs on the in-memory SQLite database from phpunit.xml, never on library_db.
 */
class BookCopiesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::forceCreate([
            'name' => 'Admin', 'email' => 'copies-admin@example.com',
            'password' => Hash::make('correct-horse-9'), 'role' => 'admin',
        ]);
    }

    private function type(string $name): CollectionType
    {
        return CollectionType::where('name', $name)->firstOrFail();
    }

    private function addBook(string $title, string $collection, array $rows = [], array $extra = [])
    {
        return $this->actingAs($this->admin, 'web')->post(route('admin.books.store'), array_merge([
            'title'              => $title,
            'author'             => 'Author',
            'publication_year'   => 2024,
            'collection_type_id' => $this->type($collection)->id,
            'copy_rows'          => $rows,
        ], $extra));
    }

    /** A Circulation title with $n copies (c.1..c.n) and barcodes GEN-x-C1... */
    private function bookWithCopies(int $n, string $barcode = 'GEN-1'): Book
    {
        $book = Book::forceCreate([
            'title' => "Book {$barcode}", 'author' => 'Author', 'barcode' => $barcode,
            'copies' => $n, 'status' => 'available', 'collection' => 'Circulation',
            'collection_type_id' => $this->type('Circulation')->id,
        ]);
        for ($i = 1; $i <= $n; $i++) {
            BookCopy::create(['book_id' => $book->id, 'accession_number' => "{$barcode}-ACC-{$i}", 'call_number' => "QA 76 .B{$book->id} c.{$i}"]);
        }

        return $book->fresh();
    }

    private function student(): Student
    {
        return Student::create([
            'student_number' => '2025-00001-SJ-0', 'first_name' => 'Test', 'last_name' => 'Student',
            'program' => 'BSIT', 'year_level' => '1', 'email' => 'copies-student@example.com',
            'password' => Hash::make('correct-horse-9'), 'status' => 'approved',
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

    // ─── Add / Edit form ────────────────────────────────────────────────

    public function test_add_book_saves_each_copy_with_its_own_numbers(): void
    {
        $this->addBook('Two copies', 'Circulation', [
            ['accession_number' => '24-000001', 'call_number' => 'QA 76 .T86 2024 c.1'],
            ['accession_number' => '24-000002', 'call_number' => 'QA 76 .T86 2024 c.2'],
        ])->assertRedirect(route('admin.books'))->assertSessionHasNoErrors();

        $book = Book::where('title', 'Two copies')->firstOrFail();
        $copies = $book->physicalCopies;
        $this->assertSame(2, $book->copies);
        $this->assertSame('24-000001', $book->accession_number);
        $this->assertSame(['24-000001', '24-000002'], $copies->pluck('accession_number')->all());
        $this->assertSame(['QA 76 .T86 2024 c.1', 'QA 76 .T86 2024 c.2'], $copies->pluck('call_number')->all());
        $this->assertSame([1, 2], $copies->pluck('copy_number')->all());
        $this->assertCount(2, $copies->pluck('barcode')->filter()->unique());
    }

    public function test_research_works_get_three_copies_that_may_share_an_accession_number(): void
    {
        $this->addBook('A thesis', 'Research and Innovation', [
            ['accession_number' => 'TH-0001', 'call_number' => '2324 BSIT A1 c.1'],
            ['accession_number' => 'TH-0001', 'call_number' => '2324 BSIT A1 c.2'],
        ])->assertSessionHasNoErrors();

        $book = Book::where('title', 'A thesis')->firstOrFail();
        $this->assertSame(3, $book->physicalCopies()->count());   // padded to the minimum
        $this->assertSame(2, $book->physicalCopies()->where('accession_number', 'TH-0001')->count());

        // ...but not with another research title
        $this->addBook('Another thesis', 'Research and Innovation', [['accession_number' => 'TH-0001']])
            ->assertSessionHasErrors('copy_rows.0.accession_number');
        $this->assertDatabaseMissing('books', ['title' => 'Another thesis']);
    }

    public function test_accession_and_call_numbers_must_be_unique_outside_research(): void
    {
        $this->bookWithCopies(1, 'GEN-5');

        $this->addBook('Dup accession', 'Circulation', [['accession_number' => 'GEN-5-ACC-1']])
            ->assertSessionHasErrors('copy_rows.0.accession_number');
        $this->addBook('Same accession twice', 'Circulation', [['accession_number' => 'X-1'], ['accession_number' => 'X-1']])
            ->assertSessionHasErrors('copy_rows.1.accession_number');

        // call numbers are unique for research works too
        $this->addBook('Dup call', 'Research and Innovation', [
            ['call_number' => 'SAME c.1'], ['call_number' => 'SAME c.1'], ['call_number' => 'SAME c.3'],
        ])->assertSessionHasErrors('copy_rows.1.call_number');

        $this->assertSame(1, Book::count());
    }

    public function test_edit_book_updates_copies_and_adds_new_ones(): void
    {
        $book = $this->bookWithCopies(2);
        [$c1, $c2] = $book->physicalCopies->all();

        $this->actingAs($this->admin, 'web')->post(route('admin.books.update', $book), [
            'title' => $book->title, 'author' => 'Author', 'collection_type_id' => $book->collection_type_id,
            'copy_rows' => [
                ['id' => $c1->id, 'accession_number' => 'NEW-1', 'call_number' => $c1->call_number],
                ['id' => $c2->id, 'accession_number' => $c2->accession_number, 'call_number' => $c2->call_number],
                ['accession_number' => 'NEW-3', 'call_number' => 'QA 76 .X c.3'],
            ],
        ])->assertSessionHasNoErrors();

        $book->refresh();
        $this->assertSame(['NEW-1', 'GEN-1-ACC-2', 'NEW-3'], $book->physicalCopies->pluck('accession_number')->all());
        $this->assertSame(3, $book->copies);
        $this->assertSame('NEW-1', $book->accession_number);
    }

    public function test_edit_book_saves_a_research_title_without_a_year(): void
    {
        // e.g. the "Morsel" business plan: no year printed on it, imported with publication_year empty
        $program = \App\Models\Course::create(['code' => 'BSENT', 'name' => 'Bachelor of Science in Entrepreneurship']);
        $ri = $this->type('Research and Innovation');
        $book = Book::forceCreate([
            'title' => 'Morsel: A Business Plan', 'author' => 'Abraham, Gelyn', 'barcode' => 'THS-900', 'copies' => 3,
            'status' => 'available', 'collection' => $ri->name, 'collection_type_id' => $ri->id,
            'research_type' => 'thesis', 'course_id' => $program->id, 'publication_year' => null,
        ]);
        $rows = [];
        for ($i = 1; $i <= 3; $i++) {
            $rows[] = ['id' => BookCopy::create(['book_id' => $book->id, 'copy_number' => $i])->id,
                'accession_number' => '', 'call_number' => ''];
        }

        $edit = $this->actingAs($this->admin, 'web')->get(route('admin.books.edit', $book->id))->assertOk();
        $this->assertDoesNotMatchRegularExpression('/id="publicationYearInput"[^>]*required/', $edit->getContent());

        $this->actingAs($this->admin, 'web')->post(route('admin.books.update', $book), [
            'title' => 'Morsel: A Business Plan', 'author' => 'Abraham, Gelyn; Cristobal, Denielle',
            'publication_year' => '', 'collection_type_id' => $ri->id, 'research_type' => 'thesis',
            'course_id' => $program->id, 'copy_rows' => $rows,
        ])->assertSessionHasNoErrors();

        $book->refresh();
        $this->assertNull($book->publication_year);
        $this->assertSame('Abraham, Gelyn; Cristobal, Denielle', $book->author);
        $this->assertSame(3, $book->physicalCopies()->count());
    }

    public function test_edit_cannot_touch_another_books_copy(): void
    {
        $book = $this->bookWithCopies(1, 'GEN-1');
        $other = $this->bookWithCopies(1, 'GEN-2');

        $this->actingAs($this->admin, 'web')->post(route('admin.books.update', $book), [
            'title' => $book->title, 'author' => 'Author',
            'copy_rows' => [['id' => $other->physicalCopies->first()->id, 'accession_number' => 'HIJACK']],
        ])->assertSessionHasErrors('copy_rows.0.id');

        $this->assertSame('GEN-2-ACC-1', $other->physicalCopies()->first()->accession_number);
    }

    public function test_add_and_edit_pages_render_the_same_form(): void
    {
        $book = $this->bookWithCopies(2);

        $add = $this->actingAs($this->admin, 'web')->get(route('admin.books.create'))->assertOk();
        $edit = $this->actingAs($this->admin, 'web')->get(route('admin.books.edit', $book->id))->assertOk();

        foreach ([$add, $edit] as $res) {
            $res->assertSee('class="book-form-page"', false)
                ->assertSee('id="copiesSection"', false)
                ->assertSee('Physical Copies');
        }
        $add->assertSee('Search ISBN');
        $edit->assertSee('GEN-1-ACC-2')->assertSee('QA 76 .B' . $book->id . ' c.2')->assertDontSee('Search ISBN');
    }

    // ─── Copies tab ─────────────────────────────────────────────────────

    public function test_copies_tab_shows_a_folder_with_every_copy(): void
    {
        $book = $this->bookWithCopies(3);

        $this->actingAs($this->admin, 'web')->get(route('admin.books', ['tab' => 'copies']))
            ->assertOk()
            ->assertSee('id="copies-of-' . $book->id . '"', false)
            ->assertSee('GEN-1-ACC-1')->assertSee('GEN-1-ACC-3')
            ->assertSee('QA 76 .B' . $book->id . ' c.2')
            ->assertSee('3 copies');
    }

    public function test_admin_can_add_edit_and_remove_a_copy(): void
    {
        $book = $this->bookWithCopies(1);

        $this->actingAs($this->admin, 'web')
            ->post(route('admin.books.copies.store', $book), ['accession_number' => 'ADD-2', 'call_number' => 'QA 76 .Z c.2'])
            ->assertRedirect()->assertSessionHas('open_copies', $book->id);
        $copy = BookCopy::where('accession_number', 'ADD-2')->firstOrFail();
        $this->assertSame(2, $copy->copy_number);
        $this->assertSame('GEN-1-C2', $copy->barcode);
        $this->assertSame(2, $book->fresh()->copies);

        $this->actingAs($this->admin, 'web')
            ->put(route('admin.copies.update', $copy), ['accession_number' => 'ADD-2B', 'call_number' => 'QA 76 .Z c.2', 'status' => 'damaged'])
            ->assertSessionHasNoErrors();
        $this->assertSame('damaged', $copy->fresh()->status);
        $this->assertSame(1, $book->fresh()->copies); // damaged copies are off the shelf

        $this->actingAs($this->admin, 'web')->delete(route('admin.copies.destroy', $copy))->assertRedirect();
        $this->assertModelMissing($copy);

        // the last copy of a title stays
        $this->actingAs($this->admin, 'web')->delete(route('admin.copies.destroy', $book->physicalCopies()->first()))
            ->assertSessionHas('error');
        $this->assertSame(1, $book->physicalCopies()->count());
    }

    public function test_copy_on_loan_cannot_be_removed_and_copy_routes_need_admin(): void
    {
        $book = $this->bookWithCopies(2);
        $copy = $book->physicalCopies->first();
        $copy->update(['status' => 'on_loan']);

        $this->actingAs($this->admin, 'web')->delete(route('admin.copies.destroy', $copy))->assertSessionHas('error');
        $this->assertModelExists($copy);

        auth('web')->logout();
        $this->delete(route('admin.copies.destroy', $book->physicalCopies->last()))->assertRedirect();
        $this->get(route('admin.qrcode.copy', $copy))->assertRedirect();
        $this->assertSame(2, $book->physicalCopies()->count());
    }

    public function test_copy_labels_list_one_label_per_copy(): void
    {
        $book = $this->bookWithCopies(2);

        $this->actingAs($this->admin, 'web')->getJson(route('admin.books.copy-labels', ['book_ids' => (string) $book->id]))
            ->assertOk()
            ->assertJsonCount(2, 'labels')
            ->assertJsonPath('labels.1.accession', 'GEN-1-ACC-2')
            ->assertJsonPath('labels.1.copy', 'c.2');

        $this->actingAs($this->admin, 'web')->get(route('admin.qrcode.copy', $book->physicalCopies->first()))
            ->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    }

    // ─── Kiosk: the exact copy is lent and returned ─────────────────────

    public function test_scanning_a_copy_qr_borrows_that_copy(): void
    {
        $student = $this->student();
        $book = $this->bookWithCopies(3);
        $c2 = $book->physicalCopies[1];

        $this->asKioskPatron($student)
            ->post(route('kiosk.smart-scan'), ['book_id' => QrCryptoService::encrypt('COPY:' . $c2->id)])
            ->assertSessionHas('kiosk_success');

        $usage = BookUsage::where('student_id', $student->id)->where('status', 'active')->firstOrFail();
        $this->assertSame($c2->id, (int) $usage->book_copy_id);
        $this->assertSame('on_loan', $c2->fresh()->status);
        $this->assertSame(2, $book->fresh()->copies);
    }

    public function test_a_book_level_label_borrows_the_first_available_copy(): void
    {
        $student = $this->student();
        $book = $this->bookWithCopies(2);
        $book->physicalCopies[0]->update(['status' => 'damaged']);
        $book->syncCopyCount();

        $this->asKioskPatron($student)
            ->post(route('kiosk.smart-scan'), ['book_id' => QrCryptoService::encrypt('BOOK:' . $book->id)])
            ->assertSessionHas('kiosk_success');

        $this->assertSame('on_loan', $book->physicalCopies[1]->fresh()->status);
        $this->assertSame(0, $book->fresh()->copies);
        $this->assertSame('borrowed', $book->fresh()->status);
    }

    public function test_returning_puts_the_copy_back_and_the_wrong_copy_is_refused(): void
    {
        $student = $this->student();
        $book = $this->bookWithCopies(2);
        [$c1, $c2] = $book->physicalCopies->all();

        // borrow c.1 by its barcode
        $this->asKioskPatron($student)->post(route('kiosk.smart-scan'), ['book_id' => $c1->barcode])
            ->assertSessionHas('kiosk_success');
        $this->assertSame('on_loan', $c1->fresh()->status);

        // scanning c.2 does not return c.1
        $this->asKioskPatron($student)->post(route('kiosk.smart-scan'), ['book_id' => $c2->barcode])
            ->assertSessionHas('kiosk_error');
        $this->assertSame('on_loan', $c1->fresh()->status);
        $this->assertSame(1, BookUsage::where('status', 'active')->count());

        // scanning c.1 again returns it
        $this->asKioskPatron($student)->post(route('kiosk.smart-scan'), ['book_id' => $c1->barcode])
            ->assertSessionHas('kiosk_success');
        $this->assertSame('available', $c1->fresh()->status);
        $this->assertSame(0, BookUsage::where('status', 'active')->count());
        $this->assertSame(2, $book->fresh()->copies);
    }

    public function test_a_copy_already_on_loan_cannot_be_borrowed(): void
    {
        $student = $this->student();
        $book = $this->bookWithCopies(2);
        $book->physicalCopies[0]->update(['status' => 'on_loan']);
        $book->syncCopyCount();

        $this->asKioskPatron($student)
            ->post(route('kiosk.smart-scan'), ['book_id' => $book->physicalCopies[0]->barcode])
            ->assertSessionHas('kiosk_error');
        $this->assertSame(0, BookUsage::count());
    }
}
