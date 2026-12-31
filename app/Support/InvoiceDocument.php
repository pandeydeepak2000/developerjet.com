<?php

namespace App\Support;

use App\Models\Invoice;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Everything printed on an invoice, worked out once so the web page and the PDF always say the same. */
class InvoiceDocument
{
    /** Invoice dates are Indian dates. */
    public const TIMEZONE = 'Asia/Kolkata';

    public string $heading;

    public string $ribbon;

    public string $ribbonColor;

    /** @var list<string> */
    public array $seller;

    /** @var list<string> */
    public array $client;

    public string $date;

    public ?string $dueDate;

    /** @var list<array{text: string, amount: string}> */
    public array $rows = [];

    /** @var list<array{0: string, 1: string}> */
    public array $totals = [];

    /** @var list<array{date: string, gateway: string, id: string, amount: string}> */
    public array $transactions = [];

    public string $balance;

    public ?string $notes;

    private function __construct(public Invoice $invoice)
    {
        $invoice->loadMissing('items', 'user');
        $legacy = $invoice->tax_type === null; // issued before 2026-12-30: keeps the date it was printed with
        $zone = $legacy ? (string) config('app.timezone') : self::TIMEZONE;
        $paid = $invoice->status === 'paid';
        $credit = $invoice->type === 'credit_note';

        $this->heading = match (true) {
            $credit => 'Credit Note ',
            $invoice->type === 'wallet' => 'Wallet Invoice ',
            $invoice->isProforma() => 'Proforma Invoice ',
            default => 'Invoice #',
        }.$invoice->number;
        [$this->ribbon, $this->ribbonColor] = match (true) {
            $paid => ['PAID', '#97df4a'],
            $invoice->isUnpaid() => ['UNPAID', '#c80000'],
            default => [$credit ? 'CREDIT' : strtoupper((string) $invoice->status), '#838383'],
        };

        $company = $invoice->billing_snapshot['company'] ?? [];
        $isGst = $invoice->tax_type === 'gst';
        if ($isGst) {
            // Paid before the owner filled in the company details: use them as soon as they exist.
            foreach (['name', 'address', 'gstin'] as $key) {
                $company[$key] = ($company[$key] ?? null) ?: Setting::get("company.{$key}");
            }
        }
        $this->seller = [
            ...self::lines($company['name'] ?? null ?: 'DeveloperJet'),
            ...self::lines($company['address'] ?? null),
            ...(($isGst || $legacy) && ! empty($company['gstin']) ? ['GSTIN: '.$company['gstin']] : []),
        ];

        $customer = $invoice->billing_snapshot['customer'] ?? [];
        $name = $customer['billing_name'] ?? $customer['name'] ?? $invoice->user?->name;
        $contact = $customer['billing_contact'] ?? null;
        $this->client = array_values(array_filter([
            $name,
            $contact && $contact !== $name ? $contact : null,
            ...self::lines($customer['billing_address'] ?? null),
            ! empty($customer['gstin']) ? 'GSTIN: '.$customer['gstin'] : null,
            ! empty($customer['tax_id']) ? 'Tax ID: '.$customer['tax_id'] : null,
        ]));

        $this->date = self::longDate($invoice->issued_at ?? $invoice->created_at, $zone);
        $this->dueDate = $invoice->due_at ? self::longDate($invoice->due_at, $zone) : null;

        foreach ($invoice->items as $item) {
            $this->rows[] = ['text' => (string) $item->description, 'amount' => self::amount($item->netMinor())];
        }
        $this->money($legacy, $paid, $zone);

        // A GST invoice never prints a note.
        $this->notes = $isGst ? null : ($invoice->notes ?: null);
    }

    public static function make(Invoice $invoice): self
    {
        return new self($invoice);
    }

