#!/usr/bin/env python3
"""Synthetic sync target for the network view's HTTP checks (0.6 B36, tests/online/check-graph.sh): a few notes with
links into everything the lists leave out (hidden notebook and its sub-notebook, hidden note, encrypted note, note in
the trash, conflict), a notebook "Mass" with 1300 linked notes (time) and "Big" with 900 (all > 2000 nodes: limit).
Every body holds the marker SECRETBODY (must never be in an answer). Usage: gen-graph.py DIR MANIFEST
"""
import hashlib, json, os, sys


def hid(s):
    return hashlib.md5(s.encode()).hexdigest()


T = '2026-12-20T10:00:00.000Z'


def meta(p):
    return '\n'.join(f'{k}: {v}' for k, v in p.items())


def note(nid, title, body, parent, t=T, deleted='0', conflict='0'):
    p = {'id': nid, 'parent_id': parent, 'created_time': t, 'updated_time': t, 'is_conflict': conflict, 'is_todo': '0',
         'todo_due': '0', 'todo_completed': '0', 'source': 'joplin', 'source_application': 'net.cozic.joplin-cli',
         'user_created_time': t, 'user_updated_time': t, 'encryption_cipher_text': '', 'encryption_applied': '0',
         'markup_language': '1', 'user_data': '', 'deleted_time': deleted, 'type_': '1'}
    return f'{title}\n\n{body}\n\n{meta(p)}'


def folder(fid, title, parent='', user_data=''):
    p = {'id': fid, 'created_time': T, 'updated_time': T, 'user_created_time': T, 'user_updated_time': T,
         'encryption_cipher_text': '', 'encryption_applied': '0', 'parent_id': parent, 'user_data': user_data,
         'deleted_time': '0', 'icon': '', 'type_': '2'}
    return f'{title}\n\n{meta(p)}'


def encrypted(nid, parent):
    p = {'id': nid, 'parent_id': parent, 'updated_time': T, 'user_updated_time': T, 'is_conflict': '0',
         'encryption_cipher_text': 'JED01000022' + 'ab' * 40, 'encryption_applied': '1', 'deleted_time': '0', 'type_': '1'}
    return meta(p)


def gen(out, manifest):
    os.makedirs(out, exist_ok=True)
    w = lambda i, s: open(f'{out}/{i}.md', 'w', encoding='utf-8').write(s)
    m = {k: hid(k) for k in ['A', 'H', 'HS', 'Mass', 'Big', 'a1', 'a2', 'h1', 'hs1', 'enc', 'trash', 'conf', 'hidn']}
    ud = json.dumps({'io.github.notdirk.notebook-multitool': {'m': {'v': {'c': 'red'}, 't': 1}}})
    w(m['A'], folder(m['A'], 'Alpha', '', ud))
    w(m['H'], folder(m['H'], 'Hidden notebook'))
    w(m['HS'], folder(m['HS'], 'Hidden sub', m['H']))
    w(m['Mass'], folder(m['Mass'], 'Mass'))
    w(m['Big'], folder(m['Big'], 'Big'))
    w(m['a1'], note(m['a1'], 'A one', f'SECRETBODY see [x](:/{m["a2"]}) [h](:/{m["h1"]}) [e](:/{m["enc"]}) [t](:/{m["trash"]}) [n](:/{m["hidn"]})', m['A']))
    w(m['a2'], note(m['a2'], 'A two', f'SECRETBODY back [a](:/{m["a1"]})', m['A']))
    w(m['h1'], note(m['h1'], 'Hidden one', f'SECRETBODY [a](:/{m["a1"]})', m['H']))
    w(m['hs1'], note(m['hs1'], 'Hidden sub one', f'SECRETBODY [a](:/{m["a1"]})', m['HS']))
    w(m['enc'], encrypted(m['enc'], m['A']))
    w(m['trash'], note(m['trash'], 'Trashed one', f'SECRETBODY [a](:/{m["a1"]})', m['A'], deleted='1796990400000'))
    w(m['conf'], note(m['conf'], 'Conflict one', f'SECRETBODY [a](:/{m["a1"]})', m['A'], conflict='1'))
    w(m['hidn'], note(m['hidn'], 'Hidden note', f'SECRETBODY [a](:/{m["a1"]})', m['A']))
    mass = [hid(f'mass{i}') for i in range(1300)]
    for i, nid in enumerate(mass):
        links = ' '.join(f'[l](:/{mass[j % 1300]})' for j in (i * 7, i * 13 + 1, i + 1))
        w(nid, note(nid, f'Mass {i}', f'SECRETBODY {links}', m['Mass']))
    for i in range(900):
        nid = hid(f'big{i}')
        w(nid, note(nid, f'Big {i}', 'SECRETBODY', m['Big']))
    open(f'{out}/info.json', 'w').write('{"version":3,"e2ee":{"value":false,"updatedTime":0}}')
    m['mass0'] = mass[0]
    json.dump(m, open(manifest, 'w'))


if __name__ == '__main__':
    gen(sys.argv[1], sys.argv[2])
