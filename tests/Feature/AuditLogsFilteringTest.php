<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuditLogsFilteringTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::forceCreate([
            'name'     => 'Admin',
            'email'    => 'audit-admin@example.com',
            'password' => Hash::make('correct-horse-9'),
            'role'     => 'admin',
        ]);
        ActivityLog::query()->delete(); // creating the admin may log an event
        ActivityLog::forceCreate(['action' => 'book_created', 'description' => 'Created Alpha Book', 'performed_by_type' => 'admin']);
        ActivityLog::forceCreate(['action' => 'user_archived', 'description' => 'Archived student Beta', 'performed_by_type' => 'admin']);
    }

    public function test_full_page_includes_filters_and_history_tabs(): void
    {
        $res = $this->actingAs($this->admin, 'web')->get(route('admin.audit-logs.index'));
        $res->assertOk()
            ->assertSee('id="auditFilterForm"', false)
            ->assertSee('id="auditResults"', false)
            ->assertSee('id="panel-damage"', false)
            ->assertSee('hx-history="false"', false);
    }

    public function test_htmx_filter_request_returns_only_the_results_table(): void
    {
        $res = $this->actingAs($this->admin, 'web')
            ->withHeaders(['HX-Request' => 'true', 'HX-Target' => 'auditResults'])
            ->get(route('admin.audit-logs.index', ['action' => 'book_created']));

        $res->assertOk()
            ->assertSee('id="auditResults"', false)
            ->assertSee('data-total="1"', false)
            ->assertSee('Created Alpha Book')
            ->assertDontSee('Archived student Beta')
            ->assertDontSee('id="auditFilterForm"', false)
            ->assertDontSee('id="panel-damage"', false);
    }

    // (The free-text search uses MySQL JSON functions, so it is checked against
    // MySQL in the browser rather than here on SQLite.)
    public function test_filters_apply_to_partial_and_full_page_alike(): void
    {
        $params = ['action' => 'user_archived', 'sort' => 'oldest'];
        $partial = $this->actingAs($this->admin, 'web')
            ->withHeaders(['HX-Request' => 'true', 'HX-Target' => 'auditResults'])
            ->get(route('admin.audit-logs.index', $params));
        $partial->assertSee('Archived student Beta')->assertDontSee('Created Alpha Book');

        $full = $this->actingAs($this->admin, 'web')->get(route('admin.audit-logs.index', $params));
        $full->assertSee('Archived student Beta')->assertDontSee('Created Alpha Book');
        $this->assertSame(1, $full->viewData('logs')->total());
    }

    public function test_history_restore_gets_the_full_page(): void
    {
        $this->actingAs($this->admin, 'web')
            ->withHeaders(['HX-Request' => 'true', 'HX-History-Restore-Request' => 'true'])
            ->get(route('admin.audit-logs.index', ['module' => 'books']))
            ->assertOk()
            ->assertSee('id="auditFilterForm"', false);
    }
}
