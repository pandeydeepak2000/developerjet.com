# DeveloperJet action: forgotten logins. n8n: official "user-management:reset" (create the owner account again;
# workflows and credentials are kept). Hermes Workspace: a new password (shown only in the DeveloperJet panel).
set -e
cd /opt/developerjet/bundle
docker exec -u node developerjet-n8n n8n user-management:reset 2>&1 | tail -1
(umask 077; openssl rand -hex 24 > /etc/developerjet/bundle/workspace-password)
sed -i "s/^HERMES_PASSWORD=.*/HERMES_PASSWORD=$(cat /etc/developerjet/bundle/workspace-password)/" .env
docker compose up -d --force-recreate hermes-workspace >/dev/null 2>&1
docker compose restart n8n >/dev/null 2>&1
echo "Done. n8n: open its address and create the owner account again. Workspace: press \"Show password\" in your panel."
