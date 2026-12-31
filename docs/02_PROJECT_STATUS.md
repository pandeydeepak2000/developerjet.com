# Project status - DeveloperJet

Last updated: 2026-12-31. "Verified live" = ran on the owner's test VPS or the live site. Everything else is verified by automated tests on SQLite and, where noted, by browser screenshots on an isolated QA database.

## Current verified baseline

- Full suite (2026-12-31, Phase 1, test round and the VPS refund rule with its admin button): 691 tests, no failures. 28 bugs found by review and testing are listed as fixed or open in `docs/HANDOFF.md`; every route and button: `docs/FEATURE_LIST.md`. Layout of 76 pages compared at 1280 px and 360 px before and after the CSS clean-up. Nothing of Phase 1 has run on production yet.
- Full suite (2026-12-19, after SEO & conversion basics): 571 tests; 569 pass. The 2 failures are in `AgentHostingCatalogTest`, which still expects Aurora at ₹1,299 after commit b9e93da repriced it to ₹1,199 (test needs updating; not caused by the SEO work).
- Full suite (2026-12-06, after AI connectors / MCP + public page): 560 passed (5779 assertions).
- Checks run at each milestone: `php artisan test`, `npm run build`, `vendor/bin/pint --test`; `composer audit` had no advisories at the v0.4 and v0.5 checkpoints.
- Production (cPanel) is deployed by the owner with `git merge origin/main`; live install over SSH is switched on (owner confirmed 2026-11-25). Nothing is deployed by AI sessions.

## Module status

Legend: **Live** = built, tested and used in production. **Built** = code + automated tests. **Partial** = usable with the listed gaps. **Gated** = built, switched off until the owner approves. **Not built**.

