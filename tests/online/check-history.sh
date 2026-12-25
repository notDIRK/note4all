#!/bin/bash
# HTTP checks of 0.5 stage B (tests/online/check-history.py): version history (B1: list, read, whole version, restore,
# restore as a note of its own) and links between notes (B2: "Linked from" below a note, link: search, the filter
# "without links", a large note's links past its first 80 KB, a shared link shows only links from inside the share).
# Own test users (random passwords, never printed), synthetic data only, removed at the end:
#   1 sync target with the check's notes (versions made through WebDAV, as a Joplin client does)
#   2 another user with a sync target of its own (never sees user 1's versions)
# Changes the app config of the whole instance for a moment (edit_enabled, share_*) and restores it; takes the lock
# /tmp/note4all-config-test.lock in the container (as check-online.sh). Needs Nextcloud's app files_versions.
# Usage: CONTAINER=nc-v35 NC=http://127.0.0.1:8185 [PW=<playwright-core> CHROME=<chrome> SHOTS=<dir>] tests/online/check-history.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}
P=${HISTORY_PREFIX:-n4a-hi}; G=n4a-hi-share
tmp=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
LOCK=/tmp/note4all-config-test.lock; locked=
H=/tmp/n4a-history-helper-$$.php
cleanup() {
	if [[ -n $locked ]]; then
		for i in 1 2; do occ user:delete "$P$i" >/dev/null 2>&1; done
		occ group:delete "$G" >/dev/null 2>&1
		for k in edit_enabled share_enabled share_groups share_password_required; do occ config:app:delete note4all "$k" >/dev/null 2>&1; done
		docker exec "$C" rm -f "$H"
		docker exec "$C" rmdir "$LOCK" 2>/dev/null
	fi
	rm -rf "$tmp"
}
trap cleanup EXIT
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
occ app:list --enabled 2>/dev/null | grep -q 'files_versions:' || { echo "FAIL setup: files_versions is not enabled in $C" >&2; exit 1; }
DATA=$(occ config:system:get datadirectory)
FX=tests/online/fixtures/joplin-cli-3.7.4
mkdir -p "$tmp/u1" "$tmp/u2"
python3 tests/online/check-history.py --gen "$tmp/u1/Joplin" "$tmp/manifest.json" || exit 1
cp "$FX"/e2ee/*.md "$tmp/u1/Joplin/"                      # an encrypted note in a target without E2EE
cp -r "$FX/plain" "$tmp/u2/Joplin"
occ group:add "$G" >/dev/null 2>&1
for i in 1 2; do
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
occ group:adduser "$G" "${P}1" >/dev/null
docker cp -q tests/share/helper.php "$C:$H"
docker exec "$C" chown www-data "$H"
occ config:app:set note4all share_enabled --value=yes >/dev/null
occ config:app:set note4all share_groups --value="[\"$G\"]" >/dev/null
occ config:app:set note4all share_password_required --value=no >/dev/null
NC=$NC CONTAINER=$C DATA=$DATA MANIFEST=$tmp/manifest.json HELPER=$H GW="$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$C")" \
	python3 tests/online/check-history.py; rc=$?
# Browser checks (optional: PW = playwright-core folder, CHROME = Chromium binary), after the HTTP checks (versions).
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then
	mkdir -p "$tmp/shots"
	NC=$NC CONTAINER=$C DATA=$DATA MANIFEST=$tmp/manifest.json OUT=${SHOTS:-$tmp/shots} node tests/online/check-history-browser.js || rc=1
fi
exit $rc
