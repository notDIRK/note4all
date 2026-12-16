#!/bin/bash
# Last build step of the web app: makes the build folder safe to lie in the app folder, which every web
# server serves as it is.
# Usage: patches/pack-webapp.sh <web app build dir>
#
# Why: Apache and nginx (Nextcloud's own configurations) serve files under the app folder directly, past the
# app's code and without its Content-Security-Policy. An HTML page of the web app opened that way would run in
# the Nextcloud origin without any of the app's limits. So no file of the web app is stored under a name with
# a type a web server knows:
#  1. the config element and the bridge script go into the entry page here (empty config; the app fills in
#     the user's config when it serves the page);
#  2. n4a-files.json lists every file with its SHA-256, type and size (the app serves only listed files; the
#     service worker uses the hashes to check its cache);
#  3. every file is stored gzip-compressed as <name with "." replaced by "~">.n4a, e.g. index~html.n4a: a web
#     server sends that as unknown bytes (no type, or application/octet-stream), never as a page or script,
#     and a browser does not sniff compressed bytes as markup;
#  4. .htaccess denies direct access as a second layer (Apache only; the names above do not rely on it).
set -euo pipefail
W=${1:?web app build dir missing}
python3 -I - "$W" <<'PY'
import base64, gzip, hashlib, json, os, sys
w = sys.argv[1]
TYPES = {'html': 'text/html; charset=utf-8', 'js': 'text/javascript; charset=utf-8', 'css': 'text/css; charset=utf-8',
         'json': 'application/json', 'wasm': 'application/wasm', 'svg': 'image/svg+xml', 'png': 'image/png',
         'ttf': 'font/ttf', 'woff': 'font/woff', 'woff2': 'font/woff2', 'txt': 'text/plain; charset=utf-8'}
idx = os.path.join(w, 'index.html'); s = open(idx, encoding='utf-8').read()
tags = '<meta name="nd-config" content=""/>\n\t\t<script src="./nd/bridge.js"></script>\n\t\t'
assert 'nd-config' not in s and s.count('<script ') >= 1, 'pack-webapp: index.html already packed or has no script'
open(idx, 'w', encoding='utf-8').write(s.replace('<script ', tags + '<script ', 1))
files = {}
for d, _, names in os.walk(w):
    for n in names:
        p = os.path.join(d, n); rel = os.path.relpath(p, w).replace(os.sep, '/')
        ext = n.rsplit('.', 1)[-1].lower() if '.' in n else ''
        assert ext in TYPES, 'pack-webapp: unknown type ' + rel
        assert '~' not in rel and not n.endswith('.n4a'), 'pack-webapp: name not packable ' + rel
        data = open(p, 'rb').read()
        files[rel] = [base64.b64encode(hashlib.sha256(data).digest()).decode(), TYPES[ext], len(data)]
open(os.path.join(w, 'n4a-files.json'), 'w').write(json.dumps(files, sort_keys=True, separators=(',', ':')))
for d, _, names in os.walk(w):
    for n in names:
        p = os.path.join(d, n)
        q = os.path.join(d, n.replace('.', '~') + '.n4a')
        assert not os.path.exists(q), 'pack-webapp: name clash ' + q
        with open(p, 'rb') as f, open(q, 'wb') as g:
            g.write(gzip.compress(f.read(), 9, mtime=0))
        os.remove(p)
open(os.path.join(w, '.htaccess'), 'w').write('# Served only through the app (index.php), never directly.\nRequire all denied\n')
PY
