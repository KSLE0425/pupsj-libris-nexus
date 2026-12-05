<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookTocImage;
use App\Models\CollectionType;
use App\Models\Course;
use App\Services\BarcodeGenerator;
use App\Support\CopyIdentifiers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Imports the photographed new-acquisitions shelf (Phase 2 of the photo catalog migration).
 *
 *   php artisan import:photo-catalog --dry-run
 *   php artisan import:photo-catalog
 *
 * Reads the files written by tools/photo_import/prepare_import.py (default folder
 * storage/app/photo-import/import):
 *   titles.csv  one row per title    -> books
 *   copies.csv  one row per copy     -> book_copies
 * and copies each title's cover and contents photos to the public disk
 * (book_covers/book-{id}-cover.jpg, book_toc/book-{id}-toc-{n}.jpg).
 *
 * Writes report-YYYYmmdd-His.csv next to the input: every title with its result
 * (created / copies added / already imported / failed), barcode, copies and the
 * points a librarian should review.
 *
 * Safe to run again: a title already in the catalog (same title and call number,
 * or one of its accession numbers already recorded) only gets the copies it is missing.
 * Each title is saved in its own savepoint, so one bad row never blocks the rest.
 */
class ImportPhotoCatalog extends Command
{
    protected $signature = 'import:photo-catalog
        {--dir= : Folder with titles.csv and copies.csv (default: storage/app/photo-import/import)}
        {--image-root= : Folder the cover/contents paths are relative to (default: the nearest folder above --dir with images/)}
        {--dry-run : Validate and count everything, but save nothing}
        {--images-only : Only add images to existing books (existing_book_id): a cover where the book has none, contents pages where it has none; copies.csv is not read and nothing else changes}';

    protected $description = 'Import the photographed book catalog (titles, physical copies, cover and contents images)';

    /** Longest side of the stored cover / contents images, in pixels. */
    private const IMAGE_MAX = 1400;

    private const CONTENTS_LIMIT = 8;

    private array $report = [];

    private array $writtenFiles = [];

    private array $types = [];

    /** @var array<string, int> programs.code => id */
    private array $programs = [];

