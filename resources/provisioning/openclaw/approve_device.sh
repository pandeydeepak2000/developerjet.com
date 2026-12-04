# DeveloperJet action: approve browsers waiting for pairing (docs.openclaw.ai/cli/devices). A browser only gets a
# pairing request after it has entered the correct login token, so this approves the customer's own browser.
set -eo pipefail
oc() { runuser -u openclaw -- env HOME=/home/openclaw PATH=/usr/local/bin:/usr/bin:/bin openclaw "$@"; }
JSON=$(oc devices list --json 2>/dev/null) || { echo "Could not read the pairing list. Is OpenClaw running?"; exit 4; }
IDS=$(printf '%s' "$JSON" | node -e '
let s="";process.stdin.on("data",d=>s+=d).on("end",()=>{let out=new Set();
const walk=(v,pending)=>{if(Array.isArray(v)){v.forEach(x=>walk(x,pending));return}
 if(v&&typeof v==="object"){const st=String(v.status||v.state||"").toLowerCase();
  const id=v.requestId||(pending?v.id:null);
  if(id&&/^[A-Za-z0-9._:-]{1,128}$/.test(String(id))&&(pending||st==="pending"))out.add(String(id));
  for(const [k,x] of Object.entries(v))walk(x,pending||/pending|requests/i.test(k));}};
try{walk(JSON.parse(s),false)}catch(e){process.exit(2)}console.log([...out].join("\n"))})') || { echo "Could not read the pairing list from OpenClaw."; exit 4; }
if [ -z "$IDS" ]; then
  echo "No browser is waiting for approval. Open your OpenClaw address, enter the login token, then press this again."
  exit 0
fi
n=0
for id in $IDS; do
  if oc devices approve "$id" >/dev/null 2>&1; then n=$((n+1)); fi
done
echo "Approved $n browser(s). Reload the OpenClaw page."
[ "$n" -gt 0 ] || exit 4
