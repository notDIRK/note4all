#!/bin/bash
# Proves that every setting of the two decision switches in release/release.conf keeps the checks green:
# NOTE4ALL_LICENSE (AGPL-3.0 | AGPL-3.0-or-later) x ATTACH_UPSTREAM_SOURCE (0 | 1). For each of the 4 combinations,
# in a fresh copy of the tracked files (as a new git repository, committed like a release would be): change the
# two lines, build the web app (./fetch-webapp.sh), then tests/check-webapp-build.sh and tests/test-release.sh.
# Usage: WEBAPP_URL=<web app asset, e.g. file:///.../joplin-web-v3.7.24-notdirk.tar.gz> tests/release-conf-matrix.sh
set -uo pipefail
# Git hooks run with GIT_DIR etc. set; throwaway repos below must not reach the real repository.
unset $(git rev-parse --local-env-vars)
R=$(cd "$(dirname "$0")/.." && pwd)
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
fails=0
for lic in AGPL-3.0 AGPL-3.0-or-later; do
	for att in 0 1; do
		d=$T/$lic-$att; mkdir -p "$d"
		( cd "$R" && git ls-files -co --exclude-standard -z | xargs -0 cp --parents -t "$d/" ) \
			|| { echo "FAIL copy of the tracked files to $d"; fails=1; continue; }
		sed -i -e "s/^NOTE4ALL_LICENSE=.*/NOTE4ALL_LICENSE=$lic/" -e "s/^ATTACH_UPSTREAM_SOURCE=.*/ATTACH_UPSTREAM_SOURCE=$att/" "$d/release/release.conf"
		git -C "$d" init -q && git -C "$d" add -A && git -C "$d" -c user.name=t -c user.email=t@example.com commit -qm matrix
		out=$( cd "$d" && ./fetch-webapp.sh >/dev/null 2>&1 && tests/check-webapp-build.sh 2>&1 && tests/test-release.sh 2>&1 ); rc=$?
		n=$(grep -c '^PASS' <<<"$out"); f=$(grep -c 'FAIL' <<<"$out")
		if (( rc == 0 && f == 0 )); then echo "PASS NOTE4ALL_LICENSE=$lic ATTACH_UPSTREAM_SOURCE=$att ($n checks)"
		else echo "FAIL NOTE4ALL_LICENSE=$lic ATTACH_UPSTREAM_SOURCE=$att (exit $rc)"; grep FAIL <<<"$out" | head -5; fails=1; fi
	done
done
exit $fails
