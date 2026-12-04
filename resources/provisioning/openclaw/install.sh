# DeveloperJet recipe: OpenClaw via the official installer (docs.openclaw.ai/install/installer), non-interactive:
# --no-prompt --no-onboard. Run as root so the CLI lands in the global npm prefix (/usr/bin) where the openclaw user
# can run it; the installer adds Node 24 LTS (NodeSource) if needed. Already installed = skipped.
set -eo pipefail
export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a
if command -v openclaw >/dev/null 2>&1 && openclaw --version >/dev/null 2>&1; then
  echo "OpenClaw is already installed: $(openclaw --version 2>&1 | head -1)"
else
  echo "Installing OpenClaw with the official installer (takes a few minutes)..."
  curl -fsSL --proto '=https' --tlsv1.2 https://openclaw.ai/install.sh -o /tmp/openclaw-install.sh
  bash /tmp/openclaw-install.sh --no-prompt --no-onboard 2>&1
  rm -f /tmp/openclaw-install.sh
  hash -r
fi

BIN=$(command -v openclaw || true)
if [ -z "$BIN" ]; then
  for c in /usr/local/bin/openclaw /usr/bin/openclaw /root/.npm-global/bin/openclaw; do [ -x "$c" ] && BIN=$c && break; done
fi
if [ -z "$BIN" ]; then
  echo "The installer finished but the openclaw command was not found."
  exit 5
fi
REAL=$(readlink -f "$BIN")
case "$REAL" in
  /root/*)
    echo "OpenClaw was installed under /root ($REAL), which the openclaw service user cannot read."
    echo "Make npm's global prefix /usr or /usr/local (npm config get prefix) and Deploy again."
    exit 5 ;;
esac
[ "$BIN" = /usr/local/bin/openclaw ] || ln -sf "$REAL" /usr/local/bin/openclaw
echo "Node.js $(node -v 2>/dev/null || echo '?'), OpenClaw $(openclaw --version 2>&1 | head -1)"
if ! runuser -u openclaw -- env HOME=/home/openclaw PATH=/usr/local/bin:/usr/bin:/bin openclaw --version >/dev/null 2>&1; then
  echo "The openclaw user cannot run the OpenClaw command ($REAL)."
  exit 5
fi
echo "The openclaw service user can run OpenClaw."
