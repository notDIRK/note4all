#!/bin/bash
# Replaces the upstream Joplin logo files of the web app build with the Note4ALL logo.
# Usage: patches/replace-logos.sh <web app build dir>
# Works on the hosted build and on a build from source (packages/app-mobile/web/public/icons in upstream).
# Covered: favicon + closed/just-one-client pages (icons/icon-vector-large.svg), manifest icons and
# apple-touch-icon/og:image (icons/icon-{64,192,256,512}.png). Not covered: an inline React SVG of the
# Joplin Cloud sync target inside app.bundle.js (it names that service, not this app).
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
echo "replace-logos: ok"
