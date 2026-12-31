<?php

namespace App\Models;

use App\Services\OrderException;
use App\Support\ActivationGuard;
use App\Support\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $guarded = [];

    /** Payment first → accepted → active. Enforced on every save, whoever makes the change (see ActivationGuard). */
    protected static function booted(): void
    {
        static::saving(function (Order $order) {
            if ($order->isDirty('status') && in_array($order->status, [OrderStatus::PAID, OrderStatus::AWAITING_PROVISIONING], true) && ! $order->paid_at) {
                throw new OrderException('Order '.$order->number.' has no verified payment.', $order->id);
            }
            if ($order->isDirty('accepted_at') && $order->accepted_at && ! $order->moneyReceived()) {
                throw new OrderException('Order '.$order->number.' has no verified payment, so it cannot be accepted.', $order->id);
            }
            if ($order->isDirty('status') && in_array($order->status, [OrderStatus::PROVISIONING, OrderStatus::ACTIVE], true)) {
                ActivationGuard::assertOrder($order);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'customer_snapshot' => 'array',
            'paid_at' => 'datetime',
            'accepted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function accepter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    /** Verified money is in hand: paid, and neither cancelled nor refunded. */
    public function moneyReceived(): bool
    {
        return $this->paid_at !== null
            && ! in_array($this->status, [OrderStatus::DRAFT, OrderStatus::PENDING_PAYMENT, OrderStatus::CANCELLED, OrderStatus::REFUNDED], true);
    }

    /**
     * May staff start a full refund under the VPS rule (App\Support\RefundPolicy)? Paid, only VPS plans, nothing
     * delivered yet and no install running. Other products wait for the owner's refund rules.
     */
    public function vpsRefundable(): bool
    {
        if (! $this->moneyReceived() || ! in_array($this->status, [OrderStatus::PAID, OrderStatus::AWAITING_PROVISIONING, OrderStatus::FAILED], true)) {
            return false;
        }
        $items = $this->items()->with('plan')->get();
        $services = $this->services()->get();

        return $items->isNotEmpty() && $items->every(fn (OrderItem $i) => $i->plan?->kind === 'hosting')
            && $services->isNotEmpty() && $services->every(fn (Service $s) => in_array($s->status, ['pending_provisioning', 'failed'], true))
            && ! Deployment::whereIn('service_id', $services->pluck('id'))->whereIn('status', ['queued', 'preflight', 'running'])->exists();
    }

    public function payableMinor(): int
    {
        return max(0, (int) $this->total_minor - (int) $this->wallet_applied_minor);
    }
}
