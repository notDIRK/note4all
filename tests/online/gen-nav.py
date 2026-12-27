#!/usr/bin/env python3
"""Synthetic sync target for the navigation checks of 0.6 P1 (tests/online/check-nav-browser.js): a notebook tree
Arbeit › Projekte › 2026, Arbeit › Besprechungen, Privat › Haus, Lernen, Archiv, Zeta; notes with known edit times, one
note linking to another, one tag; a foreign plugin's user_data entry on Lernen (must stay byte-identical).
Usage: gen-nav.py DIR MANIFEST
"""
import json, os, sys

AR, PR, Y26, BE, PV, HA, LE, AC, ZE = ('c1' * 16, 'c2' * 16, 'c3' * 16, 'c4' * 16, 'c5' * 16, 'c6' * 16, 'c7' * 16,
                                       'c8' * 16, 'c9' * 16)
K, R, Z, H1, H2, L1, TG = 'd1' * 16, 'd2' * 16, 'd3' * 16, 'd4' * 16, 'd5' * 16, 'd6' * 16, 'd7' * 16
FOREIGN = '{"other.plugin":{"k":{"v":{"x":[1,"\\u00fc"]},"t":7}}}'
T0 = '2026-12-01T08:00:00.000Z'


def iso(day, hour):
    return f'2026-12-{day:02d}T{hour:02d}:00:00.000Z'


def meta(p):
    return '\n'.join(f'{k}: {v}' for k, v in p.items())


def note(nid, title, body, parent, t):
    p = {'id': nid, 'parent_id': parent, 'created_time': t, 'updated_time': t, 'is_conflict': '0', 'latitude': '0.00000000',
         'longitude': '0.00000000', 'altitude': '0.0000', 'author': '', 'source_url': '', 'is_todo': '0', 'todo_due': '0',
         'todo_completed': '0', 'source': 'joplin', 'source_application': 'net.cozic.joplin-cli', 'application_data': '',
         'order': '0', 'user_created_time': t, 'user_updated_time': t, 'encryption_cipher_text': '', 'encryption_applied': '0',
         'markup_language': '1', 'is_shared': '0', 'share_id': '', 'conflict_original_id': '', 'master_key_id': '',
         'user_data': '', 'deleted_time': '0', 'is_locked': '0', 'extracted_resource_ids': '', 'type_': '1'}
    return f'{title}\n\n{body}\n\n{meta(p)}'


def folder(fid, title, parent='', user_data=''):
    p = {'id': fid, 'created_time': T0, 'updated_time': T0, 'user_created_time': T0, 'user_updated_time': T0,
         'encryption_cipher_text': '', 'encryption_applied': '0', 'parent_id': parent, 'is_shared': '0', 'share_id': '',
         'user_data': user_data, 'deleted_time': '0', 'icon': '', 'type_': '2'}
    return f'{title}\n\n{meta(p)}'


def tag(tid, title):
    p = {'id': tid, 'created_time': T0, 'updated_time': T0, 'user_created_time': T0, 'user_updated_time': T0,
         'encryption_cipher_text': '', 'encryption_applied': '0', 'is_shared': '0', 'parent_id': '', 'user_data': '', 'type_': '5'}
    return f'{title}\n\n{meta(p)}'


def gen(out, manifest):
    os.makedirs(out + '/.resource', exist_ok=True)
    w = lambda i, s: open(f'{out}/{i}.md', 'w', encoding='utf-8').write(s)
    w(AR, folder(AR, 'Arbeit'))
    w(PR, folder(PR, 'Projekte', AR))
    w(Y26, folder(Y26, '2026', PR))
    w(BE, folder(BE, 'Besprechungen', AR))
    w(PV, folder(PV, 'Privat'))
    w(HA, folder(HA, 'Haus', PV))
    w(LE, folder(LE, 'Lernen', '', FOREIGN))
    w(AC, folder(AC, 'Archiv'))
    w(ZE, folder(ZE, 'Zeta'))
    w(K, note(K, 'Kickoff Kundenportal', 'Ziel: Self-Service.', AR, iso(15, 9)))
    w(R, note(R, 'Risiken', f'Siehe [Kickoff Kundenportal](:/{K}).', AR, iso(12, 9)))
    w(Z, note(Z, 'Zeitplan', 'Q1.', AR, iso(5, 9)))
    w(H1, note(H1, 'Garten', 'Beete.', HA, iso(14, 9)))
    w(H2, note(H2, 'Keller', 'Regale.', HA, iso(13, 9)))
    w(L1, note(L1, 'Vokabeln', 'Lernen.', LE, iso(3, 9)))
    w(TG, tag(TG, 'projekt'))
    nt = 'e1' * 16
    w(nt, meta({'id': nt, 'note_id': K, 'tag_id': TG, 'created_time': T0, 'updated_time': T0, 'user_created_time': T0,
                'user_updated_time': T0, 'encryption_cipher_text': '', 'encryption_applied': '0', 'is_shared': '0', 'type_': '6'}))
    open(f'{out}/info.json', 'w').write('{"version":3,"e2ee":{"value":false,"updatedTime":0}}')  # a sync target Note4ALL writes to
    json.dump({'AR': AR, 'PR': PR, 'Y26': Y26, 'BE': BE, 'PV': PV, 'HA': HA, 'LE': LE, 'AC': AC, 'ZE': ZE, 'K': K, 'R': R, 'Z': Z,
               'H1': H1, 'H2': H2, 'L1': L1, 'TG': TG, 'FOREIGN': FOREIGN}, open(manifest, 'w'))


if __name__ == '__main__':
    gen(sys.argv[1], sys.argv[2])
