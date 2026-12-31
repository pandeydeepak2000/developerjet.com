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
    // Title and description from the keyword map, when the page is in it (config/seo_pages.php). Never for a search result.
    $seoMap = request()->query('q') ? null : config('seo_pages')['/'.$seoPath] ?? null;
    if ($seoMap) {
        $seoTitle = $seoMap[1];
        $seoDescription = $seoMap[2] ?? $seoDescription;
    }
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
    <meta property="og:title" content="{{ $seoPlain($seoMap ? $seoTitle : $seoPageTitle) }}">
    <meta property="og:description" content="{{ $seoPlain($seoDescription) }}">
    <meta property="og:url" content="{{ $seoCanonical }}">
    <meta property="og:image" content="{{ $seoImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $seoSite }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoPlain($seoMap ? $seoTitle : $seoPageTitle) }}">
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
        'sameAs' => config('seo.social') ?: null,
    ]);
@endphp
    <script type="application/ld+json">{!! $seoJson(['@context' => 'https://schema.org', '@graph' => [
        $seoOrg,
        ['@type' => 'WebSite', '@id' => $seoRoot.'/#website', 'name' => $seoSite, 'url' => $seoRoot.'/', 'publisher' => ['@id' => $seoRoot.'/#organization']],
    ]]) !!}</script>
@else
@php
    $seoSection = ['docs' => ['Documentation', '/docs'], 'compare' => ['Compare products', '/compare'], 'services' => ['Digital services', '/digital-services']][explode('/', $seoPath)[0]] ?? null;
    $seoCrumbs = [['Home', $seoRoot.'/']];
    if ($seoSection && str_contains($seoPath, '/')) {
        $seoCrumbs[] = [$seoSection[0], $seoRoot.$seoSection[1]];
    }
    $seoCrumbs[] = [$seoPlain(trim($__env->yieldContent('breadcrumb')) ?: $seoPageTitle), $seoCanonical];
@endphp
    <script type="application/ld+json">{!! $seoJson(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(
        fn ($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]], $seoCrumbs, array_keys($seoCrumbs))]) !!}</script>
@endif
@endif
