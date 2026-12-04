<?php

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\Server;
use App\Models\Service;
use App\Services\Provisioning\RecipeRegistry;
use App\Services\Provisioning\RemoteTransport;
use App\Services\WalletService;
use Database\Seeders\AgentHostingCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\BuildsFixtures;
use Tests\Concerns\FakeTransport;
use Tests\TestCase;

/**
 * Reboot lock and server activity log: after Reboot every server button is paused until the server is really back
 * (fresh uptime), the panel says so instead of showing SSH errors, and both the customer and staff can see who ran
 * which action and when. Also: the order page's "Save & deploy now" and the removed refund box.
 */
class RebootLockTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private const PASSWORD = 'Root-Pass-FAKE-77777';

    private static int $ip = 0;

    private FakeTransport $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        config(['provisioning.live_enabled' => true, 'provisioning.worker' => 'ssh']);
        $this->t = new FakeTransport;
        $this->app->instance(RemoteTransport::class, $this->t);
        Cache::flush();
    }

    private function stats(int $uptime): void
    {
        $this->t->outputs[RecipeRegistry::script('common/stats')] = "cpu_permille=100\ncpu_cores=2\nmem_total_kb=4000000\nmem_used_kb=1000000\n"
            ."disk_total_kb=50000000\ndisk_used_kb=10000000\nuptime_s={$uptime}\n";
    }

    private function paid(string $slug = 'n8n-launch'): Service
    {
        $user = $this->customer();
        app(WalletService::class)->credit($user, 5_000_000, 'admin_adjustment', 'adjust:'.uniqid(), 'Test funds');
        $plan = $this->approve($slug, 1000);
        $this->placeOrder($user, $slug, 'tok-'.uniqid(), ['use_wallet' => 1, 'setup' => [$plan->id => ['domain_mode' => 'default']]]);

        return Service::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    private function setupData(string $domain): array
    {
        return ['ip_address' => '203.0.113.'.(60 + self::$ip++), 'ssh_password' => self::PASSWORD, 'assigned_domain' => $domain, 'vcpu' => 2, 'ram_gb' => 4, 'disk_gb' => 40];
    }

    private function delivered(): Service
    {
        $service = $this->paid();
        $this->actingAs($this->staff('admin'))->post(route('admin.services.setup', $service), $this->setupData('flows'.self::$ip.'.developerjet.com'))->assertSessionHas('success');
        $this->post(route('admin.services.delivered', $service))->assertSessionHas('success');

        return $service->fresh();
    }

    public function test_reboot_locks_the_panel_until_the_server_is_really_back(): void
    {
        $service = $this->delivered();
        $reboot = RecipeRegistry::script('common/reboot');
        $this->stats(900000);

        $this->actingAs($service->user, 'web')->post(route('dashboard.services.action', [$service, 'reboot']))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Reboot started'));
        $this->assertNotNull($service->fresh()->config['reboot_started_at'] ?? null);
        $this->assertSame(1, collect($this->t->commands)->filter(fn ($c) => $c === $reboot)->count());

        // The page explains the reboot and every server button is disabled.
        $this->get(route('dashboard.services.show', $service))->assertOk()
            ->assertSee('Reboot in progress')->assertSee('by you')->assertSee('data-reboot-watch', false)
            ->assertSee('Rebooting…')->assertSee('Server activity');

        // A second press is refused with a friendly message and nothing runs on the server.
        $this->post(route('dashboard.services.action', [$service, 'reboot']))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'rebooting') && ! str_contains($m, 'SSH'));
        $this->assertSame(1, collect($this->t->commands)->filter(fn ($c) => $c === $reboot)->count());

        // Straight after the press: "rebooting", without touching the server.
        $before = count($this->t->commands);
        $this->getJson(route('dashboard.services.stats', $service))->assertOk()->assertJsonPath('rebooting', true)->assertJsonPath('ok', false);
        $this->assertCount($before, $this->t->commands);

        // 40 s later the server answers but has not restarted yet (old uptime): still rebooting.
        $this->travel(40)->seconds();
        $this->getJson(route('dashboard.services.stats', $service))->assertJsonPath('rebooting', true);

        // Unreachable while it restarts: still "rebooting", not an SSH error.
        $this->travel(10)->seconds();
        $this->t->hostKeyMismatch = true;
        $this->getJson(route('dashboard.services.stats', $service))->assertJsonPath('rebooting', true)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'rebooting'));

        // Back with a fresh uptime: unlocked, and the page is normal again.
        $this->travel(30)->seconds();
        $this->t->hostKeyMismatch = false;
        $this->stats(25);
        $this->getJson(route('dashboard.services.stats', $service))->assertJsonPath('rebooting', false)->assertJsonPath('ok', true)->assertJsonPath('back_online', true);
        $this->assertArrayNotHasKey('reboot_started_at', $service->fresh()->config);
        $this->get(route('dashboard.services.show', $service))->assertDontSee('Reboot in progress')->assertSee('⟳ Reboot');
        $this->post(route('dashboard.services.action', [$service, 'reboot']))->assertSessionHas('success');
    }

    public function test_the_lock_expires_on_its_own_if_the_server_never_answers(): void
    {
        $service = $this->delivered();
        $this->actingAs($service->user, 'web')->post(route('dashboard.services.action', [$service, 'reboot']))->assertSessionHas('success');

        $this->travel(11)->minutes();
        $this->get(route('dashboard.services.show', $service))->assertDontSee('Reboot in progress');
        $this->t->hostKeyMismatch = true;
        $this->post(route('dashboard.services.action', [$service, 'reboot']))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'may be restarting'));
    }

    public function test_staff_see_who_ran_what_and_the_reboot_lock(): void
    {
        $service = $this->delivered();
        $this->stats(900000);
        $this->actingAs($service->user, 'web')->post(route('dashboard.services.action', [$service, 'reboot']))->assertSessionHas('success');

        $admin = $this->staff('admin');
        $this->actingAs($admin)->get(route('admin.orders.show', $service->order_id))->assertOk()
            ->assertSee('Server activity')->assertSee($service->user->email)->assertSee('Customer')
            ->assertSee('Reboot in progress')->assertSee(route('admin.services.reboot-status', $service));

        // Staff are blocked too while it reboots, with the same plain message.
        $this->post(route('admin.services.action', [$service, 'reboot']))->assertSessionHas('error', fn ($m) => str_contains($m, 'rebooting'));
        $this->getJson(route('admin.services.reboot-status', $service))->assertOk()->assertJsonPath('rebooting', true);

        $this->travel(60)->seconds();
        $this->stats(30);
        $this->getJson(route('admin.services.reboot-status', $service))->assertJsonPath('rebooting', false);

        $this->post(route('admin.services.action', [$service, 'reboot']))->assertSessionHas('success');
        $this->get(route('admin.orders.show', $service->order_id))->assertSee($admin->email)->assertSee('Staff');

        // Only staff who may deploy can poll it.
        $this->actingAs($this->staff('billing-staff'))->getJson(route('admin.services.reboot-status', $service))->assertForbidden();
    }

    public function test_save_and_deploy_starts_the_install_and_the_refund_box_is_gone(): void
    {
        $service = $this->paid();
        $admin = $this->staff('admin');

        $this->actingAs($admin)->get(route('admin.orders.show', $service->order_id))->assertOk()
            ->assertSee('Save &amp; deploy now', false)->assertDontSee('Refund reason')->assertDontSee('Request refund');

        $response = $this->post(route('admin.services.setup', $service), $this->setupData('go'.self::$ip.'.developerjet.com') + ['deploy_now' => 1]);
        $deployment = Deployment::where('service_id', $service->id)->latest('id')->firstOrFail();
        $response->assertRedirect(route('admin.deployments.show', $deployment))->assertSessionHas('success', fn ($m) => str_contains($m, 'Install started'));
        $this->assertSame('live', $deployment->mode);
    }

    public function test_a_vps_used_by_another_order_says_which_one_and_purge_frees_it_for_a_new_test(): void
    {
        $old = $this->delivered();
        $ip = $old->server->ip_address;
        $old->server->forceFill(['ssh_host_fingerprint' => 'SHA256:old-host-key'])->save(); // pinned while it ran the old app
        $number = $old->order->number;

        $new = $this->paid();
        $admin = $this->staff('admin');
        $data = ['ip_address' => $ip, 'ssh_password' => self::PASSWORD, 'assigned_domain' => 'retry'.self::$ip.'.developerjet.com', 'vcpu' => 2, 'ram_gb' => 4, 'disk_gb' => 40];
        $this->actingAs($admin)->from(route('admin.orders.show', $new->order_id))->post(route('admin.services.setup', $new), $data + ['deploy_now' => 1])
            ->assertSessionHasErrors('ip_address');
        $this->assertStringContainsString("This VPS ({$ip}) is already in use by order {$number}", session('errors')->first('ip_address'));
        $this->get(route('admin.orders.show', $new->order_id))->assertSee('Not saved:')->assertSee('php artisan orders:purge '.$number);

        // Purge the old test order: the server record stays, is released and forgets its old host key.
        $this->artisan('orders:purge', ['number' => $number])->expectsQuestion('Type the order number to permanently delete it', $number)->assertSuccessful();
        $server = Server::where('ip_address', $ip)->firstOrFail();
        $this->assertSame('available', $server->status);
        $this->assertNull($server->ssh_host_fingerprint);

        // The same VPS now saves and deploys on the new order.
        $this->t->fingerprint = 'SHA256:reinstalled-host-key';
        $this->post(route('admin.services.setup', $new), $data + ['deploy_now' => 1])->assertRedirectContains('/deployments/');
        $this->assertSame($server->id, $new->fresh()->server_id);
    }

    public function test_node_js_customers_get_a_deploy_guide_not_an_ai_key_box(): void
    {
        $this->seed(AgentHostingCatalogSeeder::class); // Node.js plans live in the owner catalogue seeder
        $service = $this->paid('nodejs-hosting-maple');
        $this->actingAs($this->staff('admin'))->post(route('admin.services.setup', $service), $this->setupData('unused.developerjet.com'))->assertSessionHas('success');
        $this->post(route('admin.services.delivered', $service))->assertSessionHas('success');
        $service = $service->fresh();

        $this->actingAs($service->user, 'web')->get(route('dashboard.services.show', $service))->assertOk()
            ->assertSee('Deploy your Node.js app')->assertSee('Put your app on the server')->assertSee('Open it on your domain with HTTPS')
            ->assertSee('git clone https://github.com/you/your-app.git /var/www/app')   // into the folder, not "." (it is not empty)
            ->assertSee('reverse_proxy 127.0.0.1:3000')->assertSee('DNS A record to '.$service->server->ip_address)
            ->assertDontSee('Add your AI API key')->assertDontSee('your-key-here');
    }

    public function test_save_and_deploy_keeps_the_save_and_explains_when_the_installer_is_not_approved(): void
    {
        $service = $this->paid('openclaw-starter');
        $admin = $this->staff('admin');

        // Gate closed: only the plain Save button is offered.
        $this->actingAs($admin)->get(route('admin.orders.show', $service->order_id))->assertOk()->assertDontSee('Save &amp; deploy now', false);

        $this->post(route('admin.services.setup', $service), $this->setupData('claw'.self::$ip.'.developerjet.com') + ['deploy_now' => 1])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'saved'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'not approved'));
        $this->assertNotNull($service->fresh()->server_id);
        $this->assertSame(0, Deployment::where('service_id', $service->id)->count());
    }
}
