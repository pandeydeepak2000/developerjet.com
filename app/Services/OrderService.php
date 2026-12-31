<?php

namespace App\Services;

use App\Models\Addon;
use App\Models\CustomerApiKey;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentAttempt;
use App\Models\Project;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\LifecycleService;
use App\Services\Billing\SubscriptionService;
use App\Support\Audit;
use App\Support\BillingCycle;
use App\Support\Money;
use App\Support\OrderStatus as S;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    public const KIND_BY_CATEGORY = [
        'hermes-cli' => 'hermes_cli', 'hermes-workspace' => 'hermes_workspace', 'n8n' => 'n8n',
        'ai-complete-bundle' => 'bundle', 'openclaw' => 'openclaw',
        'claude-code' => 'claude_code', 'docker-vps' => 'docker_vps', 'nodejs-hosting' => 'nodejs',
        'ai-all-access' => 'ai_access',
    ];

    public function __construct(
        private WalletService $wallets,
        private TaxService $taxes,
        private InvoiceService $invoices,
        private Notifier $notifier,
    ) {}

    /**
     * Pure pricing: per-line figures plus totals. Used by checkout preview and order placement so they cannot diverge.
     *
     * @return array{lines: array<int, array<string, mixed>>, subtotal: int, discount: int, tax: int, total: int, tax_configured: bool}
     */
    public function computeLines(array $summary, bool $taxExempt = false): array
    {
        $lines = [];
        $sub = $disc = $tax = $total = 0;

        foreach ($summary['lines'] as $line) {
            $plan = $line['plan'];
            $unit = (int) $line['price_minor'];
            // Per-period setup fee / discount come from the cart line (PlanPrice); renewals pass setup 0 and the
            // subscription's agreed discount. Older callers without these keys fall back to the plan values.
            $setup = (int) (array_key_exists('setup_minor', $line) ? $line['setup_minor'] : $plan->setup_fee_minor);
            $discountPct = (int) (array_key_exists('discount_percent', $line) ? $line['discount_percent'] : $plan->discount_percent);
            $discount = intdiv(($unit + $setup) * $discountPct, 100);
            $net = $unit + $setup - $discount;
            // Owner rule: GST applies to online (Razorpay) payments; an order paid fully from the wallet carries no GST.
            $lineTax = $taxExempt ? 0 : $this->taxes->compute($net, $line['tax_class'] ?? $plan->tax_class);

            $addonRows = [];
            $sub += $unit + $setup;
            $disc += $discount;
            $tax += $lineTax;
            $total += $net + $lineTax;

            foreach ($line['addons'] as $addon) {
                $addonTax = $taxExempt ? 0 : $this->taxes->compute((int) $addon->price_minor, 'standard');
                $addonRows[] = [
                    'plan_id' => null, 'name' => $addon->name, 'billing_interval' => $line['interval'],
                    'unit_minor' => $addon->price_minor, 'tax_minor' => $addonTax,
                    'total_minor' => $addon->price_minor + $addonTax,
                    'config' => ['addon_slug' => $addon->slug, 'for_plan' => $plan->slug],
                ];
                $sub += $addon->price_minor;
                $tax += $addonTax;
                $total += $addon->price_minor + $addonTax;
            }

            // Several products share plan names (n8n "Aurora", OpenClaw "Aurora"…), so order lines and invoices carry
            // the product too: "n8n Hosting — Aurora".
            $lineName = $plan->category ? $plan->category->name.' — '.$plan->name : $plan->name;
            $lines[] = [
                'name' => $lineName,
                'interval' => $line['interval'],
                'item' => [
                    'plan_id' => $plan->id, 'name' => $lineName, 'billing_interval' => $line['interval'],
                    'unit_minor' => $unit, 'setup_minor' => $setup, 'discount_minor' => $discount,
                    'tax_minor' => $lineTax, 'total_minor' => $net + $lineTax,
                ],
                'config' => $this->planSnapshot($plan, $line['addons']) + ['pricing' => ['discount_percent' => $discountPct, 'setup_minor' => $setup, 'tax_class' => $line['tax_class'] ?? $plan->tax_class]],
                'addons' => $addonRows,
                'tax_class' => $plan->tax_class,
            ];
        }

        return ['lines' => $lines, 'subtotal' => $sub, 'discount' => $disc, 'tax' => $tax, 'total' => $total, 'tax_configured' => $taxExempt || $this->taxes->configured('standard'), 'tax_exempt' => $taxExempt];
    }

    /**
     * Create an order from a cart summary. Idempotent per ($user, $token): a double submit or retry returns the same order.
     *
     * @param  array{lines: array<int, array<string, mixed>>, total_minor: int, unavailable: int}  $summary
     */
    public function place(User $user, array $summary, array $billing, string $token, bool $useWallet, ?int $renewalOf = null, array $setup = []): Order
    {
        $key = hash('sha256', $user->id.'|'.$token);

        if ($existing = Order::where('idempotency_key', $key)->first()) {
            return $existing;
        }

        if ($renewalOf === null) {
            $this->assertPurchasable($summary);
        } elseif (! $summary['lines']) {
            throw new OrderException('Nothing to renew.');
        }

        try {
            // Everything commits together. With the wallet, a balance that is too low throws and leaves no order behind.
            $order = DB::transaction(function () use ($user, $summary, $billing, $key, $renewalOf, $setup, $useWallet) {
                $order = Order::create([
                    'user_id' => $user->id,
                    'number' => 'TMP-'.Str::random(12),
                    'status' => S::PENDING_PAYMENT,
                    'idempotency_key' => $key,
                    'customer_snapshot' => array_filter(['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone]) + $billing,
                ]);

                $priced = $this->computeLines($summary);

                foreach ($priced['lines'] as $row) {
                    // Setup choices from checkout (app address, AI provider; key already encrypted) travel with the item.
                    $itemConfig = $row['config'] + (isset($setup[$row['item']['plan_id']]) ? ['setup' => $setup[$row['item']['plan_id']]] : []);
                    $order->items()->create($row['item'] + ['config' => $itemConfig]);
                    foreach ($row['addons'] as $addonRow) {
                        $order->items()->create($addonRow);
                    }
                }

                $order->update([
                    'number' => 'DJ'.now()->format('ym').str_pad((string) $order->id, 5, '0', STR_PAD_LEFT),
                    'subtotal_minor' => $priced['subtotal'], 'discount_minor' => $priced['discount'],
                    'tax_minor' => $priced['tax'], 'total_minor' => $priced['total'],
                    'snapshot' => ['tax_configured' => $priced['tax_configured'], 'placed_at' => now()->toIso8601String(), 'payment_route' => 'online']
                        + ($renewalOf ? ['renewal_subscription_id' => $renewalOf] : []),
                ]);

                $this->event($order, 'status', null, S::PENDING_PAYMENT, 'Order placed.', $user->id);

                if ($useWallet) {
                    return $this->payFromWallet($order);
                }
                if ($renewalOf === null) {
                    $this->invoices->issueProforma($order); // renewals get theirs with the renewal period
                }

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Only a double submit of the same checkout ends here with an order; anything else is a real error.
            return Order::where('idempotency_key', $key)->first() ?? throw $e;
        }

        Audit::log('order.placed', $order, ['total_minor' => $order->total_minor], $user->id);
        $this->notifier->admin('new_order', "order:{$order->id}", "New order {$order->number} · ".Money::inr($order->total_minor));

        return $order->fresh();
    }

    /** Renewal order for an existing subscription: priced from the agreed snapshot, never blocked by catalogue changes. */
    public function placeRenewal(User $user, array $summary, string $token, int $subscriptionId): Order
    {
        return $this->place($user, $summary, [], $token, false, $subscriptionId);
    }

    private function assertPurchasable(array $summary): void
    {
        if (! $summary['lines'] || $summary['unavailable'] > 0) {
            throw new OrderException('Your cart contains unavailable items.');
        }

        foreach ($summary['lines'] as $line) {
            $plan = $line['plan'];

            if (! $plan->isApproved()) {
                throw new OrderException("“{$plan->name}” pricing has not been approved yet, so it cannot be purchased online. Please contact Sales.");
            }
            if ($plan->stock !== null && $plan->stock <= 0) {
                throw new OrderException("“{$plan->name}” is currently out of stock.");
            }
        }
    }

    private function planSnapshot($plan, $addons): array
    {
        $plan->loadMissing('resourceProfile', 'category');
        $rp = $plan->resourceProfile;

        return [
            'category' => $plan->category->slug,
            'plan_slug' => $plan->slug,
            'price_status' => $plan->price_status,
            'features' => $plan->features,
            'resources' => $rp ? $rp->only(['vcpu', 'ram_gb', 'disk_gb', 'disk_type', 'bandwidth_tb', 'status']) : null,
            'addons' => collect($addons)->map(fn (Addon $a) => ['slug' => $a->slug, 'name' => $a->name, 'price_minor' => $a->price_minor])->all(),
        ];
    }

    /** What the order costs from the wallet: the price without GST, less anything an older order already took from it. */
    public function walletPrice(Order $order): int
    {
        return max(0, (int) $order->subtotal_minor - (int) $order->discount_minor - (int) $order->wallet_applied_minor);
    }

    /**
     * Pay the whole order from the wallet: price only, no GST, never a part payment. The debit, the new totals and "Paid"
     * are one transaction on a locked order, so a double click, refresh or retry can never charge twice.
     */
    public function payFromWallet(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== S::PENDING_PAYMENT) {
                return $locked;
            }

            $net = (int) $locked->subtotal_minor - (int) $locked->discount_minor;
            $before = (int) $locked->wallet_applied_minor;
            try {
                if ($net > $before) {
                    $this->wallets->debit($locked->user, $net - $before, 'order', "order:{$locked->id}:wallet".($before ? '-rest' : ''), "Payment for order {$locked->number}");
                } elseif ($net < $before) {
                    $this->wallets->credit($locked->user, $before - $net, 'refund', "order:{$locked->id}:wallet-difference", "GST not due on order {$locked->number}: difference returned");
                }
            } catch (InsufficientFundsException) {
                throw new OrderException('Your wallet balance is not enough for this order. Add funds to your wallet, or choose online payment.');
            }

            foreach ($locked->items as $item) {
                $item->update(['total_minor' => $item->total_minor - $item->tax_minor, 'tax_minor' => 0]);
            }
            $locked->update([
                'tax_minor' => 0, 'total_minor' => $net, 'wallet_applied_minor' => $net,
                'snapshot' => ['payment_route' => 'wallet', 'tax_note' => 'Paid from wallet: no GST charged.', 'tax_configured' => true] + ($locked->snapshot ?? []),
            ]);
            $this->event($locked, 'payment', null, null, 'Paid from wallet: '.Money::inr($net));

            return $this->markPaid($locked, null, 'wallet');
        });
    }

    public function event(Order $order, string $type, ?string $from, ?string $to, ?string $message, ?int $userId = null, bool $internal = false): void
    {
        $order->events()->create([
            'type' => $type, 'from_status' => $from, 'to_status' => $to,
            'message' => $message, 'user_id' => $userId ?? auth()->id(), 'is_internal' => $internal,
        ]);
    }

    public function transition(Order $order, string $to, ?User $actor = null, ?string $message = null, bool $viaPayment = false): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $message, $viaPayment) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! S::canTransition($from, $to)) {
                throw new OrderException('Cannot move an order from '.S::label($from).' to '.S::label($to).'.');
            }

            if ($to === S::PAID && ! $viaPayment) {
                throw new OrderException('An order can only become Paid through a verified payment.');
            }

            $paidBefore = $locked->paid_at !== null;
            if ($from === S::FAILED && $to === S::AWAITING_PROVISIONING && ! $paidBefore) {
                throw new OrderException('Only paid orders can return to provisioning.');
            }
            if ($from === S::FAILED && $to === S::PENDING_PAYMENT && $paidBefore) {
                throw new OrderException('A paid order cannot return to pending payment.');
            }
            if ($from === S::REFUND_PENDING && in_array($to, [S::ACTIVE, S::AWAITING_PROVISIONING], true) && ! $paidBefore) {
                throw new OrderException('Invalid refund reversal.');
            }

            $locked->update(['status' => $to]);
            $this->event($locked, 'status', $from, $to, $message, $actor?->id);
            Audit::log('order.status', $locked, ['from' => $from, 'to' => $to], $actor?->id);

            return $locked;
        });
    }

    /**
     * The only path to "Paid": called after a gateway payment was verified (signature/webhook/API) or the wallet fully covered
     * the order. Safe to call repeatedly — fulfilment happens once.
     */
    public function markPaid(Order $order, ?PaymentAttempt $attempt, string $method): Order
    {
        $fulfil = false;

        $order = DB::transaction(function () use ($order, $attempt, $method, &$fulfil) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === S::CANCELLED) {
                // Money arrived for an order that was cancelled: never fulfil, flag for a manual refund.
                $this->event($locked, 'payment', null, null, 'Payment verified after cancellation — manual refund required.', null, true);
                $this->notifier->admin('payment_failure', "order:{$locked->id}:late", "Verified payment on CANCELLED order {$locked->number} — refund required.");

                return $locked;
            }

            // paid_at counts too: a paid order whose setup failed is "failed", and must never be fulfilled a second time.
            if ($locked->paid_at || S::isPaidState($locked->status)) {
                if ($attempt && $this->isSecondPayment($locked, $attempt)) {
                    $this->event($locked, 'payment', null, null, 'A second payment arrived for this paid order — refund it or add it to the wallet.', null, true);
                    $this->notifier->admin('payment_failure', "order:{$locked->id}:second:{$attempt->id}", 'SECOND payment of '.Money::inr($attempt->amount_minor)." arrived for order {$locked->number}, which is already paid. Refund it or add it to the client's wallet.");
                }

                return $locked; // duplicate callback / retry
            }

            // Staff may have changed the proforma after the client opened the payment page: an old amount never pays it.
            if ($attempt && (int) $attempt->amount_minor !== $locked->payableMinor()) {
                $this->event($locked, 'payment', null, null, 'Payment of '.Money::inr($attempt->amount_minor).' received, but '.Money::inr($locked->payableMinor()).' is due — held for review.', null, true);
                $this->notifier->admin('payment_failure', "order:{$locked->id}:amount:{$attempt->id}", 'Payment of '.Money::inr($attempt->amount_minor)." received for {$locked->number}, but ".Money::inr($locked->payableMinor()).' is due. Review it in Billing → Payment reconciliation.');

                return $locked;
            }

            if ($locked->status === S::FAILED) {
                $locked->update(['status' => S::PENDING_PAYMENT]);
            }

            $locked->update(['paid_at' => now(), 'payment_method' => $method]);
            $this->transition($locked, S::PAID, null, 'Payment verified ('.$method.').', true);
            $this->transition($locked->fresh(), S::AWAITING_PROVISIONING, null, 'Queued for provisioning.');
            $this->fulfil($locked->fresh());
            $this->invoices->issueForOrder($locked); // same transaction: a paid order always has its invoice
            $fulfil = true;

            return $locked->fresh();
        });

        if ($fulfil) {
            DB::afterCommit(function () use ($order, $method) {
                Audit::log('order.paid', $order, ['method' => $method], $order->user_id);
                $this->notifier->admin('payment_success', "order:{$order->id}", "Payment verified for {$order->number} · ".Money::inr($order->total_minor));
                $this->notifier->customer('payment_success', "order:{$order->id}", $order->user, 'order_paid',
                    ['order' => $order->number, 'url' => route('dashboard.orders.show', $order)]);

                if (! isset($order->snapshot['renewal_subscription_id']) && $order->services()->where('status', 'pending_provisioning')->exists()) {
                    $this->notifier->admin('vps_assignment_required', "order:{$order->id}", "Order {$order->number} is paid and needs setup (a VPS, or an AI API key for AI All-Access).");
                }
            });
        }

        return $order;
    }

    private function isSecondPayment(Order $order, PaymentAttempt $attempt): bool
    {
        return $order->payment_method !== $attempt->gateway
            || $order->attempts()->where('status', 'verified')->whereKeyNot($attempt->id)->exists();
    }

    /**
     * Accept a paid order so it can be set up. Staff press Accept; `$actor` is null when an automatic plan accepts
     * itself (server assigned) or for renewals. Safe to repeat.
     */
    public function accept(Order $order, ?User $actor, string $note = 'Order accepted.'): Order
    {
        return DB::transaction(function () use ($order, $actor, $note) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $locked->moneyReceived()) {
                throw new OrderException('Order '.$locked->number.' has no verified payment, so it cannot be accepted.', $locked->id);
            }
            if ($locked->accepted_at) {
                return $locked;
            }
            $locked->update(['accepted_at' => now(), 'accepted_by' => $actor?->id]);
            $this->event($locked, 'accepted', null, null, $note, $actor?->id);
            Audit::log('order.accepted', $locked, ['automatic' => $actor === null], $actor?->id);

            return $locked;
        });
    }

    /** Create the purchased service/project records (inside the markPaid transaction). */
    private function fulfil(Order $order): void
    {
        if ($subscriptionId = $order->snapshot['renewal_subscription_id'] ?? null) {
            $this->applyRenewal($order, (int) $subscriptionId);

            return;
        }

        foreach ($order->items()->whereNotNull('plan_id')->with('plan.category')->get() as $item) {
            $plan = $item->plan;
            // Hosting gets a VPS; AI All-Access gets an API key delivered by staff. Both are services with renewals.
            if (in_array($plan->kind, ['hosting', 'ai_access'], true)) {
                $service = Service::create([
                    'user_id' => $order->user_id, 'order_id' => $order->id, 'plan_id' => $plan->id,
                    'label' => $plan->name.' · '.$plan->category->name,
                    'kind' => self::KIND_BY_CATEGORY[$plan->category->slug] ?? 'hermes_cli',
                    'status' => 'pending_provisioning',
                    'renews_at' => BillingCycle::advance(now(), $item->billing_interval),
                    'config' => ['addons' => $item->config['addons'] ?? []],
                ]);
                $this->applySetup($service, $item);
                app(SubscriptionService::class)->createFromOrderItem($order, $item, $service);
            } else {
                $project = Project::create([
                    'number' => 'TMP-'.Str::random(10), 'user_id' => $order->user_id, 'order_id' => $order->id,
                    'kind' => $plan->kind, 'title' => $plan->name, 'status' => 'planning',
                ]);
                $project->update(['number' => 'PRJ'.str_pad((string) $project->id, 5, '0', STR_PAD_LEFT)]);
            }
        }
    }

    /**
     * Copy the checkout setup choices onto the new service: the customer's own domain (verified later by DNS TXT)
     * or "default" (staff assign a subdomain), and the optional AI provider + key. The key is moved into the
     * service's encrypted column and then removed from the order item, so it is stored in exactly one place.
     */
    private function applySetup(Service $service, OrderItem $item): void
    {
        $setup = $item->config['setup'] ?? null;
        if (! is_array($setup)) {
            return;
        }
        $config = $service->config ?? [];
        $changes = [];

        if ($service->needsDomain()) {
            $config['domain_mode'] = ($setup['domain_mode'] ?? 'default') === 'own' && ! empty($setup['domain']) ? 'own' : 'default';
            if ($config['domain_mode'] === 'own') {
                $changes['custom_domain'] = strtolower((string) $setup['domain']);
                $changes['domain_verified'] = false;
                $config['domain_token'] ??= 'djet-verify-'.Str::lower(Str::random(24));
            }
        }

        if ($service->usesAi() && ! empty($setup['api_key_id'])) {
            // Key saved on the customer's account (chosen or added at checkout): copied onto the service and linked.
            $saved = CustomerApiKey::where('user_id', $service->user_id)->find((int) $setup['api_key_id']);
            if ($saved) {
                $service->forceFill(['config' => $config])->save();
                $saved->applyTo($service);
                $config = $service->fresh()->config ?? $config;
                $changes['ai_provider'] = $service->ai_provider;
            }
        } elseif ($service->usesAi() && ! empty($setup['ai_provider']) && ! empty($setup['ai_key'])) {
            try {
                $changes['ai_provider'] = $setup['ai_provider'];
                $changes['ai_api_key'] = Crypt::decryptString($setup['ai_key']);
                $config['ai_skipped'] = false;
            } catch (\Throwable) {
                unset($changes['ai_provider'], $changes['ai_api_key']); // unreadable: the customer adds it in the dashboard
            }
        }

        $service->forceFill($changes + ['config' => $config])->save();

        $itemConfig = $item->config;
        unset($itemConfig['setup']['ai_key']);
        $item->forceFill(['config' => $itemConfig])->save();
    }

    /** A paid renewal order extends the existing subscription/service instead of creating a new service. */
    private function applyRenewal(Order $order, int $subscriptionId): void
    {
        app(SubscriptionService::class)->applyRenewalPayment($order, $subscriptionId);

        $this->accept($order, null, 'Renewal accepted automatically.');

        // Nothing to provision for a renewal: walk the order to Active through valid transitions.
        foreach ([S::PROVISIONING, S::ACTIVE] as $to) {
            $this->transition($order->fresh(), $to, null, 'Renewal applied.');
        }
    }

    public function cancel(Order $order, ?User $actor, string $reason): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason) {
            if (Order::whereKey($order->id)->lockForUpdate()->firstOrFail()->paid_at) {
                throw new OrderException('A paid order cannot be cancelled directly. Request a refund instead.');
            }

            $order = $this->transition($order, S::CANCELLED, $actor, 'Cancelled: '.$reason);
            $order->update(['cancelled_at' => now(), 'cancel_reason' => $reason]);
            $this->invoices->voidUnpaid($order);

            if ($order->wallet_applied_minor > 0) {
                $this->wallets->credit($order->user, $order->wallet_applied_minor, 'refund', "order:{$order->id}:wallet-release", "Wallet funds released from cancelled order {$order->number}");
                $this->event($order, 'payment', null, null, 'Reserved wallet balance returned.', $actor?->id);
            }

            return $order->fresh();
        });
    }

    public function requestRefund(Order $order, ?User $actor, string $reason): Order
    {
        return $this->transition($order, S::REFUND_PENDING, $actor, 'Refund requested: '.$reason);
    }

    /** Refunds are asked for by ticket or Sales (no button on any page). Starts the full refund of a paid VPS order that is not active yet, checked under a lock. */
    public function requestVpsRefund(Order $order, User $actor, string $reason): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->services()->lockForUpdate()->get(); // an install starts under the same lock
            if (! $locked->vpsRefundable()) {
                throw new OrderException('A refund can be requested only for a paid VPS order that is not active yet and has no install running.');
            }

            return $this->requestRefund($locked, $actor, $reason);
        });
    }

    /** Admin confirms the refund. Gateway refunds are executed outside the app until a verified refund API integration exists. */
    public function completeRefund(Order $order, User $actor, bool $toWallet): Order
    {
        return DB::transaction(function () use ($order, $actor, $toWallet) {
            $order = $this->transition($order, S::REFUNDED, $actor, $toWallet ? 'Refunded to wallet.' : 'Refunded at payment gateway (recorded manually).');

            if ($toWallet) {
                $this->wallets->credit($order->user, $order->total_minor, 'refund', "order:{$order->id}:refund", "Refund for order {$order->number}", $actor);
            }

            if ($invoice = $order->invoices()->where('type', 'invoice')->first()) {
                $this->invoices->creditNoteFor($invoice);
            }

            $order->services()->update(['status' => 'cancelled']);
            app(LifecycleService::class)->endForRefund($order, $actor);

            return $order;
        });
    }
}
