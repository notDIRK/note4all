#!/usr/bin/env python3
"""HTTP checks of 0.5 stage B, run by tests/online/check-history.sh (test users, synthetic data, config lock):
B1 version history (Nextcloud's files_versions): list, one version's text, the whole version as a document, restore
(the old text as a new current version through the conditional write; the replaced text stays in the history),
restore as a note of its own, refusals; B2 links between notes: "Linked from" below a note, notes?link=, the search
term link:, the filter "without links", the links of a large note past its first 80 KB, a shared link shows only links
from notes inside the share (no title of another note).

check-history.py --gen DIR MANIFEST   writes the synthetic notes into DIR (sync target of user 1) and their ids
env: NC, CONTAINER, DATA, MANIFEST, HELPER, GW, USER_1..2, PASS_1..2. Exit 0 = all checks pass.
"""
import base64, hashlib, hmac, http.cookiejar, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

F1, F2 = 'f1' * 16, 'f2' * 16          # notebooks "Projekt" (shared by link in the check) and "Privat"
ENCRYPTED = '231c937440404f2a892776666640f571'  # from the E2EE fixture


def item(nid, title, body, parent=F1, extra=None, t='2026-12-20T10:00:00.000Z'):
    p = {'id': nid, 'parent_id': parent, 'created_time': '2026-12-20T09:00:00.000Z', 'updated_time': t, 'is_conflict': '0',
         'latitude': '0.00000000', 'longitude': '0.00000000', 'altitude': '0.0000', 'author': '', 'source_url': '',
         'is_todo': '0', 'todo_due': '0', 'todo_completed': '0', 'source': 'joplin', 'source_application': 'net.cozic.joplin-cli',
         'application_data': '', 'order': '0', 'user_created_time': '2026-12-20T09:00:00.000Z', 'user_updated_time': t,
         'encryption_cipher_text': '', 'encryption_applied': '0', 'markup_language': '1', 'is_shared': '0', 'share_id': '',
         'conflict_original_id': '', 'master_key_id': '', 'user_data': '', 'deleted_time': '0', 'is_locked': '0',
         'extracted_resource_ids': '', 'type_': '1'}
    p.update(extra or {})
    return '\n\n'.join([title] + ([body] if body else []) + ['\n'.join(f'{k}: {v}' for k, v in p.items())])


def folder(fid, title):
    return f'{title}\n\nid: {fid}\ncreated_time: 2026-12-20T09:00:00.000Z\nupdated_time: 2026-12-20T09:00:00.000Z\n' \
        'user_created_time: 2026-12-20T09:00:00.000Z\nuser_updated_time: 2026-12-20T09:00:00.000Z\nencryption_cipher_text: \n' \
        'encryption_applied: 0\nparent_id: \nis_shared: 0\nshare_id: \nuser_data: \ndeleted_time: 0\nicon: \ntype_: 2'


IDS = {k: (c * 32) for k, c in (('A', 'a'), ('B', 'b'), ('C', 'c'), ('E', 'e'), ('T', 'd'), ('L', '1'), ('Z', '2'), ('X', '3'),
                                 ('HIDE', '4'), ('H', '5'), ('HTML', '6'), ('R', '7'), ('Q', '8'), ('A6', '9'), ('IMG', '0'))}


