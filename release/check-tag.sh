#!/bin/bash
# Checks a release tag before anything is built: vX.Y.Z only (no pre-release suffix), the same version in
# app/note4all/appinfo/info.xml, a section heading "## [X.Y.Z]" at the start of a line in CHANGELOG.md, and the tagged commit is on main (a tag on a
# side branch, e.g. pushed past the branch rules, does not release). Run in the repository root.
# Usage: [MAIN_REF=origin/main] release/check-tag.sh <tag> <tagged commit>
set -euo pipefail
TAG=${1:?tag missing}; COMMIT=${2:?commit missing}; MAIN=${MAIN_REF:-origin/main}
die() { echo "check-tag: $*" >&2; exit 1; }
[[ $TAG =~ ^v([0-9]+\.[0-9]+\.[0-9]+)$ ]] || die "tag $TAG is not vX.Y.Z"
v=${BASH_REMATCH[1]}
got=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' app/note4all/appinfo/info.xml)
[[ $got == "$v" ]] || die "info.xml version $got does not match tag $TAG"
# at the start of a line, as the release workflow cuts the release notes (another heading would give empty notes)
grep -q "^## \[${v//./\\.}\]" CHANGELOG.md || die "CHANGELOG.md has no section [$v]"
git merge-base --is-ancestor "$COMMIT" "$MAIN" 2>/dev/null || die "tagged commit $COMMIT is not on $MAIN"
echo "check-tag: $TAG ok (version $v, commit on $MAIN)"
