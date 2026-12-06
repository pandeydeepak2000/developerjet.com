@extends('layouts.app')

@section('title', 'AI Connectors (MCP) — use Claude, ChatGPT or Cline with your account')
@section('meta_description', 'Connect Claude, ChatGPT, Cline or Claude Code to your DeveloperJet account over MCP. Ask about your services, invoices and tickets. Read-only by default, revocable any time.')

@php
    $endpoint = route('mcp.endpoint');
    $startUrl = auth()->check() ? route('dashboard.mcp') : route('register');
    $startLabel = auth()->check() ? 'Open AI connectors' : 'Create a free account';
    $steps = [
        ['user', 'Sign in', 'Log in to your DeveloperJet dashboard (or create an account).'],
        ['key', 'Create a connector', 'Dashboard → AI connectors. Pick your AI app and what it may see.'],
        ['settings', 'Paste the settings', 'Copy the ready-made settings into your AI app. Your token is shown once.'],
        ['chat', 'Ask in plain words', '"Which of my invoices are unpaid?" — the AI looks it up for you.'],
    ];
    $apps = [
        ['code', 'Cline (VS Code)', 'Header token', 'Cline panel → MCP Servers → Configure MCP Servers, paste the JSON from your dashboard into cline_mcp_settings.json and save. "developerjet" turns green.'],
        ['terminal', 'Claude Code', 'Header token', 'Run the one-line claude mcp add command from your dashboard, then type /mcp inside Claude Code to check it is connected.'],
        ['spark', 'Claude (claude.ai / Desktop)', 'URL with token', 'Settings → Connectors → Add custom connector. Paste your personal connector URL and leave the OAuth fields empty.'],
        ['chat', 'ChatGPT', 'URL with token', 'Settings → Apps & Connectors → Advanced → Developer mode, then create a connector with your personal URL and no authentication.'],
    ];
    $questions = [
        'Which of my invoices are unpaid?',
        'Is my n8n service active, and what is its address?',
        'Summarise my open support tickets.',
        'What is my wallet balance?',
        'How do I connect to my VPS with SSH? (searches our docs)',
        'Open a ticket: my workflow stopped running. (only if you allow it)',
    ];
@endphp

