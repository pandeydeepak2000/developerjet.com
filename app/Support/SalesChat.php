<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * "Contact" / "Sales" buttons open WhatsApp through our own /chat/sales address, so the number is never printed on a page.
 * It is entered in Admin → Settings; until then the buttons are hidden.
 */
class SalesChat
{
    public static function number(): ?string
    {
        $digits = ltrim((string) preg_replace('/\D+/', '', (string) Setting::get('sales.phone')), '0');
        if (strlen($digits) === 10) {
            $digits = '91'.$digits; // an Indian mobile number typed without the country code
        }

        return strlen($digits) >= 11 && strlen($digits) <= 15 ? $digits : null;
    }

    public static function enabled(): bool
    {
        return self::number() !== null;
    }

    /** Link for a button. `$about` is the product or page the visitor is looking at. */
    public static function link(?string $about = null): string
    {
        return route('chat.sales', array_filter(['about' => $about]));
    }

    /** Where a "Contact" / "Sales" button goes: WhatsApp, or the contact page while no number is saved. */
    public static function url(?string $about = null): string
    {
        return self::enabled() ? self::link($about) : route('contact');
    }

    /** Link attributes for such a button; WhatsApp opens in a new tab. */
    public static function attrs(?string $about = null): HtmlString
    {
        return new HtmlString('href="'.e(self::url($about)).'"'.(self::enabled() ? ' target="_blank" rel="noopener nofollow"' : ''));
    }

    public static function whatsappUrl(string $message): string
    {
        return 'https://wa.me/'.self::number().'?text='.rawurlencode($message);
    }
}
