#!/bin/bash
# Browser checks of the notDIRK style and the help popovers (0.5, stage E1; tests/online/check-style-browser.js):
# colours, fonts and logo as approved in light and dark mode, contrast of what is shown, nothing loaded from elsewhere,
# the (i) buttons (keyboard, screen reader attributes, Escape, phone), the guide link in the user's language; with
# SHOTS=<dir> screenshots of the main states (light and dark, desktop and phone 390 px). Against a running test
# container with the app deployed. Own test user (random password, never printed), synthetic data only
# (tests/online/gen-style.py), removed at the end.
# Changes the app config of the whole instance for a moment (edit_enabled) and restores it; takes the lock
# /tmp/note4all-config-test.lock in the container (as check-online.sh).
# Usage: CONTAINER=nc-v34 NC=http://127.0.0.1:8184 PW=<playwright-core> CHROME=<chrome> [SHOTS=<dir>] tests/online/check-style-browser.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}; : "${PW:?PW missing}" "${CHROME:?CHROME missing}"
P=${STYLE_PREFIX:-n4a-st}
tmp=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
LOCK=/tmp/note4all-config-test.lock; locked=
cleanup() {
	if [[ -n $locked ]]; then
		occ user:delete "${P}1" >/dev/null 2>&1
		occ config:app:delete note4all edit_enabled >/dev/null 2>&1
		occ config:app:delete note4all test_features >/dev/null 2>&1
		for k in share_enabled share_groups; do
			if [[ -f $tmp/old-$k ]]; then occ config:app:set note4all "$k" --value="$(cat "$tmp/old-$k")" >/dev/null; else occ config:app:delete note4all "$k" >/dev/null 2>&1; fi
		done
		occ group:delete "${P}g" >/dev/null 2>&1
		docker exec "$C" rmdir "$LOCK" 2>/dev/null
	fi
	rm -rf "$tmp"
}
trap cleanup EXIT
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
DATA=$(occ config:system:get datadirectory)
python3 tests/online/gen-style.py "$tmp/u1/Joplin" "$tmp/manifest.json" || exit 1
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
occ config:app:set note4all test_features --value=yes >/dev/null   # the export (test feature) has a help as well
occ user:setting "$u" note4all test_features on >/dev/null
occ user:setting "$u" core lang de >/dev/null
# the page of a shared link is part of the style: sharing on for a group of this user only (old values restored)
for k in share_enabled share_groups; do v=$(occ config:app:get note4all "$k" 2>/dev/null) && printf %s "$v" > "$tmp/old-$k"; done
occ group:add "${P}g" >/dev/null 2>&1; occ group:adduser "${P}g" "$u" >/dev/null
occ config:app:set note4all share_enabled --value=yes >/dev/null
occ config:app:set note4all share_groups --value="[\"${P}g\"]" >/dev/null
NC=$NC CONTAINER=$C DATA=$DATA MANIFEST=$tmp/manifest.json OUT=${SHOTS:-} node tests/online/check-style-browser.js
