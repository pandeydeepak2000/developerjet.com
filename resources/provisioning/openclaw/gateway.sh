# DeveloperJet recipe: OpenClaw Gateway — token auth, loopback only (Caddy publishes it over HTTPS), run as the
# openclaw user by a systemd system unit (docs.openclaw.ai/gateway: a system unit needs User=, root is unsupported).
# The login token is generated here, kept in /etc/developerjet/openclaw/gateway-token (root only, read by the
# DeveloperJet panel on request) and NEVER printed: every output line passes through hide(). Safe to run again.
set -eo pipefail
D={domain}
U=openclaw
H=/home/openclaw
PORT=18789
TOKEN_FILE=/etc/developerjet/openclaw/gateway-token

mkdir -p /etc/developerjet/openclaw
chmod 700 /etc/developerjet/openclaw
if [ ! -s "$TOKEN_FILE" ]; then
  (umask 077; openssl rand -hex 32 > "$TOKEN_FILE")
  echo "Created a new OpenClaw login token (hidden; the customer sees it in the DeveloperJet panel)."
fi
TOKEN=$(tr -dc 'a-f0-9' < "$TOKEN_FILE")
[ ${#TOKEN} -ge 32 ] || { echo "The saved login token is invalid; delete $TOKEN_FILE and Deploy again."; exit 6; }

hide() { sed -u "s/$TOKEN/[token hidden]/g"; }
oc() { runuser -u "$U" -- env HOME="$H" PATH=/usr/local/bin:/usr/bin:/bin openclaw "$@" 2>&1 | hide; return "${PIPESTATUS[0]}"; }

# First run only: OpenClaw's own non-interactive setup (workspace + config), without an AI key — the customer adds
# their key later. If this OpenClaw version does not accept these flags we continue: the settings below are applied
# either way with "openclaw config set" (docs.openclaw.ai/cli/config).
if [ ! -f "$H/.openclaw/.developerjet-setup" ]; then
  echo "Running OpenClaw first-time setup (no AI key yet)..."
  if oc onboard --non-interactive --accept-risk --mode local --auth-choice skip \
      --gateway-auth token --gateway-token "$TOKEN" --gateway-bind loopback --gateway-port "$PORT" \
      --no-install-daemon --skip-channels --skip-skills --skip-health; then
    echo "First-time setup done."
  else
    echo "Note: this OpenClaw version did not accept the unattended setup flags; applying the settings directly."
  fi
fi

echo "Applying gateway settings (loopback, token login, HTTPS address https://$D)..."
oc config set gateway.mode local
oc config set gateway.bind loopback
oc config set gateway.port "$PORT" --strict-json
oc config set gateway.auth.mode token
oc config set gateway.auth.token "$TOKEN"
oc config set gateway.trustedProxies '["127.0.0.1","::1"]' --strict-json
oc config set gateway.publicOrigin "https://$D"
runuser -u "$U" -- mkdir -p "$H/.openclaw"
runuser -u "$U" -- touch "$H/.openclaw/.developerjet-setup"

BIN=$(readlink -f "$(command -v openclaw)")
cat > /etc/systemd/system/openclaw-gateway.service <<EOF
# Managed by DeveloperJet (OpenClaw recipe)
[Unit]
Description=OpenClaw Gateway
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=$U
Group=$U
WorkingDirectory=$H
Environment=HOME=$H
Environment=PATH=/usr/local/bin:/usr/bin:/bin
ExecStart=$BIN gateway --port $PORT
Restart=always
RestartSec=5
RestartPreventExitStatus=78

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable openclaw-gateway.service >/dev/null 2>&1
systemctl restart openclaw-gateway.service

echo "Waiting for the OpenClaw Gateway on 127.0.0.1:$PORT..."
for i in $(seq 1 45); do
  if curl -fs -o /dev/null --max-time 3 "http://127.0.0.1:$PORT/healthz" 2>/dev/null; then
    echo "OK: the OpenClaw Gateway is running (systemd service openclaw-gateway, user $U)."
    exit 0
  fi
  sleep 2
done
echo "The OpenClaw Gateway did not start. Last service log lines:"
journalctl -u openclaw-gateway.service -n 20 --no-pager 2>&1 | hide
exit 4
