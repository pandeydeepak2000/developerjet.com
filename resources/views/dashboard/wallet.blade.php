@extends('layouts.dashboard')

@section('title', 'Wallet')
@section('heading', 'Wallet')
@section('subheading', 'Your DeveloperJet wallet balance and transactions.')

@section('dash')
    @php $chat = \App\Support\SalesChat::enabled(); @endphp
    <div class="stat-grid">
        <x-stat-card label="Balance" :value="\App\Support\Money::inr($wallet->balance_minor)" note="Orders paid from the wallet carry no GST." />
    </div>

    <div class="panel sales-card" id="add-funds">
        <h2>Add funds</h2>
        <p class="muted">Enter an amount, then message our Sales team on WhatsApp to pay by UPI or bank transfer. We add the money to your wallet as soon as it arrives and send you a wallet invoice.</p>
        <form method="POST" action="{{ route('dashboard.wallet.topup') }}" class="form-grid" data-loading-form>
            @csrf
            <label>Amount (₹)<input type="number" name="amount" min="1" max="1000000" step="0.01" required value="{{ old('amount', is_string(request('amount')) && ctype_digit(request('amount')) && (int) request('amount') <= 1000000 ? (int) request('amount') : '') }}"></label>
            <div class="span-2"><button class="button-primary" type="submit">Continue</button></div>
        </form>
        @include('partials.usdt-buttons')
        @unless ($chat)<p class="muted small">Our team will contact you with the payment details. You can also <a href="{{ route('dashboard.tickets.create') }}">open a support ticket</a>.</p>@endunless
    </div>

    @if ($topups->isNotEmpty())
        <div class="panel"><h2>Your requests</h2>
            <div class="table-scroll"><table class="data-table">
                <thead><tr><th>Date</th><th>Amount</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>@foreach ($topups as $t)<tr>
                    <td>{{ $t->created_at->format('d M Y') }}</td><td>{{ \App\Support\Money::inr($t->credited_minor ?? $t->amount_minor) }}</td><td><x-status-badge :status="$t->status" /></td>
                    <td class="table-actions">@if ($t->status === 'pending' && $chat)<a class="button-primary button-sm" href="{{ route('chat.sales', ['topup' => $t->id]) }}" target="_blank" rel="noopener nofollow">Pay on WhatsApp</a>@elseif ($t->status === 'rejected' && $t->review_note)<small class="muted">{{ $t->review_note }}</small>@endif</td>
                </tr>@endforeach</tbody>
            </table></div>
        </div>
    @endif

    <div class="panel"><h2>History</h2>
        @if ($transactions === null || ($transactions->isEmpty() && $q === ''))
            <x-empty-state title="No transactions" text="Money added to and paid from your wallet will be listed here." />
        @else
            <form method="GET" class="services-search" role="search">
                <input type="search" name="q" value="{{ $q }}" maxlength="160" placeholder="Search text, transaction ID, amount or date (2026-12-30)" aria-label="Search wallet history">
                <button class="button-primary button-sm" type="submit">Search</button>
                @if ($q !== '')<a href="{{ route('dashboard.wallet') }}">Clear</a>@endif
            </form>
            @if ($transactions->isEmpty())<p class="muted">Nothing found for “{{ $q }}”.</p>@else
            <div class="data-table-wrap"><table class="data-table">
                <thead><tr><th scope="col">Date</th><th scope="col">Description</th><th scope="col">Amount</th><th scope="col">Balance</th><th scope="col">Transaction ID</th></tr></thead>
                <tbody>
                @foreach ($transactions as $tx)
                    <tr><td>{{ $tx->created_at->format('d M Y, H:i') }}</td><td>{{ $tx->description }}</td><td>{{ $tx->type === 'debit' ? '−' : '+' }}{{ \App\Support\Money::inr($tx->amount_minor) }}</td><td>{{ \App\Support\Money::inr($tx->balance_after_minor) }}</td>
                        <td><code style="overflow-wrap:anywhere">{{ $tx->displayId() }}</code> <button type="button" class="link-btn" data-copy-text="{{ $tx->displayId() }}" aria-label="Copy transaction ID">Copy</button></td></tr>
                @endforeach
                </tbody>
            </table></div>
            {{ $transactions->links() }}
            @endif
        @endif
    </div>
@endsection
