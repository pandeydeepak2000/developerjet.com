<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentReference;
use App\Models\UsdtRequest;
use App\Models\UsdtTransfer;
use App\Models\User;
use App\Services\OrderService;
use App\Services\Usdt\UsdtService;
use App\Support\Setting;
use App\Support\UsdtAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use phpseclib3\Math\BigInteger;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** USDT rules of 2026-12-30, against a fake chain (no real network, address or money). */
class UsdtPaymentTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    /** Public example addresses (EIP-55 text and Tron docs), not ours. */
    private const BEP = '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed';

    private const TRON = 'TJRabPrwbZy45sbavfcjinPJC18kjpRTv8';

    /** @var list<array{hash: string, index: int, units: string, time: int, contract?: string, to?: string, forged?: bool}> */
    private array $chain = [];

    private bool $down = false;

    private bool $listDown = false;

    private int $head = 1_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        $this->travelTo(now()->startOfSecond());
        Setting::set('tax.rate.standard', '18');
        foreach (['enabled' => '1', 'trc20.address' => self::TRON, 'bep20.address' => self::BEP, 'rate' => '90.50'] as $k => $v) {
            Setting::set("usdt.{$k}", $v);
        }
        Sleep::fake();
        Http::fake(fn ($request) => $this->answer($request));
    }

    // ---------------------------------------------------------------- the fake chain

    private function answer($request)
    {
        $url = $request->url();
        if ($this->down) {
            return Http::response('down', 503);
        }
        if (str_contains($url, 'trongrid')) {
            if (preg_match('#/transactions/([0-9a-f]{64})/events#', $url, $m)) {
                if (collect($this->chain)->firstWhere('hash', $m[1])['second_page'] ?? false and ! str_contains($url, 'fingerprint=next')) {
                    return Http::response(['success' => true, 'meta' => ['fingerprint' => 'next'], 'data' => [['transaction_id' => $m[1], 'event_index' => 0, 'event_name' => 'Approval', 'block_timestamp' => 0]]]);
                }

                return Http::response(['success' => true, 'data' => array_values(array_map(fn ($t) => [
                    'transaction_id' => $t['hash'], 'event_index' => $t['index'], 'event_name' => 'Transfer', 'block_timestamp' => $t['time'] * 1000,
                    'contract_address' => $t['contract'] ?? config('usdt.networks.trc20.contract'),
                    'result' => ['from' => '0x'.str_repeat('1', 40), 'to' => '0x'.UsdtAddress::tronHex($t['to'] ?? self::TRON), 'value' => $t['units']],
                ], array_filter($this->chain, fn ($t) => $t['hash'] === $m[1] && empty($t['no_events']))))]);
            }

            return Http::response(['success' => true, 'meta' => [], 'data' => array_values(array_map(fn ($t) => [
                'transaction_id' => $t['hash'], 'type' => 'Transfer', 'to' => $t['to'] ?? self::TRON, 'value' => $t['units'], 'block_timestamp' => $t['time'] * 1000,
                'token_info' => ['address' => $t['contract'] ?? config('usdt.networks.trc20.contract'), 'symbol' => 'USDT'],
            ], array_filter($this->chain, fn ($t) => ! str_starts_with($t['hash'], '0x'))))]);
        }

        [$method, $params] = [$request['method'], $request['params']];
        $hex = fn (int $n) => '0x'.dechex($n);
        $log = fn ($t) => [
            'address' => $t['contract'] ?? strtolower(config('usdt.networks.bep20.contract')), 'transactionHash' => $t['hash'], 'logIndex' => $hex($t['index']), 'blockNumber' => $hex($this->blockAt($t['time'])),
            'topics' => ['0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef', '0x'.str_repeat('0', 24).str_repeat('2', 40), '0x'.str_repeat('0', 24).strtolower(substr($t['to'] ?? self::BEP, 2))],
            'data' => '0x'.str_pad((new BigInteger($t['units']))->toHex(), 64, '0', STR_PAD_LEFT),
        ];

        return Http::response(['jsonrpc' => '2.0', 'id' => 1] + match (true) {
            $method === 'eth_getLogs' && ($this->listDown || str_contains($url, 'dataseed')) => ['error' => ['code' => -32005, 'message' => 'limit exceeded']],
            $method === 'eth_blockNumber' => ['result' => $hex($this->blockAt(now()->getTimestamp()))],
            $method === 'eth_getBlockByNumber' => ['result' => ['timestamp' => $hex($this->timeAt((int) hexdec($params[0])) + $this->skew)]],
            $method === 'eth_getTransactionReceipt' => ['result' => ($t = collect($this->chain)->firstWhere('hash', $params[0])) && empty($t['forged']) ? ['status' => '0x1', 'blockNumber' => $hex($this->blockAt($t['time'])), 'logs' => array_map($log, array_values(array_filter($this->chain, fn ($x) => $x['hash'] === $params[0])))] : null],
            $method === 'eth_getLogs' => ['result' => array_values(array_map($log, array_filter($this->chain, fn ($t) => str_starts_with($t['hash'], '0x') && $this->blockAt($t['time']) >= hexdec($params[0]['fromBlock']) && $this->blockAt($t['time']) <= hexdec($params[0]['toBlock']))))],
            $method === 'eth_call' => ['result' => '0x'.str_pad('12', 64, '0', STR_PAD_LEFT)],
        });
    }

    private int $zero = 1_798_000_000;

    private int $sent = 0;

    private int $skew = 0;

    private function blockAt(int $time): int
    {
        return $this->head + $time - $this->zero; // one block a second
    }

    private function timeAt(int $block): int
    {
        return $block - $this->head + $this->zero;
    }

    private function send(UsdtRequest $r, ?string $units = null, array $extra = []): array
    {
        return $this->chain[] = $extra + ['hash' => ($r->network === 'bep20' ? '0x' : '').hash('sha256', 'tx'.$this->sent++), 'index' => 3, 'units' => $units ?? $r->expectedUnits(), 'time' => now()->getTimestamp()];
    }

    private function topup(User $user, string $network = 'trc20', float $amount = 1000): UsdtRequest
    {
        $this->actingAs($user)->post(route('dashboard.usdt.store'), ['network' => $network, 'amount' => $amount])->assertRedirect();

        return UsdtRequest::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    /** Two minutes later the scheduler looks. */
    private function later(int $minutes = 2): void
    {
        $this->travel($minutes)->minutes();
        Cache::flush();
        Artisan::call('usdt:check');
    }

    private function balance(User $user): int
    {
        return (int) $user->wallet()->value('balance_minor');
    }

    // ---------------------------------------------------------------- availability and settings

    public function test_off_by_default_and_needs_rate_and_address(): void
    {
        $user = $this->customer();
        foreach (['usdt.enabled' => '0', 'usdt.rate' => null] as $key => $value) {
            $old = Setting::get($key);
            Setting::set($key, $value);
            $this->assertSame([], app(UsdtService::class)->networks());
            $this->actingAs($user)->get('/dashboard/wallet')->assertOk()->assertDontSee('Add funds with USDT');
            $this->post(route('dashboard.usdt.store'), ['network' => 'trc20', 'amount' => 500])->assertSessionHas('error');
            Setting::set($key, $old);
        }
        Setting::set('usdt.bep20.address', null);
        $this->get('/dashboard/wallet')->assertSee('TRC20 (Tron)')->assertDontSee('BEP20');
        $this->assertSame(0, UsdtRequest::count());
    }

    public function test_addresses_are_checked_with_their_checksums(): void
    {
        $this->assertTrue(UsdtAddress::valid('trc20', self::TRON));
        $this->assertTrue(UsdtAddress::valid('bep20', self::BEP));
        foreach ([['trc20', 'TJRabPrwbZy45sbavfcjinPJC18kjpRTv9'], ['trc20', self::BEP], ['bep20', strtolower(self::BEP)], ['bep20', '0x5AAeb6053F3E94C9b9A09f33669435E7Ef1BeAed'],
            ['bep20', '0x'.str_repeat('0', 40)], ['trc20', config('usdt.networks.trc20.contract')], ['bep20', config('usdt.networks.bep20.contract')], ['trc20', str_repeat('a', 64)]] as [$network, $bad]) {
            $this->assertFalse(UsdtAddress::valid($network, $bad), $bad);
        }
    }

    public function test_settings_need_super_admin_password_and_are_audited(): void
    {
        $data = ['section' => 'usdt', 'usdt__enabled' => 1, 'usdt__trc20__address' => self::TRON, 'usdt__bep20__address' => '', 'usdt__rate' => '91', 'usdt__trongrid_key' => 'grid-key-1'];
        $this->actingAs($this->staff('admin'))->put('/admin/settings', $data)->assertForbidden();
        $this->actingAs($this->staff());
        $this->put('/admin/settings', $data)->assertRedirect(route('admin.confirm-access'));
        $this->assertSame('90.50', Setting::get('usdt.rate'));

        $this->withSession(['staff_reauth_at' => time()]);
        $key = str_repeat('ab', 32); // looks like a private key
        $this->put('/admin/settings', ['usdt__trc20__address' => $key] + $data)->assertSessionHasErrors('usdt__trc20__address');
        $this->assertStringNotContainsString($key, json_encode(session()->all()));
        foreach (['usdt__trc20__address', 'usdt__bep20__address'] as $field) {
            $this->put('/admin/settings', [$field => ['x' => 'y']] + $data)->assertStatus(302)->assertSessionHasErrors($field);
        }
        $this->put('/admin/settings', $data)->assertSessionHasNoErrors();
        $this->assertSame('91', Setting::get('usdt.rate'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.usdt_address_changed']);
        $this->get('/admin/settings?tab=payments')->assertOk()->assertDontSee('grid-key-1');
        $this->post(route('admin.settings.usdt-test'))->assertSessionHas('success');
        $this->skew = -3600; // the chain says it is another time than this server
        $this->put('/admin/settings', ['usdt__bep20__address' => self::BEP] + $data);
        $this->post(route('admin.settings.usdt-test'))->assertSessionHas('error', fn ($m) => str_contains($m, 'clock of this server is wrong by about 60 minutes'));
        $this->down = true;
        $this->post(route('admin.settings.usdt-test'))->assertSessionHas('error');
    }

    // ---------------------------------------------------------------- the request

    public function test_amounts_are_unique_exact_and_fixed_at_the_rate_of_the_request(): void
    {
        $seen = [];
        for ($i = 0; $i < 12; $i++) {
            $r = $this->topup($this->customer(), 'trc20', 905);
            $this->assertMatchesRegularExpression('/^10\.00\d\d$/', $r->amountText());
            $this->assertNotSame('10.0000', $r->amountText());
            $seen[] = $r->amount_key;
        }
        $this->assertCount(12, array_unique($seen));
        Setting::set('usdt.rate', '100');
        $this->assertSame(9050, (int) $r->fresh()->rate_minor);
        $this->assertSame($r->expected_micro.'000000000000', (new UsdtRequest(['network' => 'bep20', 'expected_micro' => $r->expected_micro]))->expectedUnits());

        $this->get(route('dashboard.usdt.show', $r))->assertOk()->assertSee($r->amountText())->assertSee(self::TRON)->assertSee('data:image/svg+xml', false)
            ->assertSee('Send only USDT, and only on this network. Anything else is lost.');
    }

    public function test_five_open_requests_at_most_and_a_repeated_click_reuses_the_same_one(): void
    {
        $user = $this->customer();
        $a = $this->topup($user, 'trc20', 100);
        $this->assertTrue($a->is($this->topup($user, 'trc20', 100)));
        foreach ([200, 300, 400, 500] as $amount) {
            $this->travel(1)->minutes();
            $this->topup($user, 'trc20', $amount);
        }
        $this->travel(1)->minutes();
        $this->post(route('dashboard.usdt.store'), ['network' => 'trc20', 'amount' => 600])->assertSessionHas('error');
        $this->assertSame(5, UsdtRequest::count());
        Setting::set('usdt.minimum', '500');
        $this->post(route('dashboard.usdt.store'), ['network' => 'trc20', 'amount' => 499])->assertSessionHas('error');
    }

    public function test_another_client_gets_404_everywhere(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $order = $this->placeOrder($owner = $this->customer());
        $r = $this->topup($owner);
        $this->actingAs($this->customer());
        $this->get(route('dashboard.usdt.show', $r))->assertNotFound();
        $this->get(route('dashboard.usdt.status', $r))->assertNotFound();
        $this->post(route('dashboard.usdt.sent', $r))->assertNotFound();
        $this->post(route('dashboard.usdt.store'), ['network' => 'trc20', 'order' => $order->id])->assertNotFound();
    }

    // ---------------------------------------------------------------- crediting

    public function test_exact_transfer_funds_the_wallet_once_on_both_networks(): void
    {
        foreach (['trc20', 'bep20'] as $network) {
            $user = $this->customer();
            $r = $this->topup($user, $network);
            $tx = $this->send($r);
            $this->later();
            $this->later();
            app(UsdtService::class)->receive($network, $r->address, ['from' => null] + $tx);

            $this->assertSame(100000, $this->balance($user), $network);
            $this->assertSame(['credited', 'wallet'], [$r->fresh()->status, $r->fresh()->credited_to]);
            $invoice = Invoice::where('user_id', $user->id)->firstOrFail();
            $this->assertSame(['wallet', 0, 100000], [$invoice->type, $invoice->tax_minor, $invoice->total_minor]);
            $this->actingAs($user)->get(route('dashboard.usdt.show', $r))->assertSee('Payment received');
            $this->chain = [];

            // The same transfer cannot be added by hand as well, with or without "0x".
            $this->actingAs($this->staff())->post(route('admin.wallet.add-funds'), ['email' => $user->email, 'amount' => 5, 'method' => 'upi', 'transaction_id' => strtoupper(str_replace('0x', '', $tx['hash']))])->assertSessionHasErrors('transaction_id');
        }
    }

    public function test_invoice_is_paid_with_its_full_total_including_gst(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $user = $this->customer();
        $order = $this->placeOrder($user);
        $this->get(route('dashboard.orders.show', $order))->assertSee('Pay ₹1,180 with USDT');
        $this->post(route('dashboard.usdt.store'), ['network' => 'bep20', 'order' => $order->id, 'amount' => 1]); // the browser's amount is ignored
        $r = UsdtRequest::firstOrFail();
        $this->assertSame(118000, (int) $r->amount_minor);
        $tx = $this->send($r);
        $this->later();
        $this->assertSame([PaymentReference::where('used_for', 'order')->value('reference')], array_column(Invoice::where('order_id', $order->id)->sole()->payment_info['transactions'], 'id'));
        $this->assertStringContainsStringIgnoringCase(substr($tx['hash'], 2), Invoice::where('order_id', $order->id)->sole()->payment_info['transactions'][0]['id']);

        $order->refresh();
        $this->assertNotNull($order->paid_at);
        $this->assertSame(['usdt_bep20', 18000], [$order->payment_method, $order->tax_minor]);
        $this->assertSame(0, $this->balance($user));
        $this->get(route('dashboard.invoices.show', Invoice::where('order_id', $order->id)->first()))->assertSee('USDT (BEP20)')->assertSee('18.00% GST');
    }

    public function test_paid_or_cancelled_order_sends_the_money_to_the_wallet(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $user = $this->customer();
        $order = $this->placeOrder($user);
        $this->post(route('dashboard.usdt.store'), ['network' => 'trc20', 'order' => $order->id]);
        app(OrderService::class)->cancel($order, $user, 'changed mind');
        $this->send(UsdtRequest::firstOrFail());
        $this->later();
        $this->assertSame(118000, $this->balance($user));
        $this->assertSame('cancelled', Order::firstOrFail()->status);
    }

    public function test_a_transaction_id_alone_never_credits(): void
    {
        $user = $this->customer();
        $r = $this->topup($user);
        $this->post(route('dashboard.usdt.sent', $r), ['transaction_id' => 'not-an-id'])->assertSessionHasErrors('transaction_id');
        $this->post(route('dashboard.usdt.sent', $r), ['transaction_id' => str_repeat('a', 64)])->assertRedirect();
        $this->get(route('dashboard.usdt.show', $r))->assertSee('Waiting for the network');
        $this->later();
        $this->assertSame([0, 'waiting', 0], [$this->balance($user), $r->fresh()->status, UsdtTransfer::count()]);
    }

    public function test_fake_token_other_receiver_dust_and_forged_logs_are_ignored(): void
    {
        $user = $this->customer();
        $t = $this->topup($user);
        $b = $this->topup($user, 'bep20');
        $this->send($t, null, ['contract' => 'TXLAQ63Xg1NAzckPwKHvzw7CSEmLMEqcdj']);
        $this->send($t, null, ['to' => config('usdt.networks.trc20.contract')]);
        $this->send($t, '100');
        $this->later();
        $this->assertSame([0, 0], [$this->balance($user), UsdtTransfer::count()]);

        $this->chain = [];
        $this->send($b, null, ['forged' => true]); // one node lists it, the official node has never seen it
        $this->later();
        $this->assertSame([0, 0], [$this->balance($user), UsdtTransfer::count()]);
    }

    public function test_bep20_waits_for_twenty_confirmations(): void
    {
        $user = $this->customer();
        $r = $this->topup($user, 'bep20');
        $this->send($r);
        $this->travel(15)->seconds();
        Artisan::call('usdt:check');
        $this->assertSame(0, $this->balance($user));
        $this->travel(10)->seconds();
        Cache::flush();
        Artisan::call('usdt:check');
        $this->assertSame(100000, $this->balance($user));
    }

    public function test_other_amount_waits_for_staff_who_credit_what_arrived(): void
    {
        $user = $this->customer();
        $r = $this->topup($user, 'trc20', 905);
        $tx = $this->send($r, '9000000'); // 9 USDT
        $this->later();
        $transfer = UsdtTransfer::firstOrFail();
        $this->assertSame([0, 'review', '9'], [$this->balance($user), $transfer->status, $transfer->amountText()]);

        $this->actingAs($this->staff('technical-support'))->post(route('admin.usdt.approve', $transfer), ['request_id' => $r->id])->assertForbidden();
        $this->actingAs($this->staff('billing-staff'))->get(route('admin.usdt.index'))->assertOk()->assertSee($tx['hash'])->assertSee($user->email);
        $this->post(route('admin.usdt.approve', $transfer), ['request_id' => $r->id])->assertSessionHas('success');
        $this->post(route('admin.usdt.approve', $transfer), ['request_id' => $r->id])->assertSessionHas('error');
        $this->assertSame(81450, $this->balance($user)); // 9 x 90.50
        $this->assertDatabaseHas('audit_logs', ['action' => 'usdt.credited']);
    }

    public function test_staff_can_reject_with_a_reason(): void
    {
        $user = $this->customer();
        $this->send($this->topup($user), '9000000');
        $this->later();
        $transfer = UsdtTransfer::firstOrFail();
        $this->actingAs($this->staff('billing-staff'));
        $this->post(route('admin.usdt.reject', $transfer), [])->assertSessionHasErrors('reason');
        $this->post(route('admin.usdt.reject', $transfer), ['reason' => 'Not from this client'])->assertSessionHas('success');
        $this->post(route('admin.usdt.approve', $transfer), ['request_id' => UsdtRequest::value('id')])->assertSessionHas('error');
        $this->assertSame(0, $this->balance($user));
    }

    public function test_a_second_equal_transfer_goes_to_staff_and_two_in_one_transaction_count_separately(): void
    {
        [$a, $b] = [$this->customer(), $this->customer()];
        $ra = $this->topup($a);
        $rb = $this->topup($b);
        $tx = $this->send($ra);
        $this->chain[] = ['index' => 9, 'units' => $rb->expectedUnits()] + $tx; // an exchange paying two people at once
        $this->later();
        $this->assertSame([100000, 100000], [$this->balance($a), $this->balance($b)]);

        $this->send($ra);
        $this->later();
        $this->assertSame(100000, $this->balance($a));
        $this->assertSame(1, UsdtTransfer::where('status', 'review')->count());
    }

    public function test_late_exact_transfer_counts_for_24_hours_and_not_after(): void
    {
        [$a, $b] = [$this->customer(), $this->customer()];
        $ra = $this->topup($a);
        $rb = $this->topup($b, 'bep20');
        $this->later(61);
        $this->assertSame('expired', $ra->fresh()->status);
        $this->actingAs($a)->get(route('dashboard.usdt.show', $ra))->assertSee('This payment has expired');
        $this->travel(22)->hours();
        $this->send($ra);
        $this->later();
        $this->assertSame(100000, $this->balance($a));

        $this->travel(3)->hours();
        $this->chain = [];
        $this->send($rb);
        $this->later(20);
        $this->later(); // a long gap is read in steps
        $this->later();
        $this->assertSame(0, $this->balance($b));
        $this->assertNull($rb->fresh()->amount_key, 'The amount is free again.');
        $this->assertFalse(app(UsdtService::class)->hasWork());
    }

    public function test_outage_loses_nothing_and_the_second_node_takes_over(): void
    {
        $user = $this->customer();
        $t = $this->topup($user);
        $b = $this->topup($user, 'bep20');
        $this->later();
        $this->down = true;
        $this->send($t);
        $this->later(30);
        $this->later(26 * 60); // down for more than a day
        $this->assertSame(['expired', 0], [$t->fresh()->status, $this->balance($user)]);
        $this->assertNotNull($t->fresh()->amount_key);
        $this->down = false;
        $this->later();
        $this->assertSame(100000, $this->balance($user));

        $b2 = $this->topup($user, 'bep20', 700);
        $this->chain = [];
        $this->send($b2);
        $first = array_key_first(config('usdt.bsc_log_nodes'));
        config(['usdt.bsc_log_nodes' => ['https://bsc-dataseed.broken.test' => 1000, $first => 1000]]);
        for ($i = 0; $i < 4; $i++) { // the long gap is read in steps
            $this->later();
        }
        $this->assertSame(170000, $this->balance($user));
        $this->assertNotNull($b);
    }

    public function test_one_unreadable_transfer_does_not_hold_up_the_payments_of_others(): void
    {
        [$a, $b] = [$this->customer(), $this->customer()];
        $this->send($this->topup($a), null, ['no_events' => true]);
        $this->send($this->topup($b));
        $this->later();
        $this->assertSame([0, 100000], [$this->balance($a), $this->balance($b)]);

        $this->later(30);
        $this->chain[0]['no_events'] = false; // the service has caught up: it was not skipped
        $this->later();
        $this->assertSame([100000, 100000], [$this->balance($a), $this->balance($b)]);
    }

    public function test_a_transfer_on_the_second_page_of_a_transactions_events_is_found(): void
    {
        $user = $this->customer();
        $this->send($this->topup($user), null, ['second_page' => true]);
        $this->later();
        $this->assertSame(100000, $this->balance($user));
    }

    public function test_page_looks_at_the_chain_at_most_every_15_seconds(): void
    {
        $r = $this->topup($this->customer());
        $count = fn () => count(Http::recorded(fn ($q) => str_contains($q->url(), '/transactions/trc20')));
        $this->get(route('dashboard.usdt.status', $r))->assertOk()->assertJson(['status' => 'waiting', 'open' => true]);
        $this->get(route('dashboard.usdt.status', $r));
        $this->assertSame(1, $count());
        $this->travel(16)->seconds();
        $this->send($r);
        $this->get(route('dashboard.usdt.status', $r))->assertJson(['status' => 'credited']);
        $this->assertSame(2, $count());
    }

    public function test_hash_added_by_hand_first_is_not_credited_again(): void
    {
        $user = $this->customer();
        $tx = $this->send($this->topup($user));
        $this->actingAs($this->staff())->post(route('admin.wallet.add-funds'), ['email' => $user->email, 'amount' => 1000, 'method' => 'bank', 'transaction_id' => $tx['hash']])->assertSessionHas('success');
        $this->later();
        $this->assertSame([100000, 1, 'review'], [$this->balance($user), PaymentReference::count(), UsdtTransfer::firstOrFail()->status]);
    }

    public function test_address_change_keeps_watching_the_old_address(): void
    {
        $user = $this->customer();
        $r = $this->topup($user, 'bep20');
        Setting::set('usdt.bep20.address', '0xfB6916095ca1df60bB79Ce92cE3Ea74c37c5d359');
        $this->send($r);
        $this->later();
        $this->assertSame(100000, $this->balance($user));
    }
}
