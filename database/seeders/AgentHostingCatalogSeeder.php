<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\ProductCategory;
use App\Models\ResourceProfile;
use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Owner-provided catalogue (2026-11-24).
 *
 *  - AI agent families (Hermes CLI, Hermes Workspace, n8n, OpenClaw) use the 10 "AI Agent VPS" tiers
 *    published on ambitionhost.in/agent-hosting (same names and resources), so the "Setup n8n / Hermes / OpenClaw"
 *    buttons on AmbitionHost land on the same plan here. Since 2026-12-03 DeveloperJet prices are about 10% above
 *    the AmbitionHost page (owner decision; see AGENT_TIERS and AMBITIONHOST_MONTHLY).
 *  - Docker VPS uses a selection of the owner's ambitionhost.in/vps-hosting prices with DeveloperJet names.
 *
 * The owner supplied these prices, so they are stored as approved. Yearly = 12 × monthly (no discount, owner
 * decision); other billing periods stay blank until set in Admin → Products & plans. Plans are created once and never overwritten,
 * so later admin edits survive re-running this seeder. The earlier placeholder plans (Launch/Grow/Scale,
 * Starter/Pro/Business, Docker drafts) are hidden only if nobody has ordered them.
 *
 * Run: php artisan db:seed --class=AgentHostingCatalogSeeder --force
 */
class AgentHostingCatalogSeeder extends Seeder
{
    /**
     * slug => [name, tagline, vCPU, RAM GB, disk GB, disk type, monthly INR]
     * DeveloperJet prices (owner decision 2026-12-03): about 10% above the AmbitionHost page, ending in 49/99.
     */
    public const AGENT_TIERS = [
        'maple' => ['Maple', 'A compact starting point', 2, 4, 40, 'SSD', 799],
        'aurora' => ['Aurora', 'More room to explore', 4, 6, 80, 'SSD', 1199],
        'edge' => ['Edge', 'An 8 GB foundation', 4, 8, 100, 'NVMe', 1549],
        'rise' => ['Rise', 'Space for your next workflow', 6, 12, 200, 'NVMe', 2549],
        'boost' => ['Boost', 'A step up in resources', 8, 16, 250, 'NVMe', 3449],
        'prime' => ['Prime', 'Room for a growing stack', 10, 24, 300, 'NVMe', 4599],
        'power' => ['Power', 'More memory for your tools', 12, 32, 400, 'NVMe', 5799],
        'ultra' => ['Ultra', 'Expand your possibilities', 16, 48, 500, 'NVMe', 7849],
        'titan' => ['Titan', 'The largest storage option', 20, 64, 1000, 'NVMe', 10999],
        'infinity' => ['Infinity', 'The highest memory option', 18, 96, 900, 'NVMe', 16549],
    ];

    /**
     * The same tiers' monthly INR prices on the AmbitionHost AI Agent VPS page, which DeveloperJet used until
     * 2026-12-03. A plan still at exactly this price (monthly, and yearly = 12 × it or blank) was never repriced by an
     * admin, so re-running the seeder moves it to the AGENT_TIERS price. Any other price is left alone.
     */
    public const AMBITIONHOST_MONTHLY = [
        'maple' => 699, 'aurora' => 1299, 'edge' => 1399, 'rise' => 2299, 'boost' => 3099,
        'prime' => 4149, 'power' => 5249, 'ultra' => 7099, 'titan' => 9999, 'infinity' => 15000,
    ];

    /** category slug => [category name, description, sort order] */
    public const AGENT_FAMILIES = [
        'hermes-cli' => ['Hermes CLI', 'Hermes CLI installed and configured on a VPS for SSH or PuTTY access.', 1],
        'hermes-workspace' => ['Hermes Workspace', 'Hermes Workspace installed with Docker on a VPS.', 2],
        'n8n' => ['n8n Hosting', 'Self-hosted n8n installed on your own VPS.', 3],
        'openclaw' => ['OpenClaw Hosting', 'OpenClaw installed on your own VPS.', 5],
    ];

