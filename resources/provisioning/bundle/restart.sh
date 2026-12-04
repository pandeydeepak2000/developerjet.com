# DeveloperJet action: restart the bundle apps (n8n, Hermes Agent, Hermes Workspace, HTTPS proxy). Data is kept.
set -e
cd /opt/developerjet/bundle
docker compose up -d
docker compose restart
docker compose ps --format '{{.Name}}  {{.Status}}'
