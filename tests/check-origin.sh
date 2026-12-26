#!/bin/bash
# HTTP checks of the notes address (own origin for the web app) and of the modes without one.
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 NOTES=http://notes.n4a.test:8183 \
#        ENVFILE=<file with NC_USER/NC_PASS> ADMINENV=<file with ADMIN_PASS> tests/check-origin.sh
# NC is the Nextcloud address users log in at, NOTES a second name of the same Nextcloud (in trusted_domains).
# Host names below *.test are resolved to 127.0.0.1 by curl itself (no change to /etc/hosts); https addresses go to
# tests/tls-proxy.js (self-signed, so curl runs with -k), see tests/run-https.sh.
# http addresses (and a Nextcloud address on 127.0.0.1/localhost) need the app's test switch `test_insecure`, which
# this check sets for them; with https it stays off (the setup of a real server).
# The check sets the app's config in the container (occ) for each mode and restores it at the end.
# Passwords are read from the env files and never printed.
set -u
NC=${NC:?NC missing}; NOTES=${NOTES:?NOTES missing}; C=${CONTAINER:?CONTAINER missing}
. "${ENVFILE:?ENVFILE missing}"; . "${ADMINENV:?ADMINENV missing}"
AUTH=(-u "$NC_USER:$NC_PASS"); ADM=(-u "admin:$ADMIN_PASS")
fail=0
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; fail=1; }
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
res=()
for u in "$NC" "$NOTES"; do
	hp=${u#*://}; h=${hp%%:*}; p=${hp##*:}; [[ $p == "$hp" ]] && p=80
	[[ $h == *.test ]] && res+=(--resolve "$h:$p:127.0.0.1")
done
# The container's own http port, and the notes address's name on it (for the checks of http without the switch).
LP=$(docker port "$C" 80 | head -1); LP=${LP##*:}
NH=${NOTES#*://}; NH=${NH%%:*}; NOTESH="http://$NH:$LP"; [[ $NH == *.test ]] && res+=(--resolve "$NH:$LP:127.0.0.1")
K=(); [[ $NC == https://* || $NOTES == https://* ]] && K=(-k)
c() { curl -s "${K[@]}" "${res[@]}" "$@"; }
# The app's cookie: on https always __Host- (Path=/, Secure, no Domain); http only with the test switch.
CK=n4a_session; [[ $NOTES == https://* ]] && CK=__Host-n4a_session
INSECURE=; [[ $NOTES == http://* || $NC =~ ^http://(127\.0\.0\.1|localhost)(:|$) ]] && INSECURE=yes
code() { c -o /dev/null -w '%{http_code}' "$@"; }
hdr() { c -o /dev/null -D - "$@" | tr -d '\r'; }
occ() { docker exec -u www-data "$C" php occ "$@" >/dev/null; }
get_cfg() { docker exec -u www-data "$C" php occ config:app:get note4all "$1" 2>/dev/null; }
# Nextcloud keeps the app config in its local cache for 3 s; occ (CLI) does not clear the web server's copy.
set_cfg() { if [[ -n $2 ]]; then occ config:app:set note4all "$1" --value="$2"; else occ config:app:delete note4all "$1"; fi; sleep 4; }
mode() { # off | shared | notes
	local s=$SECONDS
	occ config:app:set note4all notes_origin --value="$([[ $1 == notes ]] && echo "$NOTES")"
	occ config:app:set note4all shared_origin --value="$([[ $1 == shared ]] && echo yes)"
	occ config:app:set note4all main_origin --value="$([[ $1 == notes ]] && echo "$NC")"
	occ config:app:set note4all test_insecure --value="$([[ $1 == notes ]] && echo "$INSECURE")"
	occ config:app:set note4all webapp_enabled --value=yes # the web app's own checks (0.6: off unless the admin switches it on)
	sleep 4
	unthrottle
}
sql() { docker exec -u www-data "$C" php -r '$c=include "/var/www/html/config/config.php"; $d=$CONFIG["datadirectory"]."/".$CONFIG["dbname"].".db"; $p=new PDO("sqlite:".$d); $p->exec(str_replace("*P*",$CONFIG["dbtableprefix"] ?? "oc_",$argv[1]));' "$1"; }
old_notes=$(get_cfg notes_origin); old_shared=$(get_cfg shared_origin); old_main=$(get_cfg main_origin); old_ins=$(get_cfg test_insecure); old_web=$(get_cfg webapp_enabled)
restore() { set_cfg webapp_enabled "$old_web"; sql "DELETE FROM *P*note4all_tokens WHERE kind <> 'token' OR origin = 'fake'"; set_cfg test_insecure "$old_ins"; set_cfg notes_origin "$old_notes"; set_cfg shared_origin "$old_shared"; set_cfg main_origin "$old_main"; unthrottle; }
trap 'restore; probe off; rm -rf "$tmp"' EXIT
# The address Nextcloud sees for our requests (the container network's gateway), for resetting its brute force log.
GW=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$C")
unthrottle() { occ security:bruteforce:reset "$GW"; }
unthrottle
A="index.php/apps/note4all"
# A Nextcloud browser login of an account (session in a cookie jar; Nextcloud creates the session's login token on
# the second request, after its cookie test). nclogin <name of the credentials array> <jar>
nclogin() { local -n cred=$1; rm -f "$2"; c "${cred[@]}" -c "$2" -b "$2" -o /dev/null "$NC/index.php/csrftoken"; c "${cred[@]}" -c "$2" -b "$2" -o /dev/null "$NC/index.php/csrftoken"; }
# The cookies of a jar as one Cookie header value (to send a Nextcloud session to another name of the server).
jarcookies() { awk 'NF>=7 && ($1 !~ /^#/ || $1 ~ /^#HttpOnly_/) {printf "%s=%s; ", $6, $7}' "$1"; }
# The Nextcloud authtoken rows of the user and a sqlite helper (test containers use sqlite).
SES=("-b" "$tmp/ses" "-c" "$tmp/ses")
DAV=(-H 'X-Note4ALL: 1' -X PROPFIND -H 'Depth: 0')
c "${AUTH[@]}" -o /dev/null -X MKCOL "$NC/remote.php/dav/files/$NC_USER/Joplin/"

# 1 Default: no notes address and no opt-in -> the web app does not start; a notice says how to set it up.
mode off
b=$(c "${AUTH[@]}" "$NC/$A/"); s=$(code "${AUTH[@]}" "$NC/$A/")
[[ $s == 200 ]] && grep -q 'n4a-notice-setup' <<<"$b" && ! grep -q 'app.bundle.js' <<<"$b" && ok "off: entry shows the setup notice" || no "off: entry gives $s"
grep -q 'settings/admin/note4all' <<<"$(c "${ADM[@]}" "$NC/$A/")" && ok "off: admin gets a link to the settings" || no "off: admin notice lacks the settings link"
grep -q 'settings/admin/note4all' <<<"$b" && no "off: user notice links to admin settings" || ok "off: user notice has no admin link"
s=$(code "${AUTH[@]}" "$NC/$A/web/"); b=$(c "${AUTH[@]}" "$NC/$A/web/")
[[ $s != 200 ]] && ! grep -q 'app.bundle.js' <<<"$b" && ok "off: web app not served ($s)" || no "off: web app served ($s)"
[[ $(code "${AUTH[@]}" "${DAV[@]}" "$NC/$A/dav/") != 207 ]] && ok "off: sync passthrough closed" || no "off: sync passthrough open"

# 2 Opt-in: the web app runs on the Nextcloud address, with the warning flag for the app.
mode shared
loc=$(hdr "${AUTH[@]}" "$NC/$A/" | grep -i '^location:')
[[ $loc == */apps/note4all/web/ ]] && ok "shared: entry leads to the web app" || no "shared: entry: $loc"
b=$(c "${AUTH[@]}" "$NC/$A/web/")
grep -q 'app.bundle.js' <<<"$b" && grep -q '&quot;shared&quot;:true' <<<"$b" && ok "shared: web app with warning flag" || no "shared: web app / warning flag missing"
[[ $(code "${AUTH[@]}" "${DAV[@]}" "$NC/$A/dav/") == 207 ]] && ok "shared: sync passthrough with the Nextcloud login" || no "shared: passthrough"
s=$(code "$NC/$A/web/"); [[ $s == 30[0-9] || $s == 401 ]] && ok "shared: logged out -> login ($s)" || no "shared: logged out gives $s"

# 3 Notes address configured.
mode notes
nclogin AUTH "$tmp/ses"; nclogin ADM "$tmp/ses-adm"
# The user's codes from earlier runs (issuing is limited per user and 10 minutes).
sql "DELETE FROM *P*note4all_tokens WHERE kind <> 'token'"
# 3a Entry on the Nextcloud address: a page that posts a one-time code to the notes address (no code in a URL).
h=$(hdr "${SES[@]}" "$NC/$A/"); b=$(c "${SES[@]}" "$NC/$A/")
grep -qi '^HTTP/[0-9.]* 200' <<<"$h" && ok "notes: entry 200 (hand-over page)" || no "notes: entry: $(head -1 <<<"$h")"
grep -q "<form id=\"n4a\" method=\"post\" action=\"$NOTES/$A/handover\">" <<<"$b" && ok "notes: form posts to the notes address" || no "notes: form action"
code1=$(sed -n 's/.*name="code" value="\([0-9a-f]*\)".*/\1/p' <<<"$b")
[[ ${#code1} == 64 ]] && ok "notes: 256-bit code in the form body" || no "notes: code '${code1:0:8}' (${#code1})"
grep -qi '^location:' <<<"$h" && no "notes: entry redirects (code would be in a URL)" || ok "notes: no redirect, no URL with the code"
# The form post must carry the browser's Origin (the redeem checks it); with no-referrer it would be "null".
grep -q '<meta name="referrer" content="strict-origin">' <<<"$b" && ok "notes: referrer = origin only (no path), Origin header sent" || no "notes: referrer policy of the hand-over page"
grep -qi '^cache-control: no-store' <<<"$h" && ok "notes: hand-over page not stored" || no "notes: hand-over page cache"
hcsp=$(grep -i '^content-security-policy:' <<<"$h")
grep -q "form-action $NOTES/$A/handover;" <<<"$hcsp" && grep -q "default-src 'none'" <<<"$hcsp" && grep -q "frame-ancestors 'none'" <<<"$hcsp" \
	&& ok "notes: hand-over page policy (form only to the notes address)" || no "notes: hand-over policy: ${hcsp:0:120}"
s=$(code "$NC/$A/"); [[ $s == 30[0-9] || $s == 401 ]] && ok "notes: logged out entry -> login ($s)" || no "notes: logged out entry $s"
# The notes login is bound to a Nextcloud login session (it ends with it): a request with a password only (no
# session, no session token) gets no code.
b=$(c "${AUTH[@]}" "$NC/$A/"); [[ -z $(sed -n 's/.*name="code" value="\([0-9a-f]*\)".*/\1/p' <<<"$b") ]] && grep -q 'n4a-notice' <<<"$b" \
	&& ok "notes: no code without a Nextcloud login session (password only)" || no "notes: code issued to a password-only request"
# Codes only from the configured Nextcloud address (main_origin), never from another of its names, e.g. localhost.
rm -f "$tmp/lh"; c "${AUTH[@]}" -c "$tmp/lh" -b "$tmp/lh" -o /dev/null "http://localhost:$LP/$A/"
b=$(c "${AUTH[@]}" -c "$tmp/lh" -b "$tmp/lh" "http://localhost:$LP/$A/")
[[ -z $(sed -n 's/.*name="code" value="\([0-9a-f]*\)".*/\1/p' <<<"$b") ]] && ok "notes: no code issued on another name of Nextcloud (localhost)" || no "notes: code issued on localhost"
# Without the test switch an http notes address is not used (token in clear text, no Secure cookie).
set_cfg test_insecure ''; set_cfg notes_origin "$NOTESH"
b=$(c "${SES[@]}" "$NC/$A/"); s=$(code "$NOTESH/$A/web/")
[[ -z $(sed -n 's/.*name="code" value="\([0-9a-f]*\)".*/\1/p' <<<"$b") ]] && grep -q 'n4a-notice' <<<"$b" && [[ $s != 200 ]] \
	&& ok "notes: http notes address refused without the test switch" || no "notes: http notes address used without the test switch ($s)"
set_cfg notes_origin "$NOTES"; set_cfg test_insecure "$INSECURE"
# 3b The web app is no longer served on the Nextcloud address; an old service worker there removes itself.
b=$(c "${AUTH[@]}" "$NC/$A/web/"); grep -q 'app.bundle.js' <<<"$b" && no "notes: web app still served on the Nextcloud address" || ok "notes: no web app on the Nextcloud address"
sw=$(c "${AUTH[@]}" "$NC/$A/web/serviceWorker.bundle.js")
grep -q 'registration.unregister()' <<<"$sw" && ! grep -q 'N4A_FILES' <<<"$sw" && ok "notes: old service worker on the Nextcloud address unregisters itself" || no "notes: service worker on the Nextcloud address: ${sw:0:60}"
[[ $(code "${AUTH[@]}" "${DAV[@]}" "$NC/$A/dav/") != 207 ]] && ok "notes: passthrough on the Nextcloud address closed" || no "notes: passthrough on the Nextcloud address open"
# 3c Notes address without token: no app, a notice that leads back to the Nextcloud entry; never Nextcloud's login.
h=$(hdr "$NOTES/$A/web/"); b=$(c "$NOTES/$A/web/")
grep -qi '^HTTP/[0-9.]* 401' <<<"$h" && grep -q 'n4a-notice-open' <<<"$b" && grep -q "href=\"$NC/$A/\"" <<<"$b" && ! grep -q 'app.bundle.js' <<<"$b" \
	&& ok "notes: without token a notice with the way back" || no "notes: without token: $(head -1 <<<"$h")"
loc=$(hdr "$NOTES/$A/" | grep -i '^location:')
[[ $loc == */apps/note4all/web/ ]] && ok "notes: entry on the notes address -> web/ (not Nextcloud's login)" || no "notes: entry on the notes address: $loc"
s=$(code "${DAV[@]}" "$NOTES/$A/dav/"); r=$(hdr "${DAV[@]}" "$NOTES/$A/dav/" | grep -i '^x-note4all-refused:')
[[ $s == 401 && $r == *token* ]] && ok "notes: passthrough without token 401" || no "notes: passthrough without token $s $r"
# 3d Redeem: wrong origin, wrong host, expired, replay.
# Refused codes are throttled by Nextcloud's brute force protection (one IP here): reset before each try.
redeem() { unthrottle; c -o "$tmp/body" -D "$tmp/h" -c "$tmp/jar" -w '%{http_code}' -X POST --data-urlencode "code=$1" "${@:3}" "$2"; }
# (Earlier codes of this run are removed first: issuing is limited per user, see 3k.)
newcode() { sql "DELETE FROM *P*note4all_tokens WHERE kind <> 'token'"; c "${@:-${SES[@]}}" "$NC/$A/" | sed -n 's/.*name="code" value="\([0-9a-f]*\)".*/\1/p'; }
k=$(newcode); rm -f "$tmp/jar"
[[ $(redeem "$k" "$NOTES/$A/handover" -H "Origin: https://evil.example") == 403 ]] && ! grep -q n4a_ "$tmp/jar" 2>/dev/null && ok "redeem: foreign Origin refused" || no "redeem: foreign Origin"
[[ $(redeem "$k" "$NOTES/$A/handover" -H "Origin: $NC") == 403 ]] && ok "redeem: a refused code is burnt (one try only)" || no "redeem: code usable after a refused try"
k=$(newcode)
[[ $(redeem "$k" "$NOTES/$A/handover") == 403 ]] && ok "redeem: without Origin refused" || no "redeem: without Origin"
k=$(newcode)
[[ $(redeem "$k" "$NOTES/$A/handover" -H "Origin: $NOTES") == 403 ]] && ok "redeem: Origin = notes address refused (must come from the Nextcloud address)" || no "redeem: Origin notes"
k=$(newcode)
[[ $(redeem "$k" "$NC/$A/handover" -H "Origin: $NC") == 403 ]] && ok "redeem: on the Nextcloud address refused (code bound to the notes address)" || no "redeem: on the Nextcloud address"
[[ $(redeem "$k" "$NOTES/$A/handover" -H "Origin: $NC") == 403 ]] && ok "redeem: code burnt after the wrong-host try" || no "redeem: code usable after wrong host"
k=$(newcode); sql "UPDATE *P*note4all_tokens SET expires = 1 WHERE kind = 'code'"
[[ $(redeem "$k" "$NOTES/$A/handover" -H "Origin: $NC") == 403 ]] && ok "redeem: expired code refused" || no "redeem: expired code"
[[ $(code -X GET "$NOTES/$A/handover?code=$(newcode)") != 200 ]] && ok "redeem: not by GET (no code in a URL)" || no "redeem: GET works"
k=$(newcode); rm -f "$tmp/jar"
s=$(redeem "$k" "$NOTES/$A/handover" -H "Origin: $NC")
[[ $s == 200 ]] && ok "redeem: valid code 200" || no "redeem: valid code $s"
ck=$(grep -i "^set-cookie: $CK=" "$tmp/h")
[[ -n $ck ]] && ok "redeem: sets the app's cookie" || no "redeem: no app cookie (cookies set: $(grep -io '^set-cookie: [^=]*' "$tmp/h" | cut -c13- | tr '\n' ' '))"
grep -qi 'httponly' <<<"$ck" && grep -qi 'samesite=strict' <<<"$ck" && grep -qi 'path=/;\|path=/$' <<<"$ck" && ! grep -qi 'domain=' <<<"$ck" \
	&& ok "redeem: cookie HttpOnly, SameSite=Strict, Path=/, host only" || no "redeem: cookie attributes: $(sed 's/=[0-9a-f.]*;/=…;/' <<<"$ck")"
# A session cookie: it ends with the browser session (the Nextcloud login it comes from may end then, too).
! grep -qi 'expires=\|max-age=' <<<"$ck" && ok "redeem: session cookie (no Expires/Max-Age)" || no "redeem: persistent cookie: $(grep -oi 'expires=[^;]*\|max-age=[^;]*' <<<"$ck")"
if [[ $NOTES == https://* ]]; then
	grep -qi '; secure' <<<"$ck" && ok "redeem: https: cookie __Host-, Secure" || no "redeem: https cookie not Secure"
fi
grep -qi 'cache-control: no-store' "$tmp/h" && grep -qi 'referrer-policy: no-referrer' "$tmp/h" && ok "redeem: answer not stored, no referrer" || no "redeem: answer headers"
grep -q "$NOTES/$A/web/" "$tmp/body" && ! grep -qi '^location:' "$tmp/h" && ok "redeem: page goes on to web/ itself (same-site navigation)" || no "redeem: next step"
tok=$(awk -v n="$CK" '$6==n{print $7}' "$tmp/jar")
[[ $(redeem "$k" "$NOTES/$A/handover" -H "Origin: $NC") == 403 ]] && ok "redeem: replay refused" || no "redeem: replay works"
ck=(-b "$CK=$tok")
# 3e With the token: the web app on the notes address, everything in it bound to the notes address.
h=$(hdr "${ck[@]}" "$NOTES/$A/web/"); b=$(c "${ck[@]}" "$NOTES/$A/web/")
grep -qi '^HTTP/[0-9.]* 200' <<<"$h" && grep -q 'app.bundle.js' <<<"$b" && ok "token: web app on the notes address" || no "token: web app: $(head -1 <<<"$h")"
grep -q "&quot;user&quot;:&quot;$NC_USER&quot;" <<<"$b" && grep -q "&quot;davUrl&quot;:&quot;$NOTES/remote.php/dav/files/$NC_USER/Joplin&quot;" <<<"$b" \
	&& ok "token: config = user, sync folder on the notes address" || no "token: config"
grep -q "$tok" <<<"$b" && no "token: token in the page" || ok "token: token not in the page"
csp=$(grep -i '^content-security-policy:' <<<"$h")
grep -q "connect-src $NOTES/$A/web/ $NOTES/apps/note4all/web/ $NOTES/$A/dav/ $NOTES/apps/note4all/dav/ blob: data:;" <<<"$csp" \
	&& ok "token: policy on the notes address" || no "token: policy: $(grep -o 'connect-src[^;]*' <<<"$csp")"
grep -q "$NC" <<<"$csp" && no "token: policy names the Nextcloud address" || ok "token: policy does not name the Nextcloud address"
grep -qi '^cross-origin-opener-policy: same-origin' <<<"$h" && ok "token: COOP" || no "token: COOP"
fr=$(hdr "$NOTES/$A/web/sandbox-frame.html"); grep -q 'sandbox allow-scripts' <<<"$fr" && grep -qi '^cross-origin-embedder-policy: require-corp' <<<"$fr" \
	&& ok "token: frame document with its own sandboxed policy" || no "token: frame document"
grep -q 'N4A_FILES' <<<"$(c "$NOTES/$A/web/serviceWorker.bundle.js")" && ok "notes: service worker of the web app on the notes address" || no "notes: service worker"
# 3f Scope of the token: the passthrough (sync folder) and nothing else.
[[ $(code "${ck[@]}" "${DAV[@]}" "$NOTES/$A/dav/") == 207 ]] && ok "token: passthrough PROPFIND 207" || no "token: passthrough"
[[ $(code "${ck[@]}" -X PROPFIND -H 'Depth: 0' "$NOTES/$A/dav/") == 412 ]] && ok "token: passthrough still wants its header" || no "token: header check"
[[ $(code "${ck[@]}" -H 'X-Note4ALL: 1' -H 'Sec-Fetch-Site: same-site' -X PROPFIND -H 'Depth: 0' "$NOTES/$A/dav/") == 403 ]] && ok "token: same-site (other subdomain) refused" || no "token: same-site request"
[[ $(code "${ck[@]}" "${DAV[@]}" --path-as-is "$NOTES/$A/dav/%2e%2e/") == 4?? ]] && ok "token: no path above the sync folder" || no "token: path above"
for u in "$NOTES/remote.php/dav/files/$NC_USER/" "$NOTES/remote.php/webdav/" "$NC/remote.php/dav/files/$NC_USER/"; do
	[[ $(code -u "$NC_USER:$tok" -X PROPFIND -H 'Depth: 0' "$u") == 401 ]] && ok "token is no password: WebDAV ${u%%/remote*}" || no "token as password works: $u"
	[[ $(code -H "Authorization: Bearer $tok" -X PROPFIND -H 'Depth: 0' "$u") == 401 ]] && ok "token is no bearer: WebDAV ${u%%/remote*}" || no "token as bearer works: $u"
	[[ $(code "${ck[@]}" -X PROPFIND -H 'Depth: 0' "$u") == 401 ]] && ok "token cookie opens no WebDAV ${u%%/remote*}" || no "token cookie opens $u"
done
for o in "$NOTES" "$NC"; do
	s=$(code "${ck[@]}" -H 'OCS-APIRequest: true' "$o/ocs/v2.php/cloud/user?format=json")
	[[ $s == 401 ]] && ok "token opens no OCS ($o)" || no "token opens OCS at $o ($s)"
	[[ $(code "${ck[@]}" "$o/index.php/apps/files/") != 200 ]] && ok "token opens no Files app ($o)" || no "token opens Files at $o"
done
[[ $(code "${ck[@]}" "${DAV[@]}" "$NC/$A/dav/") != 207 ]] && ok "token: not valid on the Nextcloud address" || no "token works on the Nextcloud address"
# 3g A Nextcloud login on the notes address. Nextcloud cannot log in there (the app cancels every login on the notes
# address); a session that reaches it anyway (e.g. cookie_domain, a login from before) stops the app.
s=$(code "${AUTH[@]}" -H 'OCS-APIRequest: true' "$NOTES/ocs/v2.php/cloud/user?format=json")
[[ $s == 401 ]] && ok "login: Nextcloud login (password) on the notes address canceled: OCS $s" || no "login: password login on the notes address works: OCS $s"
LOG=/var/www/html/data/nextcloud.log
logn() { docker exec "$C" sh -c "grep -c 'canceled by app' $LOG 2>/dev/null || true"; }
l0=$(logn); s=$(code "${AUTH[@]}" -X PROPFIND -H 'Depth: 0' "$NOTES/remote.php/dav/files/$NC_USER/"); l1=$(logn)
[[ $s == 401 && $l0 == "$l1" ]] && ok "login: WebDAV with password on the notes address refused (401, nothing logged as an error)" || no "login: WebDAV with password on the notes address: $s, error log lines $l0 -> $l1"
[[ $(code -o /dev/null "${AUTH[@]}" "$NOTES/index.php/apps/files/") != 200 ]] && ok "login: no Files app with a password on the notes address" || no "login: Files on the notes address"
# Single sign-on (user_saml and other IApacheBackend apps) logs in without Nextcloud's login events: the test app
# n4aprobe (tests/fixtures) does it like user_saml, for the account named in its cookie n4aprobe_sso.
probe() { docker exec "$C" rm -rf /var/www/html/custom_apps/n4aprobe; [[ $1 == on ]] || { occ app:disable n4aprobe 2>/dev/null; return; }
	docker cp "$(dirname "$0")/fixtures/n4aprobe" "$C:/var/www/html/custom_apps/n4aprobe"; docker exec "$C" chown -R www-data: /var/www/html/custom_apps/n4aprobe
	occ app:enable n4aprobe; sleep 4; }
probe on
[[ $(code -b "n4aprobe_sso=$NC_USER" -H 'OCS-APIRequest: true' "$NC/ocs/v2.php/cloud/user?format=json") == 200 ]] && ok "control: single sign-on (test backend) works on the Nextcloud address" || no "control: test sign-on backend"
rm -f "$tmp/sso"; s=$(code -c "$tmp/sso" -b "$tmp/sso" -b "n4aprobe_sso=$NC_USER" -H 'OCS-APIRequest: true' "$NOTES/ocs/v2.php/cloud/user?format=json")
[[ $s == 401 ]] && ok "login: single sign-on on the notes address canceled (OCS $s)" || no "login: single sign-on on the notes address works: OCS $s"
s=$(code -b "$tmp/sso" -H 'OCS-APIRequest: true' "$NOTES/ocs/v2.php/cloud/user?format=json"); d=$(code -b "$tmp/sso" -X PROPFIND -H 'Depth: 0' "$NOTES/remote.php/dav/files/$NC_USER/")
rm=$(awk '$6=="nc_token" && $7!="" {print "set"}' "$tmp/sso")
[[ $s != 200 && $d != 207 && -z $rm ]] && ok "login: no Nextcloud session or remember-me cookie left by it (OCS $s, WebDAV $d)" || no "login: session after single sign-on on the notes address: OCS $s, WebDAV $d, remember-me ${rm:-none}"
probe off
# The app sends the account it was started for; a login cookie of another account (planted by a script) is refused.
s=$(code -b "$CK=$tok" "${DAV[@]}" -H "X-Note4ALL-User: $NC_USER" "$NOTES/$A/dav/"); r=$(hdr -b "$CK=$tok" "${DAV[@]}" -H "X-Note4ALL-User: admin" "$NOTES/$A/dav/")
[[ $s == 207 ]] && grep -qi '^HTTP/[0-9.]* 401' <<<"$r" && grep -qi '^x-note4all-refused: account' <<<"$r" \
	&& ok "account: the passthrough refuses a login of another account than the app's" || no "account: own $s, other: $(head -1 <<<"$r")"
# Only logins of a Nextcloud browser session hand over, not app passwords (they never end; a token of an attacker's
# app password planted in a victim's browser would live on).
apw=$(docker exec -u www-data "$C" php occ user:auth-tokens:add "$NC_USER" 2>/dev/null | tail -1 | tr -d '[:space:]')
rm -f "$tmp/apw"; for i in 1 2; do c -u "$NC_USER:$apw" -c "$tmp/apw" -b "$tmp/apw" -o /dev/null "$NC/index.php/csrftoken"; done
b=$(c -u "$NC_USER:$apw" -c "$tmp/apw" -b "$tmp/apw" "$NC/$A/"); apw=
sql "DELETE FROM *P*authtoken WHERE uid = '$NC_USER' AND type = 1 AND name = 'cli'"
! grep -q 'name="code"' <<<"$b" && grep -q 'n4a-notice-login' <<<"$b" && ok "notes: no code for an app password login" || no "notes: code issued for an app password login"
NCS=$(jarcookies "$tmp/ses")
[[ $(code -H "Cookie: $NCS" -H 'OCS-APIRequest: true' "$NC/ocs/v2.php/cloud/user?format=json") == 200 ]] && ok "control: the Nextcloud session (cookies) works on the Nextcloud address" || no "control: Nextcloud session"
h=$(hdr -H "Cookie: $CK=$tok; $NCS" "$NOTES/$A/web/"); b=$(c -H "Cookie: $CK=$tok; $NCS" "$NOTES/$A/web/")
grep -qi '^HTTP/[0-9.]* 409' <<<"$h" && grep -q 'n4a-notice-session' <<<"$b" && ! grep -q 'app.bundle.js' <<<"$b" \
	&& ok "session: no start with a Nextcloud login on the notes address" || no "session: $(head -1 <<<"$h")"
s=$(code -H "Cookie: $CK=$tok; $NCS" "${DAV[@]}" "$NOTES/$A/dav/"); r=$(hdr -H "Cookie: $CK=$tok; $NCS" "${DAV[@]}" "$NOTES/$A/dav/" | grep -i '^x-note4all-refused:')
[[ $s == 403 && $r == *nextcloud-session* ]] && ok "session: passthrough refuses with a Nextcloud login" || no "session: passthrough $s $r"
[[ $(code -H "Cookie: $NCS" "${DAV[@]}" "$NOTES/$A/dav/") != 207 ]] && ok "session: the Nextcloud session alone opens no passthrough on the notes address" || no "session: session alone opens passthrough"
k=$(newcode)
[[ $(redeem "$k" "$NOTES/$A/handover" -H "Origin: $NC" -H "Cookie: $NCS") == 409 ]] && ok "session: no token for a browser with a Nextcloud session at the notes address" || no "session: token issued despite session"
unthrottle
# Nextcloud's CSRF token for a form post (session in a cookie jar per account).
post() { local who=$1 jar="$tmp/csrf-$1"; shift; local -n cred=$who; rm -f "$jar"
	local t; t=$(c "${cred[@]}" -c "$jar" -b "$jar" "$NC/index.php/csrftoken" | sed -n 's/.*"token":"\([^"]*\)".*/\1/p')
	c "${cred[@]}" -c "$jar" -b "$jar" -H "requesttoken: $t" -X POST "$@"; }
# 3h Revocation: by the user, by a password change; tokens only for their own origin.
tok2() { k=$(newcode "$@"); rm -f "$tmp/jar"; redeem "$k" "$NOTES/$A/handover" -H "Origin: $NC" >/dev/null; awk -v n="$CK" '$6==n{print $7}' "$tmp/jar"; }
t2=$(tok2)
[[ $(code -b "$CK=$t2" "${DAV[@]}" "$NOTES/$A/dav/") == 207 ]] && ok "revoke: second token works" || no "revoke: second token"
[[ $(code "${AUTH[@]}" -X POST "$NC/$A/revoke") == 412 ]] && ok "revoke: needs Nextcloud's CSRF token" || no "revoke: without CSRF token"
[[ $(post AUTH -o /dev/null -w '%{http_code}' "$NC/$A/revoke") == 303 ]] && ok "revoke: sign out everywhere accepted" || no "revoke: request"
[[ $(code "${ck[@]}" "${DAV[@]}" "$NOTES/$A/dav/") == 401 && $(code -b "$CK=$t2" "${DAV[@]}" "$NOTES/$A/dav/") == 401 ]] \
	&& ok "revoke: all tokens of the user invalid" || no "revoke: tokens still valid"
[[ $(code -X POST "$NC/$A/revoke") != 303 ]] && ok "revoke: not without login" || no "revoke: without login"
t3=$(tok2)
docker exec -u www-data -e OC_PASS="$NC_PASS" "$C" php occ user:resetpassword --password-from-env "$NC_USER" >/dev/null
nclogin AUTH "$tmp/ses"
[[ $(code -b "$CK=$t3" "${DAV[@]}" "$NOTES/$A/dav/") == 401 ]] && ok "revoke: password change ends the tokens" || no "revoke: token survives password change"
t4=$(tok2)
set_cfg notes_origin "$(sed 's#://notes\.#://notes2.#' <<<"$NOTES")"
[[ $(code -b "$CK=$t4" "${DAV[@]}" "$NOTES/$A/dav/") != 207 ]] && ok "origin change: token no longer valid" || no "origin change: token still valid"
set_cfg notes_origin "$NOTES"
[[ $(code -b "$CK=$t4" -X POST "$NC/$A/revoke") != 303 ]] && ok "revoke: the token cannot act on the Nextcloud address" || no "revoke: token acts on Nextcloud"
unthrottle
# 3i The notes login ends with the Nextcloud login it came from: logout there, and the end of that session.
pass() { code "$@" "${DAV[@]}" "$NOTES/$A/dav/"; }
t6=$(tok2)
nclogin AUTH "$tmp/lo"; t5=$(tok2 -b "$tmp/lo" -c "$tmp/lo")
[[ $(pass -b "$CK=$t5") == 207 ]] && ok "logout: token from a second Nextcloud login works" || no "logout: token of the second login"
rt=$(c -b "$tmp/lo" -c "$tmp/lo" "$NC/index.php/csrftoken" | sed -n 's/.*"token":"\([^"]*\)".*/\1/p')
c -b "$tmp/lo" -c "$tmp/lo" -o /dev/null -G --data-urlencode "requesttoken=$rt" "$NC/index.php/logout"
# (NC 33 answers OCS without login with 303 to the login page, 34/35 with 401.)
[[ $(code -b "$tmp/lo" -H 'OCS-APIRequest: true' "$NC/ocs/v2.php/cloud/user?format=json") != 200 ]] && ok "control: logged out of Nextcloud" || no "control: logout did not work"
[[ $(pass -b "$CK=$t5") == 401 ]] && ok "logout: Nextcloud logout ends the notes login from that login" || no "logout: notes token survives the Nextcloud logout ($(pass -b "$CK=$t5"))"
[[ $(pass -b "$CK=$t6") == 207 ]] && ok "logout: notes logins from other Nextcloud logins stay" || no "logout: other tokens ended too"
nclogin AUTH "$tmp/lo2"; t7=$(tok2 -b "$tmp/lo2" -c "$tmp/lo2")
[[ $(pass -b "$CK=$t7") == 207 ]] && ok "session end: token from a third Nextcloud login works" || no "session end: token of the third login"
# Nextcloud ends a session's login token when the session expires (background job), without an event.
sql "DELETE FROM *P*authtoken WHERE id = (SELECT max(id) FROM *P*authtoken WHERE uid = '$NC_USER' AND type = 0)"
[[ $(pass -b "$CK=$t7") == 401 ]] && ok "session end: the notes login ends with the Nextcloud session's login" || no "session end: notes token survives its Nextcloud session"
[[ $(pass -b "$CK=$t6") == 207 ]] && ok "session end: other notes logins stay" || no "session end: other tokens ended too"
# The login a notes token came from must be one of the same account (an id reused after a restore is not).
nclogin AUTH "$tmp/n2"; tn=$(tok2 -b "$tmp/n2" -c "$tmp/n2")
sql "UPDATE *P*note4all_tokens SET parent = (SELECT max(id) FROM *P*authtoken WHERE uid = 'admin') WHERE parent = (SELECT max(id) FROM *P*authtoken WHERE uid = '$NC_USER' AND type = 0)"
[[ ${#tn} == 64 && $(pass -b "$CK=$tn") == 401 ]] && ok "session end: a login of another account does not keep a notes login" || no "session end: notes login lives on another account's login (${#tn}, $(pass -b "$CK=$tn"))"
# 3j Cookie tossing: a second cookie of the same name (other path, or Domain= from another host of the site) or one
# whose name the server decodes to the same name must not choose the account; such requests are refused.
web() { local h b; h=$(hdr -H "Cookie: $1" "$NOTES/$A/web/"); b=$(c -H "Cookie: $1" "$NOTES/$A/web/"); grep -o '^HTTP/[0-9.]* [0-9]*' <<<"$h" | awk '{print $2}'; grep -o '&quot;user&quot;:&quot;[^&]*' <<<"$b" | sed 's/.*;//'; }
ta=$(tok2 -b "$tmp/ses-adm" -c "$tmp/ses-adm")
[[ $(web "$CK=$ta" | tr '\n' ' ') == "200 admin " && $(web "$CK=$t6" | tr '\n' ' ') == "200 $NC_USER " ]] && ok "tossing: control, both tokens (user, other account) work alone" || no "tossing: control tokens: $(web "$CK=$ta" | tr '\n' ' ')"
if [[ $CK == __Host-* ]]; then ENC="__%48ost-n4a_session"; DOT="__Host-n4a.session"; else ENC="n4a%5Fsession"; DOT="n4a.session"; fi
for v in "$CK=$t6; $CK=$ta" "$CK=$ta; $CK=$t6" "$ENC=$ta; $CK=$t6" "$CK=$t6; $DOT=$ta" "$ENC=$ta" "$DOT=$ta"; do
	n=$(sed "s/=[0-9a-f]*/=…/g" <<<"$v")
	r=$(web "$v" | tr '\n' ' '); d=$(code -H "Cookie: $v" "${DAV[@]}" "$NOTES/$A/dav/")
	[[ $r == 401* && $d == 401 ]] && ok "tossing: '$n' refused (web $r, passthrough $d)" || no "tossing: '$n' web $r, passthrough $d"
done
# 3k Abuse by other sites: no brute force throttle for codes (256 bit, one try), limited issuing, no silent eviction.
# (Nextcloud answers 429 after 10 failed attempts of an action per address.)
for i in $(seq 1 11); do c -o /dev/null -X POST -H "Origin: $NC" --data-urlencode "code=$(openssl rand -hex 32)" "$NOTES/$A/handover"; done
k=$(newcode); t0=$SECONDS
s=$(c -m 30 -o /dev/null -w '%{http_code}' -c "$tmp/jar2" -X POST -H "Origin: $NC" --data-urlencode "code=$k" "$NOTES/$A/handover")
[[ $s == 200 && $((SECONDS - t0)) -le 3 ]] && ok "abuse: failed redeems (e.g. posted by another site) do not throttle the next valid one" || no "abuse: valid redeem after failed ones: $s in $((SECONDS - t0)) s"
# (That login replaced t6, the notes login of the same Nextcloud login.)
t6=$(awk -v n="$CK" '$6==n{print $7}' "$tmp/jar2")
unthrottle; sql "DELETE FROM *P*note4all_tokens WHERE kind <> 'token'"
code1() { c "${SES[@]}" "$NC/$A/" | sed -n 's/.*name="code" value="\([0-9a-f]*\)".*/\1/p'; }
n=0; for i in $(seq 1 30); do k=$(code1); [[ ${#k} == 64 ]] && n=$((n+1)); done
b=$(c "${SES[@]}" -w '\n%{http_code}' "$NC/$A/")
[[ $n == 30 && -z $(sed -n 's/.*name="code" value="\([0-9a-f]*\)".*/\1/p' <<<"$b") && $(tail -1 <<<"$b") == 429 ]] \
	&& ok "abuse: issuing codes limited per user ($n, then 429)" || no "abuse: issuing not limited ($n codes, then $(tail -1 <<<"$b"))"
sql "DELETE FROM *P*note4all_tokens WHERE kind <> 'token'"
# Opening the app again from the same Nextcloud login replaces that login's notes token (same browser), so frequent
# openings never fill the per-user limit; notes tokens of ended Nextcloud logins do not count either.
nclogin AUTH "$tmp/re"; n=0; first=""; last=""
for i in $(seq 1 21); do t=$(tok2 -b "$tmp/re" -c "$tmp/re"); sql "DELETE FROM *P*note4all_tokens WHERE kind <> 'token'"; [[ ${#t} == 64 ]] && n=$((n+1)); [[ -z $first ]] && first=$t; last=$t; done
[[ $n == 21 && $(pass -b "$CK=$first") == 401 && $(pass -b "$CK=$last") == 207 && $(pass -b "$CK=$t6") == 207 ]] \
	&& ok "abuse: opening again from the same Nextcloud login replaces its notes login ($n of 21)" \
	|| no "abuse: reopening: $n of 21, first $(pass -b "$CK=$first"), last $(pass -b "$CK=$last"), other $(pass -b "$CK=$t6")"
now=$(date +%s)
sql "INSERT INTO *P*note4all_tokens (kind, uid, hash, origin, issuer, created, expires, last_used, parent) SELECT 'token', '$NC_USER', lower(hex(randomblob(32))), 'fake', NULL, $now, $now + 3600, $now, 2000000000 + i FROM (WITH RECURSIVE r(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM r WHERE i < 20) SELECT i FROM r)"
nclogin AUTH "$tmp/ab"; t=$(tok2 -b "$tmp/ab" -c "$tmp/ab")
[[ ${#t} == 64 && $(pass -b "$CK=$t") == 207 ]] && ok "abuse: notes logins of ended Nextcloud logins do not count" || no "abuse: dead logins count (${#t})"
sql "DELETE FROM *P*note4all_tokens WHERE origin = 'fake' OR kind <> 'token'"
# 20 logins in use (bound to another living Nextcloud login of the user).
nclogin AUTH "$tmp/fk"; c -b "$tmp/fk" -o /dev/null "$NC/index.php/csrftoken"
sql "INSERT INTO *P*note4all_tokens (kind, uid, hash, origin, issuer, created, expires, last_used, parent) SELECT 'token', '$NC_USER', lower(hex(randomblob(32))), 'fake', NULL, $now, $now + 3600, $now, (SELECT max(id) FROM *P*authtoken WHERE uid = '$NC_USER') FROM (WITH RECURSIVE r(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM r WHERE i < 20) SELECT i FROM r)"
nclogin AUTH "$tmp/ab"
t8=$(tok2 -b "$tmp/ab" -c "$tmp/ab")
[[ -z $t8 && $(pass -b "$CK=$t6") == 207 ]] && ok "abuse: a 21st login does not push out logins in use (refused instead)" || no "abuse: eviction (new ${#t8}, old $(pass -b "$CK=$t6"))"
sql "UPDATE *P*note4all_tokens SET last_used = $now - 2 * 86400 WHERE origin = 'fake'"
t9=$(tok2 -b "$tmp/ab" -c "$tmp/ab")
[[ -n $t9 && $(pass -b "$CK=$t9") == 207 && $(pass -b "$CK=$t6") == 207 ]] && ok "abuse: logins unused for a day make room" || no "abuse: no room after aging (${#t9})"
sql "DELETE FROM *P*note4all_tokens WHERE origin = 'fake' OR kind <> 'token'"
# 3l Secrets never in stack traces (logged exceptions carry arguments).
r=$(docker exec -u www-data "$C" php -r 'require "/var/www/html/custom_apps/note4all/lib/Service/Tokens.php"; $o=[];
	foreach ((new ReflectionClass("OCA\\Note4All\\Service\\Tokens"))->getMethods() as $m) foreach ($m->getParameters() as $p)
		if (in_array($p->getName(), ["code","token","secret"], true)) $o[] = $m->getName()."(\$".$p->getName().")=".(count($p->getAttributes("SensitiveParameter")) ? "ok" : "MISSING");
	echo implode(" ", $o);')
[[ -n $r && $r != *MISSING* ]] && ok "secrets: code/token parameters are #[SensitiveParameter]" || no "secrets: $r"
# 3i Admin settings: only valid, trusted, second addresses.
save() { post ADM -o /dev/null -D - --data-urlencode "notes_origin=$1" --data-urlencode "shared_origin=${2:-}" "$NC/$A/settings" | tr -d '\r' | grep -i '^location:'; sleep 4; }
[[ $(save 'https://notes.example.invalid') == *n4a=untrusted* ]] && ok "settings: host not in trusted_domains refused" || no "settings: untrusted"
[[ $(save "$NOTES/path") == *n4a=invalid* ]] && ok "settings: address with path refused" || no "settings: with path"
[[ $(save "javascript:alert(1)") == *n4a=invalid* ]] && ok "settings: not http(s) refused" || no "settings: scheme"
[[ $(save "$NC") == *n4a=same* ]] && ok "settings: the Nextcloud address itself refused" || no "settings: same address"
[[ $(save "$NOTESH") == *n4a=insecure* ]] && ok "settings: http notes address refused (only https)" || no "settings: http notes address accepted"
NOTESS="https://${NOTES#*://}"
[[ $(save "$NOTESS") == *n4a=saved* && $(get_cfg notes_origin) == "$NOTESS" && $(get_cfg main_origin) == "$NC" ]] && ok "settings: valid address saved (with the Nextcloud address)" || no "settings: save"
set_cfg notes_origin "$NOTES"
[[ $(post AUTH -o /dev/null -w '%{http_code}' --data-urlencode "notes_origin=$NOTES" "$NC/$A/settings") != 303 ]] && ok "settings: users cannot change them" || no "settings: user saved"
b=$(c "${ADM[@]}" "$NC/index.php/settings/admin/note4all")
grep -q 'name="notes_origin"' <<<"$b" && grep -q 'name="shared_origin"' <<<"$b" && ok "settings: admin page with both fields" || no "settings: admin page"

echo "$( [[ $fail == 0 ]] && echo done || echo FAILED )"
exit $fail
