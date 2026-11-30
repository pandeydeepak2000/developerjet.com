<?php

namespace App\Http\Controllers;

use App\Services\Payments\GatewayUnavailableException;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WebhookController extends Controller
{
    public function handle(Request $request, string $gateway, PaymentService $payments): Response
    {
        // Razorpay signs with X-Razorpay-Signature; Dodo Payments uses Standard Webhooks (webhook-id/-timestamp/-signature).
        [$signature, $eventId] = $gateway === 'dodo'
            ? [$request->header('webhook-signature'), $request->header('webhook-id')]
            : [$request->header('X-Razorpay-Signature'), $request->header('X-Razorpay-Event-Id')];

        try {
            [$status, $message] = $payments->handleWebhook(
                $gateway,
                $request->getContent(),
                $signature,
                $eventId,
                ['webhook-id' => $request->header('webhook-id'), 'webhook-timestamp' => $request->header('webhook-timestamp')],
            );
        } catch (GatewayUnavailableException) {
            return response('unknown gateway', 404);
        }

        return response($message, $status);
    }
}
