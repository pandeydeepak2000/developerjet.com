# DeveloperJet action: reinstall fresh, step 1 — delete Hermes Workspace completely (Workspace files, agent data,
# certificates, generated password). Only touches what DeveloperJet installed.
set -e
if [ -d /opt/developerjet/hermes-workspace ]; then
  cd /opt/developerjet/hermes-workspace
  docker compose down -v --remove-orphans
  cd /
  rm -rf /opt/developerjet/hermes-workspace
fi
rm -rf /etc/developerjet/hermes_workspace
echo "Hermes Workspace and all its data were deleted."
