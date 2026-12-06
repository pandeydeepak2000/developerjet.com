@extends('layouts.admin')

@section('title', $c->name)
@section('heading', 'AI connector: '.$c->name)

@section('actions')
    <a class="admin-btn admin-btn-quiet" href="{{ route('admin.mcp.index') }}">← All AI connectors</a>
@endsection

@section('content')
    @php $canEdit = auth()->user()->hasPermission('ai_connectors.edit'); $state = $c->effectiveStatus(); @endphp

    @include('admin.mcp._token', ['newToken' => $newToken])

    <section class="admin-card">
        <div class="admin-chips"><x-status-badge :status="$state" /> <span class="badge badge-neutral">{{ $c->clientLabel() }}</span>@if ($c->allow_url_token)<span class="badge badge-warn">Token in URL allowed</span>@endif</div>
        <dl class="admin-dl">
            <dt>Customer</dt><dd>@if ($c->user)<a href="{{ route('admin.users.show', $c->user) }}">{{ $c->user->name }} ({{ $c->user->email }})</a>@else — @endif</dd>
            <dt>Token</dt><dd><code>{{ $c->maskedToken() }}</code></dd>
            <dt>Permissions</dt><dd>{{ implode(', ', $c->scopeLabels()) }}</dd>
            <dt>Rate limit</dt><dd>{{ $c->rate_limit_per_minute }} requests / minute · {{ config('mcp.write_limit_per_hour') }} ticket writes / hour</dd>
            <dt>IP allowlist</dt><dd>{{ $c->ip_allowlist ? implode(', ', $c->ip_allowlist) : 'Any IP' }}</dd>
            <dt>Expires</dt><dd>{{ $c->expires_at?->format('d M Y H:i') ?? 'Never' }}</dd>
            <dt>Created</dt><dd>{{ $c->created_at->format('d M Y H:i') }}@if ($c->creator) by {{ $c->creator->email }}@endif</dd>
            <dt>Last used</dt><dd>{{ $c->last_used_at?->format('d M Y H:i') ?? 'Never' }}@if ($c->last_used_ip) from {{ $c->last_used_ip }}@endif @if ($c->last_client)· {{ $c->last_client }}@endif · {{ number_format($c->request_count) }} requests</dd>
            @if ($c->status_reason)<dt>Reason</dt><dd>{{ $c->status_reason }}</dd>@endif
            @if ($c->revoked_at)<dt>Revoked</dt><dd>{{ $c->revoked_at->format('d M Y H:i') }}@if ($c->revoker) by {{ $c->revoker->email }}@endif</dd>@endif
        </dl>
    </section>

    @if ($canEdit && $c->status !== 'revoked')
        <section class="admin-card">
            <h2>Actions</h2>
            <div class="admin-row-actions">
                @if ($c->status === 'active')
                    <form method="POST" action="{{ route('admin.mcp.status', $c) }}" class="admin-inline-form">@csrf
                        <input type="hidden" name="status" value="suspended"><input name="reason" required maxlength="255" placeholder="Reason for suspending">
                        <button class="admin-btn admin-btn-quiet" type="submit">Suspend</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.mcp.status', $c) }}">@csrf<input type="hidden" name="status" value="active"><button class="admin-btn" type="submit">Reactivate</button></form>
                @endif
                <form method="POST" action="{{ route('admin.mcp.rotate', $c) }}" onsubmit="return confirm('Create a new token? The customer\'s current token stops working immediately.')">@csrf<button class="admin-btn admin-btn-quiet" type="submit">New token</button></form>
                <form method="POST" action="{{ route('admin.mcp.revoke', $c) }}" class="admin-inline-form" onsubmit="return confirm('Revoke this connector permanently?')">@csrf
                    <input name="reason" required minlength="3" maxlength="255" placeholder="Reason for revoking">
                    <button class="admin-link-danger" type="submit">Revoke</button>
                </form>
            </div>
        </section>

        <section class="admin-card">
            <h2>Edit</h2>
            <form method="POST" action="{{ route('admin.mcp.update', $c) }}" class="admin-form admin-form-grid" data-loading-form>@csrf @method('PUT')
                <label>Name<input name="name" value="{{ old('name', $c->name) }}" required maxlength="80"></label>
                <label>AI app<select name="client">@foreach ($clients as $k => $l)<option value="{{ $k }}" @selected(old('client', $c->client) === $k)>{{ $l }}</option>@endforeach</select></label>
                <label>Requests per minute<input type="number" name="rate_limit_per_minute" min="1" max="{{ config('mcp.max_rate_limit') }}" value="{{ old('rate_limit_per_minute', $c->rate_limit_per_minute) }}"></label>
                <label>IP allowlist <small class="muted">(empty = any IP)</small><input name="ip_allowlist" value="{{ old('ip_allowlist', implode(', ', $c->ip_allowlist ?? [])) }}" maxlength="2000"></label>
                <label>Expiry<select name="expires_in_days"><option value="">Keep current</option>@foreach ([0 => 'Never', 7 => '7 days from now', 30 => '30 days from now', 90 => '90 days from now', 180 => '180 days from now', 365 => '1 year from now'] as $d => $l)<option value="{{ $d }}">{{ $l }}</option>@endforeach</select></label>
                <fieldset class="span-2"><legend>Permissions</legend>
                    @foreach ($scopes as $key => $scope)
                        <label class="admin-check"><input type="checkbox" name="scopes[]" value="{{ $key }}" @checked(in_array($key, old('scopes', $c->scopes ?? []), true))> {{ $scope['label'] }}@if ($scope['write']) <span class="badge badge-warn">write</span>@endif</label>
                    @endforeach
                </fieldset>
                <input type="hidden" name="allow_url_token" value="0">
                <label class="admin-check span-2"><input type="checkbox" name="allow_url_token" value="1" @checked(old('allow_url_token', $c->allow_url_token ? '1' : '0') === '1')> Allow token in the URL</label>
                @foreach (['name', 'scopes', 'ip_allowlist', 'rate_limit_per_minute'] as $f)@error($f)<p class="field-error span-2">{{ $message }}</p>@enderror @endforeach
                <div class="span-2"><button class="admin-btn" type="submit">Save changes</button></div>
            </form>
        </section>
    @endif

    <section class="admin-card">
        <h2>Request log</h2>
        @include('admin.mcp._logs', ['logs' => $logs, 'showConnection' => false])
    </section>
@endsection
