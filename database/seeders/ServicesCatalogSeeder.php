<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\ProductCategory;
use Illuminate\Database\Seeder;

/**
 * Phase 4 professional-service plans. NO prices are invented: every plan is quote-based, not purchasable, price status
 * "pending". Plan names are proposals for the owner to confirm. Create-only, so admin edits are never overwritten:
 * on an existing plan the feature list is filled only while it is still empty, and the tagline is replaced only
 * while it still equals the originally seeded text.
 *
 * Copy rule: describe scope qualitatively. Never add prices, page counts, timelines, revision counts or promised
 * results/rankings — those belong in the written quote.
 */
class ServicesCatalogSeeder extends Seeder
{
    /** Each plan: [name, tagline, features, original seeded tagline|null]. */
    public static function groups(): array
    {
        $quote = 'Exact scope and price confirmed in your written quote';
        $quoteMilestones = 'Scope, milestones and price confirmed in your written quote';
        $noGuarantee = 'No guaranteed rankings or traffic; scope and price confirmed in your written quote';

        return [
            ['wordpress-services', 'WordPress Services', 'wordpress', 10, [
                ['Starter Site', 'A clean, professional WordPress website for a small business or personal brand.', [
                    'Responsive design for mobile, tablet and desktop',
                    'WordPress theme set up with your logo, colours and content',
                    'Essential pages such as Home, About, Services and Contact',
                    'Contact form plus WhatsApp and call buttons',
                    'On-page SEO basics: page titles, meta descriptions and an XML sitemap',
                    'Exact pages, scope and price confirmed in your written quote',
                ], 'A focused WordPress site.'],
                ['Business Site', 'A fuller WordPress website for a growing business that needs more pages and features.', [
                    'Everything in Starter Site, with more pages and sections',
                    'Custom layouts for services, team, gallery or portfolio pages',
                    'Blog or news section you can update yourself',
                    'Enquiry forms, Google Maps and social media links',
                    'Speed-conscious setup with caching and image optimisation',
                    'Exact pages, scope and price confirmed in your written quote',
                ], 'A fuller WordPress business website.'],
                ['Store', 'An online store on WordPress and WooCommerce, scoped around your products and payments.', [
                    'WooCommerce store set up on WordPress',
                    'Product catalogue with categories, product pages and search',
                    'Cart and checkout with the payment gateway you choose (account in your business name)',
                    'Orders, stock and customer emails managed from the WordPress dashboard',
                    'Store policy pages such as shipping, returns and privacy',
                    'Exact scope, integrations and price confirmed in your written quote',
                ], 'WordPress with e-commerce requirements.'],
            ]],
            ['laravel-development', 'Laravel Development', 'laravel', 11, [
                ['Starter Build', 'A focused Laravel web application built around one clear workflow.', [
                    'Requirement review and a written scope before development starts',
                    'User sign-up, login and password reset',
                    'Database design and core screens for your main workflow',
                    'Responsive interface that works on mobile and desktop',
                    'Help deploying the application to your server or hosting',
                    $quote,
                ], 'A scoped Laravel application.'],
                ['Professional Build', 'A custom Laravel application with an admin dashboard and third-party integrations.', [
                    'Everything in Starter Build, for a larger set of features',
                    'Admin dashboard to manage users, data and settings',
                    'User roles and permissions',
                    'API integrations such as payment gateways, email or SMS providers',
                    'Email notifications and data exports where your workflow needs them',
                    $quoteMilestones,
                ], 'Custom features, dashboard and integrations.'],
                ['Enterprise Build', 'Larger, multi-module Laravel systems for complex business processes.', [
                    'Multi-module architecture planned with you before development',
                    'Detailed roles, permissions and activity logs',
                    'REST APIs for mobile apps or other systems',
                    'Queues and scheduled jobs for background processing',
                    'Milestone-based delivery with your review at each stage',
                    $quoteMilestones,
                ], 'Larger, multi-module systems.'],
            ]],
            ['web-development', 'Web Development', 'web', 12, [
                ['Landing Page', 'A single, focused landing page for a product, service or campaign.', [
                    'Responsive design for mobile and desktop',
                    'Clear sections for your offer, benefits and call to action',
                    'Enquiry form plus WhatsApp and call buttons',
                    'Fast-loading build with optimised images',
                    'On-page SEO basics: page title, meta description and social sharing tags',
                    $quote,
                ], 'A single high-quality landing page.'],
                ['Business Website', 'A multi-page website that presents your business clearly and makes it easy to contact you.', [
                    'Responsive design for mobile, tablet and desktop',
                    'Pages for your services, about and contact, agreed in your quote',
                    'Contact form, Google Maps, WhatsApp and call buttons',
                    'On-page SEO basics: titles, meta descriptions and an XML sitemap',
                    'Google Analytics and Search Console connected on request',
                    'Exact pages, scope and price confirmed in your written quote',
                ], 'A multi-page business website.'],
                ['Custom Development', 'Custom web features and integrations, quoted from your requirements.', [
                    'Custom features built around your requirements',
                    'Integrations with forms, CRMs, payment gateways or other APIs',
                    'Improvements and new features for an existing website',
                    'Responsive, accessible front-end build',
                    'Milestone-based delivery with your review at each stage',
                    $quoteMilestones,
                ], 'Custom web development, quoted per requirements.'],
            ]],
            ['seo-services', 'SEO Services', 'seo', 13, [
                ['SEO Basic', 'An SEO starting point: an audit, the essentials fixed and a clear task list.', [
                    'Onboarding review of your website, audience and goals',
                    'Technical and on-page SEO audit',
                    'Page titles, meta descriptions and headings reviewed',
                    'XML sitemap, robots.txt and Google Search Console checks',
                    'Monthly task checklist in your dashboard',
                    $noGuarantee,
                ], 'Onboarding, audit and a monthly task checklist.'],
                ['SEO Growth', 'Ongoing monthly optimisation, with reports built only from real, connected data.', [
                    'Everything in SEO Basic',
                    'Keyword research mapped to your key pages',
                    'Ongoing on-page optimisation and content recommendations',
                    'Local SEO for your Google Business Profile where relevant',
                    'Monthly report from your connected Search Console and Analytics data',
                    $noGuarantee,
                ], 'Ongoing optimisation work and monthly reports.'],
                ['SEO Advanced', 'Extended SEO work for competitive markets, with deeper analysis and reporting.', [
                    'Everything in SEO Growth',
                    'Competitor and content-gap analysis',
                    'Technical SEO for larger sites: structure, internal links and structured data',
                    'Content planning with briefs for new pages and articles',
                    'Detailed monthly reporting and a regular strategy review',
                    $noGuarantee,
                ], 'Extended optimisation with deeper reporting.'],
            ]],
            ['website-maintenance', 'Website Maintenance', 'maintenance', 14, [
                ['Essential Care', 'Routine care to keep a small website secure and up to date.', [
                    'Regular updates for WordPress core, themes and plugins (or your framework)',
                    'Backup check before updates are applied',
                    'Uptime and basic security monitoring',
                    'Small content edits on request',
                    $quote,
                ], null],
                ['Business Care', 'Ongoing maintenance for a business website that changes regularly.', [
                    'Everything in Essential Care',
                    'Content, image and page updates on request',
                    'Speed checks and image optimisation',
                    'Broken link and contact form checks',
                    'A regular summary of the work done',
                    $quote,
                ], null],
                ['Advanced Care', 'Hands-on care for busy websites, online stores and custom web applications.', [
                    'Everything in Business Care',
                    'Support for WooCommerce stores and Laravel or PHP applications',
                    'Small fixes and feature changes, scoped with you',
                    'Security review and help if a problem is found',
                    'Testing changes on a staging copy first, where your hosting allows',
                    $quote,
                ], null],
            ]],
        ];
    }

    public function run(): void
    {
        foreach (self::groups() as [$slug, $name, $kind, $order, $plans]) {
            $category = ProductCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'description' => $name.' delivered as projects.', 'sort_order' => $order, 'is_active' => true]);

            foreach ($plans as $i => [$planName, $tagline, $features, $oldTagline]) {
                $plan = Plan::firstOrCreate(['slug' => $slug.'-'.str($planName)->slug()], [
                    'product_category_id' => $category->id, 'name' => $planName, 'tagline' => $tagline,
                    'highlight' => 'Quote on request', 'features' => $features, 'is_active' => true, 'is_purchasable' => false,
                    'price_status' => 'pending', 'sort_order' => $i + 1, 'kind' => $kind, 'fulfilment' => 'quote',
                ]);

                if ($plan->wasRecentlyCreated) {
                    continue;
                }
                // Existing install: fill only what nobody has edited yet.
                $changes = [];
                if (empty($plan->features)) {
                    $changes['features'] = $features;
                }
                if ($oldTagline !== null && $plan->tagline === $oldTagline) {
                    $changes['tagline'] = $tagline;
                }
                if ($changes) {
                    $plan->update($changes);
                }
            }
        }
    }
}