def png(w, h, rgb):
    import struct, zlib
    raw = b''.join(b'\x00' + bytes(rgb) * w for _ in range(h))
    c = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    return b'\x89PNG\r\n\x1a\n' + c(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + c(b'IDAT', zlib.compress(raw)) + c(b'IEND', b'')


def gen(out, manifest):
    os.makedirs(out, exist_ok=True)
    i = IDS
    w = lambda nid, s: open(f'{out}/{nid}.md', 'w', encoding='utf-8').write(s)
    w(F1, folder(F1, 'Projekt'))
    w(F2, folder(F2, 'Privat'))
    w(i['A'], item(i['A'], 'Kickoff Nordlicht', 'Der Auftakt.'))
    w(i['B'], item(i['B'], 'Besprechung', f'Siehe [Kickoff](:/{i["A"]}).'))
    w(i['C'], item(i['C'], 'Wochenplan Geheim', f'Auch [Kickoff](:/{i["A"]}).', parent=F2))
    w(i['E'], item(i['E'], 'Konfliktkopie', f'[x](:/{i["A"]})', extra={'is_conflict': '1', 'conflict_original_id': i['B']}))
    w(i['T'], item(i['T'], 'Im Papierkorb', f'[x](:/{i["A"]})', extra={'deleted_time': '1766224800000'}))
    w(i['HIDE'], item(i['HIDE'], 'Versteckte Notiz', f'[x](:/{i["A"]})'))
    # a large note (over 256 KB): its link to A comes after the first 80 KB, which the index reads as text
    w(i['L'], item(i['L'], 'Grosses Protokoll', ('Zeile mit Text ' * 20 + '\n') * 1200 + f'\nAm Ende: [Kickoff](:/{i["A"]})'))
    w(i['Z'], item(i['Z'], 'Allein', 'Ohne jeden Verweis.'))
    w(i['X'], item(i['X'], 'Selbstbezug', f'[ich](:/{i["X"]})'))   # a link to itself is no link
    w(i['R'], item(i['R'], 'Rest', 'wird bearbeitet'))
    w(i['Q'], item(i['Q'], 'Quelle', 'nur Text'))
    # A6 (browser check): an image first in a list item, an escaped "<" before a link
    rid = i['IMG']
    os.makedirs(f'{out}/.resource', exist_ok=True)
    data = png(120, 60, (40, 120, 200))
    open(f'{out}/.resource/{rid}', 'wb').write(data)
    w(rid, f'bild.png\n\nid: {rid}\nmime: image/png\nfilename: \ncreated_time: 2026-12-20T09:00:00.000Z\nupdated_time: 2026-12-20T09:00:00.000Z\n'
      'user_created_time: 2026-12-20T09:00:00.000Z\nuser_updated_time: 2026-12-20T09:00:00.000Z\nfile_extension: png\nencryption_cipher_text: \n'
      f'encryption_applied: 0\nencryption_blob_encrypted: 0\nsize: {len(data)}\nis_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: \n'
      'blob_updated_time: 0\nocr_text: \nocr_details: \nocr_status: 0\nocr_error: \nocr_driver_id: 1\nis_locked: 0\ntype_: 4')
    w(i['A6'], item(i['A6'], 'Darstellung A6', f'- ![bild](:/{rid}) Text unter dem Bild\n- zweiter Punkt\n\nSiehe \\<[https://example.org](https://example.org)\\>'))
    open(f'{out}/info.json', 'w').write('{"version":3,"e2ee":{"value":false,"updatedTime":0},"activeMasterKeyId":{"value":"","updatedTime":0},"masterKeys":[],"ppk":{"value":null,"updatedTime":0},"appMinVersion":"3.0.0"}')
    os.makedirs(f'{out}/locks', exist_ok=True)
    json.dump(IDS, open(manifest, 'w'))


if len(sys.argv) > 1 and sys.argv[1] == '--gen':
    gen(sys.argv[2], sys.argv[3])
    sys.exit(0)

NC, C, DATA = os.environ['NC'], os.environ['CONTAINER'], os.environ['DATA']
I = json.load(open(os.environ['MANIFEST']))
APP = NC + '/index.php/apps/note4all/'
ONLINE = APP + 'online/'
U = [os.environ['USER_1'], os.environ['USER_2']]
PW = {U[0]: os.environ['PASS_1'], U[1]: os.environ['PASS_2']}
fails = checks = 0
H = {'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'}


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'))
    if not ok:
        fails += 1


def dexec(*cmd, user=None):
    return subprocess.run(['docker', 'exec'] + (['-u', user] if user else []) + [C] + list(cmd), capture_output=True, text=True).stdout


def occ(*args):
    return dexec('php', 'occ', *args, user='www-data')


def disk(nid, uid=None):
    r = subprocess.run(['docker', 'exec', C, 'cat', f'{DATA}/{uid or U[0]}/files/Joplin/{nid}.md'], capture_output=True)
    return r.stdout.decode('utf-8') if r.returncode == 0 else ''


def files(uid=None):
    return set(dexec('sh', '-c', f'ls {DATA}/{uid or U[0]}/files/Joplin').split())


def parse(s):
    """Title and body of a Joplin item (as BaseItem.unserialize)."""
    lines = s.split('\n')
    for k in range(len(lines) - 1, -1, -1):
        if lines[k].strip() == '':
            b = lines[:k]
            return (b[0] if b else ''), '\n'.join(b[2:])
    return '', ''


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class S:
    def __init__(self, user=None):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())
        if user:
            page = self.req(NC + '/index.php/login')[2].decode()
            tok = re.search(r'data-requesttoken="([^"]+)"', page).group(1)
            st, h, _ = self.req(NC + '/index.php/login', data=urllib.parse.urlencode({'user': user, 'password': PW[user], 'requesttoken': tok}).encode(), headers={'Origin': NC})
            assert st == 303 and 'login' not in h.get('Location', ''), (user, st)

    def req(self, url, data=None, headers=None, method=None):
        r = urllib.request.Request(url, data=data, headers=headers or {}, method=method)
        try:
            with self.op.open(r, timeout=120) as resp:
                return resp.status, resp.headers, resp.read()
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read()

    def api(self, path, headers=None):
        st, h, b = self.req(ONLINE + path, headers=H if headers is None else headers)
        try:
            return st, json.loads(b)
        except ValueError:
            return st, {}

    def post(self, path, data, token=True):
        h = dict(H, **{'Content-Type': 'application/json'})
        if token:
            h['requesttoken'] = json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']
        st, _, b = self.req(ONLINE + path, data=json.dumps(data).encode(), headers=h, method='POST')
        try:
            return st, json.loads(b)
        except ValueError:
            return st, {}

    def doc(self, nid, query=''):
        st, h, b = self.req(ONLINE + f'note/{nid}' + query)
        return st, h, b.decode('utf-8', 'replace')

    def notes(self, **q):
        st, j = self.api('api/notes?' + urllib.parse.urlencode(q))
        return st, [n['id'] for n in j.get('notes', [])], j