    public function handle(): int
    {
        $dir = rtrim($this->option('dir') ?: storage_path('app/photo-import/import'), '/\\');
        $dryRun = (bool) $this->option('dry-run');
        $imagesOnly = (bool) $this->option('images-only');
        $this->report = $this->writtenFiles = []; // a second run in the same process starts clean

        foreach ($imagesOnly ? ['titles.csv'] : ['titles.csv', 'copies.csv'] as $file) {
            if (! is_file("{$dir}/{$file}")) {
                $this->error("Missing {$dir}/{$file} - run tools/photo_import/prepare_import.py first.");

                return self::FAILURE;
            }
        }

        $titles = $this->readCsv("{$dir}/titles.csv");
        $copies = $imagesOnly ? collect() : collect($this->readCsv("{$dir}/copies.csv"))->groupBy('title_key');
        // image paths in titles.csv are relative to the batch folder (storage/app/photo-import[/batch-...])
        $imageRoot = rtrim($this->option('image-root') ?: $this->defaultImageRoot($dir), '/\\');

        $this->info(($dryRun ? '[dry run] ' : '') . count($titles) . ' titles, ' . $copies->flatten(1)->count() . ' copies to process.');
        $bar = $this->output->createProgressBar(count($titles));

        DB::beginTransaction();
        try {
            foreach ($titles as $row) {
                $imagesOnly
                    ? $this->addImagesToExisting($row, $imageRoot, $dryRun)
                    : $this->importTitle($row, $copies->get($row['key'], collect())->all(), $imageRoot, $dryRun);
                $bar->advance();
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->deleteWrittenFiles();
            $bar->finish();
            $this->newLine();
            $this->error('Import stopped, nothing was saved: ' . $e->getMessage());

            return self::FAILURE;
        }
        $bar->finish();
        $this->newLine(2);

        $reportPath = $this->writeReport($dir, $dryRun);
        $imagesOnly ? $this->imagesSummary($reportPath, $dryRun) : $this->summary($reportPath, $dryRun);

        return self::SUCCESS;
    }

    private function importTitle(array $row, array $copyRows, string $imageRoot, bool $dryRun): void
    {
        $entry = [
            'result' => '', 'title_key' => $row['key'], 'book_id' => '', 'barcode' => '', 'title' => $row['title'],
            'author' => $row['author'], 'publisher' => $row['publisher'], 'publisher_source' => $row['publisher_source'],
            'collection' => $row['collection'], 'copies_created' => 0, 'accession_numbers' => '', 'call_numbers' => '',
            'cover' => '', 'contents_pages' => 0, 'problem' => '', 'review' => $row['review'] ?? '',
        ];

        try {
            DB::transaction(function () use ($row, $copyRows, $imageRoot, $dryRun, &$entry) {
                $accessions = array_values(array_filter(array_column($copyRows, 'accession_number')));
                $book = $this->findExisting($row, $accessions);

                if ($book === null) {
                    $book = $this->createBook($row, $copyRows);
                    $entry['result'] = 'created';
                }

                $added = $this->addCopies($book, $copyRows, $row, $entry['result'] === 'created');
                if ($entry['result'] === '') {
                    $entry['result'] = $added ? 'copies added' : 'already imported';
                }
                // Ver 42: books.copies is the number of copies on the shelf, counted from the copy rows.
                $book->syncCopyCount();

                $entry['book_id'] = $book->id;
                $entry['barcode'] = $book->barcode;
                $entry['copies_created'] = count($added);
                $entry['accession_numbers'] = implode(' | ', array_filter(array_column($added, 'accession_number')));
                $entry['call_numbers'] = implode(' | ', array_filter(array_column($added, 'call_number')));

                if ($entry['result'] === 'created' && ! $dryRun) {
                    [$entry['cover'], $entry['contents_pages'], $problem] = $this->attachImages($book, $row, $imageRoot);
                    if ($problem) {
                        $entry['problem'] = $problem;
                    }
                } elseif (! $dryRun && ! $book->title_cover_image_path && $this->clean($row['cover_file'] ?? null)) {
                    // An existing book only gets a cover when it has none; nothing else of it is changed.
                    [$entry['cover'], , $problem] = $this->attachImages($book, ['cover_file' => $row['cover_file']], $imageRoot);
                    if ($problem) {
                        $entry['problem'] = $problem;
                    }
                }
            });
        } catch (\Throwable $e) {
            $entry['result'] = 'failed';
            $entry['problem'] = Str::limit($e->getMessage(), 300);
        }

        $this->report[] = $entry;
    }

    /**
     * --images-only: a cover for a book that has none, contents pages for a book that has none.
     * An image the book already has is never replaced; no other field and no copy is touched.
     */
    private function addImagesToExisting(array $row, string $imageRoot, bool $dryRun): void
    {
        $entry = ['result' => '', 'title_key' => $row['key'] ?? '', 'book_id' => $row['existing_book_id'] ?? '',
            'title' => $row['title'] ?? '', 'cover' => '', 'contents_pages' => 0, 'kept' => '', 'problem' => ''];

        try {
            DB::transaction(function () use ($row, $imageRoot, $dryRun, &$entry) {
                $id = $this->clean($row['existing_book_id'] ?? null)
                    ?? throw new \RuntimeException('existing_book_id is required with --images-only');
                $book = Book::findOrFail((int) $id);

                $add = [];
                $kept = [];
                if ($this->clean($row['cover_file'] ?? null) !== null) {
                    if ($book->title_cover_image_path) {
                        $kept[] = 'existing cover';
                    } else {
                        $add['cover_file'] = $row['cover_file'];
                    }
                }
                if ($this->clean($row['contents_files'] ?? null) !== null) {
                    if ($book->toc_image_path || $book->tocImages()->exists()) {
                        $kept[] = 'existing contents pages';
                    } else {
                        $add['contents_files'] = $row['contents_files'];
                    }
                }
                $entry['kept'] = implode('; ', $kept);

                if (! $add) {
                    $entry['result'] = 'nothing to add';

                    return;
                }
                $entry['result'] = 'images added';
                if ($dryRun) {
                    $entry['cover'] = $add['cover_file'] ?? '';
                    $entry['contents_pages'] = min(self::CONTENTS_LIMIT,
                        count(array_filter(explode(' ', $add['contents_files'] ?? ''))));

                    return;
                }
                [$entry['cover'], $entry['contents_pages'], $problem] = $this->attachImages($book, $add, $imageRoot);
                if ($problem) {
                    $entry['problem'] = $problem;
                }
            });
        } catch (\Throwable $e) {
            $entry['result'] = 'failed';
            $entry['problem'] = Str::limit($e->getMessage(), 300);
        }

        $this->report[] = $entry;
    }

    private function imagesSummary(string $reportPath, bool $dryRun): void
    {
        $rows = collect($this->report);
        $added = $rows->where('result', 'images added');
        $this->table(['Result', 'Books', 'Covers', 'Contents pages'], [
            ['Images added', $added->count(), $added->where('cover', '!=', '')->count(), $added->sum('contents_pages')],
            ['Nothing to add (kept what it has)', $rows->where('result', 'nothing to add')->count(), 0, 0],
            ['Failed', $rows->where('result', 'failed')->count(), 0, 0],
        ]);
        $this->line('Existing images kept: ' . $rows->where('kept', '!=', '')->count() . ' books'
            . ($dryRun ? '' : ', image problems: ' . $rows->where('problem', '!=', '')->where('result', '!=', 'failed')->count()));
        foreach ($rows->where('result', 'failed') as $f) {
            $this->warn("Failed {$f['title_key']} (book {$f['book_id']}): {$f['problem']}");
        }
        $this->info("Report: {$reportPath}");
    }

    private function findExisting(array $row, array $accessions): ?Book
    {
        // Decided by tools/photo_import/dedupe_batch.py (title + author / call number), reviewed before import.
        if (($id = $this->clean($row['existing_book_id'] ?? null)) !== null) {
            return Book::findOrFail((int) $id);
        }

        if ($accessions) {
            $copy = BookCopy::whereIn('accession_number', $accessions)->first();
            if ($copy) {
                return $copy->book;
            }
        }

        $call = $this->clean($row['call_number']);

        return Book::query()
            ->whereRaw('LOWER(title) = ?', [mb_strtolower($row['title'])])
            ->where(fn ($q) => $call === null ? $q->whereNull('loc_number') : $q->where('loc_number', $call))
            ->first();
    }

    private function createBook(array $row, array $copyRows): Book
    {
        $type = $this->collectionType($row['collection']);
        $primary = collect($copyRows)->pluck('accession_number')->filter()->first();
        if ($primary && Book::withTrashed()->where('accession_number', $primary)->exists()) {
            $primary = null; // books.accession_number is unique; the copy row still records it
        }

        [$researchType, $courseId] = $this->researchFields($row, $type);

        return Book::create([
            'research_type'      => $researchType,
            'course_id'          => $courseId,
            'title'              => $row['title'],
            'author'             => $this->clean($row['author']) ?? 'Unknown Author',
            'publisher'          => $this->clean($row['publisher']),
            'publication_year'   => $this->year($row['year']),
            'edition'            => $this->clean($row['edition']),
            'isbn'               => $this->clean($row['isbn']),
            'loc_number'         => $this->clean($row['call_number']),
            'accession_number'   => $primary,
            'shelf_location'     => $this->clean($row['shelf_location'] ?? null),
            'collection_type_id' => $type?->id,
            'collection'         => $type?->name,
            'barcode'            => BarcodeGenerator::next($type?->name),
            'copies'             => 0, // set from the copy rows (syncCopyCount)
            'status'             => 'available',
            // optional column; theses go in like the existing R&I titles (not on the New Acquisitions shelf)
            'is_new_acquisition' => ($flag = $this->clean($row['new_acquisition'] ?? null)) === null ? true : (bool) (int) $flag,
            'is_filipino_author' => (bool) $row['fil_author'],
            'is_ph_published'    => (bool) $row['ph_published'],
            'is_ph_subject'      => (bool) $row['ph_subject'],
        ]);
    }

    /**
     * Ver 42: every new copy gets a call number ("<base> c.N" when the title has more than one copy)
     * and a unique barcode (BookCopy hook). Copies of one Research and Innovation title may share an
     * accession number; everywhere else an accession number already on record means the copy is there.
     * A new research title is padded to its minimum (3) copies, as Add Book does.
     *
     * @return array<int, array> the copy rows that were saved
     */
    private function addCopies(Book $book, array $copyRows, array $row, bool $isNew = false): array
    {
        $existing = BookCopy::where('book_id', $book->id)->get();
        $type = $book->collection_type_id ? CollectionType::find($book->collection_type_id) : null;
        $isResearch = (bool) $type?->has_research_type;
        // research titles: how many copies already carry each accession number (they may share one)
        $onRecord = $existing->pluck('accession_number')->filter()->countBy()->all();
        $unnumberedLeft = max(0, collect($copyRows)->where('accession_number', '')->count()
            - $existing->whereNull('accession_number')->count());
        $next = (int) $existing->max('copy_number');
        $added = [];

        $keep = [];
        foreach ($copyRows as $c) {
            $acc = $this->clean($c['accession_number']);
            if ($acc !== null) {
                if (($onRecord[$acc] ?? 0) > 0) {
                    $onRecord[$acc]--;   // this copy is already recorded
                    continue;
                }
                if (! $isResearch && ($this->accessionTaken($acc, $book->id) || in_array($acc, array_column($keep, 'acc'), true))) {
                    continue;
                }
                if ($isResearch && $this->accessionTaken($acc, $book->id, sameBookAllowed: true)) {
                    continue;
                }
            } else {
                if ($unnumberedLeft === 0) {
                    continue;
                }
                $unnumberedLeft--;
            }
            $keep[] = ['acc' => $acc, 'row' => $c];
        }
        if ($isNew && $isResearch) {
            while (count($keep) < $type->minCopies()) {
                $keep[] = ['acc' => null, 'row' => ['accession_number' => '', 'photo_verified' => '', 'photos' => '',
                    'source' => 'research minimum (not photographed)', 'call_number' => '']];
            }
        }

        $total = $existing->count() + count($keep);
        $base = $this->baseCallNumber($book, $existing, $row);

        foreach ($keep as $k) {
            $c = $k['row'];
            $acc = $k['acc'];
            $number = ++$next;
            $call = $this->clean($c['call_number'] ?? null)
                ?? ($base === null ? null : ($total > 1 ? "{$base} c.{$number}" : $base));
            if ($call !== null && ($conflict = CopyIdentifiers::callNumberConflict($call))) {
                throw new \RuntimeException("Copy c.{$number}: {$conflict}");
            }

            $notes = array_filter([
                $c['photo_verified'] ? 'Seen in the shelf photos (' . count(array_filter(explode(' ', $c['photos']))) . ' photos).' : null,
                $acc === null ? 'Accession number not recorded - read it from the book.' : null,
                $number === 1 && ($row['review'] ?? '') !== '' ? 'Review: ' . $row['review'] : null,
            ]);

            BookCopy::create([
                'book_id'          => $book->id,
                'accession_number' => $acc,
                'copy_number'      => $number,
                'call_number'      => $call,
                'status'           => 'available',
                'shelf_location'   => $this->clean($row['shelf_location'] ?? null),
                'source'           => 'photo-import: ' . $c['source'],
                'notes'            => $notes ? Str::limit(implode(' ', $notes), 2000) : null,
            ]);
            $added[] = ['accession_number' => $acc, 'call_number' => $call];
        }

        return $added;
    }

    /** The title's call number without a copy suffix: from its copies, else the book, else the batch row. */
    private function baseCallNumber(Book $book, $existing, array $row): ?string
    {
        $call = $existing->pluck('call_number')->filter()->first()
            ?? $this->clean($book->loc_number)
            ?? $this->clean($row['call_number'] ?? null);

        return $call === null ? null : (trim(preg_replace('/\s+c\.\s*\d+$/i', '', $call)) ?: null);
    }

    /** @return array{0: string, 1: int, 2: ?string} cover path, contents pages stored, problem */
    private function attachImages(Book $book, array $row, string $imageRoot): array
    {
        $problems = [];
        $cover = '';
        if ($file = $this->clean($row['cover_file'] ?? null)) {
            $path = "book_covers/book-{$book->id}-cover.jpg";
            if ($this->storeImage("{$imageRoot}/{$file}", $path)) {
                $book->title_cover_image_path = $cover = $path;
            } else {
                $problems[] = "cover image {$file} could not be read";
            }
        }

        $pages = 0;
        $files = array_slice(array_filter(explode(' ', $row['contents_files'] ?? '')), 0, self::CONTENTS_LIMIT);
        foreach ($files as $file) {
            $path = 'book_toc/book-' . $book->id . '-toc-' . ($pages + 1) . '.jpg';
            if (! $this->storeImage("{$imageRoot}/{$file}", $path)) {
                $problems[] = "contents image {$file} could not be read";
                continue;
            }
            $pages++;
            if ($pages === 1) {
                $book->toc_image_path = $path;
            } else {
                BookTocImage::create(['book_id' => $book->id, 'path' => $path]);
            }
        }
        $book->save();

        return [$cover, $pages, $problems ? implode('; ', $problems) : null];
    }

    /** Copies a photo to the public disk as a JPEG no larger than IMAGE_MAX on its longest side. */
    private function storeImage(string $source, string $target): bool
    {
        if (! is_file($source) || ! ($img = @imagecreatefromjpeg($source))) {
            return false;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::IMAGE_MAX / max($w, $h));
        if ($scale < 1) {
            $resized = imagescale($img, (int) round($w * $scale), (int) round($h * $scale), IMG_BICUBIC);
            imagedestroy($img);
            $img = $resized;
        }
        ob_start();
        imagejpeg($img, null, 82);
        $bytes = ob_get_clean();
        imagedestroy($img);

        Storage::disk('public')->put($target, $bytes);
        $this->writtenFiles[] = $target;

        return true;
    }

    /**
     * The batch folder holding images/: --dir is <batch>/import, or <batch>/import/ready when the
     * files come from dedupe_batch.py, so look up to three folders above it.
     */
    private function defaultImageRoot(string $dir): string
    {
        for ($d = dirname($dir), $i = 0; $i < 3; $d = dirname($d), $i++) {
            if (is_dir("{$d}/images")) {
                return $d;
            }
        }

        return dirname($dir);
    }

    private function deleteWrittenFiles(): void
    {
        foreach ($this->writtenFiles as $path) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * The accession number is already recorded on a copy or another book. With $sameBookAllowed
     * (research titles) only copies of other books count: one title's copies may share a number.
     */
    private function accessionTaken(string $acc, int $bookId, bool $sameBookAllowed = false): bool
    {
        return BookCopy::where('accession_number', $acc)
                ->when($sameBookAllowed, fn ($q) => $q->where('book_id', '!=', $bookId))->exists()
            || Book::withTrashed()->where('accession_number', $acc)->where('id', '!=', $bookId)->exists();
    }

    /**
     * Optional titles.csv columns for Research and Innovation works: research_type (capstone / thesis)
     * and program (a programs.code, e.g. BSIT). An unknown value fails that title instead of guessing.
     *
     * @return array{0: ?string, 1: ?int}
     */
    private function researchFields(array $row, ?CollectionType $type): array
    {
        $researchType = $this->clean($row['research_type'] ?? null);
        $code = $this->clean($row['program'] ?? null);
        if ($researchType === null && $code === null) {
            return [null, null];
        }
        if (! $type?->has_research_type) {
            throw new \RuntimeException('research_type / program are only for a research collection, not ' . ($type?->name ?? 'none'));
        }
        if ($researchType !== null) {
            $researchType = strtolower($researchType);
            if (! in_array($researchType, ['capstone', 'thesis'], true)) {
                throw new \RuntimeException("Unknown research type '{$researchType}' (capstone or thesis)");
            }
        }
        $courseId = null;
        if ($code !== null) {
            $courseId = $this->programs[$code] ??= Course::where('code', $code)->value('id')
                ?? throw new \RuntimeException("No program with code '{$code}' in the programs table");
        }

        return [$researchType, $courseId];
    }

    private function collectionType(?string $name): ?CollectionType
    {
        $name = $this->clean($name) ?? 'Circulation';

        return $this->types[$name] ??= CollectionType::where('name', $name)->first();
    }

    private function year(?string $value): ?int
    {
        $y = (int) $this->clean($value);

        return ($y >= 1901 && $y <= 2155) ? $y : null; // MySQL YEAR range
    }

    private function clean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** @return array<int, array<string, string>> */
    private function readCsv(string $path): array
    {
        $fh = fopen($path, 'r');
        $header = fgetcsv($fh, escape: '');
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]); // UTF-8 BOM
        $rows = [];
        while (($line = fgetcsv($fh, escape: '')) !== false) {
            if ($line === [null]) {
                continue;
            }
            $rows[] = array_combine($header, array_pad($line, count($header), ''));
        }
        fclose($fh);

        return $rows;
    }

