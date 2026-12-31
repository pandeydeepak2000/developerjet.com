<?php

namespace Tests\Feature;

use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Cookie bar, and no phone number, address or company details on the public site (owner rules 2026-12-30). */
class PublicPrivacyTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private const SECRET = ['company.name' => 'Hidden Company Zed Ltd', 'company.address' => "77 Hidden Street\nZedtown", 'company.gstin' => '22AAAAA0000A1Z5',
        'invoice.normal_address' => '88 Second Street Zedville', 'sales.phone' => '+91 70123 45678', 'billing.payment_instructions' => 'UPI hidden@upi'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
    }

    /** @return list<string> every page of the sitemap plus the public pages that are not in it */
    private function publicPages(): array
    {
        preg_match_all('#<loc>https?://[^/<]+([^<]*)</loc>#', $this->get('/sitemap.xml')->getContent(), $m);

        return array_values(array_unique([...array_map(fn ($p) => $p === '' ? '/' : $p, $m[1]), '/login', '/register', '/forgot-password', '/reset-password/abc', '/cart',
            '/web-dev-pricing', '/services/webdevelopment', '/services/wordpress-plan', '/a-page-that-does-not-exist', '/robots.txt', '/sitemap.xml']));
    }

    public function test_no_public_page_prints_a_phone_number_address_or_company_details(): void
    {
        foreach ([[], self::SECRET] as $settings) {
            foreach ($settings as $key => $value) {
                Setting::set($key, $value);
            }
            $pages = $this->publicPages();
            $this->assertGreaterThan(40, count($pages));
            foreach ($pages as $path) {
                $html = $path === '/robots.txt' ? file_get_contents(public_path('robots.txt')) : $this->get($path)->getContent();
                $this->assertDoesNotMatchRegularExpression('/\btel:|wa\.me|api\.whatsapp|"(telephone|address|streetAddress)"/i', $html, $path);
                $this->assertDoesNotMatchRegularExpression('/(\+91|\b0091)[\s-]?[6-9]\d{4}[\s-]?\d{5}/', $html, $path);
                foreach (['Hidden', 'Zedtown', 'Zedville', '22AAAAA0000A1Z5', '70123', '45678'] as $needle) {
                    $this->assertStringNotContainsString($needle, $html, $path);
                }
            }
        }
        $this->get('/contact')->assertSee('Message Sales on WhatsApp')->assertSee(route('chat.sales'), false);
    }

    public function test_the_repository_ships_no_phone_number_link(): void
    {
        $files = array_merge(glob(public_path('build/assets/*')), glob(resource_path('views/emails/*')), glob(config_path('*.php')), [resource_path('js/app.js')]);
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('/tel:\+?\d|wa\.me\/\d|91[6-9]\d{9}\b/', file_get_contents($file), basename($file));
        }
    }

    public function test_cookie_bar_has_exactly_two_buttons_and_links_the_privacy_policy(): void
    {
        $html = $this->get('/')->getContent();
        $bar = substr($html, strpos($html, 'data-cookie-bar'), 900);
        $bar = substr($bar, 0, strpos($bar, '<script>'));
        $this->assertSame(2, substr_count($bar, '<button'));
        $this->assertStringContainsString('We use cookies to run this website. <a href="'.route('privacy').'#cookies">Privacy policy</a>', $bar);
        $this->assertStringContainsString('>Reject all cookies</button>', $bar);
        $this->assertStringContainsString('>Accept all cookies</button>', $bar);
        $this->assertStringContainsString('path=/; max-age=31536000; SameSite=Lax', $html);
        $this->assertStringContainsString("'; Secure'", $html);
        $this->get('/privacy')->assertSee('id="cookies"', false)->assertSee('90 days');
    }

    public function test_contact_buttons_stay_off_until_the_sales_number_is_saved(): void
    {
        $this->get('/contact')->assertOk()->assertDontSee('WhatsApp');
        $this->get('/')->assertDontSee('chat/sales', false);
        $this->get('/chat/sales')->assertRedirect(route('contact'));
    }
}