| Module | Status | Notes |
|---|---|---|
| Customer auth, email OTP, phone | Built | Real SMTP depends on production `.env`. No customer 2FA |
| Website, product pages, carousel, Node.js page | Built | Prices only from DB |
| Catalogue | Built | Owner-approved monthly prices for Hermes CLI, Hermes Workspace, n8n, OpenClaw, Bundle (Prime ₹4,599 / Power ₹5,799 / Ultra ₹7,849; agent prices about 10% above AmbitionHost since 2026-12-03), Docker VPS, Node.js, AI All-Access. Yearly = 12 × monthly. Claude Code, quarterly and half-yearly prices pending |
| Cart, checkout, GST by payment route, billing details | Built | Razorpay orders +GST (default 18%), full-wallet orders GST-free |
| Razorpay | Built | Signature + webhook + reconciliation tested with fakes; no real-money end-to-end test recorded. Refunds recorded manually. PTSure removed |
| Dodo Payments | Built, off by default | Hosted checkout + API re-check + signed webhooks, tested with fakes only; not verified with a real Dodo account. Amount/currency differences are held for review |
| Wallet | Built | Append-only ledger, staff-verified top-ups, one-use transaction IDs, full payment from the wallet without GST, wallet invoices, searchable history |
| USDT (TRC20/BEP20) | Built, off by default | Exact unique amounts, confirmed transfers only, staff review for everything else. Chain readers checked read-only against real transfers on both networks; no real payment made. Tests: `UsdtPaymentTest` |
| Orders, invoices, credit notes | Built | State machine, timeline, idempotent placement, proforma before payment, one number series, GST/non-GST seller, invoice page and edit, dompdf invoices |
| Subscriptions, renewals, cancellation | Built | `billing:run` daily; price snapshots; no proration engine by design; automatic expiry off |
| Server setup on the order page | Live | Server dropdown or new VPS (IP + root password/key), app address, size checks, Reset setup |
| Live install over SSH | Live | phpseclib, trust-on-first-use host key, streamed terminal, resume. Verified live: n8n (with HTTPS), Docker VPS, Hermes CLI, Claude Code. Node.js verified in a clean container only |
| Hermes Workspace, OpenClaw, AI Complete Bundle install | Gated | Scripts written 2026-12-04 from the official docs (`resources/provisioning/{openclaw,hermes_workspace,bundle}`), syntax-checked and covered by fake-transport tests, **not run on a real VPS**. Deploy stays blocked until the owner ticks `openclaw.spec_approved` / `hermes_workspace.spec_approved` after one test-VPS run. Bundle asks for two addresses (n8n + Workspace). OpenClaw login token / Workspace password are generated on the server and shown in the panel on request (never stored or logged); OpenClaw browser pairing via "Approve my browser" |
| Server actions (admin) | Partial | Restart/stop/start verified live on the test VPS. Reboot, n8n reset login, reinstall/wipe not run live |
| Customer VPS panel | Partial | Tabs, live usage (stats.sh verified live, read-only), own/generated root password (chpasswd verified in a throwaway container), reboot/restart/reset login, reinstall. Password change and reinstall not run on a real server yet |
| AI All-Access delivery | Built | Staff paste the gateway key; customer page shows base URL + key + snippets. ModelGo reseller permission still to confirm |
| Customer dashboard | Built | Standalone app shell, overview, services, orders, invoices, payments, wallet, subscriptions, AI API keys, tickets, quotes, projects, profile; light/dark theme |
| Admin panel | Built | 9-section sidebar with tabs (`AdminNav`), white-blue theme with dark mode, dashboard KPIs, User Manager with view-as-client (read-only) |
| RBAC and staff security | Built | 7 roles + custom, separate staff guard, dynamic login slug, MFA with recovery codes, re-auth, session epoch |
| Support tickets | Built | Departments, SLA (optional), escalation, private notes, attachments |
| Business Automation, digital services, projects | Built | Quote-only; acceptance never charges; notifications tested with fakes |
| Notifications | Partial | Queued, deduped, retryable. Real Telegram delivery not verified |
| Infrastructure inventory | Built | Providers, offers, servers, cost/margin guards, supplier renewal alerts. All suppliers manual |
| Supplier APIs, Proxmox | Not built | ManualAdapter only; ProxmoxAdapter hard-disabled |
| Exports | Built | CSV only (9 types), allow-listed columns. No XLSX |
| AI connectors (MCP server) | Built | `/mcp` Streamable HTTP for Claude, ChatGPT, Cline, Claude Code; per-customer tokens (hash only, shown once), scopes (read-only default, ticket writes opt-in), rate limits, IP allow-list, request log, admin oversight. Verified with the official MCP SDK client against an isolated QA copy; not yet tried from a real claude.ai / ChatGPT / Cline install on production |
| Help centre (`/docs`) | Built | Markdown articles from `database/seeders/docs/`, ranked search, upgrade-safe seeder |
| SEO & conversion basics (2026-12-19) | Built | `partials/seo-head`: canonical on `https://developerjet.com` (`SEO_CANONICAL_ROOT`), noindex for cart/checkout/auth/thank-you/internal pricing pages (`config/seo.php`), Open Graph/Twitter cards with `images/og-default.png` (1200×630), JSON-LD Organization+WebSite (home), BreadcrumbList (inner pages), Product/Offer (published INR plan prices only), FAQPage built from the visible `dj-faq__item` blocks (`AddFaqSchema` middleware). robots.txt blocks account paths. Floating WhatsApp button with product-specific message (hidden at checkout), only once the sales number is saved; footer shows the billing email if set, never a phone number, address or GSTIN. dataLayer events: `add_to_cart`, `begin_checkout`, `purchase` (once per order; checkout paid, Razorpay verify, hosted return), `sign_up`, `generate_lead`, `whatsapp_click`/`phone_click`/`email_click`. GA4, Clarity, Meta Pixel and Ads tags are configured inside GTM, not in code. Tests: `SeoAndConversionTest`; browser-checked on an isolated QA copy (desktop + 390px). Not verified on production yet |
| Cookie bar, privacy, contact details (2026-12-30) | Built | The Google tag loads only after Accept (`partials/google-tag`). No phone number or address on public pages; Contact Sales opens WhatsApp through `/chat/sales` once the sales number is saved in Admin → Settings. Privacy page describes only what the code does |
| Keyword map and speed (2026-12-30) | Built | One main keyword, title and description per public page in `config/seo_pages.php`; Article data for docs; unused CSS and axios removed, WebP logos, long cache headers for `public/build` (Apache headers not testable locally) |
| Backups, monitoring | Not built | Backups are the customer's responsibility (self-hosted); no app-level DB backup |

