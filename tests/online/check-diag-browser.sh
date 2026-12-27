#!/bin/bash
# Browser checks of B27 0.6 (tests/online/check-diag-browser.js): the diagnostics log ("Darstellung › Diagnose kopieren"):
# after opening, searching and editing notes with known titles, texts and ids, the copied text contains none of them and
# no search word, but the expected request paths and statuses; the log keeps at most 500 events; a script error is in
# it (without the title in its message). Against a running test container with the app deployed. Own test user (random
# password, never printed), synthetic data only (tests/online/gen-write.py), removed at the end.
# Changes the app config of the whole instance for a moment (edit_enabled) and restores it; takes the lock
# /tmp/note4all-config-test.lock in the container (as check-online.sh).
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 PW=<playwright-core> CHROME=<chrome> [SHOTS=<dir>] tests/online/check-diag-browser.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}; : "${PW:?PW missing}" "${CHROME:?CHROME missing}"
P=${DIAG_PREFIX:-n4a-dg}
tmp=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
LOCK=/tmp/note4all-config-test.lock; locked=
cleanup() {
	if [[ -n $locked ]]; then
		occ user:delete "${P}1" >/dev/null 2>&1
		occ config:app:delete note4all edit_enabled >/dev/null 2>&1
		docker exec "$C" rmdir "$LOCK" 2>/dev/null
	fi
	rm -rf "$tmp"
}
trap cleanup EXIT
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
DATA=$(occ config:system:get datadirectory)
python3 tests/online/gen-write.py "$tmp/u1/Joplin" "$tmp/manifest.json" || exit 1
u=${P}1
occ user:delete "$u" >/dev/null 2>&1   # leftovers of an interrupted run
pw="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
docker exec -u www-data -e OC_PASS="$pw" "$C" php occ user:add --password-from-env "$u" >/dev/null || { echo "FAIL setup: user $u" >&2; exit 1; }
export USER_1=$u
export PASS_1=$pw
docker exec "$C" mkdir -p "$DATA/$u/files"
docker cp -q "$tmp/u1/Joplin" "$C:$DATA/$u/files/"
docker exec "$C" chown -R www-data:www-data "$DATA/$u"
occ files:scan "$u" >/dev/null 2>&1; occ files:scan "$u" >/dev/null 2>&1   # the first run may only create the home
occ config:app:set note4all edit_enabled --value=yes >/dev/null
mkdir -p "$tmp/shots"
NC=$NC CONTAINER=$C DATA=$DATA MANIFEST=$tmp/manifest.json OUT=${SHOTS:-$tmp/shots} node tests/online/check-diag-browser.js
