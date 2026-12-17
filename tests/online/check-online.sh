#!/bin/bash
# HTTP checks of the online view (tests/online/check-online.py) against a running test container with the app deployed.
# Creates three test users of its own (random passwords, never printed) with synthetic sync folders: user 1 the
# generated target of gen-sync.py, user 2 and 3 the Joplin CLI fixtures (plain, end-to-end encrypted); removes them at
# the end. The test containers are shared: the check changes the app's config of the whole instance for a moment
# (step limit of the index, notes address) and restores it; it takes the lock /tmp/note4all-config-test.lock in the
# container (as tests/check-delegation.sh) and refuses to start while another check holds it.
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 [ONLINE_NOTES=400] [ONLINE_BIG_MB=50] [ONLINE_PREFIX=n4a-on] \
#        tests/online/check-online.sh
# ONLINE_NOTES=17000 ONLINE_BIG_MB=1100 gives the large collection of the measurements (about 21 300 files, > 1 GB).
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}
P=${ONLINE_PREFIX:-n4a-on}
tmp=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
LOCK=/tmp/note4all-config-test.lock; locked=
cleanup() {
	if [[ -n $locked ]]; then
		for i in 1 2 3; do occ user:delete "$P$i" >/dev/null 2>&1; done
		occ config:app:delete note4all online_index_step >/dev/null 2>&1
		docker exec "$C" rmdir "$LOCK" 2>/dev/null
	fi
	rm -rf "$tmp"
}
trap cleanup EXIT
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
DATA=$(occ config:system:get datadirectory)
python3 tests/online/gen-sync.py "$tmp/u1/Joplin" "${ONLINE_NOTES:-400}" "${ONLINE_BIG_MB:-50}" >/dev/null
mkdir -p "$tmp/u2" "$tmp/u3"
cp -r tests/online/fixtures/joplin-cli-3.7.4/plain "$tmp/u2/Joplin"
cp -r tests/online/fixtures/joplin-cli-3.7.4/plain "$tmp/u2/Freigabe-Joplin"   # shared with user 1
cp -r tests/online/fixtures/joplin-cli-3.7.4/marks "$tmp/u2/Marken-Joplin"     # notebook icons, Multitool data, tags, todos
cp -r tests/online/fixtures/joplin-cli-3.7.4/e2ee "$tmp/u3/Joplin"
python3 tests/online/gen-edge.py "$tmp/u3/Rand-Joplin"                          # loops, very large and deeply nested notes
for i in 1 2 3; do
	u=$P$i
	occ user:delete "$u" >/dev/null 2>&1   # leftovers of an interrupted run
	pw="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
	docker exec -u www-data -e OC_PASS="$pw" "$C" php occ user:add --password-from-env "$u" >/dev/null || { echo "FAIL setup: user $u" >&2; exit 1; }
	export "USER_$i=$u" "PASS_$i=$pw"
	docker exec "$C" mkdir -p "$DATA/$u/files"
	for d in "$tmp/u$i"/*/; do docker cp -q "${d%/}" "$C:$DATA/$u/files/"; done
	docker exec "$C" chown -R www-data:www-data "$DATA/$u"
	occ files:scan "$u" >/dev/null 2>&1; occ files:scan "$u" >/dev/null 2>&1   # the first run may only create the home
done
NC=$NC CONTAINER=$C DATA=$DATA MANIFEST=$tmp/u1/manifest.json EDGE=$tmp/u3/edge-manifest.json python3 tests/online/check-online.py; rc=$?
# Browser checks (optional: PW = playwright-core folder, CHROME = Chromium binary), with user 1 and a fresh index
# built in small steps, so that the page shows the progress first.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then
	docker exec "$C" sh -c "rm -f $DATA/appdata_*/note4all/online/$(printf %s "$USER_1" | sha256sum | cut -c1-64).idx"
	occ files:scan-app-data note4all >/dev/null 2>&1
	occ config:app:set note4all online_index_step --value=300 >/dev/null; sleep 5
	mkdir -p "$tmp/shots"
	NC=$NC NC_USER=$USER_1 NC_PASS=$PASS_1 MANIFEST=$tmp/u1/manifest.json OUT=${SHOTS:-$tmp/shots} PROGRESS=1 \
		node tests/online/check-online-browser.js || rc=1
fi
exit $rc
