# DeveloperJet recipe: OpenClaw — Caddy (official apt repository) publishes the Control UI and its WebSocket on
# https://{domain} with an automatic Let's Encrypt certificate. The Gateway itself stays on 127.0.0.1:18789.
# Caddy replaces any client-sent X-Forwarded-For with the real client address (OpenClaw requires the proxy to
# overwrite, not append). Safe to run again.
set -eo pipefail
export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a
D={domain}

# This VPS belongs to this order only, so a Docker app that an earlier DeveloperJet install left under
# /opt/developerjet/ (e.g. n8n from a previous test order) is stopped to free ports 80/443. Its data volumes are
# kept. Anything else on these ports is never touched: the step stops and says what holds the port.
if command -v docker >/dev/null 2>&1; then
  for p in 80 443; do
    for dir in $(docker ps --filter "publish=$p" --format '{{.Label "com.docker.compose.project.working_dir"}}' 2>/dev/null | sort -u); do
      case "$dir" in
        /opt/developerjet/*)
          echo "Port $p is used by a DeveloperJet app left from an earlier install ($dir). Stopping it — its data is kept."
          (cd "$dir" && docker compose down 2>&1 | tail -4) || true
          ;;
      esac
    done
  done
  sleep 2
fi

for p in 80 443; do
  if ss -ltnpH "( sport = :$p )" | grep -q . && ! ss -ltnpH "( sport = :$p )" | grep -q '"caddy"'; then
    echo "Port $p is already used by another program on this server:"
    ss -ltnpH "( sport = :$p )" | head -3
    if command -v docker >/dev/null 2>&1 && ss -ltnpH "( sport = :$p )" | grep -q docker-proxy; then
      echo "It is a Docker container:"
      docker ps --filter "publish=$p" --format '  {{.Names}}  ({{.Image}}, project {{.Label "com.docker.compose.project.working_dir"}})' 2>/dev/null
      for dir in $(docker ps --filter "publish=$p" --format '{{.Label "com.docker.compose.project.working_dir"}}' 2>/dev/null | sort -u); do
        [ -n "$dir" ] && echo "To stop it (its data is kept): cd $dir && docker compose down"
      done
    fi
    echo "Nothing was changed. Stop that program over SSH (or reinstall the OS for a clean VPS), then press Deploy again."
    exit 3
  fi
done

if ! command -v caddy >/dev/null 2>&1; then
  echo "Installing Caddy (official apt repository)..."
  apt-get -o DPkg::Lock::Timeout=300 install -y -qq debian-keyring debian-archive-keyring apt-transport-https gnupg >/dev/null
  curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' | gpg --batch --yes --dearmor -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
  curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' > /etc/apt/sources.list.d/caddy-stable.list
  apt-get -o DPkg::Lock::Timeout=300 update -qq
  apt-get -o DPkg::Lock::Timeout=300 install -y -qq caddy >/dev/null
fi
echo "$(caddy version 2>/dev/null | cut -d' ' -f1 | sed 's/^/Caddy /')"

if [ -f /etc/caddy/Caddyfile ] && ! grep -q 'Managed by DeveloperJet' /etc/caddy/Caddyfile; then
  cp /etc/caddy/Caddyfile "/etc/caddy/Caddyfile.before-developerjet"
fi
cat > /etc/caddy/Caddyfile <<EOF
# Managed by DeveloperJet (OpenClaw recipe)
$D {
    encode gzip
    reverse_proxy 127.0.0.1:18789
}
EOF
caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile >/dev/null 2>&1 || { caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile 2>&1 | tail -5; exit 1; }
systemctl enable caddy >/dev/null 2>&1
systemctl reload caddy 2>/dev/null || systemctl restart caddy
echo "Caddy serves https://$D -> OpenClaw Gateway (127.0.0.1:18789)."
