#!/bin/bash
# HTTP checks of the Nextcloud app against a test instance, with the web app on the Nextcloud address (shared
# origin, admin opt-in; the notes address: tests/check-origin.sh).
# Usage: [CONTAINER=nc-v33] NC=http://127.0.0.1:8181 ENVFILE=<file with NC_USER/NC_PASS> tests/check-http.sh
# With CONTAINER the check switches the app to the shared origin and the web app on itself (occ, after checking it
# off); without, both must be set already.
# The password is read from ENVFILE and never printed.
set -u
REPO=$(cd "$(dirname "$0")/.." && pwd)
NC=${NC:-http://127.0.0.1:8181}
. "${ENVFILE:?ENVFILE missing}"
BASE="$NC/index.php/apps/note4all"
AUTH=(-u "$NC_USER:$NC_PASS")
fail=0
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; fail=1; }
hdr() { curl -s -o /dev/null -D - "$@" | tr -d '\r'; }
status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
if [[ -n ${CONTAINER:-} ]]; then
	docker exec -u www-data "$CONTAINER" php occ config:app:delete note4all notes_origin >/dev/null
	docker exec -u www-data "$CONTAINER" php occ config:app:set note4all shared_origin --value=yes >/dev/null
	# 0 The Joplin web app behind the admin switch (0.6, off by default): off, nothing of it answers, the entry explains.
	docker exec -u www-data "$CONTAINER" php occ config:app:delete note4all webapp_enabled >/dev/null
	sleep 4 # Nextcloud's local cache of app config (3 s)
	e=$(curl -s "${AUTH[@]}" "$BASE/")
	grep -q 'id="n4a-notice-webapp-off"' <<<"$e" && ok "web app off: the entry explains it" || no "web app off: entry ${e:0:200}"
	curl -s "${AUTH[@]}" "$BASE/web/" | grep -q 'app.bundle.js' && no "web app off: web/ serves the web app" || ok "web app off: no web app at web/"
	[[ $(status "${AUTH[@]}" "$BASE/web/app.bundle.js") == 404 ]] && ok "web app off: its files are not served" || no "web app off: app.bundle.js served"
	[[ $(status "${AUTH[@]}" -X PROPFIND -H 'X-Note4ALL: 1' -H 'Depth: 0' "$BASE/dav/") == 403 ]] && ok "web app off: the sync passthrough refuses" || no "web app off: passthrough open"
	curl -s "${AUTH[@]}" "$BASE/web/serviceWorker.bundle.js" | grep -q 'registration.unregister' && ok "web app off: an old service worker removes itself" || no "web app off: service worker not retired"
	docker exec -u www-data "$CONTAINER" php occ config:app:set note4all webapp_enabled --value=yes >/dev/null
	sleep 4
fi


# 1 Logged out: the app is not public; Nextcloud sends to its login page.
s=$(status "$BASE/web/")
[[ $s == 302 || $s == 303 || $s == 401 ]] && ok "logged out -> $s" || no "logged out gives $s (want login redirect)"

# 2 Entry page: HTML, our CSP (wasm + workers), no Nextcloud nonce-only policy.
h=$(hdr "${AUTH[@]}" "$BASE/web/")
grep -qi '^HTTP/[0-9.]* 200' <<<"$h" && ok "index 200" || no "index not 200: $(head -1 <<<"$h")"
grep -qi '^content-type: text/html' <<<"$h" && ok "index text/html" || no "index content-type"
csp=$(grep -i '^content-security-policy:' <<<"$h")
grep -q "'wasm-unsafe-eval'" <<<"$csp" && ok "csp wasm" || no "csp lacks wasm-unsafe-eval"
grep -q "worker-src[^;]*blob:" <<<"$csp" && ok "csp worker blob" || no "csp worker-src blob missing"
grep -q "nonce-" <<<"$csp" && no "csp still has Nextcloud nonce" || ok "csp is ours"
body=$(curl -s "${AUTH[@]}" "$BASE/web/")
grep -q 'app.bundle.js' <<<"$body" && ok "index is the web app" || no "index body is not the web app"

