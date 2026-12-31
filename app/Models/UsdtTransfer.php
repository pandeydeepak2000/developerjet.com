<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One transfer that really arrived. network + transaction hash + log index is unique, so it can count once only. */
class UsdtTransfer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['block_time' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(UsdtRequest::class, 'usdt_request_id');
    }

    /** "24.99" — text arithmetic only, never a float. */
    public function amountText(): string
    {
        $decimals = (int) config("usdt.networks.{$this->network}.decimals");
        $digits = str_pad($this->units, $decimals + 1, '0', STR_PAD_LEFT);
        $fraction = rtrim(substr($digits, -$decimals), '0');

        return substr($digits, 0, -$decimals).($fraction === '' ? '' : '.'.$fraction);
    }

    public function explorerUrl(): string
    {
        return $this->network === 'trc20' ? "https://tronscan.org/#/transaction/{$this->tx_hash}" : "https://bscscan.com/tx/{$this->tx_hash}";
    }
}
