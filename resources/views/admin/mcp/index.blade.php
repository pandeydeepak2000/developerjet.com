@extends('layouts.admin')

@section('title', 'AI connectors')
@section('heading', 'AI connectors (MCP)')

@section('content')
    @php $canEdit = auth()->user()->hasPermission('ai_connectors.edit'); @endphp

    @include('admin.mcp._token', ['newToken' => $newToken])

    <div class="admin-kpis">
        <a class="admin-kpi" href="{{ route('admin.mcp.index', ['status' => 'active']) }}"><span>Active connectors</span><strong>{{ $stats['active'] }}</strong></a>
        <div class="admin-kpi"><span>Customers using MCP</span><strong>{{ $stats['customers'] }}</strong></div>
        <div class="admin-kpi"><span>Requests (24 h)</span><strong>{{ $stats['requests_24h'] }}</strong></div>
        <a class="admin-kpi" href="{{ route('admin.mcp.index', ['log_status' => 'error']) }}#mcp-logs"><span>Refused / failed (24 h)</span><strong>{{ $stats['problems_24h'] }}</strong></a>
    </div>

    <section class="admin-card">
        <h2>MCP server</h2>
        <p>Endpoint: <code>{{ $endpoint }}</code> · Status: @if ($enabled)<span class="badge badge-good">On</span>@else<span class="badge badge-bad">Off</span>@endif</p>
        <p class="muted small">Customers connect Claude, ChatGPT, Cline or Claude Code to their own account. Every connection only sees its customer's data; passwords, AI keys and private staff notes are never returned. Read-only unless the customer grants "Support tickets (open &amp; reply)".</p>
        @if ($canEdit)
            <form method="POST" action="{{ route('admin.mcp.toggle') }}" onsubmit="return confirm('{{ $enabled ? 'Switch the MCP server OFF? Every AI connector will be refused.' : 'Switch the MCP server ON?' }}')">@csrf
                <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                <button class="admin-btn {{ $enabled ? 'admin-btn-quiet' : '' }}" type="submit">{{ $enabled ? 'Switch off' : 'Switch on' }}</button>
            </form>
        @endif
    </section>

    <section class="admin-card">
        <h2>Connections</h2>
        <form class="admin-filters" method="GET" action="{{ route('admin.mcp.index') }}">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Customer email, name or token start (djmcp_…)" aria-label="Search connections">
            <select name="status" aria-label="Status">
                <option value="">Status: all</option>
                @foreach ([...\App\Models\McpConnection::STATUSES, 'expired'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach
            </select>
            <button class="admin-btn admin-btn-quiet" type="submit">Filter</button>
        </form>
        @if ($connections->isEmpty())
            <p class="muted">No AI connectors match.</p>
        @else
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Connector</th><th>Customer</th><th>App</th><th>Permissions</th><th>Status</th><th>Last used</th><th>Requests</th></tr></thead>
                <tbody>@foreach ($connections as $c)
                    <tr>
                        <td data-label="Connector"><a href="{{ route('admin.mcp.show', $c) }}">{{ $c->name }}</a><br><code class="small">{{ $c->maskedToken() }}</code></td>
                        <td data-label="Customer">@if ($c->user)<a href="{{ route('admin.users.show', $c->user) }}">{{ $c->user->email }}</a>@else — @endif</td>
                        <td data-label="App">{{ $c->clientLabel() }}</td>
                        <td data-label="Permissions"><span class="small">{{ implode(', ', $c->scopes ?? []) }}</span></td>
                        <td data-label="Status"><x-status-badge :status="$c->effectiveStatus()" /></td>
                        <td data-label="Last used">{{ $c->last_used_at?->diffForHumans() ?? 'Never' }}@if ($c->last_client)<br><span class="muted small">{{ $c->last_client }}</span>@endif</td>
                        <td data-label="Requests">{{ number_format($c->request_count) }}</td>
                    </tr>@endforeach</tbody>
            </table></div>
            {{ $connections->links() }}
        @endif
    </section>

    @if ($canEdit)
        <section class="admin-card">
            <h2>Create a connector for a customer</h2>
            <p class="muted small">Customers can create their own under Dashboard → AI connectors. Use this only when a customer asks for help. The token is shown once; send it to the customer over a secure channel.</p>
            <form method="POST" action="{{ route('admin.mcp.store') }}" class="admin-form admin-form-grid" data-loading-form>@csrf
                <label>Customer email<input type="email" name="customer_email" value="{{ old('customer_email') }}" required maxlength="150"></label>
                <label>Name<input name="name" value="{{ old('name') }}" required maxlength="80" placeholder="e.g. Claude for Rahul"></label>
                <label>AI app<select name="client">@foreach ($clients as $k => $l)<option value="{{ $k }}" @selected(old('client') === $k)>{{ $l }}</option>@endforeach</select></label>
                <label>Expires<select name="expires_in_days">@foreach ([0 => 'Never', 7 => '7 days', 30 => '30 days', 90 => '90 days', 180 => '180 days', 365 => '1 year'] as $d => $l)<option value="{{ $d }}">{{ $l }}</option>@endforeach</select></label>
                <label>Requests per minute<input type="number" name="rate_limit_per_minute" min="1" max="{{ config('mcp.max_rate_limit') }}" value="{{ old('rate_limit_per_minute', config('mcp.default_rate_limit')) }}"></label>
                <label>IP allowlist <small class="muted">(optional, comma separated, CIDR ok)</small><input name="ip_allowlist" value="{{ old('ip_allowlist') }}" maxlength="2000"></label>
                <fieldset class="span-2"><legend>Permissions</legend>
                    @foreach ($scopes as $key => $scope)
                        <label class="admin-check"><input type="checkbox" name="scopes[]" value="{{ $key }}" @checked(in_array($key, old('scopes', $defaultScopes), true))> {{ $scope['label'] }}@if ($scope['write']) <span class="badge badge-warn">write</span>@endif</label>
                    @endforeach
                </fieldset>
                <input type="hidden" name="allow_url_token" value="0">
                <label class="admin-check span-2"><input type="checkbox" name="allow_url_token" value="1" checked> Allow token in the URL (needed for claude.ai and ChatGPT)</label>
                @foreach (['customer_email', 'name', 'scopes', 'ip_allowlist'] as $f)@error($f)<p class="field-error span-2">{{ $message }}</p>@enderror @endforeach
                <div class="span-2"><button class="admin-btn" type="submit">Create connector</button></div>
            </form>
        </section>
    @endif

    <section class="admin-card" id="mcp-logs">
        <h2>Request log</h2>
        <p class="muted small">Tokens and message text are never logged; long arguments are stored as their length only. Kept {{ config('mcp.log_retention_days') }} days.</p>
        <form class="admin-filters" method="GET" action="{{ route('admin.mcp.index') }}#mcp-logs">
            <select name="log_status" aria-label="Result">
                <option value="">Result: all</option>
                @foreach (\App\Models\McpRequestLog::STATUSES as $s)<option value="{{ $s }}" @selected(request('log_status') === $s)>{{ \Illuminate\Support\Str::headline($s) }}</option>@endforeach
            </select>
            <button class="admin-btn admin-btn-quiet" type="submit">Filter</button>
        </form>
        @include('admin.mcp._logs', ['logs' => $logs, 'showConnection' => true])
    </section>
@endsection
