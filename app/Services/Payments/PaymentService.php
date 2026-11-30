<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentEvent;
use App\Services\Notifier;
use App\Services\OrderException;
use App\Services\OrderService;
use App\Support\Audit;
use App\Support\Money;
use App\Support\OrderStatus as S;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(private GatewayManager $gateways, private OrderService $orders, private Notifier $notifier) {}

    /** Create (or reuse) a server-side gateway order for the remaining payable amount. */
    public function initiate(Order $order, string $gatewayKey): array
    {
        if ($order->status !== S::PENDING_PAYMENT) {
            throw new OrderException('This order is not awaiting payment.');
        }

        $amount = $order->payableMinor();
        if ($amount <= 0) {
            throw new OrderException('Nothing left to pay on this order.');
        }

        $gateway = $this->gateways->get($gatewayKey);
        if (! $gateway->isAvailable()) {
            throw new OrderException('That payment method is not available right now.');
        }

        $attempt = $order->attempts()->where('gateway', $gatewayKey)->where('status', 'created')
            ->where('amount_minor', $amount)->whereNotNull('gateway_order_id')
            // Hosted pages are reused only while fresh (provider sessions expire); a late payment on an older session
            // still settles through its webhook.
            ->when($gateway instanceof HostedCheckoutGateway, fn ($q) => $q->whereNotNull('checkout_url')->where('created_at', '>', now()->subMinutes(60)))
            ->latest('id')->first();

        if (! $attempt && $gateway instanceof HostedCheckoutGateway) {
            $attempt = $order->attempts()->create([
                'gateway' => $gatewayKey, 'mode' => $gateway->mode(), 'amount_minor' => $amount, 'currency' => $order->currency,
            ]);
            try {
                $session = $gateway->createCheckout($order, $amount, $attempt);
            } catch (GatewayUnavailableException $e) {
                $attempt->update(['status' => 'failed', 'failure_reason' => 'Checkout session could not be created']);
                throw $e;
            }
            $attempt->update(['gateway_order_id' => $session['id'], 'checkout_url' => $session['url']]);
        } elseif (! $attempt) {
            $gatewayOrderId = $gateway->createOrder($order, $amount);
            $attempt = $order->attempts()->create([
                'gateway' => $gatewayKey, 'mode' => $gateway->mode(), 'amount_minor' => $amount,
                'currency' => $order->currency, 'gateway_order_id' => $gatewayOrderId,
            ]);
        }

        return ['attempt' => $attempt, 'payload' => $gateway->checkoutPayload($attempt->gateway_order_id, $order, $amount)];
    }

    /** Customer returned from the hosted checkout: only a valid server-side signature counts. */
    public function confirmCheckout(Order $order, string $gatewayKey, array $payload): PaymentAttempt
    {
        $gateway = $this->gateways->get($gatewayKey);
        $attempt = $order->attempts()->where('gateway', $gatewayKey)
            ->where('gateway_order_id', $payload['razorpay_order_id'] ?? '')->first();

        if (! $attempt || ! $gateway->verifyCheckout($payload)) {
            Audit::log('payment.checkout_invalid', $order, ['gateway' => $gatewayKey], $order->user_id);
            if ($attempt && $attempt->status === 'created') {
                $attempt->update(['status' => 'failed', 'failure_reason' => 'Signature verification failed']);
            }
            throw new OrderException('We could not verify this payment. If money was debited it will be reconciled automatically; contact support if not.');
        }

        return $this->settle($attempt, (string) $payload['razorpay_payment_id'], $attempt->amount_minor);
    }

    /**
     * Customer came back from a hosted payment page (Dodo). The redirect proves nothing: the payment is re-read from the
     * provider's API and must belong to this order's checkout session.
     *
     * @return 'paid'|'pending'|'failed'
     */
    public function confirmReturn(Order $order, string $gatewayKey, ?string $paymentId): string
    {
        $gateway = $this->gateways->get($gatewayKey);
        if (! $gateway instanceof HostedCheckoutGateway) {
            throw new GatewayUnavailableException('Unknown payment gateway.');
        }

        if (! $paymentId) {
            return $order->fresh()->status === S::PENDING_PAYMENT ? 'pending' : 'paid';
        }

        $payment = $gateway->fetchPayment($paymentId);
        $attempt = $payment && $payment['session_id']
            ? $order->attempts()->where('gateway', $gatewayKey)->where('gateway_order_id', $payment['session_id'])->first()
            : null;

        if (! $attempt) {
            Audit::log('payment.return_unmatched', $order, ['gateway' => $gatewayKey], $order->user_id);
            throw new OrderException('We could not match this payment to your order. If money was debited, our team will reconcile it; contact support if needed.');
        }

        return match ($payment['status']) {
            'succeeded' => $payment['amount_minor'] !== null
                ? ($this->settle($attempt, $payment['id'], $payment['amount_minor'], $payment['currency'])->status === 'verified' ? 'paid' : 'pending')
                : 'pending',
            'failed', 'cancelled' => tap('failed', fn () => $this->fail($attempt, $payment['reason'] ?: 'Payment '.$payment['status'])),
            default => 'pending',
        };
    }

    /** Idempotent: repeated calls (callback + webhook + reconciliation) fulfil the order once. */
    public function settle(PaymentAttempt $attempt, string $paymentId, int $amountMinor, ?string $currency = null): PaymentAttempt
    {
        try {
            $result = DB::transaction(function () use ($attempt, $paymentId, $amountMinor, $currency) {
                $locked = PaymentAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === 'verified') {
                    return [$locked, false];
                }

                // A different currency (e.g. a Dodo product not priced in INR) is never treated as paid.
                if ($currency !== null && strtoupper($currency) !== strtoupper((string) $locked->currency)) {
                    $locked->update(['status' => 'amount_mismatch', 'gateway_payment_id' => $paymentId, 'failure_reason' => "Expected {$locked->currency} {$locked->amount_minor}, received ".mb_substr(strtoupper($currency), 0, 3)." {$amountMinor}"]);

                    return [$locked, 'mismatch'];
                }

                if ($amountMinor !== $locked->amount_minor) {
                    $locked->update(['status' => 'amount_mismatch', 'gateway_payment_id' => $paymentId, 'failure_reason' => "Expected {$locked->amount_minor}, received {$amountMinor}"]);

                    return [$locked, 'mismatch'];
                }

                $locked->update(['status' => 'verified', 'gateway_payment_id' => $paymentId, 'failure_reason' => null]);

                return [$locked, true];
            });
        } catch (UniqueConstraintViolationException) {
            // The same gateway payment id was already recorded on another attempt: never double-fulfil.
            return $attempt->fresh();
        }

        [$locked, $outcome] = $result;

        if ($outcome === 'mismatch') {
            $this->orders->event($locked->order, 'payment', null, null, 'Payment amount mismatch — held for manual review.', null, true);
            $this->notifier->admin('payment_failure', "attempt:{$locked->id}:mismatch", "Amount mismatch on {$locked->order->number} ({$locked->gateway}): expected ".Money::inr($locked->amount_minor).', gateway reported '.($currency !== null && strtoupper($currency) !== 'INR' ? mb_substr(strtoupper($currency), 0, 3).' '.$amountMinor : Money::inr($amountMinor)).'.');
        } elseif ($outcome === true) {
            $this->orders->markPaid($locked->order, $locked, $locked->gateway);
        }

        return $locked;
    }

    public function fail(PaymentAttempt $attempt, ?string $reason): void
    {
        if ($attempt->status !== 'created') {
            return; // never downgrade a verified/mismatch attempt
        }

        $attempt->update(['status' => 'failed', 'failure_reason' => $reason ? mb_substr($reason, 0, 250) : 'Payment failed']);
        $this->orders->event($attempt->order, 'payment', null, null, 'Payment attempt failed.', null);
        $this->notifier->admin('payment_failure', "attempt:{$attempt->id}", "Payment failed for {$attempt->order->number}.");
    }

    /** @return array{0: int, 1: string} HTTP status + message */
    public function handleWebhook(string $gatewayKey, string $rawBody, ?string $signature, ?string $eventId, array $headers = []): array
    {
        $gateway = $this->gateways->get($gatewayKey);

        if (! $gateway->verifyWebhook($rawBody, $signature, $headers)) {
            Audit::log('webhook.rejected', null, ['gateway' => $gatewayKey]);

            return [400, 'invalid signature'];
        }

        $payload = json_decode($rawBody, true);
        $event = is_array($payload) ? $gateway->parseWebhook($payload) : null;
        $eventId = $eventId ?: ($event ? hash('sha256', $rawBody) : null);

        if (! $event || ! $eventId) {
            return [200, 'ignored'];
        }

        // The event record and its effect commit together: if settlement fails, the event row is rolled back, the
        // gateway gets a 5xx and its retry is processed instead of being dropped as a "duplicate".
        try {
            return DB::transaction(function () use ($gatewayKey, $eventId, $event) {
                $log = PaymentEvent::create(['gateway' => $gatewayKey, 'event_id' => $eventId, 'event_type' => $event['type'],
                    'payload' => ['order' => $event['gateway_order_id'], 'payment' => $event['payment_id'], 'amount' => $event['amount_minor']]]);

                $attempt = $event['gateway_order_id'] ? PaymentAttempt::where('gateway', $gatewayKey)->where('gateway_order_id', $event['gateway_order_id'])->first() : null;

                if (! $attempt) {
                    $log->update(['outcome' => 'ignored']);

                    return [200, 'unknown order'];
                }

                if ($event['success'] && $event['payment_id'] && $event['amount_minor'] !== null) {
                    $this->settle($attempt, $event['payment_id'], $event['amount_minor'], $event['currency'] ?? null);
                } elseif ($event['failed']) {
                    $this->fail($attempt, $event['reason']);
                }

                $log->update(['outcome' => 'processed']);

                return [200, 'ok'];
            });
        } catch (UniqueConstraintViolationException) {
            return [200, 'duplicate']; // idempotent: already processed
        }
    }

    /** Settle any captured payments the browser/webhook path missed. Returns the number of attempts settled. */
    public function reconcile(int $olderThanMinutes = 10): int
    {
        $settled = 0;

        PaymentAttempt::where('status', 'created')->whereNotNull('gateway_order_id')
            ->where('created_at', '<', now()->subMinutes($olderThanMinutes))->with('order')->each(function (PaymentAttempt $attempt) use (&$settled) {
                $gateway = $this->gateways->get($attempt->gateway);

                if (! $gateway->isAvailable()) {
                    return;
                }

                foreach ($gateway->capturedPayments($attempt->gateway_order_id) as $payment) {
                    $this->settle($attempt, $payment['id'], $payment['amount_minor']);
                    $settled++;
                    break;
                }
            });

        return $settled;
    }
}
