# DeveloperJet recipe: OpenClaw — wait until the Control UI answers over HTTPS (Caddy fetches the certificate on first
# start). Passes only when the Gateway health endpoint AND the Control UI page both return 200 through the proxy.
D={domain}
if ! curl -fsS -o /dev/null --max-time 5 http://127.0.0.1:18789/healthz; then
  echo "The OpenClaw Gateway is not answering locally. Last service log lines:"
  TOKEN=$(tr -dc 'a-f0-9' < /etc/developerjet/openclaw/gateway-token 2>/dev/null)
  journalctl -u openclaw-gateway.service -n 15 --no-pager 2>&1 | sed "s/${TOKEN:-no-token}/[token hidden]/g"
  exit 4
fi
echo "Waiting for https://$D (HTTPS certificate, up to 5 minutes)..."
for i in $(seq 1 60); do
  health=$(curl -s -o /dev/null -w '%{http_code}' --max-time 8 "https://$D/healthz" || true)
  page=$(curl -s -o /dev/null -w '%{http_code}' --max-time 8 "https://$D/" || true)
  if [ "$health" = "200" ] && [ "$page" = "200" ]; then
    echo "OK: https://$D is live (valid HTTPS certificate, OpenClaw Control UI ready)."
    exit 0
  fi
  [ $((i % 6)) -eq 0 ] && echo "still waiting... (health ${health:-none}, Control UI ${page:-none})"
  sleep 5
done
echo "OpenClaw did not answer on https://$D in time (health ${health:-none}, Control UI ${page:-none})."
[ "$page" = "403" ] && echo "403 through the proxy usually means gateway.trustedProxies does not match Caddy's address."
echo "Check: does the DNS A record of $D point to this server, and are ports 80/443 open at the provider?"
journalctl -u caddy -n 10 --no-pager 2>&1 | tail -10
exit 4