## Pending and blocked

**Owner decisions**
- SEO checklist (2026-12-19) items that need owner data: GSTIN/address/billing email (Admin → Settings), social profile URLs (`SEO_SOCIAL_LINKS`), delivery time per plan, refund/guarantee badge wording, Docker VPS bandwidth, AI Complete Bundle price vs "quoted", waitlist vs cart for Claude Code; Search Console/Bing verification, GTM tags (GA4, Clarity, Meta Pixel, Ads) and HTTPS/www redirect (Cloudflare/cPanel) are done outside the code.
- Claude Code plan prices; quarterly and half-yearly prices.
- Confirm with ModelGo that reselling API keys is allowed before selling AI All-Access at scale.
- n8n Sustainable Use License restricts paid resale: the owner accepted this risk (2026-11-25).
- Company details, GSTIN, invoice prefix and start number; billing defaults; SLA targets.
- Which existing roles get newer permissions (`customers.impersonate`, `tickets.reply`, exports).

**Needs a test server or real credentials**
- Install scripts for Hermes Workspace, OpenClaw and the Bundle (run on a test VPS first).
- Run customer root password change, customer reinstall, reboot and n8n reset login on a test VPS (not on a customer server).
- Node.js through a full Deploy on a VPS.
- A real Razorpay payment end to end; a Dodo Payments test-mode payment (INR pay-what-you-want product, tax behaviour); real Telegram delivery; SMTP confirmation on production.
- Proxmox / own hypervisor for power off/on, browser console and OS reinstall from the panel (needs a dedicated server).
- Supplier API adapters (only from official docs + authorised credentials).

**Hygiene**
- Change the test VPS root password that was shared in chat.
- Rotate the Cloudflare API token used by the malicious worker incident (2026-11-24).
- Real-device (iOS/Android) and screen-reader testing; XLSX exports; per-plan renewal overrides.

## Security findings fixed

- v0.3: renewals re-charged the setup fee and used the current list price (fixed to the snapshot). Admin subscription actions check permissions server-side; customer subscription pages are owner-scoped.
- v0.4: shared admin throttle counter (named limiter `staff-area`); webhook event committed before settlement (one transaction); customer reset form could reset staff accounts (separate broker); role validated before authorisation; `is_active` cast.
- v0.4 independent review: owner-only customer policy; Super Admin accounts protected from non-super managers; re-auth on staff edit; security/SMTP/Telegram settings Super Admin only; TOTP/recovery code replay (compare-and-set); per-account TOTP limit; login timing equalised; staff audit on the staff guard; invitation revocation guard.
- 2026-11-24: SMTP settings read `env()` after `config:cache` (fixed to `config()`); malicious Cloudflare Worker injected a fake "verify you're human" popup (worker deleted by the owner, origin verified clean).
- 2026-11-27: one `throttle:N,M` counter shared across panel routes blocked password changes after usage polling (named limiters `vps-stats`, `vps-sensitive`).
- Documented, not changed: staff accounts can still sign in at `/login` and act only as customers; the portal hint cookie points former staff at the current URL; `Setting` uses a per-process cache (flush under Octane or long-lived workers).

## History

