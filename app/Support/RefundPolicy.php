<?php

namespace App\Support;

use App\Models\ProductCategory;

/**
 * The refund rule for products that run on a VPS (owner decision 2026-12-31): full refund until the VPS is active,
 * non-refundable afterwards. One wording for the refund page, the terms, the FAQs and the checkout.
 * AI All-Access and digital services are not covered here; their rules wait for the owner.
 */
class RefundPolicy
{
    public const VPS = 'VPS plans are non-refundable once your VPS is active. If you have paid and your VPS is not active yet, you can get a full refund: open a support ticket or contact Sales.';

    public const VPS_QUESTION = 'Can I get a refund?';

    /** @return list<string> names of the products in the live catalogue that run on a VPS */
    public static function vpsProducts(): array
    {
        return ProductCategory::where('is_active', true)
            ->whereNotIn('slug', Features::hiddenCategories())
            ->whereHas('plans', fn ($q) => $q->where('is_active', true)->where('kind', 'hosting'))
            ->orderBy('sort_order')->orderBy('id')->pluck('name')->all();
    }
}