    private function writeReport(string $dir, bool $dryRun): string
    {
        $path = $dir . '/report-' . ($dryRun ? 'dry-run-' : '') . now()->format('Ymd-His') . '.csv';
        $fh = fopen($path, 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array_keys($this->report[0] ?? ['result' => '']), escape: '');
        foreach ($this->report as $r) {
            fputcsv($fh, $r, escape: '');
        }
        fclose($fh);

        return $path;
    }

    private function summary(string $reportPath, bool $dryRun): void
    {
        $rows = collect($this->report);
        $count = fn (string $result) => $rows->where('result', $result)->count();

        $this->table(['Result', 'Titles', 'Copies'], [
            ['Books created', $count('created'), $rows->where('result', 'created')->sum('copies_created')],
            ['Copies added to an existing book', $count('copies added'), $rows->where('result', 'copies added')->sum('copies_created')],
            ['Already imported (nothing to do)', $count('already imported'), 0],
            ['Failed', $count('failed'), 0],
        ]);

        if (! $dryRun) {
            $this->line('Covers attached: ' . $rows->where('cover', '!=', '')->count()
                . ', contents pages: ' . $rows->sum('contents_pages')
                . ', image problems: ' . $rows->where('problem', '!=', '')->where('result', '!=', 'failed')->count());
            $this->line('Titles flagged for review: ' . $rows->where('review', '!=', '')->count());
        }
        foreach ($rows->where('result', 'failed') as $f) {
            $this->warn("Failed {$f['title_key']} {$f['title']}: {$f['problem']}");
        }
        $this->line('Books in the catalog now: ' . Book::count() . ' titles, '
            . Book::sum('copies') . ' copies on the shelf, ' . BookCopy::count() . ' copy records.');
        $this->info("Report: {$reportPath}");
    }
}
