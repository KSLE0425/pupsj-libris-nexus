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

    public function test_running_twice_creates_nothing_new(): void
    {
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir])->assertSuccessful();

        $this->assertSame(3, Book::count());
        $this->assertSame(5, BookCopy::count());
        $this->assertSame(3, Book::where('title', 'Heritage tourism')->value('copies'));
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('import:photo-catalog', ['--dir' => $this->dir, '--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Book::count());
        $this->assertSame(0, BookCopy::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
