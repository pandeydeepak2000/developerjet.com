# DeveloperJet action: stop the bundle apps (suspend). Data is kept; "Start app" brings them back.
set -e
cd /opt/developerjet/bundle
docker compose stop
echo "n8n and Hermes Workspace are stopped."
