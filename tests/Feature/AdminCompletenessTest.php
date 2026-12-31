<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\BillingOpsController;
use App\Http\Controllers\Admin\SettingsController;
use App\Models\Addon;
use App\Models\Department;
use App\Models\ProductCategory;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\File;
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

    public function test_generic_resources_only_use_relations_that_exist(): void
    {
        foreach (config('admin_resources') as $key => $cfg) {
            $relations = array_merge($cfg['with'] ?? [], array_map(fn ($c) => strstr($c[0], '.', true), array_filter($cfg['columns'], fn ($c) => str_contains($c[0], '.'))));
            foreach (array_unique($relations) as $relation) {
                $this->assertTrue((new $cfg['model'])->isRelation($relation), "{$key}: {$relation}");
            }
        }
    }

    public function test_every_number_staff_can_type_has_a_maximum_its_column_can_hold(): void
    {
        $fields = [];
        foreach (config('admin_resources') as $key => $cfg) {
            foreach ($cfg['fields'] ?? [] as $f) {
                $fields["{$key}.{$f[0]}"] = [$f[2] === 'money' ? 100 : 1, explode('|', $f[3])];
            }
        }
        foreach (SettingsController::schema() as $section) {
            foreach ($section['fields'] as $f) {
                $fields["settings.{$f[0]}"] = [1, is_array($f[3]) ? $f[3] : explode('|', $f[3])];
            }
        }
        $big = ['disk_gb' => 4_294_967_295]; // unsigned int; the other counters are unsigned smallint (65,535)
        $checked = 0;
        foreach ($fields as $name => [$scale, $rules]) {
            if (! array_intersect(['numeric', 'integer'], array_filter($rules, is_string(...)))) {
                continue;
            }
            $limits = array_filter($rules, fn ($r) => is_string($r) && preg_match('/^(max|between):|^regex:/', $r));
            $this->assertNotEmpty($limits, "{$name} has no maximum");
            $field = substr(strrchr($name, '.'), 1);
            foreach ($limits as $rule) {
                if ($scale === 1 && ! str_starts_with($rule, 'regex') && ! str_starts_with($name, 'settings.')) {
                    $this->assertLessThanOrEqual($big[$field] ?? 65535, (int) substr($rule, max(strrpos($rule, ','), strrpos($rule, ':')) + 1), $name);
                }
            }
            $checked++;
        }
        $this->assertGreaterThan(30, $checked);

        $this->actingAs($this->staff());
        $addon = Addon::firstOrFail();
        $data = ['name' => $addon->name, 'slug' => $addon->slug, 'billing_type' => $addon->billing_type, 'is_active' => 1];
        $this->put('/admin/r/addons/'.$addon->id, $data + ['price_minor' => '100.50'])->assertSessionHas('success');
        foreach (['999999999999999999999999', '1e30', '10000000.01', '-1'] as $value) {
            $this->put('/admin/r/addons/'.$addon->id, $data + ['price_minor' => $value])->assertSessionHasErrors('price_minor');
        }
        $this->assertSame(10050, (int) $addon->fresh()->price_minor, 'refused, never cut to the maximum');

        $plan = $this->approve('hermes-cli-launch');
        $plan->update(['stock' => 5]);
        $form = ['product_category_id' => $plan->product_category_id, 'name' => $plan->name, 'slug' => $plan->slug, 'tax_class' => 'standard', 'visibility' => 'public',
            'kind' => 'hosting', 'fulfilment' => 'provisioned', 'price_status' => 'approved', 'is_active' => 1, 'monthly' => '1000', 'stock' => 5];
        foreach (['monthly' => '999999999999999999999999', 'yearly' => '10000001', 'setup_fee' => '10000001', 'stock' => '2147483648', 'sort_order' => '65536', 'disk_gb' => '65536'] as $field => $value) {
            $this->put(route('admin.plans.update', $plan), [$field => $value] + $form)->assertSessionHasErrors($field);
        }
        $this->assertSame([100000, 5], [(int) $plan->prices()->where('billing_interval', 'monthly')->value('amount_minor'), $plan->fresh()->stock]);
    }

    public function test_an_optional_number_can_be_cleared_and_a_blank_secret_is_kept(): void
    {
        $this->actingAs($this->staff());
        $dep = Department::firstOrFail();
        $dep->update(['sla_first_response_hours' => 4, 'sla_resolution_hours' => 8]);
        $data = ['name' => $dep->name, 'slug' => $dep->slug, 'is_active' => 1];
        $this->put('/admin/r/departments/'.$dep->id, $data)->assertSessionHas('success'); // not sent: kept
        $this->assertSame(4, (int) $dep->fresh()->sla_first_response_hours);
        $this->put('/admin/r/departments/'.$dep->id, $data + ['sla_first_response_hours' => '', 'sla_resolution_hours' => '6'])->assertSessionHas('success');
        $this->assertNull($dep->fresh()->sla_first_response_hours);
        $this->assertSame(6, (int) $dep->fresh()->sla_resolution_hours);

        // "Blank = taken from the plan" is stored as 0 there; a stored password is never cleared by a blank field.
        $server = $this->server(['ssh_credential' => 'root-secret', 'ssh_user' => 'root']);
        $row = ['ip_address' => $server->ip_address, 'ssh_port' => 22, 'ssh_user' => 'root', 'role' => 'customer_vps', 'access_model' => 'unmanaged', 'architecture' => 'x86_64',
            'billing_period' => 'monthly', 'status' => 'available', 'cpu_capacity' => '', 'ram_capacity_gb' => '', 'storage_capacity_gb' => '', 'ssh_credential' => ''];
        $this->put('/admin/r/servers/'.$server->id, $row)->assertSessionHasNoErrors()->assertSessionHas('success');
        $server->refresh();
        $this->assertSame([0, 0, 0], [(int) $server->cpu_capacity, (int) $server->ram_capacity_gb, (int) $server->storage_capacity_gb]);
        $this->assertSame('root-secret', $server->ssh_credential);

        $category = ProductCategory::firstOrFail();
        $category->update(['sort_order' => 7]);
        $this->put('/admin/r/categories/'.$category->id, ['name' => $category->name, 'slug' => $category->slug, 'sort_order' => '', 'is_active' => 1])->assertSessionHas('success');
        $this->assertSame(0, (int) $category->fresh()->sort_order);
    }

    public function test_every_pushed_stack_is_printed_by_the_layout_of_that_view(): void
    {
        $views = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            $views[str_replace(['/', '\\', '.blade.php'], ['.', '.', ''], $file->getRelativePathname())] = $file->getContents();
        }
        $layouts = [];
        foreach ($views as $html) {
            if (preg_match('/@extends\([\'"]([^\'"]+)/', $html, $m)) {
                $layouts[$m[1]] = $m[1];
            }
        }
        $missing = [];
        $checked = 0;
        foreach ($views as $name => $html) {
            preg_match_all('/@(?:push|pushOnce|prepend|prependOnce|pushIf)\([^\'"]*[\'"]([^\'"]+)/', $html, $pushes);
            // A partial or component without a layout of its own may be used in any of them.
            $used = preg_match('/@extends\([\'"]([^\'"]+)/', $html, $m) ? [$m[1]] : $layouts;
            foreach (array_unique($pushes[1]) as $stack) {
                foreach ($used as $layout) {
                    if (! preg_match('/@stack\([\'"]'.preg_quote($stack, '/').'[\'"]/', $views[$layout] ?? '')) {
                        $missing[] = "{$name} pushes to \"{$stack}\", which {$layout} never prints";
                    }
                    $checked++;
                }
            }
        }
        $this->assertSame([], $missing);
        $this->assertGreaterThan(3, $checked);
    }

    public function test_admin_invoice_page_carries_the_same_invoice_look_as_the_client_page(): void
    {
        $this->approve('hermes-cli-launch');
        $order = $this->placeOrder($customer = $this->customer());
        $invoice = $order->invoices()->firstOrFail();
        $client = $this->actingAs($customer, 'web')->get(route('dashboard.invoices.show', $invoice))->assertOk()->getContent();
        $admin = $this->actingAs($this->staff())->get(route('admin.invoices.show', $invoice))->assertOk()->getContent();
        preg_match_all('/<style>.*?<\/style>/s', view('invoices._styles')->render().view('invoices._screen')->render(), $blocks);
        $this->assertCount(2, $blocks[0]);
        foreach ($blocks[0] as $css) {
            $this->assertStringContainsString($css, $client);
            $this->assertStringContainsString($css, strstr($admin, '</head>', true));
        }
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
