<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceSequence;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Audit;
use App\Support\BillingCycle;
use App\Support\BillingProfile;
use App\Support\GstSplit;
use App\Support\InvoiceDocument;
use App\Support\OrderStatus;
use App\Support\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Throwable;

/**
 * Billing documents:
 *  - before payment: a proforma invoice, "P-000042". It is not a tax document.
 *  - after a verified payment: the same row becomes the real invoice and takes the next number of ONE continuous series
 *    (200001, 200002, …). The number is taken inside the payment's own transaction under a row lock, so two payments at
 *    the same moment never share a number and a failed payment never leaves a gap.
 *  - wallet top-ups: a paid wallet invoice, "W-000123", outside the series and outside every sales / GST report.
 * A client with a GSTIN gets a GST invoice from the registered company; everyone else, and every order paid from the
 * wallet, gets a normal invoice. The type is fixed at payment and never changes afterwards.
 */
class InvoiceService
{
    public const MAIN_SERIES = 'MAIN';

    public const FIRST_NUMBER = 200001;

    public function __construct(private Notifier $notifier, private TaxService $taxes) {}

    // ------------------------------------------------------------------ issuing

    /** The real invoice of a paid order. Safe to repeat: an order has one invoice. */
    public function issueForOrder(Order $order): Invoice
    {
        $order->refresh();

        if (! $order->paid_at || ! OrderStatus::isPaidState($order->status)) {
            throw new LogicException('An invoice cannot be issued for an unpaid order.');
        }

        return DB::transaction(function () use ($order) {
            $invoice = Invoice::where('order_id', $order->id)->where('type', 'invoice')->lockForUpdate()->first();
            if ($invoice?->status === 'paid') {
                return $invoice;
            }

            // Invoices that got a real number before 2026-12-30 while unpaid keep that number and date.
            $keepsNumber = $invoice && ! $invoice->isProforma();
            $fields = $this->documentFields($order, $order->payment_method === 'wallet') + [
                'status' => 'paid',
                'paid_at' => $order->paid_at,
                'payment_info' => [
                    'method' => $order->payment_method,
                    'wallet_applied_minor' => (int) $order->wallet_applied_minor,
                    'transactions' => $this->transactions($order),
                ],
            ];
            if (! $keepsNumber) {
                $fields += ['number' => $this->nextNumber(), 'proforma_number' => $invoice?->number, 'issued_at' => $order->paid_at];
            }

            if ($invoice) {
                $invoice->update($fields);
            } else {
                $invoice = Invoice::create($fields + ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'invoice', 'due_at' => $order->paid_at]);
            }
            $this->syncItems($invoice, $order, $order->paid_at);

            DB::afterCommit(function () use ($invoice, $order) {
                $this->notifier->admin('invoice_generated', "invoice:{$invoice->id}:paid", "Invoice {$invoice->number} issued for order {$order->number}.");
                $this->email($invoice);
            });

            return $invoice;
        });
    }

    /** Proforma for an order that is not paid yet. */
    public function issueProforma(Order $order): Invoice
    {
        return DB::transaction(function () use ($order) {
            if ($existing = Invoice::where('order_id', $order->id)->where('type', 'invoice')->first()) {
                return $existing;
            }
            $invoice = Invoice::create($this->documentFields($order, false) + [
                'user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'invoice', 'status' => 'unpaid',
                'number' => $this->nextPrefixed('P-'), 'issued_at' => now(), 'due_at' => now(),
            ]);
            $this->syncItems($invoice, $order, now());

            return $invoice;
        });
    }

    /** Proforma for one renewal period. It becomes the real invoice when its order is paid. */
    public function issueRenewal(Order $order, Subscription $sub, CarbonInterface $periodStart, CarbonInterface $periodEnd): Invoice
    {
        if ($existing = Invoice::where('order_id', $order->id)->where('type', 'invoice')->first()) {
            return $existing;
        }

        $invoice = DB::transaction(function () use ($order, $sub, $periodStart, $periodEnd) {
            $invoice = Invoice::create($this->documentFields($order, false) + [
                'user_id' => $order->user_id, 'order_id' => $order->id, 'subscription_id' => $sub->id,
                'type' => 'invoice', 'status' => 'unpaid', 'number' => $this->nextPrefixed('P-'),
                'billing_interval' => $sub->billing_interval, 'period_start' => $periodStart, 'period_end' => $periodEnd,
                'issued_at' => now(), 'due_at' => $periodStart,
            ]);
            $this->syncItems($invoice, $order, $periodStart);

            return $invoice;
        });

        $this->notifier->admin('invoice_generated', "invoice:{$invoice->id}", "Renewal proforma {$invoice->number} issued (unpaid, due {$periodStart->format('d M Y')}) for order {$order->number}.");

        return $invoice;
    }

    /** Paid receipt for money added to a wallet: an advance, so no GST. Runs inside the top-up's transaction. */
    public function issueForTopup(User $user, WalletTransaction $tx, string $methodLabel): Invoice
    {
        $invoice = Invoice::create([
            'user_id' => $user->id, 'type' => 'wallet', 'status' => 'paid', 'currency' => 'INR',
            'number' => $this->nextPrefixed('W-'), 'tax_type' => 'normal', 'tax_rate_bp' => 0,
            'subtotal_minor' => $tx->amount_minor, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => $tx->amount_minor,
            'issued_at' => $tx->created_at, 'due_at' => $tx->created_at, 'paid_at' => $tx->created_at,
            'billing_snapshot' => ['company' => $this->seller(false), 'customer' => BillingProfile::snapshot($user)],
            'payment_info' => ['method' => $tx->meta['method'] ?? null, 'wallet_transaction_id' => $tx->id, 'transactions' => [
                ['date' => $tx->created_at->toIso8601String(), 'gateway' => $methodLabel, 'id' => $tx->displayId(), 'amount_minor' => (int) $tx->amount_minor],
            ]],
        ]);
        $invoice->items()->create(['description' => 'Wallet funds', 'unit_minor' => $tx->amount_minor, 'quantity' => 1, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => $tx->amount_minor]);

        DB::afterCommit(fn () => $this->email($invoice));

        return $invoice;
    }

    /** Credit note for a refunded order, referencing the original invoice. */
    public function creditNoteFor(Invoice $invoice): Invoice
    {
        if ($existing = Invoice::where('related_invoice_id', $invoice->id)->where('type', 'credit_note')->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($invoice) {
            $note = Invoice::create([
                'user_id' => $invoice->user_id,
                'order_id' => null, // (order_id, type) uniqueness applies to invoices; credit notes link via related_invoice_id
                'related_invoice_id' => $invoice->id,
                'number' => $this->nextPrefixed((string) Setting::get('invoice.credit_prefix', 'CN'), max(1, (int) Setting::get('invoice.pad', 5))),
                'type' => 'credit_note',
                'status' => 'issued',
                'issued_at' => now(),
            ] + $invoice->only(['currency', 'subtotal_minor', 'discount_minor', 'tax_minor', 'total_minor', 'tax_type', 'tax_rate_bp', 'tax_split', 'billing_snapshot']));

            foreach ($invoice->items as $item) {
                $note->items()->create($item->only(['description', 'unit_minor', 'quantity', 'discount_minor', 'tax_minor', 'total_minor']));
            }

            return $note;
        });
    }

    // ------------------------------------------------------------------ changes

    /** The client saved new billing details: their unpaid proformas follow. Paid invoices never change. */
    public function refreshUnpaid(User $user): void
    {
        $unpaid = Invoice::where('user_id', $user->id)->where('type', 'invoice')->where('status', 'unpaid')->whereNotNull('order_id')->pluck('order_id', 'id');
        foreach ($unpaid as $id => $orderId) {
            // Same lock order as a payment (order, then invoice), so an invoice paid at this moment is left alone.
            DB::transaction(function () use ($id, $orderId) {
                $order = Order::whereKey($orderId)->lockForUpdate()->first();
                $invoice = Invoice::whereKey($id)->lockForUpdate()->first();
                if ($order && ! $order->paid_at && $invoice?->isUnpaid()) {
                    $invoice->update($this->documentFields($order, false));
                }
            });
        }
    }

    /**
     * The renewal order of an unpaid period was cancelled, but the subscription goes on: the period keeps its one invoice
     * and number, now for the new order. Text that staff wrote for a line stays with the line of the same name.
     */
    public function reopenRenewal(Invoice $invoice, ?Order $old, Order $new): Invoice
    {
        if ($old) {
            $this->linkOldLines($invoice, $old);
        }
        $lines = $new->items()->orderBy('id')->get();
        $names = OrderItem::whereKey($invoice->items()->whereNotNull('order_item_id')->pluck('order_item_id'))->pluck('name', 'id');
        foreach ($invoice->items()->orderBy('id')->get() as $item) {
            $match = $lines->search(fn (OrderItem $line) => $line->name === ($names[$item->order_item_id] ?? null));
            $match === false ? $item->delete() : $item->update(['order_item_id' => $lines->pull($match)->id]);
        }
        $invoice->update($this->documentFields($new, false) + ['order_id' => $new->id, 'status' => 'unpaid']);
        $this->syncItems($invoice, $new, $invoice->period_start);

        return $invoice->fresh();
    }

    /**
     * The order was cancelled before payment: its proforma is void. A renewal stays due, or cancelling its order would
     * stop the overdue process and keep the service running for free (LifecycleService voids it with the subscription).
     */
    public function voidUnpaid(Order $order): void
    {
        Invoice::where('order_id', $order->id)->where('type', 'invoice')->where('status', 'unpaid')->whereNull('subscription_id')->update(['status' => 'cancelled']);
    }

    /**
     * Staff edit. Unpaid: line texts, line amounts (before GST), due date and notes; GST and total are worked out again
     * and the order follows, so the client pays exactly what the proforma says. Paid: line texts and notes only.
     *
     * @param  array{items?: array<int, array{description?: string, amount_minor?: int}>, due_at?: ?CarbonInterface, notes?: ?string}  $data
     */
    public function edit(Invoice $invoice, array $data, User $staff): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $staff) {
            // Same lock order as a payment (order, then invoice), so an edit and a payment cannot overlap.
            $order = $invoice->order_id ? Order::whereKey($invoice->order_id)->lockForUpdate()->first() : null;
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $unpaid = $locked->isUnpaid() && (! $order || $order->status === OrderStatus::PENDING_PAYMENT);
            if (! $unpaid && $locked->status !== 'paid') {
                throw new OrderException('Only unpaid and paid invoices can be edited.');
            }
            $changes = [];
            if ($unpaid && $order) {
                $this->linkOldLines($locked, $order);
            }

            foreach ($locked->items as $item) {
                $input = $data['items'][$item->id] ?? [];
                $text = isset($input['description']) ? trim((string) $input['description']) : $item->description;
                if ($text !== '' && $text !== $item->description) {
                    $changes["line {$item->id} text"] = ['old' => $item->description, 'new' => $text];
                    $item->update(['description' => $text, 'custom_text' => true]);
                }
                if ($unpaid && isset($input['amount_minor']) && (int) $input['amount_minor'] !== $item->netMinor()) {
                    $changes["line {$item->id} amount"] = ['old' => $item->netMinor(), 'new' => (int) $input['amount_minor']];
                    $this->changeAmount($locked, $item, $order, (int) $input['amount_minor']);
                }
            }

            if ($unpaid && array_key_exists('due_at', $data) && $data['due_at'] && ! $data['due_at']->isSameDay($locked->due_at ?? Carbon::create(1970))) {
                $changes['due date'] = ['old' => $locked->due_at?->toDateString(), 'new' => $data['due_at']->toDateString()];
                $locked->due_at = $data['due_at'];
            }
            if (array_key_exists('notes', $data)) {
                $notes = trim((string) $data['notes']) ?: null;
                if ($notes !== $locked->notes) {
                    $changes['notes'] = ['old' => $locked->notes, 'new' => $notes];
                    $locked->notes = $notes;
                }
            }

            if ($unpaid) {
                $this->recalculate($locked, $order);
            }
            $locked->save();
            if ($changes) {
                Audit::log('invoice.edited', $locked, ['number' => $locked->number, 'changes' => $changes], $staff->id);
            }

            return $locked->fresh('items');
        });
    }

    /** Invoices made before 2026-12-30 have one line per order line, but do not say which: an edit must reach the order. */
    private function linkOldLines(Invoice $invoice, Order $order): void
    {
        $items = $invoice->items()->orderBy('id')->get();
        $lines = $order->items()->orderBy('id')->pluck('id');
        if ($items->whereNotNull('order_item_id')->isEmpty() && $items->count() === $lines->count()) {
            $items->each(fn (InvoiceItem $item, int $i) => $item->update(['order_item_id' => $lines[$i]]));
        }
    }

    private function changeAmount(Invoice $invoice, InvoiceItem $item, ?Order $order, int $amountMinor): void
    {
        $line = $item->order_item_id ? OrderItem::find($item->order_item_id) : null;
        $class = $line->config['pricing']['tax_class'] ?? 'standard';
        $tax = $order || $invoice->tax_rate_bp === null
            ? $this->taxes->compute($amountMinor, $class)
            : intdiv($amountMinor * (int) $invoice->tax_rate_bp + 5000, 10000);
        $new = ['unit_minor' => $amountMinor, 'discount_minor' => 0, 'tax_minor' => $tax, 'total_minor' => $amountMinor + $tax];

        $item->update($new + ['quantity' => 1]);
        if ($line) {
            // The changed amount is for this invoice only: renewals keep the price the client agreed to.
            $config = $line->config ?? [];
            $config['agreed_unit_minor'] ??= (int) $line->unit_minor;
            $line->update($new + ['setup_minor' => 0, 'config' => $config]);
        }
    }

    private function recalculate(Invoice $invoice, ?Order $order): void
    {
        $items = $invoice->items()->get();
        $totals = [
            'subtotal_minor' => (int) $items->sum(fn ($i) => $i->unit_minor * $i->quantity),
            'discount_minor' => (int) $items->sum('discount_minor'),
            'tax_minor' => (int) $items->sum('tax_minor'),
            'total_minor' => (int) $items->sum('total_minor'),
        ];
        if ($totals['total_minor'] < 100) {
            throw new OrderException('The total must be at least ₹1. To drop the invoice, cancel its order instead.');
        }
        if ($order) {
            if ($totals['total_minor'] < (int) $order->wallet_applied_minor) {
                throw new OrderException('The total cannot be lower than the amount already taken from the wallet.');
            }
            $order->update($totals);
            $invoice->fill($this->documentFields($order, false));
        } else {
            $invoice->fill($totals);
        }
    }

    // ------------------------------------------------------------------ contents

    /** Seller, client, GST type and amounts of an order at this moment. */
    private function documentFields(Order $order, bool $paidFromWallet): array
    {
        $customer = BillingProfile::snapshot($order->user, $order->customer_snapshot ?? []);
        $gst = ! $paidFromWallet && ! empty($customer['gstin']);
        $tax = (int) $order->tax_minor;
        $taxable = (int) $order->subtotal_minor - (int) $order->discount_minor;
        $exact = $taxable > 0 ? (int) round($tax * 10000 / $taxable) : 0;
        $standard = $this->taxes->basisPoints('standard');

        return [
            'currency' => $order->currency ?? 'INR',
            'subtotal_minor' => (int) $order->subtotal_minor, 'discount_minor' => (int) $order->discount_minor,
            'tax_minor' => $tax, 'total_minor' => (int) $order->total_minor,
            'tax_type' => $gst ? 'gst' : 'normal',
            // Rounding to whole paise can make 18% look like 18.01%: print the real rate.
            'tax_rate_bp' => $tax > 0 && abs($tax - intdiv($taxable * $standard + 5000, 10000)) <= $order->items()->count() ? $standard : $exact,
            'tax_split' => GstSplit::for($tax, $customer, Setting::get('company.gstin')),
            'billing_snapshot' => ['company' => $this->seller($gst), 'customer' => $customer],
        ];
    }

    /** GST invoice: the registered company. Normal invoice: DeveloperJet with its own address and no GSTIN. */
    private function seller(bool $gst): array
    {
        return $gst
            ? ['name' => Setting::get('company.name'), 'address' => Setting::get('company.address'), 'gstin' => Setting::get('company.gstin')]
            : ['name' => Setting::get('invoice.normal_name', 'DeveloperJet'), 'address' => Setting::get('invoice.normal_address'), 'gstin' => null];
    }

    /** One line per order line; text written by staff is kept. */
    private function syncItems(Invoice $invoice, Order $order, CarbonInterface $from): void
    {
        $existing = $invoice->items()->orderBy('id')->get();

        foreach ($order->items()->with('plan')->orderBy('id')->get() as $index => $line) {
            $item = $existing->firstWhere('order_item_id', $line->id) ?? ($existing[$index] ?? null);
            if ($item?->order_item_id && $item->order_item_id !== $line->id) {
                $item = null;
            }
            $fields = [
                'order_item_id' => $line->id, 'unit_minor' => $line->unit_minor + $line->setup_minor, 'quantity' => 1,
                'discount_minor' => $line->discount_minor, 'tax_minor' => $line->tax_minor, 'total_minor' => $line->total_minor,
            ];
            if (! $item?->custom_text) {
                $fields['description'] = $this->describe($line, $invoice->period_start ?? $from, $invoice->period_end);
            }
            $item ? $item->update($fields) : $invoice->items()->create($fields);
        }
    }

    /** "Hermes CLI Aurora (30/12/2026 - 29/01/2027)". One-time work (a website build) has no period. */
    private function describe(OrderItem $line, CarbonInterface $start, ?CarbonInterface $end): string
    {
        $name = str_replace(' — ', ' ', $line->name);
        $recurring = $line->plan === null || in_array($line->plan->kind, ['hosting', 'ai_access'], true);
        if (! $recurring || ! isset(BillingCycle::MONTHS[$line->billing_interval])) {
            return $name;
        }
        $end ??= BillingCycle::advance($start, $line->billing_interval, (int) $start->day);
        $day = fn (CarbonInterface $d) => $d->copy()->setTimezone(InvoiceDocument::TIMEZONE);

        return $name.' ('.$day($start)->format('d/m/Y').' - '.$day($end)->subDay()->format('d/m/Y').')';
    }

    /** What was really paid, for the Transactions table. */
    private function transactions(Order $order): array
    {
        if ($order->payment_method === 'wallet') {
            $tx = WalletTransaction::where('source', 'order')->where('type', 'debit')->where('reference', 'like', "order:{$order->id}:wallet%")->latest('id')->first();

            return [['date' => $order->paid_at->toIso8601String(), 'gateway' => 'Wallet', 'id' => $tx?->displayId() ?? $order->number, 'amount_minor' => (int) $order->total_minor]];
        }

        // Only the payment that paid the order: one held for review (another amount) is not part of this invoice.
        return $order->attempts()->where('status', 'verified')->where('gateway', $order->payment_method)->where('amount_minor', $order->payableMinor())
            ->latest('id')->limit(1)->get()->map(fn ($a) => [
                'date' => $order->paid_at->toIso8601String(), 'gateway' => InvoiceDocument::gatewayLabel($a->gateway), 'id' => $a->gateway_payment_id, 'amount_minor' => (int) $a->amount_minor,
            ])->all();
    }

    // ------------------------------------------------------------------ numbers

    /** Next number of the one continuous series. The row lock is held until the payment's transaction ends. */
    private function nextNumber(): string
    {
        InvoiceSequence::firstOrCreate(['prefix' => self::MAIN_SERIES], ['last_number' => self::FIRST_NUMBER - 1]);
        $sequence = InvoiceSequence::where('prefix', self::MAIN_SERIES)->lockForUpdate()->firstOrFail();
        $number = (int) $sequence->last_number;
        do {
            $number++;
        } while (Invoice::where('number', (string) $number)->exists());
        $sequence->update(['last_number' => $number]);

        return (string) $number;
    }

    private function nextPrefixed(string $prefix, int $pad = 6): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9-]/', '', $prefix) ?: 'CN';

        return DB::transaction(function () use ($prefix, $pad) {
            InvoiceSequence::firstOrCreate(['prefix' => $prefix], ['last_number' => 0]);
            $sequence = InvoiceSequence::where('prefix', $prefix)->lockForUpdate()->firstOrFail();
            $sequence->update(['last_number' => $sequence->last_number + 1]);

            return $prefix.str_pad((string) $sequence->last_number, $pad, '0', STR_PAD_LEFT);
        });
    }

    /** The number the next paid order will get. */
    public function upcomingNumber(): int
    {
        return (int) (InvoiceSequence::where('prefix', self::MAIN_SERIES)->value('last_number') ?? self::FIRST_NUMBER - 1) + 1;
    }

    /** Admin sets the next number. It must be higher than every number already used in the series. */
    public function setNextNumber(int $next, User $staff): void
    {
        DB::transaction(function () use ($next, $staff) {
            InvoiceSequence::firstOrCreate(['prefix' => self::MAIN_SERIES], ['last_number' => self::FIRST_NUMBER - 1]);
            $sequence = InvoiceSequence::where('prefix', self::MAIN_SERIES)->lockForUpdate()->firstOrFail();
            $highest = Invoice::where('type', 'invoice')->whereNotNull('number')->pluck('number')->filter(fn ($n) => ctype_digit((string) $n))->max(fn ($n) => (int) $n) ?? 0;
            if ($next <= $highest) {
                throw new OrderException("Invoice {$highest} is already issued, so the next number must be ".($highest + 1).' or higher.');
            }
            $old = (int) $sequence->last_number + 1;
            $sequence->update(['last_number' => $next - 1]);
            Audit::log('invoice.next_number', null, ['old' => $old, 'new' => $next], $staff->id);
        });
    }

    // ------------------------------------------------------------------ delivery

    public function pdf(Invoice $invoice): \Barryvdh\DomPDF\PDF
    {
        // Font subsetting keeps the emailed PDF small (only the glyphs used are embedded).
        return Pdf::loadView('invoices.pdf', ['doc' => InvoiceDocument::make($invoice)])->setPaper('a4')->setOption('isFontSubsettingEnabled', true);
    }

    /** Never lets a mail or PDF problem break a payment that is already recorded. */
    public function email(Invoice $invoice): void
    {
        try {
            $path = "invoices/{$invoice->number}.pdf";
            Storage::disk('local')->put($path, $this->pdf($invoice)->output());

            $this->notifier->customer('invoice', "invoice:{$invoice->id}", $invoice->user, 'invoice',
                ['invoice' => $invoice->number, 'url' => route('dashboard.invoices.show', $invoice)],
                Storage::disk('local')->path($path), $invoice->number.'.pdf');

            $invoice->update(['emailed_at' => now()]);
        } catch (Throwable $e) {
            Log::error('Invoice email failed', ['invoice' => $invoice->number, 'error' => $e->getMessage()]);
            $this->notifier->admin('invoice_generated', "invoice:{$invoice->id}:email-failed", "Invoice {$invoice->number} is issued but its email could not be sent. Check the application log.");
        }
    }
}
