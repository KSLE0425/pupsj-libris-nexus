<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Book extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title',
        'author',
        'isbn',
        'accession_number',
        'barcode',
        'subject',
        'keywords',
        'publisher',
        'publication_year',
        'edition',
        'collection',
        'loc_number',
        'status',
        'copies',
        'category',
        'is_new_acquisition',
        'qr_hash',
        'shelf_location',
        'is_condemned',
        'condemned_at',
        'condemnation_reason',
        'condemned_by',
        'last_borrower_info',
        'proof_image',
        'research_type',
        'course_id',
        'specialty_id',
        'collection_type_id',
        'is_donation',
        'is_filipino_author',
        'is_ph_published',
        'is_ph_subject',
        'archived_by_collection',
        'title_cover_image_path',
        'toc_image_path',
    ];

    protected $casts = [
        'is_condemned'      => 'boolean',
        'condemned_at'      => 'datetime',
        'is_new_acquisition' => 'boolean',
        'is_donation'       => 'boolean',
        'is_filipino_author' => 'boolean',
        'is_ph_published'   => 'boolean',
        'is_ph_subject'     => 'boolean',
    ];

    /**
     * Left out of JSON responses: holds the previous borrower's personal details,
     * and several endpoints return whole Book records to students. Code can still
     * read $book->last_borrower_info.
     */
    protected $hidden = [
        'last_borrower_info',
    ];

    protected static function booted()
    {
        static::saving(function ($book) {
            if (!empty($book->barcode)) {
                $book->qr_hash = hash('sha256', $book->barcode);
            }
        });
    }

    public function usages()
    {
        return $this->hasMany(BookUsage::class);
    }

   public function notifications()
{
    return $this->hasMany(BookNotification::class);
}

    /**
     * Every physical copy of this title, each with its own accession number.
     * (Not named copies(): `copies` is the column counting copies on the shelf.)
     */
    public function physicalCopies()
    {
        return $this->hasMany(BookCopy::class)->orderBy('copy_number')->orderBy('id');
    }

    /**
     * Create copy rows until the copies on the shelf match `copies` (used by the
     * spreadsheet importers, which only know a count). The first new row takes
     * the title's accession number if no copy has it yet. Returns rows created.
     */
    public function ensureCopyRows(): int
    {
        $available = BookCopy::where('book_id', $this->id)->where('status', 'available')->count();
        $missing = (int) $this->copies - $available;
        $acc = trim((string) $this->accession_number);
        $accFree = $acc !== '' && !BookCopy::where('accession_number', $acc)->exists();
        $hasRows = BookCopy::where('book_id', $this->id)->exists();

        for ($i = 0; $i < $missing; $i++) {
            BookCopy::create([
                'book_id'          => $this->id,
                'accession_number' => $accFree ? $acc : null,
                'call_number'      => (!$hasRows && $missing === 1 && $this->loc_number) ? $this->loc_number : null,
                'status'           => 'available',
                'shelf_location'   => $this->shelf_location,
                'source'           => 'import',
            ]);
            $accFree = false;
        }

        return max(0, $missing);
    }

    /**
     * Set `copies` (the number on the shelf) from the copies' statuses, and flip
     * the title between available/borrowed. Archived or condemned titles keep
     * their status. A title with no copy rows is left alone.
     */
    public function syncCopyCount(): void
    {
        $rows = BookCopy::where('book_id', $this->id)->toBase()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as available', ['available'])
            ->first();

        if (!(int) $rows->total) {
            return;
        }

        $this->copies = (int) $rows->available;
        if (in_array($this->status, ['available', 'borrowed', 'unavailable', null], true) && !$this->is_condemned) {
            $this->status = $this->copies > 0 ? 'available' : 'borrowed';
        }
        $this->save();
    }

    public function tocImages()
    {
        return $this->hasMany(BookTocImage::class);
    }

    public function reservations()
    {
        return $this->hasMany(Reservation::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function collectionType()
    {
        return $this->belongsTo(CollectionType::class);
    }

    public function getLocFullNameAttribute()
    {
        $map = [
            'A' => 'A - General Works',
            'B' => 'B - Philosophy, Psychology, Religion',
            'C' => 'C - Auxiliary Sciences of History',
            'D' => 'D - World History and History of Europe, Asia, Africa',
            'E-F' => 'E-F - History of the Americas',
            'G' => 'G - Geography, Anthropology, Recreation',
            'H' => 'H - Social Sciences',
            'J' => 'J - Political Science',
            'K' => 'K - Law',
            'L' => 'L - Education',
            'M' => 'M - Music and Books on Music',
            'N' => 'N - Fine Arts',
            'P' => 'P - Language and Literature',
            'Q' => 'Q - Science',
            'R' => 'R - Medicine',
            'S' => 'S - Agriculture',
            'T' => 'T - Technology',
            'U' => 'U - Military Science',
            'V' => 'V - Naval Science',
            'Z' => 'Z - Bibliography, Library Science',
        ];

        return $map[$this->loc_number] ?? $this->loc_number;
    }
}