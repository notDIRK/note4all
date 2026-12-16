#!/bin/bash
# Install test of a release archive in a running Nextcloud test container (33, 34, 35), the way an admin installs
# an App Store release: unpack into custom_apps, enable, check the code signature, open the app.
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 [CA=<dry run>/throwaway.crt] release/install-test.sh <note4all-X.Y.Z.tar.gz> [--official]
#   --official  the archive is signed with the certificate Nextcloud issued (release build): occ
#               integrity:check-app must report no problem.
#   CA          dry run: the throwaway certificate (release/dry-run.sh leaves it in its work dir). It stands in for
#               Nextcloud's root.crt during the check only (put back afterwards), so the check must report no problem:
#               Nextcloud then hashes every file. Without CA and without --official the check can only show that the
#               certificate is rejected: Nextcloud stops there and does NOT look at the files (measured 2026-12-16:
#               an extra file gives the same answer).
# Before anything is unpacked the archive must pass release/install-check.py archive (only note4all/, no second
# folder beside it) and, when the certificate is known (--official: release/note4all.crt, CA: the throwaway one),
# release/verify-package.py with the archive signature <archive>.sig.
# Replaces an installed note4all in the container (the previous folder is moved aside and put back on failure).
# A backup left by an earlier run (note4all.before-install-test) is kept: it is the app as it was before the first run.
set -euo pipefail
A=${1:?archive missing}; MODE=${2:-}; CA=${CA:-}
[[ -z $CA || -r $CA ]] || { echo "CA $CA not readable" >&2; exit 1; }
[[ -z $CA || $MODE != --official ]] || { echo "CA is for throwaway-signed archives, not with --official" >&2; exit 1; }
R=$(cd "$(dirname "$0")/.." && pwd)
python3 -I "$R/release/install-check.py" archive "$A" || { echo "FAIL archive refused before unpacking" >&2; exit 1; }
crt=${CA:-}; [[ $MODE != --official ]] || crt=$R/release/note4all.crt
if [[ -n $crt ]]; then
	[[ $(basename "$A") =~ ^note4all-([0-9]+\.[0-9]+\.[0-9]+)\.tar\.gz$ ]] || { echo "archive name is not note4all-X.Y.Z.tar.gz" >&2; exit 1; }
	python3 -I "$R/release/verify-package.py" "$A" "$A.sig" "$crt" "${BASH_REMATCH[1]}" \
		|| { echo "FAIL archive signature/contents refused before unpacking (verify-package.py)" >&2; exit 1; }
fi
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing, e.g. http://127.0.0.1:8183}
occ() { docker exec -u www-data "$C" php occ "$@"; }
apps=$(docker exec "$C" sh -c 'ls -d /var/www/html/custom_apps' 2>/dev/null) || { echo "no custom_apps in $C" >&2; exit 1; }
occ_out=$(mktemp)
fail() { echo "FAIL $*"; restore; rm -f "$occ_out"; exit 1; }
restore() {
	docker exec "$C" sh -c "[ -d $apps/note4all.before-install-test ] && rm -rf $apps/note4all && mv $apps/note4all.before-install-test $apps/note4all" || true
	docker exec "$C" apachectl -k graceful 2>/dev/null || true   # drop cached PHP of the replaced app (opcache)
}
docker exec "$C" sh -c "if [ -d $apps/note4all.before-install-test ]; then rm -rf $apps/note4all; elif [ -d $apps/note4all ]; then mv $apps/note4all $apps/note4all.before-install-test; fi"
docker cp "$A" "$C:/tmp/note4all.tar.gz"
docker exec "$C" sh -c "tar -xzf /tmp/note4all.tar.gz -C $apps && chown -R www-data: $apps/note4all && rm /tmp/note4all.tar.gz"
docker exec "$C" apachectl -k graceful 2>/dev/null || true   # opcache would keep serving the previous app's PHP
occ app:enable note4all || fail "app:enable"
v=$(occ app:list --output=json | python3 -I -c 'import json,sys; print(json.load(sys.stdin)["enabled"].get("note4all",""))')
echo "enabled: note4all $v"
root=/var/www/html/resources/codesigning/root.crt
if [[ -n $CA ]]; then
	trap 'docker exec "$C" sh -c "[ -f $root.before-install-test ] && mv $root.before-install-test $root" || true' EXIT
	docker exec "$C" sh -c "[ -f $root.before-install-test ] || cp -p $root $root.before-install-test"
	docker exec -i "$C" sh -c "cat > $root" < "$CA"   # keeps root.crt's owner and mode (the throwaway file is 600)
fi
# -v: occ says "No errors found" when clean (without -v a clean check prints nothing, which an exception would too).
rc=0; res=$(occ integrity:check-app note4all --output=json -v) || rc=$?
if [[ -n $CA ]]; then docker exec "$C" mv "$root.before-install-test" "$root"; trap - EXIT; fi
echo "integrity:check-app (exit $rc): $res"
# 0 = clean, every file hashed; 3 = only the certificate rejected; 1 = findings; 2 = no usable answer (empty, other
# exit code, check skipped, unreadable). See release/install-check.py.
printf '%s\n' "$res" > "$occ_out"
verdict=0; python3 -I "$R/release/install-check.py" occ "$rc" "$occ_out" || verdict=$?
rm -f "$occ_out"
if [[ $MODE == --official || -n $CA ]]; then
	(( verdict == 0 )) || fail "signature check reports problems (verdict $verdict)"
	echo "signature check: no problem, every file checked"
else
	(( verdict == 3 )) || fail "signature check must reject only the throwaway certificate (verdict $verdict)"
	echo "signature check: only the throwaway certificate rejected; files NOT checked (pass CA=<dry run>/throwaway.crt)"
fi
code=$(curl -s -o /dev/null -w '%{http_code}' "$NC/apps/note4all/web/source.html")
echo "source.html at the Nextcloud address without login: HTTP $code (shared mode: login redirect 303/302 or 401; notes mode: 404, it is served on the notes address)"
echo "PASS install test ($C, $v). Next: tests/run.sh and the browser checks against $C; then restore the previous app:"
echo "  docker exec $C sh -c 'rm -rf $apps/note4all && mv $apps/note4all.before-install-test $apps/note4all' && docker exec $C apachectl -k graceful"