def dav_put(nid, content, mtime):
    """A Joplin client's upload: WebDAV PUT; Nextcloud keeps the replaced file as a version (its mtime: X-OC-Mtime)."""
    auth = 'Basic ' + base64.b64encode(f'{U[0]}:{PW[U[0]]}'.encode()).decode()
    r = urllib.request.Request(NC + f'/remote.php/dav/files/{U[0]}/Joplin/{nid}.md', data=content.encode(), method='PUT',
                               headers={'Authorization': auth, 'X-OC-Mtime': str(mtime), 'Content-Type': 'text/markdown'})
    try:
        with urllib.request.urlopen(r, timeout=60) as resp:
            return resp.status
    except urllib.error.HTTPError as e:
        return e.code


def settle(fn, tries=40):
    for _ in range(tries):
        if fn():
            return True
        time.sleep(0.5)
    return False


u1, u2 = S(U[0]), S(U[1])
A, B, Cn, E, T, L, Z, X, HIDE, HN, HTML, R, Q = (I[k] for k in ('A', 'B', 'C', 'E', 'T', 'L', 'Z', 'X', 'HIDE', 'H', 'HTML', 'R', 'Q'))
st, _ = u1.post('api/prefs', {'hiddenNotes': [HIDE]})
check('setup: a hidden note (prefs)', st == 200, str(st))
settle(lambda: 'building' not in u1.api('api/tree')[1])
st, tree = u1.api('api/tree')
check('setup: index built', st == 200 and 'building' not in tree, str(tree)[:200])

