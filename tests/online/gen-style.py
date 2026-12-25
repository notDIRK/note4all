#!/usr/bin/env python3
"""Synthetic sync target for the browser test of the notDIRK style and the help popovers (tests/online/check-style-browser.js)
and its screenshots: notebooks Arbeit › Projekte › Projekt Nordlicht, Privat; notes with headings, a checklist, code,
a link between notes (backlinks), a to-do with a due date, tags. Invented content only. Usage: gen-style.py DIR MANIFEST
"""
import importlib.util
import json
import os
import sys

spec = importlib.util.spec_from_file_location('gen_write', os.path.join(os.path.dirname(__file__), 'gen-write.py'))
gw = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gw)

W, PR, N, PV = 'f1' * 16, 'f2' * 16, 'f3' * 16, 'f4' * 16
K, A, F, E = '91' * 16, '92' * 16, '93' * 16, '94' * 16
TK, TP, TW = '81' * 16, '82' * 16, '83' * 16

KICKOFF = f"""## Teilnehmer

Anna, Ben, Carla – Fragen zur Statik stehen in [Offene Fragen Statik](:/{F}).

## Aufgaben

- [x] Raumplan prüfen
- [ ] Angebot schreiben
- [ ] Termin mit der Statik ==bis Freitag==

## Technik

Server `nordlicht-01`, Port `8443`, Stichtag `2027-01-15`.

> Wir starten mit dem Erdgeschoss.
"""


def gen(out, manifest):
    os.makedirs(out + '/.resource', exist_ok=True)
    w = lambda i, s: open(f'{out}/{i}.md', 'w', encoding='utf-8').write(s)
    w(W, gw.folder(W, 'Arbeit'))
    w(PR, gw.folder(PR, 'Projekte', W))
    w(N, gw.folder(N, 'Projekt Nordlicht', PR))
    w(PV, gw.folder(PV, 'Privat'))
    w(K, gw.note(K, 'Kickoff Nordlicht', KICKOFF, N))
    w(F, gw.note(F, 'Offene Fragen Statik', f'Siehe [Kickoff Nordlicht](:/{K}).\n\n1. Tragfähigkeit der Decke\n2. Fenster im Treppenhaus', N))
    todo = gw.note(A, 'Angebot an Kunden schicken', 'Preis und Termin klären.', N)
    todo = todo.replace('is_todo: 0', 'is_todo: 1').replace('todo_due: 0', 'todo_due: 1798675200000')
    w(A, todo)
    w(E, gw.note(E, 'Einkaufsliste', '- [ ] Kürbis\n- [ ] Kokosmilch\n- [x] Linsen', PV))
    for tid, title in ((TK, 'kickoff'), (TP, 'protokoll'), (TW, 'wichtig')):
        w(tid, gw.tag(tid, title))
    for k, (n, t) in enumerate(((K, TK), (K, TP), (F, TW))):
        i, s = gw.note_tag(n, t, k)
        w(i, s)
    open(f'{out}/info.json', 'w').write('{"version":3,"e2ee":{"value":false,"updatedTime":0}}')
    json.dump({'W': W, 'PR': PR, 'N': N, 'PV': PV, 'K': K, 'A': A, 'F': F, 'E': E, 'TK': TK}, open(manifest, 'w'))


if __name__ == '__main__':
    gen(sys.argv[1], sys.argv[2])
