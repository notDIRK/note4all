#!/usr/bin/env python3
"""Negative controls of release/check-package-hardening.py on a real release archive.

Usage: tests/test-hardening-sabotage.py <note4all-X.Y.Z.tar.gz from release/dry-run.sh> [repository root]

The archive must be built from the checked-out commit (clean tree), e.g. the dry run's
<work dir>/dist/note4all-X.Y.Z.tar.gz. First the unchanged archive must pass; then each sabotage (one regression
of the hardening, the patches or the renaming, with the web app's file list kept consistent so that only the rule
under test can catch it) is packed into a copy and must make the check fail with the expected FAIL line.
Not part of tests/test-release.sh: it needs the built web app (run after release/dry-run.sh).
Exit 0 = baseline passes and every sabotage is caught.
"""
import base64, gzip, hashlib, io, json, os, subprocess, sys, tarfile, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
CHECK = os.path.join(HERE, '..', 'release', 'check-package-hardening.py')


def load(path):
    with tarfile.open(path, 'r:gz') as tf:
        return {m.name: (m, tf.extractfile(m).read() if m.isfile() else None) for m in tf.getmembers()}


def save(entries, path):
    with tarfile.open(path, 'w:gz') as tf:
        for name, (m, data) in entries.items():
            m = tarfile.TarInfo(name) if m is None else m
            if data is not None:
                m.size = len(data)
                tf.addfile(m, io.BytesIO(data))
            else:
                tf.addfile(m)


def n4a(rel):
    d, b = os.path.split(rel)
    return 'note4all/webapp/' + (d + '/' if d else '') + b.replace('.', '~') + '.n4a'


def web_edit(e, rel, fn, update_list=True):
    """Changes a web app file; with update_list the file list carries the new SHA-256 (consistent build)."""
    m, data = e[n4a(rel)]
    new = fn(gzip.decompress(data))
    assert new != gzip.decompress(data), 'sabotage changed nothing in ' + rel
    e[n4a(rel)] = (m, gzip.compress(new, mtime=0))
    if update_list:
        lm, ld = e[n4a('n4a-files.json')]
        files = json.loads(gzip.decompress(ld))
        files[rel][0] = base64.b64encode(hashlib.sha256(new).digest()).decode()
        files[rel][2] = len(new)
        e[n4a('n4a-files.json')] = (lm, gzip.compress(json.dumps(files).encode(), mtime=0))


def raw_edit(e, name, fn):
    m, data = e[name]
    new = fn(data)
    assert new != data, 'sabotage changed nothing in ' + name
    e[name] = (m, new)


def rep(a, b):
    return lambda s: s.replace(a, b, 1) if a in s else s


def manifest_name(b):
    m = json.loads(b); m['name'] = 'Joplin Web'; return json.dumps(m).encode()


POLICY = b"\"'wasm-unsafe-eval'\" . implode("
# (name, change, expected FAIL line start)
SABOTAGE = [
    ('policy allows unsafe-eval',
     lambda e: raw_edit(e, 'note4all/lib/Http/WebAppFileResponse.php', rep(POLICY, b"\"'unsafe-eval'\" . implode(")),
     'FAIL app policy: main document without unsafe-inline'),
    ('hardening file removed', lambda e: e.pop('note4all/lib/Service/Tokens.php'), 'FAIL hardening files present'),
    ('app file changed',
     lambda e: raw_edit(e, 'note4all/lib/Controller/HandoverController.php', lambda b: b + b'\n'), 'FAIL all '),
    ('web app file changed, list not updated',
     lambda e: web_edit(e, 'index.html', lambda b: b + b'<!-- x -->', False), 'FAIL all '),
    ('unpacked web app file', lambda e: e.__setitem__('note4all/webapp/index.html', (None, b'<html></html>')),
     'FAIL web app is packed'),
    ('service worker without the policy',
     lambda e: web_edit(e, 'serviceWorker.bundle.js', rep(b'e.respondWith(n4aStamp(e.request.url,', b'e.respondWith((e.request.url,')),
     'FAIL service worker puts the policy'),
    ('srcdoc frames back', lambda e: web_edit(e, 'app.bundle.js', rep(b'kind:"sandbox-frame-init"', b'kind:"x"')),
     'FAIL bundle hands the frame its HTML'),
    ('dev mode on', lambda e: web_edit(e, 'environment.js', rep(b'window.__DEV__ = false;', b'window.__DEV__ = true;')),
     'FAIL React Native dev mode off'),
    ('bridge not loaded', lambda e: web_edit(e, 'index.html', rep(b'<script src="./nd/bridge.js"></script>', b'')),
     'FAIL entry page carries the config element'),
    ('Joplin Cloud logo back', lambda e: web_edit(e, 'app.bundle.js', lambda b: b + b'\n/*M73.706 49.825*/'),
     'FAIL Joplin Cloud logo not drawn'),
    ('manifest name Joplin Web', lambda e: web_edit(e, 'manifest.json', manifest_name),
     'FAIL manifest name and short_name'),
    ('attribution removed (every occurrence)', lambda e: web_edit(e, 'index.html', lambda b: b.replace(b'based on the Joplin web app', b'a web app')),
     'FAIL origin still named'),
]


def run(archive, root):
    p = subprocess.run([sys.executable, '-I', CHECK, archive, root], capture_output=True, text=True)
    return p.returncode, p.stdout + p.stderr


def main(archive, root):
    fails = 0
    rc, out = run(archive, root)
    if rc != 0:
        print('FAIL baseline: the unchanged archive does not pass\n' + out)
        return 1
    print('PASS baseline: unchanged archive passes')
    with tempfile.TemporaryDirectory() as t:
        for name, change, expect in SABOTAGE:
            e = load(archive)
            try:
                change(e)
            except (AssertionError, KeyError) as ex:
                print(f'FAIL sabotage "{name}" does not apply to this archive ({ex})'); fails = 1; continue
            a = os.path.join(t, 'sab.tar.gz')
            save(e, a)
            rc, out = run(a, root)
            fl = [l for l in out.splitlines() if l.startswith('FAIL')]
            if rc != 0 and any(l.startswith(expect) for l in fl):
                print(f'PASS sabotage caught: {name} ({len(fl)} FAIL)')
            else:
                print(f'FAIL sabotage not caught as expected: {name} (exit {rc}; FAIL lines: {fl[:3]})'); fails = 1
    return fails


if __name__ == '__main__':
    if len(sys.argv) not in (2, 3):
        sys.exit(__doc__)
    sys.exit(main(sys.argv[1], sys.argv[2] if len(sys.argv) == 3 else os.path.join(HERE, '..')))
