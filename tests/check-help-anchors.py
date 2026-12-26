#!/usr/bin/env python3
"""The help popovers link to a section of the user guide on GitHub (docs/guide.{de,en,es}.md, branch main): every
section name used in OnlineController::helpTexts() must exist as `<a id="…">` in all three guides, and the address
must be the one of the guides. Guides from DOCS=<folder>, else docs/ of this repository, else the docs worktree next
to it (../note4all-docs/docs); without any of them the check is skipped (and says so)."""
import os, re, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
results = []
def check(name, ok, info=''):
    results.append(ok)
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not info else ' — ' + info))

src = (ROOT / 'app/note4all/lib/Controller/OnlineController.php').read_text()
body = re.search(r'private function helpTexts\(.*?\n\t\}\n', src, re.S)
anchors = re.findall(r"\$h\(.*?, '([a-z][a-z0-9-]*)'\),?\s*$", body.group(0) if body else '', re.M)
check('help texts: section names found', len(anchors) >= 12, str(anchors))
# Each (i) opens the guide at the section of exactly its function (0.5.0), not at a general one.
EXACT = {'edit': 'editor', 'auto': 'autosave', 'hist': 'history', 'linked': 'backlinks', 'move': 'move',
         'trash': 'trash', 'tags': 'tags-edit', 'attach': 'attachments-upload', 'maps': 'map-links', 'share': 'share',
         'menu': 'more-menu', 'view': 'view-settings', 'rename': 'rename', 'keys': 'shortcuts'}
pairs = dict(re.findall(r"^\t+'([a-z]+)' => \$h\(.*?, '([a-z][a-z0-9-]*)'\),?\s*$", body.group(0) if body else '', re.M))
check('help texts: each (i) links the section of its own function', pairs == EXACT,
      str({k: (pairs.get(k), v) for k, v in {**EXACT, **pairs}.items() if pairs.get(k) != EXACT.get(k)}))
check('guide address: GitHub, branch main, docs/guide.<lang>.md',
      "'https://github.com/notDIRK/note4all/blob/main/docs/guide.'" in src and re.search(r"guideUrl\(.*?\.md", src, re.S) is not None)

cands = [Path(os.environ['DOCS'])] if os.environ.get('DOCS') else [ROOT / 'docs', ROOT.parent / 'note4all-docs' / 'docs']
docs = next((d for d in cands if (d / 'guide.en.md').exists()), None)
if docs is None:
    print('SKIP guides not found (set DOCS=<folder with guide.{de,en,es}.md>)')
else:
    for lang in ('en', 'de', 'es'):
        f = docs / f'guide.{lang}.md'
        ids = set(re.findall(r'<a id="([^"]+)"></a>', f.read_text())) if f.exists() else set()
        missing = sorted(set(anchors) - ids)
        check(f'guide.{lang}.md has every section the help links to', bool(ids) and not missing, f'{f}: missing {missing}')
print(f'{sum(results)}/{len(results)} passed')
sys.exit(0 if all(results) else 1)
