# DeveloperJet action: reinstall fresh, step 1 — delete OpenClaw completely (service, the openclaw user with ALL its
# data, settings and paired browsers, the login token and the HTTPS site). Only touches what DeveloperJet installed.
set -e
if systemctl list-unit-files openclaw-gateway.service >/dev/null 2>&1; then
  systemctl disable --now openclaw-gateway.service >/dev/null 2>&1 || true
fi
rm -f /etc/systemd/system/openclaw-gateway.service
systemctl daemon-reload
if id openclaw >/dev/null 2>&1; then
  pkill -u openclaw >/dev/null 2>&1 || true
  sleep 1
  userdel -r openclaw >/dev/null 2>&1 || { userdel openclaw >/dev/null 2>&1 || true; rm -rf /home/openclaw; }
fi
rm -rf /etc/developerjet/openclaw
command -v npm >/dev/null 2>&1 && npm rm -g openclaw >/dev/null 2>&1 || true
rm -f /usr/local/bin/openclaw
if [ -f /etc/caddy/Caddyfile ] && grep -q 'Managed by DeveloperJet (OpenClaw recipe)' /etc/caddy/Caddyfile; then
  systemctl stop caddy >/dev/null 2>&1 || true
  rm -f /etc/caddy/Caddyfile
fi
echo "OpenClaw and all its data were deleted."
