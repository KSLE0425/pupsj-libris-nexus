<?php

namespace App\Services;

use App\Models\Book;

/**
 * The one place that decides a new book's barcode: "<PREFIX>-<next number>",
 * e.g. THS-27. Used by the Add Book suggestion, the spreadsheet import and
 * the import:books command, so they never disagree.
 */
class BarcodeGenerator
{
    public static function prefixFor(?string $collection, ?string $locClass = null): string
    {
        return match ($collection) {
            'Filipiniana'                                 => 'FIL',
            'Library of Congress'                         => 'LoC' . ($locClass ? '-' . $locClass : ''),
            'Thesis Collection', 'Research and Innovation' => 'THS', // R&I is the renamed Thesis Collection
            'Fictions'                                    => 'FIC',
            'Special Collections'                         => 'SPC',
            default                                       => 'GEN',
        };
    }

    public static function next(?string $collection, ?string $locClass = null): string
    {
        $prefix = self::prefixFor($collection, $locClass);

        // Soft-deleted books still hold their barcode (the column is unique), so count them too.
        $last = Book::withTrashed()
            ->where('barcode', 'LIKE', $prefix . '-%')
            ->orderByRaw('LENGTH(barcode) DESC, barcode DESC')
            ->value('barcode');

        $number = ($last && preg_match('/-(\d+)$/', $last, $m)) ? (int) $m[1] + 1 : 1;

        return $prefix . '-' . $number;
    }
}
