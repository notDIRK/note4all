#!/bin/bash
# Puts the files of the web app release into <out dir> under their release names and checks them against
# asset-manifest.txt: the build (given as file), build.sh, the source patch, notdirk.patch, BUILDINFO.txt,
# README.md, LICENSE (Joplin's licence notice + the AGPL-3.0 text) and THIRD-PARTY-LICENSES.md.
# Usage: webapp-build/make-asset-release.sh <joplin-web-...-notdirk.tar.gz> <out dir>
set -euo pipefail
H=$(cd "$(dirname "$0")" && pwd)
# shellcheck source=webapp.conf
. "$H/webapp.conf"
A=${1:?build archive missing}; OUT=${2:?output dir missing}
mkdir -p "$OUT"
cp "$A" "$OUT/$WEBAPP_ASSET"
cp "$H/build.sh" "$H/patches/0001-preset-nextcloud-sync-target.py" "$H/notdirk.patch" "$H/BUILDINFO.txt" "$H/README.md" \
	"$H/THIRD-PARTY-LICENSES.md" "$OUT/"
cp "$H/asset-LICENSE" "$OUT/LICENSE"
"$H/check-asset-release.sh" "file://$(cd "$OUT" && pwd)"
