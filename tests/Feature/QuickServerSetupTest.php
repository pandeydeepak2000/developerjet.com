<?php

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\Server;
use App\Models\Service;
use App\Services\WalletService;
use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/**
 * One-step setup on the order page: staff enter the VPS IP, username and root password (plus the app address for
 * n8n / Hermes Workspace) and the server is created, sized from the plan and assigned — ready for Deploy.
 */
class QuickServerSetupTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private const PASSWORD = 'Root-Pass-FAKE-98765';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
    }

    private function paidService(string $slug): Service
    {
        $user = $this->customer();
        app(WalletService::class)->credit($user, 5_000_000, 'admin_adjustment', 'adjust:'.uniqid(), 'Test funds');
        $plan = $this->approve($slug, 1000);
        $this->placeOrder($user, $slug, 'tok-'.uniqid(), ['use_wallet' => 1, 'setup' => [$plan->id => ['domain_mode' => 'default']]]);

        return Service::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    public function test_hermes_cli_needs_only_ip_and_password_and_is_sized_from_the_plan(): void
    {
        $service = $this->paidService('hermes-cli-launch');
        $profile = $service->plan->resourceProfile;
        $this->assertNotNull($profile);

        $admin = $this->staff('admin');
        $this->actingAs($admin)->get(route('admin.orders.show', $service->order_id))->assertOk()
            ->assertSee('VPS IP address')->assertSee('Root password')->assertDontSee('App address (subdomain)');

        $this->post(route('admin.services.setup', $service), ['ip_address' => '203.0.113.10'])->assertSessionHasErrors('ssh_password');
        $this->post(route('admin.services.setup', $service), ['ip_address' => 'not-an-ip', 'ssh_password' => self::PASSWORD])->assertSessionHasErrors('ip_address');

        $this->post(route('admin.services.setup', $service), ['ip_address' => '203.0.113.10', 'ssh_password' => self::PASSWORD])
            ->assertSessionHas('success');

        $service->refresh();
        $server = Server::findOrFail($service->server_id);
        $this->assertSame('203.0.113.10', $server->ip_address);
        $this->assertSame('root', $server->ssh_user);
        $this->assertSame(22, (int) $server->ssh_port);
        $this->assertSame('assigned', $server->status);
        $this->assertSame($service->user_id, $server->assigned_user_id);
        $this->assertSame((int) $profile->vcpu, (int) $server->cpu_capacity);
        $this->assertSame((int) $profile->ram_gb, (int) $server->ram_capacity_gb);
        $this->assertSame('unmanaged', $server->access_model);

        // Password is encrypted at rest, never logged, never shown back.
        $this->assertSame(self::PASSWORD, $server->ssh_credential);
        $this->assertStringNotContainsString(self::PASSWORD, (string) $server->getRawOriginal('ssh_credential'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'server.created_from_order']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'server.assigned']);
        $page = $this->get(route('admin.orders.show', $service->order_id))->assertOk()
            ->assertSee('password saved')->assertSee('Deploy')->assertSee('saved — leave blank to keep');
        $this->assertStringNotContainsString(self::PASSWORD, $page->getContent());
    }

    public function test_n8n_asks_for_the_app_address_and_plan_size_then_updates_keep_the_password(): void
    {
        Setting::set('n8n.resale_verified', '1');
        $service = $this->paidService('n8n-launch');
        $admin = $this->staff('admin');

        $this->actingAs($admin)->get(route('admin.orders.show', $service->order_id))->assertOk()->assertSee('App address (subdomain)');

        $base = ['ip_address' => '203.0.113.20', 'ssh_password' => self::PASSWORD, 'vcpu' => 2, 'ram_gb' => 4, 'disk_gb' => 80];
        $this->post(route('admin.services.setup', $service), $base)->assertSessionHasErrors('assigned_domain');
        $this->post(route('admin.services.setup', $service), $base + ['assigned_domain' => 'Client7.DeveloperJet.com'])->assertSessionHas('success');

        $service->refresh();
        $this->assertSame('client7.developerjet.com', $service->appDomain());
        $this->assertSame(2, $service->config['confirmed_resources']['vcpu']);
        $server = $service->server;

        // Update without a password keeps the stored one; a new IP clears the old pinned host key.
        $server->forceFill(['ssh_host_fingerprint' => 'SHA256:old'])->save();
        $this->post(route('admin.services.setup', $service), ['ip_address' => '203.0.113.21', 'assigned_domain' => 'client7.developerjet.com', 'vcpu' => 2, 'ram_gb' => 4, 'disk_gb' => 80])
            ->assertSessionHas('success');
        $server->refresh();
        $this->assertSame('203.0.113.21', $server->ip_address);
        $this->assertSame(self::PASSWORD, $server->ssh_credential);
        $this->assertNull($server->ssh_host_fingerprint);
        $this->assertSame(1, Server::count());
    }

    public function test_an_ip_already_used_by_another_customer_is_refused(): void
    {
        $this->server(['ip_address' => '203.0.113.30', 'status' => 'assigned', 'assigned_user_id' => $this->customer()->id]);
        $service = $this->paidService('hermes-cli-launch');

        $this->actingAs($this->staff('admin'))
            ->post(route('admin.services.setup', $service), ['ip_address' => '203.0.113.30', 'ssh_password' => self::PASSWORD])
            ->assertSessionHasErrors('ip_address');
        $this->assertNull($service->fresh()->server_id);
    }

    public function test_staff_without_server_rights_cannot_use_setup(): void
    {
        $service = $this->paidService('hermes-cli-launch');

        $this->actingAs($this->staff('billing-staff'))
            ->post(route('admin.services.setup', $service), ['ip_address' => '203.0.113.40', 'ssh_password' => self::PASSWORD])
            ->assertForbidden();
        $this->assertSame(0, Server::count());
    }

    public function test_server_form_shows_essentials_first_with_sensible_defaults(): void
    {
        $this->actingAs($this->staff('admin'))->get(route('admin.resource.create', 'servers'))->assertOk()
            ->assertSee('More details (optional)')->assertSee('Root password or SSH key')
            ->assertSee('name="ssh_port" value="22"', false)->assertSee('name="ssh_user" value="root"', false);
    }

    public function test_a_server_added_under_servers_is_picked_on_the_order_page_with_the_subdomain(): void
    {
        Setting::set('n8n.resale_verified', '1');
        $server = $this->server(['label' => '160.187.68.125', 'ip_address' => '160.187.68.125', 'cpu_capacity' => 0, 'ram_capacity_gb' => 0, 'storage_capacity_gb' => 0, 'access_model' => 'unmanaged']);
        $service = $this->paidService('n8n-launch');
        $admin = $this->staff('admin');
        $size = ['vcpu' => 2, 'ram_gb' => 4, 'disk_gb' => 40];

        // The added server is offered in the same form as the subdomain; the dashboard links straight to it.
        $this->actingAs($admin)->get(route('admin.orders.show', $service->order_id))->assertOk()
            ->assertSee('New VPS — I will type the IP and password below')->assertSee('160.187.68.125 (size from plan)')
            ->assertSee('App address (subdomain)');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Set up server')->assertSee('dj-admin-sidebar-scroll', false);

        // Picking a server still needs the subdomain for n8n; no IP or password is asked again.
        $this->post(route('admin.services.setup', $service), ['server_id' => $server->id] + $size)->assertSessionHasErrors('assigned_domain');
        $this->post(route('admin.services.setup', $service), ['server_id' => $server->id, 'assigned_domain' => 'client1.developerjet.com'] + $size)
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $service->refresh();
        $this->assertSame($server->id, $service->server_id);
        $this->assertSame('client1.developerjet.com', $service->appDomain());
        $this->assertSame(2, (int) $server->fresh()->cpu_capacity);
        $this->assertSame('assigned', $server->fresh()->status);
        $this->get(route('admin.orders.show', $service->order_id))->assertSee('mark delivered');
    }

    public function test_a_server_saved_with_only_ip_and_password_takes_the_plan_size_when_assigned(): void
    {
        $admin = $this->staff('admin');
        $this->actingAs($admin)->post(route('admin.resource.store', 'servers'), [
            'ip_address' => '203.0.113.60', 'provider_id' => '', 'ssh_user' => 'root', 'ssh_credential' => self::PASSWORD,
            'ssh_port' => 22, 'role' => 'customer_vps', 'access_model' => 'unmanaged', 'architecture' => 'x86_64',
            'billing_period' => 'monthly', 'status' => 'available',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $server = Server::where('ip_address', '203.0.113.60')->firstOrFail();
        $this->assertSame('203.0.113.60', $server->label, 'A blank name falls back to the IP.');
        $this->assertTrue($server->sizeUnknown());

        $service = $this->paidService('hermes-cli-launch');
        $profile = $service->plan->resourceProfile;
        $this->actingAs($admin)->get(route('admin.orders.show', $service->order_id))->assertSee('size from plan');
        $this->post(route('admin.services.assign', $service), ['server_id' => $server->id])->assertSessionHas('success');

        $server->refresh();
        $this->assertSame($server->id, $service->fresh()->server_id);
        $this->assertSame((int) $profile->vcpu, (int) $server->cpu_capacity);
        $this->assertSame((int) $profile->ram_gb, (int) $server->ram_capacity_gb);
        $this->assertSame((int) $profile->disk_gb, (int) $server->storage_capacity_gb);
    }

    public function test_deploy_shows_last_run_locks_while_running_and_reset_starts_over(): void
    {
        Setting::set('n8n.resale_verified', '1');
        $service = $this->paidService('n8n-launch');
        $admin = $this->staff('admin');
        $size = ['vcpu' => 2, 'ram_gb' => 4, 'disk_gb' => 40];
        $this->actingAs($admin)->post(route('admin.services.setup', $service), ['ip_address' => '203.0.113.80', 'ssh_password' => self::PASSWORD, 'assigned_domain' => 'reset1.developerjet.com'] + $size)->assertSessionHas('success');

        // First Deploy (live is off → test run): the order page shows the last run and offers "Deploy again".
        $this->post(route('admin.services.deploy', $service), ['mode' => 'live'])->assertRedirect();
        $this->get(route('admin.orders.show', $service->order_id))->assertOk()
            ->assertSee('Last run:')->assertSee('Test run')->assertSee('Deploy again')->assertSee('data-submit-once', false);

        // While an install is in flight the button is locked and a second deploy returns the same run.
        $running = Deployment::create(['service_id' => $service->id, 'server_id' => $service->fresh()->server_id, 'order_id' => $service->order_id,
            'requested_by' => $admin->id, 'recipe' => 'n8n', 'recipe_version' => '1.1.0', 'mode' => 'live', 'status' => 'running', 'attempt' => 9, 'idempotency_key' => 'deploy:test:9']);
        $this->get(route('admin.orders.show', $service->order_id))->assertSee('Install in progress')->assertSee('Installing…')->assertDontSee('Deploy again');
        $this->post(route('admin.services.reset', $service))->assertSessionHas('error'); // never mid-install
        $running->update(['status' => 'failed']);

        // Reset: server back to inventory (not wiped), address cleared, order back to step 1.
        $serverId = $service->fresh()->server_id;
        $this->post(route('admin.services.reset', $service))->assertSessionHas('success');
        $service->refresh();
        $this->assertNull($service->server_id);
        $this->assertNull($service->appDomain());
        $this->assertSame('pending_provisioning', $service->status);
        $this->assertSame('awaiting_provisioning', $service->order->fresh()->status);
        $this->assertSame('available', Server::find($serverId)->status);
        $this->assertNull(Server::find($serverId)->assigned_order_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'service.setup_reset']);

        // Billing staff cannot reset.
        $this->actingAs($this->staff('billing-staff'))->post(route('admin.services.reset', $service))->assertForbidden();
    }

    public function test_with_automatic_install_on_only_deploy_is_offered_for_supported_products(): void
    {
        config(['provisioning.live_enabled' => true, 'provisioning.worker' => 'ssh']);
        $admin = $this->staff('admin');

        // Hermes CLI has an approved installer: no manual "mark delivered", no test-run note.
        $cli = $this->paidService('hermes-cli-launch');
        $this->actingAs($admin)->post(route('admin.services.setup', $cli), ['ip_address' => '203.0.113.90', 'ssh_password' => self::PASSWORD])->assertSessionHas('success');
        $this->get(route('admin.orders.show', $cli->order_id))->assertOk()
            ->assertSee('▶ Deploy')->assertDontSee('mark delivered')->assertDontSee('test run');

        // Hermes Workspace: the installer is written but the owner has not approved it after a test VPS run yet:
        // say so, and keep the manual fallback. Once approved, only Deploy is offered.
        $ws = $this->paidService('hermes-workspace-launch');
        $r = $this->actingAs($admin)->post(route('admin.services.setup', $ws), ['ip_address' => '203.0.113.91', 'ssh_password' => self::PASSWORD, 'assigned_domain' => 'ws9.developerjet.com']);
        $r->assertSessionHas('success');
        $this->get(route('admin.orders.show', $ws->order_id))->assertOk()
            ->assertSee('installer is ready but not approved yet')->assertSee('mark delivered');

        Setting::set('hermes_workspace.spec_approved', '1');
        $this->get(route('admin.orders.show', $ws->order_id))->assertOk()
            ->assertSee('▶ Deploy')->assertDontSee('mark delivered')->assertDontSee('not approved yet');

        // A product with no script for one of its steps still says so (simulated by removing the script).
        config(['provisioning.recipes.hermes_workspace.commands' => []]);
        $this->get(route('admin.orders.show', $ws->order_id))->assertOk()
            ->assertSee('is not ready yet')->assertSee('mark delivered');
    }

    public function test_ai_complete_bundle_asks_for_the_n8n_and_workspace_addresses(): void
    {
        $service = $this->paidService('ai-complete-bundle');
        $admin = $this->staff('admin');
        $this->actingAs($admin)->get(route('admin.orders.show', $service->order_id))->assertOk()
            ->assertSee('n8n address (subdomain)')->assertSee('Hermes Workspace address (subdomain)');

        $base = ['ip_address' => '203.0.113.95', 'ssh_password' => self::PASSWORD, 'assigned_domain' => 'n8n-c1.developerjet.com', 'vcpu' => 10, 'ram_gb' => 24, 'disk_gb' => 300];
        $this->post(route('admin.services.setup', $service), $base)->assertSessionHasErrors('workspace_domain');
        $this->post(route('admin.services.setup', $service), $base + ['workspace_domain' => 'bad domain; id'])->assertSessionHasErrors('workspace_domain');
        $this->post(route('admin.services.setup', $service), $base + ['workspace_domain' => 'n8n-c1.developerjet.com'])->assertSessionHasErrors('workspace_domain');
        $this->post(route('admin.services.setup', $service), $base + ['workspace_domain' => 'WS-C1.developerjet.com'])->assertSessionHas('success');

        $service->refresh();
        $this->assertSame('n8n-c1.developerjet.com', $service->appDomain());
        $this->assertSame('ws-c1.developerjet.com', $service->secondDomain());
        $this->get(route('admin.orders.show', $service->order_id))->assertOk()->assertSee('ws-c1.developerjet.com')->assertSee('▶ Deploy');

        // Another order cannot reuse either address.
        $other = $this->paidService('n8n-launch');
        Setting::set('n8n.resale_verified', '1');
        $this->actingAs($admin)->post(route('admin.services.setup', $other), ['ip_address' => '203.0.113.96', 'ssh_password' => self::PASSWORD, 'assigned_domain' => 'ws-c1.developerjet.com', 'vcpu' => 2, 'ram_gb' => 4, 'disk_gb' => 40])
            ->assertSessionHasErrors('assigned_domain');

        // Start over clears both addresses.
        $this->actingAs($admin)->post(route('admin.services.reset', $service))->assertSessionHas('success');
        $this->assertNull($service->fresh()->secondDomain());
    }

    public function test_mark_delivered_hands_the_server_to_the_customer_with_login_and_key_help(): void
    {
        $service = $this->paidService('hermes-cli-launch');
        $admin = $this->staff('admin');
        $customer = $service->user;

        // Before delivery the customer sees no IP or password.
        $this->actingAs($customer, 'web')->get(route('dashboard.services.show', $service))->assertOk()
            ->assertDontSee('id="access"', false)->assertDontSee(self::PASSWORD);

        $this->actingAs($admin)->post(route('admin.services.delivered', $service))->assertSessionHas('error'); // no server yet
        $this->post(route('admin.services.setup', $service), ['ip_address' => '203.0.113.70', 'ssh_password' => self::PASSWORD])->assertSessionHas('success');
        $this->post(route('admin.services.delivered', $service))->assertSessionHas('success');

        $service->refresh();
        $this->assertSame('active', $service->status);
        $this->assertSame('active', $service->order->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'service.delivered_manually']);

        // The customer now sees IP, root user, the password (hidden until Show), the SSH command and the key command.
        $page = $this->actingAs($customer, 'web')->get(route('dashboard.services.show', $service))->assertOk()
            ->assertSee('Server login')->assertSee('203.0.113.70')->assertSee('ssh root@203.0.113.70')
            ->assertSee('PuTTY')->assertSee('hermes config set OPENROUTER_API_KEY your-key-here');
        $this->assertStringContainsString('type="password" value="'.self::PASSWORD.'"', $page->getContent());

        // Another customer never sees it; staff without deploy rights cannot deliver.
        $this->actingAs($this->customer(), 'web')->get(route('dashboard.services.show', $service))->assertForbidden();
        $this->actingAs($this->staff('billing-staff'))->post(route('admin.services.delivered', $service))->assertForbidden();
    }
}
