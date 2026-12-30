<?php

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\Order;
use App\Models\Service;
use App\Models\Subscription;
use App\Services\DeploymentService;
use App\Services\OrderException;
use App\Services\OrderService;
use App\Services\Provisioning\RemoteTransport;
use App\Services\WalletService;
use App\Support\OrderStatus as S;
use App\Support\SubscriptionStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsFixtures;
use Tests\Concerns\FakeTransport;
use Tests\TestCase;

/** Payment first → order accepted → service active, enforced below the pages (owner rule, 2026-12-30). */
class OrderAcceptanceTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        Mail::fake();
        $this->acceptPaidOrders = false;
    }

    private function paidOrder(string $slug = 'hermes-cli-launch'): Order
    {
        $this->approve($slug, 1000);
        $user = $this->customer();
        app(WalletService::class)->credit($user, 5000000, 'topup', 'seed-'.uniqid());

        return $this->placeOrder($user, $slug, 'tok-'.uniqid(), ['use_wallet' => 1]);
    }

    private function unpaidServiceOrder(): array
    {
        $order = Order::create(['user_id' => $this->customer()->id, 'number' => 'DJ-UNPAID', 'status' => S::PENDING_PAYMENT, 'total_minor' => 100000]);
        $service = Service::create(['user_id' => $order->user_id, 'order_id' => $order->id, 'label' => 'X', 'kind' => 'hermes_cli', 'status' => 'pending_provisioning']);

        return [$order, $service];
    }

    private function assertBlocked(callable $do, string $message, ?int $orderId = null): void
    {
        try {
            $do();
        } catch (OrderException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            if ($orderId) {
                $this->assertSame($orderId, $e->orderId);
            }

            return;
        }
        $this->fail('Expected the action to be blocked: '.$message);
    }

    public function test_an_unpaid_order_cannot_be_accepted_built_or_activated_at_model_level(): void
    {
        [$order, $service] = $this->unpaidServiceOrder();

        $this->assertBlocked(fn () => $service->update(['status' => 'active']), 'no verified payment', $order->id);
        $this->assertBlocked(fn () => Service::create(['user_id' => $order->user_id, 'order_id' => $order->id, 'label' => 'Y', 'kind' => 'n8n', 'status' => 'active']), 'no verified payment');
        $this->assertBlocked(fn () => Deployment::create(['service_id' => $service->id, 'order_id' => $order->id, 'recipe' => 'hermes_cli', 'recipe_version' => '1', 'mode' => 'live', 'status' => 'queued', 'attempt' => 1, 'idempotency_key' => 'x']), 'no verified payment');
        $this->assertBlocked(fn () => app(OrderService::class)->accept($order, $this->staff()), 'no verified payment');
        foreach ([S::PAID, S::AWAITING_PROVISIONING, S::PROVISIONING, S::ACTIVE] as $status) {
            $this->assertBlocked(fn () => $order->fresh()->update(['status' => $status]), 'no verified payment');
        }
        $this->assertBlocked(fn () => $order->fresh()->update(['accepted_at' => now()]), 'no verified payment');

        $this->assertSame('pending_provisioning', $service->fresh()->status);
        $this->assertSame(S::PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(0, Deployment::count());
    }

    public function test_staff_pages_refuse_an_unpaid_order_and_link_to_it(): void
    {
        [$order, $service] = $this->unpaidServiceOrder();
        $service->update(['server_id' => $this->server()->id]);
        $this->actingAs($this->staff());

        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Not paid yet.')->assertDontSee('Accept order');
        foreach ([[route('admin.services.delivered', $service), []], [route('admin.services.deploy', $service), ['mode' => 'dry_run']], [route('admin.services.deploy', $service), ['mode' => 'live']], [route('admin.orders.accept', $order), []]] as [$url, $data]) {
            $this->from(route('admin.orders.show', $order))->post($url, $data)->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'no verified payment'));
        }
        $this->assertSame('pending_provisioning', $service->fresh()->status);
    }

    public function test_a_paid_manual_order_must_be_accepted_before_it_can_be_activated(): void
    {
        $order = $this->paidOrder();
        $service = $order->services()->firstOrFail();
        $admin = $this->staff();
        app(DeploymentService::class)->assign($service, $this->server(), $admin);
        $this->assertNull($order->fresh()->accepted_at, 'live install is off, so this is a manual plan');

        $this->assertBlocked(fn () => $service->fresh()->update(['status' => 'active']), 'Please accept the order first', $order->id);
        $this->actingAs($admin)->from('/admin/orders/'.$order->id)->post(route('admin.services.delivered', $service))->assertSessionHas('error', fn ($m) => str_contains($m, 'Please accept the order first'))->assertSessionHas('error_order', $order->id);
        $this->get(route('admin.orders.show', $order))->assertSee('Accept order')->assertSee('Open the order');

        // Only staff who may edit orders can accept; accepting twice changes nothing.
        $this->actingAs($this->staff('technical-support'))->post(route('admin.orders.accept', $order))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.orders.accept', $order))->assertSessionHas('success');
        $first = $order->fresh();
        $this->assertSame($admin->id, $first->accepted_by);
        $this->travel(5)->minutes();
        $this->post(route('admin.orders.accept', $order))->assertSessionHas('success');
        $this->assertTrue($first->accepted_at->equalTo($order->fresh()->accepted_at));
        $this->assertSame(1, $order->events()->where('type', 'accepted')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.accepted', 'subject_id' => $order->id, 'user_id' => $admin->id]);

        $this->post(route('admin.services.delivered', $service))->assertSessionHas('success');
        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame(S::ACTIVE, $order->fresh()->status);
    }

    public function test_an_automatic_plan_accepts_itself_and_builds_once_a_server_is_assigned(): void
    {
        config(['provisioning.live_enabled' => true, 'provisioning.worker' => 'ssh']);
        $catalog = config('provisioning.step_catalog');
        foreach ($catalog as $id => $step) {
            $catalog[$id]['command'] = $step['command'] ?? 'noop '.$id;
        }
        config(['provisioning.step_catalog' => $catalog]);
        $this->app->instance(RemoteTransport::class, new FakeTransport);
        Queue::fake();

        $order = $this->paidOrder();
        $service = $order->services()->firstOrFail();
        $this->assertNull($order->accepted_at, 'no server yet');

        $this->actingAs($this->staff())->post(route('admin.services.assign', $service), ['server_id' => $this->server(['ssh_host_fingerprint' => 'SHA256:testfingerprint'])->id])->assertSessionHas('success');

        $order->refresh();
        $this->assertNotNull($order->accepted_at);
        $this->assertNull($order->accepted_by, 'accepted by itself');
        $deployment = Deployment::sole();
        $this->assertSame('live', $deployment->mode);
        $this->assertSame('pending_provisioning', $service->fresh()->status, 'active only when the build succeeds');

        app(DeploymentService::class)->execute($deployment);
        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame(S::ACTIVE, $order->fresh()->status);
    }

    public function test_a_refunded_order_cannot_be_activated_and_a_queued_build_stops(): void
    {
        Queue::fake();
        $orders = app(OrderService::class);
        $order = $this->paidOrder();
        $service = $order->services()->firstOrFail();
        $admin = $this->staff();
        app(DeploymentService::class)->assign($service, $this->server(), $admin);
        $orders->accept($order, $admin);
        $deployment = app(DeploymentService::class)->deploy($service->fresh(['order', 'server', 'plan.resourceProfile']), $admin, 'dry_run');

        $orders->requestRefund($order->fresh(), $admin, 'test');
        $orders->completeRefund($order->fresh(), $admin, true);

        $this->assertSame('failed', app(DeploymentService::class)->execute($deployment->fresh())->status);
        $this->assertBlocked(fn () => $service->fresh()->update(['status' => 'active']), 'refunded');
    }

    public function test_a_service_suspended_for_an_unpaid_renewal_cannot_be_switched_back_on(): void
    {
        $order = $this->paidOrder();
        app(OrderService::class)->accept($order, null);
        $service = $order->services()->firstOrFail();
        $service->update(['status' => 'active']);
        $renewal = Order::create(['user_id' => $order->user_id, 'number' => 'DJ-RENEW', 'status' => S::PENDING_PAYMENT, 'total_minor' => 100000]);
        $sub = Subscription::where('service_id', $service->id)->firstOrFail();
        $sub->forceFill(['status' => SubscriptionStatus::SUSPENDED, 'renewal_order_id' => $renewal->id])->save();
        $service->update(['status' => 'suspended']);

        $this->assertBlocked(fn () => $service->fresh()->update(['status' => 'active']), 'DJ-RENEW is not paid', $renewal->id);

        $sub->forceFill(['suspension_exempt' => true])->save();
        $service->fresh()->update(['status' => 'active']);
        $this->assertSame('active', $service->fresh()->status, 'an exempted subscription is the staff decision');
    }

    public function test_ai_access_key_cannot_be_delivered_before_the_order_is_accepted(): void
    {
        config(['features.ai_all_access' => true]); // hidden on the live site for now
        $order = $this->paidOrder('ai-access-starter');
        $service = $order->services()->firstOrFail();
        $data = ['api_key' => 'key-1234567890', 'base_url' => 'https://api.example.test/v1'];

        $this->actingAs($this->staff())->post(route('admin.services.access', $service), $data)->assertSessionHas('error_order', $order->id);
        $this->assertSame('pending_provisioning', $service->fresh()->status);
        $this->post(route('admin.orders.accept', $order));
        $this->post(route('admin.services.access', $service), $data)->assertSessionHas('success');
        $this->assertSame('active', $service->fresh()->status);
    }

    public function test_the_migration_accepts_orders_that_were_already_paid(): void
    {
        $order = $this->paidOrder();
        $migration = require database_path('migrations/2026_12_30_100000_add_acceptance_to_orders_table.php');
        $migration->down();
        $migration->up();

        $this->assertTrue($order->fresh()->accepted_at->equalTo($order->fresh()->paid_at));
    }
}
