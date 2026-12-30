<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\ProductCategory;
use App\Services\OrderService;
use Database\Seeders\AgentHostingCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

class AgentHostingCatalogTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
    }

    public function test_agent_tiers_match_the_owner_published_names_resources_and_prices(): void
    {
        $this->seed(AgentHostingCatalogSeeder::class);

        // Same names as the AmbitionHost AI Agent VPS page (owner decision 2026-12-03).
        $expected = [
            'hermes-cli' => ['Maple', 'Aurora', 'Edge', 'Rise', 'Boost'],
            'hermes-workspace' => ['Aurora', 'Edge', 'Rise', 'Boost', 'Prime', 'Power'],
            'n8n' => ['Maple', 'Aurora', 'Edge', 'Rise', 'Boost', 'Prime', 'Power'],
            'openclaw' => ['Maple', 'Aurora', 'Edge', 'Rise', 'Boost', 'Prime'],
        ];
        foreach ($expected as $family => $names) {
            $plans = Plan::active()->whereHas('category', fn ($q) => $q->where('slug', $family))->orderBy('sort_order')->get();
            $this->assertSame($names, $plans->pluck('name')->all(), $family);
            $this->assertSame(array_map(fn ($n) => $family.'-'.strtolower($n), $names), $plans->pluck('slug')->all(), $family);
        }

        // n8n "Edge" is the 4 vCPU / 8 GB Edge size at the owner's price.
        $flow = Plan::where('slug', 'n8n-edge')->with('resourceProfile')->firstOrFail();
        $this->assertSame('Edge', $flow->name);
        $this->assertSame(154900, $flow->priceFor('monthly'));
        $this->assertSame(154900 * 12, $flow->priceFor('yearly'));
        $this->assertSame([4, 8, 100, 'NVMe'], [$flow->resourceProfile->vcpu, $flow->resourceProfile->ram_gb, $flow->resourceProfile->disk_gb, $flow->resourceProfile->disk_type]);
        $this->assertTrue($flow->isApproved());

        // Workspace never starts below 6 GB RAM; Hermes CLI is not sold on the huge tiers.
        $this->assertSame(6, Plan::where('slug', 'hermes-workspace-aurora')->firstOrFail()->resourceProfile->ram_gb);
        $this->assertNull(Plan::where('slug', 'hermes-workspace-maple')->first());
        $this->assertNull(Plan::where('slug', 'hermes-cli-infinity')->first());

        $docker = Plan::active()->whereHas('category', fn ($q) => $q->where('slug', 'docker-vps'))->orderBy('sort_order')->get();
        $this->assertSame(['Nano', 'Micro', 'Mini', 'Standard', 'Pro', 'Max', 'Mega'], $docker->pluck('name')->all());
        $this->assertSame('unmanaged', $docker->first()->access_model);
        $this->assertSame(42800, $docker->first()->priceFor('monthly'));

        // Placeholder plans that nobody ordered are hidden.
        $this->assertFalse((bool) Plan::where('slug', 'hermes-cli-launch')->value('is_active'));
        $this->assertFalse((bool) Plan::where('slug', 'docker-vps-a')->value('is_active'));
    }

    public function test_developerjet_prices_sit_about_ten_percent_above_ambitionhost_and_old_prices_move_up(): void
    {
        $expected = ['maple' => 799, 'aurora' => 1199, 'edge' => 1549, 'rise' => 2549, 'boost' => 3449,
            'prime' => 4599, 'power' => 5799, 'ultra' => 7849, 'titan' => 10999, 'infinity' => 16549];
        foreach (AgentHostingCatalogSeeder::AGENT_TIERS as $tier => $row) {
            $ambition = AgentHostingCatalogSeeder::AMBITIONHOST_MONTHLY[$tier];
            $this->assertSame($expected[$tier], $row[6], $tier);
            // Owner decision 2026-12-08: Aurora alone is sold below the AmbitionHost price.
            if ($tier !== 'aurora') {
                $this->assertGreaterThan($ambition, $row[6], "{$tier} costs more on DeveloperJet than on AmbitionHost");
            }
            $this->assertLessThanOrEqual(ceil($ambition * 1.15), $row[6], "{$tier} is only about 10% more (rounded up to 49/99)");
        }

        // A live database seeded before 2026-12-03 still has the AmbitionHost prices.
        $this->seed(AgentHostingCatalogSeeder::class);
        $set = function (string $slug, int $monthly, ?int $yearly) {
            $plan = Plan::where('slug', $slug)->firstOrFail();
            $plan->prices()->where('billing_interval', 'monthly')->update(['amount_minor' => $monthly * 100]);
            $plan->prices()->where('billing_interval', 'yearly')->update(['amount_minor' => $yearly === null ? null : $yearly * 100]);
        };
        $set('n8n-maple', 699, 699 * 12);
        $set('hermes-workspace-power', 5249, 5249 * 12);
        $set('ai-complete-bundle-ultra', 7099, 7099 * 12);
        $set('nodejs-hosting-edge', 1399, 1399 * 12);
        $set('openclaw-prime', 4500, 4500 * 12);  // an admin's own price
        $set('n8n-edge', 1399, 15000);             // admin changed the yearly price

        $this->seed(AgentHostingCatalogSeeder::class);
        $price = fn (string $slug, string $interval = 'monthly') => Plan::with('prices')->where('slug', $slug)->firstOrFail()->priceFor($interval);

        $this->assertSame(79900, $price('n8n-maple'));
        $this->assertSame(79900 * 12, $price('n8n-maple', 'yearly'));
        $this->assertSame(579900, $price('hermes-workspace-power'));
        $this->assertSame(784900, $price('ai-complete-bundle-ultra'));
        $this->assertSame(154900, $price('nodejs-hosting-edge'));
        $this->assertSame(450000, $price('openclaw-prime'), 'Admin price kept.');
        $this->assertSame(139900, $price('n8n-edge'), 'Edited plan left alone.');

        // Running it again changes nothing.
        $this->seed(AgentHostingCatalogSeeder::class);
        $this->assertSame(79900, $price('n8n-maple'));

        $this->get('/n8n')->assertOk()->assertSee('₹799')->assertDontSee('₹699');
    }

    public function test_seeder_never_overwrites_admin_edits_and_is_idempotent(): void
    {
        $this->seed(AgentHostingCatalogSeeder::class);
        Plan::where('slug', 'n8n-maple')->update(['name' => 'Maple Special']);
        $this->seed(AgentHostingCatalogSeeder::class);

        $this->assertSame('Maple Special', Plan::where('slug', 'n8n-maple')->value('name'));
        $this->assertSame(7, Plan::whereHas('category', fn ($q) => $q->where('slug', 'n8n'))->where('is_active', true)->count());
    }

    public function test_more_than_three_plans_render_as_an_arrow_carousel_with_deep_link_anchors(): void
    {
        $this->seed(AgentHostingCatalogSeeder::class);

        $this->get('/n8n')->assertOk()
            ->assertSee('data-plan-carousel', false)
            ->assertSee('7 plans')
            ->assertSee('data-billing-toggle="annual"', false)
            ->assertSee('₹18,588 billed for 12 months')
            ->assertDontSee('Save ₹0')
            ->assertSee('id="plan-n8n-edge"', false)
            ->assertSee('Next plans');
        $this->get('/docker-vps')->assertOk()->assertSee('data-plan-carousel', false)->assertSee('7 plans');
    }

    public function test_product_specific_names_from_before_2026_12_03_become_tier_names_and_unused_sizes_are_hidden(): void
    {
        // A live database still has the 2026-11-24 names (Trigger, Spark, Scout…), plus a size n8n no longer sells.
        $this->seed(AgentHostingCatalogSeeder::class);
        foreach (['n8n-maple' => 'Trigger', 'n8n-aurora' => 'Node', 'hermes-cli-edge' => 'Drive', 'openclaw-prime' => 'Commander', 'hermes-workspace-power' => 'Enterprise'] as $slug => $old) {
            Plan::where('slug', $slug)->update(['name' => $old]);
        }
        Plan::where('slug', 'openclaw-rise')->update(['name' => 'OpenClaw Team']); // an admin's own name
        $category = ProductCategory::where('slug', 'n8n')->firstOrFail();
        Plan::create(['slug' => 'n8n-ultra', 'name' => 'Ultra', 'product_category_id' => $category->id, 'is_active' => true, 'is_purchasable' => true, 'price_status' => 'approved']);

        $this->seed(AgentHostingCatalogSeeder::class);

        $name = fn (string $slug) => Plan::where('slug', $slug)->value('name');
        $this->assertSame(['Maple', 'Aurora', 'Edge', 'Prime', 'Power'], array_map($name, ['n8n-maple', 'n8n-aurora', 'hermes-cli-edge', 'openclaw-prime', 'hermes-workspace-power']));
        $this->assertSame('OpenClaw Team', $name('openclaw-rise'), 'An admin-chosen name is kept.');
        $this->assertFalse((bool) Plan::where('slug', 'n8n-ultra')->value('is_active'));

        $this->get('/n8n')->assertOk()->assertSee('Aurora')->assertDontSee('Trigger');
    }

    public function test_visitors_from_an_ambitionhost_plan_card_see_that_plan_named_and_highlighted(): void
    {
        $this->seed(AgentHostingCatalogSeeder::class);

        $html = $this->get('/n8n?utm_source=ambitionhost&utm_medium=referral&utm_campaign=agent_vps&plan=n8n-aurora')->assertOk()
            ->assertSee('You chose <strong>Aurora</strong> on AmbitionHost', false)
            ->assertSee('4 vCPU · 6 GB RAM · 80 GB SSD')
            ->assertSee('at ₹1,199 / month', false)
            ->assertSee('href="#plan-n8n-aurora"', false)
            ->assertSee('Your AmbitionHost choice')
            ->getContent();
        $this->assertSame(1, substr_count($html, 'dj-plan--selected'));
        $this->assertMatchesRegularExpression('/dj-plan--selected"[^>]*>\s*<header[^>]*>\s*<p class="dj-plan__chosen">Your AmbitionHost choice<\/p>\s*<h3[^>]*id="plan-n8n-aurora"/', $html);

        $this->get('/openclaw?utm_source=ambitionhost&plan=openclaw-prime')->assertOk()->assertSee('You chose <strong>Prime</strong> on AmbitionHost', false)->assertSee('₹4,599');
        $this->get('/ai-complete-bundle?utm_source=ambitionhost&plan=ai-complete-bundle')->assertOk()->assertSee('You chose <strong>Power</strong> on AmbitionHost', false);

        // No note without the AmbitionHost source, for another product's plan, or for an unknown plan.
        foreach (['/n8n', '/n8n?plan=n8n-aurora', '/n8n?utm_source=ambitionhost&plan=openclaw-prime', '/n8n?utm_source=ambitionhost&plan=<script>'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('on AmbitionHost', false)->assertDontSee('dj-plan--selected', false);
        }
    }

    public function test_order_lines_name_the_product_because_plan_names_are_shared(): void
    {
        $this->seed(AgentHostingCatalogSeeder::class);
        $plan = Plan::with('prices', 'category')->where('slug', 'openclaw-aurora')->firstOrFail();

        $lines = app(OrderService::class)->computeLines(['lines' => [[
            'plan' => $plan, 'price_minor' => $plan->priceFor('monthly'), 'interval' => 'monthly', 'addons' => [],
        ]]]);

        $this->assertSame('OpenClaw Hosting — Aurora', $lines['lines'][0]['name']);
        $this->assertSame('OpenClaw Hosting — Aurora', $lines['lines'][0]['item']['name']);
    }

    public function test_ai_complete_bundle_has_prime_power_and_ultra_plans_at_the_owner_prices(): void
    {
        $this->seed(AgentHostingCatalogSeeder::class);

        $plans = Plan::active()->with('resourceProfile', 'prices')
            ->whereHas('category', fn ($q) => $q->where('slug', 'ai-complete-bundle'))->orderBy('sort_order')->get();
        $this->assertSame(['Prime', 'Power', 'Ultra'], $plans->pluck('name')->all());
        $this->assertSame(['ai-complete-bundle-prime', 'ai-complete-bundle', 'ai-complete-bundle-ultra'], $plans->pluck('slug')->all());
        $this->assertSame([459900, 579900, 784900], $plans->map(fn ($p) => $p->priceFor('monthly'))->all());
        $this->assertSame([459900 * 12, 579900 * 12, 784900 * 12], $plans->map(fn ($p) => $p->priceFor('yearly'))->all());
        $this->assertSame([[10, 24, 300], [12, 32, 400], [16, 48, 500]], $plans->map(fn ($p) => [$p->resourceProfile->vcpu, $p->resourceProfile->ram_gb, $p->resourceProfile->disk_gb])->all());
        $this->assertSame(['Room for a growing stack', 'More memory for your tools', 'Expand your possibilities'], $plans->pluck('tagline')->all());
        foreach ($plans as $plan) {
            $this->assertTrue($plan->isApproved());
            $this->assertTrue($plan->canBePurchased());
        }
        $this->assertTrue((bool) $plans[1]->is_featured);

        $this->get('/ai-complete-bundle')->assertOk()
            ->assertSee(['₹4,599', '₹5,799', '₹7,849'])
            ->assertSee('dj-plan-grid--3', false)
            ->assertSee('data-billing-toggle="annual"', false)
            ->assertSee('48 GB')
            ->assertDontSee('₹5,999')
            ->assertDontSee('data-plan-carousel', false);

        // An admin's own price is never overwritten by re-running the seeder.
        $power = $plans[1];
        $power->prices()->where('billing_interval', 'monthly')->update(['amount_minor' => 700000]);
        $this->seed(AgentHostingCatalogSeeder::class);
        $this->assertSame(700000, $power->fresh()->priceFor('monthly'));
        $this->assertSame(3, Plan::active()->whereHas('category', fn ($q) => $q->where('slug', 'ai-complete-bundle'))->count());
    }

    public function test_the_old_single_bundle_plan_becomes_power_unless_an_admin_changed_it(): void
    {
        $category = ProductCategory::where('slug', 'ai-complete-bundle')->firstOrFail();
        $old = Plan::where('slug', 'ai-complete-bundle')->first()
            ?? Plan::create(['slug' => 'ai-complete-bundle', 'product_category_id' => $category->id]);
        $old->prices()->delete();
        $old->forceFill(['name' => 'Complete', 'is_active' => true, 'is_purchasable' => true, 'price_status' => 'approved'])->save();
        $old->prices()->create(['billing_interval' => 'monthly', 'amount_minor' => 599900, 'currency' => 'INR']);
        $old->prices()->create(['billing_interval' => 'yearly', 'amount_minor' => 599900 * 12, 'currency' => 'INR']);

        $this->seed(AgentHostingCatalogSeeder::class);

        $power = Plan::with('prices')->findOrFail($old->id);
        $this->assertSame('Power', $power->name);
        $this->assertSame(579900, $power->priceFor('monthly'));
        $this->assertSame(579900 * 12, $power->priceFor('yearly'));

        // A bundle the admin repriced keeps its price and name.
        $power->forceFill(['name' => 'Complete'])->save();
        $power->prices()->where('billing_interval', 'monthly')->update(['amount_minor' => 650000]);
        $this->seed(AgentHostingCatalogSeeder::class);
        $kept = Plan::with('prices')->findOrFail($old->id);
        $this->assertSame('Complete', $kept->name);
        $this->assertSame(650000, $kept->priceFor('monthly'));
    }

    public function test_three_or_fewer_plans_keep_the_normal_grid(): void
    {
        // Without the new catalogue, OpenClaw still has its 3 placeholder plans.
        $this->get('/openclaw')->assertOk()->assertDontSee('data-plan-carousel', false)->assertSee('dj-plan-grid--3', false);
    }
}
