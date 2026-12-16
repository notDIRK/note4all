#!/bin/bash
# Replaces the upstream Joplin logo files of the web app build with the Note4ALL logo.
# Usage: patches/replace-logos.sh <web app build dir>
# Works on the hosted build and on a build from source (packages/app-mobile/web/public/icons in upstream).
# Covered: favicon + closed/just-one-client pages (icons/icon-vector-large.svg), manifest icons and
# apple-touch-icon/og:image (icons/icon-{64,192,256,512}.png), and the Joplin Cloud logo the bundle draws as a
# React SVG on the sync target card of the sync wizard (app.bundle.js): that component draws nothing (D-b95: the
# upstream logos are not under the AGPL and are not shipped). Not shipped anyway: icons/icon-large.png (not in
# webapp-files.txt).
set -euo pipefail
W=${1:?web app build dir missing}
R=$(cd "$(dirname "$0")/.." && pwd)
for f in icons/icon-vector-large.svg icons/icon-64.png icons/icon-192.png icons/icon-256.png icons/icon-512.png; do
	[[ -f $W/$f ]] || { echo "replace-logos: $f not in build, upstream layout changed" >&2; exit 1; }
done
cp "$R/images/logo.svg" "$W/icons/icon-vector-large.svg"
for s in 64 192 256 512; do cp "$R/images/webapp-icons/icon-$s.png" "$W/icons/icon-$s.png"; done
# Every icon the manifest lists must now be one of ours.
python3 -I - "$W" "$R" <<'PY'
import hashlib, json, os, sys
w, r = sys.argv[1:3]
ours = {hashlib.sha256(open(os.path.join(d, f), 'rb').read()).hexdigest()
        for d in (os.path.join(r, 'images'), os.path.join(r, 'images', 'webapp-icons'))
        for f in os.listdir(d) if f.endswith(('.svg', '.png'))}
for i in json.load(open(os.path.join(w, 'manifest.json')))['icons']:
    h = hashlib.sha256(open(os.path.join(w, i['src']), 'rb').read()).hexdigest()
    assert h in ours, 'manifest icon not replaced: ' + i['src']
PY
# The Joplin Cloud logo component (viewBox 84x84, its path and gradient) renders nothing.
python3 -I - "$W/app.bundle.js" <<'PY2'
import sys
p = sys.argv[1]; s = open(p, encoding='utf-8').read()
start = 't.default=function(e){return s.createElement(l.default,Object.assign({viewBox:"0 0 84 84",fill:"none"},e),'
assert s.count(start) == 1, 'replace-logos: Joplin Cloud logo component not found exactly once (upstream changed)'
i = s.index(start); j = s.index('rx:20}))))}', i) + len('rx:20}))))}')
logo = s[i:j]
assert j - i < 4000 and 'M73.706 49.825' in logo and '#3873DB' in logo, 'replace-logos: Joplin Cloud logo not where expected'
s = s[:i] + 't.default=function(e){return null}' + s[j:]
assert 'M73.706 49.825' not in s and '#3873DB' not in s, 'replace-logos: Joplin Cloud logo still in the bundle'
open(p, 'w', encoding='utf-8').write(s)
PY2
node --check "$W/app.bundle.js"
echo "replace-logos: ok"
