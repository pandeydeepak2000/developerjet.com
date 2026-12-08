@extends('layouts.app')

@section('title', 'Web Development Packages')
@section('meta_description', 'Professional web development services — landing pages, business websites and custom builds. 3 packages with upfront pricing. AI-assisted development, fast delivery.')

@section('content')
@php
$salesBase = 'https://wa.me/917688855600?text=';

$plans = [
    [
        'tier'     => 'Starter',
        'name'     => 'Landing Page / Basic Site',
        'price'    => '₹5,000',
        'tagline'  => 'Best for new businesses, startups and product launches that need a fast online presence.',
        'popular'  => false,
        'features' => [
            'Up to 5 pages (Home, About, Services, Contact + 1 more)',
            'Mobile-responsive design',
            'Fast loading (optimised images & code)',
            'Contact form with email notification',
            'Basic on-page SEO (title, meta, headings)',
            'Google Analytics integration',
            'SSL-ready setup',
        ],
        'not_included' => [
            'Blog or content management system',
            'Custom animations or interactive elements',
            'eCommerce / payment integration',
        ],
        'delivery' => '5–7 days',
        'ideal'    => 'Startups, freelancers, product launches',
        'sales'    => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the Web Development Starter package (₹5,000). Please share more details.'),
    ],
    [
        'tier'     => 'Standard',
        'name'     => 'Business Website',
        'price'    => '₹10,000',
        'tagline'  => 'Full-featured website for growing businesses that need content management and lead generation.',
        'popular'  => true,
        'features' => [
            'Up to 15 pages',
            'WordPress CMS (edit content yourself)',
            'Custom design to match your brand',
            'Blog or news section',
            'Advanced on-page SEO (schema, sitemap, robots.txt)',
            'Speed & Core Web Vitals optimisation',
            'Lead capture forms with CRM-ready setup',
            'WhatsApp chat button integration',
            'Google Analytics + Search Console setup',
            'Social media links & Open Graph tags',
        ],
        'not_included' => [
            'Custom web application or backend logic',
            'eCommerce store (available in Advanced)',
        ],
        'delivery' => '10–15 days',
        'ideal'    => 'SMBs, service businesses, agencies',
        'sales'    => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the Web Development Standard package (₹10,000). Please share more details.'),
    ],
    [
        'tier'     => 'Advanced',
        'name'     => 'Custom Web Project',
        'price'    => '₹20,000',
        'tagline'  => 'High-performance custom project — ecommerce, portals, booking systems and advanced integrations.',
        'popular'  => false,
        'features' => [
            'Unlimited pages',
            'Custom design from scratch',
            'eCommerce store (WooCommerce / custom)',
            'Booking or appointment system',
            'Membership or login-gated content',
            'Third-party API integrations (CRM, ERP, payment, maps)',
            'Custom admin dashboard',
            'Performance & security hardening',
            'Full SEO audit + technical SEO setup',
            'Admin training + documentation handover',
        ],
        'not_included' => [
            'Monthly maintenance (available separately)',
            'Post-launch content creation',
        ],
        'delivery' => '3–5 weeks',
        'ideal'    => 'eCommerce, portals, SaaS landing pages',
        'sales'    => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the Web Development Advanced package (₹20,000). Please share more details.'),
    ],
];

$compare = [
    ['Feature', 'Starter', 'Standard', 'Advanced'],
    ['Pages', 'Up to 5', 'Up to 15', 'Unlimited'],
    ['CMS (edit yourself)', '✗', '✓ WordPress', '✓ Custom'],
    ['Custom Design', 'Template', 'Child theme', 'From scratch'],
    ['Blog / News', '✗', '✓', '✓'],
    ['eCommerce', '✗', '✗', '✓'],
    ['SEO Setup', 'Basic', 'Advanced', 'Technical + Audit'],
    ['Booking / Membership', '✗', '✗', '✓'],
    ['API Integrations', '✗', 'Basic', 'Advanced'],
    ['Delivery', '5–7 days', '10–15 days', '3–5 weeks'],
    ['Price (starting from)', '₹5,000', '₹10,000', '₹20,000'],
];

$benefits = [
    ['spark',   'AI-Assisted Development',   'We use AI coding tools throughout the project — faster delivery, cleaner code and fewer post-launch bugs without compromising quality.'],
    ['search',  'SEO-First Structure',        'Every site is built with search engines in mind from day one: clean URLs, structured data, sitemap, fast loading and mobile-first design.'],
    ['rocket',  'Fast, Transparent Delivery', 'Clear milestones, regular updates and a fixed timeline you agree to before work starts. No surprise delays.'],
    ['shield',  'Secure Handover',            'SSL, secure admin, no unused plugins and updated dependencies — your site is production-ready, not a draft.'],
];

