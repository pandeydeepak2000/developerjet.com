<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>WordPress Pricing</title>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,-apple-system,sans-serif;background:#f5f5f5;color:#111;padding:2rem 1rem;min-height:100vh}
.wrap{max-width:860px;margin:0 auto}
h1{font-size:1.5rem;font-weight:700;margin-bottom:.25rem}
.sub{color:#555;font-size:.9rem;margin-bottom:2rem}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:1.25rem}
.card{background:#fff;border:1px solid #ddd;border-radius:10px;padding:1.5rem;display:flex;flex-direction:column;gap:.75rem}
.card__name{font-size:1.1rem;font-weight:700}
.card__price{font-size:2rem;font-weight:800;color:#2563eb}
.card__price span{font-size:.9rem;font-weight:400;color:#555}
.card__list{list-style:none;font-size:.88rem;color:#333;display:flex;flex-direction:column;gap:.35rem;flex:1}
.card__list li::before{content:"✓ ";color:#16a34a;font-weight:700}
.card__note{font-size:.8rem;color:#666;border-top:1px solid #eee;padding-top:.6rem;margin-top:auto}
.badge{display:inline-block;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;border-radius:999px;font-size:.75rem;padding:.2rem .65rem;font-weight:600;margin-bottom:.25rem}
</style>
</head>
<body>
<div class="wrap">
    <h1>WordPress Development — Pricing Reference</h1>
    <p class="sub">Internal reference only &middot; 3 price tiers</p>
    <div class="grid">

        <div class="card">
            <span class="badge">Starter</span>
            <div class="card__name">Basic WordPress Site</div>
            <div class="card__price">₹5,000 <span>starting from</span></div>
            <ul class="card__list">
                <li>Up to 5 pages</li>
                <li>Premium theme setup</li>
                <li>Mobile-responsive design</li>
                <li>Contact form</li>
                <li>Basic SEO setup</li>
                <li>Plugin installation &amp; config</li>
            </ul>
            <p class="card__note">Suitable for personal sites, landing pages and simple business presence.</p>
        </div>

        <div class="card">
            <span class="badge">Standard</span>
            <div class="card__name">Business WordPress Site</div>
            <div class="card__price">₹10,000 <span>starting from</span></div>
            <ul class="card__list">
                <li>Up to 15 pages</li>
                <li>Custom design / child theme</li>
                <li>Blog or news section</li>
                <li>On-page SEO</li>
                <li>Contact &amp; inquiry forms</li>
                <li>Speed optimisation</li>
                <li>Basic WooCommerce (optional)</li>
            </ul>
            <p class="card__note">Suitable for small businesses, service providers and growing brands.</p>
        </div>

        <div class="card">
            <span class="badge">Advanced</span>
            <div class="card__name">Custom WordPress Project</div>
            <div class="card__price">₹20,000 <span>starting from</span></div>
            <ul class="card__list">
                <li>Unlimited pages</li>
                <li>Custom theme development</li>
                <li>WooCommerce / ecommerce</li>
                <li>Advanced plugin integrations</li>
                <li>Membership or booking system</li>
                <li>Performance &amp; security hardening</li>
                <li>Admin training session</li>
            </ul>
            <p class="card__note">Suitable for complex requirements, portals and feature-rich WordPress builds.</p>
        </div>

    </div>
</div>
</body>
</html>
