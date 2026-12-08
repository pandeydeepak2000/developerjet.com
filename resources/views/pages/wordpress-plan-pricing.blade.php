<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>WordPress Pricing</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@600;700&display=swap">
<style>
/* ── Tokens ─────────────────────────────────────────────── */
:root {
  --bg:          #f0f2f7;
  --surface:     #ffffff;
  --surface-alt: #f8f9fc;
  --border:      #e2e6f0;
  --fg:          #111827;
  --fg-muted:    #6b7280;
  --fg-subtle:   #9ca3af;
  --accent:      #4f46e5;        /* indigo */
  --accent-bg:   #eef2ff;
  --accent-fg:   #3730a3;
  --gold:        #d97706;        /* amber — popular tier */
  --gold-bg:     #fffbeb;
  --gold-border: #fcd34d;
  --success:     #16a34a;
  --header-from: #1e1b4b;
  --header-to:   #312e81;
  color-scheme: light;
}
@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) {
    --bg:          #0f0f1a;
    --surface:     #1a1a2e;
    --surface-alt: #16213e;
    --border:      #2d2d4a;
    --fg:          #f1f5f9;
    --fg-muted:    #94a3b8;
    --fg-subtle:   #64748b;
    --accent:      #818cf8;
    --accent-bg:   #1e1b4b;
    --accent-fg:   #c7d2fe;
    --gold:        #fbbf24;
    --gold-bg:     #1c1917;
    --gold-border: #92400e;
    --success:     #4ade80;
    --header-from: #0f0f1a;
    --header-to:   #1e1b4b;
    color-scheme: dark;
  }
}
:root[data-theme="dark"] {
  --bg:          #0f0f1a;
  --surface:     #1a1a2e;
  --surface-alt: #16213e;
  --border:      #2d2d4a;
  --fg:          #f1f5f9;
  --fg-muted:    #94a3b8;
  --fg-subtle:   #64748b;
  --accent:      #818cf8;
  --accent-bg:   #1e1b4b;
  --accent-fg:   #c7d2fe;
  --gold:        #fbbf24;
  --gold-bg:     #1c1917;
  --gold-border: #92400e;
  --success:     #4ade80;
  --header-from: #0f0f1a;
  --header-to:   #1e1b4b;
  color-scheme: dark;
}

/* ── Reset & Base ───────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body {
  font-family: 'Inter', system-ui, sans-serif;
  background: var(--bg);
  color: var(--fg);
  min-height: 100vh;
  -webkit-font-smoothing: antialiased;
}

/* ── Header ─────────────────────────────────────────────── */
.site-header {
  background: linear-gradient(135deg, var(--header-from) 0%, var(--header-to) 100%);
  padding: 3.5rem max(1.5rem, 5vw) 4.5rem;
  text-align: center;
  position: relative;
  overflow: hidden;
}
.site-header::before {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(ellipse 60% 60% at 70% 40%, rgba(129,140,248,.18) 0%, transparent 70%);
  pointer-events: none;
}
.header-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: .4rem;
  font-size: .72rem;
  font-weight: 600;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: #a5b4fc;
  background: rgba(165,180,252,.12);
  border: 1px solid rgba(165,180,252,.22);
  border-radius: 999px;
  padding: .3rem .9rem;
  margin-bottom: 1.25rem;
}
.header-eyebrow svg { width: 12px; height: 12px; }
.site-header h1 {
  font-family: 'Space Grotesk', sans-serif;
  font-size: clamp(1.75rem, 4vw, 2.75rem);
  font-weight: 700;
  color: #fff;
  text-wrap: balance;
  line-height: 1.2;
  margin-bottom: .75rem;
}
.site-header p {
  font-size: 1rem;
  color: #c7d2fe;
  max-width: 36ch;
  margin: 0 auto;
  line-height: 1.6;
}

/* ── Main ───────────────────────────────────────────────── */
.main {
  max-width: 1060px;
  margin: 0 auto;
  padding: 0 max(1rem, 3vw) 4rem;
  margin-top: -2.5rem;
}

/* ── Grid ───────────────────────────────────────────────── */
.plan-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 1.25rem;
  align-items: start;
}
@media (max-width: 720px) {
  .plan-grid { grid-template-columns: 1fr; }
}

/* ── Card ───────────────────────────────────────────────── */
.plan-card {
  background: var(--surface);
  border: 1.5px solid var(--border);
  border-radius: 16px;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  box-shadow: 0 1px 3px rgba(0,0,0,.06), 0 4px 16px rgba(0,0,0,.04);
  transition: box-shadow .2s, transform .2s;
  position: relative;
}
.plan-card:hover {
  box-shadow: 0 4px 24px rgba(79,70,229,.12), 0 1px 4px rgba(0,0,0,.08);
  transform: translateY(-2px);
}
.plan-card--popular {
  border-color: var(--gold-border);
  box-shadow: 0 4px 32px rgba(217,119,6,.14), 0 1px 4px rgba(0,0,0,.08);
}
.plan-card--popular:hover {
  box-shadow: 0 8px 40px rgba(217,119,6,.22), 0 2px 8px rgba(0,0,0,.1);
}

