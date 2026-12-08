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
    @endphp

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

    <x-cta variant="services" primary-url="#packages" />
@endsection
