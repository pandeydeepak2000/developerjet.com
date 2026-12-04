# DeveloperJet action: restart Hermes Workspace (agent, Workspace, HTTPS proxy). Data is kept.
set -e
cd /opt/developerjet/hermes-workspace
docker compose up -d
docker compose restart
docker compose ps --format '{{.Name}}  {{.Status}}'
