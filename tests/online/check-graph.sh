#!/bin/bash
# HTTP checks of the network view (0.6 B36, tests/online/check-graph.py): a throwaway user with a synthetic sync
# folder (gen-graph.py), hidden notebook and note set as user settings; removed afterwards.
# Usage: CONTAINER=<c> NC=http://127.0.0.1:<port> tests/online/check-graph.sh
set -euo pipefail
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}
NC=${NC:?NC missing}
U=n4a-graph-$$
T=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
cleanup() { occ user:delete "$U" >/dev/null 2>&1 || true; rm -rf "$T"; }
trap cleanup EXIT
PW="$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9')Aa1"
docker exec -u www-data -e OC_PASS="$PW" "$C" php occ user:add --password-from-env "$U" >/dev/null
printf 'NC_USER=%s\nNC_PASS=%s\n' "$U" "$PW" > "$T/nc.env"
chmod 600 "$T/nc.env"
python3 tests/online/gen-graph.py "$T/Joplin" "$T/m.json"
DATA=$(occ config:system:get datadirectory)
occ files:scan "$U" >/dev/null 2>&1 || true # the first run may only create the home
docker exec "$C" mkdir -p "$DATA/$U/files"
docker cp -q "$T/Joplin" "$C:$DATA/$U/files/"
docker exec "$C" chown -R www-data:www-data "$DATA/$U"
occ files:scan "$U" >/dev/null 2>&1
H=$(python3 -c 'import json,sys; m=json.load(open(sys.argv[1])); print(json.dumps([m["H"]]), json.dumps([m["hidn"]]))' "$T/m.json")
occ user:setting "$U" note4all online_hidden "${H%% *}" >/dev/null
occ user:setting "$U" note4all online_hidden_notes "${H#* }" >/dev/null
python3 tests/online/check-graph.py "$NC" "$T/nc.env" "$T/m.json"
