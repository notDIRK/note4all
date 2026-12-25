#!/usr/bin/env python3
"""App Store listing and README pictures (offline, no container):
(a) every <screenshot> in info.xml is https://raw.githubusercontent.com/notDIRK/note4all/v<version>/screenshots/<file>
    with <version> from info.xml (pinned to the release tag), the file is tracked in git under screenshots/, English
    (-en.png); the first one is the store hero (the App Store shows it as the app's tile);
(b) <summary> and <description> exist once in English (no lang or lang="en") and once in German (lang="de"),
    not empty, the German ones not a copy of the English ones;
(c) every picture README.md / README.de.md shows exists in the repo; README.md shows only English screenshots
    (-en.png), README.de.md only German ones (-de.png);
(d) the screenshots stay out of the app archive: screenshots/ lies outside the app folder, no file of the app folder
    has the content of a screenshot, the packaging script does not name the folder; the PNGs carry no text chunks.
(e) roadmap and user guide: README.md links ROADMAP.md, README.de.md links ROADMAP.de.md; every version of
    CHANGELOG.md is listed under "Available" (ROADMAP.md) and "Verfügbar" (ROADMAP.de.md); docs/guide.{en,de,es}.md have
    the same stable anchors (<a id="...">), the Spanish one says it is a machine translation; no internal decision ids
    (D-xxx) in these texts; every local link in the READMEs, roadmaps and guides points to an existing file and anchor.
Usage: python3 tests/check-store.py
"""
import hashlib
import re
import subprocess
import sys
import xml.etree.ElementTree as ET
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent
APP = REPO / 'app' / 'note4all'
SHOTS = REPO / 'screenshots'
results = []


def check(name, ok, info=''):
    results.append(bool(ok))
    print(f"{'PASS' if ok else 'FAIL'} {name}{' — ' + info if info else ''}")


def tracked(path):
    out = subprocess.run(['git', '-C', str(REPO), 'ls-files', '--error-unmatch', str(path)], capture_output=True)
    return out.returncode == 0


info = ET.parse(APP / 'appinfo' / 'info.xml').getroot()
version = info.findtext('version', '').strip()

# (a) screenshots in info.xml
shots = [s.text.strip() for s in info.findall('screenshot') if s.text]
check('info.xml lists screenshots', len(shots) >= 5, str(len(shots)))
pat = re.compile(r'^https://raw\.githubusercontent\.com/notDIRK/note4all/v' + re.escape(version) + r'/(screenshots/[A-Za-z0-9._-]+\.png)$')
bad = []
for u in shots:
    m = pat.match(u)
    if not m or not (REPO / m.group(1)).is_file() or not tracked(m.group(1)) or not m.group(1).endswith('-en.png'):
        bad.append(u)
check(f'every screenshot URL is pinned to v{version} and names a tracked English file under screenshots/', not bad, '; '.join(bad)[:300])
check('first screenshot is the store hero', bool(shots) and shots[0].endswith('/screenshots/00-store-hero-en.png'), shots[0] if shots else '')

# (b) English and German store texts
def texts(tag):
    out = {}
    for e in info.findall(tag):
        lang = e.get('lang', 'en')
        out.setdefault(lang, []).append((e.text or '').strip())
    return out


for tag in ('summary', 'description'):
    t = texts(tag)
    check(f'<{tag}> once in English and once in German', len(t.get('en', [])) == 1 and len(t.get('de', [])) == 1, str({k: len(v) for k, v in t.items()}))
    en, de = (t.get('en') or [''])[0], (t.get('de') or [''])[0]
    check(f'<{tag}> texts not empty, German not a copy of English', bool(en) and bool(de) and en != de)

# The App Store schema (resources/app-info.xsd, l10n-string): a <summary> has at most 128 characters
for lang, vals in texts('summary').items():
    for v in vals:
        check(f'<summary> {lang}: at most 128 characters (app-info.xsd)', len(v) <= 128, f'{len(v)}: {v}')

