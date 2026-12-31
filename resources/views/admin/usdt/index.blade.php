@extends('layouts.admin')

@section('title', 'USDT payments')
@section('heading', 'USDT payments')

@section('content')
    @php $canApprove = auth()->user()->hasPermission('payments.approve'); @endphp
    <div class="admin-note admin-note-info"><strong>{{ $on ? 'On: '.implode(', ', $on) : 'Off' }}.</strong>
        Exact payments are credited automatically. Anything else waits below.
        @if (auth()->user()->isSuper()) <a href="{{ \App\Http\Controllers\Admin\SettingsController::sectionUrl('usdt') }}">Settings</a>@endif
        @foreach ($scans as $s)<br><small>{{ config("usdt.networks.{$s->network}.label") }}: last read {{ $s->last_ok_at?->diffForHumans() ?? 'never' }}{{ $s->last_error ? ' · problem: '.$s->last_error : '' }}</small>@endforeach
    </div>

    <section class="admin-card"><h2>Needs a decision</h2>
        <p class="muted small">Approve credits what really arrived, at the request's own rate. A transaction ID typed by a client proves nothing: check that the sender is really this client.</p>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Received</th><th>Network</th><th>USDT</th><th>Transaction</th><th>Why</th><th>Action</th></tr></thead><tbody>
            @forelse ($review as $t)
                <tr><td data-label="Received">{{ $t->block_time?->format('d M Y H:i') }}</td><td data-label="Network">{{ strtoupper($t->network) }}</td><td data-label="USDT"><strong>{{ $t->amountText() }}</strong></td>
                    <td data-label="Transaction"><a href="{{ $t->explorerUrl() }}" target="_blank" rel="noopener noreferrer" style="overflow-wrap:anywhere">{{ $t->tx_hash }}</a></td>
                    <td data-label="Why">{{ $t->note }}</td>
                    <td data-label="Action">
                        @if ($canApprove)
                            <form method="POST" action="{{ route('admin.usdt.approve', $t) }}" class="admin-inline-form" data-loading-form>@csrf
                                <select name="request_id" required aria-label="Request"><option value="">Choose the request</option>
                                    @foreach ($choices[$t->network] ?? [] as $c)<option value="{{ $c->id }}" @selected($c->id === $t->usdt_request_id || ($c->client_tx && $c->client_tx === $t->tx_hash))>{{ $c->number() }} · {{ $c->user?->email }} · {{ $c->amountText() }} USDT · {{ $c->status }}</option>@endforeach
                                </select><button class="admin-btn" type="submit">Approve</button></form>
                            <form method="POST" action="{{ route('admin.usdt.reject', $t) }}" class="admin-inline-form">@csrf<input name="reason" required minlength="5" maxlength="250" placeholder="Reason" aria-label="Reason"><button class="admin-btn admin-btn-quiet" type="submit">Reject</button></form>
                        @else — @endif
                    </td></tr>
            @empty<tr><td colspan="6" class="muted">Nothing is waiting.</td></tr>@endforelse
        </tbody></table></div>
        {{ $review->links() }}
    </section>

    <section class="admin-card"><h2>Requests</h2>
        <form method="GET" class="admin-inline-form"><input type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Email, U-number or transaction ID" aria-label="Search"><button class="admin-btn admin-btn-quiet" type="submit">Search</button></form>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>#</th><th>Client</th><th>For</th><th>Network</th><th>Expected</th><th>Received</th><th>Status</th><th>Transaction ID</th></tr></thead><tbody>
            @forelse ($requests as $r)
                <tr><td data-label="#">{{ $r->number() }}<br><small class="muted">{{ $r->created_at->format('d M Y H:i') }}</small></td><td data-label="Client">{{ $r->user?->email }}</td>
                    <td data-label="For">{{ $r->order?->number ?? 'Wallet' }} · {{ \App\Support\Money::inr($r->amount_minor) }}</td><td data-label="Network">{{ strtoupper($r->network) }}</td>
                    <td data-label="Expected">{{ $r->amountText() }}</td>
                    <td data-label="Received">@forelse ($r->transfers as $t){{ $t->amountText() }}@if ($t->credited_minor) ({{ \App\Support\Money::inr($t->credited_minor) }} to {{ $r->credited_to }})@endif<br>@empty — @endforelse</td>
                    <td data-label="Status"><x-status-badge :status="$r->status" /></td>
                    <td data-label="Transaction ID" style="overflow-wrap:anywhere">@forelse ($r->transfers as $t)<a href="{{ $t->explorerUrl() }}" target="_blank" rel="noopener noreferrer">{{ $t->tx_hash }}</a><br>@empty{{ $r->client_tx ? 'Client says: '.$r->client_tx : '—' }}@endforelse</td></tr>
            @empty<tr><td colspan="8" class="muted">No requests.</td></tr>@endforelse
        </tbody></table></div>
        {{ $requests->links() }}
    </section>
@endsection
