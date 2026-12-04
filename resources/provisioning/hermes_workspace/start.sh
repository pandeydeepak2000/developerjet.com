# DeveloperJet action: start Hermes Workspace again (unsuspend).
set -e
cd /opt/developerjet/hermes-workspace
docker compose up -d
docker compose ps --format '{{.Name}}  {{.Status}}'