# ================= B2: links between notes =================
st, h, d = u1.doc(A)
sec = re.search(r'<section class="n4a-bl" id="n4a-backlinks">(.*?)</section>', d, re.S)
check('linked from: a section below the note', st == 200 and sec is not None, d[-600:])
s = sec.group(1) if sec else ''
check('linked from: count and the notes that link (also the large note: its link after 80 KB)',
      'Linked from (3)' in s and 'Besprechung' in s and 'Wochenplan Geheim' in s and 'Grosses Protokoll' in s, s[:500])
check('linked from: no conflict copy, no note in the trash, no hidden note', not re.search('Konfliktkopie|Papierkorb|Versteckte', s), s[:500])
check('linked from: links open the note in the online view (out of the frame)', f'#note={B}"' in s and 'target="_top"' in s, s[:300])
check('linked from: with the notebook', 'Projekt' in s and 'Privat' in s, s[:500])
check('linked from: a hint with the search term', 'link:&quot;Kickoff Nordlicht&quot;' in s, s[-300:])
st, h, d = u1.doc(Z)
check('linked from: none, no section', st == 200 and 'n4a-backlinks' not in d)
st, h, d = u1.doc(X)
check('linked from: a link to itself is none', st == 200 and 'n4a-backlinks' not in d)
st, ids, _ = u1.notes(link=A)
check('notes?link=: the notes that link to it', st == 200 and set(ids) == {B, Cn, L}, f'{st} {ids}')
st, ids, _ = u1.notes(link='zz')
check('notes?link= malformed: 400', st == 400, str(st))
st, ids, _ = u1.notes(q='link:"kickoff nordlicht"')
check('search link:"…": the notes linking to a note with that title', st == 200 and set(ids) == {B, Cn, L}, f'{st} {ids}')
st, ids, _ = u1.notes(q='link:nordlicht Besprechung')
check('search link: with a word', st == 200 and ids == [B], f'{st} {ids}')
st, ids, _ = u1.notes(q=f'link:{A}')
check('search link:<id>', st == 200 and set(ids) == {B, Cn, L}, f'{st} {ids}')
st, ids, _ = u1.notes(q='link:"Versteckte Notiz"')
check('search link: never through a hidden note', st == 200 and ids == [], f'{st} {ids}')
st, ids, _ = u1.notes(view='unlinked')
check('without links: the lone notes, not those in a link (source or target), not the hidden one',
      st == 200 and Z in ids and X in ids and not {A, B, Cn, L, HIDE} & set(ids), f'{st} {ids}')
st, tree = u1.api('api/tree')
check('tree: count of notes without links', tree.get('unlinked') == len(u1.notes(view='unlinked')[1]), f'{tree.get("unlinked")}')

# a shared link of the notebook "Projekt" (A, B, L inside; C in "Privat" outside): only links from inside the share
def helper(**a):
    out = subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', os.environ['HELPER'], json.dumps(a)], capture_output=True, text=True)
    return json.loads(out.stdout.strip().splitlines()[-1])


r = helper(op='create', uid=U[0], kind='folder', item=F1, days=5)
check('share: link of the notebook created', 'ok' in r, str(r)[:200])
tok = r.get('ok', {}).get('token', '')
th = hashlib.sha256(tok.encode()).hexdigest()
ref = lambda nid: hmac.new(th.encode(), nid.encode(), 'sha256').hexdigest()[:16]
occ('security:bruteforce:reset', os.environ['GW'])
st, _, page = S().req(APP + f's/{tok}/n/{ref(A)}')
page = page.decode('utf-8', 'replace')
occ('security:bruteforce:reset', os.environ['GW'])
sec = re.search(r'<section class="n4a-bl" id="n4a-backlinks">(.*?)</section>', page, re.S)
s = sec.group(1) if sec else ''
check('share: "linked from" with the notes inside the share', st == 200 and 'Besprechung' in s and 'Grosses Protokoll' in s and 'Linked from (2)' in s, f'{st} {s[:400]}')
check('share: no title of a note outside the share (nor its notebook)', 'Wochenplan Geheim' not in page and 'Privat' not in page and Cn not in page, s[:400])
check('share: links stay in the share', f'/s/{tok}/n/{ref(B)}' in s and '#note=' not in s, s[:300])