/* ── Popular badge ──────────────────────────────────────── */
.popular-badge {
  position: absolute;
  top: 0; left: 0; right: 0;
  background: linear-gradient(90deg, var(--gold) 0%, #f59e0b 100%);
  color: #fff;
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .1em;
  text-transform: uppercase;
  text-align: center;
  padding: .4rem .5rem;
}

/* ── Card head ──────────────────────────────────────────── */
.card-head {
  padding: 1.5rem 1.5rem 1rem;
}
.plan-card--popular .card-head { padding-top: 2.6rem; }
.tier-label {
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .1em;
  text-transform: uppercase;
  color: var(--accent);
  margin-bottom: .5rem;
}
.plan-card--popular .tier-label { color: var(--gold); }
.plan-name {
  font-family: 'Space Grotesk', sans-serif;
  font-size: 1.15rem;
  font-weight: 700;
  color: var(--fg);
  margin-bottom: .3rem;
}
.plan-tagline {
  font-size: .82rem;
  color: var(--fg-muted);
  line-height: 1.5;
}

/* ── Price ──────────────────────────────────────────────── */
.card-price {
  padding: .75rem 1.5rem 1rem;
  border-bottom: 1px solid var(--border);
}
.price-row {
  display: flex;
  align-items: baseline;
  gap: .3rem;
}
.price-currency {
  font-size: 1.3rem;
  font-weight: 700;
  color: var(--fg-muted);
  line-height: 1;
  align-self: flex-start;
  margin-top: .35rem;
}
.price-amount {
  font-family: 'Space Grotesk', sans-serif;
  font-size: 2.4rem;
  font-weight: 700;
  color: var(--fg);
  font-variant-numeric: tabular-nums;
  line-height: 1;
}
.plan-card--popular .price-amount { color: var(--gold); }
.price-note {
  font-size: .75rem;
  color: var(--fg-subtle);
  margin-top: .3rem;
}

/* ── Features ───────────────────────────────────────────── */
.card-body {
  padding: 1.1rem 1.5rem;
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 1.1rem;
}
.feature-label {
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .09em;
  text-transform: uppercase;
  color: var(--fg-subtle);
  margin-bottom: .5rem;
}
.feature-list {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: .5rem;
}
.feature-list li {
  display: flex;
  align-items: flex-start;
  gap: .6rem;
  font-size: .84rem;
  color: var(--fg);
  line-height: 1.45;
}
.feature-list li svg {
  flex-shrink: 0;
  margin-top: .15rem;
  color: var(--success);
}
.feature-list--no li svg { color: var(--fg-subtle); }
.feature-list--no li { color: var(--fg-muted); }

/* ── CTA ────────────────────────────────────────────────── */
.card-actions {
  padding: 1.1rem 1.5rem 1.5rem;
}
.btn-contact {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: .5rem;
  width: 100%;
  padding: .8rem 1.25rem;
  border-radius: 10px;
  font-size: .875rem;
  font-weight: 600;
  text-decoration: none;
  transition: opacity .15s, transform .15s;
  cursor: pointer;
  border: none;
}
.btn-contact:hover { opacity: .88; transform: translateY(-1px); }
.btn-contact:active { transform: translateY(0); }
.btn-contact--default {
  background: var(--accent-bg);
  color: var(--accent-fg);
  border: 1.5px solid rgba(79,70,229,.2);
}
.btn-contact--popular {
  background: linear-gradient(135deg, var(--gold) 0%, #f59e0b 100%);
  color: #fff;
  box-shadow: 0 2px 10px rgba(217,119,6,.3);
}
.btn-contact svg { width: 16px; height: 16px; }

/* ── Footer note ────────────────────────────────────────── */
.page-note {
  margin-top: 2rem;
  text-align: center;
  font-size: .78rem;
  color: var(--fg-subtle);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: .4rem;
}
.page-note svg { width: 13px; height: 13px; opacity: .7; }
</style>
</head>
<body>

<!-- Header -->
<header class="site-header">
  <div class="header-eyebrow">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M7 6.5h.01M10 6.5h.01"/>
    </svg>
    DeveloperJet &middot; Internal Reference
  </div>
  <h1>WordPress Development Pricing</h1>
  <p>Three packages — scope and final price agreed before work starts.</p>
</header>

<!-- Plans -->
<main class="main">
  <div class="plan-grid">

    <!-- Starter -->
    <div class="plan-card">
      <div class="card-head">
        <p class="tier-label">Starter</p>
        <h2 class="plan-name">Basic WordPress Site</h2>
        <p class="plan-tagline">Clean and functional — ideal for new businesses getting online.</p>
      </div>
      <div class="card-price">
        <div class="price-row">
          <span class="price-currency">₹</span>
          <span class="price-amount">5,000</span>
        </div>
        <p class="price-note">Starting from &middot; quote confirmed before work begins</p>
      </div>
      <div class="card-body">
        <div>
          <p class="feature-label">What's included</p>
          <ul class="feature-list">
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Up to 5 pages
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Premium theme setup
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Mobile-responsive design
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Contact form
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Basic SEO setup
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Plugin installation &amp; config
            </li>
          </ul>
        </div>
        <div>
          <p class="feature-label">Not included</p>
          <ul class="feature-list feature-list--no">
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
              Custom design or child theme
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
              WooCommerce / ecommerce
            </li>
          </ul>
        </div>
      </div>
      <div class="card-actions">
        <a class="btn-contact btn-contact--default"
           href="https://wa.me/917688855600?text={{ rawurlencode('Hi DeveloperJet, I am interested in the WordPress Starter package (₹5,000).') }}"
           target="_blank" rel="noopener noreferrer">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h16v10.5H9l-5 4Z"/></svg>
          Contact Sales
        </a>
      </div>
    </div>

    <!-- Standard (Popular) -->
    <div class="plan-card plan-card--popular">
      <div class="popular-badge">⭐ Most Popular</div>
      <div class="card-head">
        <p class="tier-label">Standard</p>
        <h2 class="plan-name">Business WordPress Site</h2>
        <p class="plan-tagline">Full-featured site for growing businesses and service providers.</p>
      </div>
      <div class="card-price">
        <div class="price-row">
          <span class="price-currency">₹</span>
          <span class="price-amount">10,000</span>
        </div>
        <p class="price-note">Starting from &middot; quote confirmed before work begins</p>
      </div>
      <div class="card-body">
        <div>
          <p class="feature-label">What's included</p>
          <ul class="feature-list">
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Up to 15 pages
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Custom design / child theme
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Blog or news section
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              On-page SEO
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Contact &amp; inquiry forms
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Speed optimisation
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Basic WooCommerce (optional)
            </li>
          </ul>
        </div>
        <div>
          <p class="feature-label">Not included</p>
          <ul class="feature-list feature-list--no">
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
              Custom theme from scratch
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
              Membership or booking system
            </li>
          </ul>
        </div>
      </div>
      <div class="card-actions">
        <a class="btn-contact btn-contact--popular"
           href="https://wa.me/917688855600?text={{ rawurlencode('Hi DeveloperJet, I am interested in the WordPress Standard package (₹10,000).') }}"
           target="_blank" rel="noopener noreferrer">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h16v10.5H9l-5 4Z"/></svg>
          Contact Sales
        </a>
      </div>
    </div>

    <!-- Advanced -->
    <div class="plan-card">
      <div class="card-head">
        <p class="tier-label">Advanced</p>
        <h2 class="plan-name">Custom WordPress Project</h2>
        <p class="plan-tagline">Complex requirements, portals and feature-rich WordPress builds.</p>
      </div>
      <div class="card-price">
        <div class="price-row">
          <span class="price-currency">₹</span>
          <span class="price-amount">20,000</span>
        </div>
        <p class="price-note">Starting from &middot; quote confirmed before work begins</p>
      </div>
      <div class="card-body">
        <div>
          <p class="feature-label">What's included</p>
          <ul class="feature-list">
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Unlimited pages
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Custom theme development
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              WooCommerce / ecommerce
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Advanced plugin integrations
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Membership or booking system
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Performance &amp; security hardening
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
              Admin training session
            </li>
          </ul>
        </div>
        <div>
          <p class="feature-label">Not included</p>
          <ul class="feature-list feature-list--no">
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
              Post-launch content updates
            </li>
            <li>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
              Ongoing server management
            </li>
          </ul>
        </div>
      </div>
      <div class="card-actions">
        <a class="btn-contact btn-contact--default"
           href="https://wa.me/917688855600?text={{ rawurlencode('Hi DeveloperJet, I am interested in the WordPress Advanced package (₹20,000).') }}"
           target="_blank" rel="noopener noreferrer">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h16v10.5H9l-5 4Z"/></svg>
          Contact Sales
        </a>
      </div>
    </div>

  </div>

  <p class="page-note">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.5h.01"/></svg>
    Internal reference only &middot; Prices are starting points; final scope and cost are confirmed in a written quote.
  </p>
</main>

</body>
</html>
