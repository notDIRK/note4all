#!/bin/bash
# Downloads the pinned Nextcloud server release (SHA-256 and size checked) and unpacks it into <dir>/nextcloud,
# for `occ integrity:sign-app`. Run before the signing key is written, so a failed download never leaves a key
# behind and the key lives on the runner as briefly as possible.
# Usage: release/get-nextcloud.sh <dir>   (prints the server folder)
set -euo pipefail
D=${1:?target dir missing}
R=$(cd "$(dirname "$0")/.." && pwd)
NC_VERSION=33.0.12
NC_SHA256=27e964f4d2b0e709cb377a65e0a9ee375e03fb96752215a5931aa6bc318b1e51
NC_SIZE=241658434
mkdir -p "$D"
"$R/webapp-build/fetch-asset.sh" "https://download.nextcloud.com/server/releases/nextcloud-$NC_VERSION.tar.bz2" \
	"$NC_SHA256" "$NC_SIZE" "$D/nextcloud.tar.bz2" >&2
tar -xjf "$D/nextcloud.tar.bz2" -C "$D" --no-same-owner
rm "$D/nextcloud.tar.bz2"
echo "$D/nextcloud"
