#!/bin/bash
# Code-signs an app folder the way Nextcloud expects it: `occ integrity:sign-app` writes appinfo/signature.json
# (SHA-512 of every file, signed with the app's key; the certificate is embedded). occ runs from a Nextcloud
# server release (no installation needed for this command): NC_SERVER_DIR, or downloaded by get-nextcloud.sh.
# Usage: release/sign-app.sh <app dir> <private key file> <certificate file>
#   NC_SERVER_DIR  use this Nextcloud server folder instead of downloading one
#   PHP            PHP command (default: php; 8.2 or newer)
set -euo pipefail
APP=$(cd "${1:?app dir missing}" && pwd); KEY=${2:?key file missing}; CRT=${3:?certificate file missing}
PHP=${PHP:-php}
R=$(cd "$(dirname "$0")/.." && pwd)
[[ -r $KEY && -r $CRT ]] || { echo "sign-app: key or certificate not readable" >&2; exit 1; }
# occ changes into the server folder: relative paths would point there (release run 0.1.0 failed so).
KEY=$(realpath -- "$KEY"); CRT=$(realpath -- "$CRT")
# The key must be an unencrypted PEM private key: with an empty passphrase given, openssl fails at once on an
# encrypted key instead of asking for a passphrase (which would hang the release job until its timeout).
openssl pkey -in "$KEY" -passin pass: -noout 2>/dev/null </dev/null \
	|| { echo "sign-app: key is encrypted or not a private key (the secret must be an unencrypted PEM private key)" >&2; exit 1; }
# The key must belong to the certificate (compare public keys, never print the key).
[[ $(openssl pkey -in "$KEY" -pubout 2>/dev/null | sha256sum) == "$(openssl x509 -in "$CRT" -noout -pubkey | sha256sum)" ]] \
	|| { echo "sign-app: key does not match the certificate" >&2; exit 1; }
if [[ -z ${NC_SERVER_DIR:-} ]]; then
	W=$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/nc-server.XXXXXX"); trap 'rm -rf "$W"' EXIT
	NC_SERVER_DIR=$("$R/release/get-nextcloud.sh" "$W")
fi
rm -f "$APP/appinfo/signature.json"
$PHP "$NC_SERVER_DIR/occ" integrity:sign-app --privateKey="$KEY" --certificate="$CRT" --path="$APP"
[[ -s $APP/appinfo/signature.json ]] || { echo "sign-app: no signature.json written" >&2; exit 1; }
echo "sign-app: signed $(python3 -I -c 'import json,sys; print(len(json.load(open(sys.argv[1]))["hashes"]))' "$APP/appinfo/signature.json") files"
