<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Support\Setting;
use Illuminate\Support\Facades\Http;

/**
 * Dodo Payments (owner request 2026-11-30), built from the documented API only:
 *  - POST {host}/checkouts with product_cart [{product_id, quantity, amount}] → session_id + checkout_url (hosted page).
 *    `amount` (smallest currency unit) is honoured only for a "pay what you want" product, so admin sets up ONE such
 *    product in INR and every order is charged its own amount on it.
 *  - GET {host}/payments/{id} → status, total_amount, currency, checkout_session_id.
 *  - Webhooks follow Standard Webhooks: HMAC-SHA256 over "{webhook-id}.{webhook-timestamp}.{body}" with the base64-decoded
 *    secret (after the whsec_ prefix), header "v1,<base64>" (space separated list), 5 minutes tolerance.
 * Off by default; never live-verified in this repository. A reported amount or currency that differs from the order is
 * held for staff review (PaymentService::settle), so Dodo's own tax handling can never mark an order paid by mistake.
 */
class DodoGateway implements HostedCheckoutGateway
{
    public function key(): string
    {
        return 'dodo';
    }

    public function label(): string
    {
        $label = trim((string) Setting::get('gateway.dodo.label', ''));

        return $label !== '' ? $label : 'Dodo Payments';
    }

    public function description(): string
    {
        return 'Cards and international payments on the secure Dodo Payments page';
    }

    public function mode(): string
    {
        return Setting::get('gateway.dodo.mode', 'test') === 'live' ? 'live' : 'test';
    }

    private function apiKey(): ?string
    {
        $key = Setting::get('gateway.dodo.api_key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    private function productId(): ?string
    {
        $id = trim((string) Setting::get('gateway.dodo.product_id', ''));

        return $id !== '' ? $id : null;
    }

    /** Test keys only work on the test host and live keys on the live host (documented), so a mismatch is not usable. */
    public function keyMatchesMode(): bool
    {
        $key = (string) $this->apiKey();

        return match (true) {
            str_starts_with($key, 'dodo_test_') => $this->mode() === 'test',
            str_starts_with($key, 'dodo_live_') => $this->mode() === 'live',
            default => true, // unknown prefix: let the API decide
        };
    }

    public function isAvailable(): bool
    {
        return Setting::bool('gateway.dodo.enabled') && $this->apiKey() && $this->productId() && $this->keyMatchesMode();
    }

    private function base(): string
    {
        return rtrim((string) config('payments.dodo_api.'.$this->mode()), '/');
    }

    private function http()
    {
        return Http::withToken((string) $this->apiKey())->acceptJson()->timeout(15);
    }

    public function createCheckout(Order $order, int $amountMinor, PaymentAttempt $attempt): array
    {
        $this->assertAvailable();
        $user = $order->user;

        $address = array_filter([
            'country' => $user->billing_country ?: 'IN',
            'state' => $user->billing_state,
            'city' => $user->billing_city,
            'street' => $user->billing_address ? mb_substr(preg_replace('/\s+/', ' ', $user->billing_address), 0, 200) : null,
            'zipcode' => $user->billing_postcode,
        ], fn ($v) => $v !== null && $v !== '');

        $response = $this->http()->post($this->base().'/checkouts', [
            'product_cart' => [['product_id' => $this->productId(), 'quantity' => 1, 'amount' => $amountMinor]],
            'customer' => ['email' => $user->email, 'name' => $user->name],
            'billing_address' => $address,
            'return_url' => route('dashboard.orders.return', [$order, 'dodo']),
            'metadata' => ['order_number' => $order->number, 'attempt_id' => (string) $attempt->id, 'source' => 'developerjet'],
        ]);

        $id = $response->json('session_id');
        $url = $response->json('checkout_url');

        if (! $response->successful() || ! is_string($id) || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new GatewayUnavailableException('Dodo Payments could not start the payment. Please try again shortly, or pay another way.');
        }

        return ['id' => $id, 'url' => $url];
    }

    public function createOrder(Order $order, int $amountMinor): string
    {
        throw new GatewayUnavailableException('Dodo Payments uses a hosted checkout session (createCheckout).');
    }

    public function checkoutPayload(string $gatewayOrderId, Order $order, int $amountMinor): array
    {
        $url = PaymentAttempt::where('gateway', $this->key())->where('gateway_order_id', $gatewayOrderId)->value('checkout_url');

        return ['checkout_url' => $url];
    }

    /** Dodo returns no signed browser payload; the return page re-reads the payment from the API instead. */
    public function verifyCheckout(array $payload): bool
    {
        return false;
    }

    public function fetchPayment(string $paymentId): ?array
    {
        $this->assertAvailable();
        if (! preg_match('/^[A-Za-z0-9_-]{3,100}$/', $paymentId)) {
            return null;
        }

        $response = $this->http()->get($this->base().'/payments/'.$paymentId);
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new GatewayUnavailableException('Could not check the payment with Dodo Payments (HTTP '.$response->status().').');
        }

        return [
            'id' => (string) ($response->json('payment_id') ?? $paymentId),
            'session_id' => $response->json('checkout_session_id'),
            'status' => (string) $response->json('status', ''),
            'amount_minor' => is_numeric($response->json('total_amount')) ? (int) $response->json('total_amount') : null,
            'currency' => $response->json('currency'),
            'reason' => $response->json('error_message'),
        ];
    }

    public function verifyWebhook(string $rawBody, ?string $signature, array $headers = []): bool
    {
        $secret = Setting::get('gateway.dodo.webhook_secret');
        $id = $headers['webhook-id'] ?? null;
        $timestamp = $headers['webhook-timestamp'] ?? null;

        if (! is_string($secret) || $secret === '' || ! $signature || ! $id || ! is_string($timestamp) || ! ctype_digit($timestamp)) {
            return false;
        }
        if (abs(time() - (int) $timestamp) > (int) config('payments.dodo_webhook_tolerance', 300)) {
            return false; // replayed or badly delayed
        }

        $raw = str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret;
        $key = base64_decode($raw, true);
        if ($key === false || $key === '') {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$rawBody, $key, true));
        foreach (preg_split('/\s+/', trim($signature)) as $part) {
            [$version, $value] = array_pad(explode(',', $part, 2), 2, null);
            if ($version === 'v1' && is_string($value) && hash_equals($expected, $value)) {
                return true;
            }
        }

        return false;
    }

