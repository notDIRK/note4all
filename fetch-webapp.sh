#!/bin/bash
# Fetches the official web app build (AGPL-3.0, source: github.com/laurent22/joplin, packages/app-mobile, `yarn web`)
# into app/note4all/webapp. Prototype: taken from the hosted build; a release must build it from source.
set -euo pipefail
cd "$(dirname "$0")"
SRC=${SRC:-https://app.joplincloud.com}
DST=app/note4all/webapp
rm -rf "$DST.tmp"; mkdir -p "$DST.tmp"
while read -r f; do
	[[ -z $f ]] && continue
	mkdir -p "$DST.tmp/$(dirname "$f")"
	curl -sSf --retry 3 -o "$DST.tmp/$f" "$SRC/$f"
done < webapp-files.txt
# Never React Native dev mode (upstream switches it on for any origin containing "localhost").
sed -i 's/^window.__DEV__ = .*/window.__DEV__ = false;/' "$DST.tmp/environment.js"
grep -q '^window.__DEV__ = false;' "$DST.tmp/environment.js"
# Prototype patch: preset the sync target when served by the Nextcloud app (window.ndConfig from bridge.js).
# Runs once settings are loaded and only if no sync target is chosen yet. A release must carry this as a
# source patch (packages/app-mobile/utils/buildStartupTasks.ts) and build from source instead.
python3 -I - "$DST.tmp/app.bundle.js" <<'PY'
import sys
p = sys.argv[1]; s = open(p, encoding='utf-8').read()
anchor = 'O("buildStartupTasks/load folders",(0,o.default)((function*(){'
assert s.count(anchor) == 1, 'anchor not found exactly once: upstream bundle changed'
assert s.count('g.default.setConstant("isJoplinCloudWebApp"') == 1, 'Setting is not "g.default" here'
preset = ('var nd=window.ndConfig;if(nd&&0===g.default.value("sync.target")){'
          'g.default.setValue("sync.5.path",nd.davUrl);g.default.setValue("sync.5.username",nd.user);'
          'g.default.setValue("sync.5.password","nextcloud-session");g.default.setValue("sync.target",5);'
          'g.default.setValue("sync.wizard.autoShowOnStartup",!1)}')
open(p, 'w', encoding='utf-8').write(s.replace(anchor, anchor + preset))
PY
grep -q 'window.ndConfig;if(nd&&0===g.default.value("sync.target"))' "$DST.tmp/app.bundle.js"
# Note4ALL logo instead of the Joplin logo; a source build runs the same script.
patches/replace-logos.sh "$DST.tmp"
rm -rf "$DST"; mv "$DST.tmp" "$DST"
echo "fetched $(find "$DST" -type f | wc -l) files, $(du -sh "$DST" | cut -f1)"
