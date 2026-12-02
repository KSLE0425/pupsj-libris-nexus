<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookUsage;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Import options (duplicate handling, default copies) and catalog export.
 * Runs on the in-memory SQLite database from phpunit.xml.
 */
class BookImportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::forceCreate([
            'name'     => 'Admin',
            'email'    => 'import-admin@example.com',
            'password' => Hash::make('correct-horse-9'),
            'role'     => 'admin',
        ]);
    }

    private function existingBook(array $attributes = []): Book
    {
        return Book::forceCreate(array_merge([
            'title' => 'Clean Code', 'author' => 'Old Author', 'publisher' => 'Prentice Hall',
            'copies' => 2, 'status' => 'available', 'barcode' => 'GEN-1',
        ], $attributes));
    }

    private function import(array $books, array $options = [])
    {
        return $this->actingAs($this->admin, 'web')
            ->postJson(route('admin.books.import.process'), array_merge(['books' => $books], $options));
    }

    // ─── Duplicate handling ─────────────────────────────────────────

    public function test_skip_leaves_existing_books_alone_and_still_imports_new_ones(): void
    {
        $book = $this->existingBook();

        $this->import([
            ['title' => 'clean code', 'author' => 'Someone Else', 'copies' => 3],
            ['title' => 'Refactoring', 'author' => 'Martin Fowler', 'copies' => 1],
        ], ['duplicate_mode' => 'skip'])
            ->assertOk()
            ->assertJson(['imported_titles' => 1, 'skipped_titles' => 1, 'updated_titles' => 0]);

        $book->refresh();
        $this->assertSame(2, (int) $book->copies);
        $this->assertSame('Old Author', $book->author);
        $this->assertTrue(Book::where('title', 'Refactoring')->exists());
    }

    public function test_add_copies_raises_the_existing_count(): void
    {
        $book = $this->existingBook();

        $this->import([['title' => 'Clean Code', 'copies' => 3]], ['duplicate_mode' => 'add_copies'])
            ->assertOk()
            ->assertJson(['copies_added_titles' => 1, 'total_copies_added' => 3]);

        $this->assertSame(5, (int) $book->refresh()->copies);
        $this->assertSame(1, Book::count());
    }

    public function test_add_copies_is_the_default_mode(): void
    {
        $book = $this->existingBook();

        $this->import([['title' => 'Clean Code']])->assertOk();

        $this->assertSame(3, (int) $book->refresh()->copies); // a row without a count is one copy
    }

    public function test_update_overwrites_given_values_keeps_blanks_and_subtracts_copies_on_loan(): void
    {
        $book = $this->existingBook(['loc_number' => 'QA76 .M37']);
        $student = Student::create([
            'student_number' => '2025-00001-SJ-0', 'first_name' => 'Test', 'last_name' => 'Student',
            'program' => 'BSIT', 'year_level' => '1', 'email' => 'loan@example.com',
            'password' => Hash::make('correct-horse-9'), 'status' => 'approved',
        ]);
        BookUsage::create(['student_id' => $student->id, 'book_id' => $book->id, 'status' => 'active', 'time_in' => now()]);

        $this->import([[
            'title' => 'Clean Code', 'author' => 'Robert C. Martin', 'publisher' => null,
            'publication_year' => 2008, 'collection' => 'research and innovation', 'copies' => 4,
        ]], ['duplicate_mode' => 'update'])
            ->assertOk()
            ->assertJson(['overwritten_titles' => 1, 'imported_titles' => 0]);

        $book->refresh();
        $this->assertSame('Robert C. Martin', $book->author);        // overwritten
        $this->assertSame('Prentice Hall', $book->publisher);        // blank cell kept the old value
        $this->assertSame('QA76 .M37', $book->loc_number);           // not in the file, untouched
        $this->assertSame(2008, (int) $book->publication_year);
        $this->assertSame('Research and Innovation', $book->collection); // matched ignoring case
        $this->assertSame(3, (int) $book->copies);                   // 4 owned - 1 on loan
        $this->assertSame('GEN-1', $book->barcode);                  // identity kept
    }

    public function test_unknown_duplicate_mode_is_rejected(): void
    {
        $this->import([['title' => 'X']], ['duplicate_mode' => 'delete'])->assertStatus(422);
        $this->assertSame(0, Book::count());
    }

    // ─── Default copies ─────────────────────────────────────────────

    public function test_auto_default_gives_research_three_copies_and_others_one(): void
    {
        $this->import([
            ['title' => 'A Capstone', 'collection' => 'Research and Innovation'],
            ['title' => 'A Novel', 'collection' => 'Fictions'],
            ['title' => 'Listed Count', 'collection' => 'Fictions', 'copies' => 5],
        ])->assertOk();

        $this->assertSame(3, (int) Book::where('title', 'A Capstone')->value('copies'));
        $this->assertSame(1, (int) Book::where('title', 'A Novel')->value('copies'));
        $this->assertSame(5, (int) Book::where('title', 'Listed Count')->value('copies'));
        $this->assertSame('THS-1', Book::where('title', 'A Capstone')->value('barcode'));
        $this->assertSame('FIC-1', Book::where('title', 'A Novel')->value('barcode'));
    }

    public function test_admin_default_applies_to_rows_without_a_count_and_research_minimum_still_holds(): void
    {
        $this->import([
            ['title' => 'A Novel', 'collection' => 'Fictions'],
            ['title' => 'A Thesis', 'collection' => 'Research and Innovation'],
            ['title' => 'Counted Novel', 'collection' => 'Fictions', 'copies' => 1],
        ], ['default_copies' => 2])->assertOk();

        $this->assertSame(2, (int) Book::where('title', 'A Novel')->value('copies'));
        $this->assertSame(3, (int) Book::where('title', 'A Thesis')->value('copies'));   // never below 3
        $this->assertSame(1, (int) Book::where('title', 'Counted Novel')->value('copies')); // file's count wins
    }

    public function test_unknown_collection_no_longer_lands_in_the_first_collection_type(): void
    {
        $this->import([['title' => 'Mystery Book', 'collection' => 'General']])->assertOk();

        $book = Book::where('title', 'Mystery Book')->first();
        $this->assertNull($book->collection_type_id);
        $this->assertSame('General', $book->collection);
    }

    public function test_default_copies_must_be_a_positive_number(): void
    {
        $this->import([['title' => 'X']], ['default_copies' => 0])->assertStatus(422);
    }

    public function test_preview_marks_missing_counts_and_existing_titles(): void
    {
        $this->existingBook();
        $csv = "title,author,collection,copies\nClean Code,Robert Martin,Fictions,\nNew Thesis,Ana Cruz,Research and Innovation,\n";

        $this->actingAs($this->admin, 'web')
            ->post(route('admin.books.import.preview'), ['file' => UploadedFile::fake()->createWithContent('books.csv', $csv)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJson(['valid' => true, 'existing_count' => 1, 'default_copies_count' => 2])
            ->assertJsonPath('grouped_books.1.copies', null);
    }

    // ─── Export ─────────────────────────────────────────────────────

    public function test_csv_export_lists_every_book_and_neutralises_formulas(): void
    {
        $this->existingBook(['title' => 'Niño and the Sea', 'loc_number' => 'PL 6058']);
        $this->existingBook(['title' => '=HYPERLINK("http://evil")', 'barcode' => 'GEN-2']);

        $response = $this->actingAs($this->admin, 'web')->get(route('admin.books.export', 'csv'));
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('library-catalog-', $response->headers->get('content-disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFBarcode,", $csv);
        $this->assertStringContainsString('Niño and the Sea', $csv);
        $this->assertStringContainsString('PL 6058', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_excel_export_is_a_real_xlsx_file(): void
    {
        $this->existingBook();

        $response = $this->actingAs($this->admin, 'web')->get(route('admin.books.export', 'xlsx'));
        $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Read it back the way a spreadsheet app would.
        $reader = new \OpenSpout\Reader\XLSX\Reader();
        $reader->open($response->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        $this->assertSame(['Barcode', 'Accession No.', 'Title'], array_slice($rows[0], 0, 3));
        $this->assertSame('GEN-1', $rows[1][0]);
        $this->assertSame('Clean Code', $rows[1][2]);
        $this->assertCount(2, $rows);
    }

    public function test_pdf_export_downloads_a_pdf(): void
    {
        $this->existingBook();

        $response = $this->actingAs($this->admin, 'web')->get(route('admin.books.export', 'pdf'));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_export_requires_an_admin_and_a_known_format(): void
    {
        $this->get(route('admin.books.export', 'csv'))->assertRedirect();
        $this->actingAs($this->admin, 'web')->get('/admin/books/export/docx')->assertNotFound();
    }
}
