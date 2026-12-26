#!/usr/bin/env python3
"""Synthetic sync target for the note checks of 0.6 (tests/online/check-note-browser.js): notebooks Projekte › Archiv;
notes with known edit times, a tag, an encrypted note and a conflict copy (both open in the reading view only).
Usage: gen-note.py DIR MANIFEST
"""
import datetime, json, os, sys

P, S = 'c1' * 16, 'c2' * 16
K, A, B, X, C, G, NT = 'd1' * 16, 'd2' * 16, 'd3' * 16, 'd4' * 16, 'd5' * 16, 'd6' * 16, 'd7' * 16
T0 = '2026-12-01T08:00:00.000Z'


NOW = datetime.datetime.now(datetime.timezone.utc).replace(microsecond=0)


def iso(days_ago, hour=0):
    """A time days_ago days before now (relative, so that the head's "vor 3 Tagen" holds on every day the test runs)."""
    t = NOW - datetime.timedelta(days=days_ago, hours=hour)
    return t.strftime('%Y-%m-%dT%H:%M:%S.000Z')


def meta(p):
    return '\n'.join(f'{k}: {v}' for k, v in p.items())


def note(nid, title, body, parent, t, extra=None):
    p = {'id': nid, 'parent_id': parent, 'created_time': t, 'updated_time': t, 'is_conflict': '0', 'latitude': '0.00000000',
         'longitude': '0.00000000', 'altitude': '0.0000', 'author': '', 'source_url': '', 'is_todo': '0', 'todo_due': '0',
         'todo_completed': '0', 'source': 'joplin', 'source_application': 'net.cozic.joplin-cli', 'application_data': '',
         'order': '0', 'user_created_time': t, 'user_updated_time': t, 'encryption_cipher_text': '', 'encryption_applied': '0',
         'markup_language': '1', 'is_shared': '0', 'share_id': '', 'conflict_original_id': '', 'master_key_id': '',
         'user_data': '', 'deleted_time': '0', 'is_locked': '0', 'extracted_resource_ids': '', 'type_': '1'}
    p.update(extra or {})
    return f'{title}\n\n{body}\n\n{meta(p)}'


def folder(fid, title, parent=''):
    p = {'id': fid, 'created_time': T0, 'updated_time': T0, 'user_created_time': T0, 'user_updated_time': T0,
         'encryption_cipher_text': '', 'encryption_applied': '0', 'parent_id': parent, 'is_shared': '0', 'share_id': '',
         'user_data': '', 'deleted_time': '0', 'icon': '', 'type_': '2'}
    return f'{title}\n\n{meta(p)}'


def tag(tid, title):
    p = {'id': tid, 'created_time': T0, 'updated_time': T0, 'user_created_time': T0, 'user_updated_time': T0,
         'encryption_cipher_text': '', 'encryption_applied': '0', 'is_shared': '0', 'parent_id': '', 'user_data': '', 'type_': '5'}
    return f'{title}\n\n{meta(p)}'


def gen(out, manifest):
    os.makedirs(out + '/.resource', exist_ok=True)
    w = lambda i, s: open(f'{out}/{i}.md', 'w', encoding='utf-8').write(s)
    w(P, folder(P, 'Projekte'))
    w(S, folder(S, 'Archiv', P))
    # in Archiv, newest first: Kickoff (3 days ago), Alpha, Beta, the conflict copy, the encrypted note
    w(K, note(K, 'Kickoff Nordlicht', 'Der Auftakt.\n\nZweiter Absatz.', S, iso(3)))
    w(A, note(A, 'Alpha', 'Erste Notiz.', S, iso(6)))
    w(B, note(B, 'Beta [x]', 'Zweite Notiz.', S, iso(13)))
    w(C, note(C, 'Konfliktkopie', 'Alter Stand.', S, iso(14), {'is_conflict': '1', 'conflict_original_id': A}))
    w(X, f"id: {X}\nparent_id: {S}\ncreated_time: \nupdated_time: {iso(15)}\nis_conflict: \nuser_created_time: \n"
         f"user_updated_time: \nencryption_cipher_text: JED01{'0a1b' * 150}\nencryption_applied: 1\nmarkup_language: \n"
         f"deleted_time: 0\nis_locked: 0\ntype_: 1")
    w(G, tag(G, 'wichtig'))
    w(NT, meta({'id': NT, 'note_id': K, 'tag_id': G, 'created_time': T0, 'updated_time': T0, 'user_created_time': T0,
                'user_updated_time': T0, 'encryption_cipher_text': '', 'encryption_applied': '0', 'is_shared': '0', 'type_': '6'}))
    open(f'{out}/info.json', 'w').write('{"version":3,"e2ee":{"value":false,"updatedTime":0}}')  # a sync target Note4ALL writes to
    json.dump({'P': P, 'S': S, 'K': K, 'A': A, 'B': B, 'C': C, 'X': X, 'G': G, 'kTime': int((NOW - datetime.timedelta(days=3)).timestamp() * 1000)}, open(manifest, 'w'))


if __name__ == '__main__':
    gen(sys.argv[1], sys.argv[2])