    /**
     * Which VPS tiers each product is sold on. Since 2026-12-03 (owner decision) every plan is named after its tier
     * (Maple, Aurora, Edge…), exactly as on the AmbitionHost AI Agent VPS page, so a customer who clicks
     * "Setup n8n" on the Aurora card lands on n8n "Aurora" at the same price. From 2026-11-24 to 2026-12-03 each
     * product had its own names (Spark, Trigger, Scout…); they are kept below so re-running the seeder renames a plan
     * that still has its old name. A name an admin changed is left alone. Slugs stay "{family}-{tier}" so AmbitionHost
     * deep links keep working. Sizing rationale:
     *  - Hermes CLI is a terminal agent that calls an AI API: light, 4–16 GB is plenty.
     *  - Hermes Workspace runs Docker + a web UI + database: starts at 6 GB.
     *  - n8n: 4 GB is a comfortable single-instance minimum; bigger tiers for many/heavy workflows.
     *  - OpenClaw drives a headless browser for its tools: starts at 4 GB, grows with concurrent tasks.
     *
     * family => [tier slug => [previous product-specific name, tagline]]
     */
    public const FAMILY_PLANS = [
        'hermes-cli' => [
            'maple' => ['Spark', 'Personal Hermes CLI for one developer'],
            'aurora' => ['Pulse', 'Room for longer agent sessions'],
            'edge' => ['Drive', 'Daily driver for regular projects'],
            'rise' => ['Surge', 'Parallel sessions and bigger repos'],
            'boost' => ['Turbo', 'Heavy local tooling and builds'],
        ],
        'hermes-workspace' => [
            'aurora' => ['Desk', 'Workspace for one person'],
            'edge' => ['Studio', 'Comfortable for a small team'],
            'rise' => ['Team', 'More projects and users'],
            'boost' => ['Agency', 'Busy teams with many workspaces'],
            'prime' => ['Office', 'Large teams and long histories'],
            'power' => ['Enterprise', 'Maximum memory for big workspaces'],
        ],
        'n8n' => [
            'maple' => ['Trigger', 'First automations and small workflows'],
            'aurora' => ['Node', 'A growing set of daily workflows'],
            'edge' => ['Flow', 'Business workflows with room to spare'],
            'rise' => ['Pipeline', 'Many active workflows and webhooks'],
            'boost' => ['Engine', 'Heavy data processing workflows'],
            'prime' => ['Orchestra', 'High-volume automation for teams'],
            'power' => ['Nexus', 'Large automation estates'],
        ],
        'openclaw' => [
            'maple' => ['Scout', 'Personal assistant, light browsing tasks'],
            'aurora' => ['Ranger', 'More tools and longer tasks'],
            'edge' => ['Hunter', 'Regular browser automation'],
            'rise' => ['Guardian', 'Several assistants side by side'],
            'boost' => ['Sentinel', 'Heavy browser and tool use'],
            'prime' => ['Commander', 'Team-scale assistant workloads'],
        ],
    ];

    /** slug => [name, tagline, vCPU, RAM GB, disk GB, disk type, bandwidth TB|null, monthly INR] */
    public const DOCKER_PLANS = [
        'docker-vps-nano' => ['Nano', 'Containers for side projects', 1, 2, 40, 'SSD', 4, 428],
        'docker-vps-micro' => ['Micro', 'A small app plus a database', 2, 4, 80, 'SSD', 8, 856],
        'docker-vps-mini' => ['Mini', 'Room for a few services', 3, 6, 120, 'SSD', 12, 1283],
        'docker-vps-standard' => ['Standard', 'NVMe speed for everyday stacks', 4, 8, 100, 'NVMe', null, 1359],
        'docker-vps-pro' => ['Pro', 'Production apps and CI runners', 8, 16, 250, 'NVMe', null, 3125],
        'docker-vps-max' => ['Max', 'Heavier workloads and many containers', 12, 32, 400, 'NVMe', null, 5499],
        'docker-vps-mega' => ['Mega', 'Large stacks with lots of memory', 16, 48, 500, 'NVMe', null, 7349],
    ];

