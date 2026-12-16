#!/bin/bash
# Puts the Joplin web app (AGPL-3.0, github.com/laurent22/joplin, packages/app-mobile, `yarn web`) into
# app/note4all/webapp. The web app is built from source with webapp-build/build.sh and the source patch in
# webapp-build/patches (see webapp-build/README.md); this script downloads that build, checks its SHA-256 and
# size against webapp-build/webapp.conf and applies the Note4ALL build steps in patches/.
# Usage: ./fetch-webapp.sh            (download from WEBAPP_URL, default: WEBAPP_URL_DEFAULT in webapp.conf)
#        WEBAPP_URL=file:///path/to/joplin-web-....tar.gz ./fetch-webapp.sh   (local copy, same checks)
set -euo pipefail
cd "$(dirname "$0")"
# shellcheck source=webapp-build/webapp.conf
. webapp-build/webapp.conf
URL=${WEBAPP_URL:-$WEBAPP_URL_DEFAULT}
DST=app/note4all/webapp
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
webapp-build/fetch-asset.sh "$URL" "$WEBAPP_SHA256" "$WEBAPP_SIZE" "$T/webapp.tar.gz"
rm -rf "$DST.tmp"; mkdir -p "$DST.tmp"
# Only the files of the list, as plain files (no links, no paths outside the folder).
mapfile -t files < <(grep -v '^$' webapp-files.txt)
tar -xzf "$T/webapp.tar.gz" -C "$DST.tmp" --no-same-owner --no-same-permissions "${files[@]/#/./}"
for f in "${files[@]}"; do
	[[ -f $DST.tmp/$f && ! -L $DST.tmp/$f ]] || { echo "fetch-webapp: $f missing or not a plain file" >&2; exit 1; }
done
[[ -z $(find "$DST.tmp" -type l) ]] || { echo "fetch-webapp: links in the build" >&2; exit 1; }
# The sync preset is a source patch (webapp-build/patches): it must be in the bundle.
grep -q 'preset Nextcloud sync target' "$DST.tmp/app.bundle.js" || { echo "fetch-webapp: source patch missing in the bundle" >&2; exit 1; }
# Never React Native dev mode (upstream switches it on for any origin containing "localhost").
sed -i 's/^window.__DEV__ = .*/window.__DEV__ = false;/' "$DST.tmp/environment.js"
grep -q '^window.__DEV__ = false;' "$DST.tmp/environment.js"
# Note4ALL logo instead of the Joplin logo.
patches/replace-logos.sh "$DST.tmp"
# Note4ALL as the app name in the browser and as an installed app (D-b9d); attribution and licences unchanged.
patches/rename-app.sh "$DST.tmp"
# Sandboxed frames as their own document with their own policy (the main document needs no inline script, no eval).
patches/patch-sandbox-frame.sh "$DST.tmp"
# Service worker: the app's policy on every answer it gives, its cache only for the web app's own path.
patches/patch-serviceworker.sh "$DST.tmp"
# Source offer (AGPL-3.0 §13): source.html, the third-party licence list, link in the web app's "More info".
patches/add-source-notice.sh "$DST.tmp" "$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' app/note4all/appinfo/info.xml)"
# Stored so that no web server serves a file of the web app by itself (compressed, no known type); last step.
patches/pack-webapp.sh "$DST.tmp"
rm -rf "$DST"; mv "$DST.tmp" "$DST"
echo "web app $WEBAPP_RELEASE (upstream $WEBAPP_UPSTREAM_COMMIT): $(find "$DST" -type f | wc -l) files, $(du -sh "$DST" | cut -f1)"