$faq = [
    ['What technology do you use to build websites?',
     'Most Standard and Advanced projects use WordPress with a custom child theme. For highly custom or application-style builds we use Laravel (PHP) or plain HTML/CSS/JS depending on the requirement.'],
    ['Is hosting included in the price?',
     'No. Hosting and domain are purchased separately. We recommend Hostinger, SiteGround or Bluehost India (₹150–400/month). We can help you set it up as part of the project at no extra charge.'],
    ['Can I edit the website myself after it is built?',
     'Yes. Standard and Advanced packages are built on WordPress so you can add pages, blog posts and update content without touching any code. We also provide a short admin walkthrough after handover.'],
    ['How is your pricing compared to other agencies?',
     'Our pricing is competitive for Indian small business websites. We keep costs low by using modern AI-assisted development tools, while maintaining the same quality as a traditional developer. No compromise on code quality or SEO.'],
    ['Do you offer EMI or staged payments?',
     'Yes. We typically take 50% upfront and 50% on delivery. For larger projects (₹20,000+) we can split across milestones. Contact us to discuss.'],
    ['Is the final price always the same as the starting price?',
     'The prices are starting points for the typical scope described. Final price is confirmed in a written quote before work begins. If your requirements are simpler, the final cost may be lower.'],
];
@endphp

{{-- Hero --}}
<section class="dj-page-hero" aria-labelledby="wd-title">
    <div class="dj-container">
        <div class="dj-page-hero__inner">
            <p class="dj-eyebrow"><span class="dj-eyebrow__icon"><x-icon name="browser" :size="16" /></span>Digital services · Web Development</p>
            <h1 id="wd-title">Web Development Packages</h1>
            <p class="dj-lede">From fast landing pages to custom web applications — three clear packages built for Indian businesses. AI-assisted development means faster delivery without cutting corners.</p>
            <div class="dj-actions">
                <a class="dj-btn dj-btn--primary dj-btn--lg" href="#packages">View packages <x-icon name="arrow-right" :size="18" /></a>
                <a class="dj-btn dj-btn--secondary dj-btn--lg" href="https://wa.me/917688855600?text={{ rawurlencode('Hi DeveloperJet, I am interested in web development. Please share more details.') }}" target="_blank" rel="noopener noreferrer">WhatsApp us</a>
            </div>
            <div class="dj-badges">
                <span class="dj-badge dj-badge--blue"><x-icon name="spark" :size="15" /> AI-assisted development</span>
                <span class="dj-badge"><x-icon name="search" :size="15" /> SEO-ready on delivery</span>
                <span class="dj-badge"><x-icon name="clock" :size="15" /> 5 days to 5 weeks</span>
            </div>
        </div>
    </div>
</section>

