<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\McpConnection;
use App\Models\McpRequestLog;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Mcp\McpConnectionService;
use App\Services\TicketService;
use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** MCP server: protocol, token auth, per-customer isolation, scopes, limits, logging and the dashboard / admin screens. */
class McpServerTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        RateLimiter::clear('mcp-auth-fail|127.0.0.1');
    }

    /** @return array{0: McpConnection, 1: string} */
    private function connect(User $user, ?array $scopes = null, array $extra = []): array
    {
        return app(McpConnectionService::class)->create($user, [
            'name' => 'Test connector', 'client' => 'cline', 'scopes' => $scopes ?? config('mcp.default_scopes'), 'allow_url_token' => true,
        ] + $extra, $user);
    }

    private function rpc(string $token, string $method, array $params = [], int|string|null $id = 1)
    {
        $body = ['jsonrpc' => '2.0', 'method' => $method, 'params' => (object) $params] + ($id === null ? [] : ['id' => $id]);

        return $this->postJson('/mcp', $body, ['Authorization' => 'Bearer '.$token]);
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        return $this->rpc($token, 'tools/call', ['name' => $name, 'arguments' => (object) $args])->assertOk()->json('result');
    }

    private function service(User $user, string $label = 'n8n · Mine'): Service
    {
        $plan = $this->approve('hermes-cli-launch');

        return Service::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'label' => $label, 'kind' => 'hermes_cli', 'status' => 'active']);
    }

    private function ticket(User $user, string $subject = 'Help with n8n'): Ticket
    {
        return app(TicketService::class)->open($user, Department::firstOrFail(), $subject, 'First message', 'normal', null);
    }

    public function test_handshake_lists_tools_and_answers_like_a_streamable_http_server(): void
    {
        [, $token] = $this->connect($this->customer(['name' => 'Asha']));

        $init = $this->rpc($token, 'initialize', [
            'protocolVersion' => '2025-03-26', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'Cline', 'version' => '3.20.0'],
        ])->assertOk()->assertHeader('MCP-Protocol-Version')->json();
        $this->assertSame('2025-03-26', $init['result']['protocolVersion']);
        $this->assertSame('developerjet', $init['result']['serverInfo']['name']);
        $this->assertArrayHasKey('tools', $init['result']['capabilities']);
        $this->assertStringContainsString('Asha', $init['result']['instructions']);

        // Unknown version → newest supported one.
        $this->assertSame(config('mcp.protocol_versions')[0], $this->rpc($token, 'initialize', ['protocolVersion' => '1999-01-01'])->json('result.protocolVersion'));

        // Notification → 202, empty body.
        $this->rpc($token, 'notifications/initialized', [], null)->assertStatus(202)->assertContent('');

        $this->rpc($token, 'ping')->assertOk()->assertJsonPath('result', []);
        $names = collect($this->rpc($token, 'tools/list')->assertOk()->json('result.tools'))->pluck('name')->all();
        $this->assertContains('list_services', $names);
        $this->assertContains('search', $names);
        $this->assertNotContains('create_ticket', $names, 'write tools are not granted by default');

        $this->rpc($token, 'no/such/method')->assertOk()->assertJsonPath('error.code', -32601);
        $this->postJson('/mcp', ['jsonrpc' => '1.0', 'id' => 1, 'method' => 'ping'], ['Authorization' => 'Bearer '.$token])->assertJsonPath('error.code', -32600);
        $this->call('POST', '/mcp', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'application/json'], '{not json')
            ->assertStatus(400)->assertJsonPath('error.code', -32700);

        // Batch.
        $batch = $this->postJson('/mcp', [['jsonrpc' => '2.0', 'id' => 'a', 'method' => 'ping'], ['jsonrpc' => '2.0', 'method' => 'notifications/initialized']],
            ['Authorization' => 'Bearer '.$token])->assertOk()->json();
        $this->assertCount(1, $batch);

        $this->get('/mcp', ['Authorization' => 'Bearer '.$token])->assertStatus(405)->assertHeader('Allow', 'POST');

        $connection = McpConnection::firstOrFail();
        $this->assertSame('Cline 3.20.0', $connection->last_client);
        $this->assertNotNull($connection->last_used_at);
        $this->assertGreaterThan(0, $connection->request_count);
    }

    public function test_tokens_are_checked_before_anything_runs(): void
    {
        $user = $this->customer();
        [$c, $token] = $this->connect($user);
        $this->assertSame(McpConnection::hashToken($token), $c->token_hash);
        $this->assertDatabaseMissing('mcp_connections', ['token_hash' => $token]);

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(401)->assertHeader('WWW-Authenticate');
        $this->rpc('djmcp_'.str_repeat('x', 40), 'ping')->assertStatus(401);
        $this->rpc('not-a-token', 'ping')->assertStatus(401);

        // Token in the URL (claude.ai / ChatGPT) works, unless the connection does not allow it.
        $this->postJson('/mcp/'.$token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertOk();
        $c->forceFill(['allow_url_token' => false])->save();
        $this->postJson('/mcp/'.$token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(401);
        $this->rpc($token, 'ping')->assertOk();

        $c->forceFill(['ip_allowlist' => ['10.0.0.0/8']])->save();
        $this->rpc($token, 'ping')->assertStatus(403);
        $c->forceFill(['ip_allowlist' => ['127.0.0.1']])->save();
        $this->rpc($token, 'ping')->assertOk();

        $c->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->rpc($token, 'ping')->assertStatus(403)->assertJsonPath('error.message', fn ($m) => str_contains($m, 'expired'));
        $c->forceFill(['expires_at' => null, 'status' => 'suspended'])->save();
        $this->rpc($token, 'ping')->assertStatus(403);
        $c->forceFill(['status' => 'active'])->save();

        $user->forceFill(['is_active' => false])->save();
        $this->rpc($token, 'ping')->assertStatus(403);
        $user->forceFill(['is_active' => true])->save();

        // Browser origins other than the allow-list are refused.
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Authorization' => 'Bearer '.$token, 'Origin' => 'https://evil.example'])->assertStatus(403);
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Authorization' => 'Bearer '.$token, 'Origin' => 'https://claude.ai'])->assertOk();

        // Global switch.
        Setting::set('mcp.enabled', '0');
        $this->rpc($token, 'ping')->assertStatus(503);
        Setting::set('mcp.enabled', '1');

        // Rotation: the old token dies at once.
        $new = app(McpConnectionService::class)->rotate($c->fresh(), $user);
        $this->rpc($token, 'ping')->assertStatus(401);
        $this->rpc($new, 'ping')->assertOk();

        app(McpConnectionService::class)->revoke($c->fresh(), $user);
        $this->rpc($new, 'ping')->assertStatus(403);

        $this->assertSame(0, McpRequestLog::where('error_message', 'like', '%djmcp_%')->count());
        $this->assertTrue(McpRequestLog::where('status', 'unauthorized')->exists());
    }

    public function test_disabling_one_customer_stops_only_that_customers_connectors(): void
    {
        [, $a] = $this->connect($first = $this->customer());
        [, $b] = $this->connect($this->customer());
        $this->rpc($a, 'ping')->assertOk();
        $this->actingAs($this->staff())->put('/admin/r/customers/'.$first->id, ['name' => $first->name])->assertSessionHas('success');

        $this->rpc($a, 'ping')->assertStatus(403);
        $this->postJson('/mcp/'.$a, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(403);
        $this->rpc($b, 'ping')->assertOk();
    }

    public function test_failed_tokens_are_throttled_per_ip_and_connections_have_their_own_rate_limit(): void
    {
        config(['mcp.failed_auth_per_minute' => 3]);
        foreach (range(1, 3) as $i) {
            $this->rpc('djmcp_'.str_repeat('y', 40), 'ping')->assertStatus(401);
        }
        [, $token] = $this->connect($this->customer());
        $this->rpc($token, 'ping')->assertStatus(429);
        RateLimiter::clear('mcp-auth-fail|127.0.0.1');

        [$c, $token] = $this->connect($this->customer(), null, ['rate_limit_per_minute' => 2]);
        $this->rpc($token, 'ping')->assertOk();
        $this->rpc($token, 'ping')->assertOk();
        $this->rpc($token, 'ping')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertTrue(McpRequestLog::where('mcp_connection_id', $c->id)->where('status', 'rate_limited')->exists());
    }

    public function test_every_tool_only_sees_the_connected_customers_data(): void
    {
        $me = $this->customer();
        $other = $this->customer();
        $mine = $this->service($me, 'n8n · Mine');
        $theirs = $this->service($other, 'n8n · Theirs');
        $myTicket = $this->ticket($me, 'My n8n question');
        $theirTicket = $this->ticket($other, 'Their n8n question');
        app(TicketService::class)->reply($myTicket, $this->staff(), 'SECRET STAFF NOTE', true, true);
        app(TicketService::class)->reply($myTicket, $this->staff(), 'Public staff answer', true);
        [, $token] = $this->connect($me);

        $services = $this->tool($token, 'list_services');
        $this->assertFalse($services['isError']);
        $this->assertSame([$mine->id], array_column($services['structuredContent']['services'], 'id'));

        $this->assertTrue($this->tool($token, 'get_service', ['service_id' => $theirs->id])['isError']);
        $this->assertSame('n8n · Mine', $this->tool($token, 'get_service', ['service_id' => $mine->id])['structuredContent']['name']);

        $ticket = $this->tool($token, 'get_ticket', ['ticket' => $myTicket->number]);
        $text = $ticket['content'][0]['text'];
        $this->assertStringContainsString('Public staff answer', $text);
        $this->assertStringNotContainsString('SECRET STAFF NOTE', $text);
        $this->assertTrue($this->tool($token, 'get_ticket', ['ticket' => $theirTicket->number])['isError']);

        $search = $this->tool($token, 'search', ['query' => 'n8n'])['structuredContent']['results'];
        $ids = array_column($search, 'id');
        $this->assertContains('service:'.$mine->id, $ids);
        $this->assertContains('ticket:'.$myTicket->id, $ids);
        $this->assertNotContains('service:'.$theirs->id, $ids);
        $this->assertNotContains('ticket:'.$theirTicket->id, $ids);

        $fetched = $this->tool($token, 'fetch', ['id' => 'service:'.$mine->id])['structuredContent'];
        $this->assertSame('service:'.$mine->id, $fetched['id']);
        $this->assertStringContainsString('n8n · Mine', $fetched['text']);
        $this->assertTrue($this->tool($token, 'fetch', ['id' => 'ticket:'.$theirTicket->id])['isError']);

        $summary = $this->tool($token, 'get_account_summary')['structuredContent'];
        $this->assertSame(1, $summary['open_tickets']);

        // Bad arguments are protocol errors.
        $this->rpc($token, 'tools/call', ['name' => 'get_service', 'arguments' => ['service_id' => 'abc']])->assertJsonPath('error.code', -32602);
        $this->rpc($token, 'tools/call', ['name' => 'drop_tables'])->assertJsonPath('error.code', -32602);
    }

    public function test_scopes_limit_tools_and_ticket_writes_need_their_own_permission_and_budget(): void
    {
        $me = $this->customer();
        $myTicket = $this->ticket($me);
        [, $readOnly] = $this->connect($me, ['services.read']);

        $names = collect($this->rpc($readOnly, 'tools/list')->json('result.tools'))->pluck('name')->all();
        $this->assertNotContains('list_tickets', $names);
        $denied = $this->tool($readOnly, 'list_tickets');
        $this->assertTrue($denied['isError']);
        $this->assertStringContainsString('tickets.read', $denied['content'][0]['text']);
        $this->assertTrue($this->tool($readOnly, 'create_ticket', ['subject' => 'x', 'message' => 'y'])['isError']);
        $this->assertSame(1, Ticket::count());
        $this->assertTrue(McpRequestLog::where('status', 'denied')->where('tool', 'create_ticket')->exists());

        config(['mcp.write_limit_per_hour' => 2]);
        [$writer, $token] = $this->connect($me, ['tickets.read', 'tickets.write']);
        $long = str_repeat('Please look at my server. ', 20);
        $created = $this->tool($token, 'create_ticket', ['subject' => 'Created by AI', 'message' => $long, 'priority' => 'high']);
        $this->assertFalse($created['isError']);
        $new = Ticket::where('subject', 'Created by AI')->firstOrFail();
        $this->assertSame($me->id, $new->user_id);
        $this->assertSame('high', $new->priority);

        $this->assertFalse($this->tool($token, 'reply_ticket', ['ticket' => $myTicket->number, 'message' => 'More info'])['isError']);
        $this->assertSame('customer_reply', $myTicket->fresh()->status);
        $this->assertTrue($this->tool($token, 'reply_ticket', ['ticket' => $myTicket->number, 'message' => 'Third write'])['isError'], 'hourly write budget');

        // The log keeps argument names, not the long message.
        $log = McpRequestLog::where('mcp_connection_id', $writer->id)->where('tool', 'create_ticket')->firstOrFail();
        $this->assertStringStartsWith('[text, ', $log->arguments['message']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'mcp.ticket_created']);
    }

    public function test_customer_creates_connector_sees_token_once_and_manages_only_their_own(): void
    {
        $me = $this->customer();
        $this->actingAs($me, 'web')->get(route('dashboard.mcp'))->assertOk()->assertSee('No AI connectors yet')->assertSee(route('mcp.endpoint'));

        $this->post(route('dashboard.mcp.store'), [
            'name' => 'Cline laptop', 'client' => 'cline', 'scopes' => ['services.read', 'docs.read'], 'allow_url_token' => '0', 'expires_in_days' => '30',
        ])->assertRedirect(route('dashboard.mcp'));
        $c = McpConnection::where('user_id', $me->id)->firstOrFail();
        $this->assertSame(['services.read', 'docs.read'], $c->scopes);
        $this->assertFalse($c->allow_url_token);
        $this->assertTrue($c->expires_at->isFuture());

        $page = $this->get(route('dashboard.mcp'))->assertOk()->assertSee('Copy it now')->assertSee('streamableHttp')->getContent();
        preg_match('/'.McpConnection::TOKEN_PATTERN.'/', $page, $m);
        $this->assertNotEmpty($m);
        $this->assertSame($c->token_hash, McpConnection::hashToken($m[0]));
        // Second visit: masked only.
        $this->get(route('dashboard.mcp'))->assertOk()->assertDontSee($m[0])->assertSee($c->maskedToken());

        $this->post(route('dashboard.mcp.store'), ['name' => 'x', 'client' => 'claude', 'scopes' => ['admin.everything']])->assertSessionHasErrors('scopes.0');
        $this->post(route('dashboard.mcp.store'), ['name' => 'x', 'client' => 'claude', 'scopes' => []])->assertSessionHasErrors('scopes');

        $foreign = $this->connect($this->customer())[0];
        $this->post(route('dashboard.mcp.revoke', $foreign))->assertNotFound();
        $this->post(route('dashboard.mcp.rotate', $foreign))->assertNotFound();

        $oldHash = $c->token_hash;
        $this->post(route('dashboard.mcp.rotate', $c))->assertRedirect(route('dashboard.mcp'));
        $this->assertNotSame($oldHash, $c->fresh()->token_hash);
        $this->post(route('dashboard.mcp.revoke', $c))->assertRedirect(route('dashboard.mcp'));
        $this->assertSame('revoked', $c->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'mcp.connection_revoked']);

        config(['mcp.max_connections_per_customer' => 1]);
        // Revoked connectors do not count towards the limit.
        $this->post(route('dashboard.mcp.store'), ['name' => 'a', 'client' => 'claude', 'scopes' => ['docs.read']])->assertSessionHasNoErrors();
        $this->post(route('dashboard.mcp.store'), ['name' => 'b', 'client' => 'claude', 'scopes' => ['docs.read']])->assertSessionHasErrors('name');
    }

    public function test_admin_oversight_requires_permission_and_can_suspend_and_switch_off(): void
    {
        $customer = $this->customer(['email' => 'mcp-owner@example.test']);
        [$c, $token] = $this->connect($customer);
        $this->rpc($token, 'ping')->assertOk();

        $this->actingAs($this->staff('billing-staff'))->get(route('admin.mcp.index'))->assertForbidden();
        $this->actingAs($this->staff('technical-support'))->get(route('admin.mcp.index'))->assertOk()->assertSee('mcp-owner@example.test')->assertDontSee('Create a connector for a customer');
        $this->post(route('admin.mcp.status', $c), ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();

        $admin = $this->staff();
        $this->actingAs($admin)->get(route('admin.mcp.index'))->assertOk()->assertSee('Create a connector for a customer');
        $this->get(route('admin.mcp.show', $c))->assertOk()->assertSee($c->maskedToken())->assertDontSee($token);

        $this->post(route('admin.mcp.status', $c), ['status' => 'suspended', 'reason' => 'Abuse report'])->assertRedirect();
        $this->rpc($token, 'ping')->assertStatus(403);
        $this->actingAs($admin)->post(route('admin.mcp.status', $c), ['status' => 'active'])->assertRedirect();
        $this->rpc($token, 'ping')->assertOk();

        $this->actingAs($admin)->put(route('admin.mcp.update', $c), ['name' => 'Renamed', 'client' => 'claude', 'scopes' => ['docs.read'], 'rate_limit_per_minute' => 5, 'ip_allowlist' => 'nonsense'])
            ->assertSessionHasErrors('ip_allowlist');
        $this->put(route('admin.mcp.update', $c), ['name' => 'Renamed', 'client' => 'claude', 'scopes' => ['docs.read'], 'rate_limit_per_minute' => 5, 'ip_allowlist' => '127.0.0.1, 10.0.0.0/8'])
            ->assertRedirect();
        $this->assertSame(['docs.read'], $c->fresh()->scopes);
        $this->assertSame(['127.0.0.1', '10.0.0.0/8'], $c->fresh()->ip_allowlist);

        // Token-revealing and global actions need a recent password confirmation.
        $this->post(route('admin.mcp.rotate', $c))->assertRedirect(route('admin.confirm-access'));
        $this->post(route('admin.mcp.toggle'), ['enabled' => 0])->assertRedirect(route('admin.confirm-access'));
        $this->withSession(['staff_reauth_at' => time()])->post(route('admin.mcp.toggle'), ['enabled' => 0])->assertRedirect();
        $this->rpc($token, 'ping')->assertStatus(503);

        $this->actingAs($admin)->withSession(['staff_reauth_at' => time()])->post(route('admin.mcp.store'), [
            'customer_email' => 'mcp-owner@example.test', 'name' => 'Made by staff', 'client' => 'chatgpt', 'scopes' => ['docs.read'],
        ])->assertRedirect();
        $made = McpConnection::where('name', 'Made by staff')->firstOrFail();
        $this->assertSame($admin->id, $made->created_by);
        $this->get(route('admin.mcp.show', $made))->assertOk()->assertSee('shown once');
        $this->post(route('admin.mcp.store'), ['customer_email' => $admin->email, 'name' => 'x', 'client' => 'claude', 'scopes' => ['docs.read']])
            ->assertSessionHasErrors('customer_email');

        $this->post(route('admin.mcp.revoke', $c), ['reason' => 'Customer asked'])->assertRedirect();
        $this->assertSame('revoked', $c->fresh()->status);
    }

    public function test_old_logs_are_pruned(): void
    {
        [$c] = $this->connect($this->customer());
        McpRequestLog::create(['mcp_connection_id' => $c->id, 'status' => 'ok', 'created_at' => now()->subDays(200)]);
        McpRequestLog::create(['mcp_connection_id' => $c->id, 'status' => 'ok', 'created_at' => now()]);

        $this->artisan('mcp:prune-logs')->assertSuccessful();
        $this->assertSame(1, McpRequestLog::count());
        $this->assertNotNull($c->fresh());
    }

    public function test_public_page_explains_setup_and_is_linked_from_header_footer_and_sitemap(): void
    {
        $page = $this->get('/ai-connectors')->assertOk()
            ->assertSee('Ask Claude, ChatGPT or Cline about your DeveloperJet account.')
            ->assertSee(route('mcp.endpoint'))
            ->assertSee(route('register'))
            ->assertDontSee('djmcp_A', false);
        foreach (['Cline (VS Code)', 'Claude Code', 'ChatGPT', 'Read-only by default'] as $text) {
            $page->assertSee($text);
        }

        $html = $this->get('/')->getContent();
        $link = 'href="'.route('ai-connectors').'"';
        $this->assertSame(1, substr_count(Str::between($html, 'id="mega-products"', 'dj-mega__foot'), $link));
        $this->assertStringContainsString($link, Str::after($html, '<footer class="dj-footer"'));
        $this->get('/sitemap.xml')->assertSee(route('ai-connectors'));

        // Signed-in customers are sent straight to their own connectors page.
        $this->actingAs($this->customer(), 'web')->get('/ai-connectors')->assertOk()->assertSee(route('dashboard.mcp'));
    }
}
