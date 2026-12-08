@extends('layouts.app')

@section('title', 'WordPress Development Packages')
@section('meta_description', 'Professional WordPress websites built for your business — 3 clear packages with upfront pricing. AI-assisted development, premium theme included. Contact our team to get started.')

@section('content')
@php
$salesBase = 'https://wa.me/917688855600?text=';

$plans = [
    [
        'tier'     => 'Starter',
        'name'     => 'Basic WordPress Site',
        'price'    => '₹5,000',
        'tagline'  => 'Perfect for personal sites, small businesses and landing pages.',
        'popular'  => false,
        'features' => [
            'Up to 5 pages',
            'Free / starter premium theme',
            'Mobile-responsive design',
            'Contact form setup',
            'Basic on-page SEO',
            'Plugin installation & configuration',
            'Google Analytics integration',
        ],
        'not_included' => [
            'Custom design or child theme',
            'Blog or news section',
            'WooCommerce / ecommerce',
        ],
        'delivery' => '1–2 weeks',
        'sales'    => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the WordPress Starter package (₹5,000). Please share more details.'),
    ],
    [
        'tier'     => 'Standard',
        'name'     => 'Business WordPress Site',
        'price'    => '₹10,000',
        'tagline'  => 'Full-featured site for growing businesses and service providers.',
        'popular'  => true,
        'features' => [
            'Up to 15 pages',
            'Premium theme included (Astra Pro / GeneratePress)',
            'Custom design & child theme',
            'Blog or news section',
            'Advanced on-page SEO',
            'Speed & performance optimisation',
            'Contact & inquiry forms',
            'WhatsApp / social media integration',
            'Google Analytics + Search Console setup',
        ],
        'not_included' => [
            'Custom theme built from scratch',
            'Membership or booking system',
        ],
        'delivery' => '2–3 weeks',
        'sales'    => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the WordPress Standard package (₹10,000). Please share more details.'),
    ],
    [
        'tier'     => 'Advanced',
        'name'     => 'Custom WordPress Project',
        'price'    => '₹20,000',
        'tagline'  => 'Complex builds — ecommerce, portals, booking and custom functionality.',
        'popular'  => false,
        'features' => [
            'Unlimited pages',
            'Premium theme + custom child theme',
            'WooCommerce or ecommerce store',
            'Membership or booking system',
            'Advanced plugin integrations',
            'Performance & security hardening',
            'Custom admin panel features',
            'Admin walkthrough & training session',
        ],
        'not_included' => [
            'Ongoing monthly maintenance',
            'Post-launch content updates',
        ],
        'delivery' => '4–6 weeks',
        'sales'    => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the WordPress Advanced package (₹20,000). Please share more details.'),
    ],
];

$themeInfo = [
    ['Astra Pro', 'Lightweight, fast and compatible with every page builder. Used on 2M+ WordPress sites worldwide.'],
    ['GeneratePress', 'Speed-focused, accessibility-ready theme. Ideal for clean, professional business sites.'],
    ['Divi / Elementor Pro', 'Visual drag-and-drop builder for clients who want to edit pages themselves after handover.'],
];

$benefits = [
    ['spark',    'AI-Assisted Development',  'We use AI tools throughout the build — faster delivery, fewer errors, and clean code — without cutting corners on quality.'],
    ['rocket',   'Live in Weeks, Not Months', 'A Starter site ships in 1–2 weeks. We follow a milestone-based process so you always know where your project stands.'],
    ['shield',   'Secure & Up to Date',       'Plugins, themes and WordPress core are updated and security-hardened before handover. No insecure defaults.'],
    ['headset',  'You Control Everything',    'We hand over the admin login with a walkthrough. Your site — your content, your data — no lock-in.'],
];

$faq = [
    ['Do I need to pay for a theme separately?',
     'For the Standard and Advanced packages, a premium theme licence (Astra Pro or GeneratePress, ~₹3,000–5,000/year) is included in the project price. For the Starter package we use a free or freemium theme — no extra cost.'],
    ['Do I need to buy hosting separately?',
     'Yes. Hosting is not included in the development price. We recommend SiteGround, Hostinger or Bluehost India (₹150–400/month). We can help you set it up as part of the project.'],
    ['Will I be able to edit the site myself after handover?',
     'Yes. All sites are built with an intuitive admin panel. We also provide a short walkthrough session so you can add pages, posts and products on your own.'],
    ['Is the price fixed or just a starting point?',
     'The prices listed are starting points for typical scope. Final price is confirmed in a written quote before any work begins — nothing is charged until you agree.'],
    ['What if I need ongoing maintenance after the project?',
     'We offer a separate Website Maintenance service for monthly updates, backups and small changes. Ask our team for details when you contact us.'],
    ['How do you use AI in development?',
     'We use AI coding assistants (like Claude Code and Cursor) to build faster and spot issues early. The result is clean, well-structured code — the same quality as traditional development but delivered in less time.'],
];
@endphp

