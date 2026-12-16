#!/usr/bin/env python3
"""Decisions of the install test (release/install-test.sh) that need no container, so they can be tested offline.

Usage:
  install-check.py archive <note4all-X.Y.Z.tar.gz>
      Gate before the archive is unpacked into custom_apps: only regular files and folders, every path under the one
      top folder note4all/ (no second app beside it), no absolute path, no "..", note4all/appinfo/info.xml present.
      Exit 0 = fine, 1 = refused (reasons printed).
  install-check.py occ <exit code> <stdout file>
      Verdict on `occ integrity:check-app note4all --output=json -v` (Nextcloud 33-35, core/Command/Integrity/
      CheckApp.php: exit 0 and "No errors found" with -v when clean; exit 1 and "note4all: N errors found:" + JSON
      when it finds something; an exception goes to stderr with an exit code != 0 and nothing usable on stdout).
      Exit 0 = clean (every file hashed); 3 = only the certificate is rejected (EXCEPTION, files NOT checked);
      1 = findings (changed, missing or extra files, ...); 2 = no usable answer (empty output, other exit code,
      signature.json missing so the check was skipped, unreadable JSON, exit code and output disagree).
"""
import json, re, sys, tarfile


def archive(path):
    errs = []
    with tarfile.open(path, 'r:gz') as tf:
        names = set()
        for m in tf.getmembers():
            n = m.name[2:] if m.name.startswith('./') else m.name
            parts = n.rstrip('/').split('/')
            if n.startswith('/') or '..' in parts:
                errs.append(f'unsafe path: {m.name}')
            elif parts[0] != 'note4all':
                errs.append(f'outside note4all/: {m.name}')
            if not (m.isfile() or m.isdir()):
                errs.append(f'not a regular file or folder: {m.name}')
            names.add(n.rstrip('/'))
    if 'note4all/appinfo/info.xml' not in names:
        errs.append('no note4all/appinfo/info.xml')
    for e in errs:
        print('install-check:', e, file=sys.stderr)
    return 1 if errs else 0


def occ(code, out_file):
    s = open(out_file).read()
    rc = int(code)
    say = lambda m: print('install-check: occ ' + m, file=sys.stderr)  # noqa: E731
    if 'skipping app integrity check' in s:
        say('skipped the check: the app has no appinfo/signature.json'); return 2
    head = re.search(r'^note4all: \d+ errors found:\s*$', s, re.M)
    if rc == 0:
        if head or not re.search(r'^No errors found\s*$', s, re.M):
            say(f'exit 0 without "No errors found" alone (output: {s.strip()[:200]!r})'); return 2
        return 0
    if rc != 1 or not head:
        say(f'exit {rc} without a list of findings (output: {s.strip()[:200]!r}; see stderr above)'); return 2
    try:
        r = json.loads(s[head.end():])
    except ValueError:
        say('findings are not readable JSON'); return 2
    if not r:
        say('exit 1 with an empty list of findings'); return 2
    if set(r) == {'EXCEPTION'} and 'Certificate' in json.dumps(r['EXCEPTION']):
        return 3
    return 1


if __name__ == '__main__':
    cmd = sys.argv[1] if len(sys.argv) > 1 else ''
    if cmd == 'archive' and len(sys.argv) == 3:
        sys.exit(archive(sys.argv[2]))
    if cmd == 'occ' and len(sys.argv) == 4:
        sys.exit(occ(sys.argv[2], sys.argv[3]))
    print(__doc__, file=sys.stderr); sys.exit(2)
