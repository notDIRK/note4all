#!/usr/bin/env python3
"""Translations of the app's own texts (settings pages and the shared-origin warning).
- The templates show no text outside $l->t(...) (only the app name), so every visible sentence can be translated.
- Every string the PHP code passes to t() ('..' or "..") has a German translation in l10n/de.json (informal) and
  l10n/de_DE.json (formal) and a Spanish one in l10n/es.json (machine translation, informal), with the same %s
  placeholders and the same HTML tags as the English text (the templates print some texts unescaped); all files are
  valid Nextcloud l10n JSON.
- Forms of address as in Nextcloud: `de` says du, `de_DE` says Sie, in every text (also the pages of shared links).
  de_DE never says du/dein/dir/dich; de never addresses with Sie (no "Sie" inside a sentence, no "geben Sie",
  no Ihnen/Ihr…); es never says usted.
- Templates: every print_unescaped() that inserts values (a parameter array) escapes each value (sanitizeHTML or
  the $code() helper built on it); other print_unescaped() calls print only a $l->t() text.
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
T_CALL = re.compile(r"->t\(\s*(?:'((?:[^'\\]|\\.)*)'|\"((?:[^\"\\]|\\.)*)\")")
strings = {}
for f in sorted(list(APP.glob('templates/*.php')) + list(APP.glob('lib/**/*.php'))):
    for m in T_CALL.finditer(f.read_text()):
        k = m.group(1).replace("\\'", "'") if m.group(1) is not None else m.group(2).replace('\\"', '"')
        strings.setdefault(k, f.name)
    # Plurals: $l->n('one', 'many', $count) is stored as "_one_::_many_" with a list of forms.
    for m in re.finditer(r"->n\(\s*'((?:[^'\\]|\\.)*)',\s*'((?:[^'\\]|\\.)*)'", f.read_text()):
        strings.setdefault('_' + m.group(1) + '_::_' + m.group(2) + '_', f.name)
check('the app passes texts to t()', len(strings) > 10, str(len(strings)))

for tpl in sorted(APP.glob('templates/*.php')):
    src = tpl.read_text()
    text = re.sub(r'<\?php.*?\?>', ' ', src, flags=re.S)
    text = re.sub(r'<style>.*?</style>', ' ', text, flags=re.S)
    text = re.sub(r'<[^>]*>', ' ', text)
    left = [w for w in text.split() if w not in ('Note4ALL',)]
    check(f'{tpl.name}: no text outside t()', not left, ' '.join(left)[:120])

flat = lambda s: ' '.join(s) if isinstance(s, list) else s  # plural forms: checked together
placeholders = lambda s: sorted(re.findall(r'%(?:\d+\$)?s', flat(s)))
tags = lambda s: sorted(re.findall(r'<[^>]*>', flat(s)))
INFORMAL = re.compile(r'\b(du|dein\w*|dir|dich)\b', re.I)
# Formal address in German: "Sie"/"Ihnen"/"Ihr…" inside a sentence (the pronoun "sie" is lower case there), or a verb
# before "Sie" ("Geben Sie", "können Sie"). At the start of a sentence "Sie"/"Ihr" is the pronoun (it, they).
FORMAL = re.compile(r'(?<![.:!?–>“„(]\s)(?<!^)\b(Sie|Ihnen|Ihre?[mnrs]?)\b|\b\w+e?n Sie\b')
# At the start of a sentence: "Sie" with a verb of address ("Sie können …") or "Ihr…" ("Ihre Notizen …") is formal too.
FORMAL_START = re.compile(r'(?:^|[.:!?]\s+|[„“(]\s*)(Sie (können|könnten|müssen|haben|sollten|werden|möchten|dürfen|finden|sehen|brauchen|bekommen|erhalten|wollen)|Ihr(e|en|em|er|es)?)\b')
# An informal imperative at the start of a sentence in de_DE ("Gib …", "Wähle …").
IMPERATIVE_DU = re.compile(r'(?:^|[.:!?]\s+|[„“(]\s*)(Gib|Wähle|Klicke|Tippe|Öffne|Schließe|Prüfe|Frag|Frage|Melde|Geh|Gehe|Nimm|Sieh|Versuche?|Bitte deine?|Lies|Schreib|Schreibe|Speichere?|Trag|Trage|Leg|Lege|Füge|Entferne|Erstelle|Lösche|Benutze|Nutze|Warte)\b')
# Spanish formal address: usted, formal imperatives at the start of a sentence, "su cuenta" and the like.
USTED = re.compile(r'\busted(es)?\b|(?:^|[.:!?¿¡]\s*|[“(]\s*)(Introduzca|Pulse|Haga|Seleccione|Elija|Escriba|Compruebe|Intente|Inicie|Abra|Cierre|Vuelva|Pida|Pregunte|Consulte|Utilice|Guarde|Espere|Añada|Indique|Revise|Active|Desactive|Cree|Borre|Elimine)\b|(?i:\b(su|sus) (cuenta|contraseña|navegador|administrador\w*|dispositivo|teléfono|móvil)\b|\ble recomendamos\b)', re.I)
# Self-test of the two patterns on known sentences.
check('address patterns', all(FORMAL.search(x) for x in ('Geben Sie das Passwort ein.', 'Bitte, wenn Sie wollen.', 'Das gehört Ihnen.', 'Fragen Sie Ihre Administration.'))
      and not any(FORMAL.search(x) for x in ('Sie muss https sein.', 'Die Notiz: Sie bleibt.', 'Gib das Passwort ein, das du bekommen hast.', 'Sie funktionieren nicht mehr.'))
      and INFORMAL.search('Bitte frag dich.') and not INFORMAL.search('Bitte fragen Sie.'))
check('address patterns at the start of a sentence', all(FORMAL_START.search(x) for x in ('Sie können das später ändern.', 'Fertig. Ihre Notizen bleiben.'))
      and not any(FORMAL_START.search(x) for x in ('Sie bleibt.', 'Die Notizen: Sie sind da.'))
      and IMPERATIVE_DU.search('Gib das Passwort ein.') and not IMPERATIVE_DU.search('Geben Sie das Passwort ein.')
      and all(USTED.search(x) for x in ('Introduzca la contraseña.', 'Pregunte a su administrador.', '¿Puede usted?'))
      and not any(USTED.search(x) for x in ('Pide a tu administrador.', 'hasta que se vuelva a activar', 'Introduce la contraseña.')))
for lang in ('de', 'de_DE', 'es'):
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
    bad = [s for s in strings if tr.get(s) and tags(tr[s]) != tags(s)]
    check(f'{lang}.json keeps the HTML tags of the English text', not bad, '; '.join(bad)[:200])
    if lang == 'de_DE':
        bad = [tr[s] for s in strings if tr.get(s) and (INFORMAL.search(flat(tr[s])) or IMPERATIVE_DU.search(flat(tr[s])))]
        check('de_DE.json is formal (no du/dein/dir/dich)', not bad, '; '.join(bad)[:200])
    if lang == 'de':
        bad = [tr[s] for s in strings if tr.get(s) and (FORMAL.search(flat(tr[s])) or FORMAL_START.search(flat(tr[s])))]
        check('de.json is informal (never Sie/Ihnen/Ihr as address)', not bad, '; '.join(bad)[:200])
    if lang == 'es':
        bad = [tr[s] for s in strings if tr.get(s) and USTED.search(flat(tr[s]))]
        check('es.json is informal (no usted)', not bad, '; '.join(bad)[:200])
    unused = [s for s in tr if s not in strings]
    check(f'{lang}.json has no stale entries', not unused, '; '.join(unused)[:200])

# print_unescaped(): values only escaped. Finds the call's full argument (balanced parentheses, strings skipped).
def calls(src, name):
    for m in re.finditer(re.escape(name) + r'\(', src):
        i, depth, q = m.end(), 1, None
        while i < len(src) and depth:
            c = src[i]
            if q:
                if c == '\\': i += 1
                elif c == q: q = None
            elif c in '\'"': q = c
            elif c == '(': depth += 1
            elif c == ')': depth -= 1
            i += 1
        yield src[m.end():i - 1]


def top_split(s):
    """Splits s at top-level commas (outside brackets and strings)."""
    out, cur, depth, q, i = [], '', 0, None, 0
    while i < len(s):
        c = s[i]
        if q:
            cur += c
            if c == '\\': cur += s[i + 1]; i += 1
            elif c == q: q = None
        elif c in '\'"': q = c; cur += c
        elif c in '([': depth += 1; cur += c
        elif c in ')]': depth -= 1; cur += c
        elif c == ',' and depth == 0: out.append(cur.strip()); cur = ''
        else: cur += c
        i += 1
    return out + ([cur.strip()] if cur.strip() else [])


for tpl in sorted(APP.glob('templates/*.php')):
    src = tpl.read_text()
    helper_ok = not re.search(r'\$code\s*=', src) or re.search(r'\$code\s*=\s*fn[^;]*sanitizeHTML\(', src)
    unsafe = []
    for arg in calls(src, 'print_unescaped'):
        t = re.match(r'\s*\$l->t\((.*)\)\s*$', arg, re.S)
        if not t:
            unsafe.append(arg.strip()[:60]); continue
        parts = top_split(t.group(1))
        if len(parts) < 2:
            continue
        vals = top_split(parts[1].strip()[1:-1]) if parts[1].strip().startswith('[') else [parts[1]]
        for v in vals:
            if not (re.match(r'^[\'"]<?/?[a-z]*>?[\'"]\s*\.\s*\\?OCP\\Util::sanitizeHTML\(.*\)\s*\.\s*[\'"]</?[a-z]*>[\'"]$', v, re.S)
                    or re.match(r'^\\?OCP\\Util::sanitizeHTML\(.*\)$', v, re.S)
                    or (helper_ok and re.match(r'^\$code\(.*\)$', v, re.S))):
                unsafe.append(v[:60])
    check(f'{tpl.name}: print_unescaped() escapes every value', not unsafe and bool(helper_ok), '; '.join(unsafe)[:200])

print(f'{sum(results)}/{len(results)} passed')
sys.exit(0 if all(results) else 1)
