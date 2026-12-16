#!/bin/bash
# Web server check without Apache rules: nginx serves the app folder as Nextcloud's nginx configuration does
# for files that exist (try_files $uri, mime.types, default_type application/octet-stream; .htaccess is ignored).
# No file of the app may come back as an active document (HTML, XHTML, SVG/XML with script, or markup the
# browser would sniff), because such a document would run in the Nextcloud origin without the app's policy.
# Usage: tests/check-static.sh   (needs docker and the image nginxinc/nginx-unprivileged:stable-alpine)
set -u
cd "$(dirname "$0")/.."
IMG=${NGINX_IMAGE:-nginxinc/nginx-unprivileged:stable-alpine}
C=note4all-static-$$
P=${STATIC_PORT:-18089}
fail=0
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; fail=1; }
T=$(mktemp -d)
trap 'docker rm -f "$C" >/dev/null 2>&1; rm -rf "$T"' EXIT
cat > "$T/default.conf" <<'EOF'
server {
	listen 8080;
	root /srv;
	location / { try_files $uri =404; }
}
EOF
docker run -d --rm --name "$C" -p "127.0.0.1:$P:8080" -v "$PWD/app/note4all:/srv/custom_apps/note4all:ro" \
	-v "$T/default.conf:/etc/nginx/conf.d/default.conf:ro" "$IMG" >/dev/null || { no "nginx did not start"; exit 1; }
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$P/" && break; sleep 0.2; done

active() { # url -> prints a reason if the answer would run as an active document
	local h b t
	h=$(curl -s -o "$T/b" -D - "$1" | tr -d '\r')
	grep -qi '^HTTP/[0-9.]* 200' <<<"$h" || { echo "not served: $(head -1 <<<"$h")"; return; }
	t=$(grep -i '^content-type:' <<<"$h" | sed 's/^[^:]*: *//; s/;.*//' | tr 'A-Z' 'a-z')
	b=$(head -c 4096 "$T/b" | tr -d '\0' | tr 'A-Z' 'a-z')
	case $t in
		text/html|application/xhtml+xml|multipart/*) echo "$t" ;;
		image/svg+xml|*/xml|*+xml|text/xsl) grep -qE '<script|[[:space:]]on[a-z]+=|foreignobject|xml-stylesheet|xhtml|javascript:' <<<"$b" && echo "$t with active content" ;;
		'') grep -qE '^[[:space:]]*<' <<<"$b" && echo "no type, looks like markup (browser sniffs)" ;;
	esac
}
n=0; bad=0
while IFS= read -r f; do
	rel=${f#app/note4all/}
	n=$((n+1)); r=$(active "http://127.0.0.1:$P/custom_apps/note4all/$rel")
	[[ $r == 'not served'* ]] && { no "$rel $r"; continue; }
	[[ -n $r ]] && { bad=$((bad+1)); [[ $bad -le 5 ]] && echo "     active: $rel ($r)"; }
done < <(find app/note4all -type f ! -name .htaccess)
[[ $n -gt 0 && $bad == 0 ]] && ok "nginx: no app file is an active document ($n files)" || no "nginx: $bad of $n files are active documents"
# The web app's files themselves: stored compressed under names without a type, so no server serves them as code.
w=0; while IFS= read -r f; do
	[[ $(basename "$f") =~ ^[^.]+\.n4a$ && $(head -c 2 "$f" | od -An -tx1 | tr -d ' ') == 1f8b ]] || { w=$((w+1)); [[ $w -le 3 ]] && echo "     stored as served type: $f"; }
done < <(find app/note4all/webapp -type f ! -name .htaccess)
[[ -d app/note4all/webapp && $w == 0 ]] && ok "web app files stored compressed as .n4a" || no "$w web app files stored under a served name"
exit $fail