# 2b Bridge: config for the web app (user, sync folder, passthrough; no CSRF token) and our script before the app bundle.
grep -q '<meta name="nd-config"' <<<"$body" && ok "index has nd-config" || no "index lacks nd-config"
grep -q "&quot;user&quot;:&quot;$NC_USER&quot;" <<<"$body" && ok "nd-config has user" || no "nd-config lacks user"
grep -q '&quot;passUrl&quot;:&quot;[^&]*/apps/note4all/dav/&quot;' <<<"$body" && ok "nd-config has the sync passthrough" || no "nd-config lacks passUrl"
grep -qi 'token' <<<"$(grep -o '<meta name="nd-config"[^>]*>' <<<"$body")" && no "nd-config carries a token" || ok "nd-config carries no token"
cfgmeta=$(grep -o '<meta name="nd-config"[^>]*>' <<<"$body")
grep -q '&quot;warning&quot;:&quot;Note4ALL ' <<<"$cfgmeta" && ok "nd-config has the shared-origin warning" || no "nd-config lacks the warning text"
# The warning in the user's language (the settings pages: tests/check-l10n.py): English and German accounts.
if [[ -n ${CONTAINER:-} ]]; then
	ulang=$(docker exec -u www-data "$CONTAINER" php occ user:setting "$NC_USER" core lang 2>/dev/null)
	for lw in 'en|Note4ALL runs on the Nextcloud address' 'de|Note4ALL läuft auf der Nextcloud-Adresse'; do
		docker exec -u www-data "$CONTAINER" php occ user:setting "$NC_USER" core lang "${lw%%|*}" >/dev/null
		m=$(curl -s "${AUTH[@]}" "$BASE/web/" | grep -o '<meta name="nd-config"[^>]*>')
		grep -q "&quot;warning&quot;:&quot;${lw#*|}" <<<"$m" && ok "warning in the account's language (${lw%%|*})" || no "warning not in ${lw%%|*}: ${m:0:300}"
	done
	if [[ -n $ulang ]]; then docker exec -u www-data "$CONTAINER" php occ user:setting "$NC_USER" core lang "$ulang" >/dev/null
	else docker exec -u www-data "$CONTAINER" php occ user:setting --delete "$NC_USER" core lang >/dev/null; fi
fi
b=$(grep -n 'nd/bridge.js' <<<"$body" | cut -d: -f1); a=$(grep -n 'app.bundle.js' <<<"$body" | cut -d: -f1)
[[ -n $b && -n $a && $b -lt $a ]] && ok "bridge loads before app" || no "bridge order ($b/$a)"
h=$(hdr "${AUTH[@]}" "$BASE/web/nd/bridge.js")
grep -qi '^HTTP/[0-9.]* 200' <<<"$h" && grep -qi '^content-type: text/javascript' <<<"$h" && ok "bridge.js served" || no "bridge.js: $(head -1 <<<"$h")"

# 2c Containment: a script injected into the web app must not reach the rest of the Nextcloud session
#    (tests/check-isolation.js proves it in a browser). Network only to the web app and the sync passthrough,
#    no same-origin frames, workers only the app's worker scripts, no forms, no object/embed, no framing.
directive() { sed -n "s/.*[:;] *$1 \([^;]*\).*/\1/p" <<<"$2"; }
words() { tr ' ' '\n' <<<"$1" | grep -v '^$' | sort | tr '\n' ' '; }
W1="$NC/index.php/apps/note4all/web/"; W2="$NC/apps/note4all/web/"
P1="$NC/index.php/apps/note4all/dav/"; P2="$NC/apps/note4all/dav/"
[[ $(words "$(directive connect-src "$csp")") == "$(words "$W1 $W2 $P1 $P2 blob: data:")" ]] \
	&& ok "csp connect-src = web app + passthrough only" || no "csp connect-src: $(directive connect-src "$csp")"
# Same-origin frames: only the frame document (sandbox-frame.html, sandboxed by its own policy, see 14).
FR="${W1}sandbox-frame.html ${W2}sandbox-frame.html"
for d in frame-src child-src; do
	[[ $(words "$(directive $d "$csp")") == "$(words "blob: data: about: $FR")" ]] && ok "csp $d: no same-origin URL but the frame document" || no "csp $d: $(directive $d "$csp")"
done
wk=""; for f in serviceWorker.bundle.js 528.bundle.js 665.bundle.js 804.bundle.js; do wk="$wk $W1$f $W2$f"; done
[[ $(words "$(directive worker-src "$csp")") == "$(words "$wk blob:")" ]] && ok "csp worker-src = the worker scripts" || no "csp worker-src: $(directive worker-src "$csp")"
[[ $(words "$(directive default-src "$csp")") == "$(words "$W1 $W2")" ]] && ok "csp default-src = web app" || no "csp default-src: $(directive default-src "$csp")"
for d in form-action object-src frame-ancestors; do
	[[ $(directive $d "$csp") == "'none'" ]] && ok "csp $d 'none'" || no "csp $d: $(directive $d "$csp")"
