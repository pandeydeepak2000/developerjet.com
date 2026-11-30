<?php

namespace App\Support;

/**
 * Google tag (Analytics via Google Tag Manager), owner request 2026-11-30.
 * Admin → Settings → Business & invoices → Google Analytics & Search Console. Only rendered on the live site
 * (APP_ENV=production) so local, QA and test copies never send visits to the real property.
 */
class GoogleTag
{
    public const DEFAULT_ID = 'GTM-WDGFNR66';

    public static function id(): ?string
    {
        if (config('app.env') !== 'production' || ! Setting::bool('analytics.google_tag_enabled', true)) {
            return null;
        }

        $id = strtoupper(trim((string) Setting::get('analytics.google_tag_id', self::DEFAULT_ID)));

        return preg_match('/^[A-Z]{1,3}-[A-Z0-9]{4,20}$/', $id) ? $id : null;
    }
}
