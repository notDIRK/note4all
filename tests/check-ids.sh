#!/bin/bash
# No internal decision IDs (D- and three hex digits, from the planning notes) in the published files: README,
# CHANGELOG, app, tests, release scripts. They mean nothing to readers of the repository. Not checked: webapp-build/
# (the patches of the reproducible web app build; a change there changes the build) and this file.
# Usage: tests/check-ids.sh (exit 0 = none found)
set -u
cd "$(dirname "$0")/.."
hits=$(git ls-files -z | grep -zv -E '^(webapp-build/|tests/check-ids\.sh$)' | xargs -0 grep -n -I -E '(^|[^A-Za-z0-9_-])D-[0-9a-f]{3}([^0-9A-Za-z_]|$)' 2>/dev/null)
if [[ -n $hits ]]; then
	echo "FAIL decision IDs in published files ($(wc -l <<<"$hits")):"
	head -20 <<<"$hits" | cut -c1-160
	exit 1
fi
echo "PASS no decision IDs in published files"