# an index of 0.4 (links of a large note from its first 80 KB only, no mark 'lf'): at the next change of the sync
# folder the large note is read again, its link counts (no rebuild of the whole index)
OLD = r'''$f = glob($argv[1] . "/appdata_*/note4all/online/" . hash("sha256", $argv[2]) . ".idx")[0];
$i = unserialize(gzdecode(file_get_contents($f)), ["allowed_classes" => false]);
unset($i["items"][$argv[3]]["lf"], $i["items"][$argv[3]]["l"]);
file_put_contents($f, gzencode(serialize($i), 1)); echo "ok";'''
check('setup: index as 0.4 left it (large note without its links)', dexec('php', '-r', OLD, DATA, U[0], L, user='www-data') == 'ok')
occ('files:scan-app-data', 'note4all')
st, ids, _ = u1.notes(link=A)
check('0.4 index, folder unchanged: the large note is not counted yet (the documented gap)', st == 200 and set(ids) == {B, Cn}, f'{st} {ids}')
check('0.4 index: a change of the sync folder', dav_put(Q, item(Q, 'Quelle', 'nur Text, neu'), 1766300000) in (201, 204))
check('0.4 index: after the change the large note is read again and counted', settle(lambda: set(u1.notes(link=A)[1]) == {B, Cn, L}), str(u1.notes(link=A)[1]))

# ================= B1: version history =================
# three states of note H, uploaded as a Joplin client does: v1 (Markdown), v2, v3 (current)
v1 = item(HN, 'Plan erste Fassung', 'Zeile eins\nZeile zwei', t='2026-12-20T10:00:00.000Z')
v2 = item(HN, 'Plan zweite Fassung', 'Zeile eins\nZeile zwei geaendert', t='2026-12-21T10:00:00.000Z')
v3 = item(HN, 'Plan dritte Fassung', 'Zeile eins\nneu', t='2026-12-22T10:00:00.000Z')
codes = [dav_put(HN, v, m) for v, m in ((v1, 1766224800), (v2, 1766311200), (v3, 1766397600))]
check('setup: three uploads of note H', all(c in (201, 204) for c in codes), str(codes))
st, j = u1.api(f'api/note/{HN}/versions')
vs = j.get('versions', [])
check('versions: list, newest first, current first', st == 200 and j.get('available') is True and len(vs) == 3 and vs[0]['current']
      and [v['time'] for v in vs] == [1766397600, 1766311200, 1766224800], f'{st} {j}')
check('versions: sizes', [v['size'] for v in vs] == [len(v3.encode()), len(v2.encode()), len(v1.encode())], str(vs))
old = vs[2]['rev'] if len(vs) == 3 else 'x'
st, j = u1.api(f'api/note/{HN}/versions/{old}')
check('version: the old title and text, the current ones with their version token', st == 200 and j.get('title') == 'Plan erste Fassung'
      and j.get('body') == 'Zeile eins\nZeile zwei' and j['current']['title'] == 'Plan dritte Fassung'
      and re.fullmatch(r'[^:]+:[0-9a-f]{64}', j['current'].get('ver', '')) is not None and j['current']['ver'].endswith(hashlib.sha256(v3.encode()).hexdigest()), f'{st} {str(j)[:300]}')
ver = j.get('current', {}).get('ver', '')
st, h, d = u1.doc(HN, f'?version={old}')
check('whole version: rendered as a note document with its policy', st == 200 and 'Zeile zwei' in d and 'Plan dritte' not in d
      and "default-src 'none'" in h.get('Content-Security-Policy', ''), f'{st} {d[:200]}')
