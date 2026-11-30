<?php

namespace App\Support;

use App\Http\Controllers\CustomerProfileController;
use Illuminate\Http\Request;

/**
 * Personal / Business customer accounts (owner request 2026-11-30).
 *
 *  - Business account in India: company name and a GSTIN are required.
 *  - Business account elsewhere: company name required, tax / VAT ID optional.
 *  - Personal account: no company or tax fields.
 */
class BusinessAccount
{
    public const TYPES = ['personal' => 'Personal account', 'business' => 'Business account'];

    public const GSTIN_REGEX = '/^[0-9]{2}[A-Z0-9]{13}$/';

    /** Upper-case and strip spaces from the tax numbers before validation. */
    public static function normalise(Request $request): void
    {
        foreach (['gstin', 'tax_id'] as $field) {
            if (filled($request->input($field))) {
                $request->merge([$field => strtoupper(preg_replace('/\s+/', '', (string) $request->input($field)))]);
            }
        }
        // Only the number that fits the country counts: GSTIN in India, tax / VAT ID elsewhere.
        if ($request->has('billing_country')) {
            $request->merge($request->input('billing_country') === 'IN' ? ['tax_id' => null] : ['gstin' => null]);
        }
    }

    /** Validation rules for the business fields; $isBusiness is the account type being saved. */
    public static function rules(bool $isBusiness, bool $companyRequired = true): array
    {
        if (! $isBusiness) {
            return [];
        }

        return [
            'billing_company' => [$companyRequired ? 'required' : 'nullable', 'string', 'max:150'],
            'billing_country' => ['required', 'string', 'in:'.implode(',', array_keys(CustomerProfileController::COUNTRIES))],
            'gstin' => ['nullable', 'required_if:billing_country,IN', 'string', 'regex:'.self::GSTIN_REGEX],
            'tax_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9.\/-]{4,40}$/'],
        ];
    }

    public static function messages(): array
    {
        return [
            'gstin.required_if' => 'A GSTIN is required for a business account in India.',
            'gstin.regex' => 'Enter a valid 15-character GSTIN, e.g. 27ABCDE1234F1Z5.',
            'tax_id.regex' => 'Use letters, numbers, dots, slashes or hyphens only (4 to 40 characters).',
            'billing_company.required' => 'Enter your company or business name.',
        ];
    }
}
