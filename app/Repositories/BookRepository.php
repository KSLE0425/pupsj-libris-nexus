<?php

namespace App\Repositories;

use App\Models\Book;
use App\Models\BookCopy;
use App\Support\CopyIdentifiers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BookRepository
{
    public function getAll()
    {
        return Book::orderBy('title')->get();
    }

    public function findById($id)
    {
        return Book::findOrFail($id);
    }

    public function create(Request $request)
    {
        $validated = $request->validate([
            'title'              => 'required|string',
            'author'             => 'required|string',
            'isbn'               => 'nullable|string',
            'accession_number'   => 'nullable|string|max:100',
            'barcode'            => 'nullable|string|unique:books,barcode',
            'subject'            => 'nullable|string',
            'keywords'           => 'nullable|string',
            'publisher'          => 'nullable|string',
            'publication_year'   => 'nullable|integer|min:1800|max:'.date('Y'),
            'edition'            => 'nullable|string',
            'collection'         => 'nullable|string',
            'collection_type_id' => 'nullable|integer|exists:collection_types,id',
            'research_type'      => 'nullable|in:capstone,thesis',
            'loc_number'         => 'nullable|string',
            'shelf_location'     => 'nullable|string',
            'course_id'          => 'nullable|integer',
            'is_new_acquisition' => 'nullable|boolean',
            'is_donation'        => 'nullable|boolean',
            'is_filipino_author' => 'nullable|boolean',
            'is_ph_published'    => 'nullable|boolean',
            'is_ph_subject'      => 'nullable|boolean',
            'cover_image'        => 'nullable|image|max:6144',
            'toc_images.*'       => 'nullable|image|max:6144',
        ] + self::COPY_ROW_RULES);

        // Sync collection string from FK
        $ct = !empty($validated['collection_type_id'])
            ? \App\Models\CollectionType::find($validated['collection_type_id'])
            : null;
        if ($ct) {
            $validated['collection'] = $ct->name;
        }

        // One row per physical copy; research works get at least 3.
        $rows = $this->copyRows($request, $ct?->minCopies() ?? 1, $validated['accession_number'] ?? null, $validated['loc_number'] ?? null);
        $this->assertCopyRows($rows, null, $ct);

        $validated['status']             = 'available';
        $validated['copies']             = count($rows);
        $validated['accession_number']   = $rows[0]['accession_number'] ?? null; // the title's primary number = copy 1
        $validated['is_new_acquisition'] = $request->has('is_new_acquisition') ? 1 : 0;

        unset($validated['cover_image'], $validated['toc_images'], $validated['copy_rows']);

        if ($request->hasFile('cover_image')) {
            $coverPath = $this->storePublicImage($request->file('cover_image'), 'book_covers', 'cover_image');
            if ($coverPath !== null) {
                $validated['title_cover_image_path'] = $coverPath;
            }
        }

        $book = DB::transaction(function () use ($validated, $rows) {
            $book = Book::create($validated);
            $this->saveCopyRows($book, $rows);
            return $book;
        });

        if ($request->hasFile('toc_images')) {
            foreach ($request->file('toc_images') as $image) {
                $path = $this->storePublicImage($image, 'book_toc', 'toc_images');
                if ($path !== null) {
                    $book->tocImages()->create(['path' => $path]);
                }
            }
        }

        return $book;
    }

    public function update(Book $book, Request $request)
    {
        $validated = $request->validate([
            'title'              => 'sometimes|string',
            'author'             => 'sometimes|string',
            'isbn'               => 'nullable|string',
            'accession_number'   => 'nullable|string|max:100',
            'barcode'            => 'nullable|string|unique:books,barcode,'.$book->id,
            'subject'            => 'nullable|string',
            'keywords'           => 'nullable|string',
            'publisher'          => 'nullable|string',
            'publication_year'   => 'nullable|integer|min:1800|max:'.date('Y'),
            'edition'            => 'nullable|string',
            'collection'         => 'nullable|string',
            'collection_type_id' => 'nullable|integer|exists:collection_types,id',
            'research_type'      => 'nullable|in:capstone,thesis',
            'loc_number'         => 'nullable|string',
            'shelf_location'     => 'nullable|string',
            'course_id'          => 'nullable|integer',
            'is_new_acquisition' => 'nullable|boolean',
            'is_donation'        => 'nullable|boolean',
            'is_filipino_author' => 'nullable|boolean',
            'is_ph_published'    => 'nullable|boolean',
            'is_ph_subject'      => 'nullable|boolean',
            'cover_image'        => 'nullable|image|max:6144',
            'toc_images.*'       => 'nullable|image|max:6144',
            'remove_cover'       => 'nullable|boolean',
            'removed_toc_images' => 'nullable|array',
        ] + self::COPY_ROW_RULES);

        if (!empty($validated['collection_type_id'])) {
            $ct = \App\Models\CollectionType::find($validated['collection_type_id']);
            if ($ct) {
                $validated['collection'] = $ct->name;
            }
        }

        $validated['is_new_acquisition'] = $request->has('is_new_acquisition') ? 1 : 0;

        // Copy rows: existing copies (with id) are edited, rows without id are new copies.
        // The copy count is no longer typed in; it follows the copy rows.
        $rows = null;
        if (is_array($request->input('copy_rows'))) {
            $ct = \App\Models\CollectionType::find($validated['collection_type_id'] ?? $book->collection_type_id);
            $rows = $this->copyRows($request, 0);
            $ownIds = $book->physicalCopies()->pluck('id')->all();
            foreach ($rows as $i => $row) {
                if (!empty($row['id']) && !in_array((int) $row['id'], $ownIds, true)) {
                    throw ValidationException::withMessages(["copy_rows.$i.id" => 'That copy does not belong to this book.']);
                }
            }
            $this->assertCopyRows($rows, $book, $ct);
            if ($rows) { // the title's primary accession number follows copy 1
                $validated['accession_number'] = $rows[0]['accession_number'];
            }
        }

        // Cover image removal / replacement
        if ($request->boolean('remove_cover') && $book->title_cover_image_path) {
            Storage::disk('public')->delete($book->title_cover_image_path);
            $validated['title_cover_image_path'] = null;
        }

        if ($request->hasFile('cover_image')) {
            $coverPath = $this->storePublicImage($request->file('cover_image'), 'book_covers', 'cover_image');
            if ($coverPath !== null) {
                if ($book->title_cover_image_path) {
                    Storage::disk('public')->delete($book->title_cover_image_path);
                }
                $validated['title_cover_image_path'] = $coverPath;
            }
        }

        unset($validated['cover_image'], $validated['toc_images'], $validated['remove_cover'], $validated['removed_toc_images'], $validated['copy_rows']);

        DB::transaction(function () use ($book, $validated, $rows) {
            $book->update($validated);
            if ($rows !== null) {
                $this->saveCopyRows($book, $rows);
            }
        });

        // Delete individually removed TOC images
        if ($request->filled('removed_toc_images') && is_array($request->removed_toc_images)) {
            $toDelete = $book->tocImages()->whereIn('id', $request->removed_toc_images)->get();
            foreach ($toDelete as $img) {
                Storage::disk('public')->delete($img->path);
                $img->delete();
            }
        }

        // Add newly uploaded TOC images
        if ($request->hasFile('toc_images')) {
            foreach ($request->file('toc_images') as $image) {
                $path = $this->storePublicImage($image, 'book_toc', 'toc_images');
                if ($path !== null) {
                    $book->tocImages()->create(['path' => $path]);
                }
            }
        }

        return $book;
    }

    /** Validation for the "Physical Copies" rows of the book form. */
    private const COPY_ROW_RULES = [
        'copy_rows'                    => 'nullable|array|max:500',
        'copy_rows.*.id'               => 'nullable|integer',
        'copy_rows.*.accession_number' => 'nullable|string|max:100',
        'copy_rows.*.call_number'      => 'nullable|string|max:150',
        'copy_rows.*.shelf_location'   => 'nullable|string|max:255',
        'copy_rows.*.barcode'          => 'nullable|string|max:120',
    ];

    /**
     * The submitted copy rows, trimmed, padded to $minimum rows. A form without
     * rows (API callers) gets one row from the title's accession and call number.
     */
    private function copyRows(Request $request, int $minimum, ?string $accession = null, ?string $callNumber = null): array
    {
        $rows = [];
        foreach ((array) $request->input('copy_rows', []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = [
                'id'               => !empty($row['id']) ? (int) $row['id'] : null,
                'accession_number' => CopyIdentifiers::clean($row['accession_number'] ?? null),
                'call_number'      => CopyIdentifiers::clean($row['call_number'] ?? null),
                'shelf_location'   => CopyIdentifiers::clean($row['shelf_location'] ?? null),
                'barcode'          => CopyIdentifiers::clean($row['barcode'] ?? null),
            ];
        }

        if (!$rows && $minimum > 0) {
            $rows[] = [
                'id' => null,
                'accession_number' => CopyIdentifiers::clean($accession),
                'call_number' => CopyIdentifiers::clean($callNumber),
                'shelf_location' => CopyIdentifiers::clean($request->input('shelf_location')),
                'barcode' => null,
            ];
        }
        while (count($rows) < $minimum) {
            $rows[] = ['id' => null, 'accession_number' => null, 'call_number' => null,
                       'shelf_location' => CopyIdentifiers::clean($request->input('shelf_location')), 'barcode' => null];
        }

        return $rows;
    }

    private function assertCopyRows(array $rows, ?Book $book, ?\App\Models\CollectionType $type): void
    {
        $errors = CopyIdentifiers::validate($rows, $book, $type);
        if ($errors) {
            // Keyed as the form's inputs (copy_rows.N.field) so old() and @error line up.
            throw ValidationException::withMessages(collect($errors)
                ->mapWithKeys(fn ($m, $k) => [preg_replace('/^copies\./', 'copy_rows.', $k) => $m])->all());
        }
    }

    /** Create new copies and update existing ones, then recount the shelf. */
    private function saveCopyRows(Book $book, array $rows): void
    {
        foreach ($rows as $row) {
            $data = [
                'accession_number' => $row['accession_number'],
                'call_number'      => $row['call_number'],
                'shelf_location'   => $row['shelf_location'] ?? $book->shelf_location,
            ];
            if ($row['barcode']) {
                $data['barcode'] = $row['barcode'];
            }

            if ($row['id']) {
                $book->physicalCopies()->whereKey($row['id'])->first()?->update($data);
            } else {
                BookCopy::create($data + ['book_id' => $book->id, 'status' => 'available', 'source' => 'book form']);
            }
        }
        $book->syncCopyCount();
    }

    /**
     * Store an upload on the public disk. A false return from store() is logged
     * and treated as a failure so a missing file is not saved as a path.
     */
    private function storePublicImage(UploadedFile $file, string $directory, string $field): ?string
    {
        $path = $file->store($directory, 'public');

        if ($path === false || $path === '') {
            Log::error('Book file upload failed', [
                'field' => $field,
                'original_name' => $file->getClientOriginalName(),
                'directory' => $directory,
            ]);

            return null;
        }

        Log::info('Book file stored', [
            'field' => $field,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
        ]);

        return $path;
    }

    public function archive(Book $book)
    {
        $book->status = 'archived';
        $book->save();
        return $book;
    }

    public function unarchive(Book $book)
    {
        $book->status = 'available';
        $book->save();
        return $book;
    }

    public function condemn(Book $book, string $reason, ?string $proofImage = null)
    {
        $book->status = 'condemned';
        $book->is_condemned = true;
        $book->condemned_at = now();
        $book->condemnation_reason = $reason;
        $book->copies = 0;
        if ($proofImage !== null) {
            $book->proof_image = $proofImage;
        }
        $book->save();
        // Every copy on the shelf goes with the title; copies out on loan keep their status until returned.
        $book->physicalCopies()->whereIn('status', ['available', 'reserved', 'damaged'])->update(['status' => 'condemned']);
        return $book;
    }

    public function uncondemn(Book $book)
    {
        $book->status = 'available';
        $book->is_condemned = false;
        $book->condemned_at = null;
        $book->condemnation_reason = null;
        $book->copies = 1;
        $book->save();
        if ($book->physicalCopies()->exists()) {
            $book->physicalCopies()->where('status', 'condemned')->update(['status' => 'available']);
            $book->syncCopyCount();
        }
        return $book;
    }

    public function forceDelete(Book $book)
    {
        $book->forceDelete();
    }
}