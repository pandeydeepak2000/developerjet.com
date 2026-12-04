<?php

namespace Tests\Feature;

use App\Jobs\SendLeadEmail;
use App\Jobs\SendServiceRequestEmail;
use App\Jobs\SendTelegramAlert;
use App\Mail\TemplatedMail;
use App\Models\NotificationLog;
use App\Models\Plan;
use App\Models\ServiceRequest;
use App\Support\Setting;
use Database\Seeders\ServicesCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Digital-service requirement forms: phone number, sales-mailbox email with Reply-To, plan content, maintenance page. */
class ServiceRequestFormTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private const WORDPRESS = '/services/wordpress-services-starter-site/request';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        Storage::fake('local');
    }

    private function wordpress(array $extra = []): array
    {
        return array_merge(['req' => [
            'business_type' => 'Bakery', 'website_purpose' => "Show our menu\nTake enquiries", 'required_pages' => 'Home, Menu, Contact',
            'domain_hosting_status' => 'need_both', 'ecommerce' => 'no', 'content_ready' => 'partial',
        ], 'phone_country' => '+91', 'phone' => '98765 43210'], $extra);
    }

    public function test_phone_is_required_and_validated_on_every_digital_service_form(): void
    {
        $user = $this->customer();
        $this->actingAs($user)->post(self::WORDPRESS, $this->wordpress(['phone_country' => null, 'phone' => null]))
            ->assertSessionHasErrors(['phone', 'phone_country']);
        $this->post(self::WORDPRESS, $this->wordpress(['phone' => '12345']))->assertSessionHasErrors('phone');
        $this->post(self::WORDPRESS, $this->wordpress(['phone_country' => '+999']))->assertSessionHasErrors('phone_country');
        $this->assertSame(0, ServiceRequest::count());

        foreach (['wordpress', 'laravel', 'web', 'seo', 'maintenance'] as $kind) {
            $this->assertTrue(config("service_forms.$kind.phone"), $kind);
            $plan = Plan::where('kind', $kind)->orderBy('sort_order')->firstOrFail();
            $this->get(route('services.request.create', $plan))->assertOk()->assertSee('name="phone_country"', false)->assertSee('name="phone"', false);
        }
        $this->assertNull(config('service_forms.ai_access.phone'), 'AI All-Access requests never ask for a phone number');
    }

    public function test_phone_is_prefilled_from_the_customer_profile(): void
    {
        $user = $this->customer(['phone' => '+919812345678']);

        $this->actingAs($user)->get(route('services.request.create', 'wordpress-services-starter-site'))
            ->assertOk()->assertSee('value="9812345678"', false)->assertSee('<option value="+91" selected', false);
    }

    public function test_submission_queues_the_full_requirement_to_the_sales_mailbox_with_reply_to_the_client(): void
    {
        Queue::fake();
        Setting::set('sales.notify_email', 'support@example.test');
        $user = $this->customer(['name' => 'Asha Rao', 'email' => 'asha@example.test']);

        $this->actingAs($user)->post(self::WORDPRESS, $this->wordpress())->assertRedirect();

        $sr = ServiceRequest::sole();
        $this->assertSame('+919876543210', $sr->requirements['phone']);
        $this->assertMatchesRegularExpression('/^QR\d{5}$/', $sr->number);

        Queue::assertPushed(SendServiceRequestEmail::class, function (SendServiceRequestEmail $j) use ($sr) {
            return $j->to === 'support@example.test' && $j->template === 'staff_service_request'
                && $j->replyToEmail === 'asha@example.test' && $j->replyToName === 'Asha Rao'
                && $j->vars['number'] === $sr->number && $j->vars['plan'] === 'Starter Site' && $j->vars['service'] === 'WordPress Services'
                && $j->vars['customer'] === 'Asha Rao' && $j->vars['email'] === 'asha@example.test' && $j->vars['phone'] === '+91 98765 43210'
                && str_contains($j->vars['requirements'], 'Business type: Bakery')
                && str_contains($j->vars['requirements'], "Website purpose:\n  Show our menu\n  Take enquiries")
                && str_contains($j->vars['requirements'], 'Domain & hosting status: I need both')
                && str_contains($j->vars['requirements'], 'Project deadline: —')
                && str_contains($j->vars['url'], '/admin/requests/'.$sr->id);
        });
        Queue::assertPushed(SendServiceRequestEmail::class, 1);
        Queue::assertNotPushed(SendLeadEmail::class);

        // Telegram admin alert is still raised (skipped here because Telegram is not configured).
        $this->assertDatabaseHas('notification_logs', ['event' => 'quote_requested', 'channel' => 'telegram']);
        $this->assertDatabaseHas('notification_logs', ['event' => 'service_request_staff', 'channel' => 'mail', 'status' => 'pending']);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_telegram_alert_includes_the_phone_number(): void
    {
        Queue::fake();
        Setting::set('telegram.bot_token', '123456:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghi', true);
        Setting::set('telegram.chat_id', '-100123');

        $this->actingAs($this->customer())->post(self::WORDPRESS, $this->wordpress())->assertRedirect();

        Queue::assertPushed(SendTelegramAlert::class, fn ($j) => str_contains($j->text, ServiceRequest::sole()->number) && str_contains($j->text, '+91 98765 43210'));
    }

    public function test_the_sent_email_has_reply_to_the_client_and_lists_every_field(): void
    {
        Mail::fake();
        Setting::set('sales.notify_email', 'support@example.test');
        $this->actingAs($this->customer(['name' => 'Asha Rao', 'email' => 'asha@example.test']))->post(self::WORDPRESS, $this->wordpress());
        $log = NotificationLog::where('event', 'service_request_staff')->sole();
        $sr = ServiceRequest::sole();

        Mail::assertSent(TemplatedMail::class, function (TemplatedMail $m) use ($sr) {
            [$subject, $body] = TemplatedMail::renderTemplate($m->template, $m->vars);

            return $m->hasTo('support@example.test') && $m->hasReplyTo('asha@example.test', 'Asha Rao')
                && str_contains($subject, $sr->number) && str_contains($subject, 'Asha Rao')
                && str_contains($body, 'Phone: +91 98765 43210') && str_contains($body, 'Plan: Starter Site')
                && str_contains($body, 'Required pages: Home, Menu, Contact') && str_contains($body, 'Is your content ready?: Partly ready')
                && str_contains($body, route('admin.requests.show', $sr));
        });
        $this->assertSame('sent', $log->fresh()->status);

        // Replaying the job never sends twice.
        (new SendServiceRequestEmail($log->id, 'support@example.test', 'staff_service_request', [], 'asha@example.test'))->handle();
        Mail::assertSentCount(1);
    }

    public function test_missing_sales_email_is_recorded_as_skipped_and_the_request_still_succeeds(): void
    {
        Queue::fake();

        $this->actingAs($this->customer())->post(self::WORDPRESS, $this->wordpress())
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, ServiceRequest::count());
        Queue::assertNotPushed(SendServiceRequestEmail::class);
        $this->assertDatabaseHas('notification_logs', ['event' => 'service_request_staff', 'status' => 'skipped']);
    }

    public function test_ai_access_requests_do_not_ask_for_phone_or_email_sales(): void
    {
        Queue::fake();
        Setting::set('sales.notify_email', 'support@example.test');
        $plan = Plan::where('kind', 'ai_access')->where('is_active', true)->where('visibility', 'public')->first();
        if (! $plan) {
            $this->markTestSkipped('No public AI All-Access plan in the fixtures.');
        }

        $this->actingAs($this->customer())->get(route('services.request.create', $plan))->assertOk()->assertDontSee('name="phone"', false);
        Queue::assertNotPushed(SendServiceRequestEmail::class);
    }

    public function test_plan_features_render_on_every_service_page_without_prices(): void
    {
        $pages = ['wordpress' => 'Contact form plus WhatsApp and call buttons', 'laravel-development' => 'Admin dashboard to manage users, data and settings',
            'web-development' => 'Clear sections for your offer, benefits and call to action', 'seo' => 'Technical and on-page SEO audit',
            'website-maintenance' => 'Uptime and basic security monitoring'];
        foreach ($pages as $page => $bullet) {
            $this->get("/services/$page")->assertOk()->assertSee('Typical scope')->assertSee($bullet)
                ->assertSee('confirmed in your written quote')->assertSee('Quote on request')->assertDontSee('₹');
        }

        foreach (Plan::whereIn('kind', ['wordpress', 'laravel', 'web', 'seo', 'maintenance'])->get() as $plan) {
            $this->assertGreaterThanOrEqual(4, count($plan->features), $plan->slug);
            $this->assertLessThanOrEqual(6, count($plan->features), $plan->slug);
            $this->assertFalse($plan->is_purchasable, $plan->slug);
            $this->assertSame('pending', $plan->price_status, $plan->slug);
            $this->assertSame('quote', $plan->fulfilment, $plan->slug);
            foreach ($plan->features as $f) {
                $this->assertDoesNotMatchRegularExpression('/₹|(?<!No )\bguarantee(d)? (ranking|traffic|results)|\d+\s*(pages?|days?|weeks?|revisions?)\b/i', $f, $plan->slug);
            }
        }
    }

    public function test_seeder_fills_only_unedited_plans_and_never_overwrites_admin_changes(): void
    {
        $edited = Plan::where('slug', 'wordpress-services-starter-site')->firstOrFail();
        $edited->update(['features' => ['Admin bullet'], 'tagline' => 'Admin tagline']);
        $legacy = Plan::where('slug', 'web-development-landing-page')->firstOrFail();
        $legacy->update(['features' => [], 'tagline' => 'A single high-quality landing page.']); // as originally seeded
        $keptTagline = Plan::where('slug', 'seo-services-seo-basic')->firstOrFail();
        $keptTagline->update(['features' => [], 'tagline' => 'Our own SEO wording']);

        $this->seed(ServicesCatalogSeeder::class);

        $this->assertSame(['Admin bullet'], $edited->fresh()->features);
        $this->assertSame('Admin tagline', $edited->fresh()->tagline);
        $this->assertContains('Enquiry form plus WhatsApp and call buttons', $legacy->fresh()->features);
        $this->assertSame('A single, focused landing page for a product, service or campaign.', $legacy->fresh()->tagline);
        $this->assertContains('Technical and on-page SEO audit', $keptTagline->fresh()->features);
        $this->assertSame('Our own SEO wording', $keptTagline->fresh()->tagline);
        $this->assertSame(15, Plan::whereIn('kind', ['wordpress', 'laravel', 'web', 'seo', 'maintenance'])->count(), 'Re-seeding never duplicates plans');
    }

    public function test_website_maintenance_has_a_page_three_quote_plans_and_a_requirement_form(): void
    {
        Queue::fake();
        Setting::set('sales.notify_email', 'support@example.test');

        $this->get('/services/website-maintenance')->assertOk()->assertSee('Website Maintenance')->assertSee('Essential Care')->assertSee('Business Care')->assertSee('Advanced Care');
        $this->assertSame(3, Plan::where('kind', 'maintenance')->where('is_purchasable', false)->count());
        $this->get('/digital-services')->assertSee(route('services.show', 'website-maintenance'));
        $this->get('/')->assertSee(route('services.show', 'website-maintenance'));

        $this->actingAs($this->customer())->post('/services/website-maintenance-essential-care/request', ['req' => [
            'website_url' => 'https://example.com', 'platform' => 'wordpress', 'work_needed' => 'Plugin updates and small text changes.',
            'access_status' => 'have_all', 'change_frequency' => 'monthly',
        ], 'phone_country' => '+91', 'phone' => '9876543210'])->assertRedirect();

        $sr = ServiceRequest::sole();
        $this->assertSame('maintenance', $sr->kind);
        Queue::assertPushed(SendServiceRequestEmail::class, fn ($j) => $j->vars['service'] === 'Website Maintenance'
            && str_contains($j->vars['requirements'], 'What is the website built with?: WordPress'));
        $this->actingAs($this->staff('admin'))->get(route('admin.requests.show', $sr))->assertOk()->assertSee('+919876543210');
    }
}
