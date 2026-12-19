<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Plan;

/**
 * Conversion events for Google Tag Manager's dataLayer (SEO/conversion checklist, 2026-12-19).
 *
 * Controllers queue an event; the next page that renders the layout pushes it (partials/analytics-events) and the
 * queue is emptied, so it survives the usual POST → redirect → GET. GA4, Google Ads, Meta Pixel and Clarity are
 * configured inside the GTM container (Admin → Settings → Google tag); no vendor script is hard-coded here.
 *
 * Never put personal data in an event (no name, email, phone or address): only IDs of our own records and amounts.
 */
class Analytics
{
    public const SESSION_KEY = 'analytics_events';

    private const MAX_QUEUED = 10;

    public static function queue(string $event, array $params = []): void
    {
        if (! app()->bound('session')) {
            return;
        }

        $session = session();
        $events = $session->get(self::SESSION_KEY, []);
        $events[] = ['event' => $event] + $params;
        $session->put(self::SESSION_KEY, array_slice($events, -self::MAX_QUEUED));
    }

    /** Events waiting to be pushed; reading them empties the queue. */
    public static function pull(): array
    {
        if (! app()->bound('session') || ! session()->isStarted()) {
            return [];
        }

        return session()->pull(self::SESSION_KEY, []);
    }

    public static function addToCart(Plan $plan, string $interval): void
    {
        $minor = $plan->priceFor($interval);
        self::queue('add_to_cart', ['ecommerce' => [
            'currency' => 'INR',
            'value' => $minor !== null ? $minor / 100 : null,
            'items' => [self::item($plan, $interval, $minor)],
        ]]);
    }

    public static function beginCheckout(int $totalMinor, array $items): void
    {
        self::queue('begin_checkout', ['ecommerce' => ['currency' => 'INR', 'value' => $totalMinor / 100, 'items' => $items]]);
    }

    /** Once per order: the session remembers which orders were already reported. */
    public static function purchase(Order $order): void
    {
        $reported = session()->get('analytics_purchases', []);
        if (in_array($order->id, $reported, true)) {
            return;
        }
        session()->put('analytics_purchases', array_slice([...$reported, $order->id], -20));

        self::queue('purchase', ['ecommerce' => [
            'transaction_id' => (string) $order->number,
            'currency' => (string) ($order->currency ?: 'INR'),
            'value' => (int) $order->total_minor / 100,
        ]]);
    }

    public static function item(Plan $plan, string $interval, ?int $minor): array
    {
        return array_filter([
            'item_id' => $plan->slug,
            'item_name' => $plan->name,
            'item_category' => $plan->category?->name,
            'item_variant' => $interval,
            'price' => $minor !== null ? $minor / 100 : null,
            'quantity' => 1,
        ], fn ($v) => $v !== null);
    }
}
