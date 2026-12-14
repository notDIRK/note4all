#!/bin/bash
# HTTP checks of the Nextcloud app against a test instance.
# Usage: NC=http://127.0.0.1:8181 ENVFILE=<file with NC_USER/NC_PASS> tests/check-http.sh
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

# 2b Bridge: config for the web app (user, DAV folder, CSRF token) and our script before the app bundle.
grep -q '<meta name="nd-config"' <<<"$body" && ok "index has nd-config" || no "index lacks nd-config"
grep -q "&quot;user&quot;:&quot;$NC_USER&quot;" <<<"$body" && ok "nd-config has user" || no "nd-config lacks user"
grep -q '&quot;token&quot;:&quot;[^&]' <<<"$body" && ok "nd-config has token" || no "nd-config lacks token"
b=$(grep -n 'nd/bridge.js' <<<"$body" | cut -d: -f1); a=$(grep -n 'app.bundle.js' <<<"$body" | cut -d: -f1)
[[ -n $b && -n $a && $b -lt $a ]] && ok "bridge loads before app" || no "bridge order ($b/$a)"
h=$(hdr "${AUTH[@]}" "$BASE/web/nd/bridge.js")
grep -qi '^HTTP/[0-9.]* 200' <<<"$h" && grep -qi '^content-type: text/javascript' <<<"$h" && ok "bridge.js served" || no "bridge.js: $(head -1 <<<"$h")"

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
	b=$(sha256sum "$src/4df5e7af1d8a6b183755.wasm" | cut -c1-16)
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

exit $fail
