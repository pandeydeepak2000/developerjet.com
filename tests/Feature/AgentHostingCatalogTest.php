<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\ProductCategory;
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

        $expected = [
            'hermes-cli' => ['Spark', 'Pulse', 'Drive', 'Surge', 'Turbo'],
            'hermes-workspace' => ['Desk', 'Studio', 'Team', 'Agency', 'Office', 'Enterprise'],
            'n8n' => ['Trigger', 'Node', 'Flow', 'Pipeline', 'Engine', 'Orchestra', 'Nexus'],
            'openclaw' => ['Scout', 'Ranger', 'Hunter', 'Guardian', 'Sentinel', 'Commander'],
        ];
        $all = [];
        foreach ($expected as $family => $names) {
            $plans = Plan::active()->whereHas('category', fn ($q) => $q->where('slug', $family))->orderBy('sort_order')->get();
            $this->assertSame($names, $plans->pluck('name')->all(), $family);
            $all = array_merge($all, $names);
        }
        $this->assertSame(count($all), count(array_unique($all)), 'Every product uses its own plan names.');

        // Same VPS tier underneath: n8n "Flow" is the 4 vCPU / 8 GB "Edge" size at the owner's price.
        $flow = Plan::where('slug', 'n8n-edge')->with('resourceProfile')->firstOrFail();
        $this->assertSame('Flow', $flow->name);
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
        $expected = ['maple' => 799, 'aurora' => 1299, 'edge' => 1549, 'rise' => 2549, 'boost' => 3449,
            'prime' => 4599, 'power' => 5799, 'ultra' => 7849, 'titan' => 10999, 'infinity' => 16549];
        foreach (AgentHostingCatalogSeeder::AGENT_TIERS as $tier => $row) {
            $ambition = AgentHostingCatalogSeeder::AMBITIONHOST_MONTHLY[$tier];
            $this->assertSame($expected[$tier], $row[6], $tier);
            $this->assertGreaterThan($ambition, $row[6], "{$tier} costs more on DeveloperJet than on AmbitionHost");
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

    public function test_plans_from_an_earlier_run_get_product_names_and_unused_sizes_are_hidden(): void
    {
        // Simulate the first version of this seeder: generic tier names on every family and size.
        $category = ProductCategory::where('slug', 'n8n')->firstOrFail();
        foreach (['maple' => 'Maple', 'ultra' => 'Ultra'] as $tier => $name) {
            Plan::create(['slug' => "n8n-{$tier}", 'name' => $name, 'product_category_id' => $category->id, 'is_active' => true, 'is_purchasable' => true, 'price_status' => 'approved']);
        }

        $this->seed(AgentHostingCatalogSeeder::class);

        $this->assertSame('Trigger', Plan::where('slug', 'n8n-maple')->value('name'));
        $this->assertFalse((bool) Plan::where('slug', 'n8n-ultra')->value('is_active'));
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
