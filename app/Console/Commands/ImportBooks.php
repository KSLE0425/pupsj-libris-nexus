<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Models\CollectionType;
use App\Services\BarcodeGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Bulk-imports books from the library's "Book Collections" sheet (.xlsx or .csv).
 *
 *   php artisan import:books "C:\path\Book Collections.xlsx" --dry-run
 *   php artisan import:books "C:\path\Book Collections.xlsx"
 *
 * Every sheet of an .xlsx file is read. Columns are found by their header text,
 * so column order doesn't matter. Cover images and tables of contents are not
 * imported (upload them later from Books Management).
 *
 * Each new book gets the next barcode (BarcodeGenerator), and books in a
 * research collection get at least CollectionType::RESEARCH_MIN_COPIES copies.
 * Research batches with an empty COLLECTION TYPE column need
 * --default-collection="Research and Innovation".
 *
 * Safe to run twice: a row whose title + call number is already in the catalog
 * is skipped as a duplicate.
 */
class ImportBooks extends Command
{
    protected $signature = 'import:books
        {file : Path to the .xlsx or .csv file}
        {--dry-run : Read and validate everything, but save nothing}
        {--default-collection= : Collection type for rows with an empty COLLECTION TYPE (e.g. "Research and Innovation")}';

    protected $description = 'Import books from the Book Collections spreadsheet (.xlsx or .csv)';

    /** Spreadsheet header (normalized) => field. First match wins. */
    private const HEADERS = [
        'title'            => ['TITLE'],
        'author'           => ['AUTHOR(S)', 'AUTHORS', 'AUTHOR'],
        'loc_number'       => ['CALLING NUMBER', 'CALL NUMBER', 'CALL NO.', 'CALL NO'],
        'keywords'         => ['KEYWORDS'],
        'publisher'        => ['PUBLISHER'],
        'publication_year' => ['COPYRIGHT YEAR', 'COPYRIGHT'],
        'isbn'             => ['INTERNATIONAL STANDARD BOOK NUMBER (ISBN) / INTERNATIONAL STANDARD SERIAL NUMBER (ISSN)', 'ISBN'],
        'edition'          => ['EDITION (IF ANY)', 'EDITION'],
        'copies'           => ['NUMBER OF COPIES', 'COPIES'],
        'collection_type'  => ['COLLECTION TYPE'],
    ];

    private array $imported = [];
    private array $skipped = [];
    private array $warnings = [];
    private array $createdTypes = [];
    private array $typeCache = [];

    public function handle(): int
    {
        $path = $this->argument('file');
        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $sheets = $this->readSheets($path);
        $dryRun = (bool) $this->option('dry-run');

        DB::beginTransaction();
        try {
            foreach ($sheets as $sheetName => $rows) {
                $this->importSheet($sheetName, $rows);
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Import failed, nothing was saved: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->report($dryRun);

        return self::SUCCESS;
    }

    /** @return array<string, array<int, array>> sheet name => rows (first row = header) */
    private function readSheets(string $path): array
    {
        $reader = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'csv' ? new CsvReader() : new XlsxReader();
        $reader->open($path);

        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $name = $sheet->getName() ?: 'CSV';
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$name][] = $row->toArray();
            }
        }
        $reader->close();

