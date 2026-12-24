#!/bin/bash
# Offline self-tests of the release tooling (no network, no Nextcloud, no real secrets): asset download with
# hash check, pinned web app build, packaging, app signature check, archive signature, source notice,
# third-party licence list, release workflow rules. Throwaway inputs and keys live in a temp dir.
# Usage: tests/test-release.sh
set -uo pipefail
# Git hooks run with GIT_DIR etc. set; throwaway repos below must not reach the real repository.
unset $(git rev-parse --local-env-vars)
here=$(cd "$(dirname "$0")" && pwd)
root=$(cd "$here/.." && pwd)
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
# Fixed release settings for the tests, so the decisions in the real release/release.conf never change a test.
conf() { # out, licence, attach: release.conf with these switch values
	sed -e "s/^NOTE4ALL_LICENSE=.*/NOTE4ALL_LICENSE=$2/" -e "s/^ATTACH_UPSTREAM_SOURCE=.*/ATTACH_UPSTREAM_SOURCE=$3/" "$root/release/release.conf" > "$1"
}
conf "$tmp/rel-a0.conf" AGPL-3.0 0
fails=0
ok()  { echo "PASS $1"; }
bad() { echo "FAIL $1"; fails=1; }
check() { local name=$1; shift; if "$@" >"$tmp/out" 2>&1; then ok "$name"; else bad "$name"; sed 's/^/    /' "$tmp/out" | tail -5; fi; }
refuse() { local name=$1; shift; if "$@" >"$tmp/out" 2>&1; then bad "$name (was accepted)"; else ok "$name"; fi; }
has() { grep -q -- "$1" "$tmp/out"; }
refuse_with() { # name, expected message, command...: refused, and for the expected reason
	local name=$1 msg=$2; shift 2
	if "$@" >"$tmp/out" 2>&1; then bad "$name (was accepted)"
	elif grep -qF -- "$msg" "$tmp/out"; then ok "$name"
	else bad "$name (refused, but not with '$msg': $(tail -2 "$tmp/out" | tr '\n' ' ' | cut -c1-200))"; fi
}

# --- 1. Asset download: sha256 and size must match, otherwise nothing is left behind -------------------------
printf 'web app bytes\n' > "$tmp/asset.tar.gz"
sha=$(sha256sum "$tmp/asset.tar.gz" | cut -d' ' -f1); size=$(stat -c %s "$tmp/asset.tar.gz")
check "fetch-asset: right hash and size" "$root/webapp-build/fetch-asset.sh" "file://$tmp/asset.tar.gz" "$sha" "$size" "$tmp/got1"
[[ -f $tmp/got1 ]] && cmp -s "$tmp/got1" "$tmp/asset.tar.gz" && ok "fetch-asset: file delivered" || bad "fetch-asset: file delivered"
wrong=$(printf '%064d' 0)
refuse "fetch-asset: wrong hash is refused" "$root/webapp-build/fetch-asset.sh" "file://$tmp/asset.tar.gz" "$wrong" "$size" "$tmp/got2"
has 'sha256 mismatch' && ok "fetch-asset: says sha256 mismatch" || bad "fetch-asset: says sha256 mismatch ($(head -c 200 "$tmp/out"))"
[[ ! -e $tmp/got2 ]] && ok "fetch-asset: nothing left after mismatch" || bad "fetch-asset: file left after mismatch"
refuse_with "fetch-asset: wrong size is refused" "size mismatch" "$root/webapp-build/fetch-asset.sh" "file://$tmp/asset.tar.gz" "$sha" 1 "$tmp/got3"
# Newer curl (8.x, e.g. on GitHub runners) stops a too large file itself with exit 63 instead of downloading it.
mkdir -p "$tmp/curl63"; printf '#!/bin/sh\necho "curl: (63) Exceeded the maximum allowed file size" >&2; exit 63\n' > "$tmp/curl63/curl"; chmod +x "$tmp/curl63/curl"
refuse_with "fetch-asset: size limit hit inside curl is reported as size mismatch" "size mismatch" env PATH="$tmp/curl63:$PATH" "$root/webapp-build/fetch-asset.sh" "file://$tmp/asset.tar.gz" "$sha" 1 "$tmp/got5"
[[ ! -e $tmp/got5 ]] && ok "fetch-asset: nothing left after curl's size stop" || bad "fetch-asset: file left after curl's size stop"
refuse_with "fetch-asset: malformed hash is refused" "malformed sha256" "$root/webapp-build/fetch-asset.sh" "file://$tmp/asset.tar.gz" "abc" "$size" "$tmp/got4"

# --- 2. The pinned web app build is the source build, not the hosted bundle ----------------------------
env=$root/webapp-build/webapp.conf
pinned() { grep -qx "$1" "$env"; }
# Every file the release needs is in git (webapp.env was once silently ignored by the *.env rule of .gitignore).
for f in webapp-build/webapp.conf webapp-build/THIRD-PARTY-LICENSES.md webapp-build/build.sh release/note4all.crt NOTICE.md; do
	check "tracked by git: $f" git -C "$root" ls-files --error-unmatch "$f"
done
check "webapp.conf: sha256 of the source build" pinned 'WEBAPP_SHA256=b502668159c235e53e88649833b0b6ccdaef47041ed6a426c9ba7009131fd49b'
check "webapp.conf: size of the source build" pinned 'WEBAPP_SIZE=11388696'
check "webapp.conf: upstream commit" pinned 'WEBAPP_UPSTREAM_COMMIT=20301fdae662c52eae22ba6b2f008e83a00fd5bf'
check "BUILDINFO: same upstream commit" grep -qx 'commit=20301fdae662c52eae22ba6b2f008e83a00fd5bf' "$root/webapp-build/BUILDINFO.txt"
check "notdirk.patch: source patch of the sync preset" grep -q '^+++ b/packages/app-mobile/utils/buildStartupTasks.ts' "$root/webapp-build/notdirk.patch"
check "build script and source patch script in the repo" test -x "$root/webapp-build/build.sh" -a -f "$root/webapp-build/patches/0001-preset-nextcloud-sync-target.py"
refuse "fetch-webapp.sh: no hosted bundle any more" grep -q 'joplincloud' "$root/fetch-webapp.sh"
check "fetch-webapp.sh: downloads through the hash check" grep -q 'webapp-build/fetch-asset.sh' "$root/fetch-webapp.sh"
refuse "fetch-webapp.sh: no bundle patch for the sync preset (now a source patch)" grep -q 'window.ndConfig;if(nd' "$root/fetch-webapp.sh"
check "ci.yml: web app URL from a repository variable" grep -q 'WEBAPP_URL: ${{ vars.WEBAPP_URL }}' "$root/.github/workflows/ci.yml"

# --- 3. Packaging: one top folder note4all/, info.xml, licence files, nothing else, size limit, version ------
mkapp() { # dir version: a tracked app folder in a git repo, plus the built (untracked) web app and junk
	mkdir -p "$1/appinfo" "$1/webapp" "$1/lib" "$1/webapp.tmp"
	printf '<?xml version="1.0"?>\n<info>\n\t<id>note4all</id>\n\t<version>%s</version>\n</info>\n' "$2" > "$1/appinfo/info.xml"
	echo '<?php' > "$1/lib/A.php"
	git init -q "$1" && git -C "$1" add appinfo lib && git -C "$1" -c user.name=t -c user.email=t@example.com commit -qm app
	echo x > "$1/webapp/n4a-files~json.n4a"; echo junk > "$1/webapp.tmp/x"; echo junk > "$1/lib/untracked.php"; echo junk > "$1/lib/A.php.orig"
}
mkapp "$tmp/app" 1.2.3
check "package: builds the archive" env APP_DIR="$tmp/app" "$root/release/package.sh" 1.2.3 "$tmp/dist"
arc=$tmp/dist/note4all-1.2.3.tar.gz
if [[ -f $arc ]]; then
	list=$(tar -tzf "$arc")
	tops=$(cut -d/ -f1 <<<"$list" | sort -u | tr '\n' ' ')
	[[ $tops == 'note4all ' ]] && ok "package: exactly one top folder note4all/" || bad "package: top folders: $tops"
	grep -qx 'note4all/appinfo/info.xml' <<<"$list" && ok "package: appinfo/info.xml" || bad "package: appinfo/info.xml"
	for f in COPYING NOTICE.md THIRD-PARTY-LICENSES.md CHANGELOG.md; do
		grep -qx "note4all/$f" <<<"$list" && ok "package: $f inside" || bad "package: $f missing"
	done
	grep -Eq '(^|/)(\.git|webapp\.tmp)(/|$)' <<<"$list" && bad "package: .git or webapp.tmp inside" || ok "package: no .git, no webapp.tmp"
	grep -Eq 'untracked\.php|\.orig$' <<<"$list" && bad "package: untracked files of the working folder inside" || ok "package: only tracked files + built web app"
	grep -qx 'note4all/lib/A.php' <<<"$list" && grep -qx 'note4all/webapp/n4a-files~json.n4a' <<<"$list" && ok "package: tracked file and web app inside" || bad "package: tracked file or web app missing"
	# the README / App Store screenshots lie in screenshots/ at the repository root; they stay out of the archive
	grep -Eq '(^|/)screenshots(/|$)|\.png$' <<<"$list" && bad "package: screenshots inside" || ok "package: no screenshots inside"
