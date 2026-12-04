# DeveloperJet action: reinstall fresh, step 1 — delete the bundle apps completely (n8n workflows, Hermes Workspace
# files and agent data, certificates, generated passwords). Hermes CLI and its data (~/.hermes) are removed too.
# Only touches what DeveloperJet installed.
set -e
if [ -d /opt/developerjet/bundle ]; then
  cd /opt/developerjet/bundle
  docker compose down -v --remove-orphans
  cd /
  rm -rf /opt/developerjet/bundle
fi
rm -rf /etc/developerjet/bundle
systemctl stop hermes-gateway >/dev/null 2>&1 || true
rm -rf "$HOME/.hermes"
rm -f "$HOME/.local/bin/hermes" "$HOME/.local/bin/hermes-acp" "$HOME/.local/bin/hermes-agent"
echo "The bundle and all its data were deleted."
