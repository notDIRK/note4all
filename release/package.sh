#!/bin/bash
# Builds the App Store archive note4all-<version>.tar.gz: exactly one top folder note4all/ (the app folder with
# the built web app, plus COPYING, NOTICE.md, THIRD-PARTY-LICENSES.md, CHANGELOG.md), no .git, no build leftovers.
# Only files tracked by git are taken from the app folder (plus the built web app in webapp/), so nothing that
# happens to lie in the working folder ends up in the archive; development files are refused.
# With SIGN_KEY and SIGN_CERT set, the app is code-signed (appinfo/signature.json, release/sign-app.sh) before
# it is archived.
# Usage: release/package.sh <version, e.g. 0.1.0> <output dir>
#   APP_DIR    app folder (default app/note4all; the web app must be built: ./fetch-webapp.sh)
#   MAX_BYTES  size limit of the archive (default 20000000: App Store limit 20 MB)
set -euo pipefail
R=$(cd "$(dirname "$0")/.." && pwd)
V=${1:?version missing}; OUT=${2:?output dir missing}
APP=${APP_DIR:-$R/app/note4all}
MAX=${MAX_BYTES:-20000000}
die() { echo "package: $*" >&2; exit 1; }
[[ $V =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "version '$V' is not X.Y.Z"
got=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' "$APP/appinfo/info.xml")
[[ $got == "$V" ]] || die "info.xml has version '$got', not $V"
grep -q '<id>note4all</id>' "$APP/appinfo/info.xml" || die "info.xml id is not note4all"
[[ -f $APP/webapp/n4a-files~json.n4a ]] || die "web app not built ($APP/webapp; run ./fetch-webapp.sh)"
(( $(stat -c %s "$APP/appinfo/info.xml") < 512000 )) || die "info.xml over 512 kB"
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
S=$T/note4all
mkdir -p "$S"
git -C "$APP" ls-files -z . | tar -C "$APP" --null -T - -cf - | tar -C "$S" -xf -
tar -C "$APP" -cf - webapp | tar -C "$S" -xf -
rm -f "$S/appinfo/signature.json"
bad=$(cd "$S" && find . -type f | grep -E "$(cat "$R/release/dev-files.re")" || true)
[[ -z $bad ]] || die "development files in the app folder: $bad"
cp "$R/LICENSE" "$S/COPYING"
cp "$R/NOTICE.md" "$R/CHANGELOG.md" "$S/"
cp "$R/webapp-build/THIRD-PARTY-LICENSES.md" "$S/THIRD-PARTY-LICENSES.md"
[[ -z $(find "$S" -type l) ]] || die "links in the app folder"
if [[ -n ${SIGN_KEY:-} || -n ${SIGN_CERT:-} ]]; then
	"$R/release/sign-app.sh" "$S" "${SIGN_KEY:?SIGN_KEY missing}" "${SIGN_CERT:?SIGN_CERT missing}"
fi
mkdir -p "$OUT"
A=$OUT/note4all-$V.tar.gz
mtime=${SOURCE_DATE_EPOCH:-$(git -C "$R" log -1 --format=%ct 2>/dev/null || date +%s)}
tar -C "$T" --sort=name --owner=0 --group=0 --numeric-owner --mtime="@$mtime" -cf - note4all | gzip -9n > "$A"
size=$(stat -c %s "$A")
(( size <= MAX )) || { rm -f "$A"; die "archive $size bytes, over the limit $MAX"; }
echo "package: $A ($size bytes)"
