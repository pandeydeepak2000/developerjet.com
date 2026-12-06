<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\McpController as Endpoint;
use App\Models\McpConnection;
use App\Models\McpRequestLog;
use App\Models\User;
use App\Services\Mcp\McpConnectionService;
use App\Support\Audit;
use App\Support\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin → Customers → AI connectors. Oversight of every customer's MCP connections: switch the server on/off, see
 * usage and failures, change limits / permissions, suspend, rotate and revoke. A plain token is only ever shown
 * once, right after staff create or rotate it (behind staff re-authentication).
 */
class McpController extends Controller
{
    public function __construct(private McpConnectionService $connections) {}

    public function index(Request $request): View
    {
        $this->can($request, 'view');
        $status = $request->query('status');
        $q = trim((string) $request->query('q'));

        $list = McpConnection::with('user:id,name,email')
            ->when(in_array($status, McpConnection::STATUSES, true), fn ($b) => $b->where('status', $status))
            ->when($status === 'expired', fn ($b) => $b->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<', now()))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('token_prefix', 'like', addcslashes($q, '%_\\').'%')
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('name', 'like', '%'.addcslashes($q, '%_\\').'%'))))
            ->latest('id')->paginate(25)->withQueryString();

        $logStatus = $request->query('log_status');
        $since = now()->subDay();

        return view('admin.mcp.index', [
            'connections' => $list,
            'logs' => McpRequestLog::with('connection:id,name', 'user:id,email')
                ->when(in_array($logStatus, McpRequestLog::STATUSES, true), fn ($b) => $b->where('status', $logStatus))
                ->latest('id')->paginate(30, ['*'], 'logs')->withQueryString(),
            'stats' => [
                'active' => McpConnection::where('status', 'active')->count(),
                'customers' => McpConnection::where('status', 'active')->distinct()->count('user_id'),
                'requests_24h' => McpRequestLog::where('created_at', '>=', $since)->count(),
                'problems_24h' => McpRequestLog::where('created_at', '>=', $since)->whereIn('status', ['error', 'denied', 'unauthorized', 'rate_limited', 'invalid'])->count(),
            ],
            'enabled' => Endpoint::enabled(),
            'endpoint' => route('mcp.endpoint'),
            'scopes' => config('mcp.scopes'),
            'defaultScopes' => config('mcp.default_scopes'),
            'clients' => McpConnection::CLIENTS,
            'newToken' => $this->freshToken($request),
        ]);
    }

    public function show(Request $request, McpConnection $connection): View
    {
        $this->can($request, 'view');
        $connection->load('user:id,name,email', 'creator:id,name,email', 'revoker:id,name,email');

        return view('admin.mcp.show', [
            'c' => $connection,
            'logs' => $connection->logs()->latest('id')->paginate(40),
            'scopes' => config('mcp.scopes'),
            'clients' => McpConnection::CLIENTS,
            'newToken' => $this->freshToken($request, $connection),
        ]);
    }

    public function toggle(Request $request): RedirectResponse
    {
        $this->can($request, 'edit');
        $on = $request->boolean('enabled');
        Setting::set('mcp.enabled', $on ? '1' : '0');
        Audit::log($on ? 'mcp.server_enabled' : 'mcp.server_disabled', null, [], $request->user()->id);

        return back()->with('success', $on ? 'MCP server switched on.' : 'MCP server switched off. Every AI connector is refused until it is switched on again.');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->can($request, 'edit');
        $data = $request->validate(McpConnectionService::rules(true) + ['customer_email' => ['required', 'email', 'max:150']]);
        $owner = User::where('email', $data['customer_email'])->where('role', User::ROLE_CUSTOMER)->first()
            ?? throw ValidationException::withMessages(['customer_email' => 'No customer account with that email.']);
        [$connection, $plain] = $this->connections->create($owner, $data, $request->user());

        return redirect()->route('admin.mcp.show', $connection)
            ->with('mcp_token', ['id' => $connection->id, 'token' => $plain])
            ->with('success', 'Connector created for '.$owner->email.'. Give the token to the customer securely — it is shown only once.');
    }

    public function update(Request $request, McpConnection $connection): RedirectResponse
    {
        $this->can($request, 'edit');
        abort_if($connection->status === 'revoked', 422, 'A revoked connection cannot be changed.');
        $data = $request->validate(McpConnectionService::rules(true));
        $this->connections->update($connection, $data, $request->user());

        return back()->with('success', 'Connector updated.');
    }

    public function status(Request $request, McpConnection $connection): RedirectResponse
    {
        $this->can($request, 'edit');
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended'])],
            'reason' => [Rule::requiredIf($request->input('status') === 'suspended'), 'nullable', 'string', 'max:255'],
        ]);
        $this->connections->setStatus($connection, $data['status'], $data['reason'] ?? null, $request->user());

        return back()->with('success', $data['status'] === 'suspended' ? 'Connector suspended.' : 'Connector reactivated.');
    }

    public function rotate(Request $request, McpConnection $connection): RedirectResponse
    {
        $this->can($request, 'edit');
        $plain = $this->connections->rotate($connection, $request->user());

        return redirect()->route('admin.mcp.show', $connection)
            ->with('mcp_token', ['id' => $connection->id, 'token' => $plain])
            ->with('success', 'New token created. The old one stopped working.');
    }

    public function revoke(Request $request, McpConnection $connection): RedirectResponse
    {
        $this->can($request, 'edit');
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $this->connections->revoke($connection, $request->user(), $data['reason']);

        return back()->with('success', 'Connector revoked.');
    }

    private function can(Request $request, string $action): void
    {
        abort_unless($request->user()->hasPermission('ai_connectors.'.$action), 403);
    }

    private function freshToken(Request $request, ?McpConnection $connection = null): ?array
    {
        $flash = $request->session()->get('mcp_token');
        if (! is_array($flash) || ! isset($flash['id'], $flash['token'])) {
            return null;
        }
        $connection ??= McpConnection::find((int) $flash['id']);
        if ($connection === null || $connection->id !== (int) $flash['id'] || ! hash_equals($connection->token_hash, McpConnection::hashToken((string) $flash['token']))) {
            return null;
        }

        return ['connection' => $connection, 'token' => $flash['token'], 'endpoints' => McpConnectionService::endpoints($flash['token'])];
    }
}
