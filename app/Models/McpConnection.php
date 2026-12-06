<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * One customer's MCP connection (Claude / ChatGPT). The token is stored only as a SHA-256 hash; the first characters
 * are kept so the customer and staff can recognise it ("djmcp_Ab12Cd…"). All tools act on `user_id` only.
 */
class McpConnection extends Model
{
    protected $guarded = [];

    protected $hidden = ['token_hash'];

    public const TOKEN_PREFIX = 'djmcp_';

    public const TOKEN_PATTERN = 'djmcp_[A-Za-z0-9]{40}';

    public const STATUSES = ['active', 'suspended', 'revoked'];

    public const CLIENTS = [
        'claude' => 'Claude (claude.ai / Desktop)',
        'chatgpt' => 'ChatGPT',
        'cline' => 'Cline (VS Code)',
        'claude_code' => 'Claude Code',
        'other' => 'Other MCP client',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'ip_allowlist' => 'array',
            'allow_url_token' => 'boolean',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(McpRequestLog::class);
    }

    public static function generateToken(): string
    {
        return self::TOKEN_PREFIX.Str::random(40);
    }

    public static function hashToken(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function findByToken(?string $plain): ?self
    {
        if (! is_string($plain) || ! preg_match('/^'.self::TOKEN_PATTERN.'$/', $plain)) {
            return null;
        }

        return self::with('user')->where('token_hash', self::hashToken($plain))->first();
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->status === 'active' && ! $this->isExpired();
    }

    /** active | suspended | revoked | expired (for badges and filters). */
    public function effectiveStatus(): string
    {
        return $this->status === 'active' && $this->isExpired() ? 'expired' : $this->status;
    }

    public function ipAllowed(?string $ip): bool
    {
        $list = array_values(array_filter($this->ip_allowlist ?? []));

        return $list === [] || ($ip !== null && IpUtils::checkIp($ip, $list));
    }

    public function maskedToken(): string
    {
        return $this->token_prefix.'…';
    }

    /** @return list<string> */
    public function scopeLabels(): array
    {
        // Scope keys contain a dot ("services.read"), so they cannot be used inside a config() dot path.
        $all = config('mcp.scopes');

        return array_map(fn ($s) => $all[$s]['label'] ?? $s, $this->scopes ?? []);
    }

    public function clientLabel(): string
    {
        return self::CLIENTS[$this->client] ?? $this->client;
    }
}
