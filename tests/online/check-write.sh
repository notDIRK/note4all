#!/bin/bash
# HTTP checks of the write types of 0.5 stage C (tests/online/check-write.py): create, move, tags, attachments, trash,
# against a running test container. Users (synthetic data only):
#   1 sync target from the Joplin CLI 3.7.4 fixtures (+ .resource/, info.json version 3 without E2EE)
#   2 the same with end-to-end encryption on (every write refused)
#   3 a sync target of its own (cannot reach user 1's items)
# Changes the app config of the whole instance for a moment (edit_enabled) and restores it; takes the lock
# /tmp/note4all-config-test.lock in the container (as check-edit.sh).
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 [JOPLIN=<Joplin terminal app main.js>] tests/online/check-write.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}
P=${WRITE_PREFIX:-n4a-wr}
tmp=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
LOCK=/tmp/note4all-config-test.lock; locked=
cleanup() {
	if [[ -n $locked ]]; then
		for i in 1 2 3; do occ user:delete "$P$i" >/dev/null 2>&1; done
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
for i in 1 2 3; do
	mkdir -p "$tmp/u$i"
	cp -r "$FX/plain" "$tmp/u$i/Joplin"
	mkdir -p "$tmp/u$i/Joplin/.resource" "$tmp/u$i/Joplin/locks"
	printf '{"version":3,"e2ee":{"value":false,"updatedTime":0},"activeMasterKeyId":{"value":"","updatedTime":0},"masterKeys":[]}' > "$tmp/u$i/Joplin/info.json"
done
printf '{"version":3,"e2ee":{"value":true,"updatedTime":1},"activeMasterKeyId":{"value":"","updatedTime":0},"masterKeys":[]}' > "$tmp/u2/Joplin/info.json"
for i in 1 2 3; do
	u=$P$i
	occ user:delete "$u" >/dev/null 2>&1   # leftovers of an interrupted run
	secret="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
	docker exec -u www-data -e OC_PASS="$secret" "$C" php occ user:add --password-from-env "$u" >/dev/null || { echo "FAIL setup: user $u" >&2; exit 1; }
	export "USER_$i=$u" "PASS_$i=$secret"
	docker exec "$C" mkdir -p "$DATA/$u/files"
	docker cp -q "$tmp/u$i/Joplin" "$C:$DATA/$u/files/"
	docker exec "$C" chown -R www-data:www-data "$DATA/$u"
	occ files:scan "$u" >/dev/null 2>&1; occ files:scan "$u" >/dev/null 2>&1   # the first run may only create the home
done
NC=$NC CONTAINER=$C DATA=$DATA JOPLIN=${JOPLIN:-} python3 tests/online/check-write.py