@section('content')
    <section class="dj-phero" aria-labelledby="mcp-title">
        <div class="dj-container dj-phero__grid">
            <div class="dj-phero__copy">
                <p class="dj-eyebrow"><span class="dj-eyebrow__icon"><x-icon name="spark" :size="16" /></span>AI CONNECTORS · MCP</p>
                <h1 id="mcp-title">Ask Claude, ChatGPT or Cline about your DeveloperJet account.</h1>
                <p class="dj-lede">Every DeveloperJet customer gets their own MCP connector. Plug it into your AI app and ask about your services, orders, invoices and support tickets in plain words — no copying from the dashboard.</p>
                <div class="dj-actions">
                    <a class="dj-btn dj-btn--primary dj-btn--lg" href="{{ $startUrl }}">{{ $startLabel }} <x-icon name="arrow-right" :size="18" /></a>
                    <a class="dj-btn dj-btn--secondary dj-btn--lg" href="#setup">How to connect</a>
                </div>
                <div class="dj-badges">
                    <span class="dj-badge dj-badge--blue"><x-icon name="lock" :size="15" /> Read-only by default</span>
                    <span class="dj-badge"><x-icon name="check" :size="15" /> Included with every account</span>
                </div>
            </div>
            <div class="dj-card mcp-pub-ask" aria-label="Example questions">
                <p class="dj-eyebrow">Things you can ask</p>
                <ul class="dj-checks">
                    @foreach ($questions as $q)<li><x-icon name="chat" :size="18" /> “{{ $q }}”</li>@endforeach
                </ul>
            </div>
        </div>
    </section>

    <section class="dj-section dj-section--surface" aria-labelledby="mcp-steps-title">
        <div class="dj-container">
            <div class="dj-section-head dj-section-head--center">
                <p class="dj-eyebrow">Getting started</p>
                <h2 id="mcp-steps-title">Connected in about two minutes</h2>
                <p class="dj-section-head__text">MCP (Model Context Protocol) is the open standard AI apps use to connect to other services. You only need a DeveloperJet account and an AI app that supports remote MCP servers.</p>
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

    <section class="dj-section" id="setup" aria-labelledby="mcp-apps-title">
        <div class="dj-container">
            <div class="dj-section-head">
                <p class="dj-eyebrow">Supported apps</p>
                <h2 id="mcp-apps-title">How to connect each AI app</h2>
                <p class="dj-section-head__text">Your dashboard shows these settings with your own token already filled in, ready to copy.</p>
            </div>
            <div class="dj-grid-2">
                @foreach ($apps as [$icon, $name, $mode, $how])
                    <article class="dj-card">
                        <span class="dj-card__icon"><x-icon :name="$icon" :size="22" /></span>
                        <span class="dj-cat__tag">{{ strtoupper($mode) }}</span>
                        <h3>{{ $name }}</h3>
                        <p>{{ $how }}</p>
                    </article>
                @endforeach
            </div>
            <div class="dj-card mcp-pub-endpoint">
                <h3>Any other MCP client</h3>
                <p>Use Streamable HTTP with the server address below and send your token as <code>Authorization: Bearer djmcp_…</code>.</p>
                <div class="cred-rows"><div class="cred-row"><span>Server</span><code>{{ $endpoint }}</code><button type="button" class="link-btn" data-copy-text="{{ $endpoint }}">Copy</button></div></div>
            </div>
        </div>
    </section>

    <section class="dj-section dj-section--surface" aria-labelledby="mcp-safe-title">
        <div class="dj-container">
            <div class="dj-section-head dj-section-head--center">
                <p class="dj-eyebrow">Security</p>
                <h2 id="mcp-safe-title">You stay in control</h2>
            </div>
            <div class="dj-feature-grid">
                <article class="dj-card">
                    <span class="dj-card__icon"><x-icon name="eye" :size="22" /></span>
                    <h3>Only your data</h3>
                    <ul class="dj-list"><li>Each connector sees only its own account.</li><li>You choose which areas it may see.</li><li>Read-only unless you allow tickets.</li></ul>
                </article>
                <article class="dj-card">
                    <span class="dj-card__icon"><x-icon name="lock" :size="22" /></span>
                    <h3>Secrets never leave</h3>
                    <ul class="dj-list"><li>No passwords, server logins or API keys.</li><li>Tokens are stored only as a fingerprint.</li><li>The token is shown to you once.</li></ul>
                </article>
                <article class="dj-card">
                    <span class="dj-card__icon"><x-icon name="activity" :size="22" /></span>
                    <h3>See and stop it</h3>
                    <ul class="dj-list"><li>Activity log for every request.</li><li>Create a new token or revoke at any time.</li><li>Optional expiry date.</li></ul>
                </article>
            </div>
        </div>
    </section>

    <section class="dj-section" aria-labelledby="mcp-faq-title">
        <div class="dj-container dj-faq-layout">
            <div class="dj-faq-layout__aside">
                <p class="dj-eyebrow">Questions</p>
                <h2 id="mcp-faq-title">AI connectors FAQ</h2>
                <p class="dj-section-head__text">The full guide walks through every app step by step.</p>
                <div class="dj-actions">
                    <a class="dj-btn dj-btn--secondary" href="{{ route('docs.show', 'ai-connectors-mcp') }}">Read the full guide</a>
                </div>
            </div>
            <div class="dj-faq">
                <details class="dj-faq__item" open><summary>Does it cost extra? <x-icon name="chevron-down" :size="20" /></summary><p>No. AI connectors are part of every DeveloperJet customer account. You use your own Claude, ChatGPT or Cline subscription.</p></details>
                <details class="dj-faq__item"><summary>Can the AI change anything? <x-icon name="chevron-down" :size="20" /></summary><p>Not by default — connectors are read-only. If you tick "Support tickets (open &amp; reply)", the AI can open and reply to tickets, with an hourly limit. It can never order, pay, cancel or delete anything.</p></details>
                <details class="dj-faq__item"><summary>Which token mode should I choose? <x-icon name="chevron-down" :size="20" /></summary><p>Cline and Claude Code send the token in a header. claude.ai and ChatGPT only accept a URL, so keep "Allow token in the URL" ticked for them and treat that URL like a password.</p></details>
                <details class="dj-faq__item"><summary>I lost my token. <x-icon name="chevron-down" :size="20" /></summary><p>We cannot show it again. Open Dashboard → AI connectors and click "New token"; the old one stops working straight away.</p></details>
                <details class="dj-faq__item"><summary>My app says 401 or "unauthorised". <x-icon name="chevron-down" :size="20" /></summary><p>The token is wrong, revoked or expired. Create a new token and paste the fresh settings. If it still fails, open a support ticket.</p></details>
            </div>
        </div>
    </section>

    <x-cta variant="general" eyebrow="AI Connectors" title="Connect your AI app today" text="Create a connector in your dashboard and start asking about your account in plain words."
        :primary-url="$startUrl" :primary-label="$startLabel" :secondary-url="route('docs.show', 'ai-connectors-mcp')" secondary-label="Read the guide" />
@endsection
