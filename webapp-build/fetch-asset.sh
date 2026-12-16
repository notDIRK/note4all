#!/bin/bash
# Downloads a file and keeps it only if its SHA-256 and size are the expected ones.
# Usage: webapp-build/fetch-asset.sh <url> <sha256> <size in bytes> <output file>
# Exit 1 and no output file on any mismatch or download error.
set -euo pipefail
url=${1:?url missing}; sha=${2:?sha256 missing}; size=${3:?size missing}; out=${4:?output file missing}
[[ $sha =~ ^[0-9a-f]{64}$ ]] || { echo "fetch-asset: malformed sha256 '$sha'" >&2; exit 1; }
[[ $size =~ ^[0-9]+$ ]] || { echo "fetch-asset: malformed size '$size'" >&2; exit 1; }
part="$out.part.$$"
trap 'rm -f "$part"' EXIT
rm -f "$out"
rc=0; curl -sSfL --proto '=https,file' --retry 3 --max-filesize "$size" -o "$part" "$url" || rc=$?
# curl 8.x stops a file larger than --max-filesize itself (exit 63); older curl downloads it and the check below fires.
(( rc != 63 )) || { echo "fetch-asset: size mismatch: larger than expected $size bytes ($url)" >&2; exit 1; }
(( rc == 0 )) || { echo "fetch-asset: download failed (curl exit $rc, $url)" >&2; exit 1; }
got_size=$(stat -c %s "$part")
[[ $got_size == "$size" ]] || { echo "fetch-asset: size mismatch: expected $size, got $got_size ($url)" >&2; exit 1; }
got=$(sha256sum "$part" | cut -d' ' -f1)
[[ $got == "$sha" ]] || { echo "fetch-asset: sha256 mismatch: expected $sha, got $got ($url)" >&2; exit 1; }
mv "$part" "$out"
echo "fetch-asset: $(basename "$out") verified (sha256 $sha, $size bytes)"
