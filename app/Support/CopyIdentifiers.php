<?php

namespace App\Support;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\CollectionType;

/**
 * Uniqueness rules for a copy's accession number, call number and barcode.
 *
 * - Accession number: unique across all copies and books, except that copies
 *   of the same Research and Innovation title may share one.
 * - Call number: unique per copy in every collection. Only checked when the
 *   value is new or changed, so legacy duplicates (e.g. a bare class letter)
 *   can still be saved while they are cleaned up.
 * - Barcode: unique (also enforced by the database).
 */
class CopyIdentifiers
{
    /**
     * Validate copy rows for one title. Each row: [id?, accession_number?, call_number?, barcode?].
     * Returns ["copies.{i}.{field}" => message].
     */
    public static function validate(array $rows, ?Book $book, ?CollectionType $type): array
    {
        $errors = [];
        $isResearch = (bool) $type?->has_research_type;
        $seen = ['accession_number' => [], 'call_number' => [], 'barcode' => []];

        foreach ($rows as $i => $row) {
            $copy = !empty($row['id']) ? BookCopy::find($row['id']) : null;
            $label = 'Copy ' . ($i + 1);

            foreach (['accession_number', 'call_number', 'barcode'] as $field) {
                $value = self::clean($row[$field] ?? null);
                if ($value === null) {
                    continue;
                }
                $key = mb_strtolower($value);

                // Within the submitted rows
                if (isset($seen[$field][$key]) && !($field === 'accession_number' && $isResearch)) {
                    $errors["copies.$i.$field"] = "$label: " . self::name($field) . " \"$value\" is used twice in this form.";
                    continue;
                }
                $seen[$field][$key] = true;

                $message = match ($field) {
                    'accession_number' => self::accessionConflict($value, $book?->id, $isResearch, $copy?->id),
                    'call_number'      => $copy && self::clean($copy->call_number) === $value
                                              ? null // unchanged legacy value
                                              : self::callNumberConflict($value, $copy?->id),
                    'barcode'          => self::barcodeConflict($value, $copy?->id),
                };
                if ($message) {
                    $errors["copies.$i.$field"] = "$label: $message";
                }
            }
        }

        return $errors;
    }

    public static function accessionConflict(string $value, ?int $bookId, bool $isResearch, ?int $ignoreCopyId = null): ?string
    {
        $copy = BookCopy::where('accession_number', $value)
            ->when($ignoreCopyId, fn ($q) => $q->where('id', '!=', $ignoreCopyId))
            ->when($isResearch && $bookId, fn ($q) => $q->where('book_id', '!=', $bookId))
            ->with('book:id,title')
            ->first();
        if ($copy) {
            return "accession number \"$value\" already belongs to " . self::describe($copy) . '.';
        }

        $other = Book::withTrashed()->where('accession_number', $value)
            ->when($bookId, fn ($q) => $q->where('id', '!=', $bookId))
            ->first(['id', 'title']);

        return $other ? "accession number \"$value\" already belongs to \"{$other->title}\" (#{$other->id})." : null;
    }

    public static function callNumberConflict(string $value, ?int $ignoreCopyId = null): ?string
    {
        $copy = BookCopy::where('call_number', $value)
            ->when($ignoreCopyId, fn ($q) => $q->where('id', '!=', $ignoreCopyId))
            ->with('book:id,title')
            ->first();

        return $copy ? "call number \"$value\" already belongs to " . self::describe($copy) . '. Add the copy number, e.g. "c.2".' : null;
    }

    public static function barcodeConflict(string $value, ?int $ignoreCopyId = null): ?string
    {
        $copy = BookCopy::where('barcode', $value)
            ->when($ignoreCopyId, fn ($q) => $q->where('id', '!=', $ignoreCopyId))
            ->with('book:id,title')
            ->first();
        if ($copy) {
            return "barcode \"$value\" already belongs to " . self::describe($copy) . '.';
        }

        return Book::withTrashed()->where('barcode', $value)->exists()
            ? "barcode \"$value\" is a title's barcode; copy barcodes must be different."
            : null;
    }

    /** Call numbers shared by more than one copy (shown as a flag in the Copies tab). */
    public static function duplicateCallNumbers(iterable $callNumbers): array
    {
        $values = collect($callNumbers)->filter()->unique()->values();
        if ($values->isEmpty()) {
            return [];
        }

        return BookCopy::whereIn('call_number', $values)
            ->groupBy('call_number')->havingRaw('COUNT(*) > 1')
            ->pluck('call_number')->map(fn ($v) => mb_strtolower($v))->flip()->all();
    }

    public static function clean($value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function name(string $field): string
    {
        return ['accession_number' => 'accession number', 'call_number' => 'call number', 'barcode' => 'barcode'][$field];
    }

    private static function describe(BookCopy $copy): string
    {
        return '"' . ($copy->book?->title ?? 'a deleted title') . '" ' . $copy->label();
    }
}