- 2026-11-19 Phases 2-4: 146 / 817. RBAC, catalogue, orders, Razorpay fakes, wallet, invoices, subscriptions, notifications, tickets, provisioning tables, projects, SEO, docs.
- 2026-11-20 resume pass 149 / 858; v0.2 hybrid infrastructure 203 / 1314 (providers, offers, inventory, cost guards, recipes, fake transport, Proxmox disabled, staff TOTP); docs centre rebuild 244 / 1876.
- 2026-11-20 v0.3 master execution, milestones A-P: 283 / 2201. Mobile drawer moved outside the header, 5-step customer flow, phone on registration, 4 billing periods, renewal engine, billing admin; two billing defects fixed.
- 2026-11-20 v0.4 completion sprint: 357 / 2942. Staff portal and dynamic login URL, Super Admin init, staff management, support workflow, MFA with recovery codes, renewal lifecycle, CSV exports, notification retry, headless QA 320-1440; independent security review (9 findings fixed).
- 2026-11-21 v0.5 Business Automation: 391 / 3310. Three product groups in navigation, `/business-automation`, requirement form, 10-status lead lifecycle.
- 2026-11-21 admin redesign 398 / 3330; staff session persistence (sliding 480-minute window) and responsive fixes 409 / 3425; User Manager with read-only impersonation; scale indexes.
- 2026-11-23 customer setup timeline and service page 414 / 3455; deployment automation coverage (14 plans through a fake transport, staff-confirmed size for profile-less plans, dry runs never execute) 429 / 3894; customer SSH guide and cPanel guide.
- 2026-11-24 SMTP config-cache fix 430; wallet customer picker 435; view as client without OTP 437; admin people UX 440; owner catalogue (AmbitionHost tiers, Docker VPS plans, PTSure removed, settings tabs) 444; per-product plan names and yearly = 12 × monthly 445; Bundle priced at ₹5,999; customer dashboard redesign and standalone app shell 446; checkout app address 451; GST by payment route 456; billing details on the profile 459; saved AI API keys 464; everything self-hosted (root access for every product) 464; Razorpay opens straight after checkout 465; one-step server setup on the order page 470.
- 2026-11-25 optional server name/size 471; server dropdown on the order page 472; simple delivery roadmap phase 1 (no AI key at checkout, Server login panel, mark delivered, n8n licence gate removed) 473; admin theme v2, step cards and install terminal 473 / 4264; deploy status and Reset setup 474.
- 2026-11-25 LIVE INSTALL approved and verified on the test VPS: 475 / 4309. phpseclib SshTransport with host-key pinning, streamed SshWorker, reviewed scripts. n8n (with HTTPS on client1.developerjet.com), Docker VPS, Hermes CLI and Claude Code installed through the app. Mark delivered only when automation cannot deliver 476; customer service page as a server panel 476; one-click server actions (restart/stop/start verified live) 481; `orders:purge` 484.
- 2026-11-27 Node.js Hosting (page, 3 plans, recipe verified in a container) 485; AI All-Access launched as API credit plans 484; customer VPS panel with live usage, own root password, reinstall 495 / 4571; Admin guide PDF (Hinglish, 23 screenshots).
- 2026-11-28 UI refresh: 9-section admin sidebar with tabs, white-blue theme with navy dark mode for admin and client, 495 / 4583.
- 2026-11-28 docs cleanup: deleted 9 outdated or duplicate docs (Developer Handover, Easy Guide, Simple Roadmap, Admin Operations Guide, Production Readiness Checklist, Sales Team Operations, the three Staff guides) plus `AI_ALL_ACCESS_TASK.md`, `PROJECT_CONTEXT.md` and two stale PDFs. Their still-true content moved into `docs/01`, `03`, `04_STAFF_ACCESS.md` (new) and `05_CPANEL_DEPLOYMENT.md` (renamed, with the go-live checklist). Admin guide renamed to `docs/06_ADMIN_GUIDE.md`. Developer guide, workflow, status, README, CLAUDE.md, diagrams and 20 customer help articles updated to match the code (old bodies registered in `DocsSeeder::SHIPPED_BODY_HASHES`), new help article `products/nodejs-hosting.md`. 495 / 4584. Production needs `php artisan db:seed --class=DocsSeeder --force` for the help articles.
- 2026-11-28 invoice PDF redesign: logo + company header, status ribbon, invoice details box, "Invoiced to", items with GST %, totals, transaction history (wallet/Razorpay parts with reference), unpaid "payment due" box, footer. Always one A4 page (compact spacing above 4 lines; checked with 1, 2 and 8 lines), font subsetting cuts the PDF from ~1.4 MB to ~80 KB. Invoice-related tests 91 passed; the PDF test now asserts one page.
- 2026-11-30 AI Complete Bundle in three sizes (owner prices, the AmbitionHost Prime/Power/Ultra tiers): Prime 10 vCPU / 24 GB / 300 GB ₹4,149, Power 12 vCPU / 32 GB / 400 GB ₹5,249 (keeps the `ai-complete-bundle` slug, featured), Ultra 16 vCPU / 48 GB / 500 GB ₹7,099; yearly = 12 × monthly. Full suite 496 / 4603. The old single "Complete" ₹5,999 plan becomes Power only while its seeded name and price are unchanged. Bundle page copy updated. Production needs `php artisan db:seed --class=AgentHostingCatalogSeeder --force`. Bundle install is still gated (no approved script; staff use "mark delivered").
- 2026-11-30 site and signup changes (owner request):
  - AmbitionHost branding removed from the website, customer dashboard footer, emails and About page. The invoice legal name still comes from Settings → Company, because a GST invoice needs the registered name.
  - Header: Products menu, then n8n, Hermes and OpenClaw quick links, Pricing and Support (`config/navigation.php` → `header`). Documentation and Get Started moved to the footer.
  - Sign-up offers a Personal or a Business account (migration `account_type`, `tax_id`). A business account needs a company name; in India a GSTIN is required, elsewhere an optional tax / VAT ID. The profile keeps the GSTIN required for Indian business accounts. The tax ID reaches the order snapshot and the invoice.
  - Checkout selects the wallet by default. When the balance is short it shows the missing amount and an "Add funds" button (wallet page with the amount filled in), and Place order waits; online payment can still be chosen. The server refuses a wallet order the balance cannot cover. Wallet top-ups are still manual (staff-verified).
  - Full suite 504 / 4671. Production needs `php artisan migrate --force`.