    private function money(bool $legacy, bool $paid, string $zone): void
    {
        $invoice = $this->invoice;
        $info = $invoice->payment_info ?? [];
        $total = (int) $invoice->total_minor;
        $wallet = ($info['method'] ?? null) === 'wallet' && $paid;
        // Orders placed before 2026-12-30 could be paid partly from the wallet: that part is the credit.
        $credit = $wallet ? 0 : min($total, (int) ($info['wallet_applied_minor'] ?? 0));
        $due = $total - $credit;

        $this->totals[] = ['Sub Total', self::amount((int) $invoice->subtotal_minor - (int) $invoice->discount_minor)];
        if ($wallet) {
            if ($invoice->tax_minor > 0) {
                $this->totals[] = [self::gstLabel($invoice), self::amount((int) $invoice->tax_minor)];
            }
            $this->totals[] = ['Total', self::amount($total)];
            $this->totals[] = ['Paid from wallet', self::amount($total)];
        } elseif ($invoice->type === 'wallet') {
            $this->totals[] = ['Total', self::amount($total)];
        } else {
            if (! $legacy || $invoice->tax_minor > 0) {
                $this->totals[] = [self::gstLabel($invoice), self::amount((int) $invoice->tax_minor)];
            }
            $this->totals[] = ['Credit', self::amount($credit)];
            $this->totals[] = ['Total', self::amount($due)];
        }

        $received = 0;
        if ($paid) {
            $rows = $info['transactions'] ?? $this->legacyTransactions($info, $wallet, $due);
            foreach ($rows as $row) {
                $received += (int) $row['amount_minor'];
                $this->transactions[] = [
                    'date' => self::longDate(Carbon::parse($row['date'] ?? $invoice->paid_at ?? $invoice->issued_at), $zone),
                    'gateway' => (string) $row['gateway'], 'id' => (string) ($row['id'] ?: '-'), 'amount' => self::amount((int) $row['amount_minor']),
                ];
            }
        }
        $this->balance = self::amount($paid || $invoice->type === 'credit_note' ? max(0, ($wallet ? $total : $due) - $received) : $due);
        if (! $this->transactions && $invoice->type !== 'credit_note') {
            $this->totals[] = ['Balance', $this->balance];
        }
    }

    private function legacyTransactions(array $info, bool $wallet, int $due): array
    {
        return [[
            'date' => null, 'amount_minor' => $due,
            'gateway' => $wallet ? 'Wallet' : self::gatewayLabel($info['method'] ?? null),
            'id' => $info['gateway_payment_ids'][0] ?? null,
        ]];
    }

    public static function gatewayLabel(?string $method): string
    {
        return match ($method) {
            'razorpay' => 'Razorpay', 'dodo' => 'Dodo Payments', 'upi' => 'UPI', 'bank' => 'Bank transfer', 'wallet' => 'Wallet',
            'usdt_trc20' => 'USDT (TRC20)', 'usdt_bep20' => 'USDT (BEP20)',
            null, '' => 'Online payment',
            default => ucfirst($method),
        };
    }

    /** "18.00% GST": always one line. The CGST/SGST/IGST split is for the accountant's export only. */
    public static function gstLabel(Invoice $invoice): string
    {
        $taxable = (int) $invoice->subtotal_minor - (int) $invoice->discount_minor;
        $rate = $invoice->tax_rate_bp ?? ($taxable > 0 ? (int) round($invoice->tax_minor * 100 / $taxable) * 100 : 0);

        return number_format($rate / 100, 2).'% GST';
    }

    /** ₹1199.00 INR */
    public static function amount(int $minor): string
    {
        return sprintf('₹%d.%02d INR', intdiv($minor, 100), abs($minor % 100));
    }

    /** Wednesday, December 30th, 2026 */
    private static function longDate(?CarbonInterface $date, string $zone): string
    {
        return $date ? $date->copy()->setTimezone($zone)->format('l, F jS, Y') : '';
    }

    /** @return list<string> */
    private static function lines(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text) ?: [])));
    }
}
