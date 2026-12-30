<?php

namespace App\Services;

use App\Support\Setting;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google reCAPTCHA v2 ("I'm not a robot"). Keys are saved in Admin → Settings (secret encrypted). It only protects
 * the forms after the saved key pair has passed a real test, so a wrong key can never lock everybody out. If it
 * still goes wrong: `php artisan recaptcha:off`.
 */
class Recaptcha
{
    public const FIELD = 'g-recaptcha-response';

    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    public function siteKey(): ?string
    {
        return Setting::get('security.recaptcha.site_key');
    }

    public function configured(): bool
    {
        return Setting::has('security.recaptcha.site_key') && Setting::has('security.recaptcha.secret_key');
    }

    /** The key pair saved right now has passed the test. Changing either key needs a new test. */
    public function tested(): bool
    {
        return $this->configured() && hash_equals($this->fingerprint(), (string) Setting::get('security.recaptcha.tested', ''));
    }

    public function enabled(): bool
    {
        return Setting::bool('security.recaptcha.enabled') && $this->tested();
    }

    /** Ask Google whether the visitor's answer is genuine. Any problem counts as "no". */
    public function passes(mixed $token): bool
    {
        if (! is_string($token) || $token === '' || strlen($token) > 8000 || ! $this->configured()) {
            return false;
        }

        try {
            return Http::asForm()->timeout(8)
                ->post(self::VERIFY_URL, ['secret' => Setting::get('security.recaptcha.secret_key'), 'response' => $token])
                ->json('success') === true;
        } catch (Throwable) {
            return false;
        }
    }

    public function switchOn(): void
    {
        Setting::set('security.recaptcha.tested', $this->fingerprint());
        Setting::set('security.recaptcha.enabled', '1');
    }

    public function switchOff(): void
    {
        Setting::set('security.recaptcha.enabled', '0');
    }

    private function fingerprint(): string
    {
        return hash_hmac('sha256', Setting::get('security.recaptcha.site_key').'|'.Setting::get('security.recaptcha.secret_key'), (string) config('app.key'));
    }
}
