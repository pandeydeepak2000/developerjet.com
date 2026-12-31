<?php

namespace App\Http\Controllers;

use App\Models\TopupRequest;
use App\Support\Money;
use App\Support\SalesChat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** /chat/sales → WhatsApp with a short ready-made message. */
class SalesChatController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        if (! SalesChat::enabled()) {
            return redirect()->route('contact');
        }

        $about = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) (is_string($request->query('about')) ? $request->query('about') : ''))));
        $id = $request->query('topup');
        $topup = $request->user() && is_string($id) && ctype_digit($id)
            ? TopupRequest::where('user_id', $request->user()->id)->find((int) $id)
            : null;

        $message = match (true) {
            $topup !== null => 'Hi DeveloperJet, I want to add '.Money::inr($topup->amount_minor)." to my wallet by UPI or bank transfer (request #{$topup->id}).",
            str_starts_with($about, 'help with ') => 'Hi DeveloperJet, I need '.mb_substr($about, 0, 80).'.',
            $about !== '' => str_replace('{topic}', mb_substr($about, 0, 80), (string) config('seo.whatsapp.message_topic')),
            default => (string) config('seo.whatsapp.message_default'),
        };

        return redirect()->away(SalesChat::whatsappUrl($message))->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
    }
}
