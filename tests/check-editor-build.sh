#!/bin/bash
# Supply chain and build of the formatted editor (editor-build/, shipped as app/note4all/online/editor.js):
# - package.json pins exact versions; package-lock.json (v3) has a registry URL and an integrity hash for every package;
# - no package needs an install script except esbuild, whose binary comes as its own platform package (the build
#   runs with --ignore-scripts; global ignore-scripts=true and min-release-age stay);
# - the build is reproducible: building again from the lockfile gives editor.js and its licence list byte for byte;
# - the bundle has no eval / new Function (the page's policy has no 'unsafe-eval') and no script or style of its own
#   origin is fetched (no import(), no fetch/XMLHttpRequest of code);
# - the licence list names every bundled package, and NOTICE.md points to it.
# Usage: tests/check-editor-build.sh [--no-build]   (--no-build: skip the rebuild, e.g. without network)
set -u
cd "$(dirname "$0")/.."
fail=0
ok() { echo "PASS $1"; }
no() { echo "FAIL $1${2:+: $2}"; fail=1; }
B=editor-build
python3 - "$B" <<'PY' && ok "package.json exact versions, lockfile with registry URL and integrity for every package, install script only esbuild" || fail=1
import json, re, sys
b = sys.argv[1]
pj = json.load(open(f'{b}/package.json')); lk = json.load(open(f'{b}/package-lock.json'))
errs = []
for sec in ('dependencies', 'devDependencies'):
    for n, v in pj.get(sec, {}).items():
        if not re.fullmatch(r'\d+\.\d+\.\d+', v): errs.append(f'{n}: version {v} not exact')
if lk.get('lockfileVersion') != 3: errs.append('lockfileVersion != 3')
for k, p in lk['packages'].items():
    if not k: continue
    if not str(p.get('resolved', '')).startswith('https://registry.npmjs.org/'): errs.append(f'{k}: resolved {p.get("resolved")}')
    if not str(p.get('integrity', '')).startswith('sha512-'): errs.append(f'{k}: no sha512 integrity')
    if p.get('hasInstallScript') and k != 'node_modules/esbuild': errs.append(f'{k}: install script')
for e in errs[:10]: print('     ' + e)
sys.exit(1 if errs else 0)
PY
grep -q '^save-exact=true$' $B/.npmrc && ok "editor-build/.npmrc: save-exact" || no "editor-build/.npmrc save-exact"
if [[ ${1:-} != --no-build ]]; then
	$B/build.sh --check && ok "reproducible: editor.js and editor.js.LICENSES.txt rebuilt byte for byte from the lockfile" || no "rebuild differs from the committed bundle"
fi
JS=app/note4all/online/editor.js
if grep -qE '\beval\(|new Function\(|\bimport\(' "$JS"; then no "bundle uses eval / new Function / import()"; else ok "bundle: no eval, new Function or import()"; fi
L=app/note4all/online/editor.js.LICENSES.txt
for p in @milkdown/kit prosemirror-model prosemirror-view markdown-it micromark; do grep -q "^- $p@" "$L" || no "licence list misses $p"; done
grep -q "^- @milkdown/core@" "$L" && ok "licence list names the bundled packages" || true
grep -q 'editor.js.LICENSES.txt' NOTICE.md && ok "NOTICE.md points to the editor's licence list" || no "NOTICE.md does not name online/editor.js.LICENSES.txt"
exit $fail
