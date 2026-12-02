<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One physical copy of a Book (see the create_book_copies_table migration). */
class BookCopy extends Model
{
    public const STATUSES = ['available', 'on_loan', 'reserved', 'damaged', 'lost', 'condemned', 'withdrawn'];

    protected $fillable = [
        'book_id',
        'accession_number',
        'copy_number',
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

    public function book()
    {
        return $this->belongsTo(Book::class);
    }
}