- 2026-11-30 follow-up (owner request):
  - AI All-Access hidden while it is not on sale: `config/features.php` → `ai_all_access` false hides the menu link, home spotlight, family card, comparison column, plans-page section and `/ai-all-access` (404), and blocks adding its plans to the cart. Existing services and the `/docs` article stay. Set it to true and run `php artisan config:cache` to sell it again.
  - Sign-up and Profile billing show one "GST / VAT / Tax ID" field (`tax_number`): stored as the GSTIN for India (required for a business there) and as the tax / VAT ID elsewhere (optional).
  - Register page: story column stays beside the longer form, Terms/Privacy line, current next-step copy.
  - Customer emails: sender and header/footer are forced to "DeveloperJet" when the server's APP_NAME is "Laravel" or MAIL_FROM_NAME is empty or an unexpanded `${APP_NAME}` (the "$" customers saw). Password reset uses a DeveloperJet-branded email; forgot password checked end to end in the browser (link, new password, sign-in).
  - Dodo Payments: see the next entry.
- 2026-11-30 Dodo Payments (owner request), off by default:
  - Admin → Settings → Payments → Dodo Payments: enable, test/live mode, API key and webhook secret (encrypted), one "pay what you want" INR product ID, and the name shown at checkout. It appears at checkout only when enabled, fully set up, and the key matches the mode (`dodo_test_` = test host, `dodo_live_` = live host).
  - Flow: Place order → Dodo checkout session (`POST /checkouts`, the order amount on that product, order number in metadata) → Dodo's hosted page → back to `/dashboard/orders/{order}/return/dodo`. The return page re-reads the payment with `GET /payments/{id}` and checks it belongs to the order's session. Signed webhooks (`/webhooks/dodo`; Standard Webhooks, 5-minute window) also settle it, once. Migration adds `payment_attempts.checkout_url`.
  - Safety: if Dodo reports a different amount (e.g. its own tax as Merchant of Record) or a currency other than INR, the order is not marked paid and is held for staff review with an admin alert. No reconciliation job (no documented lookup by session); Dodo retries webhooks.
  - Tested with a faked Dodo API only (`DodoPaymentsTest`, 8 tests). Not verified with a real Dodo account: the owner still has to confirm with Dodo that an INR pay-what-you-want product works (their docs list it for USD/GBP/EUR) and how their tax affects our 18% GST, then run a test-mode payment.
- 2026-11-30 home grid and Google:
  - While AI All-Access is hidden, the AI Complete Bundle card fills its place on the home page (`home_fallback` in `config/product_families.php`).
  - Google Search Console ownership verified by the owner with `public/googleaaca6daebf30f394.html` (keep the file).
  - Google tag `GTM-WDGFNR66` in the `<head>` of public pages and the customer dashboard, live site only (APP_ENV=production), never on admin/staff pages. Admin → Settings → Business & invoices → Google Analytics & Search Console (on/off and ID).
  - `/sitemap.xml` (public pages, products, comparisons, service pages, published help articles; hidden products left out), linked from `robots.txt`. Submit it in Search Console → Sitemaps.