else bad "package: no archive"; fi
refuse_with "package: version must match info.xml" "not 1.2.4" env APP_DIR="$tmp/app" "$root/release/package.sh" 1.2.4 "$tmp/dist2"
refuse_with "package: over the size limit is refused" "over the limit 10" env APP_DIR="$tmp/app" MAX_BYTES=10 "$root/release/package.sh" 1.2.3 "$tmp/dist3"
mkapp "$tmp/app-dev" 1.2.3; mkdir -p "$tmp/app-dev/tests"; echo x > "$tmp/app-dev/tests/x.sh"; git -C "$tmp/app-dev" add tests
refuse_with "package: tracked development file is refused" "development files in the app folder: ./tests/x.sh" env APP_DIR="$tmp/app-dev" "$root/release/package.sh" 1.2.3 "$tmp/dist-dev"
mkapp "$tmp/app-nowebapp" 1.2.3; rm -rf "$tmp/app-nowebapp/webapp"
refuse_with "package: without the built web app is refused" "web app not built" env APP_DIR="$tmp/app-nowebapp" "$root/release/package.sh" 1.2.3 "$tmp/dist4"
refuse_with "package: tag-style version with v is refused" "is not X.Y.Z" env APP_DIR="$tmp/app" "$root/release/package.sh" v1.2.3 "$tmp/dist5"

# --- 4. App signature (signature.json as occ integrity:sign-app writes it) and archive signature ------------
# secret-guard: ok throwaway test keys, generated in the temp dir, never printed
openssl req -x509 -newkey rsa:2048 -nodes -keyout "$tmp/k.key" -out "$tmp/c.crt" -subj /CN=note4all -days 2 >/dev/null 2>&1
openssl req -x509 -newkey rsa:2048 -nodes -keyout "$tmp/k2.key" -out "$tmp/c2.crt" -subj /CN=other -days 2 >/dev/null 2>&1
fake_sign() { # app dir, key, cert: same scheme as Nextcloud's Checker (PSS, MGF1 SHA-512, salt 0, phpseclib default hash SHA-1)
	python3 -I - "$@" <<'PY'
import base64, hashlib, json, os, sys
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import padding
d, key, crt = sys.argv[1:4]
h = {}
for r, _, fs in os.walk(d):
    for f in fs:
        p = os.path.join(r, f); rel = os.path.relpath(p, d)
        if rel == 'appinfo/signature.json': continue
        h[rel] = hashlib.sha512(open(p, 'rb').read()).hexdigest()
h = dict(sorted(h.items()))
data = json.dumps(h, separators=(',', ':')).replace('/', '\\/').encode()
k = serialization.load_pem_private_key(open(key, 'rb').read(), None)
sig = k.sign(data, padding.PSS(mgf=padding.MGF1(hashes.SHA512()), salt_length=0), hashes.SHA1())
json.dump({'hashes': h, 'signature': base64.b64encode(sig).decode(), 'certificate': open(crt).read()},
          open(os.path.join(d, 'appinfo/signature.json'), 'w'))
PY
}
mkdir -p "$tmp/s"; mkapp "$tmp/s/note4all" 1.2.3; rm -rf "$tmp/s/note4all/.git" "$tmp/s/note4all/webapp.tmp" "$tmp/s/note4all/lib/untracked.php" "$tmp/s/note4all/lib/A.php.orig"
fake_sign "$tmp/s/note4all" "$tmp/k.key" "$tmp/c.crt"
mkarc() { tar -C "$tmp/s" -czf "$1" note4all; openssl dgst -sha512 -sign "$2" "$1" | openssl base64 -A > "$1.sig"; }
mkarc "$tmp/good.tar.gz" "$tmp/k.key"
V="$root/release/verify-package.py"
check "verify: good package and signatures" python3 -I "$V" "$tmp/good.tar.gz" "$tmp/good.tar.gz.sig" "$tmp/c.crt" 1.2.3
refuse_with "verify: archive signature by another key" "archive signature does not verify" python3 -I "$V" "$tmp/good.tar.gz" "$tmp/good.tar.gz.sig" "$tmp/c2.crt" 1.2.3
refuse_with "verify: wrong version" "is not 1.2.4" python3 -I "$V" "$tmp/good.tar.gz" "$tmp/good.tar.gz.sig" "$tmp/c.crt" 1.2.4
echo changed >> "$tmp/s/note4all/lib/A.php"; mkarc "$tmp/tamper.tar.gz" "$tmp/k.key"
refuse_with "verify: changed file after signing" "file changed after signing: lib/A.php" python3 -I "$V" "$tmp/tamper.tar.gz" "$tmp/tamper.tar.gz.sig" "$tmp/c.crt" 1.2.3
fake_sign "$tmp/s/note4all" "$tmp/k.key" "$tmp/c.crt"; echo extra > "$tmp/s/note4all/extra.txt"; mkarc "$tmp/extra.tar.gz" "$tmp/k.key"
refuse_with "verify: extra file after signing" "file not in signature.json: extra.txt" python3 -I "$V" "$tmp/extra.tar.gz" "$tmp/extra.tar.gz.sig" "$tmp/c.crt" 1.2.3
rm "$tmp/s/note4all/extra.txt"; fake_sign "$tmp/s/note4all" "$tmp/k2.key" "$tmp/c2.crt"; mkarc "$tmp/cn.tar.gz" "$tmp/k2.key"
refuse_with "verify: certificate not for note4all" "CN is other, not note4all" python3 -I "$V" "$tmp/cn.tar.gz" "$tmp/cn.tar.gz.sig" "$tmp/c2.crt" 1.2.3
# Each further rule of verify-package.py with its own case (signed consistently, so only that rule can catch it).
resign() { fake_sign "$tmp/s/note4all" "$tmp/k.key" "$tmp/c.crt"; mkarc "$tmp/$1.tar.gz" "$tmp/k.key"; }
vrefuse() { refuse_with "verify: $1" "$2" python3 -I "$V" "$tmp/$3.tar.gz" "$tmp/$3.tar.gz.sig" "$tmp/c.crt" 1.2.3; }
mkdir -p "$tmp/s/note4all/.git"; echo x > "$tmp/s/note4all/.git/HEAD"; resign git
vrefuse ".git folder in the archive" ".git in archive" git; rm -rf "$tmp/s/note4all/.git"
for junk in tests/t.sh .github/w.yml node_modules/m.js .gitignore lib/A.php.orig lib/A.php.bak; do
	mkdir -p "$(dirname "$tmp/s/note4all/$junk")"; echo x > "$tmp/s/note4all/$junk"; resign junk
	vrefuse "development file $junk in the archive" "development file in archive: $junk" junk
	rm -f "$tmp/s/note4all/$junk"
done
rm -rf "$tmp/s/note4all/tests" "$tmp/s/note4all/.github" "$tmp/s/note4all/node_modules"
resign base; mv "$tmp/s/note4all/lib/A.php" "$tmp/A.php"; mkarc "$tmp/gone.tar.gz" "$tmp/k.key"; mv "$tmp/A.php" "$tmp/s/note4all/lib/A.php"
vrefuse "signed file missing from the archive" "signed file missing: lib/A.php" gone
head -c 4000 /dev/urandom > "$tmp/s/note4all/lib/big.bin"; resign big; rm "$tmp/s/note4all/lib/big.bin"
refuse_with "verify: archive over the size limit" "over 3000" env N4A_MAX_BYTES=3000 python3 -I "$V" "$tmp/big.tar.gz" "$tmp/big.tar.gz.sig" "$tmp/c.crt" 1.2.3
check "verify: same archive under a larger limit passes" env N4A_MAX_BYTES=100000 python3 -I "$V" "$tmp/big.tar.gz" "$tmp/big.tar.gz.sig" "$tmp/c.crt" 1.2.3

# --- 4b. Signing key must belong to the certificate; occ is called as Nextcloud's sign-app expects it ---------
fakenc=$tmp/fakenc; mkdir -p "$fakenc"
cat > "$fakenc/occ" <<'EOF'
# fake occ (run with PHP=bash): integrity:sign-app writes a signature.json, status prints the not-installed state
case $1 in
	integrity:sign-app) for a in "$@"; do case $a in --path=*) p=${a#--path=};; esac; done; echo '{"hashes":{}}' > "$p/appinfo/signature.json"; echo "Successfully signed";;
	status) echo '{"installed":false,"version":"33.0.12.1","versionstring":"33.0.12"}';;
	*) exit 1;;
esac
EOF
mkapp "$tmp/sapp" 1.2.3
refuse_with "sign-app: key of another certificate is refused" "key does not match the certificate" env NC_SERVER_DIR="$fakenc" PHP=bash "$root/release/sign-app.sh" "$tmp/sapp" "$tmp/k2.key" "$tmp/c.crt"
[[ ! -e $tmp/sapp/appinfo/signature.json ]] && ok "sign-app: nothing signed with the wrong key" || bad "sign-app: signed with the wrong key"
# secret-guard: ok throwaway test key, encrypted with a throwaway passphrase, never printed
openssl pkey -in "$tmp/k.key" -aes256 -passout pass:throwaway -out "$tmp/k-enc.key" 2>/dev/null
refuse_with "sign-app: encrypted key stops at once (no passphrase prompt)" "encrypted or not a private key" timeout 20 env NC_SERVER_DIR="$fakenc" PHP=bash "$root/release/sign-app.sh" "$tmp/sapp" "$tmp/k-enc.key" "$tmp/c.crt" </dev/null
check "sign-app: matching key and certificate are signed" env NC_SERVER_DIR="$fakenc" PHP=bash "$root/release/sign-app.sh" "$tmp/sapp" "$tmp/k.key" "$tmp/c.crt"

