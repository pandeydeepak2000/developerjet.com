# DeveloperJet action: stop OpenClaw (suspend). Data and settings are kept; "Start app" brings it back.
set -e
systemctl stop openclaw-gateway.service
systemctl disable openclaw-gateway.service >/dev/null 2>&1 || true
echo "OpenClaw is stopped."
