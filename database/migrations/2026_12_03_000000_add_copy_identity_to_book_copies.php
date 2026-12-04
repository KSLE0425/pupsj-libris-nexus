<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ver 42: every physical copy carries its own identity.
 *
 * - book_copies.call_number: the copy's spine sticker, e.g. "G155 .T68 2023 c.2".
 * - book_copies.barcode: the copy's own scan code (its QR encodes COPY:{id}).
 * - accession_number is no longer unique in the database: copies of one
 *   Research and Innovation title may share it. Uniqueness for every other
 *   collection is enforced by App\Support\CopyIdentifiers.
 * - book_usages.book_copy_id: which copy a loan is for.
 *
 * Backfill: titles with fewer copy rows than books.copies get the missing rows,
 * and every copy gets a call number (from books.loc_number) and a barcode.
 */
return new class extends Migration
{
    private const BACKFILL_SOURCE = 'ver42 backfill';

    public function up(): void
    {
        Schema::table('book_copies', function (Blueprint $table) {
            $table->dropUnique(['accession_number']);
            $table->index('accession_number');
            $table->string('call_number', 150)->nullable()->after('copy_number')->index();
            $table->string('barcode', 120)->nullable()->unique()->after('call_number');
        });

        Schema::table('book_usages', function (Blueprint $table) {
            $table->foreignId('book_copy_id')->nullable()->after('book_id')
                ->constrained('book_copies')->nullOnDelete();
        });

        $this->backfill();
    }

    private function backfill(): void
    {
        $now = now();
        $researchTypeIds = DB::table('collection_types')->where('has_research_type', true)->pluck('id')->all();

        $books = DB::table('books')
            ->select(['id', 'accession_number', 'loc_number', 'barcode', 'copies', 'shelf_location', 'collection_type_id', 'deleted_at'])
            ->orderBy('id')
            ->get();

        foreach ($books as $book) {
            $rows = DB::table('book_copies')->where('book_id', $book->id)->orderBy('copy_number')->orderBy('id')->get();

            // 1. Missing copy rows (live titles only). No loans are active when this runs,
            //    so books.copies is the number of copies on the shelf.
            $active = DB::table('book_usages')->where('book_id', $book->id)->where('status', 'active')->count();
            $target = max((int) $book->copies + $active, $rows->count());
            if ($book->deleted_at === null && $target > $rows->count()) {
                $isResearch = in_array($book->collection_type_id, $researchTypeIds);
                $acc = trim((string) $book->accession_number);
                $accFree = $acc !== '' && !DB::table('book_copies')->where('accession_number', $acc)->exists();
                $next = (int) $rows->max('copy_number') + 1;

                for ($i = $rows->count(); $i < $target; $i++, $next++) {
                    $useAcc = $acc !== '' && ($isResearch || $accFree);
                    DB::table('book_copies')->insert([
                        'book_id'          => $book->id,
                        'accession_number' => $useAcc ? $acc : null,
                        'copy_number'      => $next,
                        'status'           => 'available',
                        'shelf_location'   => $book->shelf_location,
                        'source'           => self::BACKFILL_SOURCE,
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ]);
                    $accFree = false; // a non-research accession number goes on one copy only
                }
                $rows = DB::table('book_copies')->where('book_id', $book->id)->orderBy('copy_number')->orderBy('id')->get();
            }

            // 2. Call number and barcode for every copy that has none.
            $loc = trim((string) $book->loc_number);
            $base = trim(preg_replace('/\s+c\.\s*\d+$/', '', $loc));
            $multi = $rows->count() > 1;

            foreach ($rows as $row) {
                $update = [];
                if ($row->call_number === null && $loc !== '') {
                    $update['call_number'] = $multi ? $base . ' c.' . $row->copy_number : $loc;
                }
                if ($row->barcode === null) {
                    $update['barcode'] = $this->uniqueBarcode($book, $row);
                }
                if ($update) {
                    DB::table('book_copies')->where('id', $row->id)->update($update);
                }
            }
        }
    }

    private function uniqueBarcode(object $book, object $row): string
    {
        $prefix = trim((string) $book->barcode) !== '' ? trim($book->barcode) : 'BK' . $book->id;
        $code = $prefix . '-C' . ($row->copy_number ?: $row->id);
        if (DB::table('book_copies')->where('barcode', $code)->exists()) {
            $code = $prefix . '-C' . $row->copy_number . '-' . $row->id;
        }

        return $code;
    }

    public function down(): void
    {
        Schema::table('book_usages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('book_copy_id');
        });

        DB::table('book_copies')->where('source', self::BACKFILL_SOURCE)->delete();

        Schema::table('book_copies', function (Blueprint $table) {
            $table->dropUnique(['barcode']);
            $table->dropIndex(['call_number']);
            $table->dropColumn(['call_number', 'barcode']);
            $table->dropIndex(['accession_number']);
            $table->unique('accession_number');
        });
    }
};