# --- 4c. occ pre-flight on the runner: PHP version, database driver, occ runs ----------------------------------
fakephp() { # name, extensions, php version: a stub PHP that answers -r queries and runs occ with bash
	cat > "$tmp/$1" <<EOF
#!/bin/bash
if [[ \$1 == -r ]]; then
	case \$2 in *PHP_VERSION*) echo "$3";; *get_loaded_extensions*) echo "$2";; esac; exit 0
fi
exec bash "\$@"
EOF
	chmod +x "$tmp/$1"
}
fakephp php-ok "ctype,curl,dom,gd,json,mbstring,openssl,pdo_sqlite,posix,simplexml,xml,xmlreader,xmlwriter,zip,zlib" 8.3.6
fakephp php-nodb "ctype,curl,dom,gd,json,mbstring,openssl,posix,simplexml,xml,xmlreader,xmlwriter,zip,zlib" 8.3.6
fakephp php-old "ctype,curl,dom,gd,json,mbstring,openssl,pdo_sqlite,posix,simplexml,xml,xmlreader,xmlwriter,zip,zlib" 8.1.2
P="$root/release/occ-preflight.sh"
check "preflight: PHP 8.3 with sqlite driver and occ" env PHP="$tmp/php-ok" NC_SERVER_DIR="$fakenc" "$P"
refuse_with "preflight: no database driver is named" "no PHP database driver (pdo_sqlite" env PHP="$tmp/php-nodb" NC_SERVER_DIR="$fakenc" "$P"
refuse_with "preflight: PHP older than 8.2 is named" "PHP 8.1.2 is too old" env PHP="$tmp/php-old" NC_SERVER_DIR="$fakenc" "$P"
mkdir -p "$tmp/brokennc"; printf 'echo "No database drivers (sqlite, mysql, or postgresql) installed."; exit 1\n' > "$tmp/brokennc/occ"
refuse_with "preflight: occ failure is shown" "occ does not run: No database drivers" env PHP="$tmp/php-ok" NC_SERVER_DIR="$tmp/brokennc" "$P"

# --- 4d. Tag check: vX.Y.Z only, = info.xml, CHANGELOG section, tag commit on main --------------------------
tg=$tmp/tagrepo; mkdir -p "$tg/app/note4all/appinfo"
printf '<info><id>note4all</id><version>1.2.3</version></info>\n' > "$tg/app/note4all/appinfo/info.xml"
printf '# Changelog\n\n## [1.2.3] - 2026-12-15\n- x\n' > "$tg/CHANGELOG.md"
git init -q -b main "$tg"; git -C "$tg" add .; git -C "$tg" -c user.name=t -c user.email=t@example.com commit -qm one
git -C "$tg" switch -q -c side; git -C "$tg" -c user.name=t -c user.email=t@example.com commit -q --allow-empty -m side; git -C "$tg" switch -q main
T="$root/release/check-tag.sh"
check "check-tag: v1.2.3 on main" env -C "$tg" MAIN_REF=main "$T" v1.2.3 "$(git -C "$tg" rev-parse main)"
refuse_with "check-tag: v1.2.3-rc1 is refused" "is not vX.Y.Z" env -C "$tg" MAIN_REF=main "$T" v1.2.3-rc1 "$(git -C "$tg" rev-parse main)"
refuse_with "check-tag: 1.2.3 without v is refused" "is not vX.Y.Z" env -C "$tg" MAIN_REF=main "$T" 1.2.3 "$(git -C "$tg" rev-parse main)"
refuse_with "check-tag: other version than info.xml" "info.xml version 1.2.3 does not match tag v1.2.4" env -C "$tg" MAIN_REF=main "$T" v1.2.4 "$(git -C "$tg" rev-parse main)"
sed -i 's/## \[1.2.3\]/## [1.2.2]/' "$tg/CHANGELOG.md"
refuse_with "check-tag: no CHANGELOG section" "CHANGELOG.md has no section [1.2.3]" env -C "$tg" MAIN_REF=main "$T" v1.2.3 "$(git -C "$tg" rev-parse main)"
git -C "$tg" checkout -q CHANGELOG.md
refuse_with "check-tag: tag commit not on main" "is not on main" env -C "$tg" MAIN_REF=main "$T" v1.2.3 "$(git -C "$tg" rev-parse side)"
# The release notes are cut at a line starting with "## [X.Y.Z]": a section heading of another form is refused.
sed -i 's/^## \[1.2.3\]/### [1.2.3]/' "$tg/CHANGELOG.md"
refuse_with "check-tag: CHANGELOG heading must start the line with ## [X.Y.Z]" "CHANGELOG.md has no section [1.2.3]" env -C "$tg" MAIN_REF=main "$T" v1.2.3 "$(git -C "$tg" rev-parse main)"
git -C "$tg" checkout -q CHANGELOG.md

