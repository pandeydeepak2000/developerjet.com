@extends('layouts.app')

@section('title', 'Mobile App Development')
@section('meta_description', 'iOS and Android mobile apps designed and developed for your business. Three packages available — quoted from your requirements before work starts.')

@section('content')
    @php
        $salesBase = 'https://wa.me/917688855600?text=';
        $plans = [
            [
                'name' => 'Starter App',
                'tagline' => 'A focused mobile app for one platform with core features.',
                'features' => [
                    'iOS or Android (single platform)',
                    'Up to 8 screens',
                    'User authentication',
                    'Push notifications',
                    'Basic API integration',
                    'App store submission assistance',
                ],
                'not_included' => [
                    'Second platform (iOS or Android)',
                    'Admin dashboard or CMS',
                    'Complex third-party integrations',
                ],
                'sales' => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the Mobile App Development Starter App package.'),
            ],
            [
                'name' => 'Standard App',
                'tagline' => 'A cross-platform app with custom design and integrations.',
                'features' => [
                    'iOS and Android (both platforms)',
                    'Up to 20 screens',
                    'Custom UI and UX design',
                    'User authentication and profiles',
                    'REST API integration',
                    'Payment gateway integration',
                    'Push notifications',
                    'App store submission for both platforms',
                ],
                'not_included' => [
                    'Backend server development',
                    'Ongoing server maintenance',
                ],
                'sales' => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the Mobile App Development Standard App package.'),
            ],
            [
                'name' => 'Enterprise App',
                'tagline' => 'A full-featured app with backend, admin panel and advanced features.',
                'features' => [
                    'iOS and Android (both platforms)',
                    'Unlimited screens',
                    'Custom backend and database',
                    'Admin panel or CMS',
                    'Advanced integrations (CRM, ERP, payment, maps)',
                    'Analytics and crash reporting',
                    'Offline mode support',
                    'Priority support during launch',
                ],
                'not_included' => [
                    'Ongoing server management after handover',
                    'App store fee (paid to Apple/Google)',
                ],
                'sales' => $salesBase . rawurlencode('Hi DeveloperJet, I am interested in the Mobile App Development Enterprise App package.'),
            ],
        ];

        $steps = [
            ['chat', 'Share your requirements', 'Describe your app idea, target platforms and essential features using a short form.'],
            ['book', 'Receive a scoped quote', 'We review your requirements and send a quote with scope, timeline and price.'],
            ['check', 'Accept and start', 'Accepting opens a project in your dashboard. Nothing is charged until you accept a quote.'],
            ['activity', 'Review and approve', 'Approve each milestone or request revisions until the app is exactly right.'],
        ];
    @endphp

    <section class="dj-page-hero" aria-labelledby="mob-title">
        <div class="dj-container">
            <div class="dj-page-hero__inner">
                <p class="dj-eyebrow"><span class="dj-eyebrow__icon"><x-icon name="browser" :size="16" /></span>Digital services</p>
                <h1 id="mob-title">Mobile App Development</h1>
                <p class="dj-lede">iOS and Android mobile apps designed and developed around your business requirements. Every package is quoted from your needs before any work begins — nothing is charged automatically.</p>
                <div class="dj-actions">
                    <a class="dj-btn dj-btn--primary dj-btn--lg" href="#packages">View packages <x-icon name="arrow-right" :size="18" /></a>
                    <a class="dj-btn dj-btn--secondary dj-btn--lg" href="{{ route('digital-services') }}">All digital services</a>
                </div>
            </div>
        </div>
    </section>

    <section class="dj-section" id="packages" aria-labelledby="mob-pkg-title">
        <div class="dj-container">
            <div class="dj-section-head">
                <p class="dj-eyebrow">Packages</p>
                <h2 id="mob-pkg-title">Choose a starting point</h2>
                <p class="dj-section-head__text">Package names and scope serve as a starting point. Final scope, timeline and price are agreed in your quote — nothing is fixed until you accept.</p>
            </div>
            <div class="dj-plan-grid dj-plan-grid--3">
                @foreach ($plans as $plan)
                    <article class="dj-plan" aria-labelledby="mob-plan-{{ \Illuminate\Support\Str::slug($plan['name']) }}">
                        <header class="dj-plan__head">
                            <h3 class="dj-plan__name" id="mob-plan-{{ \Illuminate\Support\Str::slug($plan['name']) }}">{{ $plan['name'] }}</h3>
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

    <section class="dj-section dj-section--surface" aria-labelledby="mob-how-title">
        <div class="dj-container">
            <div class="dj-section-head dj-section-head--center">
                <p class="dj-eyebrow">How it works</p>
                <h2 id="mob-how-title">From requirements to delivery</h2>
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
