#!/bin/bash
# Dry run of the release build without the real key: throwaway key + self-signed throwaway certificate (CN=note4all),
# then exactly the steps the release workflow runs (release/build-release.sh), then independent checks with the
# openssl command line. Nothing is uploaded; the App Store request is only printed.
# Usage: release/dry-run.sh [work dir]
#   WEBAPP_URL  web app build to use (e.g. file:///path/joplin-web-v3.7.24-notdirk.tar.gz); hash is checked
#   PHP         PHP 8.2+ command for occ, e.g. "docker run --rm -u $(id -u):$(id -g) -v <work>:<work> nextcloud:33-apache php"
#               (the work dir must then be mounted at the same path)
#   NC_SERVER_DIR  Nextcloud server folder for occ instead of the pinned download
#   DRY_RUN_DIRTY=1  allow uncommitted changes under app/ (the hardening check then compares with the working tree,
#               not with the commit: no evidence for a release)
# After the build, tests/test-hardening-sabotage.py packs regressions into copies of the archive: each must be caught.
set -euo pipefail
R=$(cd "$(dirname "$0")/.." && pwd)
if [[ -z ${DRY_RUN_DIRTY:-} ]] && [[ -n $(git -C "$R" status --porcelain -- app/note4all) ]]; then
	echo "dry-run: uncommitted changes under app/note4all; commit them (or DRY_RUN_DIRTY=1 for a test build)" >&2; exit 1
fi
W=${1:-$(mktemp -d)}; mkdir -p "$W"; W=$(cd "$W" && pwd)
export TMPDIR=$W   # every temp folder (staging, Nextcloud server) under the work dir
V=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' "$R/app/note4all/appinfo/info.xml")
KEY=$W/throwaway.key; OTHER=$W/other.key; CRT=$W/throwaway.crt
trap 'rm -f "$KEY" "$OTHER"' EXIT
step() { echo; echo "== $*"; }
step "web app (source build, hash-checked)"
"$R/fetch-webapp.sh"
"$R/tests/check-webapp-build.sh"
step "throwaway key and self-signed certificate (never the real ones)"
( umask 077; openssl req -x509 -newkey rsa:4096 -nodes -keyout "$KEY" -out "$CRT" -subj /CN=note4all -days 2 >/dev/null 2>&1 )
openssl x509 -in "$CRT" -noout -subject -enddate
step "negative control: a key that does not belong to the certificate is refused"
( umask 077; openssl genrsa -out "$OTHER" 2048 >/dev/null 2>&1 )
if "$R/release/sign-app.sh" "$R/app/note4all" "$OTHER" "$CRT" 2>"$W/neg.log"; then
	echo "FAIL: wrong key accepted"; exit 1
fi
grep -q 'key does not match the certificate' "$W/neg.log" && echo "PASS: refused ($(cat "$W/neg.log"))"
step "release build: release/build-release.sh $V (same script as the workflow)"
"$R/release/build-release.sh" "$V" "$KEY" "$CRT" "$W/dist"
A=$W/dist/note4all-$V.tar.gz
step "negative controls of the hardening check (tests/test-hardening-sabotage.py)"
python3 -I "$R/tests/test-hardening-sabotage.py" "$W/dist/note4all-$V.tar.gz" "$R"
step "independent checks with openssl and tar"
openssl x509 -in "$CRT" -noout -pubkey > "$W/pub.pem"
base64 -d "$A.sig" > "$W/sig.bin"
openssl dgst -sha512 -verify "$W/pub.pem" -signature "$W/sig.bin" "$A"
echo "tampered archive must fail:"; cp "$A" "$W/tampered.tar.gz"; printf 'x' >> "$W/tampered.tar.gz"
if openssl dgst -sha512 -verify "$W/pub.pem" -signature "$W/sig.bin" "$W/tampered.tar.gz"; then echo "FAIL: tampered archive verified"; exit 1; fi
tar -tzf "$A" > "$W/list.txt"
echo "top folders: $(cut -d/ -f1 "$W/list.txt" | sort -u | tr '\n' ' ')"
echo "entries: $(wc -l < "$W/list.txt"), size: $(stat -c %s "$A") bytes (limit 20000000)"
grep -E '^note4all/(appinfo/(info\.xml|signature\.json)|COPYING|NOTICE\.md|THIRD-PARTY-LICENSES\.md|CHANGELOG\.md)$' "$W/list.txt"
step "App Store request (not sent)"
DRY_RUN=1 "$R/release/upload-appstore.sh" "https://github.com/notDIRK/note4all/releases/download/v$V/note4all-$V.tar.gz" "$A.sig" | cut -c1-200
step "dry run passed: $A"
