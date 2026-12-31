<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UsdtRequest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'expires_at' => 'datetime', 'match_until' => 'datetime', 'credited_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(UsdtTransfer::class);
    }

    /** Still inside the 60 minutes the client sees. */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', 'waiting')->where('expires_at', '>', now());
    }

    /**
     * The chain still has to be read for these (60 minutes + 24 hours, longer if a node was down). Credited ones are
     * included, so a payment sent twice by mistake is seen and reaches staff.
     */
    public function scopeWatched(Builder $query): void
    {
        $query->whereNotNull('amount_key');
    }

    /** Exactly what the client must send: "25.0037". */
    public function amountText(): string
    {
        return sprintf('%d.%04d', intdiv($this->expected_micro, 1000000), intdiv($this->expected_micro % 1000000, 100));
    }

    /** The same amount in the token's smallest unit. */
    public function expectedUnits(): string
    {
        return $this->expected_micro.str_repeat('0', (int) config("usdt.networks.{$this->network}.decimals") - 6);
    }

    public function networkLabel(): string
    {
        return (string) config("usdt.networks.{$this->network}.label");
    }

    public function number(): string
    {
        return 'U-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
