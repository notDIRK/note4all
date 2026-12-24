#!/bin/bash
# CI gate of the release: goes on only if every job of the CI workflow (release/ci-required.txt, kept equal to the
# jobs of .github/workflows/ci.yml by tests/check-workflows.py) passed for exactly this commit. Reads the commit's
# check runs through the GitHub API; only runs of GitHub Actions count, and per job the newest run decides (a failed
# run that was re-run with success counts as passed). Jobs still queued or running are waited for up to CI_WAIT
# seconds (a tag push starts no CI of its own, D-c6b: the runs are those of the push to main); a failed, cancelled or skipped job, a job
# without a run, an unreadable answer or a failing API call stops the release before anything is built or signed.
# Usage: GH_TOKEN=... GITHUB_REPOSITORY=owner/repo [CI_WAIT=2400] [CI_POLL=30] release/check-ci.sh <commit SHA>
set -euo pipefail
SHA=${1:?commit missing}; REPO=${GITHUB_REPOSITORY:?GITHUB_REPOSITORY missing}
R=$(cd "$(dirname "$0")" && pwd)
die() { echo "check-ci: $*" >&2; exit 1; }
[[ $SHA =~ ^[0-9a-f]{40}$ ]] || die "$SHA is not a commit SHA"
end=$(( SECONDS + ${CI_WAIT:-2400} ))
out=$(mktemp); trap 'rm -f "$out"' EXIT
while :; do
	gh api --paginate "repos/$REPO/commits/$SHA/check-runs?per_page=100" > "$out" || die "gh api failed"
	rc=0; python3 -I "$R/ci-verdict.py" "$SHA" "$R/ci-required.txt" < "$out" || rc=$?
	case $rc in
		0) echo "check-ci: every required CI job passed for $SHA"; exit 0;;
		2) (( SECONDS < end )) || die "CI still running for $SHA after ${CI_WAIT:-2400} s";
		   sleep "${CI_POLL:-30}";;
		*) die "CI of $SHA is not green";;
	esac
done
