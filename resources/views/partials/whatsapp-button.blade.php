{{--
    Floating WhatsApp button (SEO/conversion checklist, 2026-12-19). The pre-filled message names the product the
    visitor is looking at, taken from the navigation labels (config/navigation.php), so it never invents a product name.
    Clicks are reported to GTM as "whatsapp_click" by resources/js/app.js. Number and wording: config/seo.php.
--}}
@if (config('seo.whatsapp.enabled') && ! request()->routeIs('checkout*'))
    @php
        $waRoute = request()->route();
        $waParam = $waRoute ? (string) (array_values($waRoute->parameters())[0] ?? '') : '';
        $waTopic = null;
        $waLinks = collect(config('navigation.products', []))->flatMap(fn ($g) => $g['links'] ?? [])
            ->merge(collect(config('navigation.header', []))->map(fn ($l) => [$l[0], $l[1], $l[2]]));
        foreach ($waLinks as $l) {
            if ($waRoute && $waRoute->getName() === $l[1] && $waParam === (string) ($l[2] ?? '')) {
                $waTopic = $l[0];
                break;
            }
        }
        $waText = $waTopic ? str_replace('{topic}', $waTopic, config('seo.whatsapp.message_topic')) : config('seo.whatsapp.message_default');
    @endphp
    <a class="dj-wa-float" href="https://wa.me/{{ config('seo.whatsapp.number') }}?text={{ rawurlencode($waText) }}"
       target="_blank" rel="noopener noreferrer" data-wa-float aria-label="Chat with us on WhatsApp (opens in a new tab)">
        <x-icon name="chat" :size="24" />
        <span class="dj-wa-float__label">WhatsApp us</span>
    </a>
@endif