    /** Placeholder plans replaced by this catalogue (hidden only when never ordered). */
    public const RETIRED = [
        'hermes-cli-launch', 'hermes-cli-grow', 'hermes-cli-scale',
        'hermes-workspace-launch', 'hermes-workspace-grow', 'hermes-workspace-scale',
        'n8n-launch', 'n8n-grow', 'n8n-scale',
        'openclaw-starter', 'openclaw-pro', 'openclaw-business',
        'docker-vps-a', 'docker-vps-b', 'docker-vps-c',
    ];

    public function run(): void
    {
        foreach (self::AGENT_FAMILIES as $categorySlug => [$categoryName, $description, $order]) {
            $category = ProductCategory::firstOrCreate(['slug' => $categorySlug], [
                'name' => $categoryName, 'description' => $description, 'sort_order' => $order, 'is_active' => true,
            ]);
            $offered = self::FAMILY_PLANS[$categorySlug];
            $i = 0;
            foreach (self::AGENT_TIERS as $tier => [$tierName, , $vcpu, $ram, $disk, $diskType, $monthly]) {
                $slug = "{$categorySlug}-{$tier}";
                if (! isset($offered[$tier])) {
                    // This product is not sold on this VPS size (e.g. a 96 GB tier for Hermes CLI).
                    $this->retire($slug);

                    continue;
                }
                [$previousName, $tagline] = $offered[$tier];
                $profile = $this->profile("agent-{$tier}", $tierName, $vcpu, $ram, $disk, $diskType, null);
                $this->plan($category, $slug, $tierName, [
                    'tagline' => $tagline,
                    'highlight' => $profile->summary(),
                    'features' => [],
                    'resource_profile_id' => $profile->id,
                    'is_featured' => $tier === 'edge',
                    'sort_order' => 10 + (++$i),
                    'kind' => 'hosting', 'fulfilment' => 'provisioned', 'access_model' => 'unmanaged',
                ], $monthly, $previousName);
                $this->repriceFromAmbitionHost($slug, $tier);
            }
        }

        $docker = ProductCategory::firstOrCreate(['slug' => 'docker-vps'], [
            'name' => 'Docker VPS Hosting', 'description' => 'A developer VPS with Docker Engine and Compose and full root access.',
            'sort_order' => 7, 'is_active' => true,
        ]);
        $i = 0;
        foreach (self::DOCKER_PLANS as $slug => [$name, $tagline, $vcpu, $ram, $disk, $diskType, $bandwidth, $monthly]) {
            $profile = $this->profile($slug, 'Docker '.$name, $vcpu, $ram, $disk, $diskType, $bandwidth);
            $this->plan($docker, $slug, $name, [
                'tagline' => $tagline,
                'highlight' => $profile->summary(),
                'features' => [],
                'resource_profile_id' => $profile->id,
                'is_featured' => $slug === 'docker-vps-standard',
                'sort_order' => 10 + (++$i),
                'kind' => 'hosting', 'fulfilment' => 'provisioned', 'access_model' => 'unmanaged',
            ], $monthly);
        }

        foreach (self::RETIRED as $slug) {
            $this->retire($slug);
        }

        $this->bundle();
        $this->nodejs();
    }

    /**
     * Node.js Hosting (2026-11-27 owner request, "like Hostinger's Node.js hosting, 3 plans"): a self-hosted VPS with
     * Node.js 22 LTS, PM2, Git and Caddy installed. Sold on three existing VPS tiers at the owner-provided tier prices.
     * agent tier => [plan name, tagline]
     */
    public const NODE_PLANS = [
        'maple' => ['Node Starter', 'One Node.js app or API with HTTPS'],
        'edge' => ['Node Pro', 'Production apps, workers and a database'],
        'boost' => ['Node Business', 'Several apps, heavier traffic and builds'],
    ];