check('whole version: no "linked from" block', 'n4a-backlinks' not in d)
# the changes, formatted (0.5): blocks rendered like the note, removed and added ones marked, in the note document's policy
st, h, d = u1.doc(HN, f'?version={old}&diff=1')
dd = re.search(r'<div class="n4a-ddel">(.*?)</div>', d, re.S)
da = re.search(r'<div class="n4a-dadd">(.*?)</div>', d, re.S)
check('changes formatted: the removed block rendered and marked (also said: "Removed since")', st == 200 and dd is not None and '<p>' in dd.group(1)
      and 'Zeile zwei' in dd.group(1) and 'n4a-vh' in dd.group(1), f'{st} {d[-500:]}')
check('changes formatted: the added block rendered and marked', da is not None and 'neu' in da.group(1) and 'Zeile zwei' not in da.group(1), d[-500:])
check('changes formatted: the old title named, no Markdown source, the policy of a note', 'Plan erste Fassung' in d and 'n4a-dtitle' in d
      and "script-src 'none'" in h.get('Content-Security-Policy', ''), d[:300])
st, h, d = u1.doc(HN, '?diff=1')
check('diff=1 without a version: the note as usual', st == 200 and 'class="n4a-dadd' not in d and 'neu' in d, d[:200])
# the copy's title in the browser's time zone (the list shows the times in it), with seconds
st, j = u1.api(f'api/note/{HN}/versions/{old}?tz=Europe%2FBerlin')
st2, j2 = u1.api(f'api/note/{HN}/versions/{old}?tz=Mars%2FOlympus')
check('copy title: in the time zone asked for (10:00 UTC = 11:00:00 in Berlin), unknown zone = UTC', '11:00:00' in j.get('copyTitle', '')
      and '10:00:00' in j2.get('copyTitle', ''), f"{j.get('copyTitle')} | {j2.get('copyTitle')}")
for name, path, want in (('unknown revision', f'api/note/{HN}/versions/999', 404), ('revision with a slash', f'api/note/{HN}/versions/..%2F1', 404),
                         ('note of nobody', 'api/note/' + 'f' * 32 + '/versions', 404), ('encrypted note', f'api/note/{ENCRYPTED}/versions', 403),
                         ('encrypted note, a version', f'api/note/{ENCRYPTED}/versions/1', 403)):
    st, j = u1.api(path)
    check(f'versions: {name}: {want}', st == want, f'{st} {j}')
st, j = u1.api(f'api/note/{HN}/versions', headers={'Sec-Fetch-Site': 'same-origin'})
check('versions without X-Note4ALL: 412', st == 412, str(st))
st, j = S().api(f'api/note/{HN}/versions')
check('versions without login: 401', st == 401, str(st))
st, j = u2.api(f'api/note/{HN}/versions')
check("versions of another user's note: 404", st == 404, f'{st} {j}')
st, _, d = u1.doc(HN, '?version=999')
check('whole version, unknown revision: 404', st == 404, str(st))

# restore: refusals first, nothing written
before, nfiles = disk(HN), files()
for name, data, token, want in (('without CSRF token', {'rev': old, 'ver': ver, 'copy': False}, False, (403, 412)),
                                ('malformed revision', {'rev': '../1', 'ver': ver, 'copy': False}, True, (400,)),
                                ('the current revision', {'rev': vs[0]['rev'] if vs else 'x', 'ver': ver, 'copy': False}, True, (400,)),
                                ('"current"', {'rev': 'current', 'ver': ver, 'copy': False}, True, (400,)),
                                ('without a version token', {'rev': old, 'copy': False}, True, (400,)),
                                ('copy not a boolean', {'rev': old, 'ver': ver, 'copy': 'yes'}, True, (400,)),
                                ('unknown revision', {'rev': '999', 'ver': ver, 'copy': False}, True, (404,))):
    st, j = u1.post(f'api/note/{HN}/restore', data, token=token)
    check(f'restore {name}: {want}', st in want, f'{st} {j}')
