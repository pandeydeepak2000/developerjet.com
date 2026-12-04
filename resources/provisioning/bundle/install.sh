# DeveloperJet recipe: AI Complete Bundle stack (Docker Compose) — n8n on {domain} and Hermes Workspace on
# {workspace_domain}, both behind one Caddy container with automatic HTTPS. Hermes Workspace is the community web UI
# (github.com/outsourc-e/hermes-workspace, MIT) with the official nousresearch/hermes-agent image, wired like its own
# docker-compose.yml: the agent API and dashboard stay on the private Docker network, the Workspace is published only
# through Caddy and is protected by a generated password (/etc/developerjet/bundle/workspace-password, root only,
# shown to the customer in the DeveloperJet panel, never printed here). Safe to run again: secrets and data are kept.
set -eo pipefail
D={domain}
W={workspace_domain}
APP=/opt/developerjet/bundle
SECRETS=/etc/developerjet/bundle

for p in 80 443; do
  if ss -ltnH "( sport = :$p )" | grep -q . && ! docker ps --format '{{.Names}}' | grep -qx 'developerjet-bundle-caddy'; then
    echo "Port $p is already used by another program on this server:"
    ss -ltnpH "( sport = :$p )" | head -3
    echo "Stop that program (or use a clean VPS) and press Deploy again."
    exit 3
  fi
done

mkdir -p "$APP" "$SECRETS"
chmod 700 "$SECRETS"
[ -s "$SECRETS/workspace-password" ] || (umask 077; openssl rand -hex 24 > "$SECRETS/workspace-password")
[ -s "$SECRETS/agent-api-key" ] || (umask 077; openssl rand -hex 32 > "$SECRETS/agent-api-key")
cd "$APP"

# .env: generated secrets + the customer's provider keys. Provider key lines the customer added are kept.
touch .env
chmod 600 .env
grep -v -E '^(HERMES_PASSWORD|API_SERVER_KEY|COOKIE_SECURE|TRUST_PROXY)=' .env > .env.tmp || true
{
  echo "HERMES_PASSWORD=$(cat "$SECRETS/workspace-password")"
  echo "API_SERVER_KEY=$(cat "$SECRETS/agent-api-key")"
  echo "COOKIE_SECURE=1"
  echo "TRUST_PROXY=1"
  grep -q '^# Add your AI provider key' .env.tmp || printf '%s\n' '# Add your AI provider key below (one line), then run: docker compose up -d' '# OPENROUTER_API_KEY=sk-or-v1-...' '# OPENAI_API_KEY=sk-...' '# ANTHROPIC_API_KEY=sk-ant-...'
  cat .env.tmp
} > .env.new
mv .env.new .env
rm -f .env.tmp
chmod 600 .env

cat > Caddyfile <<EOF
# Managed by DeveloperJet (AI Complete Bundle)
$D {
    reverse_proxy n8n:5678
}
$W {
    reverse_proxy hermes-workspace:3000
}
EOF

cat > compose.yaml <<EOF
# Managed by DeveloperJet (AI Complete Bundle)
name: developerjet-bundle
services:
  n8n:
    image: docker.n8n.io/n8nio/n8n:latest
    container_name: developerjet-n8n
    restart: always
    environment:
      - N8N_HOST=$D
      - N8N_PORT=5678
      - N8N_PROTOCOL=https
      - N8N_PROXY_HOPS=1
      - NODE_ENV=production
      - N8N_WEBHOOK_URL=https://$D/
      - GENERIC_TIMEZONE=Asia/Kolkata
      - TZ=Asia/Kolkata
      - N8N_ENFORCE_SETTINGS_FILE_PERMISSIONS=true
    volumes:
      - n8n_data:/home/node/.n8n
  hermes-agent:
    image: nousresearch/hermes-agent:latest
    container_name: developerjet-hermes-agent
    restart: unless-stopped
    command: ["gateway", "run"]
    env_file: [.env]
    environment:
      HERMES_UID: '10010'
      HERMES_DASHBOARD: '1'
      HERMES_DASHBOARD_HOST: 0.0.0.0
      HERMES_DASHBOARD_PORT: '9119'
      API_SERVER_HOST: 0.0.0.0
      API_SERVER_ENABLED: 'true'
    volumes:
      - hermes_agent_data:/opt/data
    healthcheck:
      test: ['CMD-SHELL', 'curl -fsS http://localhost:8642/health && curl -fsS http://localhost:9119/api/status || exit 1']
      interval: 10s
      timeout: 5s
      retries: 5
      start_period: 30s
  hermes-workspace:
    image: ghcr.io/outsourc-e/hermes-workspace:latest
    container_name: developerjet-hermes-workspace
    restart: unless-stopped
    depends_on:
      hermes-agent:
        condition: service_healthy
    env_file: [.env]
    environment:
      HERMES_HOME: /home/workspace/.hermes
      HERMES_WORKSPACE_DIR: /workspace
      HERMES_API_URL: http://hermes-agent:8642
      HERMES_DASHBOARD_URL: http://hermes-agent:9119
      HERMES_API_TOKEN: \${API_SERVER_KEY}
    volumes:
      - hermes_agent_data:/home/workspace/.hermes
      - hermes_workspace_files:/workspace
  caddy:
    image: caddy:2
    container_name: developerjet-bundle-caddy
    restart: always
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./Caddyfile:/etc/caddy/Caddyfile:ro
      - caddy_data:/data
      - caddy_config:/config
volumes:
  n8n_data:
  hermes_agent_data:
  hermes_workspace_files:
  caddy_data:
  caddy_config:
EOF

echo "Downloading n8n, Hermes Agent, Hermes Workspace and Caddy (first time takes a few minutes)..."
docker compose pull -q
docker compose up -d --remove-orphans
docker compose ps --format '{{.Name}}  {{.Status}}'
echo "Bundle files: $APP (n8n: https://$D, Hermes Workspace: https://$W)"
