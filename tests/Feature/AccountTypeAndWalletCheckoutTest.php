<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/**
 * Owner request 2026-11-30: no AmbitionHost branding on the site, Personal / Business sign-up (GSTIN required for a
 * business in India, optional tax / VAT ID elsewhere) and wallet as the default checkout payment with "Add funds".
 */
class AccountTypeAndWalletCheckoutTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        Mail::fake();
    }

    private function register(array $overrides = [])
    {
        return $this->post('/register', $overrides + [
            'name' => 'Asha Dev',
            'email' => 'asha@example.com',
            'phone_country' => '+91',
            'phone' => '98765 43210',
            'password' => 'Secret-1234567',
            'password_confirmation' => 'Secret-1234567',
        ]);
    }

    public function test_public_pages_and_emails_carry_no_ambitionhost_branding(): void
    {
        foreach (['/', '/about', '/plans', '/register'] as $path) {
            $this->assertStringNotContainsStringIgnoringCase('AmbitionHost', $this->get($path)->assertOk()->getContent(), $path);
        }
        $this->assertStringNotContainsStringIgnoringCase('AmbitionHost', view('emails.templated', ['bodyText' => 'Hello'])->render());
    }

    public function test_register_page_offers_personal_and_business_accounts(): void
    {
        $this->get('/register')->assertOk()
            ->assertSee('name="account_type" value="personal"', false)
            ->assertSee('name="account_type" value="business"', false)
            ->assertSee('GST / VAT / Tax ID')
            ->assertSee('name="tax_number"', false)
            ->assertDontSee('name="gstin"', false);
    }

    public function test_personal_account_is_the_default_and_stores_no_company(): void
    {
        $this->register()->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertSame('personal', $user->account_type);
        $this->assertNull($user->billing_company);
        $this->assertNull($user->gstin);
    }

    public function test_business_account_in_india_needs_a_valid_gstin(): void
    {
        $this->register(['account_type' => 'business', 'billing_company' => 'Asha Labs', 'billing_country' => 'IN'])
            ->assertSessionHasErrors(['gstin' => 'A GST / VAT / Tax ID is required for a business account in India (your 15-character GSTIN).']);
        $this->register(['account_type' => 'business', 'billing_company' => 'Asha Labs', 'billing_country' => 'IN', 'gstin' => 'NOTAGSTIN'])
            ->assertSessionHasErrors('gstin');
        $this->register(['account_type' => 'business', 'billing_country' => 'IN', 'gstin' => '27ABCDE1234F1Z5'])
            ->assertSessionHasErrors('billing_company');
        $this->assertSame(0, User::count());

        // The form sends one field, tax_number; for India it is stored as the GSTIN.
        $this->register(['account_type' => 'business', 'billing_company' => 'Asha Labs', 'billing_country' => 'IN', 'tax_number' => '27abcde 1234f1z5'])
            ->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertSame(['business', 'Asha Labs', 'IN', '27ABCDE1234F1Z5', null], [$user->account_type, $user->billing_company, $user->billing_country, $user->gstin, $user->tax_id]);
    }

    public function test_business_account_outside_india_has_an_optional_tax_id(): void
    {
        $this->register(['account_type' => 'business', 'billing_company' => 'Acme Ltd', 'billing_country' => 'GB', 'gstin' => '27ABCDE1234F1Z5'])
            ->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertSame(['business', 'GB', null, null], [$user->account_type, $user->billing_country, $user->gstin, $user->tax_id]);

        $this->post('/logout');
        $this->register(['email' => 'vat@example.com', 'account_type' => 'business', 'billing_company' => 'Acme GmbH', 'billing_country' => 'DE', 'tax_number' => 'de 123456789'])
            ->assertRedirect(route('verification.notice'));
        $this->assertSame('DE123456789', User::where('email', 'vat@example.com')->value('tax_id'));
    }

    public function test_business_profile_in_india_cannot_drop_its_gstin_and_tax_id_reaches_the_invoice_snapshot(): void
    {
        $user = $this->customer();
        $user->forceFill(['account_type' => 'business', 'billing_company' => 'Asha Labs', 'billing_country' => 'IN', 'gstin' => '27ABCDE1234F1Z5'])->save();
        $address = ['billing_company' => 'Asha Labs', 'billing_address' => '1 Road', 'billing_city' => 'Pune', 'billing_state' => 'MH', 'billing_postcode' => '411001'];

        $this->actingAs($user)->put(route('dashboard.profile.billing'), $address + ['billing_country' => 'IN', 'gstin' => ''])
            ->assertSessionHasErrors('gstin', null, 'billing');
        $this->assertSame('27ABCDE1234F1Z5', $user->fresh()->gstin);

        $this->put(route('dashboard.profile.billing'), $address + ['billing_country' => 'AE', 'tax_number' => 'TRN-100200300'])->assertSessionHasNoErrors();
        $fresh = $user->fresh();
        $this->assertSame(['AE', null, 'TRN-100200300'], [$fresh->billing_country, $fresh->gstin, $fresh->tax_id]);

        $this->approve('hermes-cli-launch', 1000);
        app(WalletService::class)->credit($fresh, 200000, 'admin_adjustment', 'adj:t', 'Test');
        $order = $this->placeOrder($fresh, 'hermes-cli-launch', 'tok-tax', ['payment_method' => 'wallet']);
        $this->assertSame('TRN-100200300', $order->customer_snapshot['tax_id']);
        $this->assertSame('business', $order->customer_snapshot['account_type']);
    }

    public function test_checkout_selects_the_wallet_by_default(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $this->configureRazorpay();
        $user = $this->customer();
        app(WalletService::class)->credit($user, 500000, 'admin_adjustment', 'adj:1', 'Test');
        $this->actingAs($user)->post('/cart', ['plan' => 'hermes-cli-launch', 'billing_interval' => 'monthly']);

        $html = $this->get('/checkout')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="wallet" data-pay-route="wallet"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-wallet-short(?![-\w])/', $html);
        $this->assertStringNotContainsString('data-wallet-short-note', $html);
        $this->assertLessThan(strpos($html, 'value="razorpay"'), strpos($html, 'value="wallet"'), 'Wallet is listed first.');
        $this->assertStringContainsString('covers this order', $html);
        $this->assertStringNotContainsString('#add-funds', Str::between($html, 'data-pay-options', '</aside>'));
    }

    public function test_short_wallet_shows_add_funds_and_cannot_place_a_wallet_order(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $this->configureRazorpay();
        $user = $this->customer();
        app(WalletService::class)->credit($user, 30000, 'admin_adjustment', 'adj:2', 'Test'); // ₹300 of ₹1,000
        $this->actingAs($user)->post('/cart', ['plan' => 'hermes-cli-launch', 'billing_interval' => 'monthly']);

        $this->get('/checkout')->assertOk()
            ->assertSee('data-wallet-short', false)
            ->assertSee('Add funds')
            ->assertSee('₹700 more needed')
            ->assertSee('data-wallet-short disabled', false)
            ->assertSee(route('dashboard.wallet', ['amount' => 700]).'#add-funds', false);

        $this->withSession(['checkout_token' => 'tok-short'])->post('/checkout', ['accept_terms' => 1, 'payment_method' => 'wallet'])
            ->assertSessionHas('error', 'Your wallet balance is not enough for this order. Add funds to your wallet, or choose online payment.');
        $this->assertSame(0, Order::count());
        $this->assertSame(30000, app(WalletService::class)->walletFor($user)->balance_minor);

        // The wallet page opens on the add-funds form with the missing amount filled in.
        $this->get(route('dashboard.wallet', ['amount' => 700]))->assertOk()->assertSee('id="add-funds"', false)->assertSee('value="700"', false);

        // Online payment still works.
        $this->withSession(['checkout_token' => 'tok-online'])->post('/checkout', ['accept_terms' => 1, 'payment_method' => 'razorpay']);
        $this->assertSame(1, Order::count());
    }
}