    private function nodejs(): void
    {
        $category = ProductCategory::firstOrCreate(['slug' => 'nodejs-hosting'], [
            'name' => 'Node.js Hosting', 'description' => 'A VPS with Node.js, PM2 and automatic HTTPS, ready for your app.',
            'sort_order' => 6, 'is_active' => true,
        ]);
        $i = 0;
        foreach (self::NODE_PLANS as $tier => [$name, $tagline]) {
            [$tierName, , $vcpu, $ram, $disk, $diskType, $monthly] = self::AGENT_TIERS[$tier];
            $profile = $this->profile("agent-{$tier}", $tierName, $vcpu, $ram, $disk, $diskType, null);
            $this->plan($category, "nodejs-hosting-{$tier}", $name, [
                'tagline' => $tagline,
                'highlight' => $profile->summary(),
                'features' => [],
                'resource_profile_id' => $profile->id,
                'is_featured' => $tier === 'edge',
                'sort_order' => 10 + (++$i),
                'kind' => 'hosting', 'fulfilment' => 'provisioned', 'access_model' => 'unmanaged',
            ], $monthly);
            $this->repriceFromAmbitionHost("nodejs-hosting-{$tier}", $tier);
        }
    }

    /**
     * AI Complete Bundle: Hermes CLI + Hermes Workspace + n8n on one server, in three sizes (owner request 2026-11-30:
     * the Prime, Power and Ultra AI Agent VPS tiers with their names, taglines and resources as published on
     * AmbitionHost, at the DeveloperJet tier prices since 2026-12-03). Yearly = 12 × monthly.
     *
     * The Power plan keeps the old slug `ai-complete-bundle` so existing links, carts and orders still point at it.
     * Earlier this seeder sold that slug as one "Complete" plan at ₹5,999 on the same Power size; that plan is renamed
     * and repriced only while it still has exactly the seeded name and price. An admin-edited bundle is left alone.
     *
     * tier => [plan slug, featured]
     */
    public const BUNDLE_PLANS = [
        'prime' => ['ai-complete-bundle-prime', false],
        'power' => ['ai-complete-bundle', true],
        'ultra' => ['ai-complete-bundle-ultra', false],
    ];

    /** The single plan's price before the three sizes (2026-11-24 to 2026-11-30). */
    public const LEGACY_BUNDLE_MONTHLY = 5999;

    private function bundle(): void
    {
        $category = ProductCategory::firstOrCreate(['slug' => 'ai-complete-bundle'], [
            'name' => 'AI Complete Bundle', 'description' => 'Hermes CLI + Workspace + n8n together.', 'sort_order' => 4, 'is_active' => true,
        ]);

        $this->upgradeLegacyBundle();

        $i = 0;
        foreach (self::BUNDLE_PLANS as $tier => [$slug, $featured]) {
            [$name, $tagline, $vcpu, $ram, $disk, $diskType, $monthly] = self::AGENT_TIERS[$tier];
            $profile = $this->profile("agent-{$tier}", $name, $vcpu, $ram, $disk, $diskType, null);
            $attributes = [
                'tagline' => $tagline,
                'highlight' => $profile->summary(),
                'features' => ['Hermes CLI, Hermes Workspace and n8n installed', 'Each application isolated on the server', 'One invoice and one renewal'],
                'resource_profile_id' => $profile->id,
                'is_featured' => $featured, 'sort_order' => ++$i,
                'kind' => 'hosting', 'fulfilment' => 'provisioned', 'access_model' => 'unmanaged',
            ];

            // The placeholder from CatalogSeeder (pending, no price) becomes the Power plan.
            $placeholder = Plan::where('slug', $slug)->where('price_status', 'pending')->first();
            if ($placeholder && $placeholder->prices()->doesntExist()) {
                $placeholder->forceFill($attributes + ['name' => $name, 'is_active' => true, 'is_purchasable' => true, 'price_status' => 'approved'])->save();
            }

            $this->plan($category, $slug, $name, $attributes, $monthly);
            $this->repriceFromAmbitionHost($slug, $tier);
        }
    }

