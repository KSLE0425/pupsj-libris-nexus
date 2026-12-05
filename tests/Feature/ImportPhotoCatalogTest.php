<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportPhotoCatalogTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $root = sys_get_temp_dir() . '/photo-import-test-' . uniqid();
        $this->dir = $root . '/import';
        mkdir($this->dir, 0777, true);
        mkdir($root . '/images');

        $img = imagecreatetruecolor(2000, 1000);
        imagejpeg($img, $root . '/images/cover1.jpg');
        imagejpeg($img, $root . '/images/toc1.jpg');
        imagejpeg($img, $root . '/images/toc2.jpg');
        imagedestroy($img);

        $cols = ['key', 'source', 'list_no', 'list', 'title', 'author', 'publisher', 'publisher_source', 'year', 'edition',
            'isbn', 'call_number', 'collection', 'fil_author', 'ph_published', 'ph_subject', 'copies',
            'shelf_location', 'cover_file', 'contents_files', 'review', 'notes'];
        $this->writeCsv('titles.csv', $cols, [
            ['L001', 'list', '1', 'B', 'Heritage tourism', 'Cabulay, D. A.', 'Rex Book Store, Inc.', 'copyright page', '2021', '',
                '', 'G 154.9 .C33 2021', 'Filipiniana', '1', '1', '0', '3', 'New Acquisitions, Row 1, Column 1',
                'images/cover1.jpg', 'images/toc1.jpg images/toc2.jpg', '', ''],
            ['P001', 'photos', '', '', 'Tales of Korea', 'Im Bang', 'Tuttle Publishing', 'copyright page', '2022', '',
                '9780804855495', '', 'Circulation', '0', '0', '0', '1', '', '', '', 'stamp 042469 shows no year prefix', ''],
            ['P002', 'photos', '', '', 'Bad year book', '', '', '', 'n.d.', '', '', '', 'Circulation', '0', '0', '0', '1',
                '', 'images/missing.jpg', '', '', ''],
        ]);
        $this->writeCsv('copies.csv', ['title_key', 'copy_number', 'accession_number', 'source', 'photo_verified', 'photos'], [
            ['L001', '1', '24-040839', 'list', '1', 'a b'],
            ['L001', '2', '24-040840', 'list', '0', ''],
            ['L001', '3', '', 'list (no accession printed)', '0', ''],
            ['P001', '1', '042469', 'photo (stamp)', '1', 'c'],
            ['P002', '1', '', 'photo (accession not visible)', '1', 'd'],
        ]);
    }

    private function writeCsv(string $name, array $header, array $rows): void
    {
        $fh = fopen("{$this->dir}/{$name}", 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $header, escape: '');
        foreach ($rows as $r) {
            fputcsv($fh, $r, escape: '');
        }
        fclose($fh);
    }

    public function test_imports_books_copies_and_images(): void
    {
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $book = Book::where('title', 'Heritage tourism')->firstOrFail();
        $this->assertSame('Filipiniana', $book->collection);
        $this->assertStringStartsWith('FIL-', $book->barcode);
        $this->assertSame(3, $book->copies);
        $this->assertSame('24-040839', $book->accession_number);
        $this->assertTrue($book->is_new_acquisition);
        $this->assertTrue($book->is_filipino_author);
        $this->assertSame(['24-040839', '24-040840', null], $book->physicalCopies->pluck('accession_number')->all());
        $this->assertSame([1, 2, 3], $book->physicalCopies->pluck('copy_number')->all());

        $this->assertSame("book_covers/book-{$book->id}-cover.jpg", $book->title_cover_image_path);
        $this->assertSame("book_toc/book-{$book->id}-toc-1.jpg", $book->toc_image_path);
        $this->assertCount(1, $book->tocImages);
        Storage::disk('public')->assertExists($book->title_cover_image_path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($book->title_cover_image_path));
        $this->assertSame(1400, max($w, $h)); // resized

        $korea = Book::where('title', 'Tales of Korea')->firstOrFail();
        $this->assertSame('Circulation', $korea->collection);
        $this->assertStringStartsWith('GEN-', $korea->barcode);
        $this->assertStringContainsString('no year prefix', $korea->physicalCopies->first()->notes);

        $bad = Book::where('title', 'Bad year book')->firstOrFail();
        $this->assertNull($bad->publication_year);
        $this->assertSame('Unknown Author', $bad->author);
        $this->assertNull($bad->title_cover_image_path); // missing file is reported, not fatal

        $report = glob($this->dir . '/report-*.csv');
        $this->assertCount(1, $report);
        $this->assertStringContainsString('cover image images/missing.jpg could not be read', file_get_contents($report[0]));
    }

    public function test_images_are_found_when_the_files_come_from_import_ready(): void
    {
        // dedupe_batch.py writes <batch>/import/ready/*.csv; the photos stay in <batch>/images
        mkdir($this->dir . '/ready');
        foreach (['titles.csv', 'copies.csv'] as $f) {
            copy("{$this->dir}/{$f}", "{$this->dir}/ready/{$f}");
        }

        $this->artisan('import:photo-catalog', ['--dir' => $this->dir . '/ready'])->assertSuccessful();

        $book = Book::where('title', 'Heritage tourism')->firstOrFail();
        $this->assertSame("book_covers/book-{$book->id}-cover.jpg", $book->title_cover_image_path);
        $this->assertSame("book_toc/book-{$book->id}-toc-1.jpg", $book->toc_image_path);
        Storage::disk('public')->assertExists($book->title_cover_image_path);
    }

    public function test_running_twice_creates_nothing_new(): void
    {
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $this->assertSame(3, Book::count());
        $this->assertSame(5, BookCopy::count());
        $this->assertSame(3, Book::where('title', 'Heritage tourism')->value('copies'));
    }

    public function test_new_copies_get_ver42_call_numbers_and_barcodes(): void
    {
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $heritage = Book::where('title', 'Heritage tourism')->firstOrFail();
        $this->assertSame(['G 154.9 .C33 2021 c.1', 'G 154.9 .C33 2021 c.2', 'G 154.9 .C33 2021 c.3'],
            $heritage->physicalCopies->pluck('call_number')->all());
        $this->assertSame(3, $heritage->physicalCopies->pluck('barcode')->filter()->unique()->count());
        $this->assertStringStartsWith($heritage->barcode . '-C', $heritage->physicalCopies->first()->barcode);
        $this->assertNull(Book::where('title', 'Tales of Korea')->first()->physicalCopies->first()->call_number);
    }

    public function test_a_copy_added_to_an_existing_book_continues_its_numbering_without_touching_it(): void
    {
        $book = Book::forceCreate(['title' => 'Existing title', 'author' => 'Someone', 'barcode' => 'GEN-90',
            'loc_number' => 'QA 76 .E95 2020', 'copies' => 1, 'status' => 'available', 'collection' => 'Circulation',
            'title_cover_image_path' => null]);
        $old = BookCopy::create(['book_id' => $book->id, 'accession_number' => '24-000001', 'call_number' => 'QA 76 .E95 2020']);

        $this->writeCsv('titles.csv', ['key', 'title', 'author', 'publisher', 'publisher_source', 'year', 'edition', 'isbn',
            'call_number', 'collection', 'fil_author', 'ph_published', 'ph_subject', 'shelf_location', 'cover_file',
            'contents_files', 'review', 'existing_book_id'], [
            ['P010', 'Existing title', 'Someone', '', '', '', '', '', '', 'Circulation', '0', '0', '0', '', 'images/cover1.jpg', '', '', (string) $book->id],
        ]);
        $this->writeCsv('copies.csv', ['title_key', 'copy_number', 'accession_number', 'source', 'photo_verified', 'photos'], [
            ['P010', '1', '24-000001', 'photo (stamp)', '1', 'a'],   // already on record
            ['P010', '2', '24-000002', 'photo (stamp)', '1', 'b'],
        ]);
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $book->refresh();
        $this->assertSame(['QA 76 .E95 2020', 'QA 76 .E95 2020 c.2'], $book->physicalCopies->pluck('call_number')->all());
        $this->assertSame('24-000001', $old->fresh()->accession_number);
        $this->assertSame(2, $book->copies);
        $this->assertSame("book_covers/book-{$book->id}-cover.jpg", $book->title_cover_image_path); // had none
        $this->assertNull($book->toc_image_path);                                                   // contents untouched
    }

    public function test_an_existing_cover_is_never_replaced(): void
    {
        $book = Book::forceCreate(['title' => 'Has a cover', 'author' => 'Someone', 'barcode' => 'GEN-91',
            'copies' => 1, 'status' => 'available', 'collection' => 'Circulation', 'title_cover_image_path' => 'book_covers/mine.jpg']);
        BookCopy::create(['book_id' => $book->id, 'accession_number' => '24-000005']);

        $this->writeCsv('titles.csv', ['key', 'title', 'author', 'publisher', 'publisher_source', 'year', 'edition', 'isbn',
            'call_number', 'collection', 'fil_author', 'ph_published', 'ph_subject', 'shelf_location', 'cover_file',
            'contents_files', 'review', 'existing_book_id'], [
            ['P011', 'Has a cover', 'Someone', '', '', '', '', '', '', 'Circulation', '0', '0', '0', '', 'images/cover1.jpg', '', '', (string) $book->id],
        ]);
        $this->writeCsv('copies.csv', ['title_key', 'copy_number', 'accession_number', 'source', 'photo_verified', 'photos'], [
            ['P011', '1', '24-000006', 'photo (stamp)', '1', 'a'],
        ]);
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $this->assertSame('book_covers/mine.jpg', $book->fresh()->title_cover_image_path);
        $this->assertSame(2, $book->physicalCopies()->count());
    }

    public function test_research_titles_share_an_accession_and_get_three_copies(): void
    {
        $this->writeCsv('titles.csv', ['key', 'title', 'author', 'publisher', 'publisher_source', 'year', 'edition', 'isbn',
            'call_number', 'collection', 'fil_author', 'ph_published', 'ph_subject', 'shelf_location', 'cover_file',
            'contents_files', 'review'], [
            ['T001', 'A study of things', 'Cruz, J.', '', '', '2024', '', '', '2324 BSIT A9', 'Research and Innovation', '0', '0', '0', '', '', '', ''],
        ]);
        $this->writeCsv('copies.csv', ['title_key', 'copy_number', 'accession_number', 'source', 'photo_verified', 'photos'], [
            ['T001', '1', 'TH-77', 'photo (stamp)', '1', 'a'],
            ['T001', '2', 'TH-77', 'photo (stamp)', '1', 'b'],
        ]);
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful(); // idempotent

        $book = Book::where('title', 'A study of things')->firstOrFail();
        $copies = $book->physicalCopies;
        $this->assertSame(['TH-77', 'TH-77', null], $copies->pluck('accession_number')->all());
        $this->assertSame(['2324 BSIT A9 c.1', '2324 BSIT A9 c.2', '2324 BSIT A9 c.3'], $copies->pluck('call_number')->all());
        $this->assertSame(3, $book->copies);
    }

    private function writeThesis(array $extra): void
    {
        $this->writeCsv('titles.csv', array_merge(['key', 'title', 'author', 'publisher', 'publisher_source', 'year', 'edition',
            'isbn', 'call_number', 'collection', 'fil_author', 'ph_published', 'ph_subject', 'shelf_location', 'cover_file',
            'contents_files', 'review'], array_keys($extra)), [
            array_merge(['T100', 'KLynX+: Barangay records', 'Semera, Carl Louie A.', '', '', '', '', '', '2425-BSIT-(SJ)-C5',
                'Research and Innovation', '0', '0', '0', '', '', '', ''], array_values($extra)),
        ]);
        $this->writeCsv('copies.csv', ['title_key', 'copy_number', 'accession_number', 'source', 'photo_verified', 'photos'], [
            ['T100', '1', '', 'thesis photos', '1', 'a'],
        ]);
    }

    public function test_research_type_and_program_are_set_from_the_batch(): void
    {
        $program = \App\Models\Course::create(['code' => 'BSIT', 'name' => 'Bachelor of Science in Information Technology']);
        $this->writeThesis(['research_type' => 'capstone', 'program' => 'BSIT', 'new_acquisition' => '0']);

        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $book = Book::where('title', 'KLynX+: Barangay records')->firstOrFail();
        $this->assertSame('capstone', $book->research_type);
        $this->assertSame($program->id, (int) $book->course_id);
        $this->assertFalse($book->is_new_acquisition);
        $this->assertNull($book->publication_year);
        $this->assertSame([null, null, null], $book->physicalCopies->pluck('accession_number')->all());
        $this->assertSame(['2425-BSIT-(SJ)-C5 c.1', '2425-BSIT-(SJ)-C5 c.2', '2425-BSIT-(SJ)-C5 c.3'],
            $book->physicalCopies->pluck('call_number')->all());
        $this->assertSame(3, $book->copies);
    }

    public function test_an_unknown_program_code_fails_the_title(): void
    {
        $this->writeThesis(['research_type' => 'thesis', 'program' => 'BSXX']);

        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $this->assertSame(0, Book::count());
        $report = file_get_contents(glob($this->dir . '/report-*.csv')[0]);
        $this->assertStringContainsString("No program with code 'BSXX'", $report);
    }

    public function test_research_fields_are_refused_outside_a_research_collection(): void
    {
        $this->writeCsv('titles.csv', ['key', 'title', 'author', 'publisher', 'publisher_source', 'year', 'edition', 'isbn',
            'call_number', 'collection', 'fil_author', 'ph_published', 'ph_subject', 'research_type'], [
            ['P020', 'A novel', 'X', '', '', '', '', '', '', 'Circulation', '0', '0', '0', 'thesis'],
        ]);
        $this->writeCsv('copies.csv', ['title_key', 'copy_number', 'accession_number', 'source', 'photo_verified', 'photos'], [
            ['P020', '1', '', 'photo', '1', 'a'],
        ]);

        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $this->assertSame(0, Book::count());
    }

    public function test_a_call_number_already_used_fails_that_title_only(): void
    {
        $other = Book::forceCreate(['title' => 'Other', 'author' => 'X', 'barcode' => 'GEN-92', 'copies' => 1,
            'status' => 'available', 'collection' => 'Circulation']);
        BookCopy::create(['book_id' => $other->id, 'call_number' => 'G 154.9 .C33 2021 c.2']);

        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $this->assertNull(Book::where('title', 'Heritage tourism')->first());
        $this->assertNotNull(Book::where('title', 'Tales of Korea')->first());
    }

    private function imagesOnlyBatch(array $rows): void
    {
        $this->writeCsv('titles.csv', ['key', 'existing_book_id', 'title', 'cover_file', 'contents_files'], $rows);
        unlink("{$this->dir}/copies.csv");   // --images-only does not need it
    }

    private function thesis(string $barcode, array $extra = []): Book
    {
        return Book::forceCreate(array_merge(['title' => "Thesis {$barcode}", 'author' => 'Someone', 'barcode' => $barcode,
            'copies' => 3, 'status' => 'available', 'collection' => 'Research and Innovation', 'loc_number' => 'X1',
            'publication_year' => 2025, 'research_type' => 'thesis'], $extra));
    }

    public function test_images_only_adds_a_cover_and_contents_to_a_book_without_images(): void
    {
        $book = $this->thesis('THS-901');
        BookCopy::create(['book_id' => $book->id, 'copy_number' => 1]);
        $before = $book->fresh()->only(['title', 'author', 'loc_number', 'publication_year', 'copies', 'research_type']);
        $this->imagesOnlyBatch([['TH1', (string) $book->id, $book->title, 'images/cover1.jpg', 'images/toc1.jpg images/toc2.jpg']]);

        $this->artisan('import:photo-catalog', ['--dir' => $this->dir, '--images-only' => true])->assertSuccessful();

        $book->refresh();
        $this->assertSame("book_covers/book-{$book->id}-cover.jpg", $book->title_cover_image_path);
        $this->assertSame("book_toc/book-{$book->id}-toc-1.jpg", $book->toc_image_path);
        $this->assertSame(["book_toc/book-{$book->id}-toc-2.jpg"], $book->tocImages->pluck('path')->all());
        Storage::disk('public')->assertExists($book->title_cover_image_path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($book->title_cover_image_path));
        $this->assertSame(1400, max($w, $h));                          // resized like the book covers
        $this->assertSame($before, $book->only(array_keys($before)));  // nothing else changed
        $this->assertSame(1, BookCopy::count());                       // no copies added
        $this->assertSame(1, Book::count());
    }

    public function test_images_only_never_replaces_an_existing_cover_or_contents(): void
    {
        $withCover = $this->thesis('THS-902', ['title_cover_image_path' => 'book_covers/mine.jpg']);
        $withToc = $this->thesis('THS-903', ['toc_image_path' => 'book_toc/mine-1.jpg']);
        $withExtraToc = $this->thesis('THS-904');
        \App\Models\BookTocImage::create(['book_id' => $withExtraToc->id, 'path' => 'book_toc/mine-2.jpg']);
        $this->imagesOnlyBatch([
            ['TH2', (string) $withCover->id, '', 'images/cover1.jpg', 'images/toc1.jpg'],
            ['TH3', (string) $withToc->id, '', 'images/cover1.jpg', 'images/toc1.jpg'],
            ['TH4', (string) $withExtraToc->id, '', '', 'images/toc1.jpg'],
        ]);

        $this->artisan('import:photo-catalog', ['--dir' => $this->dir, '--images-only' => true])->assertSuccessful();

        $this->assertSame('book_covers/mine.jpg', $withCover->fresh()->title_cover_image_path);      // kept
        $this->assertSame("book_toc/book-{$withCover->id}-toc-1.jpg", $withCover->fresh()->toc_image_path); // had none
        $this->assertSame("book_covers/book-{$withToc->id}-cover.jpg", $withToc->fresh()->title_cover_image_path);
        $this->assertSame('book_toc/mine-1.jpg', $withToc->fresh()->toc_image_path);                  // kept
        $this->assertNull($withExtraToc->fresh()->toc_image_path);                                    // kept as it was
        $this->assertSame(['book_toc/mine-2.jpg'], $withExtraToc->fresh()->tocImages->pluck('path')->all());
        $this->assertFalse(Storage::disk('public')->exists("book_toc/book-{$withExtraToc->id}-toc-1.jpg"));
    }

    public function test_images_only_needs_an_existing_book_and_dry_run_writes_nothing(): void
    {
        $book = $this->thesis('THS-905');
        $this->imagesOnlyBatch([
            ['TH5', (string) $book->id, '', 'images/cover1.jpg', ''],
            ['TH6', '', 'no book id', 'images/cover1.jpg', ''],
            ['TH7', '99999', 'missing book', 'images/cover1.jpg', ''],
        ]);

        $this->artisan('import:photo-catalog', ['--dir' => $this->dir, '--images-only' => true, '--dry-run' => true])
            ->assertSuccessful();
        $this->assertNull($book->fresh()->title_cover_image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->artisan('import:photo-catalog', ['--dir' => $this->dir, '--images-only' => true])->assertSuccessful();
        $this->assertNotNull($book->fresh()->title_cover_image_path);
        $this->assertSame(1, Book::count());
        $path = collect(glob($this->dir . '/report-2*.csv'))->last();
        $this->assertStringContainsString('existing_book_id is required', file_get_contents($path));
        $lines = array_map(fn ($l) => str_getcsv($l, escape: ''), array_slice(file($path, FILE_IGNORE_NEW_LINES), 1));
        $this->assertSame(['images added', 'failed', 'failed'], array_column($lines, 0));
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir, '--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Book::count());
        $this->assertSame(0, BookCopy::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
