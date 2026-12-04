<?php

namespace App\Services;

use App\Models\Book;
use App\Models\CollectionType;
use App\Models\Course;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookImportService
{
    /**
     * Parse and validate an uploaded CSV or Excel file.
     */
    public function preview(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, ['csv', 'txt', 'xlsx'])) {
            return [
                'valid' => false,
                'errors' => [['row' => 0, 'field' => 'file', 'message' => 'Unsupported file format. Please upload a CSV (.csv) or Excel (.xlsx) file.']],
            ];
        }

        try {
            $rawRows = match ($extension) {
                'xlsx' => $this->parseXlsx($file->getRealPath()),
                default => $this->parseCsv($file->getRealPath()),
            };
        } catch (\Throwable $e) {
            return [
                'valid' => false,
                'errors' => [['row' => 0, 'field' => 'file', 'message' => 'Failed to parse file: ' . $e->getMessage()]],
            ];
        }

        if (empty($rawRows)) {
            return [
                'valid' => false,
                'errors' => [['row' => 0, 'field' => 'file', 'message' => 'The uploaded file is empty or contains only header columns.']],
            ];
        }

        // Validate rows and aggregate duplicates
        $validation = $this->validateAndNormalize($rawRows);

        return $validation;
    }

    /** What to do when an imported row matches a book already in the catalog (same ISBN or title). */
    public const DUPLICATE_SKIP   = 'skip';        // leave the existing book alone
    public const DUPLICATE_ADD    = 'add_copies';  // add the row's copies to the existing book (previous behaviour)
    public const DUPLICATE_UPDATE = 'update';      // overwrite the existing book's details with the file's values
    public const DUPLICATE_MODES  = [self::DUPLICATE_SKIP, self::DUPLICATE_ADD, self::DUPLICATE_UPDATE];

    /**
     * Import the validated, grouped rows from preview().
     *
     *  - A row matches an existing book by ISBN, then title (case-insensitive),
     *    then a real accession number. $duplicateMode decides what happens then.
     *  - New books get the file's copies; if the file has none, $defaultCopies;
     *    if that is blank too, the collection's minimum (3 for research, else 1).
     *    Research books never get fewer than CollectionType::RESEARCH_MIN_COPIES.
     *  - New books get an ACC- placeholder when the file has no accession number,
     *    and the next PREFIX-N barcode (BarcodeGenerator).
     */
    public function executeImport(
        array $groupedBooks,
        ?string $adminUser = 'Admin',
        string $duplicateMode = self::DUPLICATE_ADD,
        ?int $defaultCopies = null
    ): array {
        if (!in_array($duplicateMode, self::DUPLICATE_MODES, true)) {
            throw new \InvalidArgumentException("Unknown duplicate mode \"{$duplicateMode}\".");
        }

        return DB::transaction(function () use ($groupedBooks, $adminUser, $duplicateMode, $defaultCopies) {
            $counts = ['imported' => 0, 'copies_added' => 0, 'updated' => 0, 'skipped' => 0];
            $totalCopiesAdded = 0;
            $types = CollectionType::whereNull('archived_at')->get();

            foreach ($groupedBooks as $item) {
                $collName   = trim((string) ($item['collection'] ?? '')) ?: null;
                $type       = $collName ? $types->first(fn ($t) => strcasecmp($t->name, $collName) === 0) : null;
                $fileCopies = isset($item['copies']) && is_numeric($item['copies']) ? max(1, (int) $item['copies']) : null;

                $existingBook = $this->findExistingBook($item);

                if ($existingBook) {
                    if ($duplicateMode === self::DUPLICATE_SKIP) {
                        $counts['skipped']++;
                        continue;
                    }

                    if ($duplicateMode === self::DUPLICATE_UPDATE) {
                        $this->overwriteExistingBook($existingBook, $item, $type, $fileCopies, $adminUser);
                        $counts['updated']++;
                        continue;
                    }

                    // DUPLICATE_ADD: add this row's copies (1 when the file doesn't say) to the shelf count.
                    $copies = $fileCopies ?? 1;
                    $this->addCopiesToExistingBook($existingBook, $item, $copies, $adminUser);
                    $counts['copies_added']++;
                    $totalCopiesAdded += $copies;
                    continue;
                }

                // Brand new book. Copies: the file's count, else the admin's default, else the
                // collection minimum; research works never go below 3.
                $minimum = $type?->minCopies() ?? 1;
                $copies  = max($fileCopies ?? $defaultCopies ?? $minimum, $minimum);

                $book = Book::create([
                    'title'              => $item['title'],
                    'author'             => $item['author'] ?? 'Unknown',
                    'isbn'               => $item['isbn'] ?? null,
                    'accession_number'   => $this->accessionFor($item),
                    'loc_number'         => $item['call_number'] ?? $item['loc_number'] ?? null,
                    'barcode'            => $item['barcode'] ?? BarcodeGenerator::next($type?->name ?? $collName),
                    'collection'         => $type?->name ?? $collName,
                    'collection_type_id' => $type?->id,
                    'shelf_location'     => $item['shelf_location'] ?? null,
                    'publisher'          => $item['publisher'] ?? null,
                    'publication_year'   => $item['publication_year'] ?? null,
                    'edition'            => $item['edition'] ?? null,
                    'copies'             => $copies,
                    'subject'            => $item['subject'] ?? null,
                    'status'             => 'available',
                    'is_new_acquisition' => true,
                ]);
                $book->ensureCopyRows(); // one book_copies row per copy

                $counts['imported']++;
                $totalCopiesAdded += $copies;

                AuditLogger::log('book_imported', 'Imported book "' . $book->title . '" with ' . $copies . ' copies (Acc: ' . $book->accession_number . ')', [
                    'book_id'          => $book->id,
                    'affected_book'    => $book->title,
                    'accession_number' => $book->accession_number,
                    'copies'           => $copies,
                    'imported_by'      => $adminUser,
                ], 'books');
            }

            return [
                'success'            => true,
                'duplicate_mode'     => $duplicateMode,
                'imported_titles'    => $counts['imported'],
                'updated_titles'     => $counts['copies_added'] + $counts['updated'],
                'copies_added_titles'=> $counts['copies_added'],
                'overwritten_titles' => $counts['updated'],
                'skipped_titles'     => $counts['skipped'],
                'total_copies_added' => $totalCopiesAdded,
                'message'            => $this->importSummary($counts, $totalCopiesAdded),
            ];
        });
    }

    /** Same matching as before: ISBN (raw or digits only), then exact title, then a real accession number. */
    protected function findExistingBook(array $item): ?Book
    {
        $isbn = !empty($item['isbn']) ? trim($item['isbn']) : null;
        if ($isbn) {
            $cleanIsbn = preg_replace('/[^0-9X]/i', '', $isbn);
            $book = Book::where(function ($q) use ($isbn, $cleanIsbn) {
                $q->where('isbn', $isbn);
                if (!empty($cleanIsbn) && $cleanIsbn !== $isbn) {
                    $q->orWhere('isbn', $cleanIsbn);
                }
            })->first();
            if ($book) {
                return $book;
            }
        }

        if (!empty($item['title'])) {
            $book = Book::whereRaw('LOWER(TRIM(title)) = ?', [strtolower(trim($item['title']))])->first();
            if ($book) {
                return $book;
            }
        }

        $accession = trim((string) ($item['accession_number'] ?? ''));
        if ($accession !== '' && !str_starts_with($accession, 'ACC-')) {
            return Book::where('accession_number', $accession)->first();
        }

        return null;
    }

    /** The file's accession number, or a unique ACC-XXXXXXXX placeholder. */
    protected function accessionFor(array $item): string
    {
        $accession = trim((string) ($item['accession_number'] ?? ''));
        if ($accession !== '') {
            return $accession;
        }
        do {
            $accession = 'ACC-' . strtoupper(Str::random(8));
        } while (Book::withTrashed()->where('accession_number', $accession)->exists());

        return $accession;
    }

    /** "Add as a new copy": raise the shelf count and fill in details the record is missing. */
    protected function addCopiesToExistingBook(Book $book, array $item, int $copies, ?string $adminUser): void
    {
        $book->copies = (int) ($book->copies ?? 0) + $copies;
        if ($book->copies > 0 && !in_array($book->status, ['condemned', 'archived'])) {
            $book->status = 'available';
        }

        if (empty($book->accession_number) && !empty($item['accession_number'])) {
            $book->accession_number = $item['accession_number'];
        }
        foreach (['isbn', 'shelf_location', 'publisher', 'publication_year', 'edition', 'subject'] as $field) {
            if (empty($book->{$field}) && !empty($item[$field])) {
                $book->{$field} = $item[$field];
            }
        }
        if (empty($book->loc_number) && (!empty($item['call_number']) || !empty($item['loc_number']))) {
            $book->loc_number = $item['call_number'] ?? $item['loc_number'];
        }
        $book->save();
        $book->ensureCopyRows();

        AuditLogger::log('book_copy_added', 'Added ' . $copies . ' copy/copies to existing book "' . $book->title . '" (Acc: ' . ($book->accession_number ?? 'N/A') . ', Total Copies: ' . $book->copies . ')', [
            'book_id'          => $book->id,
            'affected_book'    => $book->title,
            'accession_number' => $book->accession_number,
            'copies_added'     => $copies,
            'total_copies'     => $book->copies,
            'imported_by'      => $adminUser,
        ], 'books');
    }

    /**
     * "Overwrite / update": every value the file provides replaces the record's
     * value. Blank cells never erase existing data, and the accession number and
     * barcode stay as they are (they identify the physical book).
     *
     * `copies` is the number on the shelf (borrowing lowers it), so a copies value
     * in the file is read as copies owned: copies on loan are subtracted.
     */
    protected function overwriteExistingBook(Book $book, array $item, ?CollectionType $type, ?int $fileCopies, ?string $adminUser): void
    {
        $values = [
            'title'            => $item['title'] ?? null,
            'author'           => $item['author'] ?? null,
            'isbn'             => $item['isbn'] ?? null,
            'loc_number'       => $item['call_number'] ?? $item['loc_number'] ?? null,
            'shelf_location'   => $item['shelf_location'] ?? null,
            'publisher'        => $item['publisher'] ?? null,
            'publication_year' => $item['publication_year'] ?? null,
            'edition'          => $item['edition'] ?? null,
            'subject'          => $item['subject'] ?? null,
        ];
        $changes = array_filter($values, fn ($v) => $v !== null && trim((string) $v) !== '');

        if ($type) {
            $changes['collection_type_id'] = $type->id;
            $changes['collection']         = $type->name;
        }
        if (empty($book->accession_number) && !empty($item['accession_number'])) {
            $changes['accession_number'] = $item['accession_number'];
        }
        if ($fileCopies !== null) {
            $onLoan = $book->usages()->where('status', 'active')->count();
            $changes['copies'] = max(0, $fileCopies - $onLoan);
            if ($changes['copies'] > 0 && !in_array($book->status, ['condemned', 'archived'])) {
                $changes['status'] = 'available';
            }
        }

        $before = $book->only(array_keys($changes));
        $book->fill($changes)->save();
        $book->ensureCopyRows();

        AuditLogger::log('book_import_updated', 'Updated existing book "' . $book->title . '" from an import file', [
            'book_id'       => $book->id,
            'affected_book' => $book->title,
            'changed'       => array_keys(array_diff_assoc(array_map('strval', $changes), array_map('strval', $before))),
            'imported_by'   => $adminUser,
        ], 'books');
    }

    protected function importSummary(array $counts, int $totalCopiesAdded): string
    {
        $parts = ["{$counts['imported']} new title(s) imported"];
        if ($counts['copies_added']) {
            $parts[] = "{$counts['copies_added']} existing title(s) got extra copies";
        }
        if ($counts['updated']) {
            $parts[] = "{$counts['updated']} existing title(s) updated";
        }
        if ($counts['skipped']) {
            $parts[] = "{$counts['skipped']} duplicate(s) skipped";
        }

        return implode(', ', $parts) . " ({$totalCopiesAdded} copies added).";
    }

    /**
     * Validate each row strictly; reject if any error exists.
     *
     * Accession-number rules:
     *  • "N/A", empty, or null  → treated as absent; an ACC-{random} placeholder
     *    will be assigned at import time so the unique constraint is never hit.
     *  • A real value that appears more than once IN the file → duplicate handled
     *    by assigning an ACC- placeholder to later rows.
     *  • A real value that already exists IN the database → flagged for update
     *    instead of failing.
     */
    protected function validateAndNormalize(array $rawRows): array
    {
        $errors = [];
        $normalized = [];
        $seenAccessionsInFile = [];
        $existingAccessionsInDb = Book::whereNotNull('accession_number')->pluck('id', 'accession_number')->toArray();

        // Sentinels that mean "no real accession number"
        $emptyLike = ['n/a', 'na', 'none', 'null', '-', '—', 'tba', 'tbd', ''];

        // Existing book titles and ISBNs for duplicate detection
        $existingTitlesInDb = Book::pluck('id', 'title')->mapWithKeys(fn($id, $t) => [strtolower(trim($t)) => $id])->toArray();
        $existingIsbnsInDb = Book::whereNotNull('isbn')->where('isbn', '!=', '')->pluck('id', 'isbn')->mapWithKeys(fn($id, $i) => [trim($i) => $id])->toArray();

        foreach ($rawRows as $idx => $row) {
            $rowNum = $idx + 2; // account for header (1-indexed)

            $title = trim($row['title'] ?? '');
            if ($title === '') {
                $errors[] = [
                    'row'     => $rowNum,
                    'field'   => 'title',
                    'message' => 'Book Title is required.',
                ];
                continue;
            }

            $accNum    = trim($row['accession_number'] ?? '');
            $isBlank   = in_array(strtolower($accNum), $emptyLike, true);
            $dbDup     = false;

            if ($isBlank) {
                // Treat N/A / empty as "no accession" – will auto-generate ACC- placeholder
                $accNum = '';
            } else {
                // Duplicate within the same file → reassign an ACC- placeholder for this row
                if (isset($seenAccessionsInFile[$accNum])) {
                    $accNum = ''; // will get an ACC- value at import
                } else {
                    $seenAccessionsInFile[$accNum] = $rowNum;
                }

                // Already in DB → mark for upsert, not a blocking error
                if ($accNum !== '' && isset($existingAccessionsInDb[$accNum])) {
                    $dbDup = true;
                }
            }

            $isbn = trim($row['isbn'] ?? '');
            $cleanIsbn = '';
            if ($isbn !== '') {
                $cleanIsbn = preg_replace('/[^0-9X]/i', '', $isbn);
                if (strlen($cleanIsbn) !== 10 && strlen($cleanIsbn) !== 13) {
                    $errors[] = [
                        'row'     => $rowNum,
                        'field'   => 'isbn',
                        'message' => "Invalid ISBN format \"{$isbn}\". Must be 10 or 13 digits.",
                    ];
                }
            }

            $pubYear = trim($row['publication_year'] ?? '');
            if ($pubYear !== '' && (!is_numeric($pubYear) || (int) $pubYear < 1000 || (int) $pubYear > (int) date('Y') + 5)) {
                $errors[] = [
                    'row'     => $rowNum,
                    'field'   => 'publication_year',
                    'message' => "Invalid publication year \"{$pubYear}\".",
                ];
            }

            // null = the file doesn't say; the import's "Default copies" setting decides later.
            $copies = isset($row['copies']) && is_numeric($row['copies']) ? max(1, (int) $row['copies']) : null;

            // Check if title or ISBN already exists in DB
            $isExistingBookInDb = false;
            if ($isbn !== '' && (isset($existingIsbnsInDb[$isbn]) || isset($existingIsbnsInDb[$cleanIsbn]))) {
                $isExistingBookInDb = true;
            } elseif (isset($existingTitlesInDb[strtolower($title)])) {
                $isExistingBookInDb = true;
            } elseif ($dbDup) {
                $isExistingBookInDb = true;
            }

            $normalized[] = [
                'row_index'        => $rowNum,
                'title'            => $title,
                'author'           => trim($row['author'] ?? '') ?: null, // "Unknown" is filled in for new books only
                'isbn'             => $isbn ?: null,
                'accession_number' => $accNum ?: null, // empty string → null → auto ACC- at import
                'db_duplicate'     => $dbDup,
                'is_existing_book' => $isExistingBookInDb,
                'collection'       => trim($row['collection'] ?? '') ?: null,
                'shelf_location'   => trim($row['shelf_location'] ?? '') ?: null,
                'call_number'      => trim($row['call_number'] ?? '') ?: null,
                'publisher'        => trim($row['publisher'] ?? '') ?: null,
                'publication_year' => $pubYear ?: null,
                'edition'          => trim($row['edition'] ?? '') ?: null,
                'copies'           => $copies,
                'subject'          => trim($row['subject'] ?? '') ?: null,
            ];
        }

        if (!empty($errors)) {
            return [
                'valid'       => false,
                'errors'      => $errors,
                'total_rows'  => count($rawRows),
                'error_count' => count($errors),
            ];
        }

        // Group rows that share the same Title and ISBN (or Title and Author) into one book record with multiple copies
        $grouped = [];
        foreach ($normalized as $bookItem) {
            $key = strtolower(trim($bookItem['title'])) . '|' . strtolower(trim($bookItem['isbn'] ?? $bookItem['author']));
            if (!isset($grouped[$key])) {
                $grouped[$key] = $bookItem;
            } else {
                // Several rows for one title list its copies one by one: a row without
                // a copies value counts as one copy.
                $grouped[$key]['copies'] = ($grouped[$key]['copies'] ?? 1) + ($bookItem['copies'] ?? 1);
                if (!empty($bookItem['is_existing_book'])) {
                    $grouped[$key]['is_existing_book'] = true;
                }
                // Retain the first accession number for this title; do not concatenate
                if (empty($grouped[$key]['accession_number']) && !empty($bookItem['accession_number'])) {
                    $grouped[$key]['accession_number'] = $bookItem['accession_number'];
                }
            }
        }

        $groupedList = array_values($grouped);

        return [
            'valid'                => true,
            'errors'               => [],
            'total_rows'           => count($rawRows),
            'unique_titles_count'  => count($grouped),
            'total_copies_count'   => array_sum(array_map(fn ($b) => $b['copies'] ?? 0, $groupedList)),
            'existing_count'       => count(array_filter($groupedList, fn ($b) => !empty($b['is_existing_book']))),
            'default_copies_count' => count(array_filter($groupedList, fn ($b) => $b['copies'] === null)),
            'grouped_books'        => array_values($grouped),
            'preview_sample'       => array_slice(array_values($grouped), 0, 10),
        ];
    }

    /**
     * Parse CSV files with header mapping.
     */
    protected function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (!$handle) {
            throw new \RuntimeException("Unable to open CSV file.");
        }

        // Detect delimiter
        $firstLine = fgets($handle);
        rewind($handle);
        $delimiter = str_contains($firstLine, "\t") ? "\t" : (str_contains($firstLine, ';') ? ';' : ',');

        // Read header
        $headerRaw = fgetcsv($handle, 0, $delimiter);
        if (!$headerRaw) {
            fclose($handle);
            return [];
        }

        // Clean UTF-8 BOM
        $headerRaw[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headerRaw[0]);
        $headers = array_map([$this, 'normalizeHeader'], $headerRaw);

        $rows = [];
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (empty(array_filter($data, fn($v) => trim($v) !== ''))) {
                continue; // skip empty line
            }
            $row = [];
            foreach ($headers as $idx => $headerKey) {
                if ($headerKey) {
                    $row[$headerKey] = isset($data[$idx]) ? trim($data[$idx]) : '';
                }
            }
            if (!empty($row)) {
                $rows[] = $row;
            }
        }

        fclose($handle);
        return $rows;
    }

    /**
     * Pure PHP XLSX (PKZip + XML) parser without requiring ext-zip.
     */
    protected function parseXlsx(string $path): array
    {
        $zipData = file_get_contents($path);
        if (!$zipData) {
            throw new \RuntimeException("Unable to read Excel file contents.");
        }

        $entries = $this->extractZipEntries($zipData);

        // Read Shared Strings
        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $xml = simplexml_load_string($entries['xl/sharedStrings.xml']);
            if ($xml && isset($xml->si)) {
                foreach ($xml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string) $r->t;
                        }
                        $sharedStrings[] = $text;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        // Read Sheet 1
        $sheetXmlContent = $entries['xl/worksheets/sheet1.xml'] ?? $entries['xl/worksheets/sheet0.xml'] ?? null;
        if (!$sheetXmlContent) {
            // Find first sheet XML
            foreach ($entries as $filename => $content) {
                if (preg_match('#xl/worksheets/sheet\d+\.xml#i', $filename)) {
                    $sheetXmlContent = $content;
                    break;
                }
            }
        }

        if (!$sheetXmlContent) {
            throw new \RuntimeException("No worksheet data found in Excel workbook.");
        }

        $sheetXml = simplexml_load_string($sheetXmlContent);
        if (!$sheetXml || !isset($sheetXml->sheetData->row)) {
            return [];
        }

        $parsedRows = [];
        foreach ($sheetXml->sheetData->row as $r) {
            $rowCells = [];
            foreach ($r->c as $c) {
                $type = (string) $c['t'];
                $val = (string) $c->v;
                if ($type === 's' && isset($sharedStrings[(int) $val])) {
                    $val = $sharedStrings[(int) $val];
                }
                $rowCells[] = trim($val);
            }
            $parsedRows[] = $rowCells;
        }

        if (empty($parsedRows)) {
            return [];
        }

        // First row is header
        $headerRaw = array_shift($parsedRows);
        $headers = array_map([$this, 'normalizeHeader'], $headerRaw);

        $result = [];
        foreach ($parsedRows as $data) {
            if (empty(array_filter($data, fn($v) => trim($v) !== ''))) {
                continue;
            }
            $row = [];
            foreach ($headers as $idx => $headerKey) {
                if ($headerKey) {
                    $row[$headerKey] = isset($data[$idx]) ? trim($data[$idx]) : '';
                }
            }
            if (!empty($row)) {
                $result[] = $row;
            }
        }

        return $result;
    }

    /**
     * Map header column string to database field name.
     */
    protected function normalizeHeader(string $header): ?string
    {
        $clean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '_', $header)));

        $map = [
            'title'            => ['title', 'book_title', 'name', 'pamagat'],
            'author'           => ['author', 'authors', 'writer', 'creator', 'may_akda'],
            'isbn'             => ['isbn', 'isbn_10', 'isbn_13', 'isbn10', 'isbn13', 'standard_number'],
            'accession_number' => ['accession_number', 'accession', 'acc_no', 'acc_num', 'accession_no'],
            'collection'       => ['collection', 'collection_type', 'category', 'section'],
            'shelf_location'   => ['shelf_location', 'shelf', 'location', 'rack'],
            'call_number'      => ['call_number', 'call_no', 'loc_number', 'loc_class'],
            'publisher'        => ['publisher', 'publishing_house', 'press'],
            'publication_year' => ['publication_year', 'year', 'pub_year', 'year_published', 'date_published'],
            'edition'          => ['edition', 'ed'],
            'copies'           => ['copies', 'copy_count', 'quantity', 'qty'],
            'subject'          => ['subject', 'subjects', 'topic', 'genre', 'tags'],
        ];

        foreach ($map as $field => $synonyms) {
            if ($clean === $field || in_array($clean, $synonyms, true)) {
                return $field;
            }
            foreach ($synonyms as $syn) {
                if (str_contains($clean, $syn)) {
                    return $field;
                }
            }
        }

        return null;
    }

    /**
     * Extract files from raw zip bytes using standard PKZip spec + gzinflate.
     */
    protected function extractZipEntries(string $zipData): array
    {
        $entries = [];
        $pos = 0;
        $len = strlen($zipData);

        while ($pos < $len - 4) {
            $sig = substr($zipData, $pos, 4);
            if ($sig !== "\x50\x4b\x03\x04") { // Local File Header signature
                break;
            }

            $method = unpack('v', substr($zipData, $pos + 8, 2))[1];
            $compSize = unpack('V', substr($zipData, $pos + 18, 4))[1];
            $nameLen = unpack('v', substr($zipData, $pos + 26, 2))[1];
            $extraLen = unpack('v', substr($zipData, $pos + 28, 2))[1];

            $name = substr($zipData, $pos + 30, $nameLen);
            $dataStart = $pos + 30 + $nameLen + $extraLen;
            $data = substr($zipData, $dataStart, $compSize);

            if ($method === 0) { // Stored
                $entries[$name] = $data;
            } elseif ($method === 8 && function_exists('gzinflate')) { // Deflated
                $decompressed = @gzinflate($data);
                if ($decompressed !== false) {
                    $entries[$name] = $decompressed;
                }
            }

            $pos = $dataStart + $compSize;
        }

        return $entries;
    }
}
