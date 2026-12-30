<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\WalletService;
use App\Support\Analytics;
use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/**
 * SEO/conversion checklist P0 (2026-12-19): canonical, robots, sharing cards, JSON-LD (Organization, Breadcrumb,
 * Product/Offer, FAQPage), robots.txt, floating WhatsApp button, footer business details and dataLayer events.
 */
class SeoAndConversionTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
    }

    /** All JSON-LD blocks of a page, decoded. */
    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $m[1]);
    }

    private function ofType(array $blocks, string $type): ?array
    {
        foreach ($blocks as $b) {
            if (($b['@type'] ?? null) === $type) {
                return $b;
            }
            foreach ($b['@graph'] ?? [] as $g) {
                if (($g['@type'] ?? null) === $type) {
                    return $g;
                }
            }
        }

        return null;
    }

    public function test_public_pages_have_one_canonical_on_the_main_domain_and_sharing_cards(): void
    {
        $html = $this->get('/n8n?utm_source=newsletter')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'rel="canonical"'));
        $this->assertStringContainsString('<link rel="canonical" href="https://developerjet.com/n8n">', $html, 'Query strings are dropped.');
        $this->assertStringContainsString('<meta property="og:url" content="https://developerjet.com/n8n">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://developerjet.com/images/og-default.png">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        $this->assertSame(1, substr_count($html, '<title>'));
        $this->assertSame(1, substr_count($html, '<meta name="description"'));
        $this->assertStringNotContainsString('name="robots"', $html);
        $this->assertFileExists(public_path('images/og-default.png'));
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path('images/og-default.png')), 0, 2));

        $this->assertStringContainsString('<link rel="canonical" href="https://developerjet.com/">', $this->get('/')->getContent());
    }

    public function test_private_and_internal_pages_are_noindex_without_a_canonical(): void
    {
        foreach (['/cart', '/login', '/register', '/forgot-password', '/web-dev-pricing', '/services/wordpress-plan', '/services/webdevelopment'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html, $path);
            $this->assertStringNotContainsString('rel="canonical"', $html, $path);
        }

        foreach (['/', '/plans', '/n8n', '/hermes', '/hermes-cli', '/openclaw', '/claude-code', '/docker-vps', '/contact', '/business-automation'] as $path) {
            $this->assertStringNotContainsString('noindex', $this->get($path)->assertOk()->getContent(), $path);
        }
    }

    public function test_robots_txt_blocks_account_pages_but_not_marketing_pages(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));
        foreach (['/cart', '/checkout', '/login', '/register', '/dashboard'] as $path) {
            $this->assertMatchesRegularExpression('#^Disallow: '.preg_quote($path, '#').'$#m', $robots);
        }
        $this->assertDoesNotMatchRegularExpression('#^Disallow: /$#m', $robots);
        $this->assertStringNotContainsString('/staff', $robots, 'Never advertise the staff portal.');
        $this->assertStringContainsString('Sitemap: https://developerjet.com/sitemap.xml', $robots);
    }

    public function test_home_has_organization_schema_and_inner_pages_have_breadcrumbs(): void
    {
        Setting::set('company.email', 'billing@example.test');
        $org = $this->ofType($this->jsonLd($this->get('/')->getContent()), 'Organization');

        $this->assertSame('DeveloperJet', $org['name']);
        $this->assertSame('https://developerjet.com/images/logo.png', $org['logo']);
        $this->assertSame('+917688855600', $org['contactPoint'][0]['telephone']);
        $this->assertSame('billing@example.test', $org['email']);
        $this->assertArrayNotHasKey('sameAs', $org, 'No social links until the owner confirms them.');

        $crumbs = $this->ofType($this->jsonLd($this->get('/contact')->getContent()), 'BreadcrumbList');
        $this->assertSame('Home', $crumbs['itemListElement'][0]['name']);
        $this->assertSame('https://developerjet.com/contact', $crumbs['itemListElement'][1]['item']);
    }

    public function test_product_schema_lists_only_published_inr_prices(): void
    {
        $product = $this->ofType($this->jsonLd($this->get('/n8n')->getContent()), 'Product');
        $this->assertNotNull($product);
        $this->assertNotEmpty($product['offers']);
        foreach ($product['offers'] as $offer) {
            $this->assertSame('INR', $offer['priceCurrency']);
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $offer['price']);
        }

        // OpenClaw plans have no published price yet: no Product/Offer markup at all.
        $this->assertNull($this->ofType($this->jsonLd($this->get('/openclaw')->getContent()), 'Product'));
    }

    public function test_faq_schema_matches_the_visible_questions(): void
    {
        $html = $this->get('/n8n')->assertOk()->getContent();
        $faq = $this->ofType($this->jsonLd($html), 'FAQPage');

        $this->assertNotNull($faq);
        $this->assertSame(substr_count($html, 'class="dj-faq__item"'), count($faq['mainEntity']));
        $first = $faq['mainEntity'][0];
        $this->assertSame('Question', $first['@type']);
        $this->assertStringNotContainsString('<', $first['name'].$first['acceptedAnswer']['text']);
        $this->assertStringContainsString(e($first['name']), $html, 'The question is shown on the page.');
        $this->assertSame(1, substr_count($html, '"FAQPage"'));

        // Pages without FAQs get none.
        $this->assertStringNotContainsString('FAQPage', $this->get('/contact')->getContent());
    }

    public function test_whatsapp_button_names_the_product_and_is_hidden_at_checkout(): void
    {
        $html = $this->get('/n8n')->getContent();
        $this->assertStringContainsString('data-wa-float', $html);
        $this->assertStringContainsString(rawurlencode('Hi DeveloperJet, I would like to know more about n8n Automation Hosting.'), $html);

        $this->assertStringContainsString(rawurlencode('know more about Claude Code Hosting.'), $this->get('/claude-code')->getContent());
        $this->assertStringContainsString(rawurlencode('know more about your plans.'), $this->get('/plans')->getContent());

        $this->approve('hermes-cli-launch', 1000);
        $this->actingAs($this->customer(), 'web')->post('/cart', ['plan' => 'hermes-cli-launch', 'billing_interval' => 'monthly']);
        $this->assertStringNotContainsString('data-wa-float', $this->get('/checkout')->assertOk()->getContent());
    }

    public function test_footer_shows_business_details_only_once_they_are_set(): void
    {
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('href="tel:+917688855600"', $html);
        $this->assertStringNotContainsString('GSTIN', $html);

        Setting::set('company.gstin', '22AAAAA0000A1Z5');
        Setting::set('company.address', 'Test City, India');
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('GSTIN: 22AAAAA0000A1Z5', $html);
        $this->assertStringContainsString('Test City, India', $html);
    }

    public function test_add_to_cart_begin_checkout_and_purchase_reach_the_data_layer_once(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $user = $this->customer();
        app(WalletService::class)->credit($user, 500000, 'admin_adjustment', 'adj:seo', 'Test');

        $this->actingAs($user, 'web')->post('/cart', ['plan' => 'hermes-cli-launch', 'billing_interval' => 'monthly'])->assertRedirect(route('cart.index'));
        $cart = $this->get('/cart')->getContent();
        $this->assertStringContainsString('"event":"add_to_cart"', $cart);
        $this->assertStringContainsString('"item_id":"hermes-cli-launch"', $cart);
        $this->assertStringContainsString('"value":1000', $cart);
        $this->assertStringNotContainsString('add_to_cart', $this->get('/cart')->getContent(), 'Pushed only once.');

        $this->assertStringContainsString('"event":"begin_checkout"', $this->get('/checkout')->getContent());

        $this->withSession(['checkout_token' => 'tok-seo'])->post('/checkout', ['accept_terms' => 1, 'payment_method' => 'wallet']);
        $order = Order::where('user_id', $user->id)->firstOrFail();
        $this->assertNotSame('pending_payment', $order->status);

        $page = $this->get(route('dashboard.orders.show', $order))->assertOk()->getContent();
        $this->assertStringContainsString('"event":"purchase"', $page);
        $this->assertStringContainsString('"transaction_id":"'.$order->number.'"', $page);
        preg_match_all('/window\.dataLayer\.push\((.*?)\);/', $page, $pushes);
        $this->assertStringNotContainsString($user->email, implode('', $pushes[1]), 'No personal data in events.');
        $this->assertStringNotContainsString($user->name, implode('', $pushes[1]));

        // A repeated report for the same order is ignored.
        Analytics::purchase($order);
        $this->assertSame([], Analytics::pull());
    }

    public function test_sign_up_event_is_pushed_after_registration(): void
    {
        $this->post('/register', [
            'name' => 'Asha Dev', 'email' => 'asha@example.com', 'phone_country' => '+91', 'phone' => '98765 43210',
            'password' => 'Secret-1234567', 'password_confirmation' => 'Secret-1234567',
        ])->assertRedirect(route('verification.notice'));

        $this->assertStringContainsString('"event":"sign_up"', $this->get(route('verification.notice'))->getContent());
    }

    public function test_conversion_clicks_are_tracked_in_the_front_end_script(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));
        foreach (['whatsapp_click', 'phone_click', 'email_click'] as $event) {
            $this->assertStringContainsString("'{$event}'", $js);
        }
    }
}
