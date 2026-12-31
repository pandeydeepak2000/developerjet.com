<?php

namespace App\Services\Usdt;

use App\Models\Order;
use App\Models\PaymentReference;
use App\Models\UsdtRequest;
use App\Models\UsdtScan;
use App\Models\UsdtTransfer;
use App\Models\User;
use App\Services\Notifier;
use App\Services\OrderException;
use App\Services\OrderService;
use App\Services\PaymentReferenceUsedException;
use App\Services\WalletService;
use App\Support\Audit;
use App\Support\Money;
use App\Support\OrderStatus;
use App\Support\Setting;
use App\Support\UsdtAddress;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use phpseclib3\Math\BigInteger;
use Throwable;

/**
 * USDT for wallet funds and unpaid invoices. Money is credited by the system only when a transfer is confirmed on the
 * chain, is the real USDT contract, reached our address and has exactly the amount of one open request. Everything else
 * that arrives waits for staff. A transaction ID typed by a client is a hint and never credits anything.
 */
class UsdtService
{
    public function __construct(private WalletService $wallets, private OrderService $orders, private Notifier $notifier) {}

    // ------------------------------------------------------------------ settings

    /** Networks a client can use now: switched on, rate set, valid address saved. @return array<string, string> */
    public function networks(): array
    {
        if (! Setting::bool('usdt.enabled') || $this->rateMinor() <= 0) {
            return [];
        }

        return array_filter(array_map(fn ($n) => $n['label'], config('usdt.networks')), fn ($label, $network) => $this->address($network) !== null, ARRAY_FILTER_USE_BOTH);
    }

    public function address(string $network): ?string
    {
        $address = Setting::get("usdt.{$network}.address");

        return UsdtAddress::valid($network, $address) ? $address : null;
    }

    /** Paise for 1 USD (1 USDT = 1 USD). */
    public function rateMinor(): int
    {
        return self::rupeesToMinor((string) Setting::get('usdt.rate'));
    }

    public function minimumMinor(): int
    {
        return self::rupeesToMinor((string) Setting::get('usdt.minimum'));
    }

