#!/usr/bin/env python3
"""Sync target with broken and extreme data for the online view's robustness checks (tests/online/check-online.py,
section "Edge cases"). Format as gen-sync.py (@joplin/lib 3.7 BaseItem.serialize). Synthetic content only.

gen-edge.py OUT   writes the target and edge-manifest.json beside OUT (title -> id)
  Notebooks: "Ring A" <-> "Ring B" (each other's parent), "Selbst" (its own parent), "Unter Ring" (in Ring A), "Normal".
  Notes: one in Selbst, Ring A, Unter Ring; in Normal: "Riesig" (8.5 MB body, larger than the 8 MB the note view reads),
  "Tiefes Zitat" (50 KB of '>'), "Aufgabenliste" (6.7 MB task list), "Klein".
"""
import json, os, sys, uuid, random

out = sys.argv[1]
random.seed(815)
os.makedirs(out + '/.resource', exist_ok=True)
for d in ('locks', 'temp'):
    os.makedirs(f'{out}/{d}', exist_ok=True)
with open(f'{out}/info.json', 'w') as f:
    json.dump({"version": 3, "e2ee": {"value": False, "updatedTime": 0}, "activeMasterKeyId": {"value": "", "updatedTime": 0}, "masterKeys": [], "ppk": {"value": None, "updatedTime": 0}, "appMinVersion": "3.0.0"}, f)
T = '2025-03-01T10:00:00.000Z'
ids = {}

def uid(): return uuid.UUID(int=random.getrandbits(128)).hex

def write(i, text):
    with open(f'{out}/{i}.md', 'w', encoding='utf-8') as f:
        f.write(text)

def folder(title, fid, pid):
    ids[title] = fid
    write(fid, f"{title}\n\nid: {fid}\ncreated_time: {T}\nupdated_time: {T}\nuser_created_time: {T}\nuser_updated_time: {T}\n"
          f"encryption_cipher_text: \nencryption_applied: 0\nparent_id: {pid}\nis_shared: 0\nshare_id: \nmaster_key_id: \n"
          f"icon: \nuser_data: \ndeleted_time: 0\ntype_: 2")

def note(title, body, pid):
    nid = uid(); ids[title] = nid
    parts = [title]
    if body: parts.append(body)
    parts.append(f"id: {nid}\nparent_id: {pid}\ncreated_time: {T}\nupdated_time: {T}\nis_conflict: 0\nlatitude: 0.00000000\n"
          f"longitude: 0.00000000\naltitude: 0.0000\nauthor: \nsource_url: \nis_todo: 0\ntodo_due: 0\ntodo_completed: 0\n"
          f"source: joplin-desktop\nsource_application: net.cozic.joplin-desktop\napplication_data: \norder: 0\n"
          f"user_created_time: {T}\nuser_updated_time: {T}\nencryption_cipher_text: \nencryption_applied: 0\n"
          f"markup_language: 1\nis_shared: 0\nshare_id: \nconflict_original_id: \nmaster_key_id: \nuser_data: \n"
          f"deleted_time: 0\nis_locked: 0\nextracted_resource_ids: \ntype_: 1")
    write(nid, '\n\n'.join(parts))

a, b, s, u, n = uid(), uid(), uid(), uid(), uid()
folder('Ring A', a, b)
folder('Ring B', b, a)
folder('Selbst', s, s)
folder('Unter Ring', u, a)
folder('Normal', n, '')
note('In Selbst', 'Text', s)
note('In Ring A', 'Text', a)
note('In Unter Ring', 'Text', u)
note('Riesig', 'ANFANG der großen Notiz <script>alert(1)</script>\n\n' + ('Zeile mit Text ' * 4 + '\n') * 140000, n)
note('Tiefes Zitat', '>' * 50000, n)
note('Aufgabenliste', '- [ ] eine Aufgabe mit etwas Text dazu\n' * 172000, n)
note('Klein', '# Kleine Notiz\n\nNormaler **Text**.', n)
note('Mittel', '# Mittlere Notiz\n\n' + ('Ein Absatz mit **fettem** Text und etwas mehr Inhalt dazu.\n\n' * 6000), n)  # 340 KB: button
note('Bombe', '# Bombe\n\n' + '___' * 30000 + 'x' + '___' * 30000 + '\n\n' + 'Fuelltext ' * 10000, n)  # 280 KB, quadratic
note('Gross formatiert', '# Gross\n\n' + ('Zeile mit Text dazu.\n' * 230000), n)  # 4.8 MB: over the button limit
write(uid(), 'Kein Joplin-Element: eine Datei mit Notizenamen, aber ohne Eigenschaften.\n')  # counted as unreadable
with open(os.path.join(os.path.dirname(out.rstrip('/')), 'edge-manifest.json'), 'w') as f:
    json.dump(ids, f)
