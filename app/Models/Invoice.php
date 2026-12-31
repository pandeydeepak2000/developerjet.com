<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'emailed_at' => 'datetime',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'billing_snapshot' => 'array',
            'payment_info' => 'array',
            'tax_split' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** Not a real invoice yet: numbered "P-…" until its order is paid. */
    public function isProforma(): bool
    {
        return $this->type === 'invoice' && str_starts_with((string) $this->number, 'P-');
    }

    /** What clients and staff call this document. */
    public function typeLabel(): string
    {
        return match (true) {
            $this->type === 'credit_note' => 'Credit note',
            $this->type === 'wallet' => 'Wallet',
            $this->isProforma() => 'Proforma',
            default => 'Invoice',
        };
    }

    /** Real sales documents only: no proformas, no wallet top-ups (an advance is not a sale). */
    public function scopeSales(Builder $query): void
    {
        $query->whereIn('type', ['invoice', 'credit_note'])->whereNotNull('number')->where('number', 'not like', 'P-%');
    }

    public function isUnpaid(): bool
    {
        return $this->type === 'invoice' && $this->status === 'unpaid';
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }
}