st, j = u2.post(f'api/note/{HN}/restore', {'rev': old, 'ver': ver, 'copy': False})
check("restore of another user's note: 404", st == 404, f'{st} {j}')
st, j = u1.post(f'api/note/{ENCRYPTED}/restore', {'rev': '1', 'ver': ver, 'copy': False})
check('restore of an encrypted note: refused', st in (403, 404), f'{st} {j}')
check('refused restores changed nothing, created nothing', disk(HN) == before and files() == nfiles)
# edit switched off: reading versions still works, restoring is refused
# (Nextcloud caches app config for a few seconds: wait on the read-only source route, never on a restore)
occ('config:app:set', 'note4all', 'edit_enabled', '--value=no')
check('edit off: settled', settle(lambda: u1.api(f'api/note/{HN}/source')[0] == 403))
st, j = u1.post(f'api/note/{HN}/restore', {'rev': old, 'ver': ver, 'copy': False})
check('edit off: restore refused (disabled)', (st, j) == (403, {'reason': 'disabled'}), f'{st} {j}')
st, j = u1.post(f'api/note/{HN}/restore', {'rev': old, 'copy': True})
check('edit off: restore as a note of its own refused (disabled)', (st, j) == (403, {'reason': 'disabled'}), f'{st} {j}')
check('edit off: versions still listed (read only)', u1.api(f'api/note/{HN}/versions')[0] == 200)
occ('config:app:delete', 'note4all', 'edit_enabled')
check('edit on again: settled', settle(lambda: u1.api(f'api/note/{HN}/source')[0] == 200))
check('edit off: nothing written', disk(HN) == before and files() == nfiles)

# a stale version token (changed meanwhile): the old text as a conflict copy, the note untouched
st, j = u1.post(f'api/note/{HN}/restore', {'rev': old, 'ver': 'abc:' + '0' * 64, 'copy': False})
cid = j.get('copyId', '')
check('restore, changed meanwhile: 409 conflict copy, the note untouched', st == 409 and j.get('conflict') is True and disk(HN) == before, f'{st} {j}')
check('restore, changed meanwhile: the copy holds the old text', parse(disk(cid))[1] == 'Zeile eins\nZeile zwei' if cid else False, cid)
# as a note of its own
st, j = u1.post(f'api/note/{HN}/restore', {'rev': old, 'copy': True})
oid = j.get('copyId', '')
ot = parse(disk(oid)) if oid else ('', '')
check('restore as a note of its own: a new note "<title> (version of <date>)" with the old text', st == 200 and j.get('copied') is True
      and ot[1] == 'Zeile eins\nZeile zwei' and ot[0].startswith('Plan erste Fassung (version of ') and j.get('copyTitle') == ot[0], f'{st} {j} {ot}')
check('restore as a note of its own: the note untouched', disk(HN) == before)
check('restore as a note of its own: in the same notebook', f'parent_id: {F1}' in disk(oid) if oid else False)
# restore proper
st, j = u1.post(f'api/note/{HN}/restore', {'rev': old, 'ver': ver, 'copy': False})
now = disk(HN)
t, b = parse(now)
check('restore: 200 with the new version token', st == 200 and j.get('ok') is True and j.get('ver', '').endswith(hashlib.sha256(now.encode()).hexdigest()), f'{st} {j}')
check('restore: the old title and text are the current note', t == 'Plan erste Fassung' and b == 'Zeile eins\nZeile zwei', f'{t!r} {b!r}')
check('restore: same id and notebook, updated_time new', f'id: {HN}' in now and f'parent_id: {F1}' in now and 'updated_time: 2026-12-22' not in now, now[-900:])
st, j = u1.api(f'api/note/{HN}/versions')
vs2 = j.get('versions', [])
check('restore: the replaced text stays in the history (one version more)', st == 200 and len(vs2) == 4, f'{st} {vs2}')
prev = [v for v in vs2 if not v['current'] and v['size'] == len(v3.encode())]
st, j = u1.api(f'api/note/{HN}/versions/{prev[0]["rev"]}') if prev else (0, {})
check('restore: the replaced version reads back as it was', st == 200 and j.get('title') == 'Plan dritte Fassung' and j.get('body') == 'Zeile eins\nneu', f'{st} {str(j)[:200]}')
# the restored file is a sync item Joplin reads (round trip with the app's parser)
SYNC = r'''require "/var/www/html/custom_apps/note4all/lib/Online/SyncItem.php"; echo json_encode(\OCA\Note4All\Online\SyncItem::parse(file_get_contents($argv[1])));'''
it = json.loads(dexec('php', '-r', SYNC, f'{DATA}/{U[0]}/files/Joplin/{HN}.md') or 'null')
check('restore: the file parses as this note', it is not None and it.get('id') == HN and it.get('title') == 'Plan erste Fassung', str(it)[:200])