# Since 0.4 the online view can edit (title and text of a note; the admin can switch it off): no text may still call
# it read only or say it never changes notes. Shared links stay read only (that wording is allowed).
STALE = re.compile(r'read-only online view|online view[^.]{0,40}\(read only\)|It never changes your notes|notes read only, straight'
                   r'|Joplin notes read only|Joplin-Notizen nur zum Lesen|Online-Ansicht zum Lesen,|Online-Ansicht\*?[^.]{0,40}\(nur lesen\)|nur zum Lesen, direkt aus|Deine Notizen werden dabei nie verändert', re.I)
for where, text in [('info.xml ' + e.get('lang', 'en') + ' ' + e.tag, e.text or '') for e in info.findall('summary') + info.findall('description')] + \
        [(f, (REPO / f).read_text()) for f in ('README.md', 'README.de.md')] + \
        [(str(f.relative_to(REPO)), f.read_text()) for f in sorted((APP / 'templates').glob('*.php')) + sorted((APP / 'l10n').glob('*.json'))]:
    stale = [m.group(0) for m in STALE.finditer(text)]
    check(f'{where}: the online view is not called read only (it edits since 0.4)', not stale, ' | '.join(stale)[:200])
# Since 0.5 there is a test feature (export): no text may still say there are none.
NONE_YET = re.compile(r'no test features yet|there are none yet|noch keine Testfunktionen|es gibt noch keine|todavía no hay funciones de prueba|aún no hay ninguna', re.I)
for f in sorted((APP / 'templates').glob('*.php')) + sorted((APP / 'l10n').glob('*.json')):
    old = [m.group(0) for m in NONE_YET.finditer(f.read_text())]
    check(f'{f.relative_to(REPO)}: does not say there are no test features (export since 0.5)', not old, ' | '.join(old)[:200])
# ... and the store text says so honestly: edit title and text, the admin can switch it off, saved automatically (0.5,
# A1: on by default, can be switched off), nothing overwritten
for e in info.findall('description'):
    t = e.text or ''
    words = ('edit', 'switch', 'automatically', 'overwritten') if e.get('lang', 'en') == 'en' else ('bearbeit', 'abschalt', 'automatisch', 'überschrieben')
    missing = [w for w in words if w.lower() not in t.lower()]
    check(f'info.xml description {e.get("lang", "en")}: editing, the admin switch, autosave and "nothing overwritten" named', not missing, 'missing: ' + ', '.join(missing))
# since 0.5 a note is saved automatically by default: no text says it is written only on "Save"
ONLY_SAVE = re.compile(r'only when (you|a user) press(es)? \*?Save|erst, wenn (du|Sie) auf Speichern klick', re.I)
for where, text in [('info.xml ' + e.get('lang', 'en'), e.text or '') for e in info.findall('description')] + \
        [(f, (REPO / f).read_text()) for f in ('README.md', 'README.de.md')] + \
        [(str(f.relative_to(REPO)), f.read_text()) for f in sorted((APP / 'templates').glob('*.php')) + sorted((APP / 'l10n').glob('*.json'))]:
    old = [m.group(0) for m in ONLY_SAVE.finditer(text)]
    check(f'{where}: not "written only when you press Save" (autosave since 0.5)', not old, ' | '.join(old)[:200])


def install_section(f):
    t = (REPO / f).read_text()
    i = t.index('\n## Installation')
    return t[i:t.index('\n## ', i + 1)]


# "does not start without a notes address" always names the exception (the admin's opt-in to the Nextcloud address)
NOSTART = re.compile(r'(does not start|startet die (Notiz-)?App nicht)([^.]*)\.', re.S)
for where, text in [('info.xml ' + e.get('lang', 'en'), e.text or '') for e in info.findall('description')] + \
        [(f + ' (Installation)', install_section(f)) for f in ('README.md', 'README.de.md')]:
    plain = [m.group(0) for m in NOSTART.finditer(text) if not re.search(r'\bopt(s|-)? ?in\b', m.group(0), re.I)]
    check(f'{where}: "does not start" names the opt-in exception', not plain, ' | '.join(plain)[:200])
# German README: one word for users ("Benutzer", as in the app's German texts)
nutzer = [l for l in (REPO / 'README.de.md').read_text().splitlines() if re.search(r'(?<![A-Za-zäöüÄÖÜ])Nutzer', l)]
check('README.de.md says "Benutzer", not "Nutzer"', not nutzer, ' | '.join(nutzer)[:200])

