<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderException;
use App\Services\OrderService;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\GatewayUnavailableException;
use App\Services\Payments\PaymentService;
use App\Support\Analytics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerOrderController extends Controller
{
    public function show(Request $request, Order $order, GatewayManager $gateways, PaymentService $payments, OrderService $orders): View|RedirectResponse
    {
        $this->authorize('view', $order);
        $order->load('items', 'events', 'invoices');

        $checkout = null;
        $gatewayKey = $request->query('gateway', session('preferred_gateway'));

        if ($order->status === 'pending_payment' && $order->payableMinor() > 0 && $gatewayKey && isset($gateways->available()[$gatewayKey])) {
            try {
                $checkout = ['gateway' => $gatewayKey] + $payments->initiate($order, $gatewayKey);
            } catch (OrderException|GatewayUnavailableException $e) {
                session()->now('error', $e->getMessage());
            }
        }

        // Hosted page gateways (Dodo): straight after "Place order" go to the provider's payment page.
        if ($checkout !== null && $request->boolean('pay') && ! empty($checkout['payload']['checkout_url'])) {
            return redirect()->away($checkout['payload']['checkout_url']);
        }

        return view('dashboard.order-show', [
            'order' => $order,
            'walletPrice' => $orders->walletPrice($order),
            'walletBalance' => (int) ($request->user()->wallet?->balance_minor ?? 0),
            'gateways' => $gateways->available(),
            'checkout' => $checkout,
            // Straight after "Place order" with Razorpay chosen, open the payment window immediately (one-time flash),
            // so the customer goes checkout → pay without an extra click. Reloading the page does not re-open it.
            'autoOpen' => $checkout !== null && $request->boolean('pay'),
            // Customers never see internal notes.
            'events' => $order->events->where('is_internal', false),
        ]);
    }

    /** Return from hosted checkout. Verified server-side by signature; the redirect itself proves nothing. */
    public function verify(Request $request, Order $order, string $gateway, PaymentService $payments): RedirectResponse
    {
        $this->authorize('view', $order);

        try {
            $payments->confirmCheckout($order, $gateway, $request->only(['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature']));
        } catch (OrderException|GatewayUnavailableException $e) {
            return redirect()->route('dashboard.orders.show', $order)->with('error', $e->getMessage());
        }

        return $this->received($order);
    }

    /** The payment is genuine, but it pays the order only when the order was still open for exactly this amount. */
    private function received(Order $order): RedirectResponse
    {
        $back = redirect()->route('dashboard.orders.show', $order);
        if (! $order->refresh()->paid_at) {
            return $back->with('status', 'We received your payment, but it does not match this order any more. Our team is checking it. Please do not pay again.');
        }
        Analytics::purchase($order);

        return $back->with('success', 'Payment verified. Thank you!');
    }

    /** Back from a hosted payment page. Only the provider's API (or a signed webhook) can mark the order paid. */
    public function returned(Request $request, Order $order, string $gateway, PaymentService $payments): RedirectResponse
    {
        $this->authorize('view', $order);
        $paymentId = $request->query('payment_id');

        try {
            $result = $payments->confirmReturn($order, $gateway, is_string($paymentId) && $paymentId !== '' ? $paymentId : null);
        } catch (OrderException|GatewayUnavailableException $e) {
            return redirect()->route('dashboard.orders.show', $order)->with('error', $e->getMessage());
        }

        if ($result === 'paid') {
            return $this->received($order);
        }

        return redirect()->route('dashboard.orders.show', $order)->with(...match ($result) {
            'failed' => ['error', 'The payment did not go through. No order was charged — you can try again or pay another way.'],
            default => ['status', 'We are confirming your payment with the payment provider. This page will show it as paid within a few minutes — no need to pay again.'],
        });
    }

    /** Pay the whole order from the wallet (no GST). Pressing twice never charges twice. */
    public function payFromWallet(Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('view', $order);
        $wasUnpaid = $order->status === 'pending_payment';

        try {
            $order = $orders->payFromWallet($order);
        } catch (OrderException $e) {
            return redirect()->route('dashboard.orders.show', $order)->with('error', $e->getMessage());
        }
        if (! $order->paid_at) {
            return redirect()->route('dashboard.orders.show', $order)->with('error', 'This order can no longer be paid.');
        }
        if ($wasUnpaid) {
            Analytics::purchase($order);
        }

        return redirect()->route('dashboard.orders.show', $order)->with('success', 'Paid from your wallet. Thank you!');
    }

    public function cancel(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('view', $order);

        try {
            $orders->cancel($order, $request->user(), 'Cancelled by customer');
        } catch (OrderException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('dashboard.orders')->with('success', 'Order cancelled.');
    }
}
