<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookUsage;
use App\Exceptions\CopyUnavailableException;

/**
 * Borrowing and returning at the level of the physical copy.
 *
 * books.copies still means "copies on the shelf"; it is recomputed from the
 * copies' statuses after every change. Titles with no copy rows (should not
 * exist after the Ver 42 backfill) fall back to the old +1/-1 counter.
 */
class CopyCirculation
{
    /**
     * Resolve a scanned value to [Book|null, BookCopy|null, string $plainInput].
     * Accepts an encrypted QR (COPY:{id} or BOOK:{id}), a copy barcode,
     * a book barcode or a numeric book id.
     */
    public static function resolveScan(string $raw): array
    {
        $input = trim(QrCryptoService::decrypt($raw));

        if (preg_match('/^COPY:\s*(\d+)$/i', $input, $m)) {
            $copy = BookCopy::find((int) $m[1]);
            return [$copy?->book, $copy, $input];
        }
        if (preg_match('/^BOOK:\s*(.+)$/i', $input, $m)) {
            $input = trim($m[1]);
        }
        if ($input === '') {
            return [null, null, $input];
        }

        if ($copy = BookCopy::where('barcode', $input)->first()) {
            return [$copy->book, $copy, $input];
        }

        $book = Book::where('barcode', $input)->first()
            ?? (ctype_digit($input) ? Book::find((int) $input) : null);

        return [$book, null, $input];
    }

    /** The first copy of this title that is on the shelf. */
    public static function availableCopy(Book $book): ?BookCopy
    {
        return BookCopy::where('book_id', $book->id)
            ->where('status', 'available')
            ->orderBy('copy_number')->orderBy('id')
            ->lockForUpdate()
            ->first();
    }

    /** Whether the title has copy rows at all. */
    public static function tracksCopies(Book $book): bool
    {
        return BookCopy::where('book_id', $book->id)->exists();
    }

    /**
     * Put a copy on loan for this usage. With no copy given (an old book-level
     * label, a web borrow), the first available copy is used.
     *
     * @throws CopyUnavailableException when the given copy is not on the shelf, or no copy is.
     */
    public static function checkout(BookUsage $usage, ?BookCopy $copy = null): Book
    {
        $book = $usage->book()->first();

        if (!self::tracksCopies($book)) {
            $book->decrement('copies');
            $book->update(['status' => $book->copies > 0 ? 'available' : 'borrowed']);
            return $book;
        }

        if ($copy) {
            $copy = BookCopy::whereKey($copy->id)->lockForUpdate()->first();
            if (!$copy || (int) $copy->book_id !== (int) $book->id || $copy->status !== 'available') {
                throw new CopyUnavailableException('Copy ' . ($copy?->label() ?? '') . ' of "' . $book->title . '" is not available for borrowing.');
            }
        } else {
            $copy = self::availableCopy($book);
            if (!$copy) {
                throw new CopyUnavailableException('No copy of "' . $book->title . '" is available.');
            }
        }

        $copy->update(['status' => 'on_loan']);
        $usage->update(['book_copy_id' => $copy->id]);
        $book->syncCopyCount();

        return $book->refresh();
    }

    /** Put the loaned copy back on the shelf. */
    public static function checkin(BookUsage $usage): Book
    {
        $book = $usage->book()->first();

        $copy = $usage->book_copy_id ? BookCopy::find($usage->book_copy_id) : null;
        if (!$copy && self::tracksCopies($book)) {
            // A loan from before copies were tracked: free one copy that is out.
            $copy = BookCopy::where('book_id', $book->id)->where('status', 'on_loan')
                ->whereDoesntHave('usages', fn ($q) => $q->where('status', 'active'))->orderBy('copy_number')->first();
        }

        if ($copy) {
            if ($copy->status === 'on_loan') {
                $copy->update(['status' => 'available']);
            }
            $book->syncCopyCount();
        } elseif (!self::tracksCopies($book)) {
            $book->increment('copies');
            $book->update(['status' => $book->copies > 0 ? 'available' : 'borrowed']);
        }

        return $book->refresh();
    }

    /**
     * When a patron returns by scanning a specific copy, that must be the copy
     * they borrowed. Returns an error message, or null when it matches.
     */
    public static function wrongCopyMessage(BookUsage $usage, ?BookCopy $scanned): ?string
    {
        if (!$scanned || !$usage->book_copy_id || (int) $usage->book_copy_id === (int) $scanned->id) {
            return null;
        }
        $loaned = BookCopy::find($usage->book_copy_id);

        return 'This is copy ' . $scanned->label() . '; you borrowed copy ' . ($loaned?->label() ?? '?') . ' of this title. Please return that copy.';
    }
}
