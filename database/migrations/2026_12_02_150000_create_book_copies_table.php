<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per physical copy of a book.
 *
 * `books` stays one row per title. Its `copies` column is still the number of
 * copies on the shelf (borrowing lowers it) and `accession_number` is still the
 * title's primary accession number; this table records every copy's own number,
 * its copy number ("c.2" on the spine sticker), where it is shelved, and its state.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();

            // Unique when present. Nullable because some copies are on the shelf
            // before they have (or before we can read) an accession number.
            $table->string('accession_number', 100)->nullable()->unique();

            // The "c.1", "c.2" written on the spine label; unique within a title.
            $table->unsignedSmallInteger('copy_number')->nullable();

            // available | on_loan | reserved | damaged | lost | condemned | withdrawn
            $table->string('status', 20)->default('available')->index();

            $table->string('shelf_location')->nullable();   // e.g. "New Acquisitions, Row 1, Column 2"
            $table->date('acquired_on')->nullable();
            $table->string('source')->nullable();           // how the copy was recorded, e.g. "photo-import"
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['book_id', 'copy_number']);
        });

        // Every book that already has an accession number gets its first copy row.
        $now = now();
        DB::table('books')
            ->whereNotNull('accession_number')
            ->where('accession_number', '!=', '')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->select(['id', 'accession_number', 'shelf_location'])
            ->chunk(500, function ($books) use ($now) {
                DB::table('book_copies')->insert($books->map(fn ($b) => [
                    'book_id'          => $b->id,
                    'accession_number' => $b->accession_number,
                    'copy_number'      => 1,
                    'status'           => 'available',
                    'shelf_location'   => $b->shelf_location,
                    'source'           => 'migrated from books.accession_number',
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_copies');
    }
};
