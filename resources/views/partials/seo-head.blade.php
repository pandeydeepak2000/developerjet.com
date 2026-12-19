{{--
    Search and sharing tags for the public layout (SEO/conversion checklist, 2026-12-19): description, title, robots,
    canonical, Open Graph / Twitter cards and JSON-LD (Organization + WebSite on the home page, BreadcrumbList elsewhere).
    Pages set @section('title') and @section('meta_description'); @section('robots', 'noindex') opts a page out.
    Product/Offer JSON-LD is pushed by the product page; FAQPage is added by App\Http\Middleware\AddFaqSchema.
--}}
@php
    $seoSite = config('seo.site_name', 'DeveloperJet');
    $seoPageTitle = trim($__env->yieldContent('title', $seoSite));
    $seoTitle = $seoPageTitle.' · '.$seoSite;
    $seoDescription = trim($__env->yieldContent('meta_description', 'DeveloperJet runs AI agents, automation and developer tools on dedicated VPS servers, set up for you with full root access, clear billing and real support.'));
    $seoRobots = trim($__env->yieldContent('robots'));
    if ($seoRobots === '' && request()->routeIs(...config('seo.noindex_routes', []))) {
        $seoRobots = 'noindex, nofollow';
    }
    $seoIndexable = ! str_contains($seoRobots, 'noindex');
    $seoRoot = config('seo.canonical_root');
    $seoPath = trim(request()->path(), '/');
    $seoCanonical = $seoRoot.($seoPath === '' ? '/' : '/'.$seoPath);
    $seoImage = $seoRoot.'/'.ltrim(config('seo.og_image'), '/');
    $seoIsHome = request()->routeIs('home');
    // Section content arrives HTML-escaped; JSON-LD needs plain text.
    $seoPlain = fn (string $s) => html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $seoJson = fn (array $d) => json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
@endphp
    <meta name="description" content="{{ $seoPlain($seoDescription) }}">
    <title>{{ $seoPlain($seoTitle) }}</title>
@if ($seoRobots !== '')
    <meta name="robots" content="{{ $seoRobots }}">
@endif
@if ($seoIndexable)
    <link rel="canonical" href="{{ $seoCanonical }}">
@endif
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $seoSite }}">
    <meta property="og:locale" content="en_IN">
    <meta property="og:title" content="{{ $seoPlain($seoPageTitle) }}">
    <meta property="og:description" content="{{ $seoPlain($seoDescription) }}">
    <meta property="og:url" content="{{ $seoCanonical }}">
    <meta property="og:image" content="{{ $seoImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $seoSite }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoPlain($seoPageTitle) }}">
    <meta name="twitter:description" content="{{ $seoPlain($seoDescription) }}">
    <meta name="twitter:image" content="{{ $seoImage }}">
@if ($seoIndexable)
@if ($seoIsHome)
@php
    $seoOrg = array_filter([
        '@type' => 'Organization',
        '@id' => $seoRoot.'/#organization',
        'name' => $seoSite,
        'url' => $seoRoot.'/',
        'logo' => $seoRoot.'/images/logo.png',
        'email' => \App\Support\Setting::get('company.email') ?: null,
        'contactPoint' => [[
            '@type' => 'ContactPoint',
            'telephone' => config('seo.phone.e164'),
            'contactType' => 'sales',
            'areaServed' => 'IN',
        ]],
        'sameAs' => config('seo.social') ?: null,
    ]);
@endphp
    <script type="application/ld+json">{!! $seoJson(['@context' => 'https://schema.org', '@graph' => [
        $seoOrg,
        ['@type' => 'WebSite', '@id' => $seoRoot.'/#website', 'name' => $seoSite, 'url' => $seoRoot.'/', 'publisher' => ['@id' => $seoRoot.'/#organization']],
    ]]) !!}</script>
@else
    <script type="application/ld+json">{!! $seoJson(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $seoRoot.'/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => $seoPlain($seoPageTitle), 'item' => $seoCanonical],
    ]]) !!}</script>
@endif
@endif
