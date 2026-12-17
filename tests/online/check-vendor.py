#!/usr/bin/env python3
"""Third-party code in the app itself (lib/Vendor) is listed: every vendored PHP file has a row in NOTICE.md
("Third-party code in the app itself") with its path, the version its source declares, and a licence file next to
it that the row names; no row without a file. Usage: python3 tests/online/check-vendor.py (exit 0 = ok)."""
import glob, os, re, sys
R = os.path.join(os.path.dirname(__file__), '../..')
notice = open(os.path.join(R, 'NOTICE.md'), encoding='utf-8').read()
part = notice.split('## Third-party code in the app itself', 1)
fail = []
if len(part) < 2:
    fail.append('NOTICE.md: section "Third-party code in the app itself" missing')
rows = [l for l in (part[1] if len(part) > 1 else '').splitlines() if l.startswith('| ') and not l.startswith('| Component') and not l.startswith('|---')]
files = sorted(glob.glob(os.path.join(R, 'app/note4all/lib/Vendor/*.php')))
for f in files:
    rel = 'lib/Vendor/' + os.path.basename(f)
    row = next((r for r in rows if f'`{rel}`' in r), None)
    if row is None:
        fail.append(f'{rel}: no row in NOTICE.md'); continue
    cells = [c.strip() for c in row.strip('|').split('|')]
    v = re.search(r"const\s+version\s*=\s*'([^']+)'", open(f, encoding='utf-8').read())
    if not v or cells[1] != v.group(1):
        fail.append(f'{rel}: version in NOTICE.md {cells[1]!r} != source {v and v.group(1)!r}')
    lic = re.search(r'`(lib/Vendor/LICENSE-[^`]+)`', cells[2])
    if not lic or not os.path.isfile(os.path.join(R, 'app/note4all', lic.group(1))):
        fail.append(f'{rel}: licence file named in NOTICE.md missing')
for r in rows:
    m = re.search(r'`(lib/Vendor/[^`]+\.php)`', r)
    if not m or not os.path.isfile(os.path.join(R, 'app/note4all', m.group(1))):
        fail.append(f'NOTICE.md row without a vendored file: {r[:80]}')
if not files:
    fail.append('no vendored files found (path changed?)')
for x in fail:
    print('FAIL', x)
print('vendor check:', 'ok' if not fail else f'{len(fail)} problems', f'({len(files)} files)')
sys.exit(1 if fail else 0)
