<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One MCP JSON-RPC request (or a rejected HTTP call). Never contains tokens or message bodies. */
class McpRequestLog extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    public const STATUSES = ['ok', 'error', 'denied', 'unauthorized', 'rate_limited', 'invalid'];

    protected function casts(): array
    {
        return [
            'arguments' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(McpConnection::class, 'mcp_connection_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Badge tone for the admin / customer log tables. */
    public function tone(): string
    {
        return match ($this->status) {
            'ok' => 'good',
            'error', 'invalid' => 'bad',
            default => 'warn',
        };
    }
}
