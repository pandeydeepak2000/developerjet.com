# DeveloperJet action: start OpenClaw again after a stop (unsuspend).
set -e
systemctl enable openclaw-gateway.service >/dev/null 2>&1 || true
systemctl start openclaw-gateway.service
for i in $(seq 1 30); do
  curl -fsS -o /dev/null --max-time 3 http://127.0.0.1:18789/healthz && { echo "OpenClaw is running."; exit 0; }
  sleep 2
done
echo "OpenClaw was started but is not answering yet."
exit 4
