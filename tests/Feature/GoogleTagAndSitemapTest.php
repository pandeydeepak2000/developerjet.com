<?php

namespace Tests\Feature;

use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/**
 * Google tag GTM-WDGFNR66 and sitemap.xml for Search Console (owner request 2026-11-30).
 */
class GoogleTagAndSitemapTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private const TAG = 'https://www.googletagmanager.com/gtm.js?id=GTM-WDGFNR66';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
    }

    public function test_tag_is_on_public_and_customer_pages_of_the_live_site_only(): void
    {
        // Local / test copies never send visits to the real property.
        $this->get('/')->assertOk()->assertDontSee('googletagmanager.com', false);

        config(['app.env' => 'production']);
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertSame(1, substr_count($home, self::TAG));
        $this->assertDoesNotMatchRegularExpression('#<(script|iframe|img|link)[^>]+google#i', $home, 'Nothing loads from Google by itself.');
        $this->assertStringContainsString('if (/(?:^|; )dj_cookies=accepted/.test(document.cookie)) window.djLoadTag();', $home);
        $this->assertLessThan(strpos($home, '</head>'), strpos($home, self::TAG), 'In the <head>.');
        $this->get('/plans')->assertSee(self::TAG, false);
        $this->get('/login')->assertSee(self::TAG, false);

        $customer = $this->customer();
        $this->actingAs($customer, 'web')->get(route('dashboard'))->assertOk()->assertSee(self::TAG, false);

        // Never on admin or staff pages.
        $this->actingAs($this->staff())->get(route('admin.dashboard'))->assertOk()->assertDontSee('googletagmanager.com', false);
    }

    public function test_admin_can_change_or_switch_off_the_tag(): void
    {
        config(['app.env' => 'production']);
        $admin = $this->staff();
        $this->actingAs($admin)->get(route('admin.settings.edit', ['tab' => 'business']))->assertOk()
            ->assertSee('Google Analytics &amp; Search Console', false)->assertSee('GTM-WDGFNR66');

        $this->put(route('admin.settings.update'), ['section' => 'analytics', 'analytics__google_tag_enabled' => 1, 'analytics__google_tag_id' => 'bad id"><script>'])
            ->assertSessionHasErrors('analytics__google_tag_id');
        $this->put(route('admin.settings.update'), ['section' => 'analytics', 'analytics__google_tag_enabled' => 1, 'analytics__google_tag_id' => 'G-ABC123XYZ9'])
            ->assertSessionHasNoErrors();
        $this->get('/')->assertSee('gtm.js?id=G-ABC123XYZ9', false);

        $this->put(route('admin.settings.update'), ['section' => 'analytics', 'analytics__google_tag_id' => 'G-ABC123XYZ9']); // switch unticked
        $this->assertFalse(Setting::bool('analytics.google_tag_enabled', true));
        $this->get('/')->assertDontSee('googletagmanager.com', false);
    }

    public function test_sitemap_lists_public_pages_and_published_docs_only(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'Valid XML.');
        $locs = [];
        foreach ($xml->url as $url) {
            $locs[] = (string) $url->loc;
        }

        foreach ([url('/'), route('plans'), route('n8n'), route('product.show', 'ai-complete-bundle'), route('docs.index'), route('privacy')] as $expected) {
            $this->assertContains($expected, $locs);
        }
        $this->assertTrue(collect($locs)->contains(fn ($l) => str_contains($l, '/docs/')), 'Published help articles are listed.');
        $this->assertSame(count($locs), count(array_unique($locs)));

        foreach ($locs as $loc) {
            $this->assertDoesNotMatchRegularExpression('#^https?://[^/]+/(dashboard|admin|staff|checkout|cart|login|register)\b#', $loc);
        }
        // AI All-Access is hidden for now, so neither its page nor its article is listed.
        $this->assertNotContains(route('ai-all-access'), $locs);
        $this->assertNotContains(route('docs.show', 'ai-all-access'), $locs);

        // Every listed page really opens.
        foreach ($locs as $loc) {
            $this->get(parse_url($loc, PHP_URL_PATH) ?: '/')->assertOk();
        }

        $this->assertStringContainsString('Sitemap: https://developerjet.com/sitemap.xml', file_get_contents(public_path('robots.txt')));
    }

    public function test_search_console_verification_file_is_public(): void
    {
        $this->assertSame('google-site-verification: googleaaca6daebf30f394.html', trim(file_get_contents(public_path('googleaaca6daebf30f394.html'))));
    }
}
