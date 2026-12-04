# DeveloperJet action: restart the OpenClaw Gateway (settings, paired browsers and data are kept).
set -e
systemctl restart openclaw-gateway.service
for i in $(seq 1 30); do
  curl -fsS -o /dev/null --max-time 3 http://127.0.0.1:18789/healthz && { echo "OpenClaw restarted and is running."; exit 0; }
  sleep 2
done
echo "OpenClaw was restarted but is not answering yet."
systemctl is-active openclaw-gateway.service || true
exit 4
