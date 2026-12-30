<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Service;
use App\Services\OrderException;

/**
 * Payment first → order accepted → service active (owner rule, 2026-12-30).
 *
 * The single place that decides whether an order may be worked on. It is called by the services AND by the model
 * `saving`/`creating` hooks (Order, Service, Deployment), so no page, bulk action, API, MCP tool or command can go
 * around it. The exception carries the order, so staff see a button to the order that needs attention.
 */
class ActivationGuard
{
    /** Why nothing may be built or activated for this order (null = OK). */
    public static function reason(Order $order): ?string
    {
        if (! $order->moneyReceived()) {
            return in_array($order->status, [OrderStatus::CANCELLED, OrderStatus::REFUNDED], true)
                ? 'Order '.$order->number.' is '.strtolower(OrderStatus::label($order->status)).', so it cannot be activated.'
                : 'Order '.$order->number.' has no verified payment, so it cannot be activated.';
        }
        if ($order->accepted_at === null) {
            return 'Please accept the order first ('.$order->number.').';
        }

        return null;
    }

    public static function assertOrder(Order $order): void
    {
        if ($reason = self::reason($order)) {
            throw new OrderException($reason, $order->id);
        }
    }

    /**
     * May this service become active? Its own order must be paid and accepted, and a service whose renewal is unpaid
     * past the grace period stays off until that renewal is paid (unless staff exempted the subscription).
     * Services without an order (created before orders existed) are not affected.
     */
    public static function assertService(Service $service): void
    {
        if ($service->order_id && $order = Order::find($service->order_id)) {
            self::assertOrder($order);
        }

        $sub = $service->exists ? $service->subscription()->first() : null;
        if (! $sub || $sub->suspension_exempt || ! $sub->renewal_order_id) {
            return;
        }
        if (! in_array($sub->status, [SubscriptionStatus::OVERDUE, SubscriptionStatus::SUSPENSION_PENDING, SubscriptionStatus::SUSPENDED], true)) {
            return;
        }
        $renewal = Order::find($sub->renewal_order_id);
        if ($renewal && ! $renewal->moneyReceived()) {
            throw new OrderException('Renewal order '.$renewal->number.' is not paid yet, so this service cannot be activated.', $renewal->id);
        }
    }
}
