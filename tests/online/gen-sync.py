#!/usr/bin/env python3
"""Synthetic Joplin sync target (format of @joplin/lib 3.7 BaseItem.serialize, prop order as written by the Joplin
CLI, see fixtures/joplin-cli-3.7.4) for the online view tests. Synthetic content only, no real data.

gen-sync.py OUT [NOTES] [BIG_MB]
  NOTES   number of normal notes (default 17000); with folders, resources, tags, note-tags and revisions the target
          has about NOTES * 1.25 items (17000 -> ~21 300 .md files).
  BIG_MB  total size of large attachment blobs, made as sparse files (no disk use), default 1100 (> 1 GB).
Writes OUT/manifest.json with the ids the tests use (attack notes, encrypted, deleted, conflict, big note, images).
"""
import json, os, random, struct, sys, uuid, zlib, datetime

out = sys.argv[1]
NOTES = int(sys.argv[2]) if len(sys.argv) > 2 else 17000
BIG_MB = int(sys.argv[3]) if len(sys.argv) > 3 else 1100
random.seed(4711)
os.makedirs(out + '/.resource', exist_ok=True)
for d in ('locks', 'temp'):
    os.makedirs(f'{out}/{d}', exist_ok=True)
with open(f'{out}/info.json', 'w') as f:
    json.dump({"version": 3, "e2ee": {"value": False, "updatedTime": 0}, "activeMasterKeyId": {"value": "", "updatedTime": 0}, "masterKeys": [], "ppk": {"value": None, "updatedTime": 0}, "appMinVersion": "3.0.0"}, f)
T0 = datetime.datetime(2024, 1, 1)
def ts(i): return (T0 + datetime.timedelta(minutes=i)).strftime('%Y-%m-%dT%H:%M:%S.') + f'{i % 1000:03d}Z'
def uid(): return uuid.UUID(int=random.getrandbits(128)).hex
def write(i, text): open(f'{out}/{i}.md', 'w', encoding='utf-8').write(text)
manifest = {'notes': [], 'folders': [], 'images': [], 'attack': {}, 'encrypted': [], 'deleted': [], 'conflicts': [], 'files': []}
n_items = 0

def folder(title, pid, i, deleted=0):
    global n_items
    fid = uid(); t = ts(i); n_items += 1
    write(fid, f"{title}\n\nid: {fid}\ncreated_time: {t}\nupdated_time: {t}\nuser_created_time: {t}\nuser_updated_time: {t}\n"
          f"encryption_cipher_text: \nencryption_applied: 0\nparent_id: {pid}\nis_shared: 0\nshare_id: \nmaster_key_id: \n"
          f"icon: \nuser_data: \ndeleted_time: {deleted}\ntype_: 2")
    return fid

def note(title, body, pid, i, todo=0, conflict=0, deleted=0, markup=1):
    global n_items
    nid = uid(); t = ts(i); n_items += 1
    parts = [title]
    if body: parts.append(body)
    parts.append(f"id: {nid}\nparent_id: {pid}\ncreated_time: {t}\nupdated_time: {t}\nis_conflict: {conflict}\nlatitude: 0.00000000\n"
          f"longitude: 0.00000000\naltitude: 0.0000\nauthor: \nsource_url: \nis_todo: {todo}\ntodo_due: 0\ntodo_completed: 0\n"
          f"source: joplin-desktop\nsource_application: net.cozic.joplin-desktop\napplication_data: \norder: {i}\n"
          f"user_created_time: {t}\nuser_updated_time: {t}\nencryption_cipher_text: \nencryption_applied: 0\n"
          f"markup_language: {markup}\nis_shared: 0\nshare_id: \nconflict_original_id: \nmaster_key_id: \nuser_data: \n"
          f"deleted_time: {deleted}\nis_locked: 0\nextracted_resource_ids: \ntype_: 1")
    write(nid, '\n\n'.join(parts))
    return nid

def encrypted(type_, pid, i, cipher_len=600):
    global n_items
    eid = uid(); t = ts(i); n_items += 1
    cipher = 'JED01' + ''.join(random.choice('0123456789abcdef') for _ in range(cipher_len))
    write(eid, f"id: {eid}\nparent_id: {pid}\ncreated_time: \nupdated_time: {t}\nis_conflict: \nuser_created_time: \nuser_updated_time: \n"
          f"encryption_cipher_text: {cipher}\nencryption_applied: 1\nmarkup_language: \ndeleted_time: 0\nis_locked: 0\ntype_: {type_}")
    return eid

