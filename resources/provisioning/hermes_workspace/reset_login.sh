# DeveloperJet action: forgotten Hermes Workspace password — a new one is generated and shown only in the DeveloperJet
# panel ("Show password"). Files and agent data are kept.
set -e
cd /opt/developerjet/hermes-workspace
(umask 077; openssl rand -hex 24 > /etc/developerjet/hermes_workspace/workspace-password)
sed -i "s/^HERMES_PASSWORD=.*/HERMES_PASSWORD=$(cat /etc/developerjet/hermes_workspace/workspace-password)/" .env
docker compose up -d --force-recreate hermes-workspace >/dev/null 2>&1
echo "Done. Press \"Show password\" in your DeveloperJet panel to see the new Workspace password."
