#!/usr/bin/env python3
"""Synthetic Joplin sync folder for the share checks (tests/share/check-share.py), with fixed ids.
Garten (shared notebook) > Hochbeete (sub-notebook); Andere (not shared); tag "familie" on Aussaat and Bodenproben;
an encrypted note, a note in the trash, a conflict and a note the owner hides later in the
checks ("Später ausgeblendet"), all in Garten; an image attachment
linked from Aussaat and one linked only from Bodenproben (not shared with the Garten link).
Usage: gen-share.py <folder>   (writes <id>.md files and .resource/<id>)"""
import os, struct, sys, zlib

out = sys.argv[1]
os.makedirs(out + '/.resource', exist_ok=True)
T = '2026-12-20T10:00:00.000Z'

def i(c):  # fixed id from one hex digit and a counter digit
    return (c * 31 + '1')


GARTEN, HOCH, ANDERE = i('a'), i('b'), i('c')
AUSSAAT, TOMATEN, HOCHBEET, BODEN = i('d'), i('e'), i('f'), '0' * 31 + '1'
ENC, TRASH, CONFLICT, HIDDEN = '1' * 31 + '2', '2' * 31 + '2', '3' * 31 + '2', '4' * 31 + '2'
TAG, LINK1, LINK2 = '5' * 31 + '2', '6' * 31 + '2', '7' * 31 + '2'
IMG, IMG2 = '8' * 31 + '2', '9' * 31 + '2'


def w(id_, text):
    open(f'{out}/{id_}.md', 'w', encoding='utf-8').write(text)


def folder(id_, title, pid=''):
    w(id_, f"{title}\n\nid: {id_}\ncreated_time: {T}\nupdated_time: {T}\nuser_created_time: {T}\nuser_updated_time: {T}\n"
           f"encryption_cipher_text: \nencryption_applied: 0\nparent_id: {pid}\nis_shared: 0\nshare_id: \nmaster_key_id: \n"
           f"icon: \nuser_data: \ndeleted_time: 0\ntype_: 2")


def note(id_, title, body, pid, conflict=0, deleted=0, minute=0):
    t = T.replace(':00:00.', f':{minute:02d}:00.')
    w(id_, f"{title}\n\n{body}\n\nid: {id_}\nparent_id: {pid}\ncreated_time: {t}\nupdated_time: {t}\nis_conflict: {conflict}\n"
           f"is_todo: 0\ntodo_due: 0\ntodo_completed: 0\nuser_created_time: {t}\nuser_updated_time: {t}\n"
           f"encryption_cipher_text: \nencryption_applied: 0\nmarkup_language: 1\nis_shared: 0\nshare_id: \n"
           f"conflict_original_id: \nmaster_key_id: \nuser_data: \ndeleted_time: {deleted}\ntype_: 1")


def png(width=120, height=80, rgb=(0x5a, 0x9e, 0x4b)):
    """A plain one-colour RGB PNG (big enough to be seen on the recipient's page)."""
    def chunk(k, d):
        return struct.pack('>I', len(d)) + k + d + struct.pack('>I', zlib.crc32(k + d) & 0xffffffff)
    rows = (b'\x00' + bytes(rgb) * width) * height   # filter byte 0 (none) before every row
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(rows)) + chunk(b'IEND', b''))


def resource(id_, title):
    data = png()
    w(id_, f"{title}\n\nid: {id_}\nmime: image/png\nfilename: \ncreated_time: {T}\nupdated_time: {T}\nuser_created_time: {T}\n"
           f"user_updated_time: {T}\nfile_extension: png\nencryption_cipher_text: \nencryption_applied: 0\n"
           f"encryption_blob_encrypted: 0\nsize: {len(data)}\nis_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: \n"
           f"blob_updated_time: 0\nocr_text: \nocr_details: \nocr_status: 0\nocr_error: \ntype_: 4")
    open(f'{out}/.resource/{id_}', 'wb').write(data)


folder(GARTEN, 'Garten')
folder(HOCH, 'Hochbeete', GARTEN)
folder(ANDERE, 'Andere')
note(AUSSAAT, 'Aussaatkalender', f'Januar: Paprika.\n\nSiehe [Tomaten](:/{TOMATEN}) und [Bodenproben geheim](:/{BODEN}).\n\n'
     f'In Joplin: [Tomaten öffnen](joplin://x-callback-url/openNote?id={TOMATEN}), '
     f'[Bodenproben geheim](joplin://x-callback-url/openNote?id={BODEN}), [Andere](joplin://x-callback-url/openFolder?id={ANDERE}).\n\n'
     f'![beet](:/{IMG})\n\n<script>alert(1)</script><img src=x onerror=alert(2)>', GARTEN, minute=5)
note(TOMATEN, 'Tomatensorten', 'Rote und gelbe.', GARTEN, minute=4)
note(HOCHBEET, 'Hochbeet bauen', 'Bretter.', HOCH, minute=3)
note(BODEN, 'Bodenproben geheim', f'Nicht geteilt. ![b](:/{IMG2})', ANDERE, minute=2)
note(TRASH, 'Im Papierkorb', 'weg', GARTEN, deleted=1797462744549)
note(CONFLICT, 'Konfliktfassung', 'Konflikt', GARTEN, conflict=1)
note(HIDDEN, 'Später ausgeblendet', 'Nur sichtbar, bis der Besitzer die Notiz ausblendet.', GARTEN)
w(ENC, f"id: {ENC}\nparent_id: {GARTEN}\ncreated_time: \nupdated_time: {T}\nis_conflict: \nuser_created_time: \n"
       f"user_updated_time: \nencryption_cipher_text: JED01{'0' * 400}\nencryption_applied: 1\nmarkup_language: \n"
       f"is_shared: \nshare_id: \nconflict_original_id: \nmaster_key_id: {'f' * 32}\nuser_data: \ndeleted_time: \ntype_: 1")
w(TAG, f"familie\n\nid: {TAG}\ncreated_time: {T}\nupdated_time: {T}\nuser_created_time: {T}\nuser_updated_time: {T}\n"
       f"encryption_cipher_text: \nencryption_applied: 0\nis_shared: 0\nparent_id: \nuser_data: \ntype_: 5")
for lid, nid in ((LINK1, AUSSAAT), (LINK2, BODEN)):
    w(lid, f"id: {lid}\nnote_id: {nid}\ntag_id: {TAG}\ncreated_time: {T}\nupdated_time: {T}\nuser_created_time: {T}\n"
           f"user_updated_time: {T}\nencryption_cipher_text: \nencryption_applied: 0\nis_shared: 0\ntype_: 6")
resource(IMG, 'beet.png')
resource(IMG2, 'boden.png')
