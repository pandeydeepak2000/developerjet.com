# Handoff - Phase 1 and testing (2026-12-31)

No secrets in this file: company details, GSTIN, addresses, phone numbers and keys are entered in Admin → Settings and stay in the database.

## 1. How far it is

Of the ten sections in the Phase 1 brief, eight are finished and two are partly finished: speed, and the refund page (waits for owner answers). About 90%. Nothing of this has run on the live server yet.

| Section | State | Open |
|---|---|---|
| 1 Wallet | Done | - |
| 2 USDT (TRC20, BEP20) | Done, switched off | One small real payment per network after switching on |
| 3 Invoices | Done | Numbering under real MySQL load not tested |
| 4 Cookie bar | Done | - |
| 5 Security | Done | Web-server rules must be checked on the live host (section 6) |
| 6 Refund page | Partly: VPS rule done in code | AI All-Access and digital services (section 7) |
| 7 Privacy page | Done | Lawyer review (section 8) |
| 8 No phone or address on public pages | Done | The old phone number is still in the git history |
| 9 SEO | Done in code | Search Console steps (section 9) |
| 10 Speed | Partly | Lighthouse score not measured |

## 2. How the features work

The full workflow is in `docs/03_COMPLETE_WORKFLOW.md`, the staff guide in `docs/06_ADMIN_GUIDE.md`, and every route and button with its test result in `docs/FEATURE_LIST.md`. In short:

- **Order to delivery:** cart → checkout (online with GST, or full wallet payment without GST) → payment verified by signature, webhook or gateway check → numbered invoice → staff accept → automatic install where the installer is approved, otherwise manual delivery → service active → renewals.
- **Wallet:** staff add money after it arrived; each transaction ID works once in the whole system.
- **Invoices:** proforma before payment, number after payment. Series starts at 200001. Unpaid ones can be edited fully, paid ones only in text and notes.
- **USDT:** the client gets a unique exact amount; `usdt:check` reads the chain every minute while a request is open. Anything that does not match exactly waits in Admin → USDT.
- **VPS refund rule (owner, 2026-12-31):** full refund until the VPS is active, non-refundable afterwards. One text in `App\Support\RefundPolicy`, shown on the refund page, terms, home and product FAQs and beside the checkout checkbox. The product list comes from the live catalogue.
- **Refund of an order:** no page has a button to request one (owner decision): clients open a support ticket or contact Sales. The staff route `admin.orders.refund-request` accepts only paid orders with VPS plans alone, nothing active and no install running (`Order::vpsRefundable`). Orders in *refund pending* show Complete / Withdraw and are not installed. Completing one is recorded by staff, creates a credit note, cancels the service, ends its subscription and opens a retention task.

## 3. Test results

- Automated suite: 692 tests, no failures. `pint --test` and the asset build pass.
- Separate tester: all 41 purchasable plans ordered twice (online with GST, and by wallet), up to an active service, with every invoice checked; 15 quote-only and 3 automation plans through their quote flow; 41 client routes tried with another client's records; six staff roles on every admin write route; about 3,400 changed form submissions; client, admin and public pages at 360 and 1280 px.
- The tester found 21 bugs. 19 are fixed with tests or browser checks; two need an owner decision (section 7). The developer review found 7 more, all fixed.
- The clean-up of unused CSS was compared element by element on 76 pages in two widths: no difference.
- All of this used SQLite and faked payments, mail, servers and blockchain.

### Not tested

- MySQL row locking under load, and the new migrations on a copy of the live database.
- Real Razorpay, Dodo, USDT, SMTP, Telegram and SSH traffic; customer domain verification (needs DNS).
- Apache rules in `.htaccess` (there is no Apache on the development machine).
- Hermes Workspace, OpenClaw and AI Complete Bundle installers on a real VPS (stay gated).
- The buttons marked "not clicked" in `docs/FEATURE_LIST.md`, and the hidden AI All-Access page.

## 4. Speed

Home page, before compression:

| | Before | After |
|---|---|---|
| CSS | 269 KB | 213 KB |
| JavaScript | 88 KB | 29 KB |
| Logo | 107 KB | 6 KB |

