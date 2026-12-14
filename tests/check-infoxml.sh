#!/bin/bash
# Validates appinfo/info.xml against the Nextcloud App Store schema with xmllint.
# Usage: tests/check-infoxml.sh [info.xml]   (default: app/note4all/appinfo/info.xml)
# XSD=<local copy> skips the download.
set -euo pipefail
cd "$(dirname "$0")/.."
F=$(realpath "${1:-app/note4all/appinfo/info.xml}")
X=${XSD:-}
if [[ -z $X ]]; then
	X=$(mktemp); trap 'rm -f "$X"' EXIT
	curl -sSf --retry 3 -o "$X" https://apps.nextcloud.com/schema/apps/info.xsd
fi
if command -v xmllint >/dev/null; then
	xmllint --noout --schema "$X" "$F"
else
	# No xmllint here: same check in a throwaway container.
	docker run --rm -v "$F:/w/info.xml:ro" -v "$X:/w/info.xsd:ro" alpine:3.22 \
		sh -c 'apk add -q --no-cache libxml2-utils >/dev/null && xmllint --noout --schema /w/info.xsd /w/info.xml'
fi
# The version in info.xml is the release version (CI compares it with the tag on release).
grep -q '<version>[0-9]\+\.[0-9]\+\.[0-9]\+</version>' "$F"
echo "info.xml: valid"
