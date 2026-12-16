#!/bin/bash
# Creates the GitHub release <tag> with the given files as assets. If the release exists already (a re-run of the
# workflow after a later step failed), its assets are downloaded and compared byte for byte with the new build
# (the build is reproducible): identical -> nothing to do, the workflow goes on to the App Store upload; any
# difference or missing asset -> stop, because the published files must not change under the same version.
# Usage: GH_TOKEN=... release/publish-github.sh <tag> <notes file> <asset>...
set -euo pipefail
TAG=${1:?tag missing}; NOTES=${2:?notes file missing}; shift 2
(( $# > 0 )) || { echo "publish-github: no assets" >&2; exit 1; }
if ! gh release view "$TAG" >/dev/null 2>&1; then
	gh release create "$TAG" --verify-tag --title "Note4ALL ${TAG#v}" --notes-file "$NOTES" "$@"
	echo "publish-github: release $TAG created"
	exit 0
fi
D=$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/published.XXXXXX"); trap 'rm -rf "$D"' EXIT
gh release download "$TAG" --dir "$D"
for a in "$@"; do
	n=$(basename "$a")
	[[ -f $D/$n ]] || { echo "publish-github: $n missing in the published release $TAG; stop (fix the release by hand)" >&2; exit 1; }
	cmp -s "$a" "$D/$n" || { echo "publish-github: $n differs from the published asset of $TAG; stop (the build changed; release a new version)" >&2; exit 1; }
done
echo "publish-github: release $TAG already published with identical assets; going on"
