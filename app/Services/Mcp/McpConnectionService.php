<?php

namespace App\Services\Mcp;

use App\Models\McpConnection;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Create / change / rotate / revoke MCP connections. Shared by the admin area and the customer dashboard so both
 * apply the same rules. The plain token is returned to the caller once and never stored or logged.
 */
class McpConnectionService
{
    /** Validation rules shared by the admin and customer forms. */
    public static function rules(bool $staff): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:80'],
            'client' => ['required', Rule::in(array_keys(McpConnection::CLIENTS))],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(array_keys(config('mcp.scopes')))],
            'allow_url_token' => ['nullable', 'boolean'],
            'expires_in_days' => ['nullable', 'integer', Rule::in([0, 7, 30, 90, 180, 365])],
        ];

        if ($staff) {
            $rules += [
                'rate_limit_per_minute' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('mcp.max_rate_limit')],
                'ip_allowlist' => ['nullable', 'string', 'max:2000'],
            ];
        }

        return $rules;
    }

    /** @return array{0: McpConnection, 1: string} the connection and its plain token (show once) */
    public function create(User $owner, array $data, User $actor): array
    {
        if ($owner->isStaffAccount()) {
            throw ValidationException::withMessages(['customer' => 'AI connectors can only be created for customer accounts.']);
        }
        $max = (int) config('mcp.max_connections_per_customer');
        if (McpConnection::where('user_id', $owner->id)->where('status', '!=', 'revoked')->count() >= $max) {
            throw ValidationException::withMessages(['name' => "This account already has {$max} active AI connectors. Revoke one first."]);
        }

        $plain = McpConnection::generateToken();
        $connection = DB::transaction(function () use ($owner, $data, $actor, $plain) {
            $connection = McpConnection::create([
                'user_id' => $owner->id,
                'name' => trim($data['name']),
                'client' => $data['client'],
                'token_hash' => McpConnection::hashToken($plain),
                'token_prefix' => mb_substr($plain, 0, 12),
                'scopes' => array_values(array_unique($data['scopes'])),
                'status' => 'active',
                'allow_url_token' => (bool) ($data['allow_url_token'] ?? false),
                'ip_allowlist' => self::parseIpList($data['ip_allowlist'] ?? null),
                'rate_limit_per_minute' => (int) ($data['rate_limit_per_minute'] ?? config('mcp.default_rate_limit')),
                'expires_at' => ! empty($data['expires_in_days']) ? now()->addDays((int) $data['expires_in_days']) : null,
                'created_by' => $actor->id,
            ]);
            Audit::log('mcp.connection_created', $connection, [
                'customer' => $owner->id, 'client' => $connection->client, 'scopes' => $connection->scopes, 'by_staff' => $actor->id !== $owner->id,
            ], $actor->id);

            return $connection;
        });

        return [$connection, $plain];
    }

    /** Staff edit: name, scopes, limits. Customers edit only through revoke + create. */
    public function update(McpConnection $connection, array $data, User $actor): McpConnection
    {
        $connection->fill([
            'name' => trim($data['name']),
            'client' => $data['client'],
            'scopes' => array_values(array_unique($data['scopes'])),
            'allow_url_token' => (bool) ($data['allow_url_token'] ?? false),
            'ip_allowlist' => self::parseIpList($data['ip_allowlist'] ?? null),
            'rate_limit_per_minute' => (int) ($data['rate_limit_per_minute'] ?? $connection->rate_limit_per_minute),
        ]);
        if (array_key_exists('expires_in_days', $data) && $data['expires_in_days'] !== null) {
            $connection->expires_at = (int) $data['expires_in_days'] > 0 ? now()->addDays((int) $data['expires_in_days']) : null;
        }
        $changed = array_keys($connection->getDirty());
        $connection->save();
        if ($changed) {
            Audit::log('mcp.connection_updated', $connection, ['fields' => $changed, 'scopes' => $connection->scopes], $actor->id);
        }

        return $connection;
    }

    public function setStatus(McpConnection $connection, string $status, ?string $reason, User $actor): void
    {
        abort_if($connection->status === 'revoked', 422, 'A revoked connection cannot be changed.');
        $connection->forceFill(['status' => $status, 'status_reason' => $reason ? mb_substr(trim($reason), 0, 255) : null])->save();
        Audit::log($status === 'suspended' ? 'mcp.connection_suspended' : 'mcp.connection_reactivated', $connection, ['reason' => $connection->status_reason], $actor->id);
    }

    /** New token; the old one stops working immediately. */
    public function rotate(McpConnection $connection, User $actor): string
    {
        abort_if($connection->status === 'revoked', 422, 'A revoked connection cannot be rotated.');
        $plain = McpConnection::generateToken();
        $connection->forceFill(['token_hash' => McpConnection::hashToken($plain), 'token_prefix' => mb_substr($plain, 0, 12)])->save();
        Audit::log('mcp.token_rotated', $connection, [], $actor->id);

        return $plain;
    }

    public function revoke(McpConnection $connection, User $actor, ?string $reason = null): void
    {
        if ($connection->status === 'revoked') {
            return;
        }
        $connection->forceFill([
            'status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id,
            'status_reason' => $reason ? mb_substr(trim($reason), 0, 255) : null,
        ])->save();
        Audit::log('mcp.connection_revoked', $connection, ['reason' => $connection->status_reason], $actor->id);
    }

    /** "1.2.3.4, 10.0.0.0/8" → validated list (null = any IP). */
    public static function parseIpList(?string $raw): ?array
    {
        $items = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $raw) ?: []))));
        if ($items === []) {
            return null;
        }
        foreach ($items as $item) {
            [$ip, $bits] = array_pad(explode('/', $item, 2), 2, null);
            $valid = filter_var($ip, FILTER_VALIDATE_IP) !== false
                && ($bits === null || (ctype_digit($bits) && (int) $bits <= (str_contains($ip, ':') ? 128 : 32)));
            if (! $valid || ! IpUtils::checkIp($ip, $item)) {
                throw ValidationException::withMessages(['ip_allowlist' => "\"{$item}\" is not a valid IP address or CIDR range."]);
            }
        }

        return array_slice($items, 0, 50);
    }

    /** Ready-to-paste addresses. The URL containing the token is only built while the plain token is known. */
    public static function endpoints(?string $plainToken = null): array
    {
        return [
            'bearer' => route('mcp.endpoint'),
            'url' => route('mcp.endpoint.token', ['token' => $plainToken ?? 'YOUR_TOKEN']),
        ];
    }
}
