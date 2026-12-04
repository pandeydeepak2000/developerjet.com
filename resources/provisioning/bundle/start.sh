# DeveloperJet action: start the bundle apps again (unsuspend).
set -e
cd /opt/developerjet/bundle
docker compose up -d
docker compose ps --format '{{.Name}}  {{.Status}}'
