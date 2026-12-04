<?php

namespace App\Models;

use App\Services\QrCryptoService;
use Illuminate\Database\Eloquent\Model;

/**
 * One physical copy of a Book (see the create_book_copies_table and
 * add_copy_identity_to_book_copies migrations). Each copy has its own
 * accession number, call number, barcode and QR label (COPY:{id}).
 */
class BookCopy extends Model
{
    public const STATUSES = ['available', 'on_loan', 'reserved', 'damaged', 'lost', 'condemned', 'withdrawn'];

    protected $fillable = [
        'book_id',
        'accession_number',
        'copy_number',
        'call_number',
        'barcode',
        'status',
        'shelf_location',
        'acquired_on',
        'source',
        'notes',
    ];

    protected $casts = [
        'copy_number' => 'integer',
        'acquired_on' => 'date',
    ];

    protected static function booted()
    {
        // "saving" runs before "creating", so the copy number is set here too:
        // the generated barcode needs it.
        static::saving(function (BookCopy $copy) {
            if (!$copy->exists) {
                if (!$copy->copy_number) {
                    $copy->copy_number = (int) static::where('book_id', $copy->book_id)->max('copy_number') + 1;
                }
                $copy->status = $copy->status ?: 'available';
            }
            foreach (['accession_number', 'call_number', 'barcode'] as $field) {
                $value = trim((string) $copy->{$field});
                $copy->{$field} = $value === '' ? null : $value;
            }
            if ($copy->barcode === null) {
                $copy->barcode = static::suggestBarcode($copy->book_id, $copy->copy_number, $copy->id);
            }
        });
    }

    /** "{book barcode}-C{copy number}", made unique if that code is already used. */
    public static function suggestBarcode(int $bookId, ?int $copyNumber, ?int $ignoreId = null): string
    {
        $book = Book::withTrashed()->find($bookId);
        $prefix = trim((string) $book?->barcode) !== '' ? trim($book->barcode) : 'BK' . $bookId;
        $base = $prefix . '-C' . ($copyNumber ?: 1);

        $code = $base;
        for ($i = 2; static::where('barcode', $code)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists(); $i++) {
            $code = $base . '-' . $i;
        }

        return $code;
    }

    public function book()
    {
        return $this->belongsTo(Book::class)->withTrashed();
    }

    public function usages()
    {
        return $this->hasMany(BookUsage::class, 'book_copy_id');
    }

    public function activeUsage()
    {
        return $this->hasOne(BookUsage::class, 'book_copy_id')->where('status', 'active')->latestOfMany();
    }

    /** Encrypted payload printed in this copy's QR label. */
    public function qrPayload(): string
    {
        return QrCryptoService::encrypt('COPY:' . $this->id);
    }

    /** "c.2" for labels and messages. */
    public function label(): string
    {
        return 'c.' . ($this->copy_number ?: '?');
    }
}