        return $sheets;
    }

    private function importSheet(string $sheetName, array $rows): void
    {
        if (count($rows) < 2) {
            return;
        }

        $columns = $this->mapHeader(array_shift($rows));
        if (! isset($columns['title'])) {
            $this->warnings[] = "{$sheetName}: no TITLE column found, sheet ignored.";

            return;
        }

        foreach ($rows as $i => $row) {
            $rowRef = "{$sheetName} row " . ($i + 2); // +2: header row and 1-based numbering
            $get = fn (string $field) => isset($columns[$field]) ? $this->clean($row[$columns[$field]] ?? null) : null;

            // Completely empty rows are spreadsheet padding, not books.
            if (collect($row)->every(fn ($v) => $this->clean($v) === null)) {
                continue;
            }

            $title = $get('title');
            if ($title === null) {
                $this->skipped[] = [$rowRef, '(no title)', 'Title is empty (the only required field)'];
                continue;
            }

            $callNumber = $get('loc_number');
            $duplicate = Book::withTrashed()
                ->whereRaw('LOWER(title) = ?', [mb_strtolower($title)])
                ->where(fn ($q) => $callNumber === null ? $q->whereNull('loc_number') : $q->where('loc_number', $callNumber))
                ->exists();
            if ($duplicate) {
                $this->skipped[] = [$rowRef, Str::limit($title, 60), 'Already in the catalog (same title and call number)'];
                continue;
            }

            $type = $this->resolveCollectionType($get('collection_type') ?? $this->option('default-collection'), $rowRef);

            // Research and thesis works are shelved with at least 3 copies.
            $copies = max($this->copies($get('copies'), $rowRef), $type?->minCopies() ?? 1);

            $book = Book::create([
                'title'              => $title,
                'author'             => rtrim($get('author') ?? '', " ,;") ?: 'Unknown Author',
                'loc_number'         => $callNumber,
                'keywords'           => $get('keywords'),
                'publisher'          => $get('publisher'),
                'publication_year'   => $this->year($get('publication_year'), $rowRef),
                'isbn'               => $get('isbn'),
                'edition'            => $get('edition'),
                'copies'             => $copies,
                // Same PREFIX-N scheme as Add Book (R&I -> THS-27, THS-28, ...) so the kiosk can scan it.
                'barcode'            => BarcodeGenerator::next($type?->name),
                'collection_type_id' => $type?->id,
                'collection'         => $type?->name,
                'status'             => 'available',
                // Cover image and table of contents: uploaded later from Books Management.
                'title_cover_image_path' => null,
                'toc_image_path'         => null,
            ]);

            $this->imported[] = [$rowRef, $book->barcode, Str::limit($book->title, 60), $book->copies, $type?->name ?? '—'];
        }
    }

    /** @return array<string, int> field => column index */
    private function mapHeader(array $header): array
    {
        $normalized = array_map(fn ($h) => strtoupper(preg_replace('/\s+/', ' ', trim((string) $h))), $header);
        $columns = [];
        foreach (self::HEADERS as $field => $names) {
            foreach ($names as $name) {
                $index = array_search($name, $normalized, true);
                if ($index !== false) {
                    $columns[$field] = $index;
                    break;
                }
            }
        }

        return $columns;
    }

    /** Trims text and collapses inner whitespace; empty becomes null. Numbers stay numbers. */
    private function clean(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y');
        }
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }

    /** "3", 3, "3.0" and 3.0 all become 3. Empty means 1 copy (the same default as Add Book). */
    private function copies(mixed $value, string $rowRef): int
    {
        if ($value === null) {
            return 1;
        }
        if (! is_numeric($value) || (int) round((float) $value) < 1) {
            $this->warnings[] = "{$rowRef}: NUMBER OF COPIES \"{$value}\" is not a positive number, saved as 1.";

            return 1;
        }

        return (int) round((float) $value);
    }

    private function year(mixed $value, string $rowRef): ?int
    {
        if ($value === null) {
            return null;
        }
        $year = is_numeric($value) ? (int) $value : null;
        if ($year === null || $year < 1800 || $year > (int) date('Y') + 1) {
            $this->warnings[] = "{$rowRef}: COPYRIGHT YEAR \"{$value}\" is not a valid year, left empty.";

            return null;
        }

        return $year;
    }

    /**
     * Finds the collection type for a sheet value, creating it only when nothing fits.
     *  1. Same name, ignoring case and "&" vs "and"   ("research & innovation")
     *  2. The only type whose name starts with it     ("Research" -> "Research and Innovation")
     *  3. Otherwise a new collection type is created.
     */
    private function resolveCollectionType(?string $value, string $rowRef): ?CollectionType
    {
        if ($value === null) {
            return null;
        }
        $key = $this->typeKey($value);
        if (array_key_exists($key, $this->typeCache)) {
            return $this->typeCache[$key];
        }

        $types = CollectionType::whereNull('archived_at')->get();
        $type = $types->first(fn ($t) => $this->typeKey($t->name) === $key);

        if (! $type) {
            $prefixed = $types->filter(fn ($t) => str_starts_with($this->typeKey($t->name), $key . ' '));
            if ($prefixed->count() === 1) {
                $type = $prefixed->first();
                $this->warnings[] = "COLLECTION TYPE \"{$value}\" matched the existing \"{$type->name}\" (first seen at {$rowRef}).";
            }
        }

        if (! $type) {
            $type = CollectionType::create(['name' => $value, 'is_built_in' => false]);
            $this->createdTypes[] = $value;
        }

        return $this->typeCache[$key] = $type;
    }

    private function typeKey(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', str_replace('&', 'and', mb_strtolower($name))));
    }

    private function report(bool $dryRun): void
    {
        $this->newLine();
        $this->info(($dryRun ? '[DRY RUN, nothing saved] ' : '') . 'Imported: ' . count($this->imported) . '   Skipped: ' . count($this->skipped));

        if ($this->imported) {
            $this->table(['Source', 'Barcode', 'Title', 'Copies', 'Collection'], $this->imported);
        }
        if ($this->skipped) {
            $this->warn('Skipped rows:');
            $this->table(['Source', 'Title', 'Reason'], $this->skipped);
        }
        if ($this->createdTypes) {
            $this->warn('New collection types created: ' . implode(', ', array_unique($this->createdTypes)));
        }
        foreach ($this->warnings as $warning) {
            $this->line("  note: {$warning}");
        }
    }
}