- 2026-12-03 agent prices above AmbitionHost (owner request, "about 10%"):
  - The AmbitionHost AI Agent VPS page now links each plan to DeveloperJet ("Setup n8n / Hermes / OpenClaw / AI Bundle" opens the same size, e.g. `/n8n#plan-n8n-maple`, with `utm_source=ambitionhost`). That page lives on the AmbitionHost site, not in this repository.
  - Hermes CLI, Hermes Workspace, n8n, OpenClaw, AI Complete Bundle and Node.js Hosting monthly prices are now about 10% above the AmbitionHost price for the same size: Maple ₹799, Aurora ₹1,299, Edge ₹1,549, Rise ₹2,549, Boost ₹3,449, Prime ₹4,599, Power ₹5,799, Ultra ₹7,849 (Titan ₹10,999 and Infinity ₹16,549 are kept in the seeder for later). Yearly = 12 × monthly. Docker VPS is unchanged.
  - `AgentHostingCatalogSeeder` moves a plan to the new price only while it still has the old seeded price, so prices edited in admin stay. Existing subscriptions keep their agreed price. Production needs `php artisan db:seed --class=AgentHostingCatalogSeeder --force` after the merge.
- 2026-12-03 same plan names and prices as AmbitionHost (owner decision, like SiteCountry → Nitroways):
  - Hermes CLI, Hermes Workspace, n8n and OpenClaw plans are named after their VPS tier (Maple, Aurora, Edge, Rise, Boost, Prime, Power), the same names as the AmbitionHost AI Agent VPS page, which now also shows the DeveloperJet prices (Maple ₹799 … Ultra ₹7,849). The 2026-11-24 product names (Spark, Trigger, Scout…) are renamed by the seeder only where an admin has not changed the name. Node.js Hosting keeps Node Starter/Pro/Business (not linked from AmbitionHost).
  - Each AmbitionHost Setup button links to `/{product}?utm_source=ambitionhost&plan={plan-slug}#plan-{plan-slug}`. The product page then says "You chose Aurora on AmbitionHost. It is the same plan here…" (size and price) and highlights that card as "Your AmbitionHost choice". Unknown plans, other products' plans and visits without `utm_source=ambitionhost` show nothing.
  - Because several products now share plan names, new order lines and invoices name the product too, e.g. "OpenClaw Hosting — Aurora". Existing orders keep their stored line names.
  - The AmbitionHost page's plan enquiry dialog can also email the enquiry to support@developerjet.com from the AmbitionHost server (PHP `mail()`, Reply-To = customer). That page is not in this repository.
- 2026-12-04 automatic install for the remaining AI products and digital-service requests (owner request):
  - New reviewed-but-untested installers: OpenClaw (official installer, Gateway as the unprivileged `openclaw` user via systemd, loopback + token login, Caddy HTTPS), Hermes Workspace (hermes-agent + hermes-workspace containers behind Caddy, generated password) and AI Complete Bundle (Hermes CLI + one Docker stack with n8n and Hermes Workspace on two addresses). Gated: Deploy stays blocked until the owner ticks `openclaw.spec_approved` / `hermes_workspace.spec_approved` after one test-VPS run. Not run on a real server yet.
  - Bundle order page asks for an n8n address and a Hermes Workspace address (`config.workspace_domain`, unique, cleared by Reset setup); `{workspace_domain}` is a second validated, quoted placeholder.
  - Customer panel: Sign-in box with Show login token / Show password (read from the server on request, never stored or logged; audit records only that it was viewed) and Approve my browser for OpenClaw pairing.
  - Digital services: richer plan content (no prices or counts invented), required phone on every requirement form, the full requirement emailed to `sales.notify_email` with Reply-To the client, new Website Maintenance page with 3 quote plans. Production needs `php artisan db:seed --class=ServicesCatalogSeeder --force` and `--class=DocsSeeder --force`.
  - Node.js page lists exactly what the customer receives on delivery. OpenClaw and Hermes Workspace help articles rewritten for the new sign-in flow.
