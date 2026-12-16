#!/bin/bash
# Source offer for the users of the web app (AGPL-3.0 §13) and notice of the modifications (§5a).
# Usage: patches/add-source-notice.sh <web app build dir> <Note4ALL version>
# Adds to the build:
#  - source.html: where the Corresponding Source of this exact version is (repository tag, upstream Joplin commit,
#    build script, source patch, the build steps in patches/), the list of modifications and the licences;
#  - third-party-licenses.txt: copy of webapp-build/THIRD-PARTY-LICENSES.md (licences of the packages in the web app);
#  - a link "Note4ALL: source code and licences" in the web app's Configuration > More info, next to upstream's
#    "Open-source licences" link.
# No script in source.html; it uses the build's own info-page.css, so it works under the app's policy.
set -euo pipefail
W=${1:?web app build dir missing}
V=${2:?Note4ALL version missing}
R=$(cd "$(dirname "$0")/.." && pwd)
[[ $V =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]] || { echo "add-source-notice: bad version '$V'" >&2; exit 1; }
[[ ! -e $W/source.html ]] || { echo "add-source-notice: source.html already in the build" >&2; exit 1; }
# shellcheck source=../webapp-build/webapp.conf
. "$R/webapp-build/webapp.conf"
# shellcheck source=../release/release.conf
. "${RELEASE_CONF:-$R/release/release.conf}"
[[ $NOTE4ALL_LICENSE =~ ^AGPL-3\.0(-only|-or-later)?$ ]] || { echo "add-source-notice: NOTE4ALL_LICENSE '$NOTE4ALL_LICENSE' is not AGPL-3.0[-only|-or-later]" >&2; exit 1; }
export NOTE4ALL_LICENSE
[[ -s $R/webapp-build/THIRD-PARTY-LICENSES.md ]] || { echo "add-source-notice: webapp-build/THIRD-PARTY-LICENSES.md missing" >&2; exit 1; }

python3 -I - "$W/app.bundle.js" <<'PY'
import os, re, sys
p = sys.argv[1]; s = open(p, encoding='utf-8').read()
anchor = re.compile(r'(\w+)\("license_link",\(0,\w+\._\)\("Open-source licences"\),'
                    r'"https://raw\.githubusercontent\.com/laurent22/joplin/refs/heads/dev/readme/licenses\.md"\)')
m = anchor.findall(s)
assert len(m) == 1, 'add-source-notice: "Open-source licences" link not found exactly once: upstream bundle changed'
assert 'note4all_source' not in s, 'add-source-notice: link already in the bundle'
s = anchor.sub(lambda x: x.group(0) + ',' + x.group(1)
               + '("note4all_source","Note4ALL: source code and licences (' + os.environ['NOTE4ALL_LICENSE'] + ')","./source.html")', s, count=1)
open(p, 'w', encoding='utf-8').write(s)
PY

cp "$R/webapp-build/THIRD-PARTY-LICENSES.md" "$W/third-party-licenses.txt"
REPO=https://github.com/notDIRK/note4all
TAG=v$V
UPSRC=
if [[ ${ATTACH_UPSTREAM_SOURCE:-0} == 1 ]]; then
	n=joplin-source-$WEBAPP_UPSTREAM_COMMIT.tar.gz
	UPSRC="
				<li>The same upstream source as an archive on this release: <a href=\"$REPO/releases/download/$TAG/$n\">$n</a>
					(SHA-256 <code>$UPSTREAM_SOURCE_SHA256</code>).</li>"
fi
cat > "$W/source.html" <<EOF
<!DOCTYPE html>
<html lang="en">
	<head>
		<meta charset="utf-8"/>
		<meta name="viewport" content="width=device-width,initial-scale=1.0"/>
		<meta name="robots" content="noindex"/>
		<title>Source code and licences - Note4ALL</title>
		<link rel="stylesheet" href="./info-page.css"/>
	</head>
	<body>
		<main>
			<h1>Source code and licences</h1>
			<p>This is the Joplin web app as shipped by <strong>Note4ALL $V</strong>, a Nextcloud app by notDIRK.
			It is free software under the GNU Affero General Public License (AGPL), like Joplin itself:
			you may get, study, change and share its source code.</p>
			<h2>Corresponding source</h2>
			<ul>
				<li>Note4ALL $V: <a href="$REPO/tree/$TAG">$REPO/tree/$TAG</a>
					(source archives of every release: <a href="$REPO/releases/tag/$TAG">$REPO/releases/tag/$TAG</a>).</li>
				<li>Joplin, unmodified upstream source: <a href="https://github.com/laurent22/joplin/tree/$WEBAPP_UPSTREAM_COMMIT">laurent22/joplin
					commit $WEBAPP_UPSTREAM_COMMIT</a> ($WEBAPP_UPSTREAM_REF).</li>$UPSRC
				<li>How this web app is built from it: <code>webapp-build/build.sh</code>, the source patch
					<code>webapp-build/patches/</code> (resulting diff: <code>webapp-build/notdirk.patch</code>) and
					<a href="$REPO/blob/$TAG/webapp-build/README.md">webapp-build/README.md</a> in the Note4ALL repository.
					Build: $WEBAPP_ASSET, SHA-256 $WEBAPP_SHA256.</li>
				<li>Steps applied to the build when Note4ALL is packaged: <code>fetch-webapp.sh</code> and <code>patches/</code>
					in the Note4ALL repository.</li>
			</ul>
			<h2>Modified by notDIRK</h2>
			<p>Changes against upstream Joplin (see <a href="$REPO/blob/$TAG/NOTICE.md">NOTICE.md</a>, with dates):</p>
			<ul>
				<li>Sync target preset to the user's Nextcloud when the app is opened from Note4ALL (source patch).</li>
				<li>Note4ALL logo instead of the Joplin logo; the Joplin Cloud logo in the sync wizard removed; Joplin is a trademark of JOPLIN SAS.</li>
				<li>Note4ALL as the app name in the browser and as an installed app (manifest, page titles).</li>
				<li>Sandboxed frames as a document of their own, service worker with the app's security policy,
					React Native dev mode off, files stored compressed for the Nextcloud app.</li>
				<li>This page and the link to it in Configuration &gt; More info.</li>
			</ul>
			<h2>Licences</h2>
			<ul>
				<li>Joplin: <a href="https://www.gnu.org/licenses/agpl-3.0.html">AGPL-3.0-or-later</a>,
					Copyright (c) Laurent Cozic and contributors.</li>
				<li>Note4ALL: <a href="$REPO/blob/$TAG/LICENSE">$NOTE4ALL_LICENSE</a>, Copyright (c) notDIRK.</li>
				<li>Third-party packages contained in the web app: <a href="./third-party-licenses.txt">third-party-licenses.txt</a>.</li>
			</ul>
		</main>
	</body>
</html>
EOF
echo "add-source-notice: ok ($TAG, upstream ${WEBAPP_UPSTREAM_COMMIT:0:7})"
