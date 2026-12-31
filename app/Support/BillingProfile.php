<?php

namespace App\Support;

use App\Http\Controllers\CustomerProfileController;
use App\Models\User;

/** The "Invoiced To" details: always taken from the client's saved profile (Profile → Billing details). */
class BillingProfile
{
    /** @param  array<string, mixed>  $fallback  used only while the profile has no billing details */
    public static function snapshot(User $user, array $fallback = []): array
    {
        $country = $user->billing_country ? (CustomerProfileController::COUNTRIES[$user->billing_country] ?? $user->billing_country) : null;
        $hasProfile = (bool) ($user->billing_address || $user->billing_company);
        $address = $user->billing_address
            ? trim(implode("\n", array_filter([
                $user->billing_address,
                collect([$user->billing_city, $user->billing_state, $user->billing_postcode])->filter()->implode(', '),
                $country,
            ])))
            : ($fallback['billing_address'] ?? null);

        return array_filter([
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'billing_name' => $user->billing_company ?: ($fallback['billing_name'] ?? $user->name),
            'billing_contact' => $user->billing_company ? $user->name : null,
            'billing_address' => $address,
            'billing_state' => $user->billing_state,
            'billing_country' => $user->billing_country,
            'gstin' => $user->gstin ?: ($hasProfile ? null : ($fallback['gstin'] ?? null)),
            'tax_id' => $user->tax_id,
            'account_type' => $user->account_type,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
