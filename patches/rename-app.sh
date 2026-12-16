#!/bin/bash
# Shows the web app under the name Note4ALL in the browser and as an installed app (D-b9d), where upstream calls it
# "Joplin Web"/"Joplin". Usage: patches/rename-app.sh <web app build dir>
# Changed, each string exactly once or the build stops (upstream changed):
#  - manifest.json: name, short_name (install dialog, home screen, app list) and the app name in the two
#    screenshot labels ("Welcome to Joplin" there is the title of the note shown in the screenshot and stays);
#  - index.html: <title>, home screen name (apple-mobile-web-app-title, application-name), description and
#    og:description, which now say that Note4ALL is based on the Joplin web app;
#  - closed.html, just-one-client.html: title and the app name in the text (not the code: closeAllJoplinWebTabs);
#  - app.bundle.js: the English-only due-date notice "... not supported by Joplin Web."
# Not changed, on purpose: copyright and licence notices, the About/More info attribution and the source offer
# (AGPL-3.0 §5, §7, §13); the welcome notes (content of the upstream notes in every language); texts translated
# through the catalogs (their English text is the lookup key in ~70 languages, e.g. "At present, Joplin Web can
# only be open in one tab at a time..."); "Joplin" where it names the format, the sync folder or Joplin Cloud.
set -euo pipefail
W=${1:?web app build dir missing}
python3 -I - "$W" <<'PY'
import json, os, sys
w = sys.argv[1]
N = 'Note4ALL'

def edit(rel, pairs):
    p = os.path.join(w, rel); s = open(p, encoding='utf-8').read()
    for old, new in pairs:
        assert s.count(old) == 1, f'rename-app: {rel}: {old!r} not found exactly once (upstream changed)'
        s = s.replace(old, new)
    open(p, 'w', encoding='utf-8').write(s)

p = os.path.join(w, 'manifest.json'); m = json.load(open(p, encoding='utf-8'))
assert (m.get('name'), m.get('short_name')) == ('Joplin Web', 'Joplin'), 'rename-app: manifest names changed upstream'
m['name'] = m['short_name'] = N
assert len(m.get('screenshots', [])) == 2, 'rename-app: manifest screenshots changed upstream'
for s in m['screenshots']:
    assert s['label'].count(' open in Joplin on ') == 1, 'rename-app: screenshot label changed upstream'
    s['label'] = s['label'].replace(' open in Joplin on ', f' open in {N} on ')
open(p, 'w', encoding='utf-8').write(json.dumps(m, indent=4, ensure_ascii=False) + '\n')

edit('index.html', [
    ('<title>Joplin</title>',
     f'<title>{N}</title>\n\t\t<meta name="apple-mobile-web-app-title" content="{N}"/>\n\t\t<meta name="application-name" content="{N}"/>'),
    ('content="A web application that allows Joplin notes to be accessed and edited from a web browser. Joplin Web is a web build of Joplin\'s mobile app."',
     f'content="{N}: Joplin notes in your Nextcloud, accessed and edited from a web browser. {N} is based on the Joplin web app, a web build of Joplin\'s mobile app."'),
    ('content="Joplin Mobile (Web) -- Access your notes from a web browser!"',
     f'content="{N} (based on the Joplin web app) -- Access your notes from a web browser!"'),
])
edit('closed.html', [
    ('<title>Closed - Joplin</title>', f'<title>Closed - {N}</title>'),
    ('<p>The Joplin Web App has been closed from another tab.</p>', f'<p>{N} has been closed from another tab.</p>'),
])
edit('just-one-client.html', [
    ('<title>Error - Joplin</title>', f'<title>Error - {N}</title>'),
    ('Only one copy of Joplin can be open at a time', f'Only one copy of {N} can be open at a time'),
    ('At present, the Joplin web client only supports', f'At present, the {N} web client only supports'),
    ('To use Joplin in this tab', f'To use {N} in this tab'),
    ('close all other Joplin web client tabs</button>', f'close all other {N} tabs</button>'),
])
edit('app.bundle.js', [('is not supported by Joplin Web."', f'is not supported by {N}."')])
PY
node --check "$W/app.bundle.js"
echo "rename-app: ok"
