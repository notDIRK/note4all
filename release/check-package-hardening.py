#!/usr/bin/env python3
"""Checks that a release archive carries the hardened app and the patched web app, not just any build.

Usage: check-package-hardening.py <note4all-X.Y.Z.tar.gz> [repository root]

The release build (release.yml -> fetch-webapp.sh -> build-release.sh) must produce the same web app as the
development build: the post-fetch patches in patches/ applied to the pinned web app asset. This reads the
archive itself (no Nextcloud needed) and checks:
- web app: packed (only .n4a files + .htaccess), every file of n4a-files.json present with its SHA-256;
  sandbox frame (patch-sandbox-frame.sh: frame document, versioned URL in the bundle), service worker
  (patch-serviceworker.sh: policy on every answer), __DEV__ off, sync preset, bridge in the entry page,
  source offer (add-source-notice.sh);
- logos (D-b95): every icon of the manifest and the favicon are Note4ALL's own files (images/), no upstream
  logo file is shipped, and the Joplin Cloud logo drawn by the bundle (replace-logos.sh) is gone;
- app name (D-b9d, rename-app.sh): manifest name/short_name, page titles and the home screen name are Note4ALL,
  "Joplin Web" is nowhere the app's name, and the origin (based on the Joplin web app, Laurent Cozic) is still named;
- app code: every file git tracks under app/note4all is in the archive byte for byte (content policy
  WebAppFileResponse.php, hand-over to the notes address, bridge.js, ...), and the hardening files exist.
Exit 0 = all pass; each check prints PASS or FAIL.
"""
import base64, gzip, hashlib, json, os, subprocess, sys, tarfile

# Files of the hardening (D-b80/D-b83) that must be in every release.
HARDENING = [
    'lib/Http/WebAppFileResponse.php', 'lib/Http/PageResponse.php', 'lib/Controller/HandoverController.php',
    'lib/Controller/DavController.php', 'lib/Service/Origins.php', 'lib/Service/Tokens.php',
    'lib/Listener/LoginListener.php', 'lib/Listener/RevokeListener.php', 'bridge/bridge.js',
]
# The Joplin Cloud logo as the upstream bundle draws it (React SVG in the sync wizard): its path and gradient.
JOPLIN_CLOUD_LOGO = ('M73.706 49.825', '#3873DB')

fails = 0


def check(name, cond, detail=''):
    global fails
    print(('PASS ' if cond else 'FAIL ') + name + ('' if cond or not detail else ' (' + detail + ')'))
    fails |= not cond


