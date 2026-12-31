@extends('layouts.dashboard')

@section('title', 'USDT payment '.$payment->number())
@section('heading', 'Pay with USDT')
@section('subheading', $payment->order ? 'Order '.$payment->order->number.' · '.\App\Support\Money::inr($payment->amount_minor) : 'Add '.\App\Support\Money::inr($payment->amount_minor).' to your wallet')

@section('dash')
    @php
        $open = $payment->status === 'waiting' && $payment->expires_at->isFuture();
        $done = $payment->status === 'credited';
        $chat = \App\Support\SalesChat::enabled();
    @endphp

    @if ($done)
        <div class="panel">
            <h2>Payment received</h2>
            <p>{{ $payment->credited_to === 'order' ? 'Your invoice is paid.' : \App\Support\Money::inr($payment->credited_minor).' is in your wallet.' }}</p>
            <a class="button-primary" href="{{ $payment->credited_to === 'order' ? route('dashboard.orders.show', $payment->order_id) : route('dashboard.wallet') }}">{{ $payment->credited_to === 'order' ? 'Open order' : 'Open wallet' }}</a>
        </div>
    @elseif (! $open)
        <div class="panel" data-usdt-page data-status-url="{{ route('dashboard.usdt.status', $payment) }}" data-status="{{ $payment->status }}">
            <h2>This payment has expired</h2>
            <p><strong>Do not send USDT for it any more.</strong> If you already sent exactly {{ $payment->amountText() }} USDT, it is still found for 24 hours and credited by itself.</p>
            <p class="muted">Sent a different amount, or waiting longer than that? <a href="{{ route('dashboard.tickets.create') }}">Open a support ticket</a> with your transaction ID.</p>
            <a class="button-primary" href="{{ $payment->order_id ? route('dashboard.orders.show', $payment->order_id) : route('dashboard.wallet') }}">Start again</a>
        </div>
    @else
        <div class="panel" data-usdt-page data-status-url="{{ route('dashboard.usdt.status', $payment) }}" data-status="open" data-expires="{{ $payment->expires_at->getTimestamp() }}" data-now="{{ now()->getTimestamp() }}">
            <ol class="usdt-steps">
                <li class="{{ $payment->sent_at ? 'is-done' : 'is-now' }}">Send USDT</li>
                <li class="{{ $payment->sent_at ? 'is-now' : '' }}">We confirm it</li>
                <li>{{ $payment->order_id ? 'Invoice paid' : 'Wallet funded' }}</li>
            </ol>
            <p class="usdt-warning"><strong>Send only USDT, and only on this network. Anything else is lost.</strong></p>
            <div class="usdt-grid">
                @if ($qr)<img class="usdt-qr" src="{{ $qr }}" width="200" height="200" alt="QR code of the payment address">@endif
                <dl class="usdt-facts">
                    <dt>Network</dt><dd><strong>{{ $payment->networkLabel() }}</strong></dd>
                    <dt>Exact amount</dt><dd><code>{{ $payment->amountText() }}</code> USDT <button type="button" class="link-btn" data-copy-text="{{ $payment->amountText() }}">Copy</button></dd>
                    <dt>Address</dt><dd><code>{{ $payment->address }}</code> <button type="button" class="link-btn" data-copy-text="{{ $payment->address }}">Copy</button></dd>
                    <dt>Time left</dt><dd><strong data-usdt-left>{{ (int) ceil(now()->diffInMinutes($payment->expires_at)) }} min</strong></dd>
                </dl>
            </div>
            <p>We must receive <strong>exactly {{ $payment->amountText() }} USDT</strong>. If your exchange takes a withdrawal fee, add the fee on top.</p>
            <p class="muted small">1 USD = {{ \App\Support\Money::inr($payment->rate_minor) }}, fixed for this payment.{{ $payment->order_id ? ' GST is included.' : '' }}</p>

            @if ($payment->sent_at)
                <div class="usdt-wait" role="status"><strong>Waiting for the network to confirm your payment…</strong><br>This page updates itself. You can also close it: the payment is credited anyway.</div>
                <p class="muted" data-usdt-help data-sent="{{ $payment->sent_at->getTimestamp() }}" @if ($payment->sent_at->gt(now()->subMinutes(5))) hidden @endif>
                    Taking long? <a href="{{ route('dashboard.tickets.create') }}">Open a support ticket</a>@if ($chat) or <a href="{{ route('chat.sales', ['about' => 'USDT payment '.$payment->number()]) }}" target="_blank" rel="noopener nofollow">message us on WhatsApp</a>@endif. Mention {{ $payment->number() }}.
                </p>
            @endif
            @if (! $payment->sent_at || ! $payment->client_tx)
                <form method="POST" action="{{ route('dashboard.usdt.sent', $payment) }}" class="form-grid" data-loading-form>@csrf
                    <label class="span-2">Transaction ID (optional)<input name="transaction_id" maxlength="66" autocomplete="off" value="{{ old('transaction_id') }}"></label>
                    <div class="span-2"><button class="button-primary" type="submit">{{ $payment->sent_at ? 'Save transaction ID' : 'I have sent the payment' }}</button></div>
                </form>
            @endif
        </div>
    @endif

    <script>
        (() => {
            const page = document.querySelector('[data-usdt-page]');
            if (!page) return;
            const left = page.querySelector('[data-usdt-left]');
            const help = page.querySelector('[data-usdt-help]');
            const skew = page.dataset.now ? Number(page.dataset.now) - Date.now() / 1000 : 0;
            if (left) {
                const tick = () => {
                    const now = Date.now() / 1000 + skew;
                    const s = Math.max(0, Math.round(Number(page.dataset.expires) - now));
                    left.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
                    if (help && now - Number(help.dataset.sent) > 300) help.hidden = false;
                    if (s === 0) { clearInterval(timer); location.reload(); }
                };
                const timer = setInterval(tick, 1000);
                tick();
            }
            const ask = async () => {
                try {
                    const r = await fetch(page.dataset.statusUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (r.ok && (await r.json()).status === 'credited') return location.reload();
                } catch (e) { /* offline: ask again */ }
                setTimeout(ask, 15000);
            };
            setTimeout(ask, 5000);
        })();
    </script>
@endsection