def png(w, h, rgb):
    raw = b''.join(b'\x00' + bytes(rgb) * w for _ in range(h))
    c = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    return b'\x89PNG\r\n\x1a\n' + c(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + c(b'IDAT', zlib.compress(raw)) + c(b'IEND', b'')

def resource(title, mime, ext, data=None, sparse=0, i=0):
    global n_items
    rid = uid(); t = ts(i); n_items += 1
    path = f'{out}/.resource/{rid}'
    if sparse:
        with open(path, 'wb') as f: f.truncate(sparse)
        size = sparse
    else:
        open(path, 'wb').write(data); size = len(data)
    write(rid, f"{title}\n\nid: {rid}\nmime: {mime}\nfilename: \ncreated_time: {t}\nupdated_time: {t}\nuser_created_time: {t}\n"
          f"user_updated_time: {t}\nfile_extension: {ext}\nencryption_cipher_text: \nencryption_applied: 0\n"
          f"encryption_blob_encrypted: 0\nsize: {size}\nis_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: \n"
          f"blob_updated_time: 0\nocr_text: \nocr_details: \nocr_status: 0\nocr_error: \nocr_driver_id: 1\nis_locked: 0\ntype_: 4")
    return rid

i = 0
# Notebooks: 20 top, each 4 children, each 2 grandchildren, plus one level deeper for some (= 20+80+160+40 = 300).
folders = []
for a in range(20):
    fa = folder(f'Buch {a:02d}', '', i); i += 1; folders.append(fa)
    for b in range(4):
        fb = folder(f'Buch {a:02d}.{b}', fa, i); i += 1; folders.append(fb)
        for c in range(2):
            fc = folder(f'Buch {a:02d}.{b}.{c}', fb, i); i += 1; folders.append(fc)
            if c == 0 and b < 2:
                fd = folder(f'Buch {a:02d}.{b}.{c} tief', fc, i); i += 1; folders.append(fd)
manifest['folders'] = folders[:5]
manifest['deleted_folder'] = folder('Gelöschtes Buch', '', i, deleted=1700000000000); i += 1

# Attachments: 800 small PNGs (each a few hundred bytes), a few PDFs, and large sparse blobs (> 1 GB in total).
images = [resource(f'bild{k}.png', 'image/png', 'png', png(32 + k % 50, 16 + k % 30, (k % 255, 80, 160)), i=i + k) for k in range(800)]
i += 800
pdfs = [resource(f'dok{k}.pdf', 'application/pdf', 'pdf', b'%PDF-1.4\n% synthetic\n', i=i + k) for k in range(5)]
i += 5
big = []
per = BIG_MB // 5
for k in range(5):
    big.append(resource(f'video{k}.mp4', 'video/mp4', 'mp4', sparse=per * 1024 * 1024, i=i)); i += 1
svg = resource('bild.svg', 'image/svg+xml', 'svg', b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', i=i); i += 1
html_res = resource('seite.html', 'text/html', 'html', b'<script>alert(document.cookie)</script>', i=i); i += 1
manifest['images'] = images[:3]; manifest['pdf'] = pdfs[0]; manifest['big'] = big; manifest['big_bytes'] = per * 1024 * 1024; manifest['svg'] = svg; manifest['html_res'] = html_res

words = 'alpha beta gamma delta Notiz Projekt Einkauf Rezept Reise Idee Protokoll Termin Liste Garten Auto Haus'.split()
for k in range(NOTES):
    pid = folders[k % len(folders)]
    title = f'Notiz {k:05d} ' + ' '.join(random.choice(words) for _ in range(3))
    body = f'# {title}\n\nText {k} mit **fett** und *kursiv*.\n\n- Punkt 1\n- Punkt 2\n\n' + ('Absatz. ' * random.randint(5, 60))
    if k % 25 == 0:
        body += f'\n\n![Bild](:/{images[k % len(images)]})\n'
    if k % 40 == 0:
        body += f'\n\n[Anhang](:/{pdfs[k % len(pdfs)]})\n'
    nid = note(title, body, pid, i + k, todo=1 if k % 17 == 0 else 0)
    if k < 5: manifest['notes'].append(nid)
i += NOTES

# Note in a notebook with many notes for the list benchmark: Buch 00 has NOTES/len(folders) notes like all others.
# Special notes.
A = {}
A['script'] = note('Angriff script', '<script>alert(1)</script>\n\n<img src=x onerror=alert(2)>\n\n<a href="javascript:alert(3)">j</a>', folders[0], i); i += 1
A['external'] = note('Angriff extern', '![tracker](https://evil.example/t.png)\n\n<img src="https://evil.example/2.png">\n\n<link rel=stylesheet href="https://evil.example/x.css">\n\n<iframe src="https://evil.example/"></iframe>\n\n<div style="background:url(https://evil.example/bg.png)">bg</div>\n\n<video src="https://evil.example/v.mp4"></video>', folders[0], i); i += 1
A['html'] = note('Angriff HTML-Notiz', '<p>HTML</p><svg onload=alert(1)><script>alert(1)</script></svg><form action="https://evil.example/"><input name=p></form><meta http-equiv="refresh" content="0;url=https://evil.example/">', folders[0], i, markup=2); i += 1
A['svgres'] = note('Angriff SVG-Anhang', f'![svg](:/{svg})\n\n[html](:/{html_res})', folders[0], i); i += 1
A['notelink'] = note('Link auf Notiz', f'[zur ersten](:/{manifest["notes"][0]})\n\n![bild](:/{images[0]})', folders[0], i); i += 1
manifest['attack'] = A
manifest['big_note'] = note('Riesennotiz', 'Anfang der Riesennotiz\n\n' + ('Zeile mit Text für eine sehr große Notiz.\n' * 60000) + '\nEnde', folders[1], i); i += 1
manifest['fmt_note'] = note('Formatierbar', '# Formatierbar\n\n' + ('Ein Absatz mit **fett** und Text.\n\n' * 10500), folders[1], i); i += 1  # 370 KB
manifest['encrypted'] = [encrypted(1, folders[2], i + k) for k in range(20)]; i += 20
manifest['encrypted_big'] = encrypted(1, folders[2], i, cipher_len=400000); i += 1
manifest['encrypted_folder'] = encrypted(2, '', i); i += 1
manifest['deleted'] = [note(f'Im Papierkorb {k}', 'weg', folders[3], i + k, deleted=1700000000000) for k in range(30)]; i += 30
manifest['conflicts'] = [note(f'Konflikt {k}', 'Konfliktfassung', folders[4], i + k, conflict=1) for k in range(10)]; i += 10
manifest['orphan'] = note('Waise', 'Notizbuch fehlt', uid(), i); i += 1
manifest['fulltext'] = note('Nur im Text zu finden', 'Ein Wort nur im Text: quokkasonnenhut, sonst nirgends.', folders[0], i); i += 1
# Tags and note-tags (title-less items), revisions (type 13, not shown).
tags = []
for k in range(50):
    tid = uid(); t = ts(i + k); n_items += 1; tags.append(tid)
    name = '<img src=x onerror=alert(9)>' if k == 0 else f'tag{k}'  # tag 0: markup in the name (must stay text)
    write(tid, f"{name}\n\nid: {tid}\ncreated_time: {t}\nupdated_time: {t}\nuser_created_time: {t}\nuser_updated_time: {t}\n"
          f"encryption_cipher_text: \nencryption_applied: 0\nis_shared: 0\nparent_id: \nuser_data: \ntype_: 5")
manifest['tags'] = tags[:5]
i += 50
for k in range(2000):
    ntid = uid(); t = ts(i + k); n_items += 1
    write(ntid, f"id: {ntid}\nnote_id: {manifest['notes'][k % 5]}\ntag_id: {tags[k % 50]}\ncreated_time: {t}\nupdated_time: {t}\n"
          f"user_created_time: {t}\nuser_updated_time: {t}\nencryption_cipher_text: \nencryption_applied: 0\nis_shared: 0\ntype_: 6")
i += 2000
for k in range(1000):
    rid = uid(); t = ts(i + k); n_items += 1
    write(rid, f"id: {rid}\nparent_id: \nitem_type: 1\nitem_id: {manifest['notes'][0]}\nitem_updated_time: 0\ntitle_diff: \n"
          f"body_diff: \nmetadata_diff: {{}}\nencryption_cipher_text: \nencryption_applied: 0\ncreated_time: {t}\nupdated_time: {t}\ntype_: 13")
manifest['items'] = n_items
manifest['notes_visible'] = NOTES + len(A) + 1 + 1 + 21 + 1 + 1  # + big note + formattable note + encrypted notes + orphan + full-text note
json.dump(manifest, open(f'{out}/../manifest.json', 'w'), indent=1)
print(json.dumps({'items': n_items, 'notes_visible': manifest['notes_visible']}))
