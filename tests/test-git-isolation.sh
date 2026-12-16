#!/bin/bash
# Regression: the self-tests build throwaway git repos. Git hooks (pre-push) run with GIT_DIR and friends set; a
# throwaway `git init` + commit must then never reach the real repository. Runs the scripts that create throwaway
# repos with GIT_DIR pointing at a canary repository and checks that its refs and config stay as they were.
# Usage: tests/test-git-isolation.sh
set -uo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
canary=$tmp/canary
git init -q "$canary" && git -C "$canary" -c user.name=t -c user.email=t@example.com commit -q --allow-empty -m canary
state() { git -C "$canary" for-each-ref --format='%(refname) %(objectname)'; git -C "$canary" config --local --list | sort; }
before=$(state)
fails=0
for s in tests/test-checks.sh tests/test-release.sh; do
	( cd "$root" && GIT_DIR="$canary/.git" GIT_WORK_TREE="$root" "$s" > "$tmp/out" 2>&1 ) || true
	if [[ $(state) == "$before" ]]; then echo "PASS $s leaves the repository in GIT_DIR alone"
	else echo "FAIL $s changed the repository in GIT_DIR:"; diff <(echo "$before") <(state) | sed 's/^/    /'; fails=$((fails+1))
		rm -rf "$canary"; git init -q "$canary" && git -C "$canary" -c user.name=t -c user.email=t@example.com commit -q --allow-empty -m canary; before=$(state)
	fi
done
exit $((fails > 0))
