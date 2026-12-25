#!/usr/bin/env python3
"""Synthetic sync target for the browser test of 0.5 stage C (tests/online/check-write-browser.js): notebooks
Projekt › Sub › Tief, Privat; four notes, two tags, one picture. Usage: gen-write.py DIR MANIFEST
"""
import json, os, struct, sys, zlib

P, S, S2, Q = 'a1' * 16, 'a2' * 16, 'a3' * 16, 'a4' * 16
A, B, C, D = 'b1' * 16, 'b2' * 16, 'b3' * 16, 'b4' * 16
G, H = 'c1' * 16, 'c2' * 16           # tags garten, gartenhaus
R = 'd1' * 16                         # a picture in note A
T0 = '2026-12-20T09:00:00.000Z'


def meta(p):
    return '\n'.join(f'{k}: {v}' for k, v in p.items())


def note(nid, title, body, parent):
    p = {'id': nid, 'parent_id': parent, 'created_time': T0, 'updated_time': T0, 'is_conflict': '0', 'latitude': '0.00000000',
         'longitude': '0.00000000', 'altitude': '0.0000', 'author': '', 'source_url': '', 'is_todo': '0', 'todo_due': '0',
         'todo_completed': '0', 'source': 'joplin', 'source_application': 'net.cozic.joplin-cli', 'application_data': '',
         'order': '0', 'user_created_time': T0, 'user_updated_time': T0, 'encryption_cipher_text': '', 'encryption_applied': '0',
         'markup_language': '1', 'is_shared': '0', 'share_id': '', 'conflict_original_id': '', 'master_key_id': '',
         'user_data': '', 'deleted_time': '0', 'is_locked': '0', 'extracted_resource_ids': '', 'type_': '1'}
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


def note_tag(nid, tid, k):
    i = f'e{k}' * 16
    return i, meta({'id': i, 'note_id': nid, 'tag_id': tid, 'created_time': T0, 'updated_time': T0, 'user_created_time': T0,
                    'user_updated_time': T0, 'encryption_cipher_text': '', 'encryption_applied': '0', 'is_shared': '0', 'type_': '6'})


def png(w, h, rgb):
    raw = b''.join(b'\x00' + bytes(rgb) * w for _ in range(h))
    c = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    return b'\x89PNG\r\n\x1a\n' + c(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + c(b'IDAT', zlib.compress(raw)) + c(b'IEND', b'')


def gen(out, manifest):
    os.makedirs(out + '/.resource', exist_ok=True)
    w = lambda i, s: open(f'{out}/{i}.md', 'w', encoding='utf-8').write(s)
    w(P, folder(P, 'Projekt'))
    w(S, folder(S, 'Sub', P))
    w(S2, folder(S2, 'Tief', S))
    w(Q, folder(Q, 'Privat'))
    w(A, note(A, 'Kickoff Nordlicht', f'Der Auftakt.\n\n![bild.png](:/{R})', P))
    w(B, note(B, 'Besprechung', 'Mit Anna.', P))
    w(C, note(C, 'Einkauf', 'Milch.', Q))
    w(D, note(D, 'Unten', 'Ganz unten.', S2))
    w(G, tag(G, 'garten'))
    w(H, tag(H, 'gartenhaus'))
    for k, (n, t) in enumerate(((B, G), (C, G), (C, H))):
        i, s = note_tag(n, t, k)
        w(i, s)
    data = png(8, 8, (200, 60, 60))
    open(f'{out}/.resource/{R}', 'wb').write(data)
    w(R, f"bild.png\n\n" + meta({'id': R, 'mime': 'image/png', 'filename': '', 'created_time': T0, 'updated_time': T0,
        'user_created_time': T0, 'user_updated_time': T0, 'file_extension': 'png', 'encryption_cipher_text': '',
        'encryption_applied': '0', 'encryption_blob_encrypted': '0', 'size': str(len(data)), 'is_shared': '0', 'share_id': '',
        'master_key_id': '', 'user_data': '', 'blob_updated_time': '0', 'ocr_text': '', 'ocr_details': '', 'ocr_status': '0',
        'ocr_error': '', 'ocr_driver_id': '1', 'is_locked': '0', 'type_': '4'}))
    open(f'{out}/info.json', 'w').write('{"version":3,"e2ee":{"value":false,"updatedTime":0}}')
    json.dump({'P': P, 'S': S, 'S2': S2, 'Q': Q, 'A': A, 'B': B, 'C': C, 'D': D, 'G': G, 'H': H, 'R': R}, open(manifest, 'w'))


if __name__ == '__main__':
    gen(sys.argv[1], sys.argv[2])
