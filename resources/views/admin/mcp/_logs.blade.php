@if ($logs->isEmpty())
    <p class="muted">No requests yet.</p>
@else
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>When</th>@if ($showConnection)<th>Connector / customer</th>@endif<th>Method / tool</th><th>Result</th><th>Arguments</th><th>App / IP</th><th>ms</th></tr></thead>
        <tbody>@foreach ($logs as $log)
            <tr>
                <td data-label="When">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                @if ($showConnection)
                    <td data-label="Connector">@if ($log->connection)<a href="{{ route('admin.mcp.show', $log->mcp_connection_id) }}">{{ $log->connection->name }}</a>@else <span class="muted">— (no valid token)</span>@endif
                        @if ($log->user)<br><span class="muted small">{{ $log->user->email }}</span>@endif</td>
                @endif
                <td data-label="Method">{{ $log->method ?? '—' }}@if ($log->tool)<br><code class="small">{{ $log->tool }}</code>@endif</td>
                <td data-label="Result"><span class="badge badge-{{ $log->tone() }}">{{ \Illuminate\Support\Str::headline($log->status) }}</span> <span class="muted small">{{ $log->http_status }}</span>
                    @if ($log->error_message)<br><span class="small">{{ \Illuminate\Support\Str::limit($log->error_message, 120) }}</span>@endif</td>
                <td data-label="Arguments">@if ($log->arguments)<code class="small">{{ \Illuminate\Support\Str::limit(json_encode($log->arguments, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 140) }}</code>@else — @endif</td>
                <td data-label="App / IP"><span class="small">{{ $log->client_name ?? '—' }}</span><br><span class="muted small">{{ $log->ip }}</span></td>
                <td data-label="ms">{{ $log->duration_ms }}</td>
            </tr>@endforeach</tbody>
    </table></div>
    {{ $logs->links() }}
@endif