Largest element in the local browser: 1.0 s before, 1.2 s after (one reading each, so no proven gain); layout shift 0. Fonts are still 161 KB, of which 85 KB is the file that contains the ₹ sign. Run PageSpeed Insights on the live address after deployment.

## 5. Settings to fill (Admin → Settings, as Super Admin)

1. **Sales WhatsApp number**, first: until it is saved, the WhatsApp buttons are hidden and Contact Sales opens the contact page.
2. Seller details for GST invoices (name, address, GSTIN: 15 capital letters and digits) and for normal invoices (name, address); billing email.
3. Next invoice number, if it should not be 200001. It can only move forward.
4. reCAPTCHA keys for the Business Automation form.
5. Google tag, if wanted. It loads only after a visitor accepts cookies.
6. Roles: give `payments.approve` and `invoices.edit` to the staff roles that need them.
7. USDT: public receiving addresses, INR rate, minimum, optional TronGrid key; then press Test and switch it on. Never enter a private key or seed phrase.

**Small real USDT test, once per network:** as a client open Wallet → Add funds with the minimum amount → choose the network → send exactly the amount shown → the page turns to paid after confirmation, the wallet shows the credit once, and Admin → USDT lists the transfer. The TRC20 contract is on Tether's own page. For BEP20 no official Tether page was found; it was checked by its on-chain symbol and decimals and in well-known token lists, so compare it on BscScan yourself before switching it on.

## 6. After deployment

Commands: `docs/05_CPANEL_DEPLOYMENT.md` section 6. This release needs composer install (QR library), migrations and the docs seeder. Back up files and database first and leave the PHP lines cPanel added to `public/.htaccess` alone.

- The cron job for `schedule:run` must run every minute.
- These must not open: `/.env`, `/.git/config`, `/composer.json`, `/docs/HANDOFF.md`, `/storage/logs/laravel.log`.
- Every staff member is asked to set up two-step login at the next sign-in.
- `SESSION_SECURE_COOKIE=true` must be set. If Cloudflare is in front, the server must restore the visitor's IP address, or the per-visitor limits are shared.
- **Orders refunded before this release** may still have an open subscription that keeps billing: check Admin → Billing → Subscriptions and cancel those.
- Transaction IDs of top-ups approved before this release are not in the one-use list.

## 7. Owner decisions

1. Refund rule for AI All-Access.
2. Which roles may refund? By default only the Super Admin has `orders.refund` and `orders.approve`. Staff also have no button to start a refund in the system, so after paying one back the order, service, subscription and credit note must still be closed; decide how.
3. Approval of the digital-services refund draft (points a to e).
4. Plan stock: a real sales limit? If so, does it go back up on cancel or refund? (Today it is not counted, so a plan with stock 1 can be sold more often.)
5. Cart: show setup fee and discount there too? (Today only at checkout, before payment.) And change the text "Prices are indicative"?
6. Refunded renewal: should the paid period be taken back?
7. Refund to the wallet: with GST (today) or without?
8. Should a refund free the server for the next client automatically?
9. May the developer and SEO roles set quote prices? May staff with only `customers.view` open staff profiles?
10. Wallet help text for staff in English? Full service names on the phone dashboard?
11. Proformas are due at once, so abandoned checkouts appear in the overdue list. Change it?

## 8. Points for a lawyer (privacy and terms)

Legal identity of the seller, grievance officer and contact, how long each kind of data is kept, children, transfer of data to services abroad, consent for reCAPTCHA, refund wording.

## 9. Search Console

1. Add the domain property for the site and confirm it by DNS.
2. Submit `/sitemap.xml`.
3. Inspect the home page and the main product pages and request indexing.
4. After a week check Pages (not indexed, with reasons), Enhancements (breadcrumbs, FAQ, products) and Core Web Vitals.

No ranking can be promised. The keyword of each page is in `config/seo_pages.php`; no search volumes were available.

## 10. Known problems and next step

- `npm audit` reports one critical advisory in Vite, for its development server only. It does not run on the live site; update it before using `npm run dev` on an open network.
- Cancelling a subscription and paying its renewal at the same moment lock their rows in a different order; on MySQL one of the two could be refused and must be repeated.

**Next step:** owner answers in section 7, then deployment, the checks in section 6, one small Razorpay payment and one USDT payment per network.
