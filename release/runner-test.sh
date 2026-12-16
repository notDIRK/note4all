#!/bin/bash
# Reproduces the signing part of the release workflow in a throwaway Ubuntu 24.04 container (like the GitHub runner
# ubuntu-24.04), then checks the signed app with the real `occ integrity:check-app` of a throwaway Nextcloud.
# No real key: a throwaway CA and a certificate CN=note4all issued by it. Containers run with --rm.
#  1. runner: only php8.3-cli -> occ-preflight must stop with "no PHP database driver" (the failure the bare
#     runner shows as "Environment not properly prepared");
#  2. runner: the packages of the workflow's Tools step (read from release.yml) -> occ-preflight ok,
#     release/build-release.sh (occ integrity:sign-app + archive signature + verify-package.py);
#  3. nextcloud:33-apache with the throwaway CA as root certificate: integrity:check-app on the unpacked archive
#     must be empty; after changing a file and adding one it must name INVALID_HASH and EXTRA_FILE.
# Usage: release/runner-test.sh [work dir]   (the web app must be built: ./fetch-webapp.sh)
#   NC_SERVER_DIR  Nextcloud server folder (otherwise release/get-nextcloud.sh downloads it into the work dir)
set -euo pipefail
# Git hooks run with GIT_DIR etc. set; throwaway repos below must not reach the real repository.
unset $(git rev-parse --local-env-vars)
R=$(cd "$(dirname "$0")/.." && pwd)
W=${1:-$(mktemp -d)}; mkdir -p "$W"; W=$(cd "$W" && pwd)
V=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' "$R/app/note4all/appinfo/info.xml")
[[ -f $R/app/note4all/webapp/n4a-files~json.n4a ]] || { echo "runner-test: web app not built (./fetch-webapp.sh)" >&2; exit 1; }
trap 'rm -f "$W/ca.key" "$W/leaf.key"' EXIT
step() { echo; echo "== $*"; }
step "checkout like the runner's: tracked files (incl. uncommitted changes) as a fresh repository, plus the built web app"
rm -rf "$W/repo"; mkdir -p "$W/repo"
( cd "$R" && git ls-files -co --exclude-standard -z | xargs -0 cp --parents -t "$W/repo/" )
git -C "$W/repo" init -q && git -C "$W/repo" add -A && git -C "$W/repo" -c user.name=t -c user.email=t@example.com commit -qm runner
cp -r "$R/app/note4all/webapp" "$W/repo/app/note4all/"
step "Nextcloud server for occ"
NC=${NC_SERVER_DIR:-}
if [[ -z $NC ]]; then
	if [[ -f $W/nc/nextcloud/occ ]]; then NC=$W/nc/nextcloud; else NC=$("$R/release/get-nextcloud.sh" "$W/nc"); fi
fi
step "throwaway CA and certificate CN=note4all (never the real ones)"
# throwaway keys in the work dir, removed by the trap, never printed
( umask 077
  openssl req -x509 -newkey rsa:2048 -nodes -keyout "$W/ca.key" -out "$W/ca.crt" -subj "/CN=Throwaway Root" -days 2 >/dev/null 2>&1
  openssl req -newkey rsa:4096 -nodes -keyout "$W/leaf.key" -out "$W/leaf.csr" -subj /CN=note4all >/dev/null 2>&1
  openssl x509 -req -in "$W/leaf.csr" -CA "$W/ca.crt" -CAkey "$W/ca.key" -CAcreateserial -out "$W/leaf.crt" -days 2 >/dev/null 2>&1 )
pk=$(python3 -I -c 'import re,sys,yaml; w=yaml.safe_load(open(sys.argv[1]))
for j in w["jobs"].values():
    for s in j["steps"]:
        if s.get("name","").startswith("Tools"): print(" ".join(re.findall(r"\b(?:php[\w.-]+|python3-[\w-]+)", s["run"])))' "$R/.github/workflows/release.yml")
echo "workflow packages: $pk"
rm -rf "$W/dist"
step "Ubuntu 24.04 runner: preflight without a database driver must fail, with the workflow's packages must pass, then sign"
docker run --rm -e PK="$pk" -e W="$W" -e NC="$NC" -e V="$V" -e HU="$(id -u)" -v "$W:$W" -v "$NC:$NC" ubuntu:24.04 bash -euc '
	export DEBIAN_FRONTEND=noninteractive
	apt-get update -qq >/dev/null && apt-get install -y -qq --no-install-recommends php8.3-cli openssl git ca-certificates python3 bzip2 >/dev/null
	useradd -u "$HU" -m runner 2>/dev/null || true
	run() { su runner -c "cd $W/repo && $*"; }
	if out=$(run "NC_SERVER_DIR=$NC release/occ-preflight.sh" 2>&1); then echo "FAIL: preflight passed without database driver"; exit 1; fi
	echo "PASS (expected stop): $out"
	apt-get install -y -qq --no-install-recommends $PK >/dev/null
	run "NC_SERVER_DIR=$NC release/occ-preflight.sh"
	run "NC_SERVER_DIR=$NC TMPDIR=$W release/build-release.sh $V $W/leaf.key $W/leaf.crt $W/dist"
'
step "real occ integrity:check-app with the throwaway CA as root"
docker run --rm -v "$W:/w:ro" -e V="$V" nextcloud:33-apache bash -euc '
	cp -a /usr/src/nextcloud /tmp/nc && cd /tmp/nc
	php occ maintenance:install --database sqlite --admin-user admin --admin-pass "throwaway-$RANDOM-pass" >/dev/null
	cp /w/ca.crt resources/codesigning/root.crt
	tar -xzf /w/dist/note4all-$V.tar.gz -C apps
	out=$(php occ integrity:check-app note4all --path=/tmp/nc/apps/note4all)
	[[ -z $out ]] || { echo "FAIL: check-app reports"; echo "$out"; exit 1; }
	echo "PASS: integrity:check-app note4all: no errors"
	echo x >> apps/note4all/appinfo/info.xml; echo x > apps/note4all/extra.txt
	out=$(php occ integrity:check-app note4all --path=/tmp/nc/apps/note4all 2>&1) || true   # exits non-zero on findings
	grep -q INVALID_HASH <<<"$out" && grep -q EXTRA_FILE <<<"$out" || { echo "FAIL: tampering not found"; echo "$out"; exit 1; }
	echo "PASS: tampered app: INVALID_HASH and EXTRA_FILE"
'
step "runner test passed: $W/dist/note4all-$V.tar.gz"
