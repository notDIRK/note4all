#!/bin/bash
# Browser checks of 0.5 stage C (tests/online/check-write-browser.js): new notes and notebooks, moving (drag and the
# "Move" dialog), tags, attachments (dialog, paste into the editor, the photo-data switch, map service, unlink), the
# trash, "Recently edited", the home screen "#new" and the share target. Against a running test container with the app
# deployed. Own test user (random password, never printed), synthetic data only (tests/online/gen-write.py), removed
# at the end. MOCK=1 answers the stage C write routes in the browser by the contract (before the server has them);
# without MOCK the real server writes and the check reads the files.
# Changes the app config of the whole instance for a moment (edit_enabled) and restores it; takes the lock
# /tmp/note4all-config-test.lock in the container (as check-online.sh).
# Usage: CONTAINER=nc-v35 NC=http://127.0.0.1:8185 PW=<playwright-core> CHROME=<chrome> [MOCK=1] [SHOTS=<dir>] tests/online/check-write-browser.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}; : "${PW:?PW missing}" "${CHROME:?CHROME missing}"
P=${WRITE_PREFIX:-n4a-wr}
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
NC=$NC CONTAINER=$C DATA=$DATA MANIFEST=$tmp/manifest.json OUT=${SHOTS:-$tmp/shots} MOCK=${MOCK:-} node tests/online/check-write-browser.js
