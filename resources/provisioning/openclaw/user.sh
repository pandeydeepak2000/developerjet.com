# DeveloperJet recipe: OpenClaw — dedicated service user. The OpenClaw docs say running the Gateway as root is
# "unsafe and unsupported", so it runs as the unprivileged user "openclaw" (no sudo rights). Safe to run again.
set -e
if id openclaw >/dev/null 2>&1; then
  echo "User openclaw already exists."
else
  useradd --create-home --shell /bin/bash openclaw
  echo "Created user openclaw (home /home/openclaw, no sudo rights)."
fi
chmod 750 /home/openclaw
mkdir -p /etc/developerjet/openclaw
chmod 700 /etc/developerjet/openclaw
