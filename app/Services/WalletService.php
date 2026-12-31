<?php

namespace App\Services;

use App\Models\PaymentReference;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Audit;
use App\Support\InvoiceDocument;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * All balance movements go through here. Each call runs in a transaction holding a row lock on the wallet, writes an
 * immutable ledger row with the resulting balance, and is idempotent per `reference` (unique constraint backs this up).
 */
class WalletService
{
    public function __construct(private InvoiceService $invoices) {}

    public function walletFor(User $user): Wallet
    {
        return Wallet::firstOrCreate(['user_id' => $user->id], ['currency' => 'INR', 'balance_minor' => 0]);
    }

    public function credit(User $user, int $amountMinor, string $source, string $reference, ?string $description = null, ?User $actor = null, array $meta = []): WalletTransaction
    {
        return $this->move($user, 'credit', $amountMinor, $source, $reference, $description, $actor, $meta);
    }

    public function debit(User $user, int $amountMinor, string $source, string $reference, ?string $description = null, ?User $actor = null, array $meta = []): WalletTransaction
    {
        return $this->move($user, 'debit', $amountMinor, $source, $reference, $description, $actor, $meta);
    }

    /**
     * Money received outside a gateway (UPI, bank, USDT): one transaction claims the transaction ID, adds the funds and
     * issues the wallet invoice. A top-up is an advance payment, so it never carries GST.
     */
    public function addFunds(User $user, int $amountMinor, string $method, string $transactionId, ?User $staff, ?string $description = null, array $meta = []): WalletTransaction
    {
        return DB::transaction(function () use ($user, $amountMinor, $method, $transactionId, $staff, $description, $meta) {
            $payment = PaymentReference::claim($transactionId, $method, $amountMinor, $user, 'wallet_topup', null, $staff);
            $label = InvoiceDocument::gatewayLabel($method);
            $tx = $this->credit($user, $amountMinor, 'topup', "payment:{$payment->id}", $description ?? "Funds added by {$label}", $staff,
                ['transaction_id' => $payment->reference, 'method' => $method] + $meta);
            $payment->update(['used_for_id' => $tx->id]);
            $this->invoices->issueForTopup($user, $tx, $label);

            return $tx;
        });
    }

    /** A correction by staff. The reason and a transaction ID are mandatory, and the ID can be used once only. */
    public function adjust(User $user, string $type, int $amountMinor, string $transactionId, string $reason, User $staff): WalletTransaction
    {
        return DB::transaction(function () use ($user, $type, $amountMinor, $transactionId, $reason, $staff) {
            $payment = PaymentReference::claim($transactionId, 'manual', $amountMinor, $user, 'wallet_adjustment', null, $staff);
            $tx = $this->move($user, $type === 'debit' ? 'debit' : 'credit', $amountMinor, 'admin_adjustment', 'adjust:'.$payment->reference, $reason, $staff, ['transaction_id' => $payment->reference]);
            $payment->update(['used_for_id' => $tx->id]);

            return $tx;
        });
    }

    private function move(User $user, string $type, int $amount, string $source, string $reference, ?string $description, ?User $actor, array $meta): WalletTransaction
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be positive.');
        }

        $this->walletFor($user);

        try {
            return DB::transaction(function () use ($user, $type, $amount, $source, $reference, $description, $actor, $meta) {
                // Idempotent replay: the same reference never moves money twice.
                $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

                if ($existing = WalletTransaction::where('reference', $reference)->first()) {
                    return $this->replay($existing, $wallet->id, $type, $amount);
                }

                $new = $type === 'credit' ? $wallet->balance_minor + $amount : $wallet->balance_minor - $amount;

                if ($new < 0) {
                    throw new InsufficientFundsException('Insufficient wallet balance.');
                }

                $wallet->update(['balance_minor' => $new]);

                $tx = $wallet->transactions()->create([
                    'type' => $type,
                    'amount_minor' => $amount,
                    'description' => $description,
                    'reference' => $reference,
                    'source' => $source,
                    'balance_after_minor' => $new,
                    'actor_id' => $actor?->id,
                    'transaction_id' => isset($meta['transaction_id']) ? mb_substr((string) $meta['transaction_id'], 0, 160) : null,
                    'meta' => $meta ?: null,
                ]);
                Audit::log('wallet.'.$type, $tx, ['customer' => $user->id, 'amount_minor' => $amount, 'balance_after_minor' => $new, 'source' => $source, 'transaction_id' => $tx->transaction_id], $actor?->id);

                return $tx;
            });
        } catch (UniqueConstraintViolationException) {
            // Lost a race with an identical request: the winner's row is the result.
            return $this->replay(WalletTransaction::where('reference', $reference)->firstOrFail(), $this->walletFor($user)->id, $type, $amount);
        }
    }

    /** A repeated request gets the first result; the same reference with other details is a programming error. */
    private function replay(WalletTransaction $existing, int $walletId, string $type, int $amount): WalletTransaction
    {
        if ((int) $existing->wallet_id !== $walletId || $existing->type !== $type || (int) $existing->amount_minor !== $amount) {
            throw new LogicException('This wallet reference was already used for a different movement.');
        }

        return $existing;
    }
}