    public function parseWebhook(array $payload): ?array
    {
        $type = $payload['type'] ?? null;
        $data = $payload['data'] ?? null;

        if (! is_string($type) || ! str_starts_with($type, 'payment.') || ! is_array($data)) {
            return null; // refunds, subscriptions, disputes…: not handled automatically
        }

        $sessionId = $data['checkout_session_id'] ?? null;
        if (! is_string($sessionId) || $sessionId === '') {
            // Fall back to our own reference sent in the checkout metadata.
            $attemptId = $data['metadata']['attempt_id'] ?? null;
            $sessionId = is_scalar($attemptId) && ctype_digit((string) $attemptId)
                ? PaymentAttempt::where('gateway', $this->key())->whereKey((int) $attemptId)->value('gateway_order_id')
                : null;
        }

        return [
            'type' => $type,
            'gateway_order_id' => $sessionId,
            'payment_id' => isset($data['payment_id']) ? (string) $data['payment_id'] : null,
            'amount_minor' => isset($data['total_amount']) && is_numeric($data['total_amount']) ? (int) $data['total_amount'] : null,
            'currency' => isset($data['currency']) ? (string) $data['currency'] : null,
            'success' => $type === 'payment.succeeded' && ($data['status'] ?? 'succeeded') === 'succeeded',
            'failed' => in_array($type, ['payment.failed', 'payment.cancelled'], true),
            'reason' => isset($data['error_message']) ? (string) $data['error_message'] : null,
        ];
    }

    /** No documented "payments of a checkout session" lookup: missed payments arrive by webhook retry (up to 8 tries). */
    public function capturedPayments(string $gatewayOrderId): array
    {
        return [];
    }

    private function assertAvailable(): void
    {
        if (! $this->isAvailable()) {
            throw new GatewayUnavailableException('Dodo Payments is not enabled or configured.');
        }
    }
}