def main(archive, root):
    tf = tarfile.open(archive, 'r:gz')
    members = {m.name: m for m in tf.getmembers() if m.isfile()}

    def raw(path):
        return tf.extractfile(members[path]).read()

    def web(rel):
        d, b = os.path.split(rel)
        return gzip.decompress(raw('note4all/webapp/' + (d + '/' if d else '') + b.replace('.', '~') + '.n4a'))

    # --- web app: packed, complete, hashes ---
    wfiles = [n for n in members if n.startswith('note4all/webapp/')]
    check('web app is packed (only .n4a files and .htaccess)',
          wfiles and all(n.endswith('.n4a') or n == 'note4all/webapp/.htaccess' for n in wfiles))
    check('web app .htaccess denies direct access', b'Require all denied' in raw('note4all/webapp/.htaccess'))
    files = json.loads(web('n4a-files.json'))
    bad = []
    for rel, (sha, _type, size) in files.items():
        try:
            b = web(rel)
        except KeyError:
            bad.append(rel + ' missing'); continue
        if base64.b64encode(hashlib.sha256(b).digest()).decode() != sha or len(b) != size:
            bad.append(rel + ' hash')
    check(f'all {len(files)} web app files present with their SHA-256', not bad, ', '.join(bad[:5]))

    bundle = web('app.bundle.js').decode()
    frame = web('sandbox-frame.html') if 'sandbox-frame.html' in files else b''
    v = hashlib.sha256(frame).hexdigest()[:16]
    check('sandbox frame document shipped (patch-sandbox-frame.sh)', bool(frame) and b'sandbox-frame-init' in frame)
    check('bundle loads the frame document under its versioned URL', f'sandbox-frame.html?v={v}#' in bundle)
    check('bundle hands the frame its HTML by message, not srcdoc only', 'kind:"sandbox-frame-init"' in bundle)
    sw = web('serviceWorker.bundle.js').decode()
    check('service worker puts the policy on every answer (patch-serviceworker.sh)', 'e.respondWith(n4aStamp(e.request.url,' in sw)
    check('service worker cache only for build files', '&&n4aFile(o)&&(' in sw)
    check('React Native dev mode off', 'window.__DEV__ = false;' in web('environment.js').decode())
    check('sync preset from the source patch', 'preset Nextcloud sync target' in bundle)
    idx = web('index.html').decode()
    check('entry page carries the config element and the bridge', '<meta name="nd-config" content=""/>' in idx
          and '<script src="./nd/bridge.js"></script>' in idx)
    check('source offer shipped (add-source-notice.sh)', 'source.html' in files and 'third-party-licenses.txt' in files)

    # --- logos (D-b95) ---
    ours = {}
    for d in ('images', 'images/webapp-icons'):
        for f in os.listdir(os.path.join(root, d)):
            if f.endswith(('.svg', '.png')):
                ours[hashlib.sha256(open(os.path.join(root, d, f), 'rb').read()).hexdigest()] = d + '/' + f
    manifest = json.loads(web('manifest.json'))
    icons = [i['src'].lstrip('./') for i in manifest.get('icons', [])]
    foreign = [i for i in icons if hashlib.sha256(web(i)).hexdigest() not in ours]
    check(f'all {len(icons)} manifest icons are Note4ALL logo files', icons and not foreign, ', '.join(foreign))
    fav = 'icons/icon-vector-large.svg'
    check('favicon (entry, closed and one-client pages) is the Note4ALL logo',
          hashlib.sha256(web(fav)).hexdigest() in ours and all(fav in web(p).decode() for p in ('index.html', 'closed.html', 'just-one-client.html')))
    upstream_icons = [r for r in files if r.startswith('icons/') and hashlib.sha256(web(r)).hexdigest() not in ours]
    check('no other image under icons/ (upstream logo files)', not upstream_icons, ', '.join(upstream_icons))
    check('Joplin Cloud logo not drawn by the bundle (replace-logos.sh)', not any(k in bundle for k in JOPLIN_CLOUD_LOGO))

    # --- app name (D-b9d) ---
    check('manifest name and short_name are Note4ALL (rename-app.sh)',
          manifest.get('name') == 'Note4ALL' and manifest.get('short_name') == 'Note4ALL',
          f"name={manifest.get('name')!r} short_name={manifest.get('short_name')!r}")
    labels = [s.get('label', '') for s in manifest.get('screenshots', [])]
    check('manifest screenshot labels name the app Note4ALL, not Joplin',
          labels and all(' in Note4ALL ' in l and ' in Joplin ' not in l for l in labels), '; '.join(labels))
    pages = {p: web(p).decode() for p in ('index.html', 'closed.html', 'just-one-client.html')}
    check('no "Joplin Web" as app name in the manifest and the pages',
          not any('Joplin Web' in t for t in [json.dumps(manifest)] + list(pages.values())),
          ', '.join(p for p, t in pages.items() if 'Joplin Web' in t))
    check('page titles are Note4ALL', '<title>Note4ALL</title>' in pages['index.html']
          and '<title>Closed - Note4ALL</title>' in pages['closed.html']
          and '<title>Error - Note4ALL</title>' in pages['just-one-client.html'])
    check('home screen name Note4ALL (apple-mobile-web-app-title, application-name)',
          '<meta name="apple-mobile-web-app-title" content="Note4ALL"/>' in pages['index.html']
          and '<meta name="application-name" content="Note4ALL"/>' in pages['index.html'])
    check('due-date notice names Note4ALL', 'is not supported by Note4ALL."' in bundle
          and 'not supported by Joplin Web.' not in bundle)
    src = web('source.html').decode() if 'source.html' in files else ''
    check('origin still named (based on the Joplin web app; Laurent Cozic in source.html; upstream licence notices)',
          'based on the Joplin web app' in pages['index.html'] and 'Laurent Cozic' in src
          and all(f in files for f in ('app.bundle.js.LICENSE.txt', 'serviceWorker.bundle.js.LICENSE.txt')))

    # --- app code: the hardened app as tracked in git ---
    tracked = subprocess.run(['git', '-C', os.path.join(root, 'app/note4all'), 'ls-files', '-z', '.'],
                             capture_output=True, check=True).stdout.decode().split('\0')
    tracked = [t for t in tracked if t and t != 'appinfo/signature.json']
    diff = []
    for t in tracked:
        n = 'note4all/' + t
        if n not in members:
            diff.append(t + ' missing')
        elif raw(n) != open(os.path.join(root, 'app/note4all', t), 'rb').read():
            diff.append(t + ' differs')
    check(f'all {len(tracked)} tracked app files in the archive, byte for byte', not diff, ', '.join(diff[:5]))
    missing = [h for h in HARDENING if 'note4all/' + h not in members]
    check('hardening files present (policy, hand-over, notes address, tokens, bridge)', not missing, ', '.join(missing))
    pol = raw('note4all/lib/Http/WebAppFileResponse.php').decode()
    check('app policy: main document without unsafe-inline/unsafe-eval for scripts',
          "\"'wasm-unsafe-eval'\" . implode(" in pol)
    check('signature.json in the archive', 'note4all/appinfo/signature.json' in members)
    return fails


if __name__ == '__main__':
    if len(sys.argv) not in (2, 3):
        sys.exit(__doc__)
    r = sys.argv[2] if len(sys.argv) == 3 else os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    sys.exit(1 if main(sys.argv[1], r) else 0)
