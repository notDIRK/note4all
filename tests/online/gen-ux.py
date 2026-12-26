#!/usr/bin/env python3
"""Synthetic sync target for the usability checks of 0.5 (tests/online/check-ux-browser.js): notebooks Projekte › Archiv,
Privat; notes with distinct edit times (the list's order is known), one note in the trash whose deleted_time differs
from its updated_time. Usage: gen-ux.py DIR MANIFEST
"""
import json, os, sys

P, S, Q = 'a1' * 16, 'a2' * 16, 'a3' * 16
K, A, B, E, L, T = 'b1' * 16, 'b2' * 16, 'b3' * 16, 'b4' * 16, 'b5' * 16, 'b6' * 16
D1, D2, N = 'a4' * 16, 'a5' * 16, 'b7' * 16


def iso(day, hour):
    return f'2026-12-{day:02d}T{hour:02d}:00:00.000Z'


def meta(p):
    return '\n'.join(f'{k}: {v}' for k, v in p.items())


def note(nid, title, body, parent, t, deleted='0'):
    p = {'id': nid, 'parent_id': parent, 'created_time': t, 'updated_time': t, 'is_conflict': '0', 'latitude': '0.00000000',
         'longitude': '0.00000000', 'altitude': '0.0000', 'author': '', 'source_url': '', 'is_todo': '0', 'todo_due': '0',
         'todo_completed': '0', 'source': 'joplin', 'source_application': 'net.cozic.joplin-cli', 'application_data': '',
         'order': '0', 'user_created_time': t, 'user_updated_time': t, 'encryption_cipher_text': '', 'encryption_applied': '0',
         'markup_language': '1', 'is_shared': '0', 'share_id': '', 'conflict_original_id': '', 'master_key_id': '',
         'user_data': '', 'deleted_time': deleted, 'is_locked': '0', 'extracted_resource_ids': '', 'type_': '1'}
    return f'{title}\n\n{body}\n\n{meta(p)}'


def folder(fid, title, parent=''):
    t = iso(1, 8)
    p = {'id': fid, 'created_time': t, 'updated_time': t, 'user_created_time': t, 'user_updated_time': t,
         'encryption_cipher_text': '', 'encryption_applied': '0', 'parent_id': parent, 'is_shared': '0', 'share_id': '',
         'user_data': '', 'deleted_time': '0', 'icon': '', 'type_': '2'}
    return f'{title}\n\n{meta(p)}'


# deleted_time is milliseconds: 2026-12-11 12:00 UTC, the note's updated_time is 2026-12-02
DELETED_MS = 1796990400000


def gen(out, manifest):
    os.makedirs(out + '/.resource', exist_ok=True)
    w = lambda i, s: open(f'{out}/{i}.md', 'w', encoding='utf-8').write(s)
    w(P, folder(P, 'Projekte'))
    w(S, folder(S, 'Archiv', P))
    w(Q, folder(Q, 'Privat'))
    # B12: a deep path (front-truncated in the lists): Projekte › Archiv › D1 › D2
    w(D1, folder(D1, 'Abgeschlossene Kundenprojekte des Jahres 2025', S))
    w(D2, folder(D2, 'Viertes Quartal mit einem sehr langen Namen', D1))
    w(N, note(N, 'Tiefe Notiz Angebot', 'Ganz unten im Baum.', D2, iso(1, 9)))
    # in Projekte, newest first: Kickoff (15th), Alpha (12th), Beta (5th)
    w(K, note(K, 'Kickoff Nordlicht', 'Der Auftakt.', P, iso(15, 9)))
    w(A, note(A, 'Alpha', 'Erste Notiz.', P, iso(12, 9)))
    w(B, note(B, 'Beta', 'Zweite Notiz.', P, iso(5, 9)))
    w(E, note(E, 'Einkaufsliste', 'Milch.', Q, iso(14, 9)))
    w(L, note(L, 'Lose Notiz', 'Ohne Verweise.', Q, iso(3, 9)))
    w(T, note(T, 'Alter Entwurf', 'Weg damit.', Q, iso(2, 9), str(DELETED_MS)))
    open(f'{out}/info.json', 'w').write('{"version":3,"e2ee":{"value":false,"updatedTime":0}}')  # a sync target Note4ALL writes to
    json.dump({'P': P, 'S': S, 'Q': Q, 'K': K, 'A': A, 'B': B, 'E': E, 'L': L, 'T': T, 'D1': D1, 'D2': D2, 'N': N, 'deleted': DELETED_MS}, open(manifest, 'w'))


if __name__ == '__main__':
    gen(sys.argv[1], sys.argv[2])
