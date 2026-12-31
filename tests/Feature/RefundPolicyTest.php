<?php

namespace Tests\Feature;

use App\Models\DocArticle;
use App\Models\Plan;
use App\Models\ProductCategory;
use App\Support\RefundPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** The owner's VPS refund rule (2026-12-31) reads the same on every page that mentions it. */
class RefundPolicyTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
    }

    public function test_the_vps_rule_is_on_the_refund_page_the_terms_and_the_home_faq(): void
    {
        foreach (['/refund', '/terms', '/'] as $path) {
            $this->get($path)->assertOk()->assertSee(RefundPolicy::VPS);
        }
    }

    public function test_every_vps_product_page_answers_the_refund_question(): void
    {
        $checked = 0;
        foreach (config('product_pages') as $slug => $page) {
            $category = ProductCategory::where('slug', $page['category'])->first();
            if (! $category?->plans()->where('is_active', true)->where('kind', 'hosting')->exists()) {
                continue;
            }
            $this->get('/'.$slug)->assertOk()->assertSee(RefundPolicy::VPS_QUESTION)->assertSee(RefundPolicy::VPS);
            $checked++;
        }
        $this->assertGreaterThanOrEqual(7, $checked);
    }

    public function test_the_refund_page_lists_the_vps_products_of_the_live_catalogue(): void
    {
        $products = RefundPolicy::vpsProducts();
        $this->assertNotEmpty($products);
        $response = $this->get('/refund');
        foreach ($products as $name) {
            $response->assertSee($name);
        }

        $category = ProductCategory::where('slug', 'n8n')->firstOrFail();
        $category->update(['name' => 'Renamed VPS product']);
        $this->get('/refund')->assertSee('Renamed VPS product');
        $category->update(['is_active' => false]);
        $this->get('/refund')->assertDontSee('Renamed VPS product');

        // Services and AI credit plans do not run on a VPS, so the rule does not name them.
        $other = Plan::where('kind', '!=', 'hosting')->with('category')->get()->pluck('category.name')->unique();
        $this->assertNotEmpty($other);
        $this->assertSame([], $other->intersect(RefundPolicy::vpsProducts())->values()->all());
    }

    public function test_checkout_shows_the_rule_beside_the_terms_checkbox(): void
    {
        $this->approve('hermes-cli-launch');
        $this->actingAs($this->customer());
        $this->post('/cart', ['plan' => 'hermes-cli-launch', 'billing_interval' => 'monthly']);

        $html = $this->get('/checkout')->assertOk()->assertSee(RefundPolicy::VPS)->getContent();
        $this->assertMatchesRegularExpression('#name="accept_terms".*?</label>\s*<p[^>]*>'.preg_quote(e(RefundPolicy::VPS), '#').'#s', $html);
    }

    public function test_the_help_article_agrees(): void
    {
        $body = DocArticle::where('slug', 'cart-and-checkout')->value('body');
        $this->assertStringContainsString('non-refundable once your VPS is active', $body);
        $this->assertStringContainsString('you can get a full refund: open a Billing ticket or contact Sales', $body);
    }
}
