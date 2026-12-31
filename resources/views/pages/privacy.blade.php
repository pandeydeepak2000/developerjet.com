@extends('layouts.app')

@section('title', 'Privacy Policy')
@section('meta_description', 'What DeveloperJet stores about you, why, who receives it, which cookies we use, how long we keep data and how to ask for a copy, a correction or deletion.')

@section('content')
    <section class="legal-hero section-shell">
        <span class="eyebrow">Your information matters</span>
        <h1>Privacy, with <span>care.</span></h1>
        <p>This page explains which information we handle when you visit DeveloperJet, create an account, order, pay or ask for help.</p>
        <span class="legal-updated">Last updated: December 2026</span>
    </section>

    <section class="privacy-principles section-shell">
        <div class="privacy-note"><span class="privacy-note-icon">◉</span><span>OUR SIMPLE RULE</span><h2>Only what helps us help you.</h2><p>We ask for the information we need to run your account, deliver your service, take payment and support you.</p></div>
        <div class="privacy-list">
            <article><span>01</span><div><h3>What you share</h3><p>Your account and billing details, your orders, and the messages and files you send us.</p></div></article>
            <article><span>02</span><div><h3>Why we use it</h3><p>To deliver and renew services, take payments, issue invoices, support you and protect accounts.</p></div></article>
            <article><span>03</span><div><h3>When it’s shared</h3><p>We do not sell personal information. The services named below receive only what they need for their part, and we share information when the law requires it.</p></div></article>
            <article><span>04</span><div><h3>Your choices</h3><p>You can ask for a copy, a correction or deletion. Records we must keep by law, such as invoices, stay.</p></div></article>
        </div>
    </section>

    <section class="legal-content privacy-details section-shell">
        <div class="legal-content-heading"><span class="eyebrow">A little more detail</span><h2>Keep it clear. <span>Keep it secure.</span></h2></div>
        <div class="legal-copy">
            <h3>Account and billing details</h3>
            <p>Your name, email address and phone number, and your password in a form that cannot be read back. For billing: account type, company name, address and GSTIN or tax ID if you enter them. We use these to run your account, issue invoices and contact you about your services.</p>
            <h3>Orders, services and requests</h3>
            <p>What you ordered, its status and renewal dates, details of the server we set up for you, and what you write in quote, project and Business Automation requests. Server passwords and API keys that you or our team save here are stored encrypted.</p>
            <h3>Payments, wallet and invoices</h3>
            <p>Online payments are handled by Razorpay or Dodo Payments, whichever you choose at checkout. They receive your name, email address, order number and amount; Dodo Payments also receives your billing address. You enter card or bank details with them, not with us. We keep the payment reference, amount and status. We also keep your wallet movements, the transaction ID of UPI and bank payments, and your invoices.</p>
            <h3>USDT payments</h3>
            <p>If you pay with USDT, we keep the network, amount, transaction ID and the public address the payment came from. We find payments by asking public blockchain services about our own receiving address; we do not send them your name or email. Every blockchain transfer is public and cannot be deleted by us.</p>
            <h3>Support and email</h3>
            <p>Support tickets, replies and attached files are kept with your account and can be read by our staff. We send account, order, invoice and renewal emails through an email provider. Alerts to our own team are sent through Telegram and can include your email address and an order or ticket number. If you message us on WhatsApp, WhatsApp handles that chat under its own policy.</p>
            <h3 id="cookies">Cookies</h3>
            <p><strong>Needed to run the website:</strong> a session cookie that keeps you signed in and remembers your cart, a security cookie that protects forms, a “remember me” cookie if you ask for it at login, and one that remembers your cookie choice for one year. Your browser also stores your light or dark theme.</p>
            <p><strong>Only after “Accept all cookies”:</strong> Google Tag Manager and the analytics and advertising tools set up in it. They may set their own cookies and tell their providers which pages you visit. If you choose “Reject all cookies”, they are not loaded. To choose again, delete this site’s cookies in your browser and the question returns.</p>
            <h3>Spam protection</h3>
            <p>Some forms, such as sign-up and login, can use Google reCAPTCHA to stop automated abuse. On those pages Google receives technical information about your browser and may set a cookie. It is part of protecting the form, so it does not depend on the cookie choice.</p>
            <h3>AI connectors</h3>
            <p>If you connect an AI app to your account, that app can read the account data you allowed, and its provider handles that data under its own policy. You can remove a connection at any time. We keep a log of its requests with IP address, app name and time for {{ (int) config('mcp.log_retention_days') }} days; long texts are not written to it.</p>
            <h3>Technical and security records</h3>
            <p>While you are signed in we store your IP address and browser type with your session. We also record IP addresses with email codes and with important actions on accounts. Our web server keeps ordinary access and error logs, which include IP addresses.</p>
            <h3>How long we keep it</h3>
            <p>We keep account, order, wallet, payment and support records while you have an account. Invoices and payment records are kept after that for as long as tax and accounting law requires. Apart from the connector log above, records are not deleted automatically: we check and delete them when you ask.</p>
            <h3>Security</h3>
            <p>Our team signs in separately from customers, each person has limited permissions, and sensitive credentials are encrypted. No method of transmission or storage can be guaranteed completely secure.</p>
            <h3>Copy, correction or deletion</h3>
            <p>You can correct your name and billing details in your profile. For a copy of your data or to delete your account, open a support ticket while signed in, or <a href="{{ route('contact') }}">contact our team</a> from the email address of your account, so that we can be sure it is you. We may update this policy as our services change and will revise the date above when we do.</p>
        </div>
    </section>

    <x-page-details
        eyebrow="Your information, plainly explained"
        title="A quick privacy check."
        description="A short overview of how to get in touch about information you have shared."
        :items="[
            ['label' => 'YOU CHOOSE', 'title' => 'Share only what you need', 'description' => 'You decide what details to include when you contact us about a product or support question.'],
            ['label' => 'WE RESPOND', 'title' => 'Information helps us reply', 'description' => 'We use your message and contact details to respond and discuss the service you asked about.'],
            ['label' => 'YOUR REQUEST', 'title' => 'Ask us to review your details', 'description' => 'Contact our team if you have a question or want to request an update to information you shared.'],
        ]"
        cta-title="Have a question about your information?"
        cta-description="Reach our team with a privacy request or question."
        cta-label="Contact our team"
        about="help with a privacy request"
        :cta-url="route('contact')"
    />
@endsection