# a large earlier version shown whole: its "Show formatted" link keeps the version (else the frame would show now)
big = item(R, 'Gross alt', ('alte Zeile ' * 30 + '\n') * 1000)
codes = [dav_put(R, v, m) for v, m in ((big, 1766224800), (item(R, 'Rest neu', 'klein'), 1766311200))]
st, j = u1.api(f'api/note/{R}/versions')
rv = [v for v in j.get('versions', []) if not v['current'] and v['size'] == len(big.encode())]
st, h, d = u1.doc(R, f'?version={rv[0]["rev"]}') if rv else (0, {}, '')
m = re.search(r'class="n4a-fmt" href="([^"]+)"', d)
check('whole large version: "Show formatted" keeps the version', st == 200 and m is not None and f'version={rv[0]["rev"]}' in m.group(1).replace('&amp;', '&')
      and 'formatted=1' in m.group(1), f'{codes} {st} {m.group(1) if m else d[:200]}')
st, h, d = u1.doc(R, f'?version={rv[0]["rev"]}&formatted=1') if rv else (0, {}, '')
check('whole large version, formatted: still the old text', st == 200 and 'alte Zeile' in d and 'klein' not in d, d[:200])

# an HTML version cannot be restored (the editor writes Markdown only)
h1 = item(HTML, 'Html alt', '<p>alt</p>', extra={'markup_language': '2'})
h2 = item(HTML, 'Html neu', 'jetzt Markdown')
codes = [dav_put(HTML, v, m) for v, m in ((h1, 1766224800), (h2, 1766311200))]
st, j = u1.api(f'api/note/{HTML}/versions')
hv = [v for v in j.get('versions', []) if not v['current']]
st, j = u1.api(f'api/note/{HTML}/versions/{hv[0]["rev"]}') if hv else (0, {})
hver = j.get('current', {}).get('ver', '')
b0 = disk(HTML)
st, j = u1.post(f'api/note/{HTML}/restore', {'rev': hv[0]['rev'] if hv else 'x', 'ver': hver, 'copy': False})
check('restore of an HTML version: 403 html, nothing written', st == 403 and j.get('reason') == 'html' and disk(HTML) == b0, f'{codes} {st} {j}')

# Nextcloud keeps no versions (files_versions off for the instance): the list says so, restore is not possible
occ('app:disable', 'files_versions')
try:
    ok = settle(lambda: u1.api(f'api/note/{HN}/versions') == (200, {'available': False, 'versions': []}))
    check('versions off: {available: false}', ok, str(u1.api(f'api/note/{HN}/versions')))
    st, j = u1.post(f'api/note/{HN}/restore', {'rev': old, 'ver': ver, 'copy': False})
    check('versions off: restore refused (403 off)', st == 403 and j.get('reason') == 'off', f'{st} {j}')
finally:
    occ('app:enable', 'files_versions')
check('versions on again', settle(lambda: u1.api(f'api/note/{HN}/versions')[1].get('available') is True))

print(f'{checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
