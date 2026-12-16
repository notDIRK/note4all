#!/bin/bash
# Checks the built web app in app/note4all/webapp (after ./fetch-webapp.sh): it is the pinned source build with
# the Note4ALL steps, including the source offer (AGPL-3.0 §13).
# Usage: tests/check-webapp-build.sh [web app dir]
set -uo pipefail
cd "$(dirname "$0")/.."
W=${1:-app/note4all/webapp}
N4A_BANNER_DIR=$(mktemp -d); export N4A_BANNER_DIR; trap 'rm -rf "$N4A_BANNER_DIR"' EXIT
N4A_MARKERS=$(webapp-build/build.sh --list-markers) || exit 1; export N4A_MARKERS
python3 -I - "$W" "$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' app/note4all/appinfo/info.xml)" <<'PY'
import gzip, json, os, sys
w, v = sys.argv[1:3]
fails = 0
def check(name, cond):
    global fails
    print(('PASS ' if cond else 'FAIL ') + name); fails |= not cond
def read(rel):
    d, b = os.path.split(rel)
    return gzip.decompress(open(os.path.join(w, d, b.replace('.', '~') + '.n4a'), 'rb').read())
files = json.loads(read('n4a-files.json'))
src = read('source.html').decode() if 'source.html' in files else ''
conf = lambda p: dict(l.split('=', 1) for l in open(p).read().splitlines() if '=' in l and not l.startswith('#'))
env = conf('webapp-build/webapp.conf')
rel = conf(os.environ.get('RELEASE_CONF', 'release/release.conf'))
bundle = read('app.bundle.js').decode()
check('sync preset from the source patch in the bundle', 'preset Nextcloud sync target' in bundle)
# Attachments on demand (D-bb5): upstream sets sync.resourceDownloadMode to auto on the web app's first start only
# (never on an existing profile); Note4ALL relies on it (README, Usage), so an upstream change must show here.
import re
check('attachments on demand: upstream sets sync.resourceDownloadMode=auto on first start (web) only',
      re.search(r'\.value\("firstStart"\)\)\{.{0,400}?"web"===[\w.$]+\.mobilePlatform\(\)&&\([\w.$]+\.setValue\("sync\.resourceDownloadMode","auto"\)', bundle, re.S) is not None)
# Every source patch of webapp-build/patches is in the pinned build (its marker from build.sh --list-markers), so a
# new patch cannot ship without the build that contains it (webapp.conf).
chunks = bundle + ''.join(read(f).decode('utf-8', 'replace') for f in files if f.endswith('.bundle.js') and f != 'app.bundle.js')
for line in os.environ['N4A_MARKERS'].splitlines():
    name, marker = line.split('\t', 1)
    check(f'source patch {name} in the build', marker in chunks)
check('link to source.html in More info', bundle.count('("note4all_source","Note4ALL: source code and licences (' + rel['NOTE4ALL_LICENSE'] + ')","./source.html")') == 1)
check('source.html names the Note4ALL licence of release.conf', '>' + rel['NOTE4ALL_LICENSE'] + '</a>, Copyright (c) notDIRK' in src if 'source.html' in files else False)
check('source.html names the upstream archive exactly when it is attached',
      (('joplin-source-' + env['WEBAPP_UPSTREAM_COMMIT']) in src) == (rel['ATTACH_UPSTREAM_SOURCE'] == '1') if 'source.html' in files else False)
check('source.html and third-party-licenses.txt are served files', 'source.html' in files and 'third-party-licenses.txt' in files)
check('source.html names this version and the upstream commit',
      f'https://github.com/notDIRK/note4all/tree/v{v}' in src and env['WEBAPP_UPSTREAM_COMMIT'] in src)
check('source.html without script', '<script' not in src)
lic = read('third-party-licenses.txt') if 'third-party-licenses.txt' in files else b''
check('licence list = webapp-build/THIRD-PARTY-LICENSES.md', lic == open('webapp-build/THIRD-PARTY-LICENSES.md', 'rb').read())
check('upstream licence notices kept', all(f in files for f in ('app.bundle.js.LICENSE.txt', '794.bundle.js.LICENSE.txt', 'serviceWorker.bundle.js.LICENSE.txt')))
import fnmatch, struct
def font_names(b):
    n = struct.unpack('>H', b[4:6])[0]; out = set()
    for i in range(n):
        tag, _, off, ln = struct.unpack('>4sIII', b[12 + 16 * i:28 + 16 * i])
        if tag == b'name':
            t = b[off:off + ln]; _, cnt, so = struct.unpack('>HHH', t[:6])
            for j in range(cnt):
                pid, _, _, nid, l, o = struct.unpack('>HHHHHH', t[6 + 12 * j:18 + 12 * j])
                raw = t[so + o:so + o + l]
                out.add(raw.decode('utf-16-be', 'replace') if pid in (0, 3) else raw.decode('latin1'))
    return out
cfg = json.load(open('webapp-build/bundled-files.json'))
for e in cfg['files']:
    if e.get('font'):
        hits = [f for f in files if fnmatch.fnmatchcase(f, e['match'])]
        check(f"font file {e['match']} is {e['font']}", len(hits) == 1 and e['font'] in font_names(read(hits[0])))
bd = os.environ['N4A_BANNER_DIR']
for f in files:
    if f.endswith('.LICENSE.txt'):
        open(os.path.join(bd, os.path.basename(f)), 'wb').write(read(f))
sys.exit(fails)
PY
rc=$?
python3 -I tests/check-licence-coverage.py --banners "$N4A_BANNER_DIR" webapp-files.txt webapp-build/bundled-files.json webapp-build/THIRD-PARTY-LICENSES.md || rc=1
exit $rc
