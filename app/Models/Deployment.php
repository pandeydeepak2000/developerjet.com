<?php

namespace App\Models;

use App\Services\OrderException;
use App\Support\ActivationGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deployment extends Model
{
    protected $guarded = [];

    /** Nothing is ever built for an order that is not paid and accepted. */
    protected static function booted(): void
    {
        static::creating(function (Deployment $deployment) {
            $order = Service::find($deployment->service_id)?->order()->first();
            if (! $order) {
                throw new OrderException('This service has no order, so it cannot be deployed.');
            }
            ActivationGuard::assertOrder($order);
        });
    }

    protected function casts(): array
    {
        return [
            'completed_steps' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DeploymentLog::class);
    }
}
