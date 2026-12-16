#!/bin/bash
# Publishes a release in the Nextcloud App Store (POST /api/v1/apps/releases, Authorization: Token).
# Usage: APPSTORE_TOKEN=... release/upload-appstore.sh <https download URL of the archive> <archive signature file>
#   DRY_RUN=1  print the request body instead of sending it (no token needed)
# The token is passed to curl in a header file with mode 600 in a temp dir that is removed at the end, so it is
# neither in the process list nor in the log.
set -euo pipefail
URL=${1:?download URL missing}; SIG=${2:?signature file missing}
[[ $URL =~ ^https:// ]] || { echo "upload-appstore: download URL must be https" >&2; exit 1; }
[[ $URL =~ /note4all-[0-9]+\.[0-9]+\.[0-9]+\.tar\.gz$ ]] || { echo "upload-appstore: not a note4all archive URL" >&2; exit 1; }
T=$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/appstore.XXXXXX"); trap 'rm -rf "$T"' EXIT
python3 -I -c 'import json,sys; print(json.dumps({"download": sys.argv[1], "signature": open(sys.argv[2]).read().strip(), "nightly": False}))' \
	"$URL" "$SIG" > "$T/body.json"
if [[ ${DRY_RUN:-} == 1 ]]; then cat "$T/body.json"; echo; exit 0; fi
: "${APPSTORE_TOKEN:?APPSTORE_TOKEN missing}"
( umask 077; printf 'Authorization: Token %s\n' "$APPSTORE_TOKEN" > "$T/auth" )
code=$(curl -sS -o "$T/answer" -w '%{http_code}' -X POST -H @"$T/auth" -H 'Content-Type: application/json' \
	--data-binary @"$T/body.json" https://apps.nextcloud.com/api/v1/apps/releases)
echo "upload-appstore: HTTP $code"; head -c 2000 "$T/answer"; echo
[[ $code == 200 || $code == 201 ]]
