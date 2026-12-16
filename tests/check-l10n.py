#!/usr/bin/env python3
"""Translations of the app's own texts (settings pages and the shared-origin warning).
- The templates show no text outside $l->t(...) (only the app name), so every visible sentence can be translated.
- Every string the PHP code passes to t() has a German translation in l10n/de.json (informal) and l10n/de_DE.json
  (formal), with the same %s placeholders; both files are valid Nextcloud l10n JSON.
Usage: python3 tests/check-l10n.py
"""
import json
import re
import sys
from pathlib import Path

APP = Path(__file__).resolve().parent.parent / 'app' / 'note4all'
results = []


def check(name, ok, info=''):
    results.append(ok)
    print(f"{'PASS' if ok else 'FAIL'} {name}{' — ' + info if info else ''}")


# String literals passed to t(): $l->t('..'), $this->l->t('..') (single-quoted, \' escapes).
T_CALL = re.compile(r"->t\(\s*'((?:[^'\\]|\\.)*)'")
strings = {}
for f in sorted(list(APP.glob('templates/*.php')) + list(APP.glob('lib/**/*.php'))):
    for m in T_CALL.finditer(f.read_text()):
        strings.setdefault(m.group(1).replace("\\'", "'"), f.name)
check('the app passes texts to t()', len(strings) > 10, str(len(strings)))

for tpl in sorted(APP.glob('templates/*.php')):
    src = tpl.read_text()
    text = re.sub(r'<\?php.*?\?>', ' ', src, flags=re.S)
    text = re.sub(r'<style>.*?</style>', ' ', text, flags=re.S)
    text = re.sub(r'<[^>]*>', ' ', text)
    left = [w for w in text.split() if w not in ('Note4ALL',)]
    check(f'{tpl.name}: no text outside t()', not left, ' '.join(left)[:120])

placeholders = lambda s: sorted(re.findall(r'%(?:\d+\$)?s', s))
for lang in ('de', 'de_DE'):
    f = APP / 'l10n' / f'{lang}.json'
    try:
        data = json.loads(f.read_text())
        tr = data['translations']
        ok = isinstance(tr, dict) and isinstance(data.get('pluralForm'), str)
    except Exception as e:  # missing or broken file
        check(f'{lang}.json valid', False, str(e)[:120])
        continue
    check(f'{lang}.json valid', ok)
    missing = [s for s in strings if not tr.get(s)]
    check(f'{lang}.json translates every text', not missing, '; '.join(missing)[:200])
    bad = [s for s in strings if tr.get(s) and placeholders(tr[s]) != placeholders(s)]
    check(f'{lang}.json keeps the placeholders', not bad, '; '.join(bad)[:200])
    unused = [s for s in tr if s not in strings]
    check(f'{lang}.json has no stale entries', not unused, '; '.join(unused)[:200])

print(f'{sum(results)}/{len(results)} passed')
sys.exit(0 if all(results) else 1)