done
grep -qi '^cross-origin-opener-policy: same-origin' <(hdr "${AUTH[@]}" "$BASE/web/") && ok "index COOP same-origin" || no "index lacks COOP same-origin"
# Every answer of the app carries the same policy; answers that are not HTML pages or worker scripts are sandboxed.
# Exceptions: the info page allows its own inline script by hash, the frame document has its own policy (14).
want=${csp#*: }
jhash="'sha256-$(curl -s "${AUTH[@]}" "$BASE/web/just-one-client.html" | python3 -I -c 'import sys,re,hashlib,base64; print(base64.b64encode(hashlib.sha256(re.findall(r"<script>(.*?)</script>", sys.stdin.read(), re.S)[0].encode()).digest()).decode())')'"
wantj=$(sed "s|'wasm-unsafe-eval';|'wasm-unsafe-eval' $jhash;|" <<<"$want")
gotj=$(hdr "${AUTH[@]}" "$BASE/web/just-one-client.html" | grep -i '^content-security-policy:'); gotj=${gotj#*: }
[[ $gotj == "$wantj" && $wantj != "$want" ]] && ok "web/just-one-client.html: app policy + hash of its inline script" || no "web/just-one-client.html: policy ${gotj:0:80}…"
fh=$(hdr "${AUTH[@]}" "$BASE/web/sandbox-frame.html")
fcsp=$(grep -i '^content-security-policy:' <<<"$fh") # whole header line (directive() needs the separator before the first one)
for p in "web/ html" "web/closed.html html" "web/n4a-missing.html other" "web/n4a-missing.js other" \
         "web/serviceWorker.bundle.js worker" "web/528.bundle.js worker" "web/665.bundle.js worker" "web/804.bundle.js worker" \
         "web/index.css other" "web/manifest.json other" "web/4df5e7af1d8a6b183755.wasm other" "web/icons/icon-192.png other" \
         "web/icons/icon-vector-large.svg other" "web/1fcc36272ea3e53d0031.ttf other" "web/app.bundle.js.LICENSE.txt other" \
         "web/nd/bridge.js other" "web/pluginAssets/katex/fonts/KaTeX_Main-Regular.woff2 other" "n4a-unknown-route other" "dav/ other"; do
	set -- $p
	got=$(hdr "${AUTH[@]}" "$BASE/$1" | grep -i '^content-security-policy:'); got=${got#*: }
	case $2 in
		other) [[ $got == "$want; sandbox" ]] && ok "$1: app policy + sandbox" || no "$1: policy ${got:0:80}…" ;;
		*) [[ $got == "$want" ]] && ok "$1: app policy" || no "$1: policy ${got:0:80}…" ;;
	esac
done
sw=$(curl -s "${AUTH[@]}" "$BASE/web/serviceWorker.bundle.js")
[[ $(head -1 <<<"$sw") == "self.N4A_CSP = \"$want\";" ]] && ok "service worker carries the app policy" || no "service worker: $(head -c 80 <<<"$sw")"
grep -q 'e.respondWith(n4aStamp(' <<<"$sw" && ok "service worker is patched (policy on every answer)" || no "service worker not patched"
# After an app update a running, isolated page keeps running (no reload on "updatefound"; the reload hung, update test).
[[ $(sed -n 4p <<<"$sw") == *"if (type === 'updatefound')"*"keeps running"* ]] && ok "service worker script: a running page does not reload for a new worker" || no "service worker script: no update guard"
# Pages with their own policy: the service worker stamps them with that one, not with the app policy (which would
# block the info page's script and the frame document's inline scripts).
pages=$(sed -n 2p <<<"$sw")
want_pages=$(python3 -I -c 'import json,sys; print("self.N4A_CSP_PAGES = " + json.dumps({"just-one-client.html": sys.argv[1], "sandbox-frame.html": sys.argv[2]}, separators=(",", ":")) + ";")' "$gotj" "${fcsp#*: }")
[[ $pages == "$want_pages" ]] && ok "service worker carries the page policies (info page, frame document)" || no "service worker page policies: ${pages:0:80}"
grep -q 'N4A_CSP_PAGES\[' <<<"$sw" && ok "service worker stamps pages with their own policy" || no "service worker does not use the page policies"

# 2d Sync passthrough: only the user's sync folder, only Joplin's WebDAV methods, own CSRF header.
PD="$BASE/dav"; X=(-H 'X-Note4ALL: 1'); XP=("${X[@]}" -H 'Content-Type: application/octet-stream') # uploads as the bridge sends them
curl -s -o /dev/null "${AUTH[@]}" -X MKCOL "$NC/remote.php/dav/files/$NC_USER/Joplin/" # sync folder (CI has none yet)
code() { curl -s -o /dev/null -w '%{http_code}' "${AUTH[@]}" "$@"; }
[[ $(code "${X[@]}" -X PROPFIND -H 'Depth: 0' "$PD/") == 207 ]] && ok "passthrough PROPFIND 207" || no "passthrough PROPFIND"
hrefs=$(curl -s "${AUTH[@]}" "${X[@]}" -X PROPFIND -H 'Depth: 1' "$PD/" | grep -o '<d:href>[^<]*' | sed 's/<d:href>//')
[[ -n $hrefs ]] && ! grep -qv "^/remote.php/dav/files/$NC_USER/Joplin/" <<<"$hrefs" && ok "passthrough hrefs = Nextcloud WebDAV of the sync folder" || no "passthrough hrefs: $(head -2 <<<"$hrefs")"
[[ $(code -X PROPFIND -H 'Depth: 0' "$PD/") == 412 ]] && ok "passthrough without app header 412" || no "passthrough without app header"
[[ $(code "${X[@]}" -H 'Sec-Fetch-Site: cross-site' -X PROPFIND -H 'Depth: 0' "$PD/") == 403 ]] && ok "passthrough cross-site 403" || no "passthrough cross-site"
[[ $(code "${X[@]}" -X PROPFIND -H 'Depth: infinity' "$PD/") == 403 ]] && ok "passthrough Depth infinity 403" || no "passthrough Depth infinity"
dest="$NC/remote.php/dav/files/$NC_USER/n4a-http-probe-out.txt"
for m in MOVE COPY PROPPATCH REPORT LOCK POST; do
	s=$(code "${X[@]}" -X $m -H "Destination: $dest" -H 'Overwrite: T' "$PD/info.json")
	[[ $s == 4?? ]] && ok "passthrough $m refused ($s)" || no "passthrough $m gives $s"
done
for t in '%2e%2e/' 'n4a%2F..%2F' 'a%20b' '.%2e/x' 'x/%2e%2e/%2e%2e/'; do
	s=$(code "${X[@]}" --path-as-is -X PROPFIND -H 'Depth: 0' "$PD/$t")
	[[ $s == 4?? ]] && ok "passthrough path $t refused ($s)" || no "passthrough path $t gives $s"
done
s=$(code "${X[@]}" --path-as-is -X PROPFIND -H 'Depth: 0' "$PD/../web/")
[[ $s != 207 ]] && ok "passthrough ../ leaves the passthrough ($s)" || no "passthrough ../ gives 207"
probe="$PD/n4a-http-probe/"; f="${probe}n.md"
[[ $(code "${X[@]}" -X MKCOL "$probe") == 201 ]] && ok "passthrough MKCOL 201" || no "passthrough MKCOL"
[[ $(code "${X[@]}" -X MKCOL "$probe") == 405 ]] && ok "passthrough MKCOL existing 405" || no "passthrough MKCOL existing"
[[ $(code "${XP[@]}" -X PUT --data-binary 'n4a probe 1' "$f") == 201 ]] && ok "passthrough PUT new 201" || no "passthrough PUT new"
[[ $(code "${XP[@]}" -X PUT --data-binary 'n4a probe 2' "$f") == 204 ]] && ok "passthrough PUT existing 204" || no "passthrough PUT existing"
[[ $(curl -s "${AUTH[@]}" "$NC/remote.php/dav/files/$NC_USER/Joplin/n4a-http-probe/n.md") == 'n4a probe 2' ]] \
	&& [[ $(curl -s "${AUTH[@]}" "${X[@]}" "$f") == 'n4a probe 2' ]] && ok "passthrough GET = Nextcloud file" || no "passthrough GET/PUT content"
[[ $(code "${XP[@]}" -X PUT --data-binary 'x' "$PD/n4a-no-such-dir/n.md") == 409 ]] && ok "passthrough PUT without parent 409" || no "passthrough PUT without parent"
[[ $(code "${X[@]}" -X DELETE "$f") == 204 && $(code "${X[@]}" -X DELETE "$probe") == 204 ]] && ok "passthrough DELETE 204" || no "passthrough DELETE"
[[ $(code "${X[@]}" -X DELETE "$PD/") == 403 ]] && ok "passthrough never deletes the sync folder" || no "passthrough DELETE root"
[[ $(code "$dest") == 404 ]] && ok "nothing written outside the sync folder" || no "file outside the sync folder exists"
# A new account has no sync folder yet; Joplin's first write is MKCOL locks/ (it never creates the folder itself):
# the passthrough creates the sync folder, else the web app's first sync fails (MKCOL locks/ 404).
if [[ -n ${CONTAINER:-} ]]; then
	FU=n4a-http-fresh; FP="N4a-$(head -c 18 /dev/urandom | base64 | tr -dc A-Za-z0-9)"
	docker exec -u www-data "$CONTAINER" php occ user:delete "$FU" >/dev/null 2>&1
	docker exec -u www-data -e OC_PASS="$FP" "$CONTAINER" php occ user:add --password-from-env "$FU" >/dev/null
	fc() { curl -s -o /dev/null -w '%{http_code}' -u "$FU:$FP" "$@"; }
	s0=$(fc -X PROPFIND -H 'Depth: 0' "$NC/remote.php/dav/files/$FU/Joplin/")
	s1=$(fc "${X[@]}" -X MKCOL "$PD/locks/")
	s2=$(fc -X PROPFIND -H 'Depth: 0' "$NC/remote.php/dav/files/$FU/Joplin/locks/")
	[[ $s0 == 404 && $s1 == 201 && $s2 == 207 ]] && ok "passthrough: first MKCOL of a new account creates the sync folder" \
		|| no "passthrough: new account, folder $s0, MKCOL locks/ $s1, locks/ then $s2"
	s3=$(fc "${XP[@]}" -X PUT --data-binary 'x' "$PD/n4a-no-such-dir/n.md")
	[[ $s3 == 409 ]] && ok "passthrough: PUT still needs its parent (409)" || no "passthrough: PUT without parent $s3"
	docker exec -u www-data "$CONTAINER" php occ user:delete "$FU" >/dev/null
fi

# 3 Redirect from app root to /web/ (relative paths need the trailing slash).
s=$(status "${AUTH[@]}" "$BASE/")
loc=$(hdr "${AUTH[@]}" "$BASE/" | grep -i '^location:')
[[ $s == 30[1-8] && $loc == */web/ ]] && ok "root redirects to web/" || no "root: $s $loc"

# 4 MIME types of assets the web server would not serve by itself.
for pair in "4df5e7af1d8a6b183755.wasm application/wasm" "1fcc36272ea3e53d0031.ttf font/ttf" \
            "manifest.json application/json" "app.bundle.js text/javascript" "index.css text/css" \
            "just-one-client.html text/html" "icons/icon-192.png image/png" \
            "pluginAssets/katex/fonts/KaTeX_Main-Regular.woff2 font/woff2"; do
	set -- $pair
	h=$(hdr "${AUTH[@]}" "$BASE/web/$1")
	grep -qi '^HTTP/[0-9.]* 200' <<<"$h" && grep -qi "^content-type: $2" <<<"$h" && ok "$1 $2" \
		|| no "$1: $(head -1 <<<"$h") / $(grep -i '^content-type' <<<"$h")"
done

# 5 Same bytes as the source.
src=${WEBAPP:-}
if [[ -n $src ]]; then
	a=$(curl -s "${AUTH[@]}" "$BASE/web/4df5e7af1d8a6b183755.wasm" | sha256sum | cut -c1-16)
	b=$(gzip -dc "$src/4df5e7af1d8a6b183755~wasm.n4a" | sha256sum | cut -c1-16) # stored compressed (patches/pack-webapp.sh)
	[[ $a == "$b" ]] && ok "wasm bytes identical" || no "wasm bytes differ"
fi

# 6 No way out of the web app folder.
for p in "..%2fappinfo%2finfo.xml" "%2e%2e/appinfo/info.xml" "../../../config/config.php" "..%2f..%2f..%2fconfig%2fconfig.php" "nope.js"; do
	s=$(status "${AUTH[@]}" "$BASE/web/$p")
	body=$(curl -s "${AUTH[@]}" "$BASE/web/$p")
	if grep -q -e '<info' -e 'dbpassword' -e 'instanceid' <<<"$body"; then no "traversal leaks: $p"
	elif [[ $s == 404 || $s == 400 ]]; then ok "blocked $p ($s)"
	else no "$p gives $s"; fi
done

# 7 Logo in Nextcloud: the navigation icon Nextcloud itself announces is our white monochrome logo,
#   app-dark.svg next to it is the dark variant. MARK_MONO is the "4" of logo A (24px variant).
MARK_MONO='M13.5 19v-8l-5 5.5h7'
icon=$(curl -s "${AUTH[@]}" -H 'OCS-APIRequest: true' "$NC/ocs/v2.php/core/navigation/apps?format=json" \
	| python3 -c 'import json,sys; print(next((a["icon"] for a in json.load(sys.stdin)["ocs"]["data"] if a["id"]=="note4all"), ""))' 2>/dev/null)
[[ -n $icon ]] && ok "navigation icon announced ($icon)" || no "navigation icon not announced"
svg=$(curl -s "$NC$icon")
grep -qF "$MARK_MONO" <<<"$svg" && grep -q 'stroke="#fff"' <<<"$svg" && ok "app.svg is logo A, white" || no "app.svg is not logo A (white)"
svg=$(curl -s "$NC${icon%app.svg}app-dark.svg")
grep -qF "$MARK_MONO" <<<"$svg" && grep -q 'stroke="#000"' <<<"$svg" && ok "app-dark.svg is logo A, dark" || no "app-dark.svg is not logo A (dark)"

# 8 Web app icons: favicon, apple-touch-icon and every manifest icon are the Note4ALL logo files of this repo
#   (byte-identical to images/), not the upstream Joplin logo.
same() { # served path, repo file
	[[ -f $REPO/$2 ]] || { no "$1: repo file $2 missing"; return; }
	a=$(curl -s "${AUTH[@]}" "$BASE/web/$1" | sha256sum | cut -c1-16); b=$(sha256sum "$REPO/$2" | cut -c1-16)
	[[ $a == "$b" ]] && ok "$1 = $2" || no "$1 differs from $2"
}
idx=$(curl -s "${AUTH[@]}" "$BASE/web/")
fav=$(grep -o '<link rel="icon" href="[^"]*"' <<<"$idx" | sed 's/.*href="\.\?\/\?//; s/"$//')
ati=$(grep -o '<link rel="apple-touch-icon" href="[^"]*"' <<<"$idx" | sed 's/.*href="\.\?\/\?//; s/"$//')
[[ -n $fav ]] && same "$fav" images/logo.svg || no "index has no favicon link"
[[ -n $ati ]] && same "$ati" "images/webapp-icons/$(basename "$ati")" || no "index has no apple-touch-icon link"
mi=$(curl -s "${AUTH[@]}" "$BASE/web/manifest.json" | python3 -c 'import json,sys; [print(i["src"]) for i in json.load(sys.stdin)["icons"]]' 2>/dev/null)
[[ -n $mi ]] || no "manifest lists no icons"
for src in $mi; do
	src=${src#./}
	[[ $src == *.svg ]] && same "$src" images/logo.svg || same "$src" "images/webapp-icons/$(basename "$src")"
done

# 9 Web server paths: no file of the app may come back from the web server itself (past the app's code)
#   as an active document (HTML, XHTML, SVG/XML with script) without the app's policy. Every file of the app
#   folder is fetched by its direct path (Apache here; tests/check-static.sh does the same with nginx).
active() { # url -> prints a reason if the answer would run as an active document without the policy
	local h b t
	h=$(curl -s -o "$TMPB" -D - --max-filesize 50000000 "$1" | tr -d '\r')
	grep -qi '^HTTP/[0-9.]* 200' <<<"$h" || return 0
	[[ $(grep -i '^content-security-policy:' <<<"$h" | sed 's/^[^:]*: //') == "$want; sandbox" ]] && return 0
	t=$(grep -i '^content-type:' <<<"$h" | sed 's/^[^:]*: *//; s/;.*//' | tr 'A-Z' 'a-z')
	b=$(head -c 4096 "$TMPB" | tr -d '\0' | tr 'A-Z' 'a-z')
	case $t in
		text/html|application/xhtml+xml|multipart/*) echo "$t"; return ;;
		image/svg+xml|*/xml|*+xml|text/xsl) grep -qE '<script|[[:space:]]on[a-z]+=|foreignobject|xml-stylesheet|xhtml|javascript:' <<<"$b" && echo "$t with active content"; return ;;
		'') grep -qE '^[[:space:]]*<' <<<"$b" && echo "no type, looks like markup (browser sniffs)"; return ;;
	esac
}
TMPB=$(mktemp); n=0; bad=0
while IFS= read -r f; do
	rel=${f#"$REPO/app/note4all/"}
	for u in "$NC/custom_apps/note4all/$rel" "$NC/apps/note4all/$rel"; do
		n=$((n+1)); r=$(active "$u")
		[[ -n $r ]] && { bad=$((bad+1)); [[ $bad -le 5 ]] && echo "     active: ${u#"$NC"} ($r)"; }
	done
done < <(find "$REPO/app/note4all" -type f)
[[ $n -gt 0 && $bad == 0 ]] && ok "no app file is an active document by its web server path ($n URLs)" || no "$bad of $n web server paths are active documents"
rm -f "$TMPB"

# 10 Passthrough file names: only names Nextcloud itself accepts, no hidden names except Joplin's folders,
#    never an error page (4xx with the app's policy).
for t in 'n4a-dot.' 'n4a.md.' 'n4a-dot./x' 'n4a-nl%0a' 'n4a-nl%0a/x' 'n4a-cr%0d' '.user.ini' '.ocdata' '.htaccess' 'x.part' 'x.filepart' 'n4a-tab%09'; do
	for m in PUT MKCOL; do
		h=$(curl -s -o /dev/null -D - "${AUTH[@]}" "${XP[@]}" -X $m --data-binary x "$PD/$t" | tr -d '\r')
		s=$(head -1 <<<"$h" | cut -d' ' -f2); got=$(grep -i '^content-security-policy:' <<<"$h"); got=${got#*: }
		[[ $s == 4?? && $got == "$want; sandbox" ]] && ok "passthrough $m name $t refused ($s)" || no "passthrough $m name $t gives $s"
	done
done
[[ -z $(curl -s "${AUTH[@]}" -X PROPFIND -H 'Depth: 1' "$NC/remote.php/dav/files/$NC_USER/Joplin/" | grep -o 'n4a-dot\|n4a\.md\.\|n4a-nl\|n4a-cr\|n4a-tab\|\.user\.ini\|\.ocdata\|x\.part\|x\.filepart') ]] \
	&& ok "no refused name ended up in the sync folder" || no "refused names in the sync folder"
probe="$PD/n4a-http-probe2/"
code "${X[@]}" -X MKCOL "$probe" >/dev/null
for d in .resource .sync .lock locks temp; do
	[[ $(code "${X[@]}" -X MKCOL "$probe$d/") == 201 ]] && ok "passthrough Joplin folder $d allowed" || no "passthrough Joplin folder $d"
done
[[ $(code "${XP[@]}" -X PUT --data-binary x "$probe.resource/0123456789abcdef0123456789abcdef") == 201 ]] && ok "passthrough resource file allowed" || no "passthrough resource file"

# 11 Uploads: never a cut or partial file. The body goes to a temporary file first; only a complete body
#    (length = Content-Length) replaces the target. Other bodies than raw bytes are refused before Nextcloud
#    would read them into memory.
f="${probe}keep.md"
code "${XP[@]}" -X PUT --data-binary 'n4a keep' "$f" >/dev/null
NC_USER=$NC_USER NC_PASS=$NC_PASS python3 -I - "$f" <<'PY2'
import base64, os, socket, sys, time, urllib.parse
u = urllib.parse.urlsplit(sys.argv[1]); a = base64.b64encode(f"{os.environ['NC_USER']}:{os.environ['NC_PASS']}".encode()).decode()
s = socket.create_connection((u.hostname, u.port or 80))
s.sendall(f"PUT {u.path} HTTP/1.1\r\nHost: {u.netloc}\r\nAuthorization: Basic {a}\r\nX-Note4ALL: 1\r\nContent-Type: application/octet-stream\r\nContent-Length: 2000000\r\n\r\nCUT-AFTER-THIS".encode())
time.sleep(1); s.close(); time.sleep(2)
PY2
[[ $(curl -s "${AUTH[@]}" "${X[@]}" "$f") == 'n4a keep' ]] && ok "aborted upload leaves the file as it was" || no "aborted upload changed the file: $(curl -s "${AUTH[@]}" "${X[@]}" "$f" | head -c 30)"
[[ $(code "${XP[@]}" -X PUT -H 'Transfer-Encoding: chunked' --data-binary 'x' "${probe}chunked.md") == 411 ]] && ok "upload without length refused (411)" || no "upload without length accepted"
for ct in 'application/x-www-form-urlencoded' 'application/json' 'multipart/form-data; boundary=x'; do
	[[ $(code "${X[@]}" -X PUT -H "Content-Type: $ct" --data-binary 'a=1' "${probe}ct.md") == 415 ]] && ok "upload as $ct refused (415)" || no "upload as $ct accepted"
done
big=$(mktemp); truncate -s 300M "$big"
s=$(code "${X[@]}" -X PUT -H 'Content-Type: application/x-www-form-urlencoded' --data-binary "@$big" "${probe}big.md")
[[ $s == 415 ]] && ok "300 MB form body refused before reading (415)" || no "300 MB form body gives $s"
rm -f "$big"
if [[ -n ${CONTAINER:-} ]]; then
	occ() { docker exec -u www-data "$CONTAINER" php occ "$@"; }
	old=$(occ user:setting "$NC_USER" files quota 2>/dev/null || true)
	occ user:setting "$NC_USER" files quota "1 MB" >/dev/null
	q=$(mktemp); head -c 3000000 /dev/urandom > "$q"
	s=$(code "${X[@]}" -X PUT -H 'Content-Type: application/octet-stream' --data-binary "@$q" "${probe}quota.bin")
	s2=$(code "${X[@]}" -X PUT -H 'Content-Type: application/octet-stream' --data-binary "@$q" "${probe}keep.md")
	if [[ -n $old ]]; then occ user:setting "$NC_USER" files quota "$old" >/dev/null; else occ user:setting --delete "$NC_USER" files quota >/dev/null; fi
	rm -f "$q"
	[[ $s == 507 && $(code "${X[@]}" "${probe}quota.bin") == 404 ]] && ok "over quota: refused (507), no partial file" || no "over quota: $s, partial file $(code "${X[@]}" "${probe}quota.bin")"
	[[ $s2 == 507 && $(curl -s "${AUTH[@]}" "${X[@]}" "$f") == 'n4a keep' ]] && ok "over quota: existing file unchanged" || no "over quota on existing file: $s2"
else
	echo "SKIP quota (CONTAINER not set)"
fi
c=$(head -c 2100000 /dev/urandom | base64 -w0 | head -c 2100000); tmpf=$(mktemp); printf '%s' "$c" > "$tmpf"
[[ $(code "${X[@]}" -X PUT -H 'Content-Type: application/octet-stream' --data-binary "@$tmpf" "${probe}big2m.md") == 201 ]] \
	&& [[ $(curl -s "${AUTH[@]}" "${X[@]}" "${probe}big2m.md" | sha256sum) == "$(sha256sum < "$tmpf")" ]] && ok "2 MB upload complete and identical" || no "2 MB upload"
rm -f "$tmpf"
curl -s -o /dev/null "${AUTH[@]}" -X DELETE "$NC/remote.php/dav/files/$NC_USER/Joplin/n4a-http-probe2/"

# 12 Answers to other methods (405) and errors carry the app's policy too.
for u in "$BASE/web/" "$BASE/web/index.css" "$PD/" "$PD/info.json"; do
	for m in OPTIONS POST PATCH; do
		h=$(curl -s -o /dev/null -D - "${AUTH[@]}" -X $m "$u" | tr -d '\r')
		got=$(grep -i '^content-security-policy:' <<<"$h"); got=${got#*: }
		[[ $got == "$want; sandbox" ]] && ok "$m ${u#"$BASE/"}: app policy ($(head -1 <<<"$h" | cut -d' ' -f2))" || no "$m ${u#"$BASE/"}: $(head -1 <<<"$h" | cut -d' ' -f2) ${got:0:50}"
	done
done

# 13a Images and media only from the web app path (plus data:, blob: and external https: images): with 'self' a
#     script could draw any image of the user's Nextcloud into a canvas and read it.
[[ $(words "$(directive img-src "$csp")") == "$(words "$W1 $W2 data: blob: https:")" ]] && ok "csp img-src = web app + data/blob/https" || no "csp img-src: $(directive img-src "$csp")"
[[ $(words "$(directive media-src "$csp")") == "$(words "$W1 $W2 data: blob: https:")" ]] && ok "csp media-src = web app + data/blob/https" || no "csp media-src: $(directive media-src "$csp")"

# 13 Scripts, styles and fonts only from the web app path (not other Nextcloud scripts such as /core/js).
#    Scripts: no 'unsafe-inline', no 'unsafe-eval', no blob:/data: (a second layer against injected script, as
#    Nextcloud's own pages have); the frames that need inline script and eval load the frame document (14).
[[ $(words "$(directive script-src "$csp")") == "$(words "$W1 $W2 'wasm-unsafe-eval'")" ]] && ok "csp script-src = web app, no inline, no eval" || no "csp script-src: $(directive script-src "$csp")"
[[ $(words "$(directive style-src "$csp")") == "$(words "$W1 $W2 'unsafe-inline' blob: data:")" ]] && ok "csp style-src = web app" || no "csp style-src: $(directive style-src "$csp")"
[[ $(words "$(directive font-src "$csp")") == "$(words "$W1 $W2 data: blob:")" ]] && ok "csp font-src = web app" || no "csp font-src: $(directive font-src "$csp")"

# 14 Frame document (note viewer, editors, attachment viewer): inline scripts and eval, but only sandboxed
#    (opaque origin, no Nextcloud session), also when opened directly; framed only by the app's own pages.
grep -qi '^HTTP/[0-9.]* 200' <<<"$fh" && grep -qi '^content-type: text/html' <<<"$fh" && ok "frame document served" || no "frame document: $(head -1 <<<"$fh")"
fb=$(curl -s "${AUTH[@]}" "$BASE/web/sandbox-frame.html")
# Its one script is inline (as an opaque document it could load no file of the app under the embedder policy).
[[ $(grep -c '<script' <<<"$fb") == 1 ]] && grep -q "kind !== 'sandbox-frame-init'" <<<"$fb" && ! grep -q '<script src' <<<"$fb" \
	&& ok "frame document: only its own inline loader script" || no "frame document body"
grep -qi '^cross-origin-embedder-policy: require-corp' <<<"$fh" && ok "frame document COEP require-corp (embeddable in the isolated app)" || no "frame document lacks COEP"
[[ $(words "$(directive script-src "$fcsp")") == "$(words "$W1 $W2 'unsafe-eval' 'unsafe-inline' 'wasm-unsafe-eval' blob: data:")" ]] && ok "frame csp script-src" || no "frame csp script-src: $(directive script-src "$fcsp")"
[[ $(words "$(directive sandbox "$fcsp")") == "$(words "allow-scripts allow-modals allow-popups allow-popups-to-escape-sandbox allow-top-navigation allow-downloads")" ]] \
	&& ok "frame csp sandbox (no allow-same-origin)" || no "frame csp sandbox: $(directive sandbox "$fcsp")"
[[ $(directive frame-ancestors "$fcsp") == "'self'" ]] && ok "frame csp frame-ancestors 'self'" || no "frame csp frame-ancestors: $(directive frame-ancestors "$fcsp")"
for d in default-src connect-src img-src media-src font-src style-src worker-src frame-src form-action object-src base-uri; do
	[[ $(directive $d "$fcsp") == "$(directive $d "$csp")" ]] && ok "frame csp $d as the app's" || no "frame csp $d: $(directive $d "$fcsp")"
done
grep -qi '^cross-origin-opener-policy: same-origin' <<<"$fh" && ok "frame document COOP same-origin" || no "frame document lacks COOP"
# Offline: the service worker does not answer sandboxed frames, so the app loads the frame document under a versioned
# URL (first 16 hex digits of its SHA-256) that the browser may cache for good; any other URL is not cached.
fv=$(curl -s "${AUTH[@]}" "$BASE/web/sandbox-frame.html" | sha256sum | cut -c1-16)
grep -qi '^cache-control: private, max-age=31536000, immutable' <(hdr "${AUTH[@]}" "$BASE/web/sandbox-frame.html?v=$fv") \
	&& ok "frame document under its versioned URL cached for good" || no "frame document ?v=$fv not cacheable"
for q in "" "?v=0000000000000000"; do
	grep -qi '^cache-control: no-cache' <(hdr "${AUTH[@]}" "$BASE/web/sandbox-frame.html$q") && ok "frame document '$q' not cached" || no "frame document '$q' cacheable"
done
curl -s "${AUTH[@]}" "$BASE/web/app.bundle.js" | grep -q "sandbox-frame.html?v=$fv#" && ok "app bundle loads the frame document's current version" || no "app bundle does not load sandbox-frame.html?v=$fv"
grep -q 'event.data.token !== token' <<<"$fb" && grep -q 'event.source !== creator' <<<"$fb" && ok "frame loader checks sender and token" || no "frame loader without sender/token check"

exit $fail
