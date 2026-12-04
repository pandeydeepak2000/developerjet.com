<?php

return [
    /*
     | Live provisioning is OFF. The only available worker is the dry-run simulator, which records the
     | planned steps but installs nothing and never marks a service active. The live worker needs verified
     | VPS access, host-key pinning, an approved SSH transport and owner approval (see docs/02_PROJECT_STATUS.md).
     */
    'live_enabled' => env('PROVISIONING_LIVE_ENABLED', false),
    'worker' => env('PROVISIONING_WORKER', 'dry_run'),
    // How a live install runs: 'after_response' (in the web process after the page is sent; no queue worker or cron
    // needed) or 'queue' (a queue:work process must be running).
    'dispatch' => env('PROVISIONING_DISPATCH', 'after_response'),
    'ssh_connect_timeout' => (int) env('PROVISIONING_SSH_CONNECT_TIMEOUT', 15),
    'ssh_command_timeout' => (int) env('PROVISIONING_SSH_COMMAND_TIMEOUT', 1800),

    // Allowed AI providers for the optional customer-supplied key (key itself is encrypted, write-only).
    'ai_providers' => [
        'openai' => 'OpenAI',
        'anthropic' => 'Anthropic',
        'google' => 'Google Gemini',
        'openrouter' => 'OpenRouter',
    ],

    /*
    | Shown to the customer after delivery: how to add their own AI key on the server. Only commands from the official
    | docs (checked 2026-11-25): Hermes Agent (hermes-agent.nousresearch.com), OpenClaw (docs.openclaw.ai),
    | Claude Code (code.claude.com), n8n (keys are added as Credentials in the n8n editor).
    */
    'key_help' => [
        'hermes_cli' => [
            'intro' => 'Connect over SSH, then save your OpenRouter key (or run "hermes model" to pick another provider):',
            'commands' => ['hermes config set OPENROUTER_API_KEY your-key-here', 'hermes model', 'hermes'],
        ],
        // OpenClaw runs as the "openclaw" user (docs.openclaw.ai/cli/models: paste-api-key reads the key from the prompt).
        'openclaw' => [
            'intro' => 'Connect over SSH as root, switch to the OpenClaw user, paste your OpenRouter key when asked, then go back to root and restart OpenClaw:',
            'commands' => ['sudo -iu openclaw', 'openclaw models auth paste-api-key --provider openrouter', 'openclaw models status', 'exit', 'systemctl restart openclaw-gateway'],
        ],
        'hermes_workspace' => [
            'intro' => 'Connect over SSH, add your key as one line in the Workspace settings file (for example OPENROUTER_API_KEY=your-key-here), then restart it:',
            'commands' => ['cd /opt/developerjet/hermes-workspace && nano .env', 'docker compose up -d'],
        ],
        'claude_code' => [
            'intro' => 'Connect over SSH, then sign in with your Claude account or use your Anthropic API key:',
            'commands' => ['claude auth login', 'export ANTHROPIC_API_KEY=your-key-here', 'claude'],
        ],
        // Node.js has no AI key: the box is a deploy guide. "sections" render as numbered steps; {ip} = server IP.
        'nodejs' => [
            'title' => 'Deploy your Node.js app',
            'intro' => 'Node.js 22, npm, PM2 and Caddy (automatic HTTPS) are installed. Your app lives in /var/www/app and PM2 keeps it running as "app" on port 3000 — only reachable inside the server; Caddy publishes it on your domain. A small starter app is running there now. Connect over SSH as root (Login & SSH tab), then:',
            'sections' => [
                ['title' => 'Put your app on the server', 'text' => 'This replaces the starter app in /var/www/app. For a private repository use a GitHub deploy key or access token.', 'commands' => [
                    'pm2 delete app; rm -rf /var/www/app && git clone https://github.com/you/your-app.git /var/www/app',
                    'cd /var/www/app && npm ci && npm run build --if-present',
                    'PORT=3000 pm2 start npm --name app -- start && pm2 save',
                ]],
                ['title' => 'Open it on your domain with HTTPS', 'text' => 'Point your domain\'s DNS A record to {ip}, then run this with your domain in place of app.example.com. Caddy gets a free HTTPS certificate by itself.', 'commands' => [
                    "printf 'app.example.com {\n\treverse_proxy 127.0.0.1:3000\n}\n' > /etc/caddy/Caddyfile && systemctl reload caddy",
                ]],
                ['title' => 'Everyday commands', 'text' => 'Logs, restart, and update after you push new code:', 'commands' => [
                    'pm2 logs app',
                    'pm2 restart app',
                    'cd /var/www/app && git pull && npm ci && npm run build --if-present && pm2 restart app',
                ]],
            ],
            'note' => 'Your app must listen on the port in process.env.PORT (3000). "Restart" in the Manage tab restarts your PM2 apps too.',
            'commands' => [],
        ],
        'n8n' => [
            'intro' => 'Open your n8n address, create the owner account, then add AI keys under Credentials (for example "OpenAI" or "OpenRouter").',
            'commands' => [],
        ],
        'bundle' => [
            'intro' => 'Connect over SSH. Hermes CLI: save your key with the first command. Hermes Workspace: add the key as one line (for example OPENROUTER_API_KEY=your-key-here) in its settings file and restart. n8n: add keys under Credentials in the n8n editor.',
            'commands' => ['hermes config set OPENROUTER_API_KEY your-key-here', 'cd /opt/developerjet/bundle && nano .env', 'docker compose up -d'],
        ],
    ],

    // Engineering safeguards (editable defaults, not product promises).
    'min_free_disk_gb' => (int) env('PROVISIONING_MIN_FREE_DISK_GB', 10),
    'supported_os' => ['ubuntu' => ['22.04', '24.04'], 'debian' => ['12']],
    'supported_arch' => ['x86_64'],

    /*
     | Recipe step catalogue. `command` is a FIXED template: null means "not owner-approved yet" and a live run stops
     | safely at that step. Only read-only preflight probes are defined. `{domain}` is the sole placeholder and is
     | filled only from a DNS-verified, regex-validated domain (never from free text) and shell-escaped.
     */
    'step_catalog' => [
        'check_ssh' => ['label' => 'Verify connectivity and SSH host identity', 'command' => 'echo ok'],
        'check_os' => ['label' => 'Check operating system support', 'command' => 'cat /etc/os-release'],
        'check_arch' => ['label' => 'Check CPU architecture', 'command' => 'uname -m'],
        'check_resources' => ['label' => 'Check available disk', 'command' => 'df -Pk /'],
        'security_baseline' => ['label' => 'Security baseline (keep SSH reachable, report firewall)', 'command' => '@common/security'],
        'install_dependencies' => ['label' => 'Install required dependencies', 'command' => '@common/dependencies'],
        'install_docker' => ['label' => 'Install Docker Engine and Compose', 'command' => '@common/docker'],
        'open_web_ports' => ['label' => 'Open web ports 80/443 in the firewall', 'command' => '@common/web_ports'],
        'install_nodejs' => ['label' => 'Install Node.js 22 LTS, PM2, Git and Caddy', 'command' => '@nodejs/install'],
        'install_hermes_cli' => ['label' => 'Install Hermes CLI (official installer, can take 10–20 minutes)', 'command' => '@hermes_cli/install'],
        'install_hermes_runtime_once' => ['label' => 'Install the shared Hermes runtime', 'command' => null],
        'install_hermes_workspace' => ['label' => 'Install Hermes Workspace', 'command' => null],
        'install_n8n' => ['label' => 'Install n8n (Docker) with automatic HTTPS', 'command' => '@n8n/install', 'needs_domain' => true],
        'install_openclaw' => ['label' => 'Install OpenClaw (official installer)', 'command' => null],
        'install_bundle' => ['label' => 'Install n8n + Hermes Workspace (Docker) with automatic HTTPS', 'command' => null, 'needs_domain' => true],
        'install_claude_code' => ['label' => 'Install Claude Code CLI (official installer)', 'command' => '@claude_code/install'],
        'create_isolated_user' => ['label' => 'Create an isolated service user', 'command' => null],
        'configure_persistence' => ['label' => 'Configure persistent storage', 'command' => null],
        'configure_backup' => ['label' => 'Configure backups', 'command' => null],
        'configure_network_isolation' => ['label' => 'Isolate application networks', 'command' => null],
        'configure_auth' => ['label' => 'Configure authentication', 'command' => null],
        'configure_gateway_auth' => ['label' => 'Configure secure gateway authentication', 'command' => null],
        'configure_domain' => ['label' => 'Configure verified domain', 'command' => null, 'needs_domain' => true],
        'configure_https' => ['label' => 'Issue HTTPS certificate', 'command' => null, 'needs_domain' => true],
        'configure_monitoring' => ['label' => 'Configure health monitoring', 'command' => null],
        'health_check' => ['label' => 'Run application health check', 'command' => null],
        'record_state' => ['label' => 'Record final deployment state', 'command' => '@common/record'],
    ],

    /*
     | Versioned installation recipes. `gated` blocks deploy until the owner lifts it. `access_model` is what the
     | customer receives. Steps reference the catalogue above; RecipeRegistry validates this on every load.
     */
    /*
     | One-click server actions over the same SSH channel (admin order page + customer panel). A recipe's `actions`
     | supply the app-specific scripts; an action with no script is simply not offered for that product.
     | `customer` = also offered in the customer's panel.
     */
    'server_actions' => [
        'reboot' => ['label' => 'Reboot server', 'command' => '@common/reboot', 'customer' => true],
        'restart_app' => ['label' => 'Restart app', 'command' => null, 'customer' => true],
        'reset_login' => ['label' => 'Reset app login (forgot password)', 'command' => null, 'customer' => true],
        'stop_app' => ['label' => 'Stop app', 'command' => null, 'customer' => false],
        'start_app' => ['label' => 'Start app', 'command' => null, 'customer' => false],
        'wipe_app' => ['label' => 'Delete app and all its data', 'command' => null, 'customer' => false],
        'approve_device' => ['label' => 'Approve my browser (OpenClaw pairing)', 'command' => null, 'customer' => true],
    ],

    /*
     | Installers written from the official docs but not yet run on a real test VPS. Deploy (and its button) stays
     | blocked until the owner runs one test install and ticks the setting under Admin → Settings → Provisioning & gating.
     */
    'gates' => [
        'openclaw_spec' => ['setting' => 'openclaw.spec_approved', 'name' => 'OpenClaw'],
        'workspace_spec' => ['setting' => 'hermes_workspace.spec_approved', 'name' => 'Hermes Workspace / AI Complete Bundle'],
    ],

    'recipes' => [
        // v2.0.0 tested on Ubuntu 24.04 (2026-11-25): Hermes Agent v0.23.4 via the official non-interactive installer.
        'hermes_cli' => ['version' => '2.0.0', 'label' => 'Hermes CLI', 'needs_domain' => false, 'access_model' => 'unmanaged',
            'steps' => ['check_ssh', 'check_os', 'check_arch', 'check_resources', 'security_baseline', 'install_dependencies', 'install_hermes_cli', 'health_check', 'record_state'],
            'commands' => ['health_check' => '@hermes_cli/health'],
            'actions' => ['wipe_app' => '@hermes_cli/wipe']],
        // v2.0.0 (2026-12-04, written from the hermes-workspace docker-compose.yml; gated until a test VPS run): Hermes
        // Agent + Hermes Workspace containers behind Caddy, Workspace password generated on the server.
        'hermes_workspace' => ['version' => '2.0.0', 'label' => 'Hermes Workspace', 'needs_domain' => true, 'gated' => 'workspace_spec', 'access_model' => 'unmanaged',
            'steps' => ['check_ssh', 'check_os', 'check_arch', 'check_resources', 'security_baseline', 'install_dependencies', 'install_docker', 'open_web_ports', 'install_hermes_workspace', 'health_check', 'record_state'],
            'commands' => ['install_hermes_workspace' => '@hermes_workspace/install', 'health_check' => '@hermes_workspace/health'],
            'actions' => ['restart_app' => '@hermes_workspace/restart', 'reset_login' => '@hermes_workspace/reset_login', 'stop_app' => '@hermes_workspace/stop', 'start_app' => '@hermes_workspace/start', 'wipe_app' => '@hermes_workspace/wipe'],
            'app_secret' => ['script' => '@hermes_workspace/secret', 'label' => 'Hermes Workspace password', 'button' => 'Show password']],
        // v2.0.0 tested end-to-end on Ubuntu 24.04 (2026-11-25): Docker + n8n + Caddy (Let's Encrypt), data in a Docker volume.
        'n8n' => ['version' => '2.0.0', 'label' => 'n8n', 'needs_domain' => true, 'access_model' => 'unmanaged',
            'steps' => ['check_ssh', 'check_os', 'check_arch', 'check_resources', 'security_baseline', 'install_dependencies', 'install_docker', 'open_web_ports', 'install_n8n', 'health_check', 'record_state'],
            'commands' => ['health_check' => '@n8n/health'],
            'actions' => ['restart_app' => '@n8n/restart', 'reset_login' => '@n8n/reset_login', 'stop_app' => '@n8n/stop', 'start_app' => '@n8n/start', 'wipe_app' => '@n8n/wipe']],
        // v2.0.0 (2026-12-04; gated until a test VPS run): Hermes CLI on the server + one Docker stack with n8n on the
        // main address and Hermes Workspace on a second address (`second_domain`), both behind one Caddy container.
        'bundle' => ['version' => '2.0.0', 'label' => 'AI Complete Bundle', 'needs_domain' => true, 'gated' => 'workspace_spec', 'access_model' => 'unmanaged',
            'second_domain' => ['key' => 'workspace_domain', 'label' => 'Hermes Workspace address', 'main_label' => 'n8n address', 'example' => 'ws-client1.developerjet.com'],
            'steps' => ['check_ssh', 'check_os', 'check_arch', 'check_resources', 'security_baseline', 'install_dependencies', 'install_docker', 'open_web_ports', 'install_hermes_cli', 'install_bundle', 'health_check', 'record_state'],
            'commands' => ['install_bundle' => '@bundle/install', 'health_check' => '@bundle/health'],
            'actions' => ['restart_app' => '@bundle/restart', 'reset_login' => '@bundle/reset_login', 'stop_app' => '@bundle/stop', 'start_app' => '@bundle/start', 'wipe_app' => '@bundle/wipe'],
            'app_secret' => ['script' => '@bundle/secret', 'label' => 'Hermes Workspace password', 'button' => 'Show password']],
        // v1.0.0 (2026-12-04, written from docs.openclaw.ai; gated until a test VPS run): official installer, Gateway as
        // the unprivileged "openclaw" user (systemd), loopback + token login, Caddy HTTPS in front of the Control UI.
        'openclaw' => ['version' => '1.0.0', 'label' => 'OpenClaw', 'needs_domain' => true, 'gated' => 'openclaw_spec', 'access_model' => 'unmanaged',
            'steps' => ['check_ssh', 'check_os', 'check_arch', 'check_resources', 'security_baseline', 'install_dependencies', 'create_isolated_user', 'install_openclaw', 'configure_gateway_auth', 'open_web_ports', 'configure_https', 'health_check', 'record_state'],
            'commands' => ['create_isolated_user' => '@openclaw/user', 'install_openclaw' => '@openclaw/install', 'configure_gateway_auth' => '@openclaw/gateway', 'configure_https' => '@openclaw/https', 'health_check' => '@openclaw/health'],
            'actions' => ['restart_app' => '@openclaw/restart', 'reset_login' => '@openclaw/reset_login', 'stop_app' => '@openclaw/stop', 'start_app' => '@openclaw/start', 'wipe_app' => '@openclaw/wipe', 'approve_device' => '@openclaw/approve_device'],
            'app_secret' => ['script' => '@openclaw/secret', 'label' => 'OpenClaw login token', 'button' => 'Show login token']],
        // The customer supplies an eligible Claude subscription/API credential. Access is never resold implicitly.
        // v1.0.0 tested on Ubuntu 24.04 (2026-11-25): Claude Code 2.1.332 via Anthropic's official installer.
        'claude_code' => ['version' => '1.0.0', 'label' => 'Claude Code', 'needs_domain' => false, 'access_model' => 'unmanaged', 'customer_credentials' => 'claude',
            'steps' => ['check_ssh', 'check_os', 'check_arch', 'check_resources', 'security_baseline', 'install_dependencies', 'install_claude_code', 'health_check', 'record_state'],
            'commands' => ['health_check' => '@claude_code/health'],
            'actions' => ['wipe_app' => '@claude_code/wipe']],
        // Self-hosted developer VPS: Docker Engine + Compose only. A management UI is out of scope until one is approved.
        // v1.0.0 tested in a clean Ubuntu 24.04 container (2026-11-27): Node.js v22.23.5, npm 10.9.9, PM2 7.1.2, Caddy v2.11.9.
        'nodejs' => ['version' => '1.0.0', 'label' => 'Node.js Hosting', 'needs_domain' => false, 'access_model' => 'unmanaged',
            'steps' => ['check_ssh', 'check_os', 'check_arch', 'check_resources', 'security_baseline', 'install_dependencies', 'open_web_ports', 'install_nodejs', 'health_check', 'record_state'],
            'commands' => ['health_check' => '@nodejs/health'],
            'actions' => ['restart_app' => '@nodejs/restart', 'stop_app' => '@nodejs/stop', 'start_app' => '@nodejs/start', 'wipe_app' => '@nodejs/wipe']],
        'docker_vps' => ['version' => '1.0.0', 'label' => 'Docker Engine and Compose', 'needs_domain' => false, 'access_model' => 'unmanaged',
            'steps' => ['check_ssh', 'check_os', 'check_arch', 'check_resources', 'security_baseline', 'install_dependencies', 'install_docker', 'health_check', 'record_state'],
            'commands' => ['health_check' => '@docker/health']],
    ],
];
