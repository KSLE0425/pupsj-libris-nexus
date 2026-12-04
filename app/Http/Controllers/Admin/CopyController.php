<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\CollectionType;
use App\Services\AuditLogger;
use App\Support\CopyIdentifiers;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Add, edit and remove the physical copies of a title (Copies & Inventory tab). */
class CopyController extends Controller
{
    private const RULES = [
        'accession_number' => 'nullable|string|max:100',
        'call_number'      => 'nullable|string|max:150',
        'barcode'          => 'nullable|string|max:120',
        'shelf_location'   => 'nullable|string|max:255',
        'notes'            => 'nullable|string|max:1000',
    ];

    public function store(Request $request, Book $book)
    {
        $data = $request->validate(self::RULES);
        $this->assertUnique($data, $book, null);

        $copy = BookCopy::create($this->clean($data) + [
            'book_id'        => $book->id,
            'status'         => 'available',
            'shelf_location' => $data['shelf_location'] ?? $book->shelf_location,
            'source'         => 'admin',
        ]);
        $book->syncCopyCount();
        $this->syncPrimaryAccession($book);

        AuditLogger::log('book_copy_added', 'Added copy ' . $copy->label() . ' to "' . $book->title . '"', [
            'book_id' => $book->id, 'affected_book' => $book->title, 'copy_id' => $copy->id,
            'accession_number' => $copy->accession_number, 'call_number' => $copy->call_number, 'barcode' => $copy->barcode,
        ], 'books');

        return $this->back($book, 'Copy ' . $copy->label() . ' added.');
    }

    public function update(Request $request, BookCopy $copy)
    {
        $book = $copy->book;
        $data = $request->validate(self::RULES + [
            // Loans change on_loan; staff set the other states.
            'status' => ['nullable', Rule::in(array_diff(BookCopy::STATUSES, ['on_loan']))],
        ]);
        $this->assertUnique($data, $book, $copy);

        if (!empty($data['status']) && $copy->status === 'on_loan') {
            throw ValidationException::withMessages(['status' => 'This copy is on loan; its status changes when it is returned.']);
        }

        $before = $copy->only(['accession_number', 'call_number', 'barcode', 'shelf_location', 'status']);
        $update = $this->clean($data);
        if (empty($data['barcode'])) {
            unset($update['barcode']); // keep the generated code
        }
        if (empty($data['status'])) {
            unset($update['status']);
        }
        $copy->update($update);
        $book->syncCopyCount();
        $this->syncPrimaryAccession($book);

        AuditLogger::log('book_copy_updated', 'Updated copy ' . $copy->label() . ' of "' . $book->title . '"', [
            'book_id' => $book->id, 'affected_book' => $book->title, 'copy_id' => $copy->id,
            'before' => $before, 'after' => $copy->only(array_keys($before)),
        ], 'books');

        return $this->back($book, 'Copy ' . $copy->label() . ' saved.');
    }

    public function destroy(BookCopy $copy)
    {
        $book = $copy->book;

        if ($copy->status === 'on_loan' || $copy->activeUsage()->exists()) {
            return $this->back($book, null, 'Copy ' . $copy->label() . ' is on loan and cannot be removed.');
        }
        $type = $book->collection_type_id ? CollectionType::find($book->collection_type_id) : null;
        $remaining = BookCopy::where('book_id', $book->id)->count() - 1;
        if ($type && $remaining < $type->minCopies()) {
            return $this->back($book, null, $type->name . ' titles keep at least ' . $type->minCopies() . ' ' . str('copy')->plural($type->minCopies()) . '.');
        }

        $snapshot = $copy->only(['id', 'copy_number', 'accession_number', 'call_number', 'barcode', 'status']);
        $copy->delete();
        $book->syncCopyCount();
        $this->syncPrimaryAccession($book);

        AuditLogger::log('book_copy_removed', 'Removed copy c.' . $snapshot['copy_number'] . ' of "' . $book->title . '"', [
            'book_id' => $book->id, 'affected_book' => $book->title, 'copy' => $snapshot,
        ], 'books');

        return $this->back($book, 'Copy c.' . $snapshot['copy_number'] . ' removed.');
    }

    private function assertUnique(array $data, Book $book, ?BookCopy $copy): void
    {
        $type = $book->collection_type_id ? CollectionType::find($book->collection_type_id) : null;
        $errors = CopyIdentifiers::validate([['id' => $copy?->id] + $data], $book, $type);
        if ($errors) {
            throw ValidationException::withMessages(collect($errors)
                ->mapWithKeys(fn ($m, $k) => [preg_replace('/^copies\.0\./', '', $k) => preg_replace('/^Copy 1: /', '', $m)])
                ->all());
        }
    }

    private function clean(array $data): array
    {
        foreach (['accession_number', 'call_number', 'barcode', 'shelf_location', 'notes'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = CopyIdentifiers::clean($data[$field]);
            }
        }

        return $data;
    }

    /** books.accession_number is the title's primary number: copy 1's, when it has one. */
    private function syncPrimaryAccession(Book $book): void
    {
        $first = BookCopy::where('book_id', $book->id)->whereNotNull('accession_number')
            ->orderBy('copy_number')->orderBy('id')->value('accession_number');
        if ($first && $first !== $book->accession_number
            && !Book::withTrashed()->where('accession_number', $first)->where('id', '!=', $book->id)->exists()) {
            $book->update(['accession_number' => $first]);
        }
    }

    private function back(Book $book, ?string $message, ?string $error = null)
    {
        $redirect = redirect()->to(url()->previous() ?: route('admin.books', ['tab' => 'copies']))
            ->with('open_copies', $book->id);

        return $error ? $redirect->with('error', $error) : $redirect->with('success', $message);
    }
}