{{-- Plans --}}
<section class="dj-section" id="packages" aria-labelledby="wd-pkg-title">
    <div class="dj-container">
        <div class="dj-section-head">
            <p class="dj-eyebrow">Packages</p>
            <h2 id="wd-pkg-title">Choose the right package for your project</h2>
            <p class="dj-section-head__text">Prices are starting points — final scope and cost are confirmed in writing before any work begins. No work starts until you agree.</p>
        </div>
        <div class="dj-plan-grid dj-plan-grid--3">
            @foreach ($plans as $plan)
                <article class="dj-plan{{ $plan['popular'] ? ' dj-plan--featured' : '' }}" aria-labelledby="wd-plan-{{ \Illuminate\Support\Str::slug($plan['name']) }}">
                    @if ($plan['popular'])
                        <p class="dj-plan__badge">Most Popular</p>
                    @else
                        <p class="dj-plan__badge" aria-hidden="true"></p>
                    @endif
                    <header class="dj-plan__head">
                        <p class="dj-plan__tier">{{ $plan['tier'] }}</p>
                        <h3 class="dj-plan__name" id="wd-plan-{{ \Illuminate\Support\Str::slug($plan['name']) }}">{{ $plan['name'] }}</h3>
                        <p class="dj-plan__desc">{{ $plan['tagline'] }}</p>
                    </header>
                    <div class="dj-plan__price">
                        <p class="dj-plan__amount"><span class="price-amount">{{ $plan['price'] }}</span></p>
                        <p class="dj-plan__billing">Starting from · quote confirmed before work begins</p>
                        <p class="dj-plan__billing"><x-icon name="clock" :size="13" /> Delivery: {{ $plan['delivery'] }}</p>
                        <p class="dj-plan__billing"><x-icon name="user" :size="13" /> Ideal for: {{ $plan['ideal'] }}</p>
                    </div>
                    <div class="dj-plan__body">
                        <p class="dj-plan__label">What's included</p>
                        <ul class="dj-plan__features">
                            @foreach ($plan['features'] as $f)
                                <li><x-icon name="check" :size="16" />{{ $f }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="dj-plan__body">
                        <p class="dj-plan__label">Not included</p>
                        <ul class="dj-plan__features dj-plan__features--no">
                            @foreach ($plan['not_included'] as $f)
                                <li><x-icon name="x" :size="16" />{{ $f }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="dj-plan__actions">
                        <a class="plan-request" href="{{ $plan['sales'] }}" target="_blank" rel="noopener noreferrer">
                            Get started <x-icon name="arrow-right" :size="16" />
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
        <p class="dj-footnote"><x-icon name="info" :size="16" /> All prices in INR (₹) and exclude GST. Hosting, domain and third-party plugin licences are not included.</p>
    </div>
</section>

{{-- Comparison table --}}
<section class="dj-section dj-section--surface" aria-labelledby="wd-compare-title">
    <div class="dj-container">
        <div class="dj-section-head dj-section-head--center">
            <p class="dj-eyebrow">Compare</p>
            <h2 id="wd-compare-title">Feature comparison</h2>
            <p class="dj-section-head__text">A quick side-by-side of what each package includes.</p>
        </div>
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.88rem;min-width:520px">
                <thead>
                    <tr>
                        @foreach ($compare[0] as $i => $col)
                            <th style="text-align:{{ $i === 0 ? 'left' : 'center' }};padding:.65rem .9rem;border-bottom:2px solid var(--dj-border,#e2e8f0);font-weight:700;font-size:.8rem;text-transform:uppercase;letter-spacing:.06em;color:var(--dj-fg-muted,#64748b)">{{ $col }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_slice($compare, 1) as $j => $row)
                        <tr style="background:{{ $j % 2 === 0 ? 'transparent' : 'var(--dj-surface-alt,rgba(0,0,0,.025))' }}">
                            @foreach ($row as $i => $cell)
                                <td style="padding:.6rem .9rem;border-bottom:1px solid var(--dj-border,#e2e8f0);text-align:{{ $i === 0 ? 'left' : 'center' }};font-weight:{{ $i === 0 ? '500' : '400' }};color:{{ $cell === '✓' ? 'var(--dj-success,#16a34a)' : ($cell === '✗' ? 'var(--dj-fg-muted,#94a3b8)' : 'inherit') }}">{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

{{-- Why us --}}
<section class="dj-section" aria-labelledby="wd-why-title">
    <div class="dj-container">
        <div class="dj-section-head dj-section-head--center">
            <p class="dj-eyebrow">Why DeveloperJet</p>
            <h2 id="wd-why-title">What sets our builds apart</h2>
        </div>
        <div class="dj-cap-grid">
            @foreach ($benefits as [$icon, $title, $text])
                <article class="dj-cap">
                    <div class="dj-cap__top"><span class="dj-cap__icon"><x-icon :name="$icon" :size="20" /></span></div>
                    <h3>{{ $title }}</h3>
                    <p>{{ $text }}</p>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- FAQ --}}
<section class="dj-section dj-section--surface" aria-labelledby="wd-faq-title">
    <div class="dj-container dj-faq-layout">
        <div class="dj-faq-layout__aside">
            <p class="dj-eyebrow">FAQ</p>
            <h2 id="wd-faq-title">Common questions</h2>
            <p class="dj-section-head__text">Not sure which package fits? Message us on WhatsApp — we'll recommend the right one based on your business in a few messages.</p>
            <div class="dj-actions">
                <a class="dj-btn dj-btn--primary" href="https://wa.me/917688855600?text={{ rawurlencode('Hi DeveloperJet, I have a question about your web development packages.') }}" target="_blank" rel="noopener noreferrer">
                    <x-icon name="chat" :size="18" /> WhatsApp us
                </a>
                <a class="dj-btn dj-btn--secondary" href="{{ route('contact') }}">Contact form</a>
            </div>
        </div>
        <div class="dj-faq">
            @foreach ($faq as $i => [$q, $a])
                <details class="dj-faq__item" @if ($i === 0) open @endif>
                    <summary>{{ $q }} <x-icon name="chevron-down" :size="20" /></summary>
                    <p>{{ $a }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

<x-cta variant="services" primary-url="#packages" />
@endsection
