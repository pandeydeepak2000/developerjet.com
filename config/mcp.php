<?php

/*
 | MCP (Model Context Protocol) server: lets a customer connect Claude or ChatGPT to their own DeveloperJet account.
 | Transport: Streamable HTTP (stateless JSON responses). Every connection belongs to exactly one customer and only
 | ever sees that customer's data. Tokens are stored as SHA-256 hashes and shown once.
 */
return [
    'server_name' => 'developerjet',
    'server_title' => 'DeveloperJet',
    'server_version' => '1.0.0',

    // Newest first: the first entry is offered when a client asks for a version we do not know.
    'protocol_versions' => ['2025-06-18', '2025-03-26', '2024-11-05'],

    'default_rate_limit' => (int) env('MCP_DEFAULT_RATE_LIMIT', 60),   // requests per minute per connection
    'max_rate_limit' => 600,
    'write_limit_per_hour' => 10,                                      // create_ticket / reply_ticket per connection
    'failed_auth_per_minute' => 20,                                    // wrong tokens per IP before 429
    'max_connections_per_customer' => (int) env('MCP_MAX_CONNECTIONS_PER_CUSTOMER', 5),
    'max_body_kb' => 256,
    'log_retention_days' => (int) env('MCP_LOG_RETENTION_DAYS', 90),

    // Browser Origins allowed to call the endpoint (requests without an Origin header — server-to-server, as Claude
    // and ChatGPT send them — are allowed). The site's own APP_URL is always allowed.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'MCP_ALLOWED_ORIGINS', 'https://claude.ai,https://chatgpt.com,https://chat.openai.com'
    ))))),

    // What a connection may do. "write" scopes are never granted by default.
    'scopes' => [
        'account.read' => ['label' => 'Account summary', 'description' => 'Name, counts of services, open tickets and unpaid invoices.', 'write' => false],
        'services.read' => ['label' => 'Services', 'description' => 'Your services, their status, product and web address (never passwords or keys).', 'write' => false],
        'billing.read' => ['label' => 'Billing', 'description' => 'Orders, invoices and wallet balance.', 'write' => false],
        'tickets.read' => ['label' => 'Support tickets (read)', 'description' => 'Your tickets and the public replies.', 'write' => false],
        'tickets.write' => ['label' => 'Support tickets (open & reply)', 'description' => 'Let the AI open new tickets and reply to your tickets.', 'write' => true],
        'docs.read' => ['label' => 'Documentation', 'description' => 'Search the public DeveloperJet documentation.', 'write' => false],
    ],

    'default_scopes' => ['account.read', 'services.read', 'billing.read', 'tickets.read', 'docs.read'],
];
