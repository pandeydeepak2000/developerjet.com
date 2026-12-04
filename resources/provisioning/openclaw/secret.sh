# DeveloperJet panel: print the OpenClaw login token for the signed-in customer ("Show login token" button), whose
# output is returned to the browser only; it is never logged or audited.
set -e
f=/etc/developerjet/openclaw/gateway-token
[ -s "$f" ] || { echo "NO_TOKEN"; exit 5; }
printf 'TOKEN=%s\n' "$(tr -dc 'a-f0-9' < "$f")"