# Usage: the first sync of a large collection (notebooks come last, progress with a fixed total) in both READMEs
def section(f, head):
    t = (REPO / f).read_text()
    i = t.index('\n## ' + head + '\n')
    return t[i:t.index('\n## ', i + 1)]
for f, head, words in (('README.md', 'Usage', ('first sync', 'notebooks', 'Fetched items: x/y', 'welcome', 'attachments', 'Attachment download behaviour')),
                       ('README.de.md', 'Nutzung', ('erste Synchronisation', 'Notizbücher', 'Geladene Elemente: x/y', 'Willkommens', 'Anhänge', 'Verhalten beim Herunterladen von Anhängen'))):
    u = section(f, head)
    missing = [w for w in words if w.lower() not in u.lower()]
    check(f'{f} ({head}): first sync of a large collection explained', not missing, 'missing: ' + ', '.join(missing))

# Local data in the browser (unencrypted, also with E2EE; not removed by logging out; shared devices; own devices)
for f, head, words in (('README.md', 'Local data', ('unencrypted', 'end-to-end encryption', 'log out', 'private window', 'site data', 'disk encryption')),
                       ('README.de.md', 'Lokale Daten', ('unverschlüsselt', 'Ende-zu-Ende-Verschlüsselung', 'abmelden', 'privates Fenster', 'Website-Daten', 'Festplattenverschlüsselung'))):
    try:
        u = section(f, head)
    except ValueError:
        u = ''
    missing = [w for w in words if w.lower() not in u.lower()]
    check(f'{f} ({head}): what stays in the browser and how to remove it', bool(u) and not missing, 'missing: ' + (', '.join(missing) if u else 'section'))

# (c) README pictures
IMG = re.compile(r'!\[[^\]]*\]\(([^)\s]+)[^)]*\)|<img\s[^>]*src="([^"]+)"')
for readme, lang in (('README.md', 'en'), ('README.de.md', 'de')):
    src = (REPO / readme).read_text()
    refs = [a or b for a, b in IMG.findall(src)]
    local = [r for r in refs if not re.match(r'^[a-z]+://', r)]
    missing = [r for r in local if not (REPO / r).is_file() or not tracked(r)]
    check(f'{readme}: every picture exists in the repo', bool(local) and not missing, '; '.join(missing)[:200])
    other = [r for r in local if r.startswith('screenshots/') and not r.endswith(f'-{lang}.png')]
    shown = [r for r in local if r.startswith('screenshots/')]
    check(f'{readme}: shows only {lang} screenshots', bool(shown) and not other, '; '.join(other)[:200])

# (d) screenshots stay out of the package
pngs = sorted(SHOTS.glob('*.png'))
check('screenshots/ holds the pictures, outside the app folder', bool(pngs) and APP not in SHOTS.resolve().parents and SHOTS.resolve() != APP)
digests = {hashlib.sha256(p.read_bytes()).hexdigest() for p in pngs}
app_files = subprocess.run(['git', '-C', str(REPO), 'ls-files', '-z', 'app/note4all'], capture_output=True).stdout.decode().split('\0')
copies = [f for f in app_files if f and (REPO / f).is_file() and hashlib.sha256((REPO / f).read_bytes()).hexdigest() in digests]
copies += [str(p.relative_to(REPO)) for p in APP.rglob('*.png') if hashlib.sha256(p.read_bytes()).hexdigest() in digests]
check('no screenshot inside the app folder (the archive)', not copies, '; '.join(sorted(set(copies)))[:200])
check('the packaging script does not take screenshots/', 'screenshots' not in (REPO / 'release' / 'package.sh').read_text())


def text_chunks(p):
    b = p.read_bytes()
    i, found = 8, []
    while i + 8 <= len(b):
        n = int.from_bytes(b[i:i + 4], 'big'); kind = b[i + 4:i + 8]
        if kind in (b'tEXt', b'zTXt', b'iTXt', b'eXIf'):
            found.append(kind.decode())
        i += 12 + n
    return found


meta = [f'{p.name}:{",".join(text_chunks(p))}' for p in pngs if text_chunks(p)]
check('screenshots carry no text metadata', not meta, '; '.join(meta)[:200])

# (e) Roadmap and user guide
def read(f):
    q = REPO / f
    return q.read_text() if q.is_file() else ''


