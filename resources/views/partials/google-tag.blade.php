{{-- Google tag (Admin → Settings → Google Analytics & Search Console). Live site only; never on admin/staff pages. --}}
@php($googleTagId = \App\Support\GoogleTag::id())
@if ($googleTagId)
    <script async src="https://www.googletagmanager.com/gtm.js?id={{ $googleTagId }}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
    </script>
@endif
