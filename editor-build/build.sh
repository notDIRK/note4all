#!/bin/bash
# Builds the editor bundle of the online view, reproducibly: app/note4all/online/editor.js (+ editor.js.LICENSES.txt,
# the licence list of the bundled packages with their licence texts, licenses.js) from src/ and the packages pinned in package-lock.json.
# npm ci installs exactly the lockfile, without install scripts (global ignore-scripts=true stays; esbuild's binary
# comes as its own platform package, no postinstall needed). Same lockfile + same source = same bytes (checked by
# tests/check-editor-build.sh). Usage: editor-build/build.sh [--check]  (--check: build to a temp dir and compare)
set -euo pipefail
cd "$(dirname "$0")"
OUT=../app/note4all/online
[[ ${1:-} == --check ]] && OUT=$(mktemp -d)
# --check always installs fresh from the lockfile (a changed node_modules must not pass); a normal build reuses it.
if [[ ${1:-} == --check || ! -d node_modules/@milkdown/kit || ! node_modules/.package-lock.json -nt package-lock.json ]]; then
	npm ci --ignore-scripts --no-audit --no-fund >/dev/null
fi
META=$(mktemp)
trap 'rm -f "$META"' EXIT
node_modules/.bin/esbuild src/ui.js --bundle --format=iife --target=es2020 --minify --legal-comments=eof \
	--charset=utf8 --define:process.env.NODE_ENV='"production"' --log-level=warning --metafile="$META" --outfile="$OUT/editor.js"
node licenses.js "$META" "$OUT/editor.js.LICENSES.txt" >/dev/null
if [[ ${1:-} == --check ]]; then
	rc=0
	for f in editor.js editor.js.LICENSES.txt; do cmp -s "$OUT/$f" "../app/note4all/online/$f" || { echo "differs: $f" >&2; rc=1; }; done
	rm -rf "$OUT"; exit $rc
fi
wc -c "$OUT/editor.js" | awk '{print "editor.js: " $1 " bytes"}'
