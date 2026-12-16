#!/bin/bash
# The release build, as the release workflow runs it (and release/dry-run.sh with a throwaway key):
# signed app archive + archive signature + independent check of both, and a check that the archive holds the
# hardened app and the patched web app (release/check-package-hardening.py).
# Usage: release/build-release.sh <version X.Y.Z> <private key file> <certificate file> <output dir>
# Output: <out>/note4all-X.Y.Z.tar.gz and <out>/note4all-X.Y.Z.tar.gz.sig (base64, as the App Store wants it).
# The web app must be built first (./fetch-webapp.sh). The key is only read, never copied or printed.
set -euo pipefail
R=$(cd "$(dirname "$0")/.." && pwd)
V=${1:?version missing}; KEY=${2:?key file missing}; CRT=${3:?certificate file missing}; OUT=${4:?output dir missing}
SIGN_KEY=$KEY SIGN_CERT=$CRT "$R/release/package.sh" "$V" "$OUT"
A=$OUT/note4all-$V.tar.gz
openssl dgst -sha512 -sign "$KEY" "$A" | openssl base64 -A > "$A.sig"
python3 -I "$R/release/verify-package.py" "$A" "$A.sig" "$CRT" "$V"
python3 -I "$R/release/check-package-hardening.py" "$A" "$R"
