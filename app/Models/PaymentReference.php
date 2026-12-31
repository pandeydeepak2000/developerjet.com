<?php

namespace App\Models;

use App\Services\PaymentReferenceUsedException;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * One row per real-world payment (UPI / bank transaction ID, or a blockchain transfer). The unique key makes sure the
 * same payment can never fund a wallet twice, or fund a wallet and also pay an order.
 */
class PaymentReference extends Model
{
    /** How a client can pay us outside a payment gateway. */
    public const METHODS = ['upi' => 'UPI', 'bank' => 'Bank transfer'];

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Spaces, dashes and letter case do not make a different transaction ID. */
    public static function key(string $reference): string
    {
        $key = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $reference));

        // A blockchain transaction may be typed with or without "0x".
        return preg_match('/^0X([0-9A-F]{64}.*)$/', $key, $m) ? $m[1] : $key;
    }

    /** Call inside the transaction that moves the money. */
    public static function claim(string $reference, string $method, int $amountMinor, ?User $user, string $usedFor, ?int $usedForId = null, ?User $actor = null): self
    {
        $key = self::key($reference);
        if (strlen($key) < 4) {
            throw new PaymentReferenceUsedException('Enter the full transaction ID.');
        }

        try {
            if ($existing = self::where('reference_key', $key)->first()) {
                throw new PaymentReferenceUsedException('This transaction ID is already used: '.$existing->whereUsed().'.');
            }

            return self::create([
                'reference_key' => $key, 'reference' => trim($reference), 'method' => $method, 'amount_minor' => $amountMinor,
                'user_id' => $user?->id, 'used_for' => $usedFor, 'used_for_id' => $usedForId, 'actor_id' => $actor?->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            $existing = self::where('reference_key', $key)->first();
            throw new PaymentReferenceUsedException('This transaction ID is already used'.($existing ? ': '.$existing->whereUsed() : '').'.');
        }
    }

    /** Shown to staff, so they can find the first use. */
    public function whereUsed(): string
    {
        $what = match ($this->used_for) {
            'order' => 'payment for order '.(Order::whereKey($this->used_for_id)->value('number') ?? '#'.$this->used_for_id),
            'wallet_adjustment' => 'wallet adjustment',
            default => 'wallet funds',
        };

        return $what.' of '.Money::inr((int) $this->amount_minor).($this->user ? ' for '.$this->user->email : '').' on '.$this->created_at?->format('d M Y');
    }
}
