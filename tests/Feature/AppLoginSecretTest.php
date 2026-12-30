<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Service;
use App\Services\Provisioning\RecipeRegistry;
use App\Services\Provisioning\RemoteTransport;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\Concerns\FakeTransport;
use Tests\TestCase;

/**
 * OpenClaw / Hermes Workspace sign-in from the customer panel: the app's own login (OpenClaw gateway token, Workspace
 * password) is read from the server only when the owner presses the button, returned to the browser, and never
 * stored, logged or written to the audit trail. OpenClaw's browser pairing is approved from the panel.
 */
class AppLoginSecretTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private const PASSWORD = 'Root-Pass-FAKE-55555';

    private const TOKEN = '3f9c0a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f6a7b8c9d0e1f2a3b';

    private static int $ip = 0;

    private FakeTransport $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        config(['provisioning.live_enabled' => true, 'provisioning.worker' => 'ssh']);
        $this->t = new FakeTransport;
        $this->app->instance(RemoteTransport::class, $this->t);
    }

    private function delivered(string $slug, array $setup = []): Service
    {
        $user = $this->customer();
        app(WalletService::class)->credit($user, 5_000_000, 'admin_adjustment', 'adjust:'.uniqid(), 'Test funds');
        $plan = $this->approve($slug, 1000);
        $this->placeOrder($user, $slug, 'tok-'.uniqid(), ['use_wallet' => 1, 'setup' => [$plan->id => ['domain_mode' => 'default']]]);
        $service = Service::where('user_id', $user->id)->latest('id')->firstOrFail();

        $this->actingAs($this->staff('admin'))->post(route('admin.services.setup', $service), $setup + ['ip_address' => '203.0.113.'.(150 + self::$ip++), 'ssh_password' => self::PASSWORD,
            'assigned_domain' => 'claw1.developerjet.com', 'vcpu' => 2, 'ram_gb' => 4, 'disk_gb' => 40])->assertSessionHas('success');
        if ($service->fresh()->status !== 'active') { // installer not approved yet: staff install it and hand it over
            $this->post(route('admin.services.delivered', $service))->assertSessionHas('success');
        }

        return $service->fresh();
    }

    public function test_openclaw_owner_sees_sign_in_steps_and_gets_the_token_without_it_being_logged(): void
    {
        $service = $this->delivered('openclaw-starter');
        $this->t->outputs[RecipeRegistry::script('openclaw/secret')] = 'TOKEN='.self::TOKEN."\n";

        $page = $this->actingAs($service->user, 'web')->get(route('dashboard.services.show', $service))->assertOk()
            ->assertSee('Sign in to OpenClaw')->assertSee('Show login token')->assertSee('Approve my browser')
            ->assertSee(route('dashboard.services.app-secret', $service))->assertSee('sudo -iu openclaw');
        $this->assertStringNotContainsString(self::TOKEN, $page->getContent(), 'never in the page HTML');

        $this->postJson(route('dashboard.services.app-secret', $service))->assertOk()
            ->assertJsonPath('secret', self::TOKEN)->assertHeader('Cache-Control', 'no-store, private');

        $this->assertContains(RecipeRegistry::script('openclaw/secret'), $this->t->commands);
        $this->assertFalse($this->t->connected);
        $this->assertDatabaseHas('audit_logs', ['action' => 'server.app_secret_viewed']);
        foreach (AuditLog::all() as $log) {
            $this->assertStringNotContainsString(self::TOKEN, json_encode($log->toArray()));
        }
    }

    public function test_the_token_endpoint_is_owner_only_and_fails_safely(): void
    {
        $service = $this->delivered('openclaw-starter');

        // Someone else's service.
        $this->actingAs($this->customer(), 'web')->postJson(route('dashboard.services.app-secret', $service))->assertNotFound();

        // The server did not return a token: a readable error, no secret.
        $this->t->outputs[RecipeRegistry::script('openclaw/secret')] = "NO_TOKEN\n";
        $this->actingAs($service->user, 'web')->postJson(route('dashboard.services.app-secret', $service))->assertStatus(422)
            ->assertJsonMissingPath('secret')->assertJsonPath('message', fn ($m) => str_contains($m, 'could not be read'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'server.app_secret_failed']);

        // Products without an app login (n8n) have no such endpoint.
        $n8n = $this->delivered('n8n-launch', ['assigned_domain' => 'n8n-x.developerjet.com']);
        $this->actingAs($n8n->user, 'web')->postJson(route('dashboard.services.app-secret', $n8n))->assertNotFound();
    }

    public function test_approve_my_browser_runs_the_reviewed_pairing_script(): void
    {
        $service = $this->delivered('openclaw-starter');
        $script = RecipeRegistry::script('openclaw/approve_device');
        $this->t->outputs[$script] = "Approved 1 browser(s). Reload the OpenClaw page.\n";

        $this->actingAs($service->user, 'web')->post(route('dashboard.services.action', [$service, 'approve_device']))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Approved 1 browser(s)'));
        $this->assertContains($script, $this->t->commands);

        // Not offered for products without pairing.
        $n8n = $this->delivered('n8n-launch', ['assigned_domain' => 'n8n-y.developerjet.com']);
        $this->actingAs($n8n->user, 'web')->post(route('dashboard.services.action', [$n8n, 'approve_device']))->assertNotFound();
    }

    public function test_openclaw_scripts_keep_the_token_out_of_the_install_log(): void
    {
        $gateway = RecipeRegistry::script('openclaw/gateway');
        // Every openclaw command goes through oc(), whose output passes hide(); the token is never echoed.
        $this->assertStringContainsString('openclaw "$@" 2>&1 | hide', $gateway);
        $this->assertDoesNotMatchRegularExpression('/^\s*(echo|printf)[^\n]*\$TOKEN/m', $gateway);
        $this->assertStringContainsString('gateway.bind loopback', $gateway);
        $this->assertStringContainsString('User=$U', $gateway);
        $this->assertDoesNotMatchRegularExpression('/^\s*(echo|printf)[^\n]*\$NEW/m', RecipeRegistry::script('openclaw/reset_login'));

        $render = app(RecipeRegistry::class)->render('configure_https', 'claw1.example.com', 'openclaw');
        $this->assertStringContainsString("D='claw1.example.com'", $render);
        $this->assertStringContainsString('reverse_proxy 127.0.0.1:18789', $render);
    }

    public function test_bundle_renders_both_addresses_and_rejects_bad_ones(): void
    {
        $registry = app(RecipeRegistry::class);
        $out = $registry->render('install_bundle', 'n8n.example.com', 'bundle', 'ws.example.com');
        $this->assertStringContainsString("D='n8n.example.com'", $out);
        $this->assertStringContainsString("W='ws.example.com'", $out);
        $this->assertStringNotContainsString('{workspace_domain}', $out);

        foreach ([null, 'a.com; id', '$(id).example.com'] as $bad) {
            try {
                $registry->render('install_bundle', 'n8n.example.com', 'bundle', $bad);
                $this->fail('Accepted: '.var_export($bad, true));
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        // Every script a recipe action or app login refers to is shipped.
        foreach (config('provisioning.recipes') as $kind => $recipe) {
            foreach (array_merge(array_values($recipe['actions'] ?? []), [($recipe['app_secret']['script'] ?? null)]) as $cmd) {
                if ($cmd && str_starts_with($cmd, '@')) {
                    $this->assertFileExists(resource_path('provisioning/'.substr($cmd, 1).'.sh'), $kind);
                }
            }
        }
    }
}
