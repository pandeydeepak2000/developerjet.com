<?php

/*
 | Keyword map of the public site (2026-12-30): path => [main keyword, <title>, meta description].
 |
 | Rules, checked by SeoPagesTest: every page of the sitemap has one main keyword and no two pages share it; titles are
 | unique and at most 60 characters; descriptions are unique and 70–160 characters. Keywords were chosen from what each
 | page really offers. No search volumes are given because none were measured: check them in Google Search Console.
 | A null description uses the page's own text. Pages not listed here use their @section('title').
 */
return [
    '/' => ['AI agent hosting', 'AI Agent Hosting on Your Own VPS · DeveloperJet', 'AI agents, n8n automation, Claude Code and Docker on a VPS dedicated to you. Our team installs it, you get full root access and clear monthly billing.'],
    '/plans' => ['AI hosting pricing', 'AI Hosting Pricing and VPS Plans · DeveloperJet', 'Compare prices and server sizes for Hermes, n8n, OpenClaw, Claude Code, Node.js and Docker VPS plans, plus digital services from the DeveloperJet team.'],

    // Products
    '/hermes' => ['Hermes agent hosting', 'Hermes Agent Hosting: CLI or Workspace · DeveloperJet', null],
    '/hermes-cli' => ['Hermes CLI VPS', 'Hermes CLI on Your Own VPS · DeveloperJet', 'Hermes CLI installed and configured on a VPS dedicated to you, with full root access. Connect over SSH or PuTTY and work with the agent in your terminal.'],
    '/hermes-workspace' => ['Hermes Workspace hosting', 'Hermes Workspace Hosting in Your Browser · DeveloperJet', 'Hermes Workspace installed with Docker on a VPS dedicated to you, with full root access. Work with the Hermes agent from any web browser.'],
    '/n8n' => ['n8n hosting', 'n8n Hosting on Your Own VPS · DeveloperJet', 'Self-hosted n8n installed on a VPS dedicated to you, handed over with full root access. Build and run your workflow automation from the browser.'],
    '/openclaw' => ['OpenClaw hosting', 'OpenClaw Hosting on a Private VPS · DeveloperJet', null],
    '/claude-code' => ['Claude Code hosting', 'Claude Code Hosting on an Always-On VPS · DeveloperJet', 'A VPS dedicated to you and prepared for Claude Code, Anthropic’s terminal coding assistant. Full root access, reachable from anywhere over SSH.'],
    '/docker-vps' => ['Docker VPS hosting', 'Docker VPS Hosting with Root Access · DeveloperJet', null],
    '/nodejs-hosting' => ['Node.js VPS hosting', 'Node.js VPS Hosting with PM2 and Caddy · DeveloperJet', null],
    '/ai-complete-bundle' => ['Hermes and n8n bundle', 'Hermes and n8n Bundle on One VPS · DeveloperJet', null],
    '/ai-applications' => ['AI application hosting', 'AI Application Hosting for Your Own App · DeveloperJet', 'Hosting for an AI application you have built or are building. We scope the server, access and support around your stack and send you a quote.'],
    '/ai-connectors' => ['DeveloperJet MCP connector', 'AI Connectors: Use Claude or ChatGPT over MCP · DeveloperJet', 'Connect Claude, ChatGPT, Cline or Claude Code to your DeveloperJet account over MCP. Ask about services, invoices and tickets. Read-only by default.'],

    // Services
    '/digital-services' => ['web and app development services', 'Web, App and SEO Services for Business · DeveloperJet', null],
    '/business-automation' => ['business automation services', 'Business Automation Services with n8n · DeveloperJet', 'Custom automation for leads, CRM, WhatsApp, email and reporting. Tell us how you work today and get a scoped quote before any work starts.'],
    '/services/wordpress' => ['WordPress website development', 'WordPress Website Development · DeveloperJet', 'WordPress websites built by our team around your requirements: business sites and stores. Send your requirements and get a quote before work starts.'],
    '/services/laravel-development' => ['Laravel development', 'Laravel Development Services · DeveloperJet', 'Custom Laravel applications, APIs and admin dashboards delivered as projects with milestones. Send your requirements and get a quote first.'],
    '/services/web-development' => ['business website development', 'Business Website Development · DeveloperJet', 'Landing pages, business websites and custom web development, built by our team. Describe what you need and get a quote before any work starts.'],
    '/services/seo' => ['SEO services', 'SEO Services with Clear Reports · DeveloperJet', 'SEO audits, technical fixes, meta tags and monthly reports for your website. Report-driven work, and we never promise guaranteed rankings.'],
    '/services/website-maintenance' => ['website maintenance', 'Website Maintenance and Updates · DeveloperJet', 'Ongoing care for your existing website: updates, checks and small changes by our team. Pick a care level and ask for a quote.'],
    '/services/ecommerce-development' => ['ecommerce website development', 'Ecommerce Website Development · DeveloperJet', null],
    '/services/mobile-app-development' => ['mobile app development', 'Mobile App Development: iOS and Android · DeveloperJet', null],

    // Comparisons
    '/compare' => ['compare AI hosting', 'Compare AI Hosting and Developer Tools · DeveloperJet', null],
    '/compare/hermes-cli-vs-hermes-workspace' => ['Hermes CLI vs Hermes Workspace', 'Hermes CLI vs Hermes Workspace · DeveloperJet', 'Hermes CLI or Hermes Workspace? Compare terminal and browser use, domain, HTTPS and setup, side by side, and see which one fits how you work.'],
    '/compare/hermes-vs-openclaw' => ['Hermes vs OpenClaw', 'Hermes vs OpenClaw · DeveloperJet', null],
    '/compare/n8n-vs-ai-agent-hosting' => ['n8n vs AI agents', 'n8n vs AI Agents: Which Do You Need? · DeveloperJet', null],
    '/compare/claude-code-vs-hermes-cli' => ['Claude Code vs Hermes CLI', 'Claude Code vs Hermes CLI · DeveloperJet', 'Claude Code hosting and Hermes CLI both give you a server of your own over SSH, with different tools installed. Compare them side by side.'],
    '/compare/docker-vs-managed-ai' => ['Docker VPS vs AI app hosting', 'Docker VPS vs Ready-Made AI Apps · DeveloperJet', null],
    '/compare/managed-vs-unmanaged-vps' => ['self-hosted VPS responsibilities', 'Self-Hosted VPS: Our Part and Yours · DeveloperJet', null],

    // Company
    '/about' => ['about DeveloperJet', 'About DeveloperJet: Who We Are and How We Work', null],
    '/contact' => ['contact DeveloperJet', 'Contact Sales and Support · DeveloperJet', null],
    '/terms' => ['DeveloperJet terms of service', 'Terms of Service · DeveloperJet', 'The terms for using DeveloperJet: accounts, plans and billing, self-hosted servers and your data, backups, responsible use and third-party software.'],
    '/privacy' => ['DeveloperJet privacy policy', 'Privacy Policy · DeveloperJet', null],
    '/refund' => ['DeveloperJet refund policy', 'Refund Policy · DeveloperJet', null],

    // Documentation: the product page sells, the article answers "how do I…", so the two never compete.
    '/docs' => ['DeveloperJet documentation', 'Documentation and Setup Guides · DeveloperJet', 'Guides for your DeveloperJet account, checkout, billing and renewals, service access, custom domains, SSH security and every hosted product.'],
    '/docs/account-registration' => ['create a DeveloperJet account', 'How to Create an Account · DeveloperJet Docs', null],
    '/docs/ai-connectors-mcp' => ['connect Claude to an account with MCP', 'How to Connect Claude or ChatGPT by MCP · DeveloperJet Docs', null],
    '/docs/ai-all-access' => ['AI All-Access API key setup', 'AI All-Access API Key Setup · DeveloperJet Docs', null],
    '/docs/api-provider-configuration' => ['AI provider API key on a server', 'Add an AI Provider API Key to a Server · DeveloperJet Docs', null],
    '/docs/billing-and-renewals' => ['VPS billing and renewals', 'Billing and Renewals Explained · DeveloperJet Docs', null],
    '/docs/cart-and-checkout' => ['how to order a plan', 'Cart and Checkout: How to Order · DeveloperJet Docs', null],
    '/docs/claude-code' => ['run Claude Code on a VPS', 'How to Run Claude Code on a VPS · DeveloperJet Docs', null],
    '/docs/common-errors' => ['VPS troubleshooting', 'Common Errors and Troubleshooting · DeveloperJet Docs', null],
    '/docs/custom-domain-setup' => ['connect a custom domain with HTTPS', 'Connect a Custom Domain with HTTPS · DeveloperJet Docs', null],
    '/docs/customer-dashboard' => ['customer dashboard guide', 'Customer Dashboard Guide · DeveloperJet Docs', null],
    '/docs/docker-vps' => ['get started with a Docker VPS', 'Get Started with Your Docker VPS · DeveloperJet Docs', null],
    '/docs/email-verification' => ['email verification code', 'Email Verification Code Help · DeveloperJet Docs', null],
    '/docs/getting-started' => ['getting started with DeveloperJet', 'Getting Started: First Order to Access · DeveloperJet Docs', null],
    '/docs/hermes-cli' => ['how to use Hermes CLI', 'How to Use Hermes CLI over SSH · DeveloperJet Docs', null],
    '/docs/hermes-workspace' => ['how to use Hermes Workspace', 'How to Use Hermes Workspace · DeveloperJet Docs', null],
    '/docs/how-orders-are-delivered' => ['order delivery steps', 'How Orders Are Delivered · DeveloperJet Docs', null],
    '/docs/invoices-and-wallet' => ['invoices and wallet help', 'Invoices and Wallet Help · DeveloperJet Docs', null],
    '/docs/login-and-password-reset' => ['login and password reset', 'Login and Password Reset · DeveloperJet Docs', null],
    '/docs/managed-vs-unmanaged' => ['who manages a self-hosted server', 'Self-Hosted Servers: Who Does What · DeveloperJet Docs', null],
    '/docs/n8n' => ['how to use self-hosted n8n', 'How to Use Self-Hosted n8n · DeveloperJet Docs', null],
    '/docs/nodejs-hosting' => ['deploy a Node.js app with PM2', 'Deploy a Node.js App on Your VPS · DeveloperJet Docs', null],
    '/docs/openclaw' => ['how to use OpenClaw', 'How to Use OpenClaw on Your VPS · DeveloperJet Docs', null],
    '/docs/payment-methods' => ['payment methods', 'Payment Methods and Confirmation · DeveloperJet Docs', null],
    '/docs/plan-selection' => ['how to choose a VPS plan', 'How to Choose the Right Plan · DeveloperJet Docs', null],
    '/docs/service-access' => ['find your server login', 'Service Access: Find Your Server Login · DeveloperJet Docs', null],
    '/docs/ssh-and-security' => ['SSH keys and server security', 'SSH Keys and Server Security · DeveloperJet Docs', null],
    '/docs/support-tickets' => ['open a support ticket', 'How to Open a Support Ticket · DeveloperJet Docs', null],
];
