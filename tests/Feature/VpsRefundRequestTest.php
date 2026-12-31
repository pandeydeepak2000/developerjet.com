<?php

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\Order;
use App\Models\Plan;
use App\Services\DeploymentService;
use App\Services\OrderService;
use App\Services\WalletService;
use App\Support\OrderStatus as S;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/** "Request refund" on the admin order page: only for paid VPS orders that are not active yet (owner, 2026-12-31). */
class VpsRefundRequestTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFixtures();
        Mail::fake();
        Queue::fake();
    }

    private function paidOrder(string $slug = 'hermes-cli-launch'): Order
    {
        $this->approve($slug, 1000);
        $user = $this->customer();
        app(WalletService::class)->credit($user, 100000, 'topup', 'seed-'.uniqid());

        return $this->placeOrder($user, $slug, 'tok-'.uniqid(), ['payment_method' => 'wallet']);
    }

    private function assertOffered(Order $order): void
    {
        $this->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('Request refund')->assertSee(route('admin.orders.refund-request', $order), false);
    }

    /** Neither the button nor a direct POST works. */
    private function assertRefused(Order $order): void
    {
        $before = $order->fresh()->status;
        $this->get(route('admin.orders.show', $order))->assertOk()->assertDontSee(route('admin.orders.refund-request', $order), false);
        $this->post(route('admin.orders.refund-request', $order), ['reason' => 'x'])->assertSessionHas('error');
        $this->assertSame($before, $order->fresh()->status);
    }

    public function test_a_paid_vps_order_that_is_not_active_is_refunded_in_full_from_the_page(): void
    {
        $order = $this->paidOrder();
        $wallet = $order->user->wallet;
        $this->assertSame(0, $wallet->fresh()->balance_minor);
        $this->actingAs($this->staff());

        $this->assertOffered($order);
        $this->post(route('admin.orders.refund-request', $order), ['reason' => 'Client changed their mind'])->assertSessionHas('success');
        $this->assertSame(S::REFUND_PENDING, $order->fresh()->status);

        $this->get(route('admin.orders.show', $order))->assertSee('Complete refund')->assertDontSee(route('admin.orders.refund-request', $order), false);
        $this->post(route('admin.orders.refund-complete', $order), ['destination' => 'wallet'])->assertSessionHas('success');
        $this->assertSame(S::REFUNDED, $order->fresh()->status);
        $this->assertSame(100000, $wallet->fresh()->balance_minor);
        $this->assertSame('cancelled', $order->services()->sole()->status);
        $this->assertRefused($order);
    }

    public function test_a_failed_setup_can_be_refunded_and_a_reason_is_required(): void
    {
        $order = $this->paidOrder();
        $orders = app(OrderService::class);
        $orders->transition($order->fresh(), S::PROVISIONING);
        $orders->transition($order->fresh(), S::FAILED);
        $this->actingAs($this->staff());

        $this->assertOffered($order);
        $this->post(route('admin.orders.refund-request', $order), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(S::FAILED, $order->fresh()->status);
        $this->post(route('admin.orders.refund-request', $order), ['reason' => 'Setup failed'])->assertSessionHas('success');
    }

    public function test_an_active_vps_order_is_refused(): void
    {
        $order = $this->paidOrder();
        $order->services()->sole()->update(['status' => 'active']);
        $this->actingAs($this->staff());
        $this->assertRefused($order); // one active service is enough, whatever the order status says

        $orders = app(OrderService::class);
        $orders->transition($order->fresh(), S::PROVISIONING);
        $orders->transition($order->fresh(), S::ACTIVE);
        $this->assertRefused($order);

        $order->services()->sole()->update(['status' => 'suspended']);
        $this->assertRefused($order);
    }

    public function test_unpaid_and_non_vps_orders_are_refused(): void
    {
        $this->approve('hermes-cli-launch', 1000);
        $this->configureRazorpay();
        $unpaid = $this->placeOrder($this->customer(), 'hermes-cli-launch', 'tok-unpaid', ['payment_method' => 'razorpay']);
        $this->assertSame(S::PENDING_PAYMENT, $unpaid->status);

        $other = $this->paidOrder();
        $other->items()->update(['plan_id' => Plan::where('kind', 'ai_access')->value('id')]);
        $mixed = $this->paidOrder();
        $mixed->items()->first()->replicate()->fill(['plan_id' => Plan::where('kind', 'wordpress')->value('id')])->save();

        $this->actingAs($this->staff());
        foreach ([$unpaid, $other, $mixed] as $order) {
            $this->assertRefused($order);
        }
    }

    public function test_an_install_in_progress_blocks_the_request_and_a_requested_refund_stops_a_queued_install(): void
    {
        $order = $this->paidOrder();
        $admin = $this->staff();
        $service = $order->services()->sole();
        app(DeploymentService::class)->assign($service, $this->server(), $admin);
        $deployment = app(DeploymentService::class)->deploy($service->fresh(['order', 'server', 'plan.resourceProfile']), $admin, 'dry_run');
        $this->actingAs($admin);
        $this->assertRefused($order);

        // The refund and the install crossed each other: the install must not start any more.
        Deployment::whereKey($deployment->id)->update(['status' => 'failed']);
        $this->post(route('admin.orders.refund-request', $order), ['reason' => 'x'])->assertSessionHas('success');
        Deployment::whereKey($deployment->id)->update(['status' => 'queued', 'mode' => 'live']);
        $done = app(DeploymentService::class)->execute($deployment->fresh());
        $this->assertSame('failed', $done->status);
        $this->assertStringContainsString('refund', $done->error_summary);
        $this->assertSame([S::REFUND_PENDING, 'pending_provisioning'], [$order->fresh()->status, $service->fresh()->status]);
    }

    public function test_only_staff_with_the_refund_permission_see_and_use_it(): void
    {
        $order = $this->paidOrder();
        $this->actingAs($this->staff('admin')); // Administrator has no orders.refund
        $this->get(route('admin.orders.show', $order))->assertOk()->assertDontSee('Request refund');
        $this->post(route('admin.orders.refund-request', $order), ['reason' => 'x'])->assertForbidden();
        $this->assertSame(S::AWAITING_PROVISIONING, $order->fresh()->status);
    }
}
