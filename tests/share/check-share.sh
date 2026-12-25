#!/bin/bash
# HTTP checks of "share by link" (0.3, tests/share/check-share.py) against a running test container with the app
# deployed. Creates two test users of its own (random passwords, never printed) and a group, gives user 1 the
# synthetic sync folder of gen-share.py, switches sharing on for the group; removes all of it at the end. The test
# containers are shared: takes the config lock /tmp/note4all-config-test.lock in the container (as the other checks
# that change the app's config) and refuses to start while another check holds it.
# Also the owner's API (check-share-api.py) and, with PW and CHROME set, the browser checks (check-share-browser.js:
# owner; check-share-public.js: recipient and XSS corpus; screenshots to SHOTS).
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 [NOTES=http://notes.n4a.test:8183] tests/share/check-share.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}
NOTES=${NOTES:-http://notes.n4a.test:${NC##*:}}
P=n4a-sh; G=n4a-share
tmp=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
LOCK=/tmp/note4all-config-test.lock; locked=
H=/tmp/n4a-share-helper-$$.php
cleanup() {
	if [[ -n $locked ]]; then
		for i in 1 2 adm; do occ user:delete "$P$i" >/dev/null 2>&1; done
		occ group:delete "$G" >/dev/null 2>&1
		for k in share_enabled share_groups share_password_required share_max_days share_max_per_user share_tags share_folders notes_origin test_insecure; do
			occ config:app:delete note4all "$k" >/dev/null 2>&1
		done
		# Nextcloud's own sharing options a check may have changed (check-share-core.py): back to their earlier value.
		for k in ${CORE_KEYS:-}; do
			if [[ -f $tmp/core-$k ]]; then occ config:app:set core "$k" --value="$(cat "$tmp/core-$k")" >/dev/null
			else occ config:app:delete core "$k" >/dev/null 2>&1; fi
		done
		[[ -n ${OLD_NOTES:-} ]] && occ config:app:set note4all notes_origin --value="$OLD_NOTES" >/dev/null
		[[ -n ${OLD_INSECURE:-} ]] && occ config:app:set note4all test_insecure --value="$OLD_INSECURE" >/dev/null
		occ security:bruteforce:reset "$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$C")" >/dev/null 2>&1
		docker exec "$C" rm -f "$H"
		docker exec "$C" rmdir "$LOCK" 2>/dev/null
	fi
	rm -rf "$tmp"
}
trap cleanup EXIT
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
CORE_KEYS="shareapi_allow_links shareapi_enabled shareapi_enforce_links_password shareapi_enforce_links_password_excluded_groups shareapi_default_expire_date shareapi_enforce_expire_date shareapi_expire_after_n_days"
for k in $CORE_KEYS; do v=$(occ config:app:get core "$k" 2>/dev/null) && printf '%s' "$v" > "$tmp/core-$k"; done
OLD_NOTES=$(occ config:app:get note4all notes_origin 2>/dev/null)
OLD_INSECURE=$(occ config:app:get note4all test_insecure 2>/dev/null)
DATA=$(occ config:system:get datadirectory)
python3 tests/share/gen-share.py "$tmp/u1/Joplin"
python3 tests/share/gen-attack.py "$tmp/u2/Joplin" >/dev/null   # user 2: the XSS corpus as notes (browser check)
occ group:add "$G" >/dev/null 2>&1
for i in 1 2; do
	u=$P$i
	occ user:delete "$u" >/dev/null 2>&1   # leftovers of an interrupted run
	pw="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
	docker exec -u www-data -e OC_PASS="$pw" "$C" php occ user:add --password-from-env --display-name "Anna Beispiel $i" "$u" >/dev/null \
		|| { echo "FAIL setup: user $u" >&2; exit 1; }
	export "USER_$i=$u" "PASS_$i=$pw"
	docker exec "$C" mkdir -p "$DATA/$u/files"
	for d in "$tmp/u$i"/*/; do [[ -d $d ]] && docker cp -q "${d%/}" "$C:$DATA/$u/files/"; done
	docker exec "$C" chown -R www-data:www-data "$DATA/$u"
	occ files:scan "$u" >/dev/null 2>&1; occ files:scan "$u" >/dev/null 2>&1
done
# An admin account of its own (check-share-admin.py: the admin settings page).
occ user:delete "${P}adm" >/dev/null 2>&1
ADMIN_PW="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
docker exec -u www-data -e OC_PASS="$ADMIN_PW" "$C" php occ user:add --password-from-env --group=admin "${P}adm" >/dev/null \
	|| { echo "FAIL setup: admin account" >&2; exit 1; }
export ADMIN_USER="${P}adm" ADMIN_PW
occ group:adduser "$G" "$USER_1" >/dev/null
occ group:adduser "$G" "$USER_2" >/dev/null
docker cp -q tests/share/helper.php "$C:$H"
docker exec "$C" chown www-data "$H"
occ config:app:set note4all share_enabled --value=yes >/dev/null
occ config:app:set note4all share_groups --value="[\"$G\"]" >/dev/null
occ config:app:set note4all share_password_required --value=no >/dev/null
export ATTACK=$tmp/u2/attack-manifest.json CONTAINER=$C NC NOTES HELPER=$H GROUP=$G GW="$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$C")"
# SHARE_ONLY="check-share.py check-share-admin.py": only these checks of tests/share (while working on them).
if [[ -n ${SHARE_ONLY:-} ]]; then
	rc=0
	for t in $SHARE_ONLY; do
		case $t in *.py) python3 "tests/share/$t" ;; *.js) node "tests/share/$t" ;; *) false ;; esac || rc=1
	done
	exit $rc
fi
# The stricter rules (parallel wrong passwords, no token in the log, admin settings made stricter later) and the
# owner's API (stage 2) first: check-share.py ends by deleting user 1.
python3 tests/share/check-share-strict.py; rc=$?
python3 tests/share/check-share-api.py || rc=1
python3 tests/share/check-share-purge.py || rc=1
python3 tests/share/check-share-admin.py || rc=1
python3 tests/share/check-share-core.py || rc=1
python3 tests/share/check-share-geo.py || rc=1
# Browser checks (optional: PW = playwright-core folder, CHROME = Chromium binary): the owner's dialog, marks and
# overview (user 1), the recipient's pages on desktop and phone, the XSS corpus through a link of user 2.
# Screenshots (test data only) to SHOTS.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then
	mkdir -p "$tmp/shots"
	export SHOTS=${SHOTS:-$tmp/shots}
	node tests/share/check-share-browser.js || rc=1
	node tests/share/check-share-public.js || rc=1
	node tests/share/check-share-admin.js || rc=1
	sleep 61   # the recipient check opened about 45 public pages: let the rate limit's minute (120 per address) pass
fi
python3 tests/share/check-share.py || rc=1
exit $rc
