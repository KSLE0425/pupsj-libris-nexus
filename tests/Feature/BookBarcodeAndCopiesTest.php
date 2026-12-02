<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\CollectionType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Add Book barcode suggestion (/books/next-barcode) and the 3-copy minimum
 * for research works. Runs on the in-memory SQLite database from phpunit.xml.
 */
class BookBarcodeAndCopiesTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::forceCreate([
            'name'     => 'Admin',
            'email'    => 'barcode-admin@example.com',
            'password' => Hash::make('correct-horse-9'),
            'role'     => 'admin',
        ]);
    }

    private function makeBook(string $barcode): Book
    {
        return Book::forceCreate(['title' => "Book {$barcode}", 'author' => 'Author', 'barcode' => $barcode, 'copies' => 1, 'status' => 'available']);
    }

    private function type(string $name): CollectionType
    {
        return CollectionType::where('name', $name)->firstOrFail();
    }

    private function suggest(array $query)
    {
        return $this->actingAs($this->makeAdmin(), 'web')
            ->getJson(route('books.next-barcode', $query));
    }

    public function test_research_and_innovation_continues_the_ths_sequence(): void
    {
        $this->makeBook('THS-9');
        $this->makeBook('THS-26'); // longer number must win over THS-9

        $this->suggest(['collection' => 'Research and Innovation'])
            ->assertOk()
            ->assertExactJson(['barcode' => 'THS-27']);
    }

    public function test_unknown_collection_falls_back_to_gen(): void
    {
        $this->suggest(['collection' => 'Something Else'])->assertExactJson(['barcode' => 'GEN-1']);
    }

    public function test_soft_deleted_barcodes_are_never_suggested_again(): void
    {
        $this->makeBook('THS-26');
        $this->makeBook('THS-30')->delete();

        $this->suggest(['collection' => 'Research and Innovation'])->assertExactJson(['barcode' => 'THS-31']);
    }

    public function test_guests_cannot_read_the_next_barcode(): void
    {
        $this->get(route('books.next-barcode', ['collection' => 'Fictions']))->assertRedirect();
    }

    public function test_add_book_gives_research_works_three_copies_and_others_one(): void
    {
        $admin = $this->makeAdmin();

        foreach (['Research and Innovation' => 3, 'Circulation' => 1] as $collection => $copies) {
            $this->actingAs($admin, 'web')->post(route('admin.books.store'), [
                'title'              => "A {$collection} book",
                'author'             => 'Author',
                'collection_type_id' => $this->type($collection)->id,
            ])->assertRedirect(route('admin.books'));

            $book = Book::where('title', "A {$collection} book")->firstOrFail();
            $this->assertSame($copies, (int) $book->copies, "{$collection} copies");
            $this->assertSame($collection, $book->collection);
        }
    }

    public function test_min_copies_follows_the_research_flag(): void
    {
        $this->assertSame(CollectionType::RESEARCH_MIN_COPIES, $this->type('Research and Innovation')->minCopies());
        $this->assertSame(1, $this->type('Fictions')->minCopies());
    }
}
