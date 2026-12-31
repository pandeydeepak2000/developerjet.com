<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\OrderException;
use App\Services\OrderService;
use App\Services\Payments\PaymentService;
use App\Support\GstSplit;
use App\Support\InvoiceDocument;
use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Invoice rules of 2026-12-30: proforma first, one number series, GST / normal type, printed contents, staff edits. */
class InvoiceRulesTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        Setting::set('tax.rate.standard', '18');
        Setting::set('company.name', 'Test Registered Pvt Ltd');
        Setting::set('company.address', "1 Registered Road\nTest City");
        Setting::set('company.gstin', '10BBBBB0000B1Z5');
        Setting::set('invoice.normal_address', '2 Second Street, Sample Town');
        $this->approve('hermes-cli-launch', 1000);
    }

    private function invoiceOf(Order $order): Invoice
    {
        return Invoice::where('order_id', $order->id)->where('type', 'invoice')->firstOrFail();
    }

    private function pay(Order $order, string $id): Invoice
    {
        app(PaymentService::class)->recordManual($order, $order->fresh()->payableMinor(), 'INR', 'upi', $id, $this->staff());

        return $this->invoiceOf($order);
    }

    private function gstClient(array $attrs = []): User
    {
        return $this->customer($attrs + ['billing_company' => 'Client Works', 'billing_address' => '9 Lane', 'billing_city' => 'Pune', 'billing_state' => 'Maharashtra', 'billing_country' => 'IN', 'gstin' => '27AAAAA0000A1Z5']);
    }

    public function test_proforma_becomes_a_numbered_invoice_only_after_payment(): void
    {
        Carbon::setTestNow('2026-12-30 08:00:00');
        $client = $this->gstClient(['name' => 'Asha Dev']);
        $order = $this->placeOrder($client);
        $proforma = $this->invoiceOf($order);
        $this->assertSame(['P-000001', 'unpaid'], [$proforma->number, $proforma->status]);
        $this->get(route('dashboard.invoices.show', $proforma))->assertOk()->assertSee('Proforma Invoice P-000001')->assertSee('UNPAID')->assertSee('#c80000', false)->assertSee('Balance')->assertDontSee('Transactions');

        $invoice = $this->pay($order, 'UTR-900001');
        $this->assertSame($proforma->id, $invoice->id);
        $this->assertSame(['200001', 'P-000001', 'paid', 'gst'], [$invoice->number, $invoice->proforma_number, $invoice->status, $invoice->tax_type]);

        $doc = InvoiceDocument::make($invoice);
        $this->assertSame('Invoice #200001', $doc->heading);
        $this->assertSame('Wednesday, December 30th, 2026', $doc->date);
        $this->assertSame(['Test Registered Pvt Ltd', '1 Registered Road', 'Test City', 'GSTIN: 10BBBBB0000B1Z5'], $doc->seller);
        $this->assertSame(['Client Works', 'Asha Dev', '9 Lane', 'Pune, Maharashtra', 'India', 'GSTIN: 27AAAAA0000A1Z5'], $doc->client);
        $this->assertStringEndsWith('(30/12/2026 - 29/01/2027)', $doc->rows[0]['text']);
        $this->assertSame('₹1000.00 INR', $doc->rows[0]['amount']);
        $this->assertSame([['Sub Total', '₹1000.00 INR'], ['18.00% GST', '₹180.00 INR'], ['Credit', '₹0.00 INR'], ['Total', '₹1180.00 INR']], $doc->totals);
        $this->assertSame([['date' => 'Wednesday, December 30th, 2026', 'gateway' => 'UPI', 'id' => 'UTR-900001', 'amount' => '₹1180.00 INR']], $doc->transactions);
        $this->assertSame('₹0.00 INR', $doc->balance);
        $this->assertSame(['PAID', '#97df4a'], [$doc->ribbon, $doc->ribbonColor]);
    }

    public function test_client_without_gstin_gets_a_normal_invoice_that_still_shows_gst(): void
    {
        $order = $this->placeOrder($this->customer());
        $invoice = $this->pay($order, 'UTR-900002');
        $doc = InvoiceDocument::make($invoice);

        $this->assertSame('normal', $invoice->tax_type);
        $this->assertSame(['DeveloperJet', '2 Second Street, Sample Town'], $doc->seller);
        $this->assertContains(['18.00% GST', '₹180.00 INR'], $doc->totals);
    }

    public function test_page_pdf_and_email_never_print_the_split_or_extra_labels(): void
    {
        $order = $this->placeOrder($this->gstClient(['billing_state' => 'Bihar', 'gstin' => '10AAAAA0000A1Z5']));
        $invoice = $this->pay($order, 'UTR-900003');
        $this->assertSame(['cgst' => 9000, 'sgst' => 9000, 'igst' => 0, 'state' => '10'], $invoice->tax_split);

        $doc = InvoiceDocument::make($invoice);
        $html = view('invoices.pdf', ['doc' => $doc])->render().view('invoices.show', ['doc' => $doc, 'invoice' => $invoice])->render();
        foreach (['CGST', 'SGST', 'IGST', 'Tax invoice', 'Place of supply', 'Reverse charge', 'Notes</strong>'] as $never) {
            $this->assertStringNotContainsStringIgnoringCase($never, $html);
        }
    }

    public function test_gstin_added_before_payment_counts_and_a_paid_invoice_never_changes(): void
    {
        $client = $this->customer();
        $order = $this->placeOrder($client);
        $this->assertSame('normal', $this->invoiceOf($order)->tax_type);

        $billing = ['billing_company' => 'Client Works', 'billing_address' => '9 Lane', 'billing_city' => 'Pune', 'billing_state' => 'Maharashtra', 'billing_postcode' => '411001', 'billing_country' => 'IN'];
        $this->actingAs($client)->put(route('dashboard.profile.billing'), $billing + ['gstin' => '27AAAAA0000A1Z5'])->assertSessionHasNoErrors();
        $this->assertSame('gst', $this->invoiceOf($order)->tax_type);

        $invoice = $this->pay($order->fresh(), 'UTR-900004');
        $this->assertSame('gst', $invoice->tax_type);
        $before = $invoice->fresh()->getAttributes();
        $client->fresh()->forceFill(['gstin' => null, 'billing_company' => 'Renamed'])->save();
        app(InvoiceService::class)->refreshUnpaid($client->fresh());
        app(InvoiceService::class)->issueForOrder($order->fresh());
        $this->assertSame($before, $invoice->fresh()->getAttributes());
    }

    public function test_numbers_are_continuous_and_cancelled_orders_leave_no_gap(): void
    {
        $a = $this->placeOrder($this->customer(), 'hermes-cli-launch', 'a');
        $b = $this->placeOrder($this->customer(), 'hermes-cli-launch', 'b');
        $c = $this->placeOrder($this->customer(), 'hermes-cli-launch', 'c');
        app(OrderService::class)->cancel($b, null, 'test');
        $this->assertSame('200001', $this->pay($c, 'UTR-1001')->number);
        $this->assertSame('200002', $this->pay($a, 'UTR-1002')->number);
        $this->assertSame(['P-000002', 'cancelled'], [$this->invoiceOf($b)->number, $this->invoiceOf($b)->status]);
    }

    public function test_an_invoice_numbered_before_this_change_keeps_number_and_date(): void
    {
        $order = $this->placeOrder($this->customer());
        $this->invoiceOf($order)->update(['number' => 'INV00007', 'issued_at' => '2026-11-01 10:00:00', 'tax_type' => null]);
        $invoice = $this->pay($order, 'UTR-1003');
        $this->assertSame(['INV00007', null, '2026-11-01'], [$invoice->number, $invoice->proforma_number, $invoice->issued_at->toDateString()]);
    }

    public function test_admin_moves_the_next_number_forward_only(): void
    {
        $this->pay($this->placeOrder($this->customer(), 'hermes-cli-launch', 'a'), 'UTR-1004'); // 200001
        $this->actingAs($this->staff('billing-staff'))->post(route('admin.settings.invoice-number'), ['next_number' => 300000])->assertForbidden();
        $this->actingAs($this->staff());
        $this->post(route('admin.settings.invoice-number'), ['next_number' => 200001])->assertSessionHas('error');
        $this->post(route('admin.settings.invoice-number'), ['next_number' => 200500])->assertSessionHas('success');
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.next_number']);
        $this->get('/admin/settings?tab=business')->assertOk()->assertSee('value="200500"', false);
        $this->assertSame('200500', $this->pay($this->placeOrder($this->customer(), 'hermes-cli-launch', 'b'), 'UTR-1005')->number);
    }

    public function test_unpaid_edit_recalculates_and_the_client_pays_the_new_total(): void
    {
        $order = $this->placeOrder($this->customer());
        $invoice = $this->invoiceOf($order);
        $item = $invoice->items()->firstOrFail();
        $data = ['items' => [$item->id => ['description' => 'Special setup', 'amount' => '500.00']], 'due_at' => '2027-01-15', 'notes' => 'Thank you'];

        $this->actingAs($this->staff('sales-staff'))->put(route('admin.invoices.update', $invoice), $data)->assertForbidden();
        $staff = $this->staff('billing-staff');
        $this->actingAs($staff)->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('Amount before GST');
        $this->put(route('admin.invoices.update', $invoice), $data)->assertSessionHas('success');

        $invoice->refresh();
        $order->refresh();
        $this->assertSame([50000, 9000, 59000], [$invoice->subtotal_minor, $invoice->tax_minor, $invoice->total_minor]);
        $this->assertSame([59000, 59000], [$order->total_minor, (int) $order->items()->sum('total_minor')]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.edited', 'user_id' => $staff->id]);
        $this->get(route('admin.invoices.show', $invoice))->assertSee('₹1,000')->assertSee('Special setup')->assertSee('2027-01-15');

        $paid = $this->pay($order, 'UTR-1006');
        $doc = InvoiceDocument::make($paid);
        $this->assertSame('Special setup', $doc->rows[0]['text'], 'Staff text is kept at payment.');
        $this->assertSame('Thank you', $doc->notes);
        $this->assertSame(100000, Subscription::firstOrFail()->price_minor, 'Renewals keep the agreed price.');
    }

    public function test_payment_opened_before_an_edit_is_held_for_review(): void
    {
        $this->configureRazorpay();
        $order = $this->placeOrder($this->customer());
        $this->get(route('dashboard.orders.show', ['order' => $order, 'gateway' => 'razorpay']))->assertOk();
        $attempt = $order->attempts()->firstOrFail();
        $invoice = $this->invoiceOf($order);
        app(InvoiceService::class)->edit($invoice, ['items' => [$invoice->items()->value('id') => ['amount_minor' => 200000]]], $this->staff());

        $this->postWebhook($this->webhookBody('payment.captured', $attempt->gateway_order_id, 'pay_OLD', $attempt->amount_minor))->assertOk();
        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->assertSame(0, Invoice::where('status', 'paid')->count());
        $this->assertTrue($order->events()->where('message', 'like', '%held for review%')->exists());
    }

    public function test_paid_invoice_accepts_text_and_notes_only_and_gst_invoice_prints_no_note(): void
    {
        $order = $this->placeOrder($this->gstClient());
        $invoice = $this->pay($order, 'UTR-1007');
        $item = $invoice->items()->firstOrFail();
        $this->actingAs($this->staff('billing-staff'))->get(route('admin.invoices.show', $invoice))->assertOk()->assertDontSee('Amount before GST');
        $this->put(route('admin.invoices.update', $invoice), ['items' => [$item->id => ['description' => 'New text', 'amount' => '1']], 'due_at' => '2030-01-01', 'notes' => 'Internal remark'])->assertSessionHas('success');

        $fresh = $invoice->fresh();
        $this->assertSame([118000, $invoice->due_at->toDateString(), 'Internal remark'], [$fresh->total_minor, $fresh->due_at->toDateString(), $fresh->notes]);
        $this->assertNull(InvoiceDocument::make($fresh)->notes);
        $this->actingAs($order->user)->get(route('dashboard.invoices.show', $fresh))->assertSee('New text')->assertDontSee('Internal remark');

        $this->expectException(OrderException::class);
        $fresh->update(['status' => 'cancelled']);
        app(InvoiceService::class)->edit($fresh, ['notes' => 'x'], $this->staff());
    }

    public function test_renewal_period_is_printed_on_the_proforma_and_the_invoice(): void
    {
        Carbon::setTestNow('2026-12-30 08:00:00');
        $this->pay($this->placeOrder($this->customer()), 'UTR-1008');
        Carbon::setTestNow('2027-01-28 08:00:00');
        $this->artisan('billing:run');
        $renewal = Invoice::whereNotNull('subscription_id')->firstOrFail();
        $this->assertStringEndsWith('(30/01/2027 - 27/02/2027)', $renewal->items()->first()->description);
        $paid = $this->pay($renewal->order, 'UTR-1009');
        $this->assertStringEndsWith('(30/01/2027 - 27/02/2027)', $paid->items()->first()->description);
        $this->assertSame('200002', $paid->number);
    }

    public function test_long_text_and_many_lines_still_render(): void
    {
        $invoice = $this->pay($this->placeOrder($this->customer(['name' => str_repeat('Longname', 25)])), 'UTR-'.str_repeat('9', 100));
        app(InvoiceService::class)->edit($invoice, ['notes' => str_repeat('word ', 180), 'items' => [$invoice->items()->value('id') => ['description' => str_repeat('W', 255)]]], $this->staff());
        $this->assertStringStartsWith('%PDF', app(InvoiceService::class)->pdf($invoice->fresh())->output());
    }

    public function test_gst_split_follows_the_state(): void
    {
        $seller = '10BBBBB0000B1Z5';
        $this->assertSame(['cgst' => 50, 'sgst' => 51, 'igst' => 0, 'state' => '10'], GstSplit::for(101, ['billing_state' => 'bihar'], $seller));
        $this->assertSame(101, GstSplit::for(101, ['billing_state' => 'Jammu & Kashmir'], $seller)['igst']);
        $this->assertSame('01', GstSplit::for(101, ['billing_state' => 'Jammu and Kashmir'], $seller)['state']);
        $this->assertSame(101, GstSplit::for(101, ['billing_country' => 'AE'], $seller)['igst']);
        $this->assertSame(0, GstSplit::for(101, [], $seller)['igst']);
        $this->assertNull(GstSplit::for(0, [], $seller));
    }
}