{{-- Hero --}}
<section class="dj-page-hero" aria-labelledby="wp-plan-title">
    <div class="dj-container">
        <div class="dj-page-hero__inner">
            <p class="dj-eyebrow"><span class="dj-eyebrow__icon"><x-icon name="globe" :size="16" /></span>Digital services · WordPress</p>
            <h1 id="wp-plan-title">WordPress Development Packages</h1>
            <p class="dj-lede">Professional WordPress websites built for your business — from simple landing pages to full ecommerce stores. Three clear packages, upfront pricing, and no work starts until you agree a quote.</p>
            <div class="dj-actions">
                <a class="dj-btn dj-btn--primary dj-btn--lg" href="#packages">View packages <x-icon name="arrow-right" :size="18" /></a>
                <a class="dj-btn dj-btn--secondary dj-btn--lg" href="https://wa.me/917688855600?text={{ rawurlencode('Hi DeveloperJet, I am interested in WordPress development. Please share more details.') }}" target="_blank" rel="noopener noreferrer">WhatsApp us</a>
            </div>
            <div class="dj-badges">
                <span class="dj-badge dj-badge--blue"><x-icon name="spark" :size="15" /> AI-assisted development</span>
                <span class="dj-badge"><x-icon name="check" :size="15" /> Premium theme included</span>
                <span class="dj-badge"><x-icon name="clock" :size="15" /> Delivered in 1–6 weeks</span>
            </div>
        </div>
    </div>
</section>

{{-- Plans --}}
<section class="dj-section" id="packages" aria-labelledby="wp-plan-pkg-title">
    <div class="dj-container">
        <div class="dj-section-head">
            <p class="dj-eyebrow">Packages</p>
            <h2 id="wp-plan-pkg-title">Choose the right package for your business</h2>
            <p class="dj-section-head__text">Prices are starting points — final scope and cost are confirmed in a written quote before any work begins.</p>
        </div>
        <div class="dj-plan-grid dj-plan-grid--3">
            @foreach ($plans as $plan)
                <article class="dj-plan{{ $plan['popular'] ? ' dj-plan--featured' : '' }}" aria-labelledby="wp-plan-{{ \Illuminate\Support\Str::slug($plan['name']) }}">
                    @if ($plan['popular'])
                        <p class="dj-plan__badge">Most Popular</p>
                    @else
                        <p class="dj-plan__badge" aria-hidden="true"></p>
                    @endif
                    <header class="dj-plan__head">
                        <p class="dj-plan__tier">{{ $plan['tier'] }}</p>
                        <h3 class="dj-plan__name" id="wp-plan-{{ \Illuminate\Support\Str::slug($plan['name']) }}">{{ $plan['name'] }}</h3>
                        <p class="dj-plan__desc">{{ $plan['tagline'] }}</p>
                    </header>
                    <div class="dj-plan__price">
                        <p class="dj-plan__amount"><span class="price-amount">{{ $plan['price'] }}</span></p>
                        <p class="dj-plan__billing">Starting from · quote confirmed before work starts</p>
                        <p class="dj-plan__billing"><x-icon name="clock" :size="13" /> Delivery: {{ $plan['delivery'] }}</p>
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
        <p class="dj-footnote"><x-icon name="info" :size="16" /> All prices are in Indian Rupees (₹) and exclude GST. Hosting and domain are not included — we can help you choose and set up both.</p>
    </div>
</section>

{{-- Theme section --}}
<section class="dj-section dj-section--surface" aria-labelledby="wp-theme-title">
    <div class="dj-container">
        <div class="dj-section-head">
            <p class="dj-eyebrow">Premium Themes</p>
            <h2 id="wp-theme-title">What theme will your site use?</h2>
            <p class="dj-section-head__text">Standard and Advanced packages include a premium theme licence. We pick the best fit for your project — you keep the licence after handover.</p>
        </div>
        <div class="dj-grid-3">
            @foreach ($themeInfo as [$name, $desc])
                <article class="dj-card">
                    <span class="dj-card__icon"><x-icon name="browser" :size="22" /></span>
                    <h3>{{ $name }}</h3>
                    <p>{{ $desc }}</p>
                </article>
            @endforeach
        </div>
        <p class="dj-footnote" style="margin-top:1.5rem"><x-icon name="info" :size="16" /> Starter package uses a high-quality free theme (Astra, Neve or OceanWP) — no extra cost. Premium licences for Standard and Advanced packages (~₹3,000–5,000/year value) are included in the project price.</p>
    </div>
</section>

{{-- Why us --}}
<section class="dj-section" aria-labelledby="wp-why-title">
    <div class="dj-container">
        <div class="dj-section-head dj-section-head--center">
            <p class="dj-eyebrow">Why DeveloperJet</p>
            <h2 id="wp-why-title">What you get with every project</h2>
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
<section class="dj-section dj-section--surface" aria-labelledby="wp-faq-title">
    <div class="dj-container dj-faq-layout">
        <div class="dj-faq-layout__aside">
            <p class="dj-eyebrow">FAQ</p>
            <h2 id="wp-faq-title">Common questions</h2>
            <p class="dj-section-head__text">Still deciding? Talk to us on WhatsApp — we'll recommend the right package for your business in a few messages.</p>
            <div class="dj-actions">
                <a class="dj-btn dj-btn--primary" href="https://wa.me/917688855600?text={{ rawurlencode('Hi DeveloperJet, I have a question about your WordPress development packages.') }}" target="_blank" rel="noopener noreferrer">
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
