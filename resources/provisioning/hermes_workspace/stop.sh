# DeveloperJet action: stop Hermes Workspace (suspend). Data is kept; "Start app" brings them back.
set -e
cd /opt/developerjet/hermes-workspace
docker compose stop
echo "Hermes Workspace is stopped."
