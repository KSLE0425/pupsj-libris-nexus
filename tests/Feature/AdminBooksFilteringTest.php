<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminBooksFilteringTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::forceCreate([
            'name'     => 'Admin',
            'email'    => 'filters-admin@example.com',
            'password' => Hash::make('correct-horse-9'),
            'role'     => 'admin',
        ]);
    }

    private function book(string $title, array $attrs = []): Book
    {
        static $n = 0;
        $n++;
        $book = Book::forceCreate(array_merge([
            'title'      => $title,
            'author'     => 'Author ' . $n,
            'barcode'    => 'GEN-' . $n,
            'copies'     => 1,
            'status'     => 'available',
            'collection' => 'Circulation',
        ], $attrs));
        $book->ensureCopyRows(); // every title has one book_copies row per copy (Ver 42)

        return $book;
    }

    public function test_catalog_filters_run_on_the_server_across_pages(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->book(sprintf('Circ %02d', $i));
        }
        $this->book('Fil 01', ['collection' => 'Filipiniana']);

        $res = $this->actingAs($this->admin, 'web')->get(route('admin.books', ['collection' => 'Circulation']));
        $res->assertOk();
        $books = $res->viewData('books');
        $this->assertSame(30, $books->total());          // all matches, not only the first page
        $this->assertCount(25, $books->items());
        $this->assertSame(30, $res->viewData('selectableTotal'));
        $this->assertTrue($res->viewData('catalogFiltered'));
        $res->assertDontSee('Fil 01');

        // page 2 keeps the filter in its links and shows the rest
        $page2 = $this->actingAs($this->admin, 'web')->get(route('admin.books', ['collection' => 'Circulation', 'page' => 2]));
        $this->assertCount(5, $page2->viewData('books')->items());
        $page2->assertSee('collection=Circulation', false);
    }

    public function test_search_matches_any_copy_accession_and_sort_is_applied(): void
    {
        $a = $this->book('Alpha', ['publication_year' => 2001]);
        $b = $this->book('Beta', ['publication_year' => 2020]);
        BookCopy::forceCreate(['book_id' => $b->id, 'copy_number' => 2, 'accession_number' => '24-099999']);

        $res = $this->actingAs($this->admin, 'web')->get(route('admin.books', ['search' => '099999']));
        $this->assertSame([$b->id], collect($res->viewData('books')->items())->pluck('id')->all());

        $res = $this->actingAs($this->admin, 'web')->get(route('admin.books', ['sort' => 'year-desc']));
        $this->assertSame([$b->id, $a->id], collect($res->viewData('books')->items())->pluck('id')->all());

        // unknown values are ignored instead of breaking the query
        $this->actingAs($this->admin, 'web')->get(route('admin.books', ['sort' => 'drop table', 'status' => 'nope']))->assertOk();
    }

    public function test_htmx_request_returns_only_the_targeted_results(): void
    {
        $this->book('Only Book');

        $res = $this->actingAs($this->admin, 'web')
            ->withHeaders(['HX-Request' => 'true', 'HX-Target' => 'catalogResults'])
            ->get(route('admin.books'));
        $res->assertOk()->assertSee('id="catalogResults"', false)->assertSee('Only Book');
        $res->assertDontSee('id="catalogFilterForm"', false); // no page chrome
        $res->assertDontSee('id="copiesResults"', false);

        $res = $this->actingAs($this->admin, 'web')
            ->withHeaders(['HX-Request' => 'true', 'HX-Target' => 'copiesResults'])
            ->get(route('admin.books'));
        $res->assertOk()->assertSee('id="copiesResults"', false)->assertDontSee('id="catalogResults"', false);

        // a Back-button history restore gets the full page
        $res = $this->actingAs($this->admin, 'web')
            ->withHeaders(['HX-Request' => 'true', 'HX-History-Restore-Request' => 'true'])
            ->get(route('admin.books'));
        $res->assertOk()->assertSee('id="catalogFilterForm"', false)->assertSee('id="copiesResults"', false);
    }

    public function test_sidebar_boosted_navigation_gets_the_full_page(): void
    {
        $this->book('Boosted');

        // hx-boost from the sidebar targets .main, which has no id, so no HX-Target is sent.
        $this->actingAs($this->admin, 'web')
            ->withHeaders(['HX-Request' => 'true', 'HX-Boosted' => 'true'])
            ->get(route('admin.books'))
            ->assertOk()
            ->assertSee('id="catalogResults"', false)
            ->assertSee('id="copiesResults"', false)
            ->assertSee('Boosted');
    }

    public function test_copies_tab_filters_and_pages_independently(): void
    {
        $this->book('Single', ['copies' => 1]);
        $this->book('Triple', ['copies' => 3, 'collection' => 'Filipiniana']);

        $res = $this->actingAs($this->admin, 'web')->get(route('admin.books', [
            'availability' => 'multiple', 'tab' => 'copies', 'collection' => 'Circulation',
        ]));
        $res->assertOk();
        $this->assertSame(['Triple'], collect($res->viewData('copiesBooks')->items())->pluck('title')->all());
        $this->assertSame(['Single'], collect($res->viewData('books')->items())->pluck('title')->all());
        $this->assertSame('copies', $res->viewData('activeTab'));

        $res = $this->actingAs($this->admin, 'web')->get(route('admin.books', ['copies_collection' => 'Circulation', 'copies_sort' => 'least-copies']));
        $this->assertSame(['Single'], collect($res->viewData('copiesBooks')->items())->pluck('title')->all());
    }

    public function test_matching_ids_returns_every_selectable_match_without_condemned_books(): void
    {
        for ($i = 1; $i <= 27; $i++) {
            $this->book(sprintf('Circ %02d', $i));
        }
        $this->book('Circ Condemned', ['is_condemned' => true, 'status' => 'condemned']);
        $this->book('Fil 01', ['collection' => 'Filipiniana']);

        $res = $this->actingAs($this->admin, 'web')
            ->getJson(route('admin.books.matching-ids', ['collection' => 'Circulation']));
        $res->assertOk()->assertJsonPath('total', 27);
        $titles = collect($res->json('books'))->pluck('title');
        $this->assertNotContains('Circ Condemned', $titles);
        $this->assertNotContains('Fil 01', $titles);
        $this->assertSame(['id', 'title', 'author', 'accession', 'isbn', 'callno'], array_keys($res->json('books.0')));

        $this->actingAs($this->admin, 'web')->getJson(route('admin.books.matching-ids'))->assertJsonPath('total', 28);
    }

    public function test_guests_cannot_list_matching_ids(): void
    {
        $this->get(route('admin.books.matching-ids'))->assertRedirect();
    }
}
