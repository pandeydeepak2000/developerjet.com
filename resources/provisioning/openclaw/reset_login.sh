# DeveloperJet action: new OpenClaw login token (forgot / leaked token). The old token stops working; the new one is
# shown only in the DeveloperJet panel ("Show login token") and is never printed here.
set -eo pipefail
TOKEN_FILE=/etc/developerjet/openclaw/gateway-token
[ -d /etc/developerjet/openclaw ] || { echo "OpenClaw is not installed by DeveloperJet on this server."; exit 5; }
NEW=$(openssl rand -hex 32)
runuser -u openclaw -- env HOME=/home/openclaw PATH=/usr/local/bin:/usr/bin:/bin openclaw config set gateway.auth.token "$NEW" 2>&1 | sed "s/$NEW/[token hidden]/g"
(umask 077; printf '%s\n' "$NEW" > "$TOKEN_FILE")
systemctl restart openclaw-gateway.service
echo "New OpenClaw login token created. Press \"Show login token\" in your DeveloperJet panel to see it."
