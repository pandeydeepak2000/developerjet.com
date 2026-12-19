<?php

/*
 | Search, sharing and contact settings for the public site (SEO/conversion checklist, 2026-12-19).
 |
 | Only real, already-published facts belong here. The phone/WhatsApp number is the one already shown on /contact.
 | Address, billing email and GSTIN are NOT here: they come from Admin → Settings → Business & invoices
 | (company.address / company.email / company.gstin) and are shown only once the owner has filled them in.
 | Social links stay empty until the owner gives the real profile URLs (they feed Organization "sameAs").
 */
return [
    'site_name' => 'DeveloperJet',

    // Canonical and og:url always use this origin, so www/non-www or http copies all point at one URL.
    'canonical_root' => rtrim((string) env('SEO_CANONICAL_ROOT', 'https://developerjet.com'), '/'),

    // Pages that must never appear in search results (account flow, cart, thank-you and internal pricing pages).
    // They get <meta name="robots" content="noindex"> and no canonical. Route-name patterns, as for routeIs().
    'noindex_routes' => [
        'cart.*', 'checkout*', 'login', 'register', 'password.*', 'verification.*',
        'business-automation.thanks', 'web-dev-pricing', 'services.wordpress-plan', 'services.webdevelopment',
    ],

    // 1200×630 sharing image for WhatsApp, LinkedIn, X and Facebook previews.
    'og_image' => 'images/og-default.png',

    'phone' => [
        'e164' => '+917688855600',
        'display' => '+91 76888 55600',
    ],

    'whatsapp' => [
        'enabled' => env('WHATSAPP_BUTTON_ENABLED', true),
        'number' => '917688855600',
        // {topic} is the product the visitor is looking at (from the navigation labels), when there is one.
        'message_topic' => 'Hi DeveloperJet, I would like to know more about {topic}.',
        'message_default' => 'Hi DeveloperJet, I would like to know more about your plans.',
    ],

    // Public profile URLs, e.g. 'https://www.linkedin.com/company/…'. Leave empty until confirmed by the owner.
    'social' => array_values(array_filter(explode(',', (string) env('SEO_SOCIAL_LINKS', '')))),
];
