#!/usr/bin/env python3
"""Synthetic Joplin sync folder of attack notes for the recipient page's browser check (tests/share/check-share-public.js).
One notebook "Angriffe" with the XSS corpus of the online view (tests/online/xss-corpus.txt), 8 inputs per note,
every bundle twice: as a Markdown note (markup_language 1) and as an HTML note (markup_language 2). The note title
carries the bundle's first input as well (titles are shown in the list). Fixed ids; writes a manifest (JSON: folder id,
note ids, number of inputs) to <folder>/../attack-manifest.json.
Usage: gen-attack.py <folder>"""
import json, os, sys
from pathlib import Path

out = sys.argv[1]
os.makedirs(out, exist_ok=True)
T = '2026-12-20T10:00:00.000Z'
FOLDER = 'ab' * 16
PER_NOTE = 8
corpus = [l.rstrip('\n').replace('\\n', '\n') for l in
          (Path(__file__).resolve().parent.parent / 'online' / 'xss-corpus.txt').read_text(encoding='utf-8').splitlines()
          if l.strip() and not l.startswith('#')]


def w(id_, text):
    open(f'{out}/{id_}.md', 'w', encoding='utf-8').write(text)


w(FOLDER, f"Angriffe\n\nid: {FOLDER}\ncreated_time: {T}\nupdated_time: {T}\nuser_created_time: {T}\nuser_updated_time: {T}\n"
          f"encryption_cipher_text: \nencryption_applied: 0\nparent_id: \nis_shared: 0\nshare_id: \nmaster_key_id: \n"
          f"icon: \nuser_data: \ndeleted_time: 0\ntype_: 2")
notes = []
for b, start in enumerate(range(0, len(corpus), PER_NOTE)):
    part = corpus[start:start + PER_NOTE]
    for markup in (1, 2):
        id_ = f'{b:04x}{markup:04x}' + 'c' * 24
        title = f'Angriff {b:02d}/{markup} ' + part[0].replace('\n', ' ')[:80]
        # "Ende." last: no corpus line can be taken for the item's metadata block
        body = '\n\n'.join(part) + '\n\nEnde.'
        t = T.replace(':00:00.', f':{b % 60:02d}:00.')
        w(id_, f"{title}\n\n{body}\n\nid: {id_}\nparent_id: {FOLDER}\ncreated_time: {t}\nupdated_time: {t}\nis_conflict: 0\n"
               f"is_todo: 0\ntodo_due: 0\ntodo_completed: 0\nuser_created_time: {t}\nuser_updated_time: {t}\n"
               f"encryption_cipher_text: \nencryption_applied: 0\nmarkup_language: {markup}\nis_shared: 0\nshare_id: \n"
               f"conflict_original_id: \nmaster_key_id: \nuser_data: \ndeleted_time: 0\ntype_: 1")
        notes.append(id_)
json.dump({'folder': FOLDER, 'notes': notes, 'inputs': len(corpus)}, open(os.path.join(out, '..', 'attack-manifest.json'), 'w'))
print(f'{len(corpus)} inputs in {len(notes)} notes')