- 2026-12-04 customer My services list: status tabs with counts (All / Active / Setting up / Suspended / Ended), search by name, product, plan, address, IP or #id, 20 per page, compact rows (cards on mobile), all row data eager-loaded so the query count does not grow with the number of services (tested with 45 services; browser-checked with 50 on desktop and mobile).
- 2026-12-04 reboot lock, server activity log, Save & deploy (owner request):
  - After Reboot (customer or staff) the service records `config.reboot_started_at`; every SSH action (actions, app login, root password, reinstall) is refused with a plain "server is rebooting" message, and the panel / order page show "Reboot in progress" with disabled buttons. The page polls every 10 s; the lock clears only when the server answers with an uptime shorter than the time since the reboot (or after 5 min reachable), and expires after 10 min regardless. "Could not reach SSH" errors now read as plain English with the technical reason in brackets.
  - Server activity: last actions on the service from the audit trail (what, when, who, customer or staff, result, IP) on the admin order page; the customer sees their own list ("by you" / "by DeveloperJet team") in the Manage tab. No secrets are in the audit trail.
  - Admin order page: the "Request refund" box is removed (refund_pending orders can still be completed or withdrawn; routes kept). Step 1 has **Save & deploy now** when the product's installer is approved and live install is on: it saves and starts the live install, landing on the terminal; otherwise the save is kept and the reason is shown.
  - Order page step 1 shows why a save failed ("Not saved: …" box and field errors). A VPS used by another order names that order and the `orders:purge` command to free it; `orders:purge`, and reusing a released VPS on a new order, forget the old SSH host key (the VPS is usually reinstalled between tests), so it is pinned again on first connect.
  - Node.js customers get a "Deploy your Node.js app" guide in the panel instead of the AI-key box: clone into /var/www/app (the old `git clone … .` failed because the starter app is there), build, start with PM2, connect a domain with a one-line Caddyfile, everyday commands. Help article fixed the same way (production needs `php artisan db:seed --class=DocsSeeder --force`). Node.js was deployed on the real test VPS on 2026-12-04 (service Active, live usage readable); deploying an own app and the domain step are not yet tried there.
  - Tests: `RebootLockTest` (7). Browser-checked the customer banner and activity list on the QA database; the admin page is covered by tests only. Not run against a real VPS reboot yet.
- 2026-12-06 AI connectors (MCP server) (owner request):
  - Customers connect Claude, ChatGPT, Cline or Claude Code to their own account: Dashboard → AI connectors (create with scopes / expiry / token-in-URL, token shown once, copy-paste setup per client, New token, Revoke, recent activity). Endpoint `/mcp` (Bearer) or `/mcp/{token}`; 13 tools (search/fetch, account, services, orders, invoices, wallet, tickets, docs; create/reply ticket only with `tickets.write`). Details: docs/03 §15.
  - Admin → Customers → AI connectors (`ai_connectors.view` / `.edit`): on/off switch, KPIs, list, create for a customer, edit scopes / limits / IP allow-list, suspend, rotate, revoke, request log. `mcp:prune-logs` daily. New help article "Connect Claude, ChatGPT or Cline".
  - Public page `/ai-connectors` (what it is, example questions, 4 steps, per-app setup, security, FAQ), linked from the Products menu (AI Products), the mobile drawer, the footer and the sitemap. Checked in a browser at 1280px and 390px (no overflow).
  - Tests: `McpServerTest` (8: protocol, auth, throttles, isolation, private notes hidden, scopes, write budget, log sanitising, customer + admin screens, pruning). Real client: official `@modelcontextprotocol/sdk` 1.32.2 StreamableHTTP client connected in header and URL mode on an isolated SQLite copy (handshake, tools/list, all read tools, foreign id refused, ticket created). Dashboard page browser-checked at 1280 and 390 px.
  - Production needs `php artisan migrate` (2 new tables) and, for existing roles, granting `ai_connectors.*` in Staff & roles (Super Admin has it already). Not yet tried from a real Cline / claude.ai / ChatGPT against the live site.
