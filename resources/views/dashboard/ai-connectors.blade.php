@extends('layouts.dashboard')

@section('title', 'AI connectors')
@section('heading', 'AI connectors')
@section('subheading', 'Connect Claude, ChatGPT, Cline or Claude Code to your DeveloperJet account (MCP).')

@section('dash')
    @unless ($enabled)
        <div class="flash-warning" role="status">AI connectors are switched off by DeveloperJet right now. Existing connectors will work again when they are switched back on.</div>
    @endunless

    @if ($newToken)
        <section class="dash-card dash-card--wide mcp-token-card" aria-live="polite">
            <div class="dash-card__head"><h2>Your new token for "{{ $newToken['connection']->name }}"</h2></div>
            <p><strong>Copy it now.</strong> For your security we only store a fingerprint of it, so it cannot be shown again. If you lose it, create a new token.</p>
            <div class="cred-rows">
                <div class="cred-row"><span>Token</span><code data-mcp-token>{{ $newToken['token'] }}</code><button type="button" class="link-btn" data-copy-text="{{ $newToken['token'] }}">Copy</button></div>
            </div>
            <h3 class="mcp-subhead">Set it up</h3>
            @include('partials.mcp-setup', [
                'bearer' => $newToken['endpoints']['bearer'], 'url' => $newToken['endpoints']['url'], 'token' => $newToken['token'],
                'allowUrl' => $newToken['connection']->allow_url_token, 'open' => $newToken['connection']->client,
            ])
        </section>
    @endif

    <div class="mcp-grid">
        <section class="dash-card mcp-grid__list">
            <div class="dash-card__head"><h2>Your connectors</h2></div>
            @forelse ($connections as $c)
                @php $state = $c->effectiveStatus(); @endphp
                <div class="key-row mcp-row @if ($state !== 'active') is-inactive @endif">
                    <span class="key-row__icon"><x-icon name="spark" :size="20" /></span>
                    <span class="key-row__body">
                        <strong>{{ $c->name }}</strong> <x-status-badge :status="$state" />
                        <small>{{ $c->clientLabel() }} · <code>{{ $c->maskedToken() }}</code> · created {{ $c->created_at->format('d M Y') }}@if ($c->expires_at) · {{ $c->isExpired() ? 'expired' : 'expires' }} {{ $c->expires_at->format('d M Y') }}@endif</small>
                        <small>Can see: {{ implode(', ', $c->scopeLabels()) }}</small>
                        <small>@if ($c->last_used_at)Last used {{ $c->last_used_at->diffForHumans() }}@if ($c->last_client) by {{ $c->last_client }}@endif · {{ number_format($c->request_count) }} requests @else Not used yet @endif</small>
                        @if ($c->status_reason && $state !== 'active')<small class="muted">{{ $c->status_reason }}</small>@endif
                    </span>
                    @if ($c->status !== 'revoked')
                        <span class="mcp-row__actions">
                            <form method="POST" action="{{ route('dashboard.mcp.rotate', $c) }}" onsubmit="return confirm('Create a new token for {{ e($c->name) }}? The current token stops working immediately.');">
                                @csrf<button class="dash-chip-link" type="submit">New token</button>
                            </form>
                            <form method="POST" action="{{ route('dashboard.mcp.revoke', $c) }}" onsubmit="return confirm('Revoke {{ e($c->name) }}? The AI app will lose access to your account.');">
                                @csrf<button class="dash-chip-link is-danger" type="submit">Revoke</button>
                            </form>
                        </span>
                    @endif
                </div>
            @empty
                <div class="dash-empty">
                    <span class="dash-empty__icon"><x-icon name="spark" :size="26" /></span>
                    <h3>No AI connectors yet</h3>
                    <p>Create one to ask Claude, ChatGPT or Cline things like "Which of my invoices are unpaid?" or "What is the status of my n8n service?".</p>
                </div>
            @endforelse
        </section>

        <section class="dash-card">
            <div class="dash-card__head"><h2>Create a connector</h2></div>
            <form method="POST" action="{{ route('dashboard.mcp.store') }}" class="key-form" autocomplete="off" data-loading-form>
                @csrf
                <label>Name
                    <input name="name" value="{{ old('name') }}" required maxlength="80" placeholder="e.g. Cline on my laptop">
                    @error('name')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label>AI app
                    <select name="client" required>
                        @foreach ($clients as $k => $l)<option value="{{ $k }}" @selected(old('client', 'claude') === $k)>{{ $l }}</option>@endforeach
                    </select>
                </label>
                <fieldset class="mcp-scopes">
                    <legend>What may the AI see / do?</legend>
                    @foreach ($scopes as $key => $scope)
                        <label class="mcp-scope">
                            <input type="checkbox" name="scopes[]" value="{{ $key }}" @checked(in_array($key, old('scopes', $defaultScopes), true))>
                            <span><strong>{{ $scope['label'] }}</strong>@if ($scope['write']) <span class="badge badge-warn">can make changes</span>@endif<small>{{ $scope['description'] }}</small></span>
                        </label>
                    @endforeach
                    @error('scopes')<span class="field-error">{{ $message }}</span>@enderror
                </fieldset>
                <label>Expires
                    <select name="expires_in_days">
                        @foreach ([0 => 'Never', 30 => 'In 30 days', 90 => 'In 90 days', 180 => 'In 180 days', 365 => 'In 1 year'] as $d => $l)
                            <option value="{{ $d }}" @selected((int) old('expires_in_days', 0) === $d)>{{ $l }}</option>
                        @endforeach
                    </select>
                </label>
                <input type="hidden" name="allow_url_token" value="0">
                <label class="mcp-scope">
                    <input type="checkbox" name="allow_url_token" value="1" @checked(old('allow_url_token', '1') === '1')>
                    <span><strong>Allow token in the URL</strong><small>Needed for claude.ai and ChatGPT, which only take a URL. Cline and Claude Code send it in a header instead.</small></span>
                </label>
                <button class="button-primary" type="submit">Create connector</button>
            </form>
            <p class="setup-note"><x-icon name="lock" :size="16" /> Read-only by default. Passwords, server logins and AI keys are never shared. You can revoke a connector at any time.</p>
        </section>

        <section class="dash-card">
            <div class="dash-card__head"><h2>How to connect</h2></div>
            <p class="muted small">After you create a connector you get the token and ready-to-paste settings. The address of the server is:</p>
            <div class="cred-rows"><div class="cred-row"><span>Endpoint</span><code>{{ $endpoints['bearer'] }}</code><button type="button" class="link-btn" data-copy-text="{{ $endpoints['bearer'] }}">Copy</button></div></div>
            @include('partials.mcp-setup', ['bearer' => $endpoints['bearer'], 'url' => $endpoints['url'], 'token' => 'YOUR_TOKEN', 'allowUrl' => true])
        </section>
    </div>

        <section class="dash-card mcp-activity">
            <div class="dash-card__head"><h2>Recent activity</h2></div>
            @if ($logs->isEmpty())
                <p class="muted">No requests yet.</p>
            @else
                <div class="data-table-wrap"><table class="data-table">
                    <thead><tr><th scope="col">When</th><th scope="col">Connector</th><th scope="col">Action</th><th scope="col">Result</th><th scope="col">App</th></tr></thead>
                    <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td class="mcp-nowrap">{{ $log->created_at?->format('d M, H:i') }}</td>
                            <td>{{ $log->connection?->name ?? '—' }}</td>
                            <td>{{ $log->tool ?? $log->method ?? '—' }}</td>
                            <td><span class="badge badge-{{ $log->tone() }}">{{ \Illuminate\Support\Str::headline($log->status) }}</span>@if ($log->error_message)<br><small class="muted">{{ \Illuminate\Support\Str::limit($log->error_message, 90) }}</small>@endif</td>
                            <td><small>{{ $log->client_name ?? '—' }}</small></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
@endsection
