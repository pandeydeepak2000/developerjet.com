# DeveloperJet recipe: AI Complete Bundle — wait until n8n and Hermes Workspace both answer over HTTPS (Caddy fetches
# two certificates on first start), and check the Hermes CLI on the server.
D={domain}
W={workspace_domain}
echo "Waiting for https://$D and https://$W (HTTPS certificates + first start, up to 6 minutes)..."
for i in $(seq 1 72); do
  ready=$(curl -s -o /dev/null -w '%{http_code}' --max-time 8 "https://$D/healthz/readiness" || true)
  ws=$(curl -sL -o /dev/null -w '%{http_code}' --max-time 8 "https://$W/" || true)
  if [ "$ready" = "200" ] && [ "$ws" = "200" ]; then
    echo "OK: n8n is live on https://$D and Hermes Workspace on https://$W (valid HTTPS certificates)."
    export PATH="$HOME/.local/bin:$PATH"
    if command -v hermes >/dev/null 2>&1; then echo "Hermes CLI: $(hermes --version 2>&1 | head -1)"; fi
    exit 0
  fi
  [ $((i % 6)) -eq 0 ] && echo "still waiting... (n8n ${ready:-none}, Workspace ${ws:-none})"
  sleep 5
done
echo "The bundle did not answer in time (n8n ${ready:-none}, Workspace ${ws:-none})."
echo "Check: do the DNS A records of $D and $W point to this server, and are ports 80/443 open at the provider?"
cd /opt/developerjet/bundle 2>/dev/null && docker compose ps --format '{{.Name}}  {{.Status}}' && docker compose logs --tail 10 caddy hermes-workspace 2>&1 | tail -20
exit 4
