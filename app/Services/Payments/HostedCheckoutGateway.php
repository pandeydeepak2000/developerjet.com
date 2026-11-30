<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentAttempt;

/**
 * A gateway whose customer pays on the provider's own page (redirect), e.g. Dodo Payments.
 * The return redirect proves nothing by itself: the payment is always re-read from the provider's API, and webhooks
 * are signature-checked.
 */
interface HostedCheckoutGateway extends PaymentGateway
{
    /** @return array{id: string, url: string} the provider's checkout session id and its hosted page */
    public function createCheckout(Order $order, int $amountMinor, PaymentAttempt $attempt): array;

    /**
     * Read a payment from the provider's API.
     *
     * @return array{id: string, session_id: ?string, status: string, amount_minor: ?int, currency: ?string, reason: ?string}|null
     */
    public function fetchPayment(string $paymentId): ?array;
}
