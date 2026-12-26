#!/bin/bash
# The recommended web server setup of the notes address (README "Notes address", Apache <If> block): applies the
# block exactly as README.md shows it (host name replaced) to a test container's vhost, checks that only the notes
# app passes on the notes address (share pages, login, Files, OCS, WebDAV and every other Nextcloud page refused, also
# with tricks in the path and with or without a port in the Host header) and that the app's own paths still reach it;
# with PW/CHROME it also runs check-browser.js and check-offline.js (hand-over, sync, service worker, offline start)
# through the restriction. Then it puts
# the vhost and the app config back.
# Usage: CONTAINER=nc-v35 ENVFILE=<file with NC_USER/NC_PASS> [NOTES_HOST=notes.n4a.test] \
#        [PW=<playwright-core> CHROME=<chrome> PROFILE=<empty dir> EXPECT_NOTE=..] tests/check-vhost.sh
# Plain http in the container (the app's test switch is set for the run, as in the other checks).
set -u
C=${CONTAINER:?CONTAINER missing}; set -a; . "${ENVFILE:?ENVFILE missing}"; set +a
cd "$(dirname "$0")/.."
NH=${NOTES_HOST:-notes.n4a.test}
LP=$(docker port "$C" 80 | head -1); LP=${LP##*:}
NC=http://127.0.0.1:$LP; NOTES=http://$NH:$LP; A=index.php/apps/note4all
VH=/etc/apache2/sites-available/000-default.conf
fail=0; ok() { echo "PASS $1"; }; no() { echo "FAIL $1"; fail=1; }
tmp=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
get_cfg() { occ config:app:get note4all "$1" 2>/dev/null; }
set_cfg() { if [[ -n $2 ]]; then occ config:app:set note4all "$1" --value="$2" >/dev/null; else occ config:app:delete note4all "$1" >/dev/null; fi; }
old=(); for k in notes_origin shared_origin main_origin test_insecure webapp_enabled; do old+=("$k=$(get_cfg $k)"); done
docker cp "$C:$VH" "$tmp/vhost.orig"
share=
restore() {
	docker cp "$tmp/vhost.orig" "$C:$VH"; docker exec "$C" apachectl -k graceful; sleep 2
	[[ -n $share ]] && curl -s -o /dev/null -u "$NC_USER:$NC_PASS" -H 'OCS-APIRequest: true' -X DELETE "$NC/ocs/v2.php/apps/files_sharing/api/v1/shares/$share"
	for kv in "${old[@]}"; do set_cfg "${kv%%=*}" "${kv#*=}"; done
	rm -rf "$tmp"
}
trap restore EXIT
# The block from README.md, the example name replaced by the test's notes host.
blk=$(awk '/^    <If "%\{HTTP_HOST\}/{f=1} f{print} f&&/^    <\/If>/{exit}' README.md)
[[ -n $blk ]] || { echo "FAIL no <If> block in README.md"; exit 1; }
esc=${NH//./\\\\.}
blk=$(sed -e "s/notes\\\\\\.example\\\\\\.com/$esc/g" -e "s/notes\\.example\\.com/$NH/g" <<<"$blk")
python3 -I -c 'import sys; s=open(sys.argv[1]).read(); b=open(sys.argv[2]).read(); sys.stdout.write(s.replace("</VirtualHost>", b + "\n</VirtualHost>"))' \
	"$tmp/vhost.orig" <(printf '%s\n' "$blk") > "$tmp/vhost.new"
docker cp "$tmp/vhost.new" "$C:$VH"
docker exec "$C" apachectl configtest 2>&1 | grep -q 'Syntax OK' && ok "the README block is valid Apache config" || no "the README block: $(docker exec "$C" apachectl configtest 2>&1 | tail -1)"
docker exec "$C" apachectl -k graceful; sleep 2
# Notes mode for the app checks.
set_cfg notes_origin "$NOTES"; set_cfg main_origin "$NC"; set_cfg test_insecure yes; set_cfg shared_origin ""; set_cfg webapp_enabled yes; sleep 4
# A public share of the user (the share page is Nextcloud's own page that must not be served on the notes address).
r=$(curl -s -u "$NC_USER:$NC_PASS" -H 'OCS-APIRequest: true' -X POST --data-urlencode path=/Joplin -d shareType=3 \
	"$NC/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json")
share=$(sed -n 's/.*"id":"\{0,1\}\([0-9]*\)"\{0,1\},.*/\1/p' <<<"$r" | head -1); tok=$(sed -n 's/.*"token":"\([^"]*\)".*/\1/p' <<<"$r")
# Status of a path on a host (raw path, no normalisation by curl).
st() { curl -s --path-as-is -o /dev/null -w '%{http_code}' -H "Host: $2" "${@:3}" "http://127.0.0.1:$LP$1"; }
[[ -n $tok && $(st "/index.php/s/$tok" "127.0.0.1:$LP") == 200 ]] && ok "control: the share page works on the Nextcloud address" || no "control: share page on the Nextcloud address (${#tok})"
[[ $(st /index.php/login "127.0.0.1:$LP") == 200 ]] && ok "control: login page on the Nextcloud address" || no "control: login page on the Nextcloud address"
for p in "/index.php/s/$tok" "/s/$tok" "/index.php/s/$tok/download" /index.php/apps/files/ /index.php/settings/user /index.php/login /login /index.php / \
	/apps/note4all/web/ /ocs/v2.php/cloud/capabilities /remote.php/dav/ /public.php /status.php /core/js/oc.js /index.php/apps/note4allx/ \
	'/index.php/apps/note4all/../../login' '/index.php/apps/note4all/%2e%2e/%2e%2e/login' '/index.php/apps/note4all/web/../../../index.php/login' \
	'//index.php/apps/note4all/../files/'; do
	s=$(st "$p" "$NH:$LP")
	[[ $s == 403 ]] && ok "notes address: $p refused (403)" || no "notes address: $p answered $s"
done
# (A trailing dot: not this vhost rule, but Nextcloud itself refuses the name, 400 "untrusted domain".)
for h in "$NH" "${NH^^}:$LP" "$NH.:$LP"; do
	s=$(st /index.php/login "$h"); [[ $s == 403 || ( $h == *.:* && $s == 400 ) ]] && ok "notes address, Host '$h': login refused ($s)" || no "notes address, Host '$h': login $s"
done
s=$(st /index.php/apps/note4all/web/ "$NH:$LP"); [[ $s != 403 && $s != 404 ]] && ok "notes address: the app's page reaches the app ($s)" || no "notes address: app page $s"
s=$(st /index.php/apps/note4all/web/manifest.json "$NH:$LP"); [[ $s == 200 ]] && ok "notes address: app files ($s)" || no "notes address: manifest $s"
s=$(st /index.php/apps/note4all/dav/ "$NH:$LP" -X PROPFIND -H 'X-Note4ALL: 1'); [[ $s == 401 ]] && ok "notes address: the passthrough answers ($s, no login)" || no "notes address: passthrough $s"
# (Without a valid code the hand-over itself answers 403, with its own page.)
b=$(curl -s -H "Host: $NH:$LP" -X POST "http://127.0.0.1:$LP/index.php/apps/note4all/handover")
grep -q 'n4a-handover-failed' <<<"$b" && ok "notes address: the hand-over reaches the app" || no "notes address: hand-over: $(head -c 80 <<<"$b")"
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then
	# The app through the restriction: hand-over, sync, service worker (check-browser), offline start (check-offline).
	for t in check-browser check-offline; do
		mkdir -p "${PROFILE:?PROFILE missing}/$t"
		NC=$NC NOTES=$NOTES CONTAINER=$C PROFILE=$PROFILE/$t node tests/$t.js || fail=1
	done
fi
[[ $fail == 0 ]] && echo done || echo FAILED
exit $fail
