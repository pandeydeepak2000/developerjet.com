# DeveloperJet panel: print the Hermes Workspace password for the signed-in customer ("Show password" button). The
# output is returned to the browser only; it is never logged or audited.
set -e
f=/etc/developerjet/hermes_workspace/workspace-password
[ -s "$f" ] || { echo "NO_TOKEN"; exit 5; }
printf 'TOKEN=%s\n' "$(tr -dc 'a-f0-9' < "$f")"
