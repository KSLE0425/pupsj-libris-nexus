<?php

namespace App\Queries;

use App\Models\Book;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Server-side filters for the admin Books page.
 *
 * The All Books table, its pagination and the "select all matching books"
 * endpoint all build their query here, so a selection always covers exactly
 * the books the filters show. The Copies & Inventory tab has its own set of
 * parameters (prefixed copies_) so each tab keeps its filters and page.
 */
class AdminBookFilters
{
    public const CATALOG_SORTS = ['title', 'author', 'year-desc', 'year-asc'];
    public const STATUSES      = ['available', 'borrowed', 'archived', 'condemned'];
    public const RESEARCH      = ['capstone', 'thesis'];

    public const COPIES_SORTS  = ['most-copies', 'least-copies', 'most-borrowed', 'title', 'author'];
    public const AVAILABILITY  = ['available', 'low-stock', 'out-of-stock', 'multiple', 'single'];

    public const COPIES_PAGE   = 'copies_page';

    /** The catalog filter values in the request, cleaned (unknown values become ''). */
    public static function catalogValues(Request $request): array
    {
        return [
            'search'        => self::text($request, 'search'),
            'collection'    => self::text($request, 'collection'),
            'status'        => self::oneOf($request, 'status', self::STATUSES),
            'research_type' => self::oneOf($request, 'research_type', self::RESEARCH),
            'course_id'     => ctype_digit(self::text($request, 'course_id')) ? self::text($request, 'course_id') : '',
            'sort'          => self::oneOf($request, 'sort', self::CATALOG_SORTS) ?: 'title',
        ];
    }

    /** The Copies & Inventory filter values in the request, cleaned. */
    public static function copiesValues(Request $request): array
    {
        return [
            'copies_search'     => self::text($request, 'copies_search'),
            'copies_collection' => self::text($request, 'copies_collection'),
            'availability'      => self::oneOf($request, 'availability', self::AVAILABILITY),
            'copies_sort'       => self::oneOf($request, 'copies_sort', self::COPIES_SORTS) ?: 'most-copies',
        ];
    }

    /** True when any catalog filter (not the sort order) narrows the list. */
    public static function catalogIsFiltered(array $values): bool
    {
        return collect($values)->except('sort')->filter(fn ($v) => $v !== '')->isNotEmpty();
    }

    public static function catalog(Request $request): Builder
    {
        $f = self::catalogValues($request);
        $query = Book::query();

        self::search($query, $f['search'], withCallNumber: true);

        if ($f['collection'] !== '') {
            $query->where('collection', $f['collection']);
        }

        if ($f['status'] === 'condemned') {
            $query->where(fn ($q) => $q->where('is_condemned', true)->orWhere('status', 'condemned'));
        } elseif ($f['status'] !== '') {
            self::notCondemned($query);
            if ($f['status'] === 'available') {
                $query->where(fn ($q) => $q->whereIn('status', ['available', 'active'])->orWhereNull('status'));
            } else {
                $query->where('status', $f['status']);
            }
        }

        if ($f['research_type'] !== '') {
            $query->where('research_type', $f['research_type']);
        }
        if ($f['course_id'] !== '') {
            $query->where('course_id', (int) $f['course_id']);
        }

        match ($f['sort']) {
            'author'    => $query->orderBy('author')->orderBy('title'),
            'year-desc' => $query->orderByDesc('publication_year')->orderBy('title'),
            'year-asc'  => $query->orderBy('publication_year')->orderBy('title'),
            default     => $query->orderBy('title'),
        };

        return $query->orderBy('id'); // stable order across pages
    }

    /**
     * Books that may be selected for bulk actions: the catalog filters, minus
     * condemned books (their checkboxes are disabled on the page).
     */
    public static function selectable(Request $request): Builder
    {
        return self::notCondemned(self::catalog($request));
    }

    public static function copies(Request $request): Builder
    {
        $f = self::copiesValues($request);

        // Counts come from the physical copies' statuses.
        $query = Book::query()
            ->withCount([
                'physicalCopies as copies_total',
                'physicalCopies as copies_available' => fn ($q) => $q->where('status', 'available'),
                'physicalCopies as copies_on_loan'   => fn ($q) => $q->where('status', 'on_loan'),
            ])
            ->with(['physicalCopies.activeUsage.student:id,first_name,last_name',
                    'physicalCopies.activeUsage.faculty:id,first_name,last_name']);

        self::search($query, $f['copies_search'], withCallNumber: true);

        if ($f['copies_collection'] !== '') {
            $query->where('collection', $f['copies_collection']);
        }

        $total     = "(select count(*) from book_copies where book_copies.book_id = books.id)";
        $available = "(select count(*) from book_copies where book_copies.book_id = books.id and book_copies.status = 'available')";
        match ($f['availability']) {
            'available'    => $query->whereRaw("{$available} > 0"),
            'low-stock'    => $query->whereRaw("{$available} <= 1"),
            'out-of-stock' => $query->whereRaw("{$available} <= 0"),
            'multiple'     => $query->whereRaw("{$total} > 1"),
            'single'       => $query->whereRaw("{$total} = 1"),
            default        => null,
        };

        match ($f['copies_sort']) {
            'least-copies'  => $query->orderBy('copies_total')->orderBy('title'),
            'most-borrowed' => $query->orderByDesc('copies_on_loan')->orderBy('title'),
            'title'         => $query->orderBy('title'),
            'author'        => $query->orderBy('author')->orderBy('title'),
            default         => $query->orderByDesc('copies_total')->orderBy('title'),
        };

        return $query->orderBy('id');
    }

    private static function search(Builder $query, string $term, bool $withCallNumber): void
    {
        if ($term === '') {
            return;
        }
        $like = '%' . $term . '%';
        $query->where(function ($q) use ($like, $withCallNumber) {
            $q->where('title', 'like', $like)
              ->orWhere('author', 'like', $like)
              ->orWhere('isbn', 'like', $like)
              ->orWhere('accession_number', 'like', $like)
              ->orWhere('barcode', 'like', $like)
              // every copy's accession number, not only the first copy's
              ->orWhereHas('physicalCopies', fn ($c) => $c->where('accession_number', 'like', $like)
                  ->orWhere('call_number', 'like', $like)
                  ->orWhere('barcode', 'like', $like));
            if ($withCallNumber) {
                $q->orWhere('loc_number', 'like', $like);
            }
        });
    }

    private static function notCondemned(Builder $query): Builder
    {
        return $query
            ->where(fn ($q) => $q->where('is_condemned', false)->orWhereNull('is_condemned'))
            ->where(fn ($q) => $q->where('status', '!=', 'condemned')->orWhereNull('status'));
    }

    private static function text(Request $request, string $key): string
    {
        $value = $request->query($key);
        return is_string($value) ? mb_substr(trim($value), 0, 200) : '';
    }

    private static function oneOf(Request $request, string $key, array $allowed): string
    {
        $value = self::text($request, $key);
        return in_array($value, $allowed, true) ? $value : '';
    }
}
