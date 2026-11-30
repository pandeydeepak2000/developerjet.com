@extends('layouts.app')

@section('title', 'Create your account')
@section('meta_description', 'Create your DeveloperJet account and verify your email with a one-time code.')

@section('content')
    <section class="auth-page auth-page-register section-shell">
        <div class="auth-story">
            <span class="eyebrow">YOUR NEXT GOOD THING STARTS HERE</span>
            <h1>Create your DeveloperJet account.</h1>
            <p>Get set up with developer tools that feel easy from day one, with a real team to help you find your flow.</p>
            <div class="auth-feature-stack">
                <div class="auth-feature"><span><x-icon name="check" :size="18" /></span><div><strong>AI and developer plans</strong><small>Hermes, n8n, OpenClaw, Claude Code, Docker and Node.js.</small></div></div>
                <div class="auth-feature"><span><x-icon name="user" :size="18" /></span><div><strong>Personal or business</strong><small>Business accounts get the company name and GST / VAT / Tax ID on every invoice.</small></div></div>
                <div class="auth-feature"><span><x-icon name="card" :size="18" /></span><div><strong>Pay your way</strong><small>Pay from your DeveloperJet wallet or online.</small></div></div>
                <div class="auth-feature"><span><x-icon name="lock" :size="18" /></span><div><strong>Verified by email</strong><small>A one-time code confirms your address before checkout.</small></div></div>
            </div>
        </div>
        <x-auth-card mode="register" />
    </section>
    <x-page-details
        eyebrow="Start with the product that fits"
        title="A clear path from idea to setup."
        description="Create an account, verify your email, then add a plan to your cart."
        :items="[
            ['label' => 'HERMES', 'title' => 'CLI and Workspace plans', 'description' => 'Choose CLI installed for SSH or PuTTY access, or Workspace installed with Docker on a VPS.'],
            ['label' => 'n8n', 'title' => 'Self-hosted n8n', 'description' => 'n8n installed for you on your own VPS with root access.'],
            ['label' => 'YOUR NEXT STEP', 'title' => 'Order and pay', 'description' => 'Add a plan to your cart and pay from your wallet or online. Our team then sets up your server.'],
        ]"
        cta-title="Want to see the available plans?"
        cta-description="Compare every product and price before you sign up."
        cta-label="View all plans"
        :cta-url="route('plans')"
    />
@endsection
