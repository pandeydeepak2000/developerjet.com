<?php

return [
    // Razorpay REST base (documented public API). Credentials live encrypted in the settings table.
    'razorpay_api' => 'https://api.razorpay.com/v1',

    // Dodo Payments (owner request 2026-11-30): hosted checkout, off until enabled in Admin → Settings → Payments.
    // Documented hosts: test keys (dodo_test_…) only work on the test host, live keys (dodo_live_…) on the live host.
    'dodo_api' => [
        'test' => 'https://test.dodopayments.com',
        'live' => 'https://live.dodopayments.com',
    ],
    // Standard Webhooks timestamp tolerance (seconds), as documented by Dodo.
    'dodo_webhook_tolerance' => 300,

    // Supported payment methods: Razorpay and Dodo Payments (online, each switched on by admin) and the DeveloperJet
    // wallet. PTSure was removed on owner request.

    // GST on online (Razorpay) payments; an order paid fully from the wallet carries no GST (owner decision).
    // Admin → Settings → Tax "Standard rate" overrides this. Set GST_PERCENT= (empty) to disable the default.
    'gst_percent' => env('GST_PERCENT', 18),

    // Text shown under the Razorpay option at checkout.
    'razorpay_powered_by' => env('RAZORPAY_POWERED_BY', 'JixPay'),

    // Gateway order amount may not drift from the stored attempt amount.
    'currency' => 'INR',
];
