<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Immutable ledger row: corrections are made with new compensating entries, never edits. */
class WalletTransaction extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Wallet ledger entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Wallet ledger entries cannot be deleted.'));
    }

    /** The ID shown to clients and staff: the real payment's ID, or our own ledger number. */
    public function displayId(): string
    {
        return $this->transaction_id ?? $this->meta['transaction_id'] ?? 'WLT-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** Free-text search used by the client's history and by staff: text, transaction ID, WLT number or date (2026-12-30). */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = mb_substr(trim($term), 0, 160);
        if ($term === '') {
            return;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(function (Builder $q) use ($term, $like) {
            $q->where('description', 'like', $like)->orWhere('transaction_id', 'like', $like)->orWhere('reference', 'like', $like);
            if (preg_match('/^WLT-?0*(\d{1,12})$/i', $term, $m)) {
                $q->orWhere('wallet_transactions.id', (int) $m[1]);
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $term)) {
                $q->orWhereDate('wallet_transactions.created_at', $term);
            }
            if (preg_match('/^\d{1,9}(\.\d{1,2})?$/', $term)) {
                $q->orWhere('amount_minor', (int) round((float) $term * 100));
            }
        });
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
