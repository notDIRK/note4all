#!/bin/bash
# HTTP checks of "edit a note in the online view" (0.4, tests/online/check-edit.py) against a running test container
# with the app deployed. Own test users (random passwords, never printed), synthetic data only, removed at the end:
#   1 sync target (Joplin CLI fixtures + check-edit.py --gen notes, info.json version 3, an encrypted note),
#     shares the folder Geteilt-Joplin read only with user 3
#   2 sync target with end-to-end encryption on (info.json e2ee true)
#   3 online view folder = the read-only share of user 1
#   4 Nextcloud admin (admin page: the switch "allow editing", D-c76)
#   5 gets user 1's sync folder Joplin shared writable (two users saving the same note at once)
# Changes the app config of the whole instance for a moment (edit_enabled, notes address) and restores it; takes the
# lock /tmp/note4all-config-test.lock in the container (as check-online.sh).
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 [PW=<playwright-core> CHROME=<chrome> SHOTS=<dir>] tests/online/check-edit.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}
P=${EDIT_PREFIX:-n4a-ed}
tmp=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
LOCK=/tmp/note4all-config-test.lock; locked=
cleanup() {
	if [[ -n $locked ]]; then
		for i in 1 2 3 4 5; do occ user:delete "$P$i" >/dev/null 2>&1; done
		occ config:app:delete note4all edit_enabled >/dev/null 2>&1; occ config:app:delete note4all test_features >/dev/null 2>&1
		docker exec "$C" rmdir "$LOCK" 2>/dev/null
	fi
	rm -rf "$tmp"
}
trap cleanup EXIT
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
DATA=$(occ config:system:get datadirectory)
FX=tests/online/fixtures/joplin-cli-3.7.4
mkdir -p "$tmp/u1" "$tmp/u2" "$tmp/u3" "$tmp/u4" "$tmp/u5"
cp -r "$FX/plain" "$tmp/u1/Joplin"
cp "$FX"/e2ee/*.md "$tmp/u1/Joplin/"                      # an encrypted note in a target without E2EE
python3 tests/online/check-edit.py --gen "$tmp/u1/Joplin" "$tmp/manifest.json" || exit 1
cp -r "$FX/plain" "$tmp/u1/Geteilt-Joplin"
printf '{"version":3,"e2ee":{"value":false,"updatedTime":0}}' > "$tmp/u1/Geteilt-Joplin/info.json"
cp -r "$FX/plain" "$tmp/u2/Joplin"
printf '{"version":3,"e2ee":{"value":true,"updatedTime":1}}' > "$tmp/u2/Joplin/info.json"
for i in 1 2 3 4 5; do
	u=$P$i
	occ user:delete "$u" >/dev/null 2>&1   # leftovers of an interrupted run
	pw="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
	docker exec -u www-data -e OC_PASS="$pw" "$C" php occ user:add --password-from-env "$u" >/dev/null || { echo "FAIL setup: user $u" >&2; exit 1; }
	export "USER_$i=$u" "PASS_$i=$pw"
	docker exec "$C" mkdir -p "$DATA/$u/files"
	for d in "$tmp/u$i"/*/; do [[ -d $d ]] && docker cp -q "${d%/}" "$C:$DATA/$u/files/"; done
	docker exec "$C" chown -R www-data:www-data "$DATA/$u"
	occ files:scan "$u" >/dev/null 2>&1; occ files:scan "$u" >/dev/null 2>&1   # the first run may only create the home
done
occ group:adduser admin "${P}4" >/dev/null || { echo "FAIL setup: admin user" >&2; exit 1; }
if [[ -n ${EDIT_BROWSER_ONLY:-} ]]; then rc=0; else
	NC=$NC CONTAINER=$C DATA=$DATA MANIFEST=$tmp/manifest.json FX=$FX python3 tests/online/check-edit.py; rc=$?
fi
# Browser checks of the edit UI, the formatted editor and the home screen web app (optional: PW = playwright-core folder, CHROME = Chromium).
# EDIT_BROWSER_ONLY=editor / edit: only the formatted editor's / the edit UI's browser check after the setup (development).
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then
	mkdir -p "$tmp/shots"
	[[ ${EDIT_BROWSER_ONLY:-} == editor ]] || NC=$NC CONTAINER=$C DATA=$DATA MANIFEST=$tmp/manifest.json OUT=${SHOTS:-$tmp/shots} node tests/online/check-edit-browser.js || rc=1
	# the formatted editor (0.5, W)
	[[ ${EDIT_BROWSER_ONLY:-} == edit ]] || NC=$NC CONTAINER=$C DATA=$DATA MANIFEST=$tmp/manifest.json OUT=${SHOTS:-$tmp/shots} node tests/online/check-editor-browser.js || rc=1
fi
exit $rc
