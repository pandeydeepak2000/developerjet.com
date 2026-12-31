{{-- Google tag (Admin → Settings → Google Analytics & Search Console). Live site only, never on admin/staff pages, and
     nothing is requested from Google until the visitor pressed "Accept all cookies" (partials/cookie-bar). --}}
@php($googleTagId = \App\Support\GoogleTag::id())
@if ($googleTagId)
    <script>
        window.djLoadTag = function () {
            if (window.djTagLoaded) return;
            window.djTagLoaded = true;
            window.dataLayer = window.dataLayer || [];
            window.gtag = function () { dataLayer.push(arguments); };
            gtag('js', new Date());
            var s = document.createElement('script');
            s.async = true;
            s.src = 'https://www.googletagmanager.com/gtm.js?id={{ $googleTagId }}';
            document.head.appendChild(s);
        };
        if (/(?:^|; )dj_cookies=accepted/.test(document.cookie)) window.djLoadTag();
    </script>
@endif
