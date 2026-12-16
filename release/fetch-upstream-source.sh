#!/bin/bash
# With ATTACH_UPSTREAM_SOURCE=1 in release/release.conf: downloads the upstream Joplin source archive of the exact
# commit the web app is built from (pinned SHA-256 and size) into <out dir>, with a .sha256 file next to it, so
# the release carries the corresponding source itself. With 0: does nothing.
# Usage: [RELEASE_CONF=file] release/fetch-upstream-source.sh <out dir>
set -euo pipefail
OUT=${1:?output dir missing}
R=$(cd "$(dirname "$0")/.." && pwd)
# shellcheck source=../webapp-build/webapp.conf
. "$R/webapp-build/webapp.conf"
# shellcheck source=release.conf
. "${RELEASE_CONF:-$R/release/release.conf}"
if [[ ${ATTACH_UPSTREAM_SOURCE:-0} != 1 ]]; then
	echo "fetch-upstream-source: not attached (ATTACH_UPSTREAM_SOURCE=${ATTACH_UPSTREAM_SOURCE:-0})"
	exit 0
fi
N=joplin-source-$WEBAPP_UPSTREAM_COMMIT.tar.gz
mkdir -p "$OUT"
"$R/webapp-build/fetch-asset.sh" "$UPSTREAM_SOURCE_URL" "$UPSTREAM_SOURCE_SHA256" "$UPSTREAM_SOURCE_SIZE" "$OUT/$N"
( cd "$OUT" && sha256sum "$N" > "$N.sha256" )
echo "fetch-upstream-source: $OUT/$N"
