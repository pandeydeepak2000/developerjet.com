<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\InvoiceService;
use App\Services\MailDeliveryService;
use App\Services\OrderException;
use App\Services\Recaptcha;
use App\Services\Usdt\UsdtService;
use App\Support\Audit;
use App\Support\Setting;
use App\Support\StaffLimits;
use App\Support\StaffSecurity;
use App\Support\UsdtAddress;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /** @return array<string, array{title: string, note?: string, fields: array<int, array>}> */
    public const SUPER_ONLY_SECTIONS = ['security', 'smtp', 'telegram', 'usdt'];

    private static function usdtAddress(string $network): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($network) {
            if (! is_string($value) || ! UsdtAddress::valid($network, $value)) {
                $fail('This is not a valid '.strtoupper($network).' address. Copy it again from your wallet with its capital and small letters. Never enter a private key or seed phrase.');
            }
        };
    }

    /** Asks each blockchain service one harmless question. Nothing is switched on or paid. */
    public function testUsdt(Request $request, UsdtService $usdt): RedirectResponse
    {
        abort_unless($request->user()->isSuper(), 403, 'Only a Super Admin can test USDT.');
        $lines = $usdt->test();
        Audit::log('settings.usdt_test', null, ['ok' => ! in_array(false, array_column($lines, 'ok'), true)]);

        return redirect()->to(self::sectionUrl('usdt'))->with(in_array(false, array_column($lines, 'ok'), true) ? 'error' : 'success', implode(' ', array_column($lines, 'text')));
    }

    public static function schema(): array
    {
        $events = [];
        foreach (config('notifications.events') as $key => $label) {
            $events[] = ['notify.telegram.'.$key, $label.' (Telegram)', 'checkbox', 'nullable|boolean', null, true];
        }

        $templates = [];
        foreach (config('notifications.templates') as $key => [$subject, $body]) {
            $templates[] = ["mail.template.$key.subject", Str($key)->headline().' — subject', 'text', 'nullable|string|max:200', null, $subject];
            $templates[] = ["mail.template.$key.body", Str($key)->headline().' — body', 'textarea', 'nullable|string|max:4000', null, $body];
        }

        return [
            'company' => ['title' => 'Company & invoicing', 'note' => 'These details are printed on invoices only, never on the website (only the billing email is also shown in the website footer). A client with a GSTIN gets a GST invoice from the registered company. Everyone else, and every order paid from the wallet, gets a normal invoice from DeveloperJet. The Sales number is used only to open WhatsApp from the Contact and Sales buttons; the buttons stay hidden until it is filled in.', 'fields' => [
                ['company.name', 'GST invoice: registered company name', 'text', 'nullable|string|max:150'],
                ['company.gstin', 'GST invoice: company GSTIN', 'text', 'nullable|string|max:15|regex:/^[0-9A-Z]{15}$/'],
                ['company.address', 'GST invoice: registered address', 'textarea', 'nullable|string|max:500'],
                ['invoice.normal_name', 'Normal invoice: seller name', 'text', 'nullable|string|max:150', null, 'DeveloperJet'],
                ['company.email', 'Billing email', 'text', 'nullable|email|max:150'],
                ['invoice.normal_address', 'Normal invoice: address', 'textarea', 'nullable|string|max:500'],
                ['invoice.credit_prefix', 'Credit note prefix', 'text', 'nullable|alpha_num|max:10', null, 'CN'],
                ['sales.phone', 'Sales WhatsApp number with country code', 'text', ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 \-]{10,20}$/']],
            ]],
            'analytics' => ['title' => 'Google Analytics & Search Console', 'note' => 'The Google tag is loaded on the public pages and the customer dashboard of the live site, and only for visitors who press “Accept all cookies” (never to the admin or staff pages, and not on local or test copies). Untick it to switch the tag off. Search Console ownership is verified by public/googleaaca6daebf30f394.html — do not delete that file. Sitemap for Search Console: '.url('/sitemap.xml'), 'fields' => [
                ['analytics.google_tag_enabled', 'Add the Google tag to the website', 'checkbox', 'nullable|boolean', null, true],
                ['analytics.google_tag_id', 'Google tag ID (GTM-…, G-… or GT-…)', 'text', 'nullable|string|max:30|regex:/^[A-Z]{1,3}-[A-Z0-9]{4,20}$/', null, 'GTM-WDGFNR66'],
            ]],
            'sales' => ['title' => 'Sales & lead notifications', 'note' => 'Business Automation requests are emailed to this address (queued) and to the Telegram admin chat. Suggested: support@developerjet.com — but enter it only after confirming the mailbox exists and receives mail, then use “Send test” → “Sales notification email”. “Sent” in the notification log means the mail transport accepted the message, not that it reached the inbox.', 'fields' => [
                ['sales.notify_email', 'Sales/Support notification email', 'text', 'nullable|email|max:150'],
                ['sales.notify_email_verified', 'An administrator has confirmed this mailbox receives mail', 'checkbox', 'nullable|boolean', null, false],
                ['automation.customer_ack', 'Email customers an acknowledgement with their request reference', 'checkbox', 'nullable|boolean', null, true],
            ]],
            'tax' => ['title' => 'Tax / GST', 'note' => 'Rates are percentages, e.g. 18. The standard rate defaults to 18% GST and applies to orders paid online (Razorpay). Orders paid from the customer wallet, and money added to a wallet, carry no GST. Enter a value here to override the default.', 'fields' => [
                ['tax.rate.standard', 'Standard rate (%)', 'text', 'nullable|numeric|between:0,100'],
                ['tax.rate.reduced', 'Reduced rate (%)', 'text', 'nullable|numeric|between:0,100'],
            ]],
            'billing' => ['title' => 'Billing & renewals', 'note' => 'Applies to recurring hosting subscriptions. The daily run (billing:run, 08:00) is idempotent. Customers always pay renewal invoices themselves — nothing is auto-charged. Live suspension needs a verified provider adapter; none exists yet, so suspensions and reactivations become staff tasks in Admin → Billing.', 'fields' => [
                ['billing.invoice_days_before', 'Generate the renewal invoice this many days before the due date', 'number', 'nullable|integer|between:0,60', null, 7],
                ['billing.reminders_enabled', 'Send renewal reminder e-mails', 'checkbox', 'nullable|boolean', null, true],
                ['billing.reminder_offsets', 'Reminder days before the due date (comma separated, e.g. 7,3)', 'text', 'nullable|string|max:40|regex:/^[0-9 ,]*$/', null, '7,3'],
                ['billing.reminder_on_due_date', 'Send a reminder on the due date if unpaid', 'checkbox', 'nullable|boolean', null, true],
                ['billing.overdue_offsets', 'Overdue reminder days after the due date (comma separated; blank = none)', 'text', 'nullable|string|max:40|regex:/^[0-9 ,]*$/', null, '1'],
                ['billing.grace_days', 'Grace period after the due date (days)', 'number', 'nullable|integer|between:0,60', null, 3],
                ['billing.auto_suspend', 'Queue suspension automatically when the grace period ends (per service)', 'checkbox', 'nullable|boolean', null, false],
                ['billing.suspension_requires_approval', 'Suspensions need staff approval', 'checkbox', 'nullable|boolean', null, true],
                ['billing.live_suspension_enabled', 'Allow a verified provider adapter to suspend/reactivate (keep OFF until an adapter is verified and approved)', 'checkbox', 'nullable|boolean', null, false],
                ['billing.reactivation_policy', 'Reactivation after payment', 'select', 'nullable|in:auto,manual', ['auto' => 'Use a verified adapter when available, otherwise staff task', 'manual' => 'Always a staff task'], 'auto'],
                ['billing.payment_instructions', 'Payment instructions shown on the payment page of an unpaid order', 'textarea', 'nullable|string|max:600'],
            ]],
            'lifecycle' => ['title' => 'Cancellation, expiry & add-on policy', 'note' => 'Policy switches only — no refund or proration amounts are calculated automatically. Expired services are never deleted: staff receive a retention-review task and data is handled manually under your retention policy.', 'fields' => [
                ['billing.cancellation_enabled', 'Customers can request cancellation from their dashboard', 'checkbox', 'nullable|boolean', null, true],
                ['billing.cancellation_requires_approval', 'Cancellation requests need staff approval', 'checkbox', 'nullable|boolean', null, true],
                ['billing.cancellation_allow_immediate', 'Allow customers to request immediate cancellation (otherwise end of the paid period only)', 'checkbox', 'nullable|boolean', null, false],
                ['billing.expire_after_days', 'Expire an unpaid overdue/suspended subscription this many days after its due date (blank = never automatically)', 'number', 'nullable|integer|between:1,365'],
                ['billing.addon_midcycle_policy', 'Add-ons added in the middle of a billing period', 'select', 'nullable|in:next_renewal,manual_invoice', ['next_renewal' => 'Start billing from the next renewal (no charge for the current period)', 'manual_invoice' => 'Start now; staff raise any part-period charge manually (no automatic proration)'], 'next_renewal'],
                ['billing.renewal_failure_alert_after', 'Alert staff after this many consecutive renewal processing failures', 'number', 'nullable|integer|between:1,20', null, 3],
            ]],
            'razorpay' => ['title' => 'Razorpay', 'note' => 'Webhook URL: '.url('/webhooks/razorpay').' — subscribe to payment.captured, order.paid and payment.failed. Not verified against a live account yet.', 'fields' => [
                ['gateway.razorpay.enabled', 'Enable Razorpay', 'checkbox', 'nullable|boolean'],
                ['gateway.razorpay.mode', 'Mode', 'select', 'nullable|in:test,live', ['test' => 'Test', 'live' => 'Live'], 'test'],
                ['gateway.razorpay.key_id', 'Key ID', 'text', 'nullable|string|max:100'],
                ['gateway.razorpay.key_secret', 'Key secret', 'secret', 'nullable|string|max:200'],
                ['gateway.razorpay.webhook_secret', 'Webhook secret', 'secret', 'nullable|string|max:200'],
            ]],
            'dodo' => ['title' => 'Dodo Payments', 'note' => 'Shown at checkout only when enabled here with an API key and a product. In the Dodo dashboard create ONE one-time product with "Pay what you want" switched on, priced in INR, and paste its product ID below; every order is charged its own amount on that product. Webhook URL: '.url('/webhooks/dodo').' — subscribe to payment.succeeded, payment.failed and payment.cancelled, then paste the signing secret (whsec_…). Dodo is a Merchant of Record and may add its own tax: if the amount Dodo reports differs from the order amount (or is not in INR), the order is NOT marked paid and is held for staff review. Test in Test mode first; not verified against a live account yet.', 'fields' => [
                ['gateway.dodo.enabled', 'Enable Dodo Payments at checkout', 'checkbox', 'nullable|boolean'],
                ['gateway.dodo.mode', 'Mode', 'select', 'nullable|in:test,live', ['test' => 'Test (test.dodopayments.com)', 'live' => 'Live (live.dodopayments.com)'], 'test'],
                ['gateway.dodo.api_key', 'API key (dodo_test_… or dodo_live_…)', 'secret', 'nullable|string|max:300'],
                ['gateway.dodo.webhook_secret', 'Webhook signing secret (whsec_…)', 'secret', 'nullable|string|max:300'],
                ['gateway.dodo.product_id', 'Pay-what-you-want product ID (e.g. pdt_…)', 'text', 'nullable|string|max:100|regex:/^[A-Za-z0-9_-]+$/'],
                ['gateway.dodo.label', 'Name shown at checkout', 'text', 'nullable|string|max:80', null, 'Dodo Payments'],
            ]],
            'usdt' => ['title' => 'USDT payments', 'note' => 'Off until you tick the box. Clients see only the networks with a saved address. Enter public receiving addresses only. Never type a private key or a seed phrase, here or anywhere else: this site never needs one. Use an address of a wallet you control, not a shared exchange address with a memo. After saving, press Test, then make one small real payment on each network before you tell clients. The server cron must run every minute.', 'fields' => [
                ['usdt.enabled', 'Accept USDT for wallet funds and unpaid invoices', 'checkbox', 'nullable|boolean', null, false],
                ['usdt.trc20.address', 'TRC20 (Tron) receiving address, starts with T', 'text', ['nullable', 'string', self::usdtAddress('trc20')]],
                ['usdt.bep20.address', 'BEP20 (BNB Smart Chain) receiving address, starts with 0x', 'text', ['nullable', 'string', self::usdtAddress('bep20')]],
                ['usdt.rate', '1 USD in INR', 'text', ['nullable', 'regex:/^\d{1,4}(\.\d{1,2})?$/', 'numeric', 'min:1']],
                ['usdt.minimum', 'Minimum amount in INR (blank = none)', 'text', ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/']],
                ['usdt.trongrid_key', 'TronGrid API key (optional, for higher limits)', 'secret', 'nullable|string|max:100|regex:/^[A-Za-z0-9-]+$/'],
            ]],
            'telegram' => ['title' => 'Telegram alerts', 'fields' => array_merge([
                ['telegram.bot_token', 'Bot token', 'secret', 'nullable|string|max:200'],
                ['telegram.chat_id', 'Admin chat ID', 'text', 'nullable|string|max:60'],
            ], $events)],
            'smtp' => ['title' => 'Email (SMTP)', 'note' => 'Until a host is saved, mail uses the configured local mailer (log by default).', 'fields' => [
                ['smtp.host', 'SMTP host', 'text', 'nullable|string|max:150'],
                ['smtp.port', 'Port', 'number', 'nullable|integer|between:1,65535', null, 587],
                ['smtp.encryption', 'Encryption', 'select', 'nullable|in:tls,ssl,none', ['tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL', 'none' => 'None'], 'tls'],
                ['smtp.username', 'Username', 'text', 'nullable|string|max:150'],
                ['smtp.password', 'Password', 'secret', 'nullable|string|max:200'],
                ['smtp.from_address', 'Sender email', 'text', 'nullable|email|max:150'],
                ['smtp.from_name', 'Sender name', 'text', 'nullable|string|max:100', null, 'DeveloperJet'],
            ]],
            'templates' => ['title' => 'Email templates', 'note' => 'Placeholders: {name} {order} {invoice} {ticket} {url} {service} {date} {project}; renewal templates also {amount} {cycle} {support}; Business Automation templates {reference} {customer} {business_type} {summary} {email} {phone} {status} {message}.', 'fields' => $templates],
            'support' => ['title' => 'Support & SLA', 'note' => 'SLA targets are optional and blank by default (no SLA is promised until you set one). Department targets override these. Hours are calendar hours. The SLA check runs every 15 minutes (support:sla-check).', 'fields' => [
                ['support.sla.urgent.first_response_hours', 'Urgent — first response target (hours)', 'number', 'nullable|integer|min:1|max:720'],
                ['support.sla.urgent.resolution_hours', 'Urgent — resolution target (hours)', 'number', 'nullable|integer|min:1|max:2160'],
                ['support.sla.high.first_response_hours', 'High — first response target (hours)', 'number', 'nullable|integer|min:1|max:720'],
                ['support.sla.high.resolution_hours', 'High — resolution target (hours)', 'number', 'nullable|integer|min:1|max:2160'],
                ['support.sla.normal.first_response_hours', 'Normal — first response target (hours)', 'number', 'nullable|integer|min:1|max:720'],
                ['support.sla.normal.resolution_hours', 'Normal — resolution target (hours)', 'number', 'nullable|integer|min:1|max:2160'],
                ['support.sla.low.first_response_hours', 'Low — first response target (hours)', 'number', 'nullable|integer|min:1|max:720'],
                ['support.sla.low.resolution_hours', 'Low — resolution target (hours)', 'number', 'nullable|integer|min:1|max:2160'],
                ['support.auto_escalate_on_breach', 'Escalate tickets automatically when an SLA target is missed', 'checkbox', 'nullable|boolean'],
                ['support.email_assignee', 'Email staff when a ticket is assigned to them', 'checkbox', 'nullable|boolean'],
            ]],
            'security' => ['title' => 'reCAPTCHA keys', 'note' => 'Google reCAPTCHA v2 ("I am not a robot") for client login, staff login, sign-up, password reset and the Business Automation form. Create a v2 "Checkbox" key pair for your domain at google.com/recaptcha/admin, save both keys, then run the test above: it switches on only after the test passes. If sign-in ever stops working because of it, run "php artisan recaptcha:off" on the server. Two-step login is always required for every staff account.', 'fields' => [
                ['security.recaptcha.site_key', 'Site key', 'text', 'nullable|string|max:100|regex:/^[A-Za-z0-9_-]+$/'],
                ['security.recaptcha.secret_key', 'Secret key', 'secret', 'nullable|string|max:100|regex:/^[A-Za-z0-9_-]+$/'],
            ]],
            'provisioning' => ['title' => 'Provisioning & gating', 'fields' => [
                ['provisioning.mode', 'Provisioning mode', 'select', 'nullable|in:manual,automatic', ['manual' => 'Manual assignment (only deployable mode)', 'automatic' => 'Automatic (blocked: no verified provider)'], 'manual'],
                ['openclaw.spec_approved', 'OpenClaw installer approved (one test install on a test VPS passed)', 'checkbox', 'nullable|boolean'],
                ['hermes_workspace.spec_approved', 'Hermes Workspace and AI Complete Bundle installer approved (one test install on a test VPS passed)', 'checkbox', 'nullable|boolean'],
                ['infrastructure.max_monthly_cost_minor', 'Server cost limit per month (minor units / paise; blank = no limit)', 'number', StaffLimits::count(max: StaffLimits::MAX_RUPEES * 100)],
                ['infrastructure.min_margin_percent', 'Minimum margin on assignment (%; blank = not enforced)', 'text', 'nullable|numeric|between:0,100'],
            ]],
        ];
    }

    /** Settings tabs: key => [label, short description, section keys]. One tab is shown at a time. */
    public const GROUPS = [
        'business' => ['Business & invoices', 'Company details, invoice numbering, tax, sales contact and Google Analytics', ['company', 'tax', 'sales', 'analytics']],
        'payments' => ['Payments', 'Razorpay, Dodo Payments, USDT and the customer wallet', ['razorpay', 'dodo', 'usdt']],
        'billing' => ['Billing & renewals', 'Renewal invoices, reminders, grace period, cancellation', ['billing', 'lifecycle']],
        'email' => ['Email & alerts', 'SMTP email, Telegram alerts and email templates', ['smtp', 'telegram', 'templates']],
        'support' => ['Support', 'Ticket SLA targets and assignment emails', ['support']],
        'system' => ['Security & system', 'reCAPTCHA, provisioning and product gates', ['security', 'provisioning']],
    ];

    public static function groupOf(string $section): string
    {
        foreach (self::GROUPS as $key => [, , $sections]) {
            if (in_array($section, $sections, true)) {
                return $key;
            }
        }

        return 'business';
    }

    public static function sectionUrl(string $section): string
    {
        return route('admin.settings.edit', ['tab' => self::groupOf($section)]).'#'.$section;
    }

    public function edit(Request $request): View
    {
        abort_unless($request->user()->hasPermission('settings.view'), 403);
        $tab = array_key_exists((string) $request->query('tab'), self::GROUPS) ? (string) $request->query('tab') : 'business';
        $schema = self::schema();

        return view('admin.settings', [
            'schema' => $schema,
            'groups' => self::GROUPS,
            'tab' => $tab,
            'sections' => array_intersect_key($schema, array_flip(self::GROUPS[$tab][2])),
            'canEdit' => $request->user()->hasPermission('settings.edit'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('settings.edit'), 403);
        $section = $request->validate(['section' => ['required', 'string']])['section'];
        $def = self::schema()[$section] ?? abort(404);

        // Mail transport and staff-security switches can be used to take over accounts (e.g. route password-reset
        // mail through an attacker's SMTP): Super Admin only, with a recent password re-confirmation.
        if (in_array($section, self::SUPER_ONLY_SECTIONS, true)) {
            abort_unless($request->user()->isSuper(), 403, 'Only a Super Admin can change this section.');
            if (! StaffSecurity::recentlyConfirmed($request)) {
                $request->session()->put('staff_reauth_return', self::sectionUrl($section));

                return redirect()->route('admin.confirm-access')->with('error', 'Confirm your password, then save the section again.');
            }
        }

        $rules = [];
        foreach ($def['fields'] as $f) {
            $rules[str_replace('.', '__', $f[0])] = is_array($f[3]) ? $f[3] : explode('|', $f[3]);
        }
        $validator = Validator::make($this->flatten($request, $def), $rules);
        $data = $validator->validate();

        $oldAddresses = $section === 'usdt' ? ['trc20' => Setting::get('usdt.trc20.address'), 'bep20' => Setting::get('usdt.bep20.address')] : [];
        $changed = [];
        foreach ($def['fields'] as $f) {
            [$key, , $type] = $f;
            $input = $data[str_replace('.', '__', $key)] ?? null;

            if ($type === 'secret') {
                if ($input !== null && $input !== '') {
                    Setting::set($key, $input, true);
                    $changed[] = $key; // names only — never values
                }
            } elseif ($type === 'checkbox') {
                Setting::set($key, $request->boolean(str_replace('.', '__', $key)) ? '1' : '0');
                $changed[] = $key;
            } else {
                Setting::set($key, $input);
                $changed[] = $key;
            }
        }

        Audit::log('settings.updated', null, ['section' => $section, 'keys' => $changed]);
        foreach ($oldAddresses as $network => $old) {
            if ($old !== ($new = Setting::get("usdt.{$network}.address"))) {
                Audit::log('settings.usdt_address_changed', null, ['network' => $network, 'old' => $old, 'new' => $new]);
            }
        }

        return redirect()->to(self::sectionUrl($section))->with('success', $def['title'].' saved.');
    }

    /** The next number of the one invoice series. It can only move forward, past every number already issued. */
    public function invoiceNumber(Request $request, InvoiceService $invoices): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('settings.edit'), 403);
        $data = $request->validate(['next_number' => ['required', 'integer', 'min:1', 'max:999999999']]);
        $back = redirect()->to(self::sectionUrl('company'));

        try {
            $invoices->setNextNumber((int) $data['next_number'], $request->user());
        } catch (OrderException $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with('success', 'The next invoice will be number '.$data['next_number'].'.');
    }

    /** SMTP connection test: Super Admin only, recent re-authentication, sends NO email. */
    public function testSmtp(Request $request, MailDeliveryService $mail): RedirectResponse
    {
        abort_unless($request->user()->isSuper(), 403, 'Only a Super Admin can test email settings.');
        if (! StaffSecurity::recentlyConfirmed($request)) {
            $request->session()->put('staff_reauth_return', self::sectionUrl('smtp'));

            return redirect()->route('admin.confirm-access')->with('error', 'Confirm your password, then run the SMTP test again.');
        }
        $result = $mail->testConnection();
        Audit::log('settings.smtp_test', null, ['ok' => $result['ok'], 'missing' => $result['missing']]);

        return redirect()->to(self::sectionUrl('smtp'))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** reCAPTCHA: "test" checks the ticked box with Google and switches it on; "off" switches it off. Super Admin only. */
    public function recaptcha(Request $request, Recaptcha $recaptcha): RedirectResponse
    {
        abort_unless($request->user()->isSuper(), 403, 'Only a Super Admin can change reCAPTCHA.');
        if (! StaffSecurity::recentlyConfirmed($request)) {
            $request->session()->put('staff_reauth_return', self::sectionUrl('security'));

            return redirect()->route('admin.confirm-access')->with('error', 'Confirm your password, then try again.');
        }
        $back = redirect()->to(self::sectionUrl('security'));

        if ($request->validate(['do' => ['required', 'in:test,off']])['do'] === 'off') {
            $recaptcha->switchOff();
            Audit::log('settings.recaptcha_off');

            return $back->with('success', 'reCAPTCHA is off.');
        }

        $ok = $recaptcha->passes($request->input(Recaptcha::FIELD));
        Audit::log('settings.recaptcha_test', null, ['ok' => $ok]);
        if (! $ok) {
            return $back->with('error', 'The reCAPTCHA test failed, so nothing was switched on. Tick the box again; if it keeps failing, check both keys and that this domain is on the key.');
        }
        $recaptcha->switchOn();

        return $back->with('success', 'reCAPTCHA test passed. It now protects login, sign-up, password reset and the Business Automation form.');
    }

    /** Dotted setting keys cannot be form field names reliably, so the form posts them with "__". */
    private function flatten(Request $request, array $def): array
    {
        $out = [];
        foreach ($def['fields'] as $f) {
            $name = str_replace('.', '__', $f[0]);
            $out[$name] = $request->input($name);
        }

        return $out;
    }
}
