# DeveloperJet recipe: Hermes Workspace — wait until the Workspace answers over HTTPS (Caddy fetches the certificate on
# first start; the Workspace starts after the Hermes Agent container reports healthy).
W={domain}
echo "Waiting for https://$W (HTTPS certificate + first start, up to 5 minutes)..."
for i in $(seq 1 60); do
  ws=$(curl -sL -o /dev/null -w '%{http_code}' --max-time 8 "https://$W/" || true)
  if [ "$ws" = "200" ]; then
    echo "OK: Hermes Workspace is live on https://$W (valid HTTPS certificate)."
    exit 0
  fi
  [ $((i % 6)) -eq 0 ] && echo "still waiting... (Workspace ${ws:-none})"
  sleep 5
done
echo "Hermes Workspace did not answer on https://$W in time."
echo "Check: does the DNS A record of $W point to this server, and are ports 80/443 open at the provider?"
cd /opt/developerjet/hermes-workspace 2>/dev/null && docker compose ps --format '{{.Name}}  {{.Status}}' && docker compose logs --tail 10 caddy hermes-workspace 2>&1 | tail -20
exit 4
