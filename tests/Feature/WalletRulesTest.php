<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentReference;
use App\Models\TopupRequest;
use App\Models\WalletTransaction;
use App\Services\OrderService;
use App\Services\PaymentReferenceUsedException;
use App\Services\WalletService;
use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Wallet rules of 2026-12-30: manual funds, one use per transaction ID, full payment without GST, history. */
class WalletRulesTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        Setting::set('tax.rate.standard', '18');
    }

    private function funds(string $email, string $id, float $amount = 500, string $method = 'upi'): array
    {
        return ['email' => $email, 'amount' => $amount, 'method' => $method, 'transaction_id' => $id];
    }

    public function test_staff_add_funds_with_a_gst_free_wallet_invoice_outside_the_series(): void
    {
        $client = $this->customer(['gstin' => '27AAAAA0000A1Z5']);
        $billing = $this->staff('billing-staff');
        $this->actingAs($billing)->post(route('admin.wallet.add-funds'), $this->funds($client->email, 'UTR-4455-66'))->assertSessionHas('success');

        $tx = WalletTransaction::firstOrFail();
        $this->assertSame([50000, 50000, 'topup', 'UTR-4455-66', $billing->id], [$tx->amount_minor, $tx->balance_after_minor, $tx->source, $tx->transaction_id, $tx->actor_id]);
        $invoice = Invoice::firstOrFail();
        $this->assertSame(['W-000001', 'wallet', 'paid', 0, 50000, 'normal'], [$invoice->number, $invoice->type, $invoice->status, $invoice->tax_minor, $invoice->total_minor, $invoice->tax_type]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'wallet.credit', 'user_id' => $billing->id]);

        $page = $this->actingAs($client)->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('Wallet Invoice W-000001')->assertSee('UTR-4455-66');
        $page->assertDontSee('GST</td>', false);

        // Not a sale: absent from the invoice export and the dashboard count.
        $this->assertSame(0, Invoice::sales()->count());
    }

    public function test_a_transaction_id_can_be_used_once_across_funds_requests_adjustments_and_orders(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $client = $this->customer();
        $order = $this->placeOrder($client);
        $this->actingAs($client)->post('/dashboard/wallet/topup', ['amount' => 500]);
        $topup = TopupRequest::firstOrFail();

        $this->actingAs($this->staff())->post(route('admin.wallet.add-funds'), $this->funds($client->email, 'UTR 1234-5678'))->assertSessionHas('success');
        $same = 'utr12345678'; // other spacing and letter case: the same payment

        $this->post(route('admin.wallet.add-funds'), $this->funds($client->email, $same))->assertSessionHasErrors('transaction_id');
        $this->assertStringContainsString($client->email, session('errors')->first('transaction_id'), 'Says where it was used.');
        $this->post(route('admin.wallet.approve', $topup), ['amount' => 500, 'method' => 'bank', 'transaction_id' => $same])->assertSessionHasErrors('transaction_id');
        $this->post(route('admin.wallet.adjust'), ['email' => $client->email, 'type' => 'credit', 'amount' => 5, 'reason' => 'Correction', 'transaction_id' => $same])->assertSessionHasErrors('transaction_id');
        $this->post(route('admin.orders.payment', $order), ['amount' => 1180, 'method' => 'upi', 'transaction_id' => $same])->assertSessionHasErrors('transaction_id');

        $this->assertSame(50000, $client->wallet->fresh()->balance_minor);
        $this->assertSame('pending', $topup->fresh()->status);
        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->assertSame(1, PaymentReference::count());
    }

    public function test_a_refused_transaction_id_changes_nothing(): void
    {
        $client = $this->customer();
        $wallets = app(WalletService::class);
        $wallets->addFunds($client, 10000, 'upi', 'TXN-0001', null);
        try {
            $wallets->addFunds($client, 99900, 'bank', 'txn0001', null);
            $this->fail('The ID was used before.');
        } catch (PaymentReferenceUsedException) {
        }
        $this->assertSame([10000, 1, 1], [$client->wallet->fresh()->balance_minor, WalletTransaction::count(), Invoice::count()]);

        // The same internal reference with another amount is never silently accepted.
        $wallets->credit($client, 100, 'refund', 'order:1:refund');
        $this->expectException(LogicException::class);
        $wallets->credit($client, 200, 'refund', 'order:1:refund');
    }

    /** wallet_transactions.reference holds 120 characters; MySQL refuses anything longer (SQLite does not). */
    public function test_the_longest_accepted_transaction_id_fits_the_ledger(): void
    {
        $client = $this->customer();
        $id = str_repeat('A1', 60);
        $this->actingAs($this->staff())->post(route('admin.wallet.adjust'), ['email' => $client->email, 'type' => 'credit', 'amount' => 5, 'reason' => 'Correction', 'transaction_id' => $id])->assertSessionHas('success');

        $tx = WalletTransaction::firstOrFail();
        $this->assertSame($id, $tx->transaction_id);
        $this->assertLessThanOrEqual(120, strlen($tx->reference));
    }

    public function test_wallet_actions_need_their_permissions(): void
    {
        $client = $this->customer();
        foreach (['sales-staff', 'technical-support'] as $role) {
            $this->actingAs($this->staff($role));
            $this->post(route('admin.wallet.add-funds'), $this->funds($client->email, 'UTR-X-1'))->assertForbidden();
            $this->post(route('admin.wallet.adjust'), ['email' => $client->email])->assertForbidden();
        }
        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_unpaid_order_is_paid_from_the_wallet_without_gst_and_only_once(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $client = $this->customer(['gstin' => '27AAAAA0000A1Z5']);
        $order = $this->placeOrder($client);
        $this->assertSame(118000, $order->total_minor);
        app(WalletService::class)->credit($client, 150000, 'topup', 'seed');

        // Both prices are visible before the choice.
        $this->get(route('dashboard.orders.show', $order))->assertOk()->assertSee('Pay ₹1,000 from wallet')->assertSee('Online: ₹1,180');

        $this->post(route('dashboard.orders.pay-wallet', $order))->assertSessionHas('success');
        $this->post(route('dashboard.orders.pay-wallet', $order)); // double click
        app(OrderService::class)->payFromWallet($order); // stale copy, retried

        $order->refresh();
        $this->assertNotNull($order->paid_at);
        $this->assertSame([0, 100000, 'wallet'], [$order->tax_minor, $order->total_minor, $order->payment_method]);
        $this->assertSame(0, (int) $order->items()->sum('tax_minor'));
        $this->assertSame(50000, $client->wallet->fresh()->balance_minor);
        $this->assertSame(1, WalletTransaction::where('type', 'debit')->count());

        $invoice = Invoice::where('order_id', $order->id)->firstOrFail();
        $this->assertSame(['200001', 'normal', 0], [$invoice->number, $invoice->tax_type, $invoice->tax_minor]);
        $this->get(route('dashboard.invoices.show', $invoice))->assertSee('Paid from wallet')->assertDontSee('% GST');
    }

    public function test_short_balance_disables_the_wallet_and_offers_the_missing_amount(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $client = $this->customer();
        $order = $this->placeOrder($client);
        app(WalletService::class)->credit($client, 40000, 'topup', 'seed');

        $this->get(route('dashboard.orders.show', $order))->assertOk()->assertSee('₹600 more needed')->assertSee('disabled>Pay from wallet', false)
            ->assertSee(route('dashboard.wallet', ['amount' => 600]).'#add-funds', false);
        $this->post(route('dashboard.orders.pay-wallet', $order))->assertSessionHas('error');
        $this->assertSame([40000, 'pending_payment', 118000], [$client->wallet->fresh()->balance_minor, $order->fresh()->status, $order->fresh()->total_minor]);

        // The price without GST is enough: ₹1,000 pays an order that costs ₹1,180 online.
        app(WalletService::class)->credit($client, 60000, 'topup', 'seed2');
        $this->post(route('dashboard.orders.pay-wallet', $order))->assertSessionHas('success');
        $this->assertSame(0, $client->wallet->fresh()->balance_minor);
    }

    public function test_an_old_part_payment_is_completed_without_gst_or_the_difference_is_returned(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $client = $this->customer();
        $wallets = app(WalletService::class);
        foreach ([[30000, 't1'], [110000, 't2']] as [$part, $token]) {
            $order = $this->placeOrder($client, 'hermes-cli-launch', $token);
            $wallets->credit($client, 200000, 'topup', $token);
            $wallets->debit($client, $part, 'order', "order:{$order->id}:wallet");
            $order->update(['wallet_applied_minor' => $part]);
            $before = $client->wallet->fresh()->balance_minor;

            app(OrderService::class)->payFromWallet($order);

            $this->assertSame($before - (100000 - $part), $client->wallet->fresh()->balance_minor);
            $this->assertNotNull($order->fresh()->paid_at);
        }
    }

    public function test_staff_record_an_exact_manual_payment_with_gst(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $order = $this->placeOrder($this->customer());
        $pay = fn (array $d = []) => $this->post(route('admin.orders.payment', $order), $d + ['amount' => 1180, 'method' => 'bank', 'transaction_id' => 'NEFT-778899']);

        $this->actingAs($this->staff('sales-staff'));
        $pay()->assertForbidden();
        $this->actingAs($this->staff('billing-staff'));
        $pay(['amount' => 1000])->assertSessionHas('error');
        $pay(['currency' => 'USD'])->assertSessionHas('error');
        $this->assertSame(0, PaymentReference::count(), 'A refused payment does not use up its ID.');
        $this->assertSame('pending_payment', $order->fresh()->status);

        $pay()->assertSessionHas('success');
        $pay(['transaction_id' => 'NEFT-OTHER'])->assertSessionHas('error'); // already paid
        $order->refresh();
        $this->assertSame(['bank', 118000, 18000], [$order->payment_method, $order->total_minor, $order->tax_minor]);
        $this->actingAs($order->user)->get(route('dashboard.invoices.show', Invoice::where('order_id', $order->id)->first()))->assertSee('Bank transfer')->assertSee('NEFT-778899')->assertSee('18.00% GST');
    }

    public function test_history_is_searchable_paged_and_private(): void
    {
        $client = $this->customer();
        $other = $this->customer();
        $wallets = app(WalletService::class);
        $wallets->addFunds($client, 12300, 'upi', 'UTRMINE001', null);
        $wallets->addFunds($other, 45600, 'upi', 'UTRTHEIRS9', null);
        for ($i = 0; $i < 20; $i++) {
            $wallets->credit($client, 100, 'refund', "r{$i}", "Refund {$i}");
        }

        $this->actingAs($client)->get('/dashboard/wallet')->assertOk()->assertSee('Refund 19')->assertDontSee('UTRMINE001')->assertSee('page=2', false);
        $this->get('/dashboard/wallet?q=mine')->assertSee('UTRMINE001')->assertSee('data-copy-text="UTRMINE001"', false)->assertDontSee('Refund 19');
        $this->get('/dashboard/wallet?q='.now()->format('Y-m-d'))->assertSee('Refund 19');
        $this->get('/dashboard/wallet?q=123')->assertSee('UTRMINE001');
        $this->get('/dashboard/wallet?q=UTRTHEIRS9')->assertSee('Nothing found');
        $id = WalletTransaction::where('reference', 'r5')->firstOrFail()->displayId();
        $this->assertStringStartsWith('WLT-', $id);
        $this->get('/dashboard/wallet?q='.$id)->assertSee('Refund 5<', false)->assertDontSee('Refund 6<', false);
        $this->get('/dashboard/wallet?q[]=x')->assertOk();

        $this->actingAs($this->staff('billing-staff'))->get(route('admin.wallet.index', ['tx_q' => $other->email]))->assertSee('UTRTHEIRS9')->assertDontSee('UTRMINE001');
    }

    public function test_exports_keep_top_ups_and_proformas_out_of_sales(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        Setting::set('company.gstin', '27BBBBB0000B1Z5');
        $client = $this->customer(['gstin' => '27AAAAA0000A1Z5', 'billing_country' => 'IN']);
        app(WalletService::class)->addFunds($client, 777700, 'upi', 'UTR-EXPORT', null);
        $paid = $this->placeOrder($client, 'hermes-cli-launch', 'a');
        $this->placeOrder($client, 'hermes-cli-launch', 'b');
        $this->actingAs($this->staff())->post(route('admin.orders.payment', $paid), ['amount' => 1180, 'method' => 'bank', 'transaction_id' => 'NEFT-1'])->assertSessionHas('success');

        $csv = $this->get('/admin/exports/invoices')->assertOk()->streamedContent();
        $this->assertStringContainsString('200001', $csv);
        $this->assertStringNotContainsString('W-000001', $csv);
        $this->assertStringNotContainsString('P-0000', $csv);
        $this->assertStringContainsString('90.00', $csv); // CGST and SGST are in the accountant's export only
        $this->assertContains('CGST', str_getcsv(strtok($csv, "\n")));
    }

    public function test_audit_log_holds_every_balance_change(): void
    {
        $client = $this->customer();
        $wallets = app(WalletService::class);
        $wallets->credit($client, 500, 'topup', 'a');
        $wallets->debit($client, 200, 'order', 'b');
        $this->assertSame(['wallet.credit', 'wallet.debit'], AuditLog::where('action', 'like', 'wallet.%')->orderBy('id')->pluck('action')->all());
    }
}
