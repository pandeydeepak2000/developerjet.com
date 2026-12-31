@extends('layouts.admin')

@section('title', 'Wallet')
@section('heading', 'Wallet')

@section('content')
    @php $u = auth()->user(); @endphp
    @if ($u->hasPermission('wallet.approve'))
    <section class="admin-card"><h2>Add funds</h2>
        <p class="muted small">Pehle bank/UPI statement mein paisa check karein. Ek transaction ID sirf ek baar use ho sakti hai. Client ko GST ke bina wallet invoice (W-…) apne aap jaata hai.</p>
        <form method="POST" action="{{ route('admin.wallet.add-funds') }}" class="admin-form admin-form-grid" data-loading-form>@csrf
            <div class="dj-picker" data-customer-picker data-url="{{ route('admin.wallet.customers') }}">
                <label for="funds-customer">Customer</label>
                <div class="dj-picker-field">
                    <input id="funds-customer" type="text" name="email" value="{{ old('email') }}" required autocomplete="off" maxlength="150" placeholder="Name, email or phone" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="funds-customer-list">
                    <ul id="funds-customer-list" class="dj-picker-list" role="listbox" hidden></ul>
                </div>
                <p class="dj-picker-hint muted small" data-picker-hint aria-live="polite">Naam, email ya phone ke 2+ akshar type karein, phir list se customer chunein.</p>
            </div>
            <label>Amount received (₹)<input type="number" name="amount" step="0.01" min="1" max="1000000" required value="{{ old('amount') }}"></label>
            <label>Method<select name="method">@foreach (\App\Models\PaymentReference::METHODS as $k => $l)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $l }}</option>@endforeach</select></label>
            <label>Transaction ID / UTR<input name="transaction_id" required minlength="4" maxlength="120" value="{{ old('transaction_id') }}"></label>
            <div class="span-2"><button class="admin-btn" type="submit">Add funds</button></div>
        </form>
    </section>
    @endif

    <section class="admin-card"><h2>Requests from clients</h2>
        <p class="muted small">Add the amount that really arrived, with its transaction ID.</p>
        @if ($topups->isEmpty())<p class="muted">No top-up requests.</p>@else
        <div class="admin-table-wrap"><table class="admin-table">
            <thead><tr><th>#</th><th>Customer</th><th>Asked for</th><th>Transaction ID</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>@foreach ($topups as $t)
                <tr>
                    <td data-label="#">{{ $t->id }}</td><td data-label="Customer">{{ $t->user->email }}</td><td data-label="Amount">{{ \App\Support\Money::inr($t->amount_minor) }}</td>
                    <td data-label="Transaction ID">{{ $t->transaction_id ?? $t->payment_reference ?? '—' }}</td><td data-label="Status"><x-status-badge :status="$t->status" /></td>
                    <td class="admin-row-actions">
                        @if ($t->status === 'pending' && $u->hasPermission('wallet.approve'))
                            <form method="POST" action="{{ route('admin.wallet.approve', $t) }}" class="admin-inline-form" data-loading-form>@csrf
                                <input type="number" name="amount" step="0.01" min="1" required value="{{ number_format($t->amount_minor / 100, 2, '.', '') }}" aria-label="Amount received">
                                <select name="method" aria-label="Method">@foreach (\App\Models\PaymentReference::METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                                <input name="transaction_id" placeholder="Transaction ID / UTR" required minlength="4" maxlength="120" aria-label="Transaction ID">
                                <button class="admin-btn" type="submit">Add funds</button></form>
                            <form method="POST" action="{{ route('admin.wallet.reject', $t) }}" class="admin-inline-form">@csrf<input name="review_note" placeholder="Reason" required maxlength="250"><button class="admin-link-danger" type="submit">Reject</button></form>
                        @endif
                    </td>
                </tr>@endforeach</tbody>
        </table></div>{{ $topups->links() }}@endif
    </section>

    @if ($u->hasPermission('wallet.create'))
    <section class="admin-card"><h2>Adjust a balance</h2>
        <p class="muted small">Sirf galti theek karne ke liye. Client ka naya paisa upar "Add funds" se add karein.</p>
        <form method="POST" action="{{ route('admin.wallet.adjust') }}" class="admin-form admin-form-grid" data-loading-form>@csrf
            <div class="dj-picker" data-customer-picker data-url="{{ route('admin.wallet.customers') }}">
                <label for="wallet-customer">Customer</label>
                <div class="dj-picker-field">
                    <input id="wallet-customer" type="text" name="email" value="{{ old('email') }}" required autocomplete="off" maxlength="150"
                           placeholder="e.g. rahul, rahul@gmail.com, 98765…" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="wallet-customer-list">
                    <ul id="wallet-customer-list" class="dj-picker-list" role="listbox" hidden></ul>
                </div>
                <p class="dj-picker-hint muted small" data-picker-hint aria-live="polite">Naam, email ya phone ke 2+ akshar type karein, phir list se customer chunein.</p>
            </div>
            <label>Type<select name="type"><option value="credit">Credit</option><option value="debit">Debit</option></select></label>
            <label>Amount (₹)<input type="number" name="amount" step="0.01" min="0.01" required></label>
            <label>Transaction ID / UTR *<input name="transaction_id" required minlength="3" maxlength="120" value="{{ old('transaction_id') }}" placeholder="UTR / Transaction ID"></label>
            <label>Reason (client ko history mein dikhega)<input name="reason" required minlength="5" maxlength="250" value="{{ old('reason') }}"></label>
            <div class="span-2"><button class="admin-btn" type="submit">Record adjustment</button></div>
        </form>
    </section>
    @endif

    <section class="admin-card"><h2>Customer wallets</h2>
        <form class="admin-filters" method="GET"><input type="search" name="q" value="{{ request('q') }}" placeholder="Customer email" aria-label="Search wallets"><button class="admin-btn admin-btn-quiet">Search</button></form>
        @if ($wallets->isEmpty())<p class="muted">No wallets yet.</p>@else
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Customer</th><th>Balance</th></tr></thead>
            <tbody>@foreach ($wallets as $w)<tr><td>{{ $w->user->email }}</td><td>{{ \App\Support\Money::inr($w->balance_minor) }}</td></tr>@endforeach</tbody></table></div>{{ $wallets->links() }}@endif
    </section>

    <section class="admin-card"><h2>Wallet history</h2>
        <p class="muted small">Transaction ID, customer email, text, amount ya date (2026-12-30) se search karein. Ye list kabhi edit ya delete nahi hoti.</p>
        <form class="admin-filters" method="GET"><input type="search" name="tx_q" value="{{ request('tx_q') }}" placeholder="Transaction ID / customer email" aria-label="Search wallet history"><button class="admin-btn admin-btn-quiet">Search</button></form>
        @if ($history->isEmpty())<p class="muted">No wallet transactions yet.</p>@else
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>Customer</th><th>Type</th><th>Amount</th><th>Balance after</th><th>Transaction ID</th><th>Description</th><th>By</th></tr></thead>
            <tbody>@foreach ($history as $h)<tr><td data-label="Date">{{ $h->created_at->format('d M Y H:i') }}</td><td data-label="Customer">{{ $h->wallet->user->email ?? '—' }}</td><td data-label="Type">{{ $h->type }} <small class="muted">{{ str_replace('_', ' ', $h->source) }}</small></td><td data-label="Amount">{{ \App\Support\Money::inr($h->amount_minor) }}</td><td data-label="Balance after">{{ \App\Support\Money::inr($h->balance_after_minor) }}</td><td data-label="Transaction ID">{{ $h->displayId() }}</td><td data-label="Reason">{{ $h->description ?? '—' }}</td><td data-label="Added by">{{ $h->actor ? $h->actor->name.' ('.$h->actor->email.')' : 'System' }}</td></tr>@endforeach</tbody></table></div>{{ $history->links() }}@endif
    </section>
@endsection
