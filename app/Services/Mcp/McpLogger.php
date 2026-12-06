<?php

namespace App\Services\Mcp;

use App\Models\McpConnection;
use App\Models\McpRequestLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes one row per MCP request. Arguments are sanitised (long text is replaced by its length, so ticket messages
 * and search phrases never end up in full in the log). A logging failure never breaks the MCP response.
 */
class McpLogger
{
    private const MAX_ARG_KEYS = 12;

    private const MAX_STRING = 80;

    public function record(Request $request, ?McpConnection $connection, string $status, int $httpStatus, ?string $method = null, ?string $tool = null, ?array $arguments = null, ?string $error = null, int $durationMs = 0, ?string $clientName = null): void
    {
        try {
            McpRequestLog::create([
                'mcp_connection_id' => $connection?->id,
                'user_id' => $connection?->user_id,
                'method' => $method !== null ? mb_substr($method, 0, 60) : null,
                'tool' => $tool !== null ? mb_substr($tool, 0, 60) : null,
                'status' => $status,
                'http_status' => $httpStatus,
                'error_message' => $error !== null ? mb_substr($error, 0, 255) : null,
                'arguments' => $arguments !== null ? self::sanitise($arguments) : null,
                'duration_ms' => max(0, $durationMs),
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
                'client_name' => $clientName !== null ? mb_substr($clientName, 0, 120) : ($connection?->last_client),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('MCP request log could not be written.', ['error' => $e::class]);
        }
    }

    /** Keep argument names and short values only; anything long becomes "[text, N chars]". */
    public static function sanitise(array $arguments): array
    {
        $out = [];
        foreach (array_slice($arguments, 0, self::MAX_ARG_KEYS, true) as $key => $value) {
            $key = mb_substr((string) $key, 0, 40);
            $out[$key] = match (true) {
                is_string($value) => mb_strlen($value) > self::MAX_STRING ? '[text, '.mb_strlen($value).' chars]' : $value,
                is_int($value), is_float($value), is_bool($value), $value === null => $value,
                is_array($value) => '[list, '.count($value).' items]',
                default => '['.get_debug_type($value).']',
            };
        }

        return $out;
    }
}
