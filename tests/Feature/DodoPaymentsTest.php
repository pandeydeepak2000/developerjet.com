<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Services\Payments\DodoGateway;
use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/**
 * Dodo Payments (owner request 2026-11-30): a third payment option next to Razorpay and the wallet, shown at checkout
 * only after admin enables it. The Dodo API is faked here; nothing in this file proves a live Dodo account works.
 */
class DodoPaymentsTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private const SECRET_KEY = 'dodo-webhook-signing-key-for-tests';

    /** @var array<string, array> payment_id => GET /payments response */
    private array $payments = [];

    private int $sessions = 0;

    private bool $dodoDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        $this->approve('hermes-cli-launch', 2000);

        Http::fake(function (HttpRequest $request) {
            if ($this->dodoDown) {
                return Http::response(['message' => 'boom'], 500);
            }
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/checkouts')) {
                $id = 'cks_'.(++$this->sessions);

                return Http::response(['session_id' => $id, 'checkout_url' => 'https://test.checkout.dodopayments.com/session/'.$id]);
            }
            if (preg_match('#/payments/([^/]+)$#', $request->url(), $m)) {
                return isset($this->payments[$m[1]]) ? Http::response($this->payments[$m[1]]) : Http::response(['message' => 'not found'], 404);
            }

            return Http::response([], 500);
        });
    }

    private function enableDodo(string $mode = 'test', string $key = 'dodo_test_abc123'): void
    {
        Setting::set('gateway.dodo.enabled', '1');
        Setting::set('gateway.dodo.mode', $mode);
        Setting::set('gateway.dodo.api_key', $key, true);
        Setting::set('gateway.dodo.product_id', 'pdt_pwyw_inr');
        Setting::set('gateway.dodo.webhook_secret', 'whsec_'.base64_encode(self::SECRET_KEY), true);
    }

    /** Place an order choosing Dodo and follow it to the hosted page. */
    private function dodoOrder(): array
    {
        $user = $this->customer(['billing_country' => 'IN', 'billing_city' => 'Pune']);
        $this->actingAs($user)->post('/cart', ['plan' => 'hermes-cli-launch', 'billing_interval' => 'monthly']);
        $placed = $this->withSession(['checkout_token' => 'tok-dodo'])->post('/checkout', ['accept_terms' => 1, 'payment_method' => 'dodo']);
        $order = Order::where('user_id', $user->id)->latest('id')->firstOrFail();

        return [$user, $order, $placed];
    }

    private function signedWebhook(array $payload, ?int $timestamp = null, ?string $key = null, string $id = 'msg_1')
    {
        $body = json_encode($payload);
        $timestamp ??= time();
        $signature = 'v1,'.base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, $key ?? self::SECRET_KEY, true));

        return $this->call('POST', '/webhooks/dodo', [], [], [], [
            'HTTP_webhook-id' => $id, 'HTTP_webhook-timestamp' => (string) $timestamp,
            'HTTP_webhook-signature' => 'v1,bm90LXRoaXMtb25l '.$signature, 'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    private function paymentEvent(string $type, PaymentAttempt $attempt, string $paymentId, ?int $amount = null, string $currency = 'INR'): array
    {
        return ['business_id' => 'bus_1', 'type' => $type, 'timestamp' => now()->toIso8601String(), 'data' => [
            'payload_type' => 'Payment', 'payment_id' => $paymentId, 'checkout_session_id' => $attempt->gateway_order_id,
            'total_amount' => $amount ?? $attempt->amount_minor, 'currency' => $currency,
            'status' => $type === 'payment.succeeded' ? 'succeeded' : 'failed', 'error_message' => $type === 'payment.failed' ? 'Card declined' : null,
            'metadata' => ['order_number' => $attempt->order->number, 'attempt_id' => (string) $attempt->id],
        ]];
    }

    public function test_hidden_at_checkout_until_admin_enables_and_configures_it(): void
    {
        $user = $this->customer();
        $this->actingAs($user)->post('/cart', ['plan' => 'hermes-cli-launch', 'billing_interval' => 'monthly']);
        $this->get('/checkout')->assertOk()->assertDontSee('value="dodo"', false);

        Setting::set('gateway.dodo.enabled', '1'); // enabled but no key/product yet
        $this->get('/checkout')->assertDontSee('value="dodo"', false);

        $this->enableDodo('live', 'dodo_test_abc123'); // a test key on the live host cannot work
        $this->get('/checkout')->assertDontSee('value="dodo"', false);

        $this->enableDodo();
        $this->get('/checkout')->assertOk()->assertSee('value="dodo"', false)->assertSee('Dodo Payments')->assertSee('Test mode');

        // Choosing it while it is switched off never reaches Dodo.
        Setting::set('gateway.dodo.enabled', '0');
        $this->withSession(['checkout_token' => 'tok-off'])->post('/checkout', ['accept_terms' => 1, 'payment_method' => 'dodo']);
        $order = Order::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('pending_payment', $order->status);
        Http::assertNothingSent();
    }

    public function test_admin_turns_it_on_from_settings_and_secrets_stay_encrypted(): void
    {
        $admin = $this->staff();
        $this->actingAs($admin)->get(route('admin.settings.edit', ['tab' => 'payments']))->assertOk()
            ->assertSee('Dodo Payments')->assertSee(url('/webhooks/dodo'))->assertSee('Pay-what-you-want product ID');

        $this->put(route('admin.settings.update'), [
            'section' => 'dodo', 'gateway__dodo__enabled' => 1, 'gateway__dodo__mode' => 'test',
            'gateway__dodo__api_key' => 'dodo_test_secretvalue', 'gateway__dodo__webhook_secret' => 'whsec_'.base64_encode('k'),
            'gateway__dodo__product_id' => 'pdt_123', 'gateway__dodo__label' => '',
        ])->assertRedirect();

        $this->assertTrue(app(DodoGateway::class)->isAvailable());
        $this->assertDatabaseMissing('settings', ['value' => 'dodo_test_secretvalue']);
        $this->get(route('admin.settings.edit', ['tab' => 'payments']))->assertSee('On · Test')->assertDontSee('dodo_test_secretvalue');

        $this->assertDatabaseMissing('audit_logs', ['meta' => 'dodo_test_secretvalue']);
    }

    public function test_checkout_sends_the_customer_to_the_dodo_page_for_the_exact_order_amount(): void
    {
        $this->enableDodo();
        [$user, $order, $placed] = $this->dodoOrder();

        $placed->assertRedirect(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'dodo', 'pay' => 1]));
        $this->get(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'dodo', 'pay' => 1]))
            ->assertRedirect('https://test.checkout.dodopayments.com/session/cks_1');

        $attempt = PaymentAttempt::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('dodo', $attempt->gateway);
        $this->assertSame('test', $attempt->mode);
        $this->assertSame($order->fresh()->payableMinor(), $attempt->amount_minor);
        $this->assertSame('cks_1', $attempt->gateway_order_id);

        Http::assertSent(function (HttpRequest $r) use ($order, $attempt, $user) {
            return $r->url() === 'https://test.dodopayments.com/checkouts'
                && $r->hasHeader('Authorization', 'Bearer dodo_test_abc123')
                && $r['product_cart'] === [['product_id' => 'pdt_pwyw_inr', 'quantity' => 1, 'amount' => $attempt->amount_minor]]
                && $r['customer'] === ['email' => $user->email, 'name' => $user->name]
                && $r['billing_address']['country'] === 'IN'
                && $r['metadata']['order_number'] === $order->number
                && $r['return_url'] === route('dashboard.orders.return', [$order, 'dodo']);
        });

        // Coming back to the order page reuses the same Dodo session (no second checkout created).
        $this->get(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'dodo']))->assertOk()
            ->assertSee('href="https://test.checkout.dodopayments.com/session/cks_1"', false)->assertSee('Please do not pay twice');
        Http::assertSentCount(1);
        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_return_page_marks_paid_only_after_dodo_confirms_the_payment(): void
    {
        $this->enableDodo();
        [, $order] = $this->dodoOrder();
        $this->get(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'dodo']));
        $attempt = PaymentAttempt::where('order_id', $order->id)->firstOrFail();

        // No payment id, or a payment still processing: nothing is marked paid.
        $this->get(route('dashboard.orders.return', [$order, 'dodo']))->assertRedirect(route('dashboard.orders.show', $order))
            ->assertSessionHas('status');
        $this->payments['pay_proc'] = ['payment_id' => 'pay_proc', 'checkout_session_id' => 'cks_1', 'status' => 'processing', 'total_amount' => $attempt->amount_minor, 'currency' => 'INR'];
        $this->get(route('dashboard.orders.return', [$order, 'dodo']).'?payment_id=pay_proc&status=succeeded')->assertSessionHas('status');
        $this->assertSame('pending_payment', $order->fresh()->status);

        // A payment from someone else's session never pays this order, whatever the URL says.
        $this->payments['pay_other'] = ['payment_id' => 'pay_other', 'checkout_session_id' => 'cks_999', 'status' => 'succeeded', 'total_amount' => $attempt->amount_minor, 'currency' => 'INR'];
        $this->get(route('dashboard.orders.return', [$order, 'dodo']).'?payment_id=pay_other&status=succeeded')->assertSessionHas('error');
        $this->assertSame('pending_payment', $order->fresh()->status);

        $this->payments['pay_ok'] = ['payment_id' => 'pay_ok', 'checkout_session_id' => 'cks_1', 'status' => 'succeeded', 'total_amount' => $attempt->amount_minor, 'currency' => 'INR'];
        $this->get(route('dashboard.orders.return', [$order, 'dodo']).'?payment_id=pay_ok&status=succeeded')
            ->assertSessionHas('success', 'Payment verified. Thank you!');

        $order->refresh();
        $this->assertNotSame('pending_payment', $order->status);
        $this->assertSame('dodo', $order->payment_method);
        $this->assertSame('verified', $attempt->fresh()->status);
        $this->assertSame('pay_ok', $attempt->fresh()->gateway_payment_id);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET' && $r->url() === 'https://test.dodopayments.com/payments/pay_ok');

        // Another customer cannot use the return link of this order.
        $this->actingAs($this->customer(), 'web')->get(route('dashboard.orders.return', [$order, 'dodo']).'?payment_id=pay_ok')->assertNotFound();
    }

    public function test_signed_webhook_pays_the_order_once_and_bad_or_replayed_signatures_are_rejected(): void
    {
        $this->enableDodo();
        [, $order] = $this->dodoOrder();
        $this->get(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'dodo']));
        $attempt = PaymentAttempt::where('order_id', $order->id)->firstOrFail();
        $event = $this->paymentEvent('payment.succeeded', $attempt, 'pay_wh1');

        $this->signedWebhook($event, key: 'wrong-key')->assertStatus(400);
        $this->signedWebhook($event, timestamp: time() - 600)->assertStatus(400); // outside the 5 minute window
        $this->call('POST', '/webhooks/dodo', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($event))->assertStatus(400);
        $this->assertSame('pending_payment', $order->fresh()->status);

        $this->signedWebhook($event)->assertOk()->assertSee('ok');
        $this->assertNotSame('pending_payment', $order->fresh()->status);
        $this->assertSame('verified', $attempt->fresh()->status);
        $this->assertSame(['pay_wh1'], array_column(Invoice::where('order_id', $order->id)->sole()->payment_info['transactions'], 'id'));

        // Dodo retries the same message: processed once.
        $this->signedWebhook($event)->assertOk()->assertSee('duplicate');
        $this->assertSame(1, PaymentAttempt::where('status', 'verified')->count());
        $this->assertDatabaseHas('payment_events', ['gateway' => 'dodo', 'event_id' => 'msg_1', 'outcome' => 'processed']);
    }

    public function test_a_different_amount_or_currency_from_dodo_is_held_for_review_not_paid(): void
    {
        $this->enableDodo();
        [, $order] = $this->dodoOrder();
        $this->get(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'dodo']));
        $attempt = PaymentAttempt::where('order_id', $order->id)->firstOrFail();

        // e.g. Dodo added its own tax on top of our GST-inclusive total.
        $this->signedWebhook($this->paymentEvent('payment.succeeded', $attempt, 'pay_tax', $attempt->amount_minor + 5000), id: 'msg_tax')->assertOk();
        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->assertSame('amount_mismatch', $attempt->fresh()->status);

        // A product priced in USD: the same number in cents is never treated as rupees.
        $attempt->update(['status' => 'created', 'gateway_payment_id' => null]);
        $this->signedWebhook($this->paymentEvent('payment.succeeded', $attempt, 'pay_usd', $attempt->amount_minor, 'USD'), id: 'msg_usd')->assertOk();
        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->assertSame('amount_mismatch', $attempt->fresh()->status);
        $this->assertStringContainsString('USD', $attempt->fresh()->failure_reason);
    }

    public function test_failed_payment_is_recorded_and_the_customer_can_try_again(): void
    {
        $this->enableDodo();
        [, $order] = $this->dodoOrder();
        $this->get(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'dodo']));
        $attempt = PaymentAttempt::where('order_id', $order->id)->firstOrFail();

        $this->signedWebhook($this->paymentEvent('payment.failed', $attempt, 'pay_fail'), id: 'msg_fail')->assertOk();
        $this->assertSame('failed', $attempt->fresh()->status);
        $this->assertSame('Card declined', $attempt->fresh()->failure_reason);
        $this->assertSame('pending_payment', $order->fresh()->status);

        // Trying again opens a fresh Dodo session.
        $this->get(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'dodo']))->assertOk()->assertSee('cks_', false);
        $this->assertSame(2, PaymentAttempt::where('order_id', $order->id)->count());
    }

    public function test_dodo_api_errors_show_a_friendly_message_and_charge_nothing(): void
    {
        $this->enableDodo();
        $this->dodoDown = true;
        [, $order] = $this->dodoOrder();

        $this->get(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'dodo']))->assertOk()
            ->assertSee('Dodo Payments could not start the payment');
        $this->assertSame('failed', PaymentAttempt::where('order_id', $order->id)->value('status'));
        $this->assertSame('pending_payment', $order->fresh()->status);
    }
}