def slugs(text):
    """Anchors GitHub makes for the headings of a Markdown file, plus explicit <a id="..."> anchors."""
    out, seen = set(), {}
    for line in text.splitlines():
        m = re.match(r'^#{1,6}\s+(.*?)\s*#*\s*$', line)
        if m:
            h = re.sub(r'<[^>]+>', '', m.group(1))
            h = re.sub(r'[`*_]|\[([^\]]*)\]\([^)]*\)', lambda x: x.group(1) or '', h)
            s_ = re.sub(r'[^\w\- ]', '', h.strip().lower()).replace(' ', '-')
            n = seen.get(s_, 0); seen[s_] = n + 1
            out.add(s_ if n == 0 else f'{s_}-{n}')
    out.update(re.findall(r'<a\s+id="([^"]+)"', text))
    return out


versions = re.findall(r'^## \[(\d+\.\d+\.\d+)\]', read('CHANGELOG.md'), re.M)
check('CHANGELOG.md lists versions', len(versions) >= 8, ', '.join(versions))
for readme, road, head in (('README.md', 'ROADMAP.md', 'Available'), ('README.de.md', 'ROADMAP.de.md', 'Verfügbar')):
    check(f'{readme} links {road}', re.search(r'\]\(' + re.escape(road) + r'(#[^)]*)?\)', read(readme)) is not None)
    t = read(road)
    m = re.search(r'^## ' + head + r'\s*$(.*?)(?=^## |\Z)', t, re.M | re.S)
    sec = m.group(1) if m else ''
    missing = [v for v in versions if not re.search(r'^- \*\*' + re.escape(v) + r'\*\*', sec, re.M)]  # one list item per version
    check(f'{road}: every CHANGELOG version under "{head}"', bool(sec) and not missing, 'missing: ' + (', '.join(missing) if sec else 'section'))
GUIDES = ('docs/guide.en.md', 'docs/guide.de.md', 'docs/guide.es.md')
anchors = {g: re.findall(r'<a\s+id="([^"]+)"', read(g)) for g in GUIDES}
check('user guides exist with stable anchors', all(len(anchors[g]) >= 8 for g in GUIDES), str({g: len(a) for g, a in anchors.items()}))
check('user guides: the same anchors in the same order (EN, DE, ES)', anchors[GUIDES[0]] == anchors[GUIDES[1]] == anchors[GUIDES[2]],
      str([sorted(set(anchors[GUIDES[0]]) ^ set(anchors[g])) for g in GUIDES[1:]]))
check('Spanish guide is marked as machine translation pending review', re.search(r'traducci[oó]n autom[aá]tica', read(GUIDES[2]), re.I) is not None)
DOCS = ['README.md', 'README.de.md', 'ROADMAP.md', 'ROADMAP.de.md', *GUIDES]
ids = [f'{f}: {m}' for f in ('ROADMAP.md', 'ROADMAP.de.md', *GUIDES) for m in re.findall(r'\bD-[a-f0-9]{3}\b', read(f))]
check('no internal decision ids in the roadmaps and guides', not ids, '; '.join(ids)[:200])
LINK = re.compile(r'(?<!!)\[[^\]]*\]\(([^)\s]+)\)|<a\s[^>]*href="([^"]+)"|!\[[^\]]*\]\(([^)\s]+)\)|<img\s[^>]*src="([^"]+)"')
broken = []
for f in DOCS:
    src = re.sub(r'`[^`\n]*`', '', re.sub(r'(?ms)^```.*?^```', '', read(f)))  # code is not a link
    for a, b, c, d in LINK.findall(src):
        u = a or b or c or d
        if re.match(r'^[a-z]+:', u):
            continue
        target, _, frag = u.partition('#')
        tf = (REPO / f).parent / target if target else REPO / f
        if not tf.exists():
            broken.append(f'{f} -> {u}')
        elif frag and tf.suffix == '.md' and frag not in slugs(tf.read_text()):
            broken.append(f'{f} -> {u} (no anchor)')
check('local links in READMEs, roadmaps and guides resolve (files and anchors)', not broken, '; '.join(broken)[:400])

print(f'{sum(results)}/{len(results)} passed')
sys.exit(0 if all(results) else 1)
