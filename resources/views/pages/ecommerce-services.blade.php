@extends('layouts.app')

@section('title', 'Ecommerce Development')
@section('meta_description', 'Custom ecommerce stores and online shops built to your requirements. Three packages available — quoted from your needs before work starts.')

@section('content')
    @php
        $salesBase = 'https://wa.me/917688855600?text=';
        $plans = [
            [
                'name' => 'Starter Store',
                'tagline' => 'A clean, functional online store for new businesses.',
                'features' => [
                    'Up to 50 products',
                    'Payment gateway integration',
                    'Mobile-responsive design',
                    'Product categories and filters',
                    'Basic SEO setup',
                    'Contact and inquiry form',
                ],
                'not_included' => [
                    'Custom checkout flows',
                    'Multi-currency support',
                    'Advanced inventory tools',
                ],
                'sales' => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the Ecommerce Development Starter Store package.'),
            ],
            [
                'name' => 'Growth Store',
                'tagline' => 'A full-featured store ready to scale with your business.',
                'features' => [
                    'Up to 200 products',
                    'Payment gateway + UPI integration',
                    'Blog and content pages',
                    'Advanced SEO setup',
                    'Inventory management',
                    'Customer accounts and order history',
                    'Discount and coupon system',
                ],
                'not_included' => [
                    'Third-party ERP or CRM integration',
                    'Custom mobile app',
                ],
                'sales' => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the Ecommerce Development Growth Store package.'),
            ],
            [
                'name' => 'Advanced Store',
                'tagline' => 'A high-performance store with custom features and integrations.',
                'features' => [
                    'Unlimited products',
                    'Custom checkout and cart flows',
                    'Multi-currency and multi-language',
                    'Third-party API integrations (CRM, ERP, logistics)',
                    'Advanced analytics dashboard',
                    'Priority support during launch',
                    'Custom admin panel features',
                ],
                'not_included' => [
                    'Ongoing server management',
                    'Post-launch content updates',
                ],
                'sales' => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the Ecommerce Development Advanced Store package.'),
            ],
        ];

        $steps = [
            ['chat', 'Share your requirements', 'Tell us about your products, target audience and must-have features using a short form.'],
            ['book', 'Receive a scoped quote', 'We review your requirements and send a detailed quote with scope, timeline and price.'],
            ['check', 'Accept and start', 'Accepting opens a project in your dashboard. Nothing is charged until you accept a quote.'],
            ['activity', 'Review and approve', 'Approve each milestone or request revisions until everything is exactly right.'],
        ];

        $benefits = [
            ['rocket', 'Fast Time to Market', 'We follow a clear milestone-based process so your store launches on a schedule you agree to upfront.'],
            ['shield', 'Secure by Default', 'Payment integrations, SSL and secure admin configurations are part of every build — not an afterthought.'],
            ['search', 'SEO-Ready Structure', 'Clean URLs, structured product data and speed-optimised code help your store rank from day one.'],
            ['headset', 'Transparent Process', 'Every milestone is reviewed and approved by you before we move on. No surprises at the end.'],
        ];

        $techStack = [
            ['WooCommerce', 'globe', 'The most widely used ecommerce platform on WordPress — flexible, extensible and well-supported.'],
            ['Laravel / Custom', 'code', 'Fully custom ecommerce backends when WooCommerce is not the right fit for your requirements.'],
            ['Razorpay / PayU', 'card', 'Indian payment gateways with UPI, card, net banking and wallet support built in.'],
            ['REST APIs', 'network', 'First and third-party API integrations for logistics, inventory, CRM and ERP systems.'],
            ['MySQL / PostgreSQL', 'disk', 'Reliable relational databases for products, orders, customers and stock management.'],
            ['Tailwind / Blade', 'browser', 'Fast, responsive frontends that work on every screen and load quickly for every customer.'],
        ];

        $faq = [
            ['Do you work with WooCommerce?', 'Yes. Most of our ecommerce projects are built on WooCommerce, but we also build fully custom stores using Laravel when the requirements call for it.'],
            ['Can I add more products later?', 'Yes. We build your store\'s admin so you can add, edit and remove products yourself without touching any code.'],
            ['Which payment gateways do you support?', 'We integrate Razorpay, PayU and other major Indian gateways with UPI, card, net banking and wallet support. International gateways are available on request.'],
            ['How long does a store take to build?', 'Timelines depend on scope and are confirmed in your quote. A Starter Store typically takes 2–3 weeks; a custom Advanced build can take 6–10 weeks.'],
            ['Is the price fixed or just a starting point?', 'The prices on this page are starting points. Final price and scope are confirmed in a written quote that you accept before any work begins — nothing is charged automatically.'],
        ];
    @endphp

    {{-- 1. Hero --}}
    <section class="dj-page-hero" aria-labelledby="ecom-title">
        <div class="dj-container">
            <div class="dj-page-hero__inner">
                <p class="dj-eyebrow"><span class="dj-eyebrow__icon"><x-icon name="cart" :size="16" /></span>Digital services</p>
                <h1 id="ecom-title">Ecommerce Development</h1>
                <p class="dj-lede">Custom online stores and ecommerce solutions built to your requirements. Every package is quoted from your needs before any work begins — nothing is charged automatically.</p>
                <div class="dj-actions">
                    <a class="dj-btn dj-btn--primary dj-btn--lg" href="#packages">View packages <x-icon name="arrow-right" :size="18" /></a>
                    <a class="dj-btn dj-btn--secondary dj-btn--lg" href="{{ route('digital-services') }}">All digital services</a>
                </div>
            </div>
        </div>
    </section>

    {{-- 2. Packages --}}
    <section class="dj-section" id="packages" aria-labelledby="ecom-pkg-title">
        <div class="dj-container">
            <div class="dj-section-head">
                <p class="dj-eyebrow">Packages</p>
                <h2 id="ecom-pkg-title">Choose a starting point</h2>
                <p class="dj-section-head__text">Package names and scope serve as a starting point. Final scope, timeline and price are agreed in your quote — nothing is fixed until you accept.</p>
            </div>
            <div class="dj-plan-grid dj-plan-grid--3">
                @foreach ($plans as $plan)
                    <article class="dj-plan" aria-labelledby="ecom-plan-{{ \Illuminate\Support\Str::slug($plan['name']) }}">
                        <header class="dj-plan__head">
                            <h3 class="dj-plan__name" id="ecom-plan-{{ \Illuminate\Support\Str::slug($plan['name']) }}">{{ $plan['name'] }}</h3>
                            <p class="dj-plan__desc">{{ $plan['tagline'] }}</p>
                        </header>
                        <div class="dj-plan__price">
                            <p class="dj-plan__amount--pending">Quote on request</p>
                            <p class="dj-plan__billing">Agreed with you before work starts</p>
                        </div>
                        <div class="dj-plan__body">
                            <p class="dj-plan__label">Typical scope</p>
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
                            <a class="plan-request" href="{{ $plan['sales'] }}" target="_blank" rel="noopener noreferrer">Contact Sales <x-icon name="arrow-right" :size="16" /></a>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 3. Why choose us --}}
    <section class="dj-section dj-section--surface" aria-labelledby="ecom-why-title">
        <div class="dj-container">
            <div class="dj-section-head dj-section-head--center">
                <p class="dj-eyebrow">Why DeveloperJet</p>
                <h2 id="ecom-why-title">What sets our ecommerce builds apart</h2>
                <p class="dj-section-head__text">Every store we build is delivered as a project with milestones, reviews and a written quote before any work begins.</p>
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

    {{-- 4. Tech stack --}}
    <section class="dj-section" aria-labelledby="ecom-tech-title">
        <div class="dj-container">
            <div class="dj-section-head">
                <p class="dj-eyebrow">Technologies</p>
                <h2 id="ecom-tech-title">What we build with</h2>
                <p class="dj-section-head__text">We choose the right stack for your requirements rather than fitting every project into one template.</p>
            </div>
            <div class="dj-grid-3">
                @foreach ($techStack as [$name, $icon, $desc])
                    <article class="dj-card">
                        <span class="dj-card__icon"><x-icon :name="$icon" :size="22" /></span>
                        <h3>{{ $name }}</h3>
                        <p>{{ $desc }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 5. How it works --}}
    <section class="dj-section dj-section--surface" aria-labelledby="ecom-how-title">
        <div class="dj-container">
            <div class="dj-section-head dj-section-head--center">
                <p class="dj-eyebrow">How it works</p>
                <h2 id="ecom-how-title">From requirements to delivery</h2>
            </div>
            <ol class="dj-flow dj-flow--four">
                @foreach ($steps as $i => [$icon, $title, $text])
                    <li class="dj-flow__step">
                        <span class="dj-flow__icon"><x-icon :name="$icon" :size="22" /></span>
                        <span class="dj-flow__num">Step {{ $i + 1 }}</span>
                        <h3>{{ $title }}</h3>
                        <p>{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- 6. FAQ --}}
    <section class="dj-section" aria-labelledby="ecom-faq-title">
        <div class="dj-container dj-faq-layout">
            <div class="dj-faq-layout__aside">
                <p class="dj-eyebrow">FAQ</p>
                <h2 id="ecom-faq-title">Frequently asked questions</h2>
                <p class="dj-section-head__text">Still deciding? Our team can help you choose the right package and walk you through how the project would run.</p>
                <div class="dj-actions">
                    <a class="dj-btn dj-btn--secondary" href="{{ route('contact') }}"><x-icon name="headset" :size="18" /> Contact Sales</a>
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
