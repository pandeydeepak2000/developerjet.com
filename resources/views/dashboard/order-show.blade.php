@extends('layouts.dashboard')

@section('title', 'Order '.$order->number)
@section('heading', 'Order '.$order->number)
@section('subheading', 'Placed '.$order->created_at->format('d M Y, H:i'))

@section('dash')
    <div class="panel">
        <div class="panel-head"><h2>Status</h2><x-status-badge :status="$order->status" /></div>
        <div class="table-scroll"><table class="data-table">
            <thead><tr><th>Item</th><th>Billing</th><th>Total</th></tr></thead>
            <tbody>
            @foreach ($order->items as $item)
                <tr><td>{{ $item->name }}</td><td>{{ \App\Support\BillingCycle::label($item->billing_interval) }}</td><td>{{ \App\Support\Money::inr($item->total_minor) }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
        <dl class="kv">
            <div><dt>Subtotal</dt><dd>{{ \App\Support\Money::inr($order->subtotal_minor) }}</dd></div>
            <div><dt>Discount</dt><dd>− {{ \App\Support\Money::inr($order->discount_minor) }}</dd></div>
            <div><dt>Tax</dt><dd>{{ \App\Support\Money::inr($order->tax_minor) }}</dd></div>
            @if ($order->wallet_applied_minor)<div><dt>Wallet applied</dt><dd>− {{ \App\Support\Money::inr($order->wallet_applied_minor) }}</dd></div>@endif
            <div><dt><strong>Total</strong></dt><dd><strong>{{ \App\Support\Money::inr($order->total_minor) }}</strong></dd></div>
        </dl>
    </div>

    @if ($order->status === 'pending_payment')
        <div class="panel" id="pay">
            <h2>Payment</h2>
            {{-- Both prices first, then the choice: the wallet pays the price without GST, online payment includes GST. --}}
            <div class="pay-options" style="margin:12px 0">
                <div class="pay-option is-static">
                    <span class="pay-option__body">
                        <strong>Wallet: {{ \App\Support\Money::inr($walletPrice) }}</strong>
                        <small>{{ \App\Support\Money::inr($walletBalance) }} available{{ $walletBalance < $walletPrice ? ' · '.\App\Support\Money::inr($walletPrice - $walletBalance).' more needed' : '' }}</small>
                    </span>
                    <span class="pay-option__tag is-good">No GST</span>
                    @if ($walletBalance >= $walletPrice)
                        <form method="POST" action="{{ route('dashboard.orders.pay-wallet', $order) }}" data-loading-form>@csrf<button class="button-primary" type="submit">Pay {{ \App\Support\Money::inr($walletPrice) }} from wallet</button></form>
                    @else
                        <button class="button-primary" type="button" disabled>Pay from wallet</button>
                        <a class="button-primary" href="{{ route('dashboard.wallet', ['amount' => (int) ceil(($walletPrice - $walletBalance) / 100)]) }}#add-funds">Add funds</a>
                    @endif
                </div>
                <div class="pay-option is-static">
                    <span class="pay-option__body">
                        <strong>Online: {{ \App\Support\Money::inr($order->payableMinor()) }}</strong>
                        <small>{{ \App\Support\Money::inr($order->subtotal_minor - $order->discount_minor) }}{{ $order->tax_minor ? ' + '.\App\Support\Money::inr($order->tax_minor).' GST' : '' }}</small>
                    </span>
                    @if ($order->tax_minor)<span class="pay-option__tag">GST included</span>@endif
                </div>
            </div>
            @include('partials.usdt-buttons', ['order' => $order])
            @if ($instructions = \App\Support\Setting::get('billing.payment_instructions'))<p class="muted">{!! nl2br(e($instructions)) !!}</p>@endif
            @if ($checkout && ! empty($checkout['payload']['checkout_url']))
                {{-- Hosted payment page (Dodo Payments): paid only after our server re-checks it with the provider. --}}
                <p>Pay <strong>{{ \App\Support\Money::inr($order->payableMinor()) }}</strong> on the secure {{ $gateways[$checkout['gateway']]->label() }} page. Your order is confirmed only after we verify the payment on our servers.</p>
                <a class="auth-submit" id="pay-button" href="{{ $checkout['payload']['checkout_url'] }}" rel="noopener">Pay {{ \App\Support\Money::inr($order->payableMinor()) }}</a>
                <p class="muted small">Already paid? It can take a minute to confirm — refresh this page. Please do not pay twice.</p>
            @elseif ($checkout && $checkout['gateway'] === 'razorpay')
                <p>Pay <strong>{{ \App\Support\Money::inr($order->payableMinor()) }}</strong> securely. Your order is confirmed only after we verify the payment on our servers.</p>
                <form id="verify-form" method="POST" action="{{ route('dashboard.orders.verify', [$order, $checkout['gateway']]) }}">
                    @csrf
                    <input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature">
                </form>
                <button class="auth-submit" type="button" id="pay-button"@if ($autoOpen) data-auto-open @endif>Pay {{ \App\Support\Money::inr($order->payableMinor()) }}</button>
                <p class="muted small" id="pay-status" aria-live="polite">@if ($autoOpen)Opening the secure payment window…@endif</p>
                <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
                <script>
                    (function () {
                        var button = document.getElementById('pay-button');
                        var status = document.getElementById('pay-status');
                        function openCheckout() {
                            if (typeof Razorpay === 'undefined') { status.textContent = 'The payment window could not load. Check your connection and press Pay.'; return; }
                            var options = @json($checkout['payload']);
                            options.handler = function (r) {
                                var f = document.getElementById('verify-form');
                                f.razorpay_order_id.value = r.razorpay_order_id;
                                f.razorpay_payment_id.value = r.razorpay_payment_id;
                                f.razorpay_signature.value = r.razorpay_signature;
                                status.textContent = 'Payment received. Confirming it with our server…';
                                f.submit();
                            };
                            options.modal = Object.assign({}, options.modal || {}, {
                                ondismiss: function () { status.textContent = 'Payment window closed. Your order is saved — press Pay whenever you are ready.'; }
                            });
                            new Razorpay(options).open();
                        }
                        button.addEventListener('click', openCheckout);
                        // Coming straight from checkout: open the payment window without an extra click.
                        if (button.hasAttribute('data-auto-open')) {
                            // Drop ?pay=1 so a reload or bookmark does not open the window again.
                            try { var u = new URL(window.location.href); u.searchParams.delete('pay'); window.history.replaceState(null, '', u.toString()); } catch (e) {}
                            window.addEventListener('load', openCheckout);
                        }
                    })();
                </script>
            @elseif ($gateways)
                <p class="muted">Pay online with:</p>
                <div class="btn-row">
                    @foreach ($gateways as $key => $gateway)
                        <a class="button-primary" href="{{ route('dashboard.orders.show', ['order' => $order, 'gateway' => $key]) }}">{{ $gateway->label() }}</a>
                    @endforeach
                </div>
            @else
                <x-empty-state title="Online payment unavailable" text="Online payment is not enabled yet. Pay from your wallet, or contact Sales." action="Contact Sales" :action-url="\App\Support\SalesChat::url('help with paying order '.$order->number)" />
            @endif
            @if ($checkout && count($gateways) > 1)
                <p class="muted small">Or pay with:
                    @foreach (collect($gateways)->except($checkout['gateway']) as $key => $gateway)
                        <a href="{{ route('dashboard.orders.show', ['order' => $order, 'gateway' => $key]) }}">{{ $gateway->label() }}</a>
                    @endforeach
                </p>
            @endif
            <form method="POST" action="{{ route('dashboard.orders.cancel', $order) }}" onsubmit="return confirm('Cancel this order?')" class="inline-form">
                @csrf @method('DELETE')
                <button class="link-danger" type="submit">Cancel order</button>
            </form>
        </div>
    @endif

    <div class="panel">
        <h2>Timeline</h2>
        <ol class="timeline">
            @foreach ($events as $event)
                <li><strong>{{ $event->to_status ? \App\Support\OrderStatus::label($event->to_status) : ucfirst($event->type) }}</strong><span>{{ $event->message }}</span><time>{{ \Illuminate\Support\Carbon::parse($event->created_at)->format('d M Y, H:i') }}</time></li>
            @endforeach
        </ol>
    </div>

    @if ($order->invoices->isNotEmpty())
        <div class="panel"><h2>Invoices</h2>
            @foreach ($order->invoices as $invoice)
                <p><a href="{{ route('dashboard.invoices.show', $invoice) }}">{{ $invoice->typeLabel() }} {{ $invoice->number }}</a> · <a href="{{ route('dashboard.invoices.download', $invoice) }}">PDF</a></p>
            @endforeach
        </div>
    @endif
@endsection