# --- 4d2. CI gate: the release goes on only if every required CI job passed for exactly the tagged commit -------
# release/check-ci.sh reads the check runs of the commit through `gh api` (stub below: answers from a file, one
# answer per call, the last one repeats); release/ci-required.txt lists the CI jobs (rule in check-workflows.py).
cb=$tmp/cibin; mkdir -p "$cb"
cat > "$cb/gh" <<'EOF'
#!/bin/bash
# stub of `gh api`: prints $FAKE_CI.<n> for the n-th call (the last file again when there is no further one)
[[ $1 == api && $* == *"repos/o/r/commits/$FAKE_SHA/check-runs"* ]] || { echo "unexpected gh call: $*" >&2; exit 2; }
n=$(( $(cat "$FAKE_CI.calls" 2>/dev/null || echo 0) + 1 )); echo $n > "$FAKE_CI.calls"
while [[ ! -f $FAKE_CI.$n && $n -gt 1 ]]; do n=$((n - 1)); done
[[ -f $FAKE_CI.$n ]] || exit 1
cat "$FAKE_CI.$n"
EOF
chmod +x "$cb/gh"
S1=$(printf 'a%.0s' {1..40}); S2=$(printf 'b%.0s' {1..40})
mapfile -t REQ < "$root/release/ci-required.txt"
ciruns() { # out, then "name|status|conclusion|id[|app[|sha]]"...: one page of the check-runs answer
	local out=$1; shift
	python3 -I - "$S1" "$@" > "$out" <<'PY'
import json, sys
sha, runs = sys.argv[1], []
for r in sys.argv[2:]:
    f = r.split('|') + [''] * 6
    runs.append({'id': int(f[3]), 'name': f[0], 'status': f[1], 'conclusion': f[2] or None,
                 'head_sha': f[5] or sha, 'app': {'slug': f[4] or 'github-actions'}})
print(json.dumps({'total_count': len(runs), 'check_runs': runs}, indent=1))
PY
}
allok() { local i=10 r; for r in "${REQ[@]}"; do echo "$r|completed|success|$((i++))"; done; }
CG="$root/release/check-ci.sh"
ci() { # case name: runs the gate against the stub answers $tmp/ci-<case>.<n>
	rm -f "$tmp/ci-$1.calls"
	env PATH="$cb:$PATH" FAKE_CI="$tmp/ci-$1" FAKE_SHA="$S1" GITHUB_REPOSITORY=o/r CI_WAIT=${CI_WAIT:-0} CI_POLL=0 "$CG" "$S1"
}
(( ${#REQ[@]} >= 5 )) && ok "ci gate: required jobs listed (${#REQ[@]})" || bad "ci gate: release/ci-required.txt lists ${#REQ[@]} jobs"
mapfile -t A < <(allok)
ciruns "$tmp/ci-green.1" "${A[@]}" "Build, sign, publish|in_progress||99"
check "ci gate: all required jobs passed (the release job itself still running)" ci green
ciruns "$tmp/ci-red.1" "${A[@]:1}" "${REQ[0]}|completed|failure|30"
refuse_with "ci gate: a failed job stops the release" "${REQ[0]}: failure" ci red
ciruns "$tmp/ci-cancel.1" "${A[@]:1}" "${REQ[0]}|completed|cancelled|30"
refuse_with "ci gate: a cancelled job stops the release" "${REQ[0]}: cancelled" ci cancel
ciruns "$tmp/ci-skip.1" "${A[@]:1}" "${REQ[0]}|completed|skipped|30"
refuse_with "ci gate: a skipped job stops the release" "${REQ[0]}: skipped" ci skip
ciruns "$tmp/ci-run.1" "${A[@]:1}" "${REQ[0]}|in_progress||30"
refuse_with "ci gate: a job still running after the wait stops the release" "still running" ci run
ciruns "$tmp/ci-miss.1" "${A[@]:1}"
refuse_with "ci gate: a required job without a run stops the release" "${REQ[0]}: no run" ci miss
ciruns "$tmp/ci-none.1"
refuse_with "ci gate: no CI at all stops the release" "no run" ci none
ciruns "$tmp/ci-rerun.1" "${A[@]}" "${REQ[1]}|completed|failure|5"
check "ci gate: a failed run re-run with success counts (the newest run of a job decides)" ci rerun
ciruns "$tmp/ci-newred.1" "${A[@]}" "${REQ[1]}|completed|failure|50"
refuse_with "ci gate: a newer failed run beats an older success" "${REQ[1]}: failure" ci newred
ciruns "$tmp/ci-app.1" "${A[@]:1}" "${REQ[0]}|completed|success|30|other-app"
refuse_with "ci gate: a run of another app with the job's name does not count" "${REQ[0]}: no run" ci app
ciruns "$tmp/ci-sha.1" "${A[@]:1}" "${REQ[0]}|completed|success|30||$S2"
refuse_with "ci gate: a run for another commit does not count" "${REQ[0]}: no run" ci sha
ciruns "$tmp/ci-wait.1" "${A[@]:1}" "${REQ[0]}|queued||30"; ciruns "$tmp/ci-wait.2" "${A[@]:1}" "${REQ[0]}|completed|success|30"
CI_WAIT=60 check "ci gate: waits for a running job, then goes on when it passed" ci wait
[[ $(cat "$tmp/ci-wait.calls" 2>/dev/null) == 2 ]] && ok "ci gate: asked again after the wait" || bad "ci gate: asked $(cat "$tmp/ci-wait.calls" 2>/dev/null) times"
ciruns "$tmp/ci-pages.1" "${A[@]:0:2}"; ciruns "$tmp/ci-pages.p2" "${A[@]:2}"; cat "$tmp/ci-pages.p2" >> "$tmp/ci-pages.1"
check "ci gate: reads every page of the answer (gh api --paginate)" ci pages
printf 'not json' > "$tmp/ci-junk.1"
refuse_with "ci gate: an unreadable answer stops the release" "unreadable" ci junk
refuse_with "ci gate: a failing API call stops the release" "gh api failed" ci nofile
refuse_with "ci gate: commit must be a full SHA" "not a commit SHA" env PATH="$cb:$PATH" GITHUB_REPOSITORY=o/r "$CG" main

# --- 4d3. Install test (release/install-test.sh): occ's answer and the archive gate, without a container -------
IC="$root/release/install-check.py"
occv() { # expected verdict, occ exit code, occ stdout
	local want=$1 rc=$2 got; printf '%b' "$3" > "$tmp/occ.out"
	python3 -I "$IC" occ "$rc" "$tmp/occ.out" >/dev/null 2>&1; got=$?
	[[ $got == "$want" ]] && ok "install-check occ: $4 -> $want" || bad "install-check occ: $4 -> $got, expected $want"
}
cert='note4all: 1 errors found:\n{"EXCEPTION":{"class":"OC\\\\IntegrityCheck\\\\Exceptions\\\\InvalidSignatureException","message":"Certificate is not valid."}}\n'
occv 0 0 'No errors found\n' "exit 0, 'No errors found' (occ -v)"
occv 2 0 '' "exit 0 but no output"
occv 2 1 '' "exit 1, nothing on stdout (exception on stderr)"
occv 2 255 'No errors found\n' "exit 255"
occv 2 0 'note4all: App signature not found, skipping app integrity check\nNo errors found\n' "signature.json missing (skipped)"
occv 3 1 "$cert" "only the certificate rejected"
occv 1 1 'note4all: 1 errors found:\n{"EXTRA_FILE":{"evil.php":{"expected":"","current":"ab"}}}\n' "extra file found"
occv 2 1 'note4all: 1 errors found:\n{broken\n' "unreadable JSON"
occv 2 0 "$cert" "a finding although occ said exit 0"
mkt() { # archive, then paths (a trailing / makes a folder)
	local a=$1 d; d=$(mktemp -d "$tmp/t.XXXX"); shift
	for p in "$@"; do if [[ $p == */ ]]; then mkdir -p "$d/$p"; else mkdir -p "$d/$(dirname "$p")"; echo x > "$d/$p"; fi; done
	tar -czf "$a" -C "$d" $(printf '%s\n' "${@%%/*}" | sort -u)
}
mkt "$tmp/it-ok.tar.gz" note4all/appinfo/info.xml note4all/lib/A.php
check "install-check archive: one top folder note4all/" python3 -I "$IC" archive "$tmp/it-ok.tar.gz"
mkt "$tmp/it-extra.tar.gz" note4all/appinfo/info.xml evil_app/appinfo/info.xml
refuse_with "install-check archive: a second top folder is refused" "outside note4all/: evil_app" python3 -I "$IC" archive "$tmp/it-extra.tar.gz"
mkt "$tmp/it-file.tar.gz" note4all/appinfo/info.xml README
refuse_with "install-check archive: a file beside note4all/ is refused" "outside note4all/: README" python3 -I "$IC" archive "$tmp/it-file.tar.gz"
python3 -I - "$tmp/it-dots.tar.gz" <<'PY'
import io, sys, tarfile
with tarfile.open(sys.argv[1], 'w:gz') as t:
    for n in ('note4all/appinfo/info.xml', 'note4all/../evil.php'):
        i = tarfile.TarInfo(n); i.size = 1; t.addfile(i, io.BytesIO(b'x'))
PY
refuse_with "install-check archive: a path with .. is refused" "unsafe path" python3 -I "$IC" archive "$tmp/it-dots.tar.gz"
python3 -I - "$tmp/it-link.tar.gz" <<'PY'
import io, sys, tarfile
with tarfile.open(sys.argv[1], 'w:gz') as t:
    i = tarfile.TarInfo('note4all/appinfo/info.xml'); i.size = 1; t.addfile(i, io.BytesIO(b'x'))
    l = tarfile.TarInfo('note4all/x'); l.type = tarfile.SYMTYPE; l.linkname = '/etc/passwd'; t.addfile(l)
PY
refuse_with "install-check archive: a link is refused" "not a regular file or folder" python3 -I "$IC" archive "$tmp/it-link.tar.gz"
mkt "$tmp/it-noinfo.tar.gz" note4all/lib/A.php
refuse_with "install-check archive: no appinfo/info.xml is refused" "no note4all/appinfo/info.xml" python3 -I "$IC" archive "$tmp/it-noinfo.tar.gz"
IT="$root/release/install-test.sh"
check "install-test.sh: archive gate before unpacking" python3 -I - "$IT" <<'PY'
import sys; s = open(sys.argv[1]).read()
g, v, x = s.find('install-check.py" archive'), s.find('verify-package.py'), s.find('tar -xzf')
assert 0 < g < x and 0 < v < x, (g, v, x)
PY
check "install-test.sh: occ verbose, exit code and answer judged by install-check.py" bash -c "grep -q 'integrity:check-app note4all --output=json -v' '$IT' && grep -q 'install-check.py\" occ \"\$rc\"' '$IT' && ! grep -q 'check-app.*|| true' '$IT'"

# --- 4d4. Dry run: only from a committed app (the hardening check compares with the files), with negative controls ---
dr=$tmp/drrepo; mkdir -p "$dr/release" "$dr/app/note4all"; cp "$root/release/dry-run.sh" "$dr/release/"
echo a > "$dr/app/note4all/a.php"; git init -q "$dr"; git -C "$dr" add .; git -C "$dr" -c user.name=t -c user.email=t@example.com commit -qm one
echo b >> "$dr/app/note4all/a.php"
refuse_with "dry-run: refuses uncommitted changes under app/note4all" "uncommitted changes under app/note4all" "$dr/release/dry-run.sh" "$tmp/drwork"
check "dry-run: runs the hardening sabotage test on its archive" grep -q '^python3 -I "$R/tests/test-hardening-sabotage.py" "$W/dist/note4all-$V.tar.gz" "$R"$' "$root/release/dry-run.sh"

# --- 4e. Publishing on GitHub: a re-run finds the release and continues only with identical assets ---------
gs=$tmp/ghstore; mkdir -p "$gs" "$tmp/bin"
cat > "$tmp/bin/gh" <<EOF
#!/bin/bash
# stub of the gh command line: releases are folders in $gs
set -e
[[ \$1 == release ]] || exit 2
cmd=\$2; tag=\$3; shift 3
case \$cmd in
	view) [[ -d $gs/\$tag ]];;
	create) mkdir -p "$gs/\$tag"; for a in "\$@"; do [[ -f \$a ]] && cp "\$a" "$gs/\$tag/"; done; echo created;;
	download) while [[ \$# -gt 0 ]]; do case \$1 in --dir) d=\$2; shift;; esac; shift; done; cp "$gs/\$tag"/* "\$d/";;
	*) exit 2;;
esac
EOF
chmod +x "$tmp/bin/gh"
printf 'archive' > "$tmp/pa.tar.gz"; printf 'sig' > "$tmp/pa.tar.gz.sig"; printf 'notes' > "$tmp/notes.md"
PG="$root/release/publish-github.sh"
check "publish: creates the release" env PATH="$tmp/bin:$PATH" "$PG" v1.2.3 "$tmp/notes.md" "$tmp/pa.tar.gz" "$tmp/pa.tar.gz.sig"
[[ -f $gs/v1.2.3/pa.tar.gz && -f $gs/v1.2.3/pa.tar.gz.sig ]] && ok "publish: both assets uploaded" || bad "publish: assets missing"
check "publish: re-run with identical build continues" env PATH="$tmp/bin:$PATH" "$PG" v1.2.3 "$tmp/notes.md" "$tmp/pa.tar.gz" "$tmp/pa.tar.gz.sig"
has 'already published with identical assets' && ok "publish: re-run says identical" || bad "publish: re-run message"
printf 'other' > "$tmp/pa.tar.gz"
refuse_with "publish: re-run with a different build stops" "differs from the published asset" env PATH="$tmp/bin:$PATH" "$PG" v1.2.3 "$tmp/notes.md" "$tmp/pa.tar.gz" "$tmp/pa.tar.gz.sig"
rm "$gs/v1.2.3/pa.tar.gz.sig"; printf 'archive' > "$tmp/pa.tar.gz"
refuse_with "publish: re-run with an asset missing on GitHub stops" "pa.tar.gz.sig missing in the published release" env PATH="$tmp/bin:$PATH" "$PG" v1.2.3 "$tmp/notes.md" "$tmp/pa.tar.gz" "$tmp/pa.tar.gz.sig"

# --- 4e2. Upstream source archive on the release (one line in release/release.conf) -----------------------------
FU="$root/release/fetch-upstream-source.sh"
mkdir -p "$tmp/up0"; check "upstream source: off, nothing added" env RELEASE_CONF="$tmp/rel-a0.conf" "$FU" "$tmp/up0"
[[ -z $(ls -A "$tmp/up0") ]] && ok "upstream source: off adds no file" || bad "upstream source: off added files"
printf 'joplin source' > "$tmp/upsrc.tar.gz"; up_sha=$(sha256sum < "$tmp/upsrc.tar.gz" | cut -d' ' -f1)
{ sed 's/^ATTACH_UPSTREAM_SOURCE=.*/ATTACH_UPSTREAM_SOURCE=1/' "$tmp/rel-a0.conf"
  echo "UPSTREAM_SOURCE_URL=file://$tmp/upsrc.tar.gz"; echo "UPSTREAM_SOURCE_SHA256=$up_sha"; echo "UPSTREAM_SOURCE_SIZE=13"; } > "$tmp/rel-up.conf"
check "upstream source: on, archive added" env RELEASE_CONF="$tmp/rel-up.conf" "$FU" "$tmp/up1"
up_name=joplin-source-$(sed -n 's/^WEBAPP_UPSTREAM_COMMIT=//p' "$root/webapp-build/webapp.conf").tar.gz
cmp -s "$tmp/upsrc.tar.gz" "$tmp/up1/$up_name" && ok "upstream source: $up_name" || bad "upstream source: $up_name missing"
grep -q "$up_sha  $up_name" "$tmp/up1/$up_name.sha256" 2>/dev/null && ok "upstream source: with .sha256" || bad "upstream source: .sha256"
sed -i "s/^UPSTREAM_SOURCE_SHA256=.*/UPSTREAM_SOURCE_SHA256=$(printf 0%.0s {1..64})/" "$tmp/rel-up.conf"
refuse_with "upstream source: wrong sha256 is refused" "sha256 mismatch" env RELEASE_CONF="$tmp/rel-up.conf" "$FU" "$tmp/up2"
grep -q '^ATTACH_UPSTREAM_SOURCE=[01]$' "$root/release/release.conf" && grep -q '^UPSTREAM_SOURCE_SHA256=[0-9a-f]\{64\}$' "$root/release/release.conf" \
	&& ok "upstream source: release.conf has the switch and the pinned archive" || bad "upstream source: release.conf incomplete"
. "$root/webapp-build/webapp.conf"; . "$root/release/release.conf"
[[ $UPSTREAM_SOURCE_URL == *"/$WEBAPP_UPSTREAM_COMMIT" ]] && ok "upstream source: archive of the commit the web app is built from" || bad "upstream source: other commit than webapp.conf"

# --- 4e3. The web app asset release: complete on its own (build, sources, licences), pinned in a manifest -----
. "$root/webapp-build/webapp.conf"
M="$root/webapp-build/asset-manifest.txt"
want_names="0001-preset-nextcloud-sync-target.py 0002-no-welcome-notes.py 0003-fetch-progress-total.py BUILDINFO.txt LICENSE README.md THIRD-PARTY-LICENSES.md build.sh $WEBAPP_ASSET notdirk.patch"
[[ $(cut -d' ' -f1 "$M" 2>/dev/null | sort | tr '\n' ' ') == "$(tr ' ' '\n' <<<"$want_names" | sort | tr '\n' ' ')" ]] \
	&& ok "asset release: manifest names exactly the 10 files" || bad "asset release: manifest files"
grep -qx "$WEBAPP_ASSET $WEBAPP_SIZE sha256:$WEBAPP_SHA256" "$M" 2>/dev/null && ok "asset release: manifest pins the build as webapp.conf" || bad "asset release: manifest build line"
grep -q 'GNU AFFERO GENERAL PUBLIC LICENSE' "$root/webapp-build/asset-LICENSE" 2>/dev/null && grep -q 'AGPL-3.0-or-later' "$root/webapp-build/asset-LICENSE" \
	&& ok "asset release: LICENSE has Joplin's notice and the AGPL text" || bad "asset release: LICENSE"
# build.sh finds the source patch in patches/ (repository) and next to itself (flat release files).
check "build.sh: source patch found in patches/" bash -c "'$root/webapp-build/build.sh' --list-patches | grep -qx '0001-preset-nextcloud-sync-target.py'"
fl=$tmp/flat; mkdir -p "$fl"; cp "$root/webapp-build/build.sh" "$root/webapp-build/patches/0001-preset-nextcloud-sync-target.py" "$fl/"
check "build.sh: source patch found next to it (flat release files)" bash -c "'$fl/build.sh' --list-patches | grep -qx '0001-preset-nextcloud-sync-target.py'"
# build.sh checks the bundle for a marker of every source patch it applies (a patch without one is refused).
mk=$("$root/webapp-build/build.sh" --list-markers 2>/dev/null)
mkok=1; for pf in "$root"/webapp-build/patches/[0-9][0-9][0-9][0-9]-*.py; do
	m=$(awk -F'\t' -v n="$(basename "$pf")" '$1==n{print $2}' <<<"$mk")
	[[ -n $m ]] && grep -qF -- "$m" "$pf" || mkok=0
done
[[ $mkok == 1 && $(wc -l <<<"$mk") == $(ls "$root"/webapp-build/patches/[0-9][0-9][0-9][0-9]-*.py | wc -l) ]] \
	&& ok "build.sh: a bundle marker for every source patch, found in the patch" || bad "build.sh: bundle markers: ${mk:-none}"
mkdir -p "$tmp/unknownpatch"; cp "$root/webapp-build/build.sh" "$tmp/unknownpatch/"; echo 'print(1)' > "$tmp/unknownpatch/0099-new.py"
refuse_with "build.sh: a source patch without a bundle marker is refused" "no bundle marker" "$tmp/unknownpatch/build.sh" --list-markers
mkdir -p "$tmp/nopatch"; cp "$root/webapp-build/build.sh" "$tmp/nopatch/"
refuse_with "build.sh: no source patch is refused" "no source patch" "$tmp/nopatch/build.sh" --list-patches
# The check against the manifest (download URLs) and against GitHub's API, on fixtures.
fx=$tmp/fx; mkdir -p "$fx/rel"; : > "$fx/manifest.txt"
for n in a.tar.gz build.sh LICENSE; do printf 'content %s' "$n" > "$fx/rel/$n"
	printf '%s %s sha256:%s\n' "$n" "$(stat -c %s "$fx/rel/$n")" "$(sha256sum < "$fx/rel/$n" | cut -d' ' -f1)" >> "$fx/manifest.txt"; done
CA="$root/webapp-build/check-asset-release.sh"
check "asset release: files = manifest passes" env ASSET_MANIFEST="$fx/manifest.txt" "$CA" "file://$fx/rel"
has 'asset release: OK' && ok "asset release: says OK" || bad "asset release: no OK"
printf "content build.sX" > "$fx/rel/build.sh"   # same size, other content
refuse_with "asset release: changed file is refused" "build.sh: fetch-asset: sha256 mismatch" env ASSET_MANIFEST="$fx/manifest.txt" "$CA" "file://$fx/rel"
printf 'content build.sh' > "$fx/rel/build.sh"; rm "$fx/rel/LICENSE"
refuse_with "asset release: missing file is refused" "LICENSE" env ASSET_MANIFEST="$fx/manifest.txt" "$CA" "file://$fx/rel"
printf 'content LICENSE' > "$fx/rel/LICENSE"
api() { # name, assets json, draft, prerelease, compare status
	mkdir -p "$fx/api-$1"
	printf '{"tag_name":"webapp-v3.7.24-nd2","draft":%s,"prerelease":%s,"immutable":false,"assets":%s}' "$3" "$4" "$2" > "$fx/api-$1/release.json"
	printf '{"object":{"sha":"abc","type":"commit"}}' > "$fx/api-$1/ref.json"
	printf '{"status":"%s"}' "$5" > "$fx/api-$1/compare.json"
}
assets=$(python3 -I -c 'import json,sys; print(json.dumps([{"name":n,"size":int(s),"digest":d} for n,s,d in (l.split() for l in open(sys.argv[1]))]))' "$fx/manifest.txt")
api ok "$assets" false true identical
api extra "${assets%]},{\"name\":\"other.txt\",\"size\":1,\"digest\":\"sha256:00\"}]" false true identical
api notpre "$assets" false false identical
api offmain "$assets" false true diverged
cat > "$tmp/bin/gh" <<EOF
#!/bin/bash
# stub: gh api <path> answers from \$GHFIX (release.json, ref.json, compare.json)
[[ \$1 == api ]] || exit 2
case \$2 in */releases/tags/*) cat "\$GHFIX/release.json";; */git/ref/tags/*) cat "\$GHFIX/ref.json";; */compare/*) cat "\$GHFIX/compare.json";; *) exit 3;; esac
EOF
chmod +x "$tmp/bin/gh"
check "asset release API: exactly the manifest, pre-release, tag on main" env PATH="$tmp/bin:$PATH" GHFIX="$fx/api-ok" ASSET_MANIFEST="$fx/manifest.txt" "$CA" --api
refuse_with "asset release API: extra asset is refused" "unexpected asset other.txt" env PATH="$tmp/bin:$PATH" GHFIX="$fx/api-extra" ASSET_MANIFEST="$fx/manifest.txt" "$CA" --api
refuse_with "asset release API: not a pre-release is refused" "not marked as pre-release" env PATH="$tmp/bin:$PATH" GHFIX="$fx/api-notpre" ASSET_MANIFEST="$fx/manifest.txt" "$CA" --api
refuse_with "asset release API: tag not on main is refused" "not on main" env PATH="$tmp/bin:$PATH" GHFIX="$fx/api-offmain" ASSET_MANIFEST="$fx/manifest.txt" "$CA" --api
# The real folder for the upload: make-asset-release.sh collects the 10 files and checks them against the manifest.
MK="$root/webapp-build/make-asset-release.sh"
head -c 100 /dev/zero > "$tmp/fake-asset.tar.gz"
refuse_with "asset release: folder with a wrong build is refused" "size mismatch" "$MK" "$tmp/fake-asset.tar.gz" "$tmp/up-bad"
if [[ -f ${N4A_WEBAPP_ASSET:-} ]]; then
	check "asset release: folder with the real build = manifest" "$MK" "$N4A_WEBAPP_ASSET" "$tmp/up-ok"
	[[ $(ls "$tmp/up-ok" | wc -l) == 10 ]] && ok "asset release: 10 files in the folder" || bad "asset release: not 10 files"
else echo "SKIP asset release: real folder needs N4A_WEBAPP_ASSET (local only)"; fi
check "asset release: README describes the check" grep -q 'check-asset-release.sh --api' "$root/webapp-build/README.md"

# --- 4f. App Store upload: https download URL of a note4all archive only ------------------------------------
U="$root/release/upload-appstore.sh"
check "upload: https URL (dry run)" env DRY_RUN=1 "$U" https://github.com/notDIRK/note4all/releases/download/v1.2.3/note4all-1.2.3.tar.gz "$tmp/pa.tar.gz.sig"
refuse_with "upload: http URL is refused" "must be https" env DRY_RUN=1 "$U" http://github.com/notDIRK/note4all/releases/download/v1.2.3/note4all-1.2.3.tar.gz "$tmp/pa.tar.gz.sig"
refuse_with "upload: other file name is refused" "not a note4all archive URL" env DRY_RUN=1 "$U" https://github.com/notDIRK/note4all/releases/download/v1.2.3/other.tar.gz "$tmp/pa.tar.gz.sig"

# --- 5. Certificate in the repo: the one Nextcloud issued for note4all ---------------------------------------
crt=$root/release/note4all.crt
check "certificate: subject CN=note4all" bash -c "openssl x509 -in '$crt' -noout -subject | grep -Eq 'CN ?= ?note4all\$'"
check "certificate: issued by Nextcloud's code signing CA" bash -c "openssl x509 -in '$crt' -noout -issuer | grep -q 'Nextcloud Code Signing Intermediate Authority'"
check "certificate: valid for at least 30 more days" openssl x509 -in "$crt" -noout -checkend 2592000

# --- 6. Source notice (AGPL §13) in the web app build -------------------------------------------------------
w=$tmp/web; mkdir -p "$w"
printf '<!DOCTYPE html><html><head><script src="./environment.js"></script></head><body></body></html>' > "$w/index.html"
printf 'x,w("license_link",(0,C._)("Open-source licences"),"https://raw.githubusercontent.com/laurent22/joplin/refs/heads/dev/readme/licenses.md");var te=1' > "$w/app.bundle.js"
check "source notice: added" env RELEASE_CONF="$tmp/rel-a0.conf" "$root/patches/add-source-notice.sh" "$w" 1.2.3
if [[ -f $w/source.html ]]; then
	for s in 'https://github.com/notDIRK/note4all/tree/v1.2.3' '20301fdae662c52eae22ba6b2f008e83a00fd5bf' 'third-party-licenses.txt' 'AGPL' 'webapp-build/notdirk.patch'; do
		grep -qF "$s" "$w/source.html" && ok "source notice: names $s" || bad "source notice: $s missing"
	done
	grep -q '<script' "$w/source.html" && bad "source notice: has a script" || ok "source notice: no script"
else bad "source notice: no source.html"; fi
[[ -s $w/third-party-licenses.txt ]] && ok "source notice: licence list in the build" || bad "source notice: licence list in the build"
[[ $(grep -o 'w("note4all_source"' "$w/app.bundle.js" | wc -l) == 1 ]] && ok "source notice: link in the web app's More info" || bad "source notice: link in the bundle"
grep -qF '"./source.html")' "$w/app.bundle.js" && ok "source notice: link target" || bad "source notice: link target"
refuse_with "source notice: second run is refused" "already in the build" env RELEASE_CONF="$tmp/rel-a0.conf" "$root/patches/add-source-notice.sh" "$w" 1.2.3
grep -qF 'Note4ALL: <a href="https://github.com/notDIRK/note4all/blob/v1.2.3/LICENSE">AGPL-3.0</a>' "$w/source.html" && ok "source notice: Note4ALL licence from release.conf" || bad "source notice: Note4ALL licence"
grep -qF 'Note4ALL: source code and licences (AGPL-3.0)' "$w/app.bundle.js" && ok "source notice: link names the licence" || bad "source notice: link text"
# The Note4ALL licence is one line in release/release.conf: the licence named on the page and in the link follows it.
conf "$tmp/release-orlater.conf" AGPL-3.0-or-later 1
mkdir -p "$tmp/web3"; cp "$tmp/web/index.html" "$tmp/web3/"
printf 'x,w("license_link",(0,C._)("Open-source licences"),"https://raw.githubusercontent.com/laurent22/joplin/refs/heads/dev/readme/licenses.md");var te=1' > "$tmp/web3/app.bundle.js"
check "source notice: with another licence setting" env RELEASE_CONF="$tmp/release-orlater.conf" "$root/patches/add-source-notice.sh" "$tmp/web3" 1.2.3
grep -qF '/LICENSE">AGPL-3.0-or-later</a>, Copyright (c) notDIRK' "$tmp/web3/source.html" 2>/dev/null && grep -qF '(AGPL-3.0-or-later)","./source.html"' "$tmp/web3/app.bundle.js" \
	&& ok "source notice: licence follows release.conf" || bad "source notice: licence does not follow release.conf"
grep -qF '/releases/download/v1.2.3/joplin-source-20301fdae662c52eae22ba6b2f008e83a00fd5bf.tar.gz' "$tmp/web3/source.html" 2>/dev/null \
	&& grep -qF "$(sed -n 's/^UPSTREAM_SOURCE_SHA256=//p' "$root/release/release.conf")" "$tmp/web3/source.html" \
	&& ok "source notice: names the attached upstream archive with its sha256" || bad "source notice: attached upstream archive not named"
grep -qF 'joplin-source-' "$w/source.html" 2>/dev/null && bad "source notice: names an upstream archive that is not attached" || ok "source notice: no upstream archive link when not attached"
grep -qF 'Copyright (C) Laurent Cozic and contributors, under AGPL-3.0-or-later' "$root/LICENSE" && ok "LICENSE: Joplin is AGPL-3.0-or-later" || bad "LICENSE: Joplin licence designation"
mkdir -p "$tmp/web2"; cp "$w/index.html" "$tmp/web2/"; echo 'no anchor' > "$tmp/web2/app.bundle.js"
refuse_with "source notice: missing anchor is refused" "not found exactly once" env RELEASE_CONF="$tmp/rel-a0.conf" "$root/patches/add-source-notice.sh" "$tmp/web2" 1.2.3

# --- 7. Third-party licence list: generator on a small monorepo fixture ------------------------------------
m=$tmp/mono; mkdir -p "$m/packages/app-mobile" "$m/packages/lib" "$m/packages/renderer" "$m/packages/fork" "$m/readme"
cat > "$m/package.json" <<'EOF'
{"name": "root", "resolutions": {"b": "2.0.0"}}
EOF
cat > "$m/packages/app-mobile/package.json" <<'EOF'
{"name": "@joplin/app-mobile", "license": "AGPL-3.0-or-later", "dependencies": {"a": "^1.0.0", "@joplin/lib": "~3.7", "@joplin/renderer": "~3.7", "@joplin/fork": "~3.7"}, "devDependencies": {"devonly": "^1.0.0", "react-dom": "^19.0.0"}}
EOF
# A workspace whose devDependency is shipped as a bundled file (like mermaid in @joplin/renderer) and a fork
# workspace with a licence of its own (like @joplin/turndown, MIT).
cat > "$m/packages/renderer/package.json" <<'EOF'
{"name": "@joplin/renderer", "license": "AGPL-3.0-or-later", "devDependencies": {"mm": "^1.0.0", "devonly": "^1.0.0"}}
EOF
cat > "$m/packages/fork/package.json" <<'EOF'
{"name": "@joplin/fork", "version": "1.0.0", "license": "MIT"}
EOF
printf 'MIT License\n\nCopyright (c) Fork Author\n' > "$m/packages/fork/LICENSE"
cat > "$m/packages/lib/package.json" <<'EOF'
{"name": "@joplin/lib", "dependencies": {"b": "^1.0.0", "ws": "^6.0.0"}}
EOF
cat > "$m/yarn.lock" <<'EOF'
__metadata:
  version: 10

"@joplin/app-mobile@workspace:packages/app-mobile":
  version: 0.0.0-use.local
  resolution: "@joplin/app-mobile@workspace:packages/app-mobile"
  dependencies:
    "@joplin/lib": "npm:~3.7"
    a: "npm:^1.0.0"
  languageName: unknown
  linkType: soft

"@joplin/lib@npm:~3.7, @joplin/lib@workspace:packages/lib":
  version: 0.0.0-use.local
  resolution: "@joplin/lib@workspace:packages/lib"
  dependencies:
    b: "npm:^1.0.0"
  languageName: unknown
  linkType: soft

"a@npm:^1.0.0":
  version: 1.0.1
  resolution: "a@npm:1.0.1"
  dependencies:
    c: "npm:^3.0.0"
  languageName: node
  linkType: hard

"b@npm:2.0.0":
  version: 2.0.0
  resolution: "b@npm:2.0.0"
  languageName: node
  linkType: hard

"b@npm:^1.0.0":
  version: 1.5.0
  resolution: "b@npm:1.5.0"
  languageName: node
  linkType: hard

"c@npm:^3.0.0":
  version: 3.1.0
  resolution: "c@npm:3.1.0"
  languageName: node
  linkType: hard

"ws@npm:^6.0.0":
  version: 6.2.3
  resolution: "ws@npm:6.2.3"
  languageName: node
  linkType: hard

"mm@npm:^1.0.0":
  version: 1.2.0
  resolution: "mm@npm:1.2.0"
  dependencies:
    mmdep: "npm:^2.0.0"
  languageName: node
  linkType: hard

"mmdep@npm:^2.0.0":
  version: 2.0.1
  resolution: "mmdep@npm:2.0.1"
  languageName: node
  linkType: hard

"devonly@npm:^1.0.0":
  version: 1.0.0
  resolution: "devonly@npm:1.0.0"
  languageName: node
  linkType: hard

"react-dom@npm:^19.0.0":
  version: 19.0.0
  resolution: "react-dom@npm:19.0.0"
  languageName: node
  linkType: hard
EOF
cat > "$m/readme/licenses.md" <<'EOF'
# License information

## Production dependencies

### a@1.0.1, b@2.0.0

**MIT**:

```
Copyright (c) A and B

Permission is hereby granted ...
```

### react-dom@19.0.0

**MIT**:

```
Copyright (c) Meta
```
EOF
G="$root/webapp-build/third-party-licenses.py"
printf '{"files": [], "vendored": [], "spdx_version": "v3.27.0"}' > "$tmp/files0.json"
refuse_with "licences: package without licence (c) is refused offline" "NO LICENCE FOUND" python3 -I "$G" --offline --files "$tmp/files0.json" "$m" "$tmp/l1.md"
has 'c@3.1.0' && ok "licences: names the package without licence" || bad "licences: names the package without licence"
SPDX=https://raw.githubusercontent.com/spdx/license-list-data/v3.27.0/text
cat > "$tmp/extra.json" <<EOF
{"c@3.1.0": {"license": "ISC", "text": "Copyright (c) C"}, "devonly@1.0.0": {"license": "MIT", "text": "x"}, "b@1.5.0": {"license": "MIT", "text": "x"},
 "mm@1.2.0": {"license": "MIT", "text": "", "author": "MM Author"}, "mmdep@2.0.1": {"license": "ISC", "text": "Copyright (c) MMDEP"},
 "url:$SPDX/MIT.txt": "MIT STANDARD LICENCE TEXT", "url:$SPDX/OFL-1.1.txt": "OFL STANDARD LICENCE TEXT",
 "url:https://example.org/vendored.txt": "VENDORED LICENCE TEXT", "ws@6.2.3": {"license": "MIT", "text": "Copyright (c) WS"}}
EOF
cat > "$tmp/files1.json" <<'EOF'
{"files": [{"match": "pluginAssets/mm/*", "package": "mm", "from": "@joplin/renderer"},
           {"match": "f.ttf", "package": "a", "from": "@joplin/app-mobile", "font": "F", "license": "OFL-1.1", "copyright": "Copyright (c) F Fonts"}],
 "vendored": [{"name": "vend.js", "license": "MIT", "url": "https://example.org/vendored.txt"}], "spdx_version": "v3.27.0"}
EOF
check "licences: complete with extra licence data" python3 -I "$G" --offline --files "$tmp/files1.json" --extra "$tmp/extra.json" "$m" "$tmp/l2.md"
for s in 'a@1.0.1' 'b@2.0.0' 'c@3.1.0' 'react-dom@19.0.0' 'Copyright (c) A and B' 'Copyright (c) C' 'ISC' \
	'mm@1.2.0' 'mmdep@2.0.1' 'Copyright (c) MMDEP' '@joplin/fork@1.0.0: MIT' 'Copyright (c) Fork Author' \
	'MM Author' 'ws@6.2.3' 'MIT STANDARD LICENCE TEXT' 'f.ttf' 'Copyright (c) F Fonts' 'OFL STANDARD LICENCE TEXT' 'vend.js' 'VENDORED LICENCE TEXT'; do
	grep -qF -- "$s" "$tmp/l2.md" 2>/dev/null && ok "licences: lists $s" || bad "licences: $s missing"
done
grep -qF 'devonly' "$tmp/l2.md" 2>/dev/null && bad "licences: lists a build-only dev dependency" || ok "licences: no build-only dev dependency"
grep -qF 'b@1' "$tmp/l2.md" 2>/dev/null && bad "licences: ignores the root resolution" || ok "licences: root resolution b@2.0.0 used"
grep -qE '^- @joplin/renderer' "$tmp/l2.md" 2>/dev/null && bad "licences: AGPL workspace listed as third party" || ok "licences: AGPL workspace counted as Joplin"
printf '{"files": [{"match": "x.js", "package": "nothere", "from": "@joplin/app-mobile"}], "vendored": []}' > "$tmp/files2.json"
refuse_with "licences: bundled file from a package outside the closure is refused" "nothere" python3 -I "$G" --offline --files "$tmp/files2.json" --extra "$tmp/extra.json" "$m" "$tmp/l3.md"
# Coverage: every shipped plugin asset, font and wasm file of the build has a source in bundled-files.json.
C="$here/check-licence-coverage.py"
check "coverage: shipped files of the real build are covered" python3 -I "$C" "$root/webapp-files.txt" "$root/webapp-build/bundled-files.json" "$root/webapp-build/THIRD-PARTY-LICENSES.md"
printf 'pluginAssets/new/thing.js\napp.bundle.js\n' > "$tmp/wf.txt"
refuse_with "coverage: a new plugin asset without source is refused" "pluginAssets/new/thing.js" python3 -I "$C" "$tmp/wf.txt" "$root/webapp-build/bundled-files.json" "$root/webapp-build/THIRD-PARTY-LICENSES.md"
printf 'f.ttf\n' > "$tmp/wf2.txt"
printf '# x\n\n## Packages\n\n- other@1.0.0: MIT\n\n## Bundled files\n\n- `f.ttf`: a@1.0.1; licence of the file: **OFL-1.1**\n' > "$tmp/list-min.md"
refuse_with "coverage: a package missing from the licence list is refused" "package a not in the licence list" python3 -I "$C" "$tmp/wf2.txt" "$tmp/files1.json" "$tmp/list-min.md"
mkdir -p "$tmp/ban"; printf '/*! @license MIT\n * Based on coi-serviceworker v0.1.7 */\n\n/** @license React\n * react.production.js */\n' > "$tmp/ban/a.bundle.js.LICENSE.txt"
check "coverage: licence banners of the real build's kind are covered" python3 -I "$C" --banners "$tmp/ban" "$root/webapp-files.txt" "$root/webapp-build/bundled-files.json" "$root/webapp-build/THIRD-PARTY-LICENSES.md"
printf '/*! unknown-lib v1 | @license MIT */\n' > "$tmp/ban/b.bundle.js.LICENSE.txt"
refuse_with "coverage: unknown licence banner is refused" "banner without source" python3 -I "$C" --banners "$tmp/ban" "$root/webapp-files.txt" "$root/webapp-build/bundled-files.json" "$root/webapp-build/THIRD-PARTY-LICENSES.md"
grep -q '^### coi-serviceworker' "$root/webapp-build/THIRD-PARTY-LICENSES.md" && ok "licences: coi-serviceworker listed" || bad "licences: coi-serviceworker missing"
check "licences: committed list is complete (no package without licence)" bash -c "grep -q '^Packages: [0-9]' '$root/webapp-build/THIRD-PARTY-LICENSES.md' && ! grep -q 'NO LICENCE FOUND' '$root/webapp-build/THIRD-PARTY-LICENSES.md'"

# --- 8. Release workflow rules -----------------------------------------------------------------------------
# CI runs the source patch checks on the upstream source of the pinned build (no install), as a required job.
python3 -I - "$root/.github/workflows/ci.yml" "$root/release/ci-required.txt" <<'PY' && ok "ci.yml: source patch checks are a required job" || bad "ci.yml: source patch checks missing or not required"
import sys, yaml
wf = yaml.safe_load(open(sys.argv[1])); req = open(sys.argv[2]).read().splitlines()
jobs = [j for j in wf['jobs'].values() if any('tests/check-source-patches.sh' in (st.get('run') or '') for st in j.get('steps', []))]
sys.exit(0 if len(jobs) == 1 and jobs[0].get('name') in req and 'if' not in jobs[0] else 1)
PY
check "release.yml: rules" python3 -I "$here/check-workflows.py" "$root/.github/workflows/release.yml" "$root/.github/workflows/ci.yml"
# The rule check must catch each kind of break (negative controls on copies of the real workflow).
breakwf() { # name: a copy of the real workflow with one rule broken
	python3 -I - "$1" "$root/.github/workflows/release.yml" "$tmp/wf-$1.yml" <<'PY'
import re, sys
name, src, dst = sys.argv[1:4]; s = open(src).read()
t = {'unpinned-action': lambda s: re.sub(r'(uses: [^@\s]+)@[0-9a-f]{40}', r'\1@v4', s, count=1),
     'secret-in-run': lambda s: s.replace('run: |', 'run: |\n          echo "${{ secrets.APPSTORE_TOKEN }}"', 1),
     'no-environment': lambda s: s.replace('environment: appstore', 'environment: other'),
     'branch-trigger': lambda s: s.replace('tags:', 'branches: [main]\n    tags:', 1),
     'no-cleanup': lambda s: s.replace('if: always()', 'if: success()'),
     'write-all': lambda s: s.replace('permissions:\n  contents: read', 'permissions: write-all', 1),
     'job-write-all': lambda s: s.replace('      contents: write', '      contents: write\n      actions: write', 1),
     'expr-in-run': lambda s: s.replace('run: |', 'run: |\n          echo "${{ github.event.head_commit.message }}"', 1),
     'vars-in-run': lambda s: s.replace('run: |', 'run: |\n          echo "${{ vars.WEBAPP_URL }}"', 1),
     'no-main-check': lambda s: s.replace('MAIN_REF=origin/main', 'MAIN_REF=', 1),
     'token-elsewhere': lambda s: s.replace('run: tests/test-release.sh', 'env:\n          GH_TOKEN: ${{ github.token }}\n        run: tests/test-release.sh', 1),
     'commented-call': lambda s: s.replace('          MAIN_REF=origin/main release/check-tag.sh', '          : MAIN_REF=origin/main release/check-tag.sh', 1),
     'no-key-check': lambda s: s.replace('-passin pass:', '-passin pass:x', 1),
     'no-ci-gate': lambda s: s.replace('          release/check-ci.sh "$GITHUB_SHA"', '          : release/check-ci.sh "$GITHUB_SHA"', 1),
     'ci-gate-late': lambda s: s.replace('        run: ./fetch-webapp.sh', '        run: ./fetch-webapp.sh\n\n      - name: late gate\n        env:\n          GH_TOKEN: ${{ github.token }}\n        run: release/check-ci.sh "$GITHUB_SHA"', 1).replace('          release/check-ci.sh "$GITHUB_SHA"', '          true', 1),
     'no-checks-read': lambda s: re.sub(r'\n      checks: read[^\n]*', '', s, count=1),
     'checks-write': lambda s: s.replace('      checks: read', '      checks: write', 1)}[name](s)
assert t != s, 'breaker did not change anything: ' + name
open(dst, 'w').write(t)
PY
	[[ -s $tmp/wf-$1.yml ]] || { bad "release.yml breaker $1 does not apply to the workflow"; return; }
	refuse "release.yml rules catch: $1" python3 -I "$here/check-workflows.py" "$tmp/wf-$1.yml" "$root/.github/workflows/ci.yml"
}
for b in unpinned-action secret-in-run no-environment branch-trigger no-cleanup write-all job-write-all expr-in-run vars-in-run no-main-check token-elsewhere commented-call no-key-check no-ci-gate ci-gate-late no-checks-read checks-write; do breakwf $b; done
# The CI gate's list of required jobs must be exactly the jobs of ci.yml (with the Nextcloud matrix spelled out).
sed 's/nextcloud: \[.33., .34., .35.\]/nextcloud: ['"'"'33'"'"', '"'"'34'"'"', '"'"'35'"'"', '"'"'36'"'"']/' "$root/.github/workflows/ci.yml" > "$tmp/ci-more.yml"
cmp -s "$tmp/ci-more.yml" "$root/.github/workflows/ci.yml" && bad "ci.yml breaker (Nextcloud 36) does not apply" || \
	refuse_with "release.yml rules catch: CI job not in release/ci-required.txt" "HTTP checks on Nextcloud 36" python3 -I "$here/check-workflows.py" "$root/.github/workflows/release.yml" "$tmp/ci-more.yml"
# D-c6b: a tag push starts no second CI run; the release gate takes the green CI of the same commit on main.
sed '0,/^    branches: \[.\*\*.\]$/s//&\n    tags: ['"'"'v*'"'"']/' "$root/.github/workflows/ci.yml" > "$tmp/ci-tags.yml"
cmp -s "$tmp/ci-tags.yml" "$root/.github/workflows/ci.yml" && bad "ci.yml breaker (tag trigger) does not apply" || \
	refuse_with "ci.yml rules catch: CI runs again on the tag push" "tag push" python3 -I "$here/check-workflows.py" "$root/.github/workflows/release.yml" "$tmp/ci-tags.yml"
grep -v 'info.xml schema' "$root/release/ci-required.txt" > "$tmp/ci-req-less.txt"
refuse_with "release.yml rules catch: required job missing in release/ci-required.txt" "info.xml schema" python3 -I "$here/check-workflows.py" "$root/.github/workflows/release.yml" "$root/.github/workflows/ci.yml" "$tmp/ci-req-less.txt"


# sign-app with relative key/certificate paths (release run 0.1.0 failed so: occ changes into the server folder).
mkdir -p "$tmp/occsrv" "$tmp/relapp/appinfo"; echo x > "$tmp/relapp/a.txt"
cat > "$tmp/fakephp" <<'FAKE'
#!/bin/bash
cd "$(dirname "$1")" || exit 1
for a in "${@:2}"; do case $a in --privateKey=*) k=${a#*=};; --certificate=*) c=${a#*=};; --path=*) p=${a#*=};; esac; done
[[ -r $k ]] || { echo "Private key \"$k\" does not exists."; exit 1; }
[[ -r $c ]] || { echo "Certificate \"$c\" does not exists."; exit 1; }
echo '{"hashes":{"a.txt":"x"}}' > "$p/appinfo/signature.json"
FAKE
chmod +x "$tmp/fakephp"; touch "$tmp/occsrv/occ"
check "sign-app: relative key and certificate paths work although occ changes its folder" \
	env -C "$tmp" NC_SERVER_DIR="$tmp/occsrv" PHP="$tmp/fakephp" "$root/release/sign-app.sh" relapp k.key c.crt

# App Store categories (D-baa): listed under "Office & text" and "Organization", where note apps are searched for.
cats=$(grep -o '<category>[a-z-]*</category>' "$root/app/note4all/appinfo/info.xml" | sed 's/<[^>]*>//g' | sort | tr '\n' ' ')
[[ $cats == "office organization " ]] && ok "info.xml: App Store categories office + organization" || bad "info.xml: App Store categories office + organization (got: $cats)"


# CI pulls the official Nextcloud image through Google's public Docker Hub mirror (D-baf: Docker Hub refused the
# GitHub runners on 16.12.); a plain "nextcloud:" reference would go to Docker Hub again.
grep -q '"mirror.gcr.io/library/nextcloud:$V-apache"' "$root/tests/ci-integration.sh" && ! grep -qE '"nextcloud:\$V' "$root/tests/ci-integration.sh" \
	&& ok "ci-integration: Nextcloud image from mirror.gcr.io" || bad "ci-integration: Nextcloud image from mirror.gcr.io"

exit $fails
