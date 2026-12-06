<?php

namespace App\Http\Controllers;

use App\Models\McpConnection;
use App\Models\User;
use App\Services\Mcp\McpLogger;
use App\Services\Mcp\McpProtocolException;
use App\Services\Mcp\McpServer;
use App\Support\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The MCP endpoint (Streamable HTTP, stateless, JSON responses). Claude, ChatGPT, Cline, Claude Code … connect with
 * either `Authorization: Bearer djmcp_…` on /mcp, or — for clients that only take a URL — /mcp/djmcp_… .
 * Registered outside the `web` group: no session, no cookies, no CSRF. Every check below runs before any tool does.
 */
class McpController extends Controller
{
    public function __construct(private McpLogger $logger) {}

    public function handle(Request $request, ?string $token = null): Response|JsonResponse
    {
        if (! self::enabled()) {
            return $this->refuse($request, null, 503, 'The DeveloperJet MCP server is turned off.', 'denied');
        }
        if (! $this->originAllowed($request->headers->get('Origin'))) {
            return $this->refuse($request, null, 403, 'Origin not allowed.', 'denied');
        }

        // --- authentication (failed attempts are throttled per IP)
        $ipKey = 'mcp-auth-fail|'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, (int) config('mcp.failed_auth_per_minute'))) {
            return $this->refuse($request, null, 429, 'Too many failed attempts. Try again in a minute.', 'rate_limited', ['Retry-After' => (string) RateLimiter::availableIn($ipKey)]);
        }
        $fromUrl = $token !== null;
        $plain = $fromUrl ? $token : $request->bearerToken();
        $connection = McpConnection::findByToken($plain);
        if ($connection === null || ($fromUrl && ! $connection->allow_url_token)) {
            RateLimiter::hit($ipKey, 60);

            return $this->refuse($request, null, 401, $plain ? 'Invalid token.' : 'Missing token. Send "Authorization: Bearer <token>".', 'unauthorized',
                ['WWW-Authenticate' => 'Bearer realm="DeveloperJet MCP"']);
        }
        if (! $connection->isUsable() || ! $this->ownerActive($connection->user)) {
            $why = match (true) {
                $connection->status === 'revoked' => 'This connection was revoked.',
                $connection->status === 'suspended' => 'This connection is suspended.',
                $connection->isExpired() => 'This connection has expired. Create a new one in DeveloperJet → AI connectors.',
                default => 'This account cannot use AI connectors right now.',
            };

            return $this->refuse($request, $connection, 403, $why, 'denied');
        }
        if (! $connection->ipAllowed($request->ip())) {
            return $this->refuse($request, $connection, 403, 'This IP address is not allowed for this connection.', 'denied');
        }

        // --- transport
        if ($request->isMethod('GET') || $request->isMethod('DELETE')) {
            // Stateless server: no server-initiated SSE stream and no sessions to end.
            return response('', 405, ['Allow' => 'POST']);
        }
        $limitKey = 'mcp-conn|'.$connection->id;
        if (RateLimiter::tooManyAttempts($limitKey, max(1, (int) $connection->rate_limit_per_minute))) {
            return $this->refuse($request, $connection, 429, 'Rate limit reached for this connection. Try again shortly.', 'rate_limited', ['Retry-After' => (string) RateLimiter::availableIn($limitKey)]);
        }
        RateLimiter::hit($limitKey, 60);

        if (strlen((string) $request->getContent()) > (int) config('mcp.max_body_kb') * 1024) {
            return $this->rpcError($request, $connection, 413, McpProtocolException::INVALID_REQUEST, 'Request body too large.');
        }
        $payload = json_decode((string) $request->getContent(), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->rpcError($request, $connection, 400, McpProtocolException::PARSE_ERROR, 'Parse error: the body must be JSON.');
        }

        $server = new McpServer($connection, $request, $this->logger);
        $body = $server->handle($payload);

        $connection->forceFill(array_filter([
            'last_used_at' => now(),
            'last_used_ip' => $request->ip(),
            'last_client' => $server->clientName(),
        ]))->save();
        $connection->increment('request_count');

        $headers = ['MCP-Protocol-Version' => (string) ($request->headers->get('MCP-Protocol-Version') ?: config('mcp.protocol_versions')[0]), 'Cache-Control' => 'no-store'];
        if ($body === null) {
            return response('', 202, $headers);
        }

        return response()->json($body, 200, $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Global switch (Admin → AI connectors). On by default. */
    public static function enabled(): bool
    {
        return Setting::bool('mcp.enabled', true);
    }

    private function ownerActive(?User $user): bool
    {
        return $user !== null && ! $user->isStaffAccount() && ($user->is_active ?? true) && $user->suspended_at === null;
    }

    private function originAllowed(?string $origin): bool
    {
        if ($origin === null || $origin === '' || $origin === 'null') {
            return true; // server-to-server clients (Claude, ChatGPT, Cline, Claude Code) send no Origin
        }
        $app = parse_url((string) config('app.url'));
        $own = isset($app['scheme'], $app['host']) ? $app['scheme'].'://'.$app['host'].(isset($app['port']) ? ':'.$app['port'] : '') : null;

        return in_array(rtrim($origin, '/'), array_filter([...config('mcp.allowed_origins'), $own]), true);
    }

    private function refuse(Request $request, ?McpConnection $connection, int $status, string $message, string $logStatus, array $headers = []): JsonResponse
    {
        $this->logger->record($request, $connection, $logStatus, $status, null, null, null, $message);

        return response()->json(McpServer::error(null, McpProtocolException::SERVER_REFUSED, $message), $status, $headers + ['Cache-Control' => 'no-store']);
    }

    private function rpcError(Request $request, McpConnection $connection, int $status, int $code, string $message): JsonResponse
    {
        $this->logger->record($request, $connection, 'invalid', $status, null, null, null, $message);

        return response()->json(McpServer::error(null, $code, $message), $status, ['Cache-Control' => 'no-store']);
    }
}
