<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\BillingOpsController;
use App\Models\Department;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Milestone 11: every admin page and generic resource form works for a Super Admin; limited roles stay limited. */
class AdminCompletenessTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        Mail::fake();
    }

    public function test_every_parameterless_admin_get_route_renders_for_super_admin(): void
    {
        $this->actingAs($this->staff());
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'admin') || str_contains($route->uri(), '{')) {
                continue;
            }
            if (str_contains($route->uri(), 'staff-portal/check')) {
                continue; // JSON helper, covered in StaffPortalTest
            }
            $this->get('/'.$route->uri())->assertOk();
            $checked++;
        }

        $this->assertGreaterThan(12, $checked);
    }

    public function test_every_tab_and_generic_resource_form_renders(): void
    {
        app(TicketService::class)->open($this->customer(), Department::firstOrFail(), 'Sweep', 'Body', 'normal', null);
        $super = $this->staff();
        $this->actingAs($super);

        foreach (array_keys(BillingController::TABS) as $tab) {
            $this->get('/admin/billing?tab='.$tab)->assertOk();
        }
        foreach (array_keys(BillingOpsController::TABS) as $tab) {
            $this->get('/admin/billing-ops?tab='.$tab)->assertOk();
        }
        foreach (['status=all', 'assignee=unassigned', 'escalated=1', 'breached=1', 'priority=urgent'] as $q) {
            $this->get('/admin/tickets?'.$q)->assertOk();
        }
        $this->get('/admin/staff/'.$super->id)->assertOk();

        foreach (config('admin_resources') as $key => $cfg) {
            $this->get('/admin/r/'.$key)->assertOk();
            if (in_array('create', $cfg['actions'] ?? [], true)) {
                $this->get('/admin/r/'.$key.'/create')->assertOk();
            }
            if (in_array('edit', $cfg['actions'] ?? [], true) && ($row = $cfg['model']::query()->first())) {
                $this->get('/admin/r/'.$key.'/'.$row->getKey().'/edit')->assertOk();
            }
        }
    }

    public function test_malformed_query_values_and_a_missing_assignee_never_end_in_an_error_page(): void
    {
        $this->approve('hermes-cli-launch');
        $order = $this->placeOrder($this->customer());
        $bad = [];
        $check = function (string $url) use (&$bad) {
            foreach (['q', 'status', 'tab', 'type', 'search', 'plan', 'category', 'kind', 'service', 'gateway', 'log_status', 'tx_q', 'per_page', 'email', 'utm_source'] as $key) {
                if (($code = $this->get("{$url}?{$key}[]=x&{$key}[a][b]=y")->status()) >= 500) {
                    $bad[] = "{$url}?{$key}[] {$code}";
                }
            }
        };
        array_map($check, ["/dashboard/orders/{$order->id}", '/plans', '/docs', '/n8n-hosting', '/business-automation', '/reset-password/abc', '/dashboard/orders', '/dashboard/services', '/dashboard/tickets', '/dashboard/invoices', '/dashboard/wallet', '/dashboard/tickets/new']);

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->actingAs($this->staff());
        array_map($check, array_map(fn ($p) => "/admin/{$p}", ['orders', 'tickets', 'users', 'leads', 'wallet', 'wallet/customers', 'billing', 'billing-ops', 'plans', 'projects', 'usdt', 'ai-connectors', 'infrastructure', 'seo', 'staff', 'exports', 'settings', 'r/servers']));
        $this->assertSame([], $bad);

        $order->update(['assigned_to' => auth()->id()]);
        $this->post(route('admin.orders.assign', $order))->assertSessionHasErrors('assigned_to');
        $this->assertNotNull($order->fresh()->assigned_to);
        $this->post(route('admin.orders.assign', $order), ['assigned_to' => ''])->assertSessionHas('success');
        $this->assertNull($order->fresh()->assigned_to);
    }

    public function test_limited_roles_get_403_not_500_on_every_admin_page(): void
    {
        $this->actingAs($this->staff('sales-staff'));

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'admin') || str_contains($route->uri(), '{')) {
                continue;
            }
            $status = $this->get('/'.$route->uri())->getStatusCode();
            $this->assertContains($status, [200, 302, 403], $route->uri().' returned '.$status);
        }
    }
}