    /** Turn the old single "Complete" ₹5,999 plan into "Power" at the published price, only if nobody changed it. */
    private function upgradeLegacyBundle(): void
    {
        $plan = Plan::where('slug', 'ai-complete-bundle')->where('name', 'Complete')->first();
        if (! $plan || $plan->priceFor('monthly') !== self::LEGACY_BUNDLE_MONTHLY * 100
            || ! in_array($plan->priceFor('yearly'), [null, self::LEGACY_BUNDLE_MONTHLY * 12 * 100], true)) {
            return;
        }

        [$name, $tagline, , , , , $monthly] = self::AGENT_TIERS['power'];
        $plan->forceFill(['name' => $name, 'tagline' => $tagline, 'sort_order' => 2])->save();
        $plan->prices()->where('billing_interval', 'monthly')->update(['amount_minor' => $monthly * 100]);
        $plan->prices()->where('billing_interval', 'yearly')->update(['amount_minor' => $monthly * 12 * 100]);
    }

    /**
     * Move a plan from the old AmbitionHost tier price to the DeveloperJet price (2026-12-03), only while its monthly
     * price is still exactly the AmbitionHost one and its yearly price is blank or 12 × that. Other billing periods
     * and admin-set prices are not touched. Existing subscriptions keep their agreed price snapshot.
     */
    private function repriceFromAmbitionHost(string $slug, string $tier): void
    {
        $old = self::AMBITIONHOST_MONTHLY[$tier] ?? null;
        $new = self::AGENT_TIERS[$tier][6] ?? null;
        $plan = Plan::with('prices')->where('slug', $slug)->first();
        if (! $plan || $old === null || $new === null || $old === $new || $plan->priceFor('monthly') !== $old * 100
            || ! in_array($plan->priceFor('yearly'), [null, $old * 12 * 100], true)) {
            return;
        }

        $plan->prices()->where('billing_interval', 'monthly')->update(['amount_minor' => $new * 100]);
        $plan->prices()->where('billing_interval', 'yearly')->update(['amount_minor' => $new * 12 * 100]);
    }

    /** Hide a plan nobody has ordered; plans with orders or services are left alone. */
    private function retire(string $slug): void
    {
        $plan = Plan::where('slug', $slug)->where('is_active', true)->first();
        if ($plan && ! $plan->orderItemsExist() && ! Service::where('plan_id', $plan->id)->exists()) {
            $plan->forceFill(['is_active' => false, 'is_purchasable' => false])->save();
        }
    }

    private function profile(string $slug, string $name, int $vcpu, int $ram, int $disk, string $diskType, ?int $bandwidth): ResourceProfile
    {
        return ResourceProfile::updateOrCreate(['slug' => $slug], [
            'name' => $name.' · '.$vcpu.' vCPU · '.$ram.' GB RAM',
            'vcpu' => $vcpu, 'ram_gb' => $ram, 'disk_gb' => $disk, 'disk_type' => $diskType,
            'bandwidth_tb' => $bandwidth, 'status' => 'displayed',
            'notes' => 'Owner-provided specification (AmbitionHost published plans, 2026-11-24).',
        ]);
    }

    /**
     * Create the plan once. If an earlier run created it with the generic tier name (e.g. "Maple") and nobody has
     * renamed it since, switch it to the product-specific name. Monthly and yearly prices are added only when
     * missing; yearly = 12 × monthly (owner: no yearly discount). Admin edits are never overwritten.
     */
    private function plan(ProductCategory $category, string $slug, string $name, array $attributes, int $monthlyRupees, ?string $previousName = null): void
    {
        $plan = Plan::firstOrCreate(['slug' => $slug], $attributes + [
            'product_category_id' => $category->id,
            'name' => $name,
            'is_active' => true,
            'is_purchasable' => true,
            'price_status' => 'approved',
        ]);

        if ($previousName !== null && $plan->name === $previousName && $name !== $previousName) {
            $plan->forceFill(['name' => $name, 'tagline' => $attributes['tagline'], 'sort_order' => $attributes['sort_order'], 'is_active' => true, 'is_purchasable' => true])->save();
        }

        if (! $plan->prices()->where('billing_interval', 'monthly')->exists()) {
            $plan->prices()->create(['billing_interval' => 'monthly', 'amount_minor' => $monthlyRupees * 100, 'currency' => 'INR']);
        }
        if (! $plan->prices()->where('billing_interval', 'yearly')->exists()) {
            $plan->prices()->create(['billing_interval' => 'yearly', 'amount_minor' => $monthlyRupees * 12 * 100, 'currency' => 'INR']);
        }
    }
}
