<?php

namespace App\Http\Controllers;

use App\Models\McpConnection;
use App\Models\McpRequestLog;
use App\Services\Mcp\McpConnectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard → AI connectors. The customer connects Claude / ChatGPT / Cline / Claude Code to THEIR OWN account over
 * MCP. The token is shown once (flashed for the next page only) and stored as a hash. Only the signed-in customer's
 * own connections are touched; changes other than revoke/rotate are made by revoking and creating a new connection.
 */
class CustomerMcpController extends Controller
{
    public function __construct(private McpConnectionService $connections) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $connections = McpConnection::where('user_id', $user->id)->orderByRaw("status = 'revoked'")->latest('id')->get();

        return view('dashboard.ai-connectors', [
            'connections' => $connections,
            'logs' => McpRequestLog::where('user_id', $user->id)->with('connection:id,name')->latest('id')->limit(30)->get(),
            'scopes' => config('mcp.scopes'),
            'defaultScopes' => config('mcp.default_scopes'),
            'clients' => McpConnection::CLIENTS,
            'enabled' => McpController::enabled(),
            'endpoints' => McpConnectionService::endpoints(),
            'newToken' => $this->freshToken($request, $connections),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(McpConnectionService::rules(false));
        [$connection, $plain] = $this->connections->create($request->user(), $data, $request->user());

        return redirect()->route('dashboard.mcp')
            ->with('mcp_token', ['id' => $connection->id, 'token' => $plain])
            ->with('success', 'Connector "'.$connection->name.'" created. Copy the token now — it will not be shown again.');
    }

    public function rotate(Request $request, McpConnection $connection): RedirectResponse
    {
        $this->own($request, $connection);
        $plain = $this->connections->rotate($connection, $request->user());

        return redirect()->route('dashboard.mcp')
            ->with('mcp_token', ['id' => $connection->id, 'token' => $plain])
            ->with('success', 'New token created for "'.$connection->name.'". The old token stopped working. Update it in your AI app.');
    }

    public function revoke(Request $request, McpConnection $connection): RedirectResponse
    {
        $this->own($request, $connection);
        $this->connections->revoke($connection, $request->user(), 'Revoked by the customer.');

        return redirect()->route('dashboard.mcp')->with('success', 'Connector "'.$connection->name.'" revoked. The AI app can no longer reach your account with it.');
    }

    private function own(Request $request, McpConnection $connection): void
    {
        abort_unless($connection->user_id === $request->user()->id, 404);
    }

    /** The plain token flashed by store/rotate, only if it belongs to one of this customer's connections. */
    private function freshToken(Request $request, $connections): ?array
    {
        $flash = $request->session()->get('mcp_token');
        if (! is_array($flash) || ! isset($flash['id'], $flash['token'])) {
            return null;
        }
        $connection = $connections->firstWhere('id', (int) $flash['id']);
        if ($connection === null || ! hash_equals($connection->token_hash, McpConnection::hashToken((string) $flash['token']))) {
            return null;
        }

        return ['connection' => $connection, 'token' => $flash['token'], 'endpoints' => McpConnectionService::endpoints($flash['token'])];
    }
}