    private static function rupeesToMinor(string $rupees): int
    {
        return preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/', $rupees, $m) ? (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0') : 0;
    }

    /** Under 0.01 USDT: "poisoning" transfers that spammers send to every busy address. */
    public static function isDust(string $network, string $units): bool
    {
        return strlen(ltrim($units, '0')) < (int) config("usdt.networks.{$network}.decimals") - 1;
    }

    // ------------------------------------------------------------------ requests

    public function open(User $user, string $network, ?Order $order, int $amountMinor = 0): UsdtRequest
    {
        if (! isset($this->networks()[$network])) {
            throw new OrderException('USDT on this network is not available right now.');
        }
        if ($order) {
            if ($order->status !== OrderStatus::PENDING_PAYMENT) {
                throw new OrderException('This order is not waiting for a payment.');
            }
            $amountMinor = $order->payableMinor();
        }
        if ($amountMinor < max(100, $this->minimumMinor())) {
            throw new OrderException('The smallest USDT payment is '.Money::inr(max(100, $this->minimumMinor())).'.');
        }

        return DB::transaction(function () use ($user, $network, $order, $amountMinor) {
            User::whereKey($user->id)->lockForUpdate()->first(); // two clicks at once count as two
            $open = UsdtRequest::where('user_id', $user->id)->open()->get();
            $same = $open->first(fn ($r) => $r->network === $network && $r->order_id === $order?->id && (int) $r->amount_minor === $amountMinor
                && $r->address === $this->address($network) && $r->expires_at->gt(now()->addMinutes(10)));
            if ($same) {
                return $same;
            }
            if ($open->count() >= (int) config('usdt.max_open')) {
                throw new OrderException('You already have '.config('usdt.max_open').' open USDT payments. Finish one of them or wait until it expires.');
            }

            return $this->create($user, $network, $order, $amountMinor);
        });
    }

    /** The last four decimals make the amount unique, so the payment itself tells us whose it is. */
    private function create(User $user, string $network, ?Order $order, int $amountMinor): UsdtRequest
    {
        $rate = $this->rateMinor();
        $cents = intdiv($amountMinor * 100 + $rate - 1, $rate); // USDT cents, rounded up
        $expires = now()->addMinutes((int) config('usdt.minutes'));

        for ($step = 0; $step < 50; $step++) {
            $tails = range(1, 99);
            shuffle($tails);
            $base = ($cents + $step) * 10000;
            $taken = UsdtRequest::whereIn('amount_key', array_map(fn ($t) => $network.':'.($base + $t * 100), $tails))->pluck('amount_key')->all();
            foreach ($tails as $tail) {
                $micro = $base + $tail * 100;
                if (in_array("{$network}:{$micro}", $taken, true)) {
                    continue;
                }
                try {
                    return DB::transaction(fn () => UsdtRequest::create([
                        'user_id' => $user->id, 'order_id' => $order?->id, 'purpose' => $order ? 'order' : 'topup', 'network' => $network,
                        'address' => $this->address($network), 'amount_minor' => $amountMinor, 'rate_minor' => $rate,
                        'expected_micro' => $micro, 'amount_key' => "{$network}:{$micro}", 'status' => 'waiting',
                        'expires_at' => $expires, 'match_until' => $expires->copy()->addHours((int) config('usdt.match_hours')),
                    ]));
                } catch (UniqueConstraintViolationException) {
                    // Another client got this amount a moment ago: take the next one.
                }
            }
        }
        throw new OrderException('No free USDT amount right now. Please try again in a few minutes.');
    }

    public function markSent(UsdtRequest $request, ?string $transactionId): void
    {
        $request->update(['sent_at' => $request->sent_at ?? now()] + ($transactionId ? ['client_tx' => strtolower($transactionId)] : []));
    }

    // ------------------------------------------------------------------ reading the chain

    /** Run by the scheduler every minute, but only while a request is open. */
    public function hasWork(): bool
    {
        return UsdtRequest::watched()->exists();
    }

    public function checkAll(): int
    {
        $credited = 0;
        foreach (UsdtRequest::watched()->select('network', 'address')->distinct()->get() as $group) {
            // Only late payments left to find: every ten minutes is enough.
            $fresh = UsdtRequest::watched()->where('network', $group->network)->where('address', $group->address)->where('status', '!=', 'credited')->where('expires_at', '>', now()->subMinutes(10))->exists();
            if ($fresh || Cache::add("usdt-late:{$group->network}:{$group->address}", 1, 570)) {
                $credited += $this->check($group->network, $group->address);
            }
        }

        return $credited;
    }

    /** A client is looking at the page: look at the chain too, at most every 15 seconds. */
    public function watch(UsdtRequest $request): void
    {
        if ($request->status !== 'credited' && $request->amount_key && Cache::add("usdt-watch:{$request->network}:{$request->address}", 1, (int) config('usdt.watch_seconds'))) {
            $this->check($request->network, $request->address);
        }
    }

    /** Read one address and settle what arrived. Never throws: a service that is down is simply asked again later. */
    public function check(string $network, string $address): int
    {
        $lock = Cache::lock("usdt-check:{$network}:{$address}", 180);
        if (! $lock->get()) {
            return 0;
        }
        $credited = 0;
        $scan = null;
        UsdtRequest::where('status', 'waiting')->where('expires_at', '<=', now())->update(['status' => 'expired']);

        try {
            $first = UsdtRequest::watched()->where('network', $network)->where('address', $address)->min('created_at');
            if (! $first) {
                return 0;
            }
            $since = Carbon::parse($first)->getTimestamp();
            $scan = UsdtScan::firstOrCreate(['network' => $network, 'address' => $address]);
            // Nobody was waiting for a while: skip the quiet stretch in between.
            $cursor = $scan->read_until && $scan->read_until->getTimestamp() >= $since - 3600 * 6 ? $scan->cursor : null;

            $result = $this->reader($network)->read($address, $cursor, $since,
                fn (string $hash, int $seen) => $network === 'trc20' && UsdtTransfer::where('network', $network)->where('tx_hash', $hash)->count() >= $seen);
            foreach ($result['transfers'] as $transfer) {
                $credited += $this->receive($network, $address, $transfer) ? 1 : 0;
            }
            // Only now, after everything found is stored, does the reading position move on.
            $scan->update(['cursor' => $result['cursor'], 'read_until' => Carbon::createFromTimestamp($result['until']), 'last_ok_at' => now(), 'last_error' => null]);
            $this->close($network, $address, $result['until']);
        } catch (ChainUnavailable $e) {
            $scan?->update(['last_error' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::error('USDT check failed', ['network' => $network, 'error' => $e->getMessage()]);
            $scan?->update(['last_error' => 'Internal error, see the application log.']);
        } finally {
            $lock->release();
        }

        return $credited;
    }

    private function close(string $network, string $address, int $readUntil): void
    {
        // The amount becomes free again only when the chain has been read past the last moment it could still match.
        UsdtRequest::where('network', $network)->where('address', $address)->whereNotNull('amount_key')
            ->where('match_until', '<', Carbon::createFromTimestamp($readUntil))->update(['amount_key' => null]);
    }

    public function reader(string $network): ChainReader
    {
        return app($network === 'trc20' ? TronReader::class : BscReader::class);
    }

    // ------------------------------------------------------------------ settling

    /** @param  array{hash: string, index: int, from: ?string, units: string, time: int}  $found */
    public function receive(string $network, string $address, array $found): bool
    {
        $time = Carbon::createFromTimestamp($found['time']);

        $transfer = DB::transaction(function () use ($network, $address, $found, $time) {
            $new = UsdtTransfer::insertOrIgnore([
                'network' => $network, 'address' => $address, 'tx_hash' => $found['hash'], 'log_index' => $found['index'],
                'from_address' => $found['from'], 'units' => $found['units'], 'block_time' => $time, 'status' => 'review',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if (! $new) {
                return null; // this transfer was handled before
            }
            $transfer = UsdtTransfer::where('network', $network)->where('tx_hash', $found['hash'])->where('log_index', $found['index'])->firstOrFail();

            $request = UsdtRequest::watched()->whereIn('status', ['waiting', 'expired'])->where('network', $network)->where('address', $address)
                ->where('created_at', '<=', $time->copy()->addMinutes(2))->where('match_until', '>=', $time)
                ->lockForUpdate()->get()->first(fn (UsdtRequest $r) => $r->expectedUnits() === $found['units']);
            if (! $request) {
                return $transfer->fill(['note' => 'The amount does not match any open request.']);
            }

            try {
                DB::transaction(fn () => $this->credit($transfer, $request, null));
            } catch (OrderException $e) { // also "this transaction ID was already used"
                $transfer->fill(['status' => 'review', 'usdt_request_id' => $request->id, 'credited_minor' => null, 'note' => mb_substr($e->getMessage(), 0, 250)]);
            }

            return $transfer;
        });

        if (! $transfer) {
            return false;
        }
        $transfer->save();
        if ($transfer->status === 'review') {
            $this->notifier->admin('payment_failure', "usdt:{$transfer->id}", "USDT transfer of {$transfer->amountText()} ({$network}) needs a review in Admin → USDT: {$transfer->note}");
        }

        return $transfer->status === 'credited';
    }

    /**
     * Pay the order when it is still waiting for exactly this amount, else add the money to the wallet.
     * With $staff (Approve) the value of what really arrived is used.
     */
    private function credit(UsdtTransfer $transfer, UsdtRequest $request, ?User $staff): void
    {
        $method = 'usdt_'.$transfer->network;
        $exact = $transfer->units === $request->expectedUnits();
        // For the usual single transfer the plain hash is claimed, so staff cannot add the same payment by hand as well.
        $sibling = UsdtTransfer::where('network', $transfer->network)->where('tx_hash', $transfer->tx_hash)->where('id', '!=', $transfer->id)->where('status', 'credited')->exists();
        $reference = $transfer->tx_hash.($sibling ? '-'.$transfer->log_index : '');
        $order = $request->order_id ? Order::whereKey($request->order_id)->lockForUpdate()->first() : null;
        $waiting = $order?->status === OrderStatus::PENDING_PAYMENT;

        if ($exact && $waiting && $order->payableMinor() === (int) $request->amount_minor) {
            $amount = (int) $request->amount_minor;
            $payment = PaymentReference::claim($reference, $method, $amount, $request->user, 'order', $order->id, $staff);
            $attempt = $order->attempts()->create(['gateway' => $method, 'mode' => 'live', 'status' => 'verified', 'amount_minor' => $amount, 'currency' => $order->currency, 'gateway_payment_id' => $payment->reference]);
            $this->orders->markPaid($order, $attempt, $method);
            $to = 'order';
        } else {
            if ($exact && $waiting && ! $staff) {
                throw new OrderException('The invoice amount changed after this payment was started.');
            }
            $amount = $exact ? (int) $request->amount_minor : $this->valueMinor($transfer, $request);
            if ($amount < 1) {
                throw new OrderException('The amount is too small to credit.');
            }
            $this->wallets->addFunds($request->user, $amount, $method, $reference, $staff, 'USDT payment '.$request->number().' ('.$request->networkLabel().')', ['usdt_request_id' => $request->id]);
            $to = 'wallet';
        }

        $transfer->update(['status' => 'credited', 'usdt_request_id' => $request->id, 'credited_minor' => $amount, 'note' => null]);
        $request->update(['status' => 'credited', 'credited_at' => now(), 'credited_minor' => (int) $request->credited_minor + $amount, 'credited_to' => $to]);
        Audit::log('usdt.credited', $request, ['transfer' => $transfer->id, 'tx' => $transfer->tx_hash, 'usdt' => $transfer->amountText(), 'amount_minor' => $amount, 'to' => $to], $staff?->id);
    }

    /** INR value of what arrived, at the request's own rate, rounded down to a paisa. */
    public function valueMinor(UsdtTransfer $transfer, UsdtRequest $request): int
    {
        [$quotient] = (new BigInteger($transfer->units))->multiply(new BigInteger((int) $request->rate_minor))
            ->divide(new BigInteger('1'.str_repeat('0', (int) config("usdt.networks.{$transfer->network}.decimals"))));
        $value = $quotient->toString();

        return strlen($value) <= 12 ? (int) $value : throw new OrderException('The amount is too large to credit here.');
    }

    // ------------------------------------------------------------------ staff

    public function approve(UsdtTransfer $transfer, UsdtRequest $request, User $staff): UsdtTransfer
    {
        return DB::transaction(function () use ($transfer, $request, $staff) {
            $transfer = UsdtTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $request = UsdtRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($transfer->status !== 'review') {
                throw new OrderException('This transfer was already handled.');
            }
            if ($request->network !== $transfer->network) {
                throw new OrderException('This request is on another network.');
            }
            try {
                $this->credit($transfer, $request, $staff);
            } catch (PaymentReferenceUsedException $e) {
                throw new OrderException($e->getMessage());
            }
            $transfer->update(['reviewed_by' => $staff->id, 'reviewed_at' => now()]);

            return $transfer;
        });
    }

    public function reject(UsdtTransfer $transfer, string $reason, User $staff): void
    {
        DB::transaction(function () use ($transfer, $reason, $staff) {
            $locked = UsdtTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'review') {
                throw new OrderException('This transfer was already handled.');
            }
            $locked->update(['status' => 'rejected', 'note' => $reason, 'reviewed_by' => $staff->id, 'reviewed_at' => now()]);
            Audit::log('usdt.rejected', $locked, ['tx' => $locked->tx_hash, 'reason' => $reason], $staff->id);
        });
    }

    /** @return list<array{ok: bool, text: string}> */
    public function test(): array
    {
        $lines = [];
        foreach (config('usdt.networks') as $network => $info) {
            $address = $this->address($network);
            try {
                $lines[] = $address ? ['ok' => true, 'text' => "{$info['label']}: ".$this->reader($network)->ping($address).'.'] : ['ok' => true, 'text' => "{$info['label']}: no address saved, so clients do not see it."];
            } catch (ChainUnavailable $e) {
                $lines[] = ['ok' => false, 'text' => "{$info['label']}: ".$e->getMessage()];
            }
        }

        return $lines;
    }
}
