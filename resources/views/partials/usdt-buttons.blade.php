{{-- $order: pay this order; without it: the amount field of the wallet form. Shown only when USDT is on. --}}
@php $usdtNetworks = app(\App\Services\Usdt\UsdtService::class)->networks(); @endphp
@if ($usdtNetworks)
    <form method="POST" action="{{ route('dashboard.usdt.store') }}" class="form-grid" style="margin-top:14px" data-loading-form>@csrf
        @isset($order)
            <input type="hidden" name="order" value="{{ $order->id }}">
        @else
            <label>Amount (₹)<input type="number" name="amount" min="1" max="1000000" step="0.01" required value="{{ old('amount') }}"></label>
        @endisset
        <label>USDT network<select name="network">@foreach ($usdtNetworks as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
        <div class="span-2"><button class="button-primary" type="submit">{{ isset($order) ? 'Pay '.\App\Support\Money::inr($order->payableMinor()).' with USDT' : 'Add funds with USDT' }}</button></div>
    </form>
@endif
