#!/usr/bin/env python3
"""HTTP checks of the write types of 0.5 stage C (run by tests/online/check-write.sh; synthetic data only).

Every write is checked on the server's disk as Joplin reads it (port of BaseItem.unserialize) and against the
checksums of all other files of the sync folder (nothing else may change): create notes and notebooks (C1), move notes
and notebooks, no cycles (C2), tags (C3), attachments with and without photo data, refused types and sizes, the image
info line, removing a link (C4), the trash and restoring (C5); the protection of every route (header, same origin, CSRF
token, login, the admin switch, E2EE, another user's ids).
env: NC, CONTAINER, DATA, USER_1..3, PASS_1..3, JOPLIN (optional: the Joplin terminal app's main.js; then the export is
imported by Joplin). Exit 0 = all pass.
"""
import http.cookiejar, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

NC = os.environ['NC']
C = os.environ['CONTAINER']
DATA = os.environ['DATA']
U = [os.environ[f'USER_{i}'] for i in (1, 2, 3)]
PW = {U[i]: os.environ[f'PASS_{i + 1}'] for i in range(3)}
ONLINE = NC + '/index.php/apps/note4all/online/'
fails = 0
checks = 0
# the fixture (Joplin CLI 3.7.4)
NOTE_MD = None  # "Echte Notiz Markdown"
BOOK_TOP = None
BOOK_SUB = None


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {str(detail)[:300]}'), flush=True)
    if not ok:
        fails += 1
    return ok


def dexec(*cmd, input_=None):
    return subprocess.run(['docker', 'exec', '-i', C] + list(cmd), capture_output=True, input=input_)


def occ(*args):
    return subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', 'occ'] + list(args), capture_output=True, text=True).stdout


def root(uid):
    return f'{DATA}/{uid}/files/Joplin'


def disk(uid, name):
    r = dexec('cat', f'{root(uid)}/{name}')
    return r.stdout if r.returncode == 0 else None


def text(uid, nid):
    b = disk(uid, nid + '.md')
    return b.decode('utf-8') if b is not None else None


def sums(uid):
    """sha256 of every file of the sync folder (path relative to it)."""
    r = dexec('sh', '-c', f'cd {root(uid)} && find . -type f -exec sha256sum {{}} +')
    out = {}
    for line in r.stdout.decode().splitlines():
        h, p = line.split('  ', 1)
        out[p[2:]] = h
    return out


def joplin_read(content):
    """Port of Joplin's BaseItem.unserialize(): title, body, props."""
    if content is None:
        return None
    lines = content.split('\n')
    out, body = {}, []
    for i in range(len(lines) - 1, -1, -1):
        line = lines[i].strip()
        if line == '':
            body = lines[:i]
            break
        p = line.index(':')
        out[line[:p].strip()] = line[p + 1:].strip()
    return {'title': body[0] if body else '', 'body': '\n'.join(body[2:]), 'props': out}


def items(uid):
    out = {}
    for name in sums(uid):
        if re.fullmatch(r'[0-9a-f]{32}\.md', name):
            out[name[:32]] = joplin_read(text(uid, name[:32]))
    return out


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class S:
    def __init__(self, user=None):
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())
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

    def token(self):
        return json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']

    def post(self, path, data=None, raw=None, ctype='application/json', token=True, header=True, site='same-origin', query=None):
        h = {'Content-Type': ctype, 'Sec-Fetch-Site': site}
        if header: h['X-Note4ALL'] = '1'
        if token: h['requesttoken'] = self.token()
        url = ONLINE + 'api/' + path + ('?' + urllib.parse.urlencode(query) if query else '')
        st, hd, body = self.req(url, data=raw if raw is not None else json.dumps(data or {}).encode(), headers=h, method='POST')
        try:
            return st, json.loads(body)
        except ValueError:
            return st, {}

    def get(self, path):
        st, hd, body = self.req(ONLINE + path, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})
        return st, hd, body

    def json(self, path):
        st, _, body = self.get('api/' + path)
        try:
            return st, json.loads(body)
        except ValueError:
            return st, {}


def settle(fn, want, tries=40):
    for _ in range(tries):
        if fn() == want:
            return True
        time.sleep(0.5)
    return False


def unchanged(uid, before, touched, name):
    """Every file not in `touched` (names relative to the sync folder) is byte for byte as before."""
    now = sums(uid)
    changed = sorted(p for p in set(before) | set(now) if before.get(p) != now.get(p) and p not in touched)
    return check(name + ': no other file changed', changed == [], changed)


def jpeg_with_exif():
    return open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '../share/fixtures/geo/geo.jpg'), 'rb').read()


s = S(U[0])
s2 = S(U[1])
s3 = S(U[2])
anon = S()
u1 = U[0]
it = items(u1)
BOOK_TOP = next(i for i, x in it.items() if x['props'].get('type_') == '2' and x['title'] == 'Echt Oben')
BOOK_SUB = next(i for i, x in it.items() if x['props'].get('type_') == '2' and x['title'] == 'Echt Unter')
TRASHED = next(i for i, x in it.items() if x['title'] == 'Echt geloescht')
TAG = next(i for i, x in it.items() if x['props'].get('type_') == '5')
HTML = next(i for i, x in it.items() if x['title'] == 'Echte HTML-Notiz')
NOTE_MD = next(i for i, x in it.items() if x['title'] == 'Echte Notiz Markdown')
s.json('tree')  # the index of the fixture

# ---- protection of every route ----
print('--- protection')
ROUTES = [('create/note', {'folder': BOOK_TOP, 'title': 'x', 'body': ''}), ('create/folder', {'parent': '', 'title': 'x'}),
          (f'note/{NOTE_MD}/move', {'folder': BOOK_SUB}), (f'folder/{BOOK_SUB}/move', {'parent': ''}),
          (f'note/{NOTE_MD}/tags', {'create': 'x'}), (f'note/{NOTE_MD}/unlink', {'resource': TAG}),
          (f'note/{NOTE_MD}/trash', {}), (f'folder/{BOOK_SUB}/trash', {}), (f'note/{TRASHED}/untrash', {}), (f'folder/{BOOK_SUB}/untrash', {}),
          (f'folder/{BOOK_SUB}/rename', {'title': 'x', 'from': 'Echt Unter'}), ('trash/restore', {'time': '1766224800000'}),
          (f'folder/{BOOK_SUB}/marks', {'color': 'red'}), (f'note/{NOTE_MD}/marks', {'pin': True}),
          ('bulk', {'action': 'trash', 'items': [{'type': 'note', 'id': NOTE_MD}]})]
before = sums(u1)
for path, data in ROUTES:
    st, _ = s.post(path, data, header=False)
    check(f'{path}: without the X-Note4ALL header 412', st == 412, st)
    st, _ = s.post(path, data, site='cross-site')
    check(f'{path}: cross-site 403', st == 403, st)
    st, _ = s.post(path, data, token=False)
    check(f'{path}: without the CSRF token refused (412)', st == 412, st)
    st, _ = anon.post(path, data)
    check(f'{path}: without login 401', st == 401, st)
st, _ = s.post(f'note/{NOTE_MD}/attach', raw=b'x', ctype='application/octet-stream', token=False, query={'name': 'a.txt'})
check('attach: without the CSRF token refused (412)', st == 412, st)
st, _ = s.json('trash')
check('trash list: 200 for the owner', st == 200, st)
st, _ = anon.json('trash')
check('trash list: 401 without login', st == 401, st)
occ('config:app:set', 'note4all', 'edit_enabled', '--value=no')
check('switch off: settles (Nextcloud keeps app config in APCu for a few seconds)', settle(lambda: (lambda r: (r[0], r[1].get('reason')))(s.post('create/folder', {'parent': 'a' * 32, 'title': 'x'})), (403, 'disabled')))
for path, data in ROUTES:
    st, j = s.post(path, data)
    check(f'{path}: admin switch off: 403 disabled', st == 403 and j.get('reason') == 'disabled', f'{st} {j}')
st, j = s.post(f'note/{NOTE_MD}/attach', raw=b'hello', ctype='application/octet-stream', query={'name': 'a.txt', 'keep': '1'})
check('attach: admin switch off: 403 disabled', st == 403 and j.get('reason') == 'disabled', f'{st} {j}')
occ('config:app:delete', 'note4all', 'edit_enabled')
check('switch on again: settles', settle(lambda: (lambda r: (r[0], r[1].get('reason')))(s.post('create/folder', {'parent': 'a' * 32, 'title': 'x'})), (403, 'notfolder')))
for path, data in ROUTES:
    st, j = s2.post(path, data)
    check(f'{path}: E2EE target: refused', st in (403, 404) and (st == 404 or j.get('reason') == 'e2ee'), f'{st} {j}')
for path, data in ROUTES:
    st, j = s3.post(path, {**data, **({'folder': BOOK_TOP} if 'folder' in data else {})})
    # user 3 has the same fixture ids in its own folder: it changes only its own files, never user 1's
unchanged(u1, before, set(), 'protection (refused requests, another user)')

# ---- C1 create ----
print('--- C1 create')
before = sums(u1)
st, j = s.post('create/note', {'folder': BOOK_TOP, 'title': 'Neu online ÄÖÜ', 'body': 'Erste Zeile\n\n- [ ] Aufgabe'})
NEW = j.get('id', '')
check('create note: 200 with id and ver', st == 200 and re.fullmatch(r'[0-9a-f]{32}', NEW) and ':' in j.get('ver', ''), f'{st} {j}')
n = joplin_read(text(u1, NEW))
check('create note: file as Joplin reads it', n and n['title'] == 'Neu online ÄÖÜ' and n['body'] == 'Erste Zeile\n\n- [ ] Aufgabe'
      and n['props'].get('parent_id') == BOOK_TOP and n['props'].get('type_') == '1' and n['props'].get('is_conflict') == '0'
      and n['props'].get('deleted_time') == '0' and n['props'].get('id') == NEW, n)
unchanged(u1, before, {NEW + '.md'}, 'create note')
st, src = s.json(f'note/{NEW}/source')
check('create note: opens for editing with the same ver', st == 200 and src.get('ver') == j.get('ver'), f'{st} {src}')
tok = s.token()
st2, _, b = s.req(ONLINE + f'api/note/{NEW}', data=json.dumps({'title': 'Neu online ÄÖÜ', 'body': 'geändert', 'ver': j.get('ver')}).encode(),
                  headers={'Content-Type': 'application/json', 'Sec-Fetch-Site': 'same-origin', 'X-Note4ALL': '1', 'requesttoken': tok}, method='POST')
check('create note: the next save with that ver works', st2 == 200 and joplin_read(text(u1, NEW))['body'] == 'geändert', st2)
for bad in ({'folder': 'x', 'title': 't'}, {'folder': BOOK_TOP, 'title': 1}, {'title': 't'}):
    st, _ = s.post('create/note', bad)
    check(f'create note: bad input 400 {list(bad)}', st == 400, st)
before = sums(u1)
st, j = s.post('create/note', {'folder': NOTE_MD, 'title': 't', 'body': ''})
check('create note: into a note id: 403 notfolder', st == 403 and j.get('reason') == 'notfolder', f'{st} {j}')
st, j = s.post('create/note', {'folder': 'a' * 32, 'title': 't', 'body': ''})
check('create note: unknown notebook: 403 notfolder', st == 403 and j.get('reason') == 'notfolder', f'{st} {j}')
unchanged(u1, before, set(), 'refused creates')
st, j = s.post('create/folder', {'parent': '', 'title': '  Messe 2027 '})
TOPF = j.get('id', '')
f = joplin_read(text(u1, TOPF)) if TOPF else None
check('create notebook at the top: title trimmed, type 2, no parent', st == 200 and f and f['title'] == 'Messe 2027'
      and f['props'].get('type_') == '2' and f['props'].get('parent_id') == '' and j.get('title') == 'Messe 2027', f'{st} {j} {f}')
st, j = s.post('create/folder', {'parent': TOPF, 'title': 'Stand'})
SUBF = j.get('id', '')
check('create sub-notebook', st == 200 and joplin_read(text(u1, SUBF))['props'].get('parent_id') == TOPF, f'{st} {j}')
for bad in ({'parent': '', 'title': ''}, {'parent': '', 'title': 'a\nb'}, {'parent': 'x', 'title': 't'}, {'parent': '', 'title': 'x' * 201}):
    st, _ = s.post('create/folder', bad)
    check(f'create notebook: bad input 400 ({repr(bad["title"])[:12]})', st == 400, st)

# ---- C2 move ----
print('--- C2 move')
before = sums(u1)
old = text(u1, NEW)
_, src_mv = s.json(f'note/{NEW}/source')
st, j = s.post(f'note/{NEW}/move', {'folder': SUBF})
check('move note: prev = the version before the move (an open editor checks it is its own)', j.get('prev') == src_mv.get('ver') and j.get('prev') != j.get('ver'), f'{j} {src_mv.get("ver")}')
m = joplin_read(text(u1, NEW))
check('move note: 200, from = the old notebook, the new version (for an open editor)', st == 200 and j.get('from') == BOOK_TOP
      and isinstance(j.get('ver'), str) and len(j['ver']) > 8, f'{st} {j}')
check('move note: parent_id changed, title/text/user_updated_time as before', m['props']['parent_id'] == SUBF and m['title'] == joplin_read(old)['title']
      and m['body'] == joplin_read(old)['body'] and m['props']['user_updated_time'] == joplin_read(old)['props']['user_updated_time'], m)
check('move note: only parent_id and updated_time lines differ', sorted(set(text(u1, NEW).split('\n')) ^ set(old.split('\n'))).__len__() == 4)
unchanged(u1, before, {NEW + '.md'}, 'move note')
st, j = s.post(f'note/{NEW}/move', {'folder': BOOK_TOP})
check('move note back (undo)', st == 200 and joplin_read(text(u1, NEW))['props']['parent_id'] == BOOK_TOP, f'{st} {j}')
before = sums(u1)
st, j = s.post(f'folder/{TOPF}/move', {'parent': SUBF})
check('move notebook below its own sub-notebook: 403 cycle', st == 403 and j.get('reason') == 'cycle', f'{st} {j}')
st, j = s.post(f'folder/{TOPF}/move', {'parent': TOPF})
check('move notebook below itself: 403 cycle', st == 403 and j.get('reason') == 'cycle', f'{st} {j}')
st, j = s.post(f'note/{NEW}/move', {'folder': NEW})
check('move note into a note: 403 notfolder', st == 403 and j.get('reason') == 'notfolder', f'{st} {j}')
unchanged(u1, before, set(), 'refused moves')
st, j = s.post(f'folder/{SUBF}/move', {'parent': ''})
check('move notebook to the top', st == 200 and j.get('from') == TOPF and joplin_read(text(u1, SUBF))['props']['parent_id'] == '', f'{st} {j}')
st, j = s.post(f'folder/{SUBF}/move', {'parent': TOPF})
check('move notebook below another', st == 200 and joplin_read(text(u1, SUBF))['props']['parent_id'] == TOPF, f'{st} {j}')

# ---- E rename a notebook (0.5 E) ----
print('--- E rename')
s.json('tree')
before = sums(u1)
old = text(u1, TOPF)
st, j = s.post(f'folder/{TOPF}/rename', {'title': '  Messe 2028 · Ä ', 'from': 'Messe 2027'})
rn = joplin_read(text(u1, TOPF))
check('rename notebook: 200, the old and the new name (for undo)', st == 200 and j.get('from') == 'Messe 2027' and j.get('title') == 'Messe 2028 · Ä', f'{st} {j}')
check('rename notebook: the file as Joplin reads it: new title, updated_time and user_updated_time new, the rest as before',
      rn['title'] == 'Messe 2028 · Ä' and rn['props']['updated_time'] != joplin_read(old)['props']['updated_time']
      and rn['props']['user_updated_time'] == rn['props']['updated_time']
      and {k: v for k, v in rn['props'].items() if k not in ('updated_time', 'user_updated_time')}
      == {k: v for k, v in joplin_read(old)['props'].items() if k not in ('updated_time', 'user_updated_time')}, rn)
unchanged(u1, before, {TOPF + '.md'}, 'rename notebook')
check('rename notebook: the tree shows the new name', settle(lambda: next((f['title'] for f in s.json('tree')[1].get('folders', []) if f['id'] == TOPF), None), 'Messe 2028 · Ä'))
before = sums(u1)
st, j = s.post(f'folder/{TOPF}/rename', {'title': 'Anders', 'from': 'Messe 2027'})
check('rename with a stale old name (changed elsewhere): 403 conflict, nothing written', st == 403 and j.get('reason') == 'conflict', f'{st} {j}')
st, j = s.post(f'folder/{TOPF}/rename', {'title': 'Messe 2028 · Ä', 'from': 'Messe 2028 · Ä'})
check('rename to the same name: 200, nothing written', st == 200 and j.get('title') == 'Messe 2028 · Ä', f'{st} {j}')
st, j = s.post(f'folder/{NEW}/rename', {'title': 'x', 'from': 'Neu online ÄÖÜ'})
check('rename a note as a notebook: 404', st == 404, f'{st} {j}')
for bad in ({'title': '', 'from': 'x'}, {'title': 'a\nb', 'from': 'x'}, {'title': 'x' * 201, 'from': 'x'}, {'title': 'x'}, {'title': 1, 'from': 'x'}):
    st, _ = s.post(f'folder/{TOPF}/rename', bad)
    check(f'rename: bad input 400 ({repr(bad.get("title"))[:12]}, from {"from" in bad})', st == 400, st)
unchanged(u1, before, set(), 'refused renames')
st, j = s.post(f'folder/{TOPF}/rename', {'title': 'Messe 2027', 'from': 'Messe 2028 · Ä'})
check('rename back (undo)', st == 200 and joplin_read(text(u1, TOPF))['title'] == 'Messe 2027', f'{st} {j}')

# ---- C3 tags ----
print('--- C3 tags')
before = sums(u1)
st, j = s.post(f'note/{NEW}/tags', {'create': ' Garten Planung '})
tag = (j.get('tag') or {}).get('id', '')
new_files = sorted(set(sums(u1)) - set(before))
links = [x for x in new_files if joplin_read(text(u1, x[:32]))['props'].get('type_') == '6']
check('new tag: 200, a tag and one link', st == 200 and joplin_read(text(u1, tag))['props'].get('type_') == '5'
      and joplin_read(text(u1, tag))['title'] == 'Garten Planung' and len(new_files) == 2 and len(links) == 1, f'{st} {j} {new_files}')
lk = joplin_read(text(u1, links[0][:32]))['props'] if links else {}
check('new tag: the link names note and tag (props only, as Joplin)', lk.get('note_id') == NEW and lk.get('tag_id') == tag
      and text(u1, links[0][:32]).startswith('id: '), lk)
unchanged(u1, before, set(new_files), 'new tag')
before = sums(u1)
st, j = s.post(f'note/{NEW}/tags', {'create': 'garten planung'})
check('tag with the same name (other case): the existing one, nothing new', st == 200 and (j.get('tag') or {}).get('id') == tag, f'{st} {j}')
st, j = s.post(f'note/{NEW}/tags', {'add': tag})
check('tag again: nothing new', st == 200, f'{st} {j}')
unchanged(u1, before, set(), 'tag again')
st, j = s.post(f'note/{NEW}/tags', {'add': TAG})
check('existing tag added', st == 200 and (j.get('tag') or {}).get('title') == 'echt-tag', f'{st} {j}')
before = sums(u1)
st, j = s.post(f'note/{NEW}/tags', {'remove': tag})
gone = sorted(set(before) - set(sums(u1)))
check('remove tag: 200, only its link file gone, the tag stays', st == 200 and gone == links and text(u1, tag) is not None, f'{st} {j} {gone}')
unchanged(u1, {k: v for k, v in before.items() if k not in gone}, set(), 'remove tag')
st, j = s.post(f'note/{NEW}/tags', {'remove': tag})
check('remove a tag the note does not have: 404', st == 404, st)
st, j = s.post(f'note/{NEW}/tags', {'add': NOTE_MD})
check('add a note id as tag: 404', st == 404, st)
for bad in ({}, {'add': tag, 'remove': tag}, {'create': ''}, {'add': 'x'}):
    st, j = s.post(f'note/{NEW}/tags', bad)
    check(f'tags: bad input refused {list(bad)}', st in (400, 403), f'{st} {j}')

# ---- C4 attachments ----
print('--- C4 attachments')
JPG = jpeg_with_exif()
before = sums(u1)
st, j = s.post(f'note/{NEW}/attach', raw=JPG, ctype='application/octet-stream', query={'name': 'IMG 2041.jpg', 'keep': '1', 'append': '0'})
R1 = j.get('id', '')
check('attach image (keep): 200, image, markdown link', st == 200 and j.get('image') is True and j.get('markdown') == f'![IMG 2041.jpg](:/{R1})'
      and j.get('mime') == 'image/jpeg' and j.get('size') == len(JPG), f'{st} {j}')
check('attach image (keep): capture time and place', (j.get('meta') or {}).get('time') == '2026-12-24 18:00'
      and abs((j.get('meta') or {}).get('lat', 0) - 52.5162) < 1e-4 and abs((j.get('meta') or {}).get('lon', 0) - 13.3777) < 1e-4, j.get('meta'))
check('attach image (keep): the bytes byte for byte', disk(u1, f'.resource/{R1}') == JPG)
r = joplin_read(text(u1, R1)) if R1 else {'props': {}}
check('attach: resource item as Joplin reads it', r['props'].get('type_') == '4' and r['title'] == 'IMG 2041.jpg' and r['props'].get('mime') == 'image/jpeg'
      and r['props'].get('size') == str(len(JPG)) and r['props'].get('file_extension') == 'jpg' and r['props'].get('encryption_blob_encrypted') == '0', r)
unchanged(u1, before, {R1 + '.md', f'.resource/{R1}'}, 'attach without append (note unchanged)')
st, j = s.post(f'note/{NEW}/attach', raw=JPG, ctype='application/octet-stream', query={'name': 'clean.jpg', 'keep': '0', 'append': '1'})
R2 = j.get('id', '')
blob = disk(u1, f'.resource/{R2}') or b''
check('attach image (remove data): 200, no capture time/place in the file, no meta', st == 200 and b'2026:12:24' not in blob and b'GPS' not in blob
      and blob.startswith(b'\xff\xd8') and len(blob) < len(JPG) and not j.get('meta'), f'{st} {j}')
check('attach with append: link at the end of the text, new ver', joplin_read(text(u1, NEW))['body'].endswith(f'\n\n![clean.jpg](:/{R2})') and ':' in j.get('ver', ''), joplin_read(text(u1, NEW))['body'][-80:])
before = sums(u1)
for name, data, want, reason in (('formular.html', b'<p>x</p>', 415, 'type'), ('logo.png', b'<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>', 415, 'type'),
                                 ('x.txt', b'<!DOCTYPE html><html><script>alert(1)</script>', 415, 'type'), ('leer.txt', b'', 400, 'empty'),
                                 ('foto.heic', b'\0\0\0\x18ftypheic\0\0\0\0mif1heic' + b'\0' * 64, 422, 'clean')):
    st, j = s.post(f'note/{NEW}/attach', raw=data, ctype='application/octet-stream', query={'name': name, 'keep': '0'})
    check(f'attach {name}: {want} {reason}', st == want and j.get('reason') == reason, f'{st} {j}')
big = b'\0' * (20 * 1024 * 1024 + 1)
st, j = s.post(f'note/{NEW}/attach', raw=big, ctype='application/octet-stream', query={'keep': '1', 'name': 'big.bin'})
check('attach 20 MiB + 1 byte: 413 toolarge, max 20 MiB', st == 413 and j.get('reason') == 'toolarge' and j.get('max') == 20 * 1024 * 1024, f'{st} {j}')
st, j = s.post(f'note/{HTML}/attach', raw=b'hello', ctype='application/octet-stream', query={'keep': '1', 'name': 'a.txt', 'append': '1'})
check('attach to an HTML note: 403 html', st == 403 and j.get('reason') == 'html', f'{st} {j}')
st, j = s.post(f'note/{NEW}/attach', raw=b'x', ctype='multipart/form-data; boundary=x', query={'keep': '1', 'name': 'a.txt'})
check('attach as a form: 400', st == 400, st)
unchanged(u1, before, set(), 'refused attachments')
st, j = s.post(f'note/{NEW}/attach', raw=b'%PDF-1.4\n%signed\n', ctype='application/octet-stream', query={'name': 'Vertrag.pdf', 'keep': '0', 'append': '1'})
R3 = j.get('id', '')
check('attach PDF with "remove data": unchanged bytes (signed PDFs stay), file link', st == 200 and disk(u1, f'.resource/{R3}') == b'%PDF-1.4\n%signed\n'
      and j.get('markdown') == f'[Vertrag.pdf](:/{R3})' and j.get('image') is False, f'{st} {j}')
# the image info line in the note (a link with R1 first)
body = joplin_read(text(u1, NEW))['body']
st, src = s.json(f'note/{NEW}/source')
tok = s.token()
s.req(ONLINE + f'api/note/{NEW}', data=json.dumps({'title': 'Neu online ÄÖÜ', 'body': f'Foto: ![IMG 2041.jpg](:/{R1})\n\n' + body, 'ver': src['ver']}).encode(),
      headers={'Content-Type': 'application/json', 'Sec-Fetch-Site': 'same-origin', 'X-Note4ALL': '1', 'requesttoken': tok}, method='POST')
s.json('tree')
st, _, html = s.get(f'note/{NEW}')
html = html.decode()
check('note view: info line under the photo with time and OSM link', st == 200 and 'n4a-imeta' in html and ('24.12.2026, 18:00' in html or '2026-12-24 18:00' in html), html[-600:])
check('note view: place link to openstreetmap.org, new tab, no referrer', 'href="https://www.openstreetmap.org/?mlat=52.51620&amp;mlon=13.37770' in html
      and 'target="_blank" rel="noopener noreferrer"' in html, html[-600:])
check('note view: links to the page for map choice and removing', '#maps" target="_top"' in html and f'#unlink={NEW}/{R1}" target="_top"' in html)
check('note view: "remove from the note" only in the picture\'s menu ⋯ (details, no link under every picture)',
      re.search(r'<details class="n4a-imenu"><summary[^>]*>⋯</summary><a href="[^"]*#unlink=' + NEW + '/' + R1, html) is not None
      and all(m.start() > html.rfind('<details', 0, m.start()) >= 0 for m in re.finditer('#unlink=', html)), html[-700:])
check('note view: no info line for the cleaned photo (only "remove")', html.count('class="n4a-imeta"') == 2, html.count('class="n4a-imeta"'))
st, _, b = s.req(ONLINE + 'api/prefs', data=json.dumps({'maps': 'google'}).encode(), method='POST',
                 headers={'Content-Type': 'application/json', 'X-Note4ALL': '1', 'requesttoken': s.token(), 'Sec-Fetch-Site': 'same-origin'})
check('prefs: maps = google', st == 200 and json.loads(b).get('maps') == 'google', st)
html = s.get(f'note/{NEW}')[2].decode()
check('note view: Google Maps link after the choice', 'https://www.google.com/maps/search/?api=1&amp;query=52.51620%2C13.37770' in html)
st, _, b = s.req(ONLINE + 'api/prefs', data=json.dumps({'maps': 'evil'}).encode(), method='POST',
                 headers={'Content-Type': 'application/json', 'X-Note4ALL': '1', 'requesttoken': s.token(), 'Sec-Fetch-Site': 'same-origin'})
check('prefs: unknown map service 400', st == 400, st)
before = sums(u1)
st, j = s.post(f'note/{NEW}/unlink', {'resource': R1})
nb = joplin_read(text(u1, NEW))['body']
check('unlink: 200, removed 1, the link gone, the rest stays', st == 200 and j.get('removed') == 1 and f':/{R1}' not in nb and f':/{R2}' in nb and 'Foto: ' in nb, f'{st} {j}')
unchanged(u1, before, {NEW + '.md'}, 'unlink (attachment files stay)')
st, j = s.post(f'note/{NEW}/unlink', {'resource': R1})
check('unlink again: 404', st == 404, st)

# ---- C5 trash ----
print('--- C5 trash')
before = sums(u1)
st, j = s.post(f'note/{NEW}/trash', {})
t = joplin_read(text(u1, NEW))
check('trash note: deleted_time = updated_time (ms), user_updated_time stays', st == 200 and t['props']['deleted_time'] not in ('', '0')
      and t['props']['updated_time'] != '' and t['body'] == nb, f'{st} {j} {t["props"].get("deleted_time")}')
unchanged(u1, before, {NEW + '.md'}, 'trash note')
s.json('tree')
st, tr = s.json('trash')
check('trash list: the note', st == 200 and NEW in [x['id'] for x in tr.get('notes', [])], tr)
tn = next((x for x in tr.get('notes', []) if x['id'] == NEW), {})
check('trash list: "deleted" = the note\'s deleted_time (not its last edit, user_updated_time)', str(tn.get('deleted')) == t['props']['deleted_time']
      and tn.get('updated') != tn.get('deleted'), f"{tn} {t['props'].get('deleted_time')}")
st, _, _ = s.get(f'note/{NEW}')
check('trashed note: not shown normally (404)', st == 404, st)
st, _, b = s.get(f'note/{NEW}?trash=1')
check('trashed note: shown with trash=1, without "remove" links', st == 200 and '#unlink=' not in b.decode(), st)
st, j = s.post(f'note/{NEW}/move', {'folder': SUBF})
check('move a trashed note: 403 trash', st == 403 and j.get('reason') == 'trash', f'{st} {j}')
st, j = s.post(f'note/{NEW}/untrash', {})
check('untrash note: back in its notebook', st == 200 and j.get('folder') == BOOK_TOP and joplin_read(text(u1, NEW))['props']['deleted_time'] == '0', f'{st} {j}')
st, _ = s.post(f'note/{NEW}/attach', raw=JPG, ctype='application/octet-stream', query={'name': 'IMG 2041.jpg', 'append': '0'})
check('attach: without keep (photo data) refused (400), no silent default', st == 400, st)
st, j = s.post(f'note/{NEW}/attach', raw=b'MZ\x90\x00\x03\x00\x00\x00', ctype='application/octet-stream', query={'name': 'setup.exe', 'keep': '1', 'append': '0'})
ri = joplin_read(text(u1, j.get('id', 'x'))) if st == 200 else None
check('attach: a program keeps its name but is stored as .bin (Joplin opens by extension)', st == 200 and ri is not None
      and ri['props']['file_extension'] == 'bin' and ri['title'] == 'setup.exe' and disk(u1, '.resource/' + j['id']) == b'MZ\x90\x00\x03\x00\x00\x00', f'{st} {j}')
# items Joplin wrote before 2.15 have no deleted_time line; a CR in the text (pasted): trash and move must really write
ALT_A = s.post('create/folder', {'parent': '', 'title': 'Alt Test A'})[1].get('id', '')
ALT_B = s.post('create/folder', {'parent': '', 'title': 'Alt Test B'})[1].get('id', '')
for label, fix in (('old format (no deleted_time)', lambda t: re.sub(r'(?m)^deleted_time: 0\n', '', t)),
                   ('CR in the text', lambda t: t.replace('\n\nx\n\nid: ', '\n\nZeile A\r\nZeile B\r\n\nid: ', 1))):
    st, j = s.post('create/note', {'folder': ALT_A, 'title': 'Alt ' + label, 'body': 'x'})
    oid = j.get('id', '')
    dexec('sh', '-c', f'cat > {root(u1)}/{oid}.md', input_=fix(text(u1, oid)).encode())
    occ('files:scan', '--path', f'/{u1}/files/Joplin/{oid}.md')
    s.json('tree')
    o0 = joplin_read(text(u1, oid))
    st, j = s.post(f'note/{oid}/trash', {})
    o1 = joplin_read(text(u1, oid))
    check(f'trash, {label}: really in the trash, text unchanged', st == 200 and o1['props'].get('deleted_time', '0') not in ('', '0') and o1['body'] == o0['body']
          and ('deleted_time' in o0['props']) == (label == 'CR in the text'), f'{st} {j} {o1["props"].get("deleted_time")}')
    st, j = s.post(f'note/{oid}/untrash', {})
    st2, j2 = s.post(f'note/{oid}/move', {'folder': ALT_B})
    o2 = joplin_read(text(u1, oid))
    check(f'restore and move, {label}: written', st == 200 and st2 == 200 and o2['props']['deleted_time'] == '0' and o2['props']['parent_id'] == ALT_B
          and o2['body'] == o0['body'], f'{st} {j} {st2} {j2}')
# a notebook with a sub-notebook and notes
st, j = s.post('create/note', {'folder': TOPF, 'title': 'In Messe', 'body': 'a'})
N_TOP = j.get('id', '')
st, j = s.post('create/note', {'folder': SUBF, 'title': 'In Stand', 'body': 'b'})
N_SUB = j.get('id', '')
s.json('tree')
before = sums(u1)
st, j = s.post(f'folder/{TOPF}/trash', {})
check('trash notebook: 200, 2 notes and 1 notebook went along', st == 200 and j.get('notes') == 2 and j.get('folders') == 1, f'{st} {j}')
dts = {i: joplin_read(text(u1, i))['props']['deleted_time'] for i in (TOPF, SUBF, N_TOP, N_SUB)}
check('trash notebook: one deleted_time for all', len(set(dts.values())) == 1 and '0' not in dts.values(), dts)
unchanged(u1, before, {i + '.md' for i in (TOPF, SUBF, N_TOP, N_SUB)}, 'trash notebook')
s.json('tree')
st, tr = s.json('trash')
tf = [x for x in tr.get('folders', []) if x['id'] == TOPF]
check('trash list: the notebook with its counts, its notes not alone', tf and tf[0]['notes'] == 2 and tf[0]['folders'] == 1
      and N_TOP not in [x['id'] for x in tr['notes']] and SUBF not in [x['id'] for x in tr['folders']], tr)
st, j = s.post(f'folder/{TOPF}/rename', {'title': 'x', 'from': 'Messe 2027'})
check('rename a notebook in the trash: 403 trash', st == 403 and j.get('reason') == 'trash', f'{st} {j}')
st, j = s.post(f'note/{N_SUB}/untrash', {})
check('untrash a note whose notebook is in the trash: 409 parent', st == 409 and j.get('reason') == 'parent', f'{st} {j}')
st, j = s.post('create/note', {'folder': SUBF, 'title': 'x', 'body': ''})
check('create a note in a trashed notebook: 403 trash', st == 403 and j.get('reason') == 'trash', f'{st} {j}')
st, j = s.post(f'note/{N_SUB}/untrash', {'folder': BOOK_SUB})
check('untrash it into another notebook', st == 200 and j.get('folder') == BOOK_SUB and joplin_read(text(u1, N_SUB))['props']['parent_id'] == BOOK_SUB
      and joplin_read(text(u1, N_SUB))['props']['deleted_time'] == '0', f'{st} {j}')
s.json('tree')
st, j = s.post(f'folder/{TOPF}/untrash', {})
check('untrash notebook: it and what went along (1 note, 1 notebook)', st == 200 and j.get('notes') == 1 and j.get('folders') == 1 and j.get('top') is False, f'{st} {j}')
check('untrash notebook: all back', all(joplin_read(text(u1, i))['props']['deleted_time'] == '0' for i in (TOPF, SUBF, N_TOP)))

# ---- lists ----
s.json('tree')
st, j = s.json('notes?view=recent')
check('recently edited: the new notes first', st == 200 and [n['id'] for n in j.get('notes', [])][:1] in ([N_SUB], [N_TOP], [NEW]), [n['title'] for n in j.get('notes', [])][:5])
st, _ = s.json('notes?view=bogus')
check('unknown view 400', st == 400, st)

# ---- E: a notebook trash that stopped midway (0.5 E) ----
# The notes go first, the notebook last; a note that cannot be written (here: its file read-only on the disk, as a
# storage error would) stops it: some notes are in the trash, the notebook and the rest not. Restorable as a whole.
print('--- E interrupted notebook trash')
PF = s.post('create/folder', {'parent': '', 'title': 'Halb weg'})[1].get('id', '')
PS = s.post('create/folder', {'parent': PF, 'title': 'Halb Unter'})[1].get('id', '')
PA = s.post('create/note', {'folder': PF, 'title': 'Halb A', 'body': 'a'})[1].get('id', '')
PB = s.post('create/note', {'folder': PF, 'title': 'Halb B', 'body': 'b'})[1].get('id', '')
PC = s.post('create/note', {'folder': PS, 'title': 'Halb C', 'body': 'c'})[1].get('id', '')
LONE = s.post('create/note', {'folder': BOOK_SUB, 'title': 'Einzeln weg', 'body': 'x'})[1].get('id', '')
s.post(f'note/{LONE}/trash', {})
s.json('tree')
dexec('chmod', '444', f'{root(u1)}/{PC}.md')
before = sums(u1)
st, j = s.post(f'folder/{PF}/trash', {})
dexec('chmod', '644', f'{root(u1)}/{PC}.md')
dt = {i: joplin_read(text(u1, i))['props']['deleted_time'] for i in (PF, PS, PA, PB, PC)}
check('interrupted trash (setup): an error, A and B in the trash, C, the sub-notebook and the notebook not', st >= 400
      and dt[PA] != '0' and dt[PA] == dt[PB] and dt[PC] == '0' and dt[PS] == '0' and dt[PF] == '0', f'{st} {j} {dt}')
unchanged(u1, before, {PA + '.md', PB + '.md'}, 'interrupted trash')
s.json('tree')
st, tr = s.json('trash')
grp = [g for g in tr.get('groups', []) if g.get('time') == dt[PA]]
listed = [x['id'] for x in tr.get('notes', [])] + [x['id'] for x in tr.get('folders', [])]
check('trash list: the interrupted trash as one entry (2 notes, from the notebook), its notes not alone', len(grp) == 1
      and grp[0].get('notes') == 2 and grp[0].get('folders') == 0 and grp[0].get('folder') == PF and grp[0].get('folderTitle') == 'Halb weg'
      and grp[0].get('run') is True
      and sorted(x['id'] for x in grp[0].get('items', [])) == sorted([PA, PB]) and PA not in listed and PB not in listed, tr)
check('trash list: a note trashed on its own stays an entry of its own', LONE in listed and not any(LONE in [x['id'] for x in g.get('items', [])] for g in tr.get('groups', [])), tr)
before = sums(u1)
st, j = s.post('trash/restore', {'time': dt[PA]})
check('restore the interrupted trash as a whole: 200, 2 notes', st == 200 and j.get('notes') == 2 and j.get('folders') == 0 and j.get('left') == 0, f'{st} {j}')
check('restore the interrupted trash: A and B back, nothing else changed', all(joplin_read(text(u1, i))['props']['deleted_time'] == '0' for i in (PA, PB))
      and joplin_read(text(u1, LONE))['props']['deleted_time'] != '0')
unchanged(u1, before, {PA + '.md', PB + '.md'}, 'restore interrupted trash')
st, j = s.post('trash/restore', {'time': dt[PA]})
check('restore it again: 404 (nothing of that time in the trash)', st == 404, f'{st} {j}')
# critic 0.5 E3 M1: notes Joplin deleted together (multi-select delete: one deleted_time) below a live notebook are one
# entry, but not "a notebook trash that stopped"; trashing the notebook keeps their time, restoring it leaves them
MF = s.post('create/folder', {'parent': '', 'title': 'Mehrfach'})[1].get('id', '')
M1, M2, M3 = (s.post('create/note', {'folder': MF, 'title': f'Mehrfach {k}', 'body': k})[1].get('id', '') for k in '123')
JT = '1766224822222'
for mid in (M1, M2):
    dexec('sh', '-c', f'cat > {root(u1)}/{mid}.md', input_=text(u1, mid).replace('\ndeleted_time: 0\n', f'\ndeleted_time: {JT}\n').encode())
    occ('files:scan', '--path', f'/{u1}/files/Joplin/{mid}.md')
s.json('tree')
st, tr = s.json('trash')
grp = [g for g in tr.get('groups', []) if g.get('time') == JT]
check('Joplin multi-delete: one entry, not called a notebook trash that stopped (run false)', len(grp) == 1 and grp[0].get('run') is False
      and sorted(x['id'] for x in grp[0].get('items', [])) == sorted([M1, M2]), tr)
st, j = s.post(f'folder/{MF}/trash', {})
dts = [joplin_read(text(u1, i))['props']['deleted_time'] for i in (MF, M1, M2, M3)]
check('trash its notebook: done, the notes deleted together in Joplin keep their own time (not re-stamped)', st == 200
      and dts[1] == dts[2] == JT and dts[0] == dts[3] != JT and dts[0] != '0', f'{st} {j} {dts}')
s.json('tree')
st, j = s.post(f'folder/{MF}/untrash', {})
dts = [joplin_read(text(u1, i))['props']['deleted_time'] for i in (MF, M1, M2, M3)]
check('restore the notebook: it and the note trashed with it back, the notes deleted before in Joplin stay in the trash', st == 200
      and dts[0] == dts[3] == '0' and dts[1] == dts[2] == JT, f'{st} {j} {dts}')
s.json('tree')
st, j = s.post('trash/restore', {'time': JT})
check('the Joplin multi-delete restored as a whole when asked', st == 200 and j.get('notes') == 2, f'{st} {j}')
# notes Joplin trashed together whose notebook is gone for good: each an entry of its own (restored into a notebook
# the user picks), never a group that cannot be restored
GONE = 'e0' * 16
G1 = s.post('create/note', {'folder': PF, 'title': 'Ohne Buch 1', 'body': '1'})[1].get('id', '')
G2 = s.post('create/note', {'folder': PF, 'title': 'Ohne Buch 2', 'body': '2'})[1].get('id', '')
for gid in (G1, G2):
    t0 = text(u1, gid)
    dexec('sh', '-c', f'cat > {root(u1)}/{gid}.md', input_=re.sub(r'(?m)^parent_id: .*$', 'parent_id: ' + GONE, t0).replace('\ndeleted_time: 0\n', '\ndeleted_time: 1766224811111\n').encode())
    occ('files:scan', '--path', f'/{u1}/files/Joplin/{gid}.md')
s.json('tree')
st, tr = s.json('trash')
check('two notes trashed together whose notebook is gone: listed alone, not as a group', {G1, G2} <= {x['id'] for x in tr.get('notes', [])}
      and not any(g.get('time') == '1766224811111' for g in tr.get('groups', [])), tr)
st, j = s.post(f'note/{G1}/untrash', {})
st2, j2 = s.post(f'note/{G1}/untrash', {'folder': PF})
s.post(f'note/{G2}/untrash', {'folder': PF})
check('such a note: 409 parent, then restored into a notebook picked', st == 409 and st2 == 200 and joplin_read(text(u1, G1))['props']['parent_id'] == PF, f'{st} {j} {st2} {j2}')
# a notebook trashed in Joplin (times some ms apart: notes, sub-notebook, notebook), a note deleted on its own 10 s
# before: restoring the notebook brings back what is within 2 s, not that note
JB = s.post('create/folder', {'parent': '', 'title': 'Joplin Weg'})[1].get('id', '')
JS = s.post('create/folder', {'parent': JB, 'title': 'Jw Unter'})[1].get('id', '')
J1 = s.post('create/note', {'folder': JB, 'title': 'Jw eins', 'body': '1'})[1].get('id', '')
J2 = s.post('create/note', {'folder': JS, 'title': 'Jw zwei', 'body': '2'})[1].get('id', '')
J0 = s.post('create/note', {'folder': JB, 'title': 'Jw frueh', 'body': '0'})[1].get('id', '')
TJ = 1766224833364
for jid, dtj in ((J1, TJ - 79), (J2, TJ - 79), (JS, TJ - 21), (JB, TJ), (J0, TJ - 10000)):
    dexec('sh', '-c', f'cat > {root(u1)}/{jid}.md', input_=text(u1, jid).replace('\ndeleted_time: 0\n', f'\ndeleted_time: {dtj}\n').encode())
    occ('files:scan', '--path', f'/{u1}/files/Joplin/{jid}.md')
for _ in range(3):
    s.json('tree')
st, j = s.post(f'folder/{JB}/untrash', {})
dts = {k: joplin_read(text(u1, i))['props']['deleted_time'] for k, i in (('JB', JB), ('JS', JS), ('J1', J1), ('J2', J2), ('J0', J0))}
check('restore a notebook trashed in Joplin (79 ms spread): all within 2 s back, the note deleted 10 s before stays', st == 200
      and [dts[k] for k in ('JB', 'JS', 'J1', 'J2')] == ['0'] * 4 and dts['J0'] == str(TJ - 10000) and j.get('notes') == 2 and j.get('folders') == 1, f'{st} {j} {dts}')
for bad in ({'time': 'x'}, {'time': '0'}, {}, {'time': 5}):
    st, _ = s.post('trash/restore', bad)
    check(f'restore group: bad input 400 ({bad})', st == 400, st)
# interrupted, then trashed again: the second run takes the first run's time, so restoring the notebook brings all back
dexec('chmod', '444', f'{root(u1)}/{PC}.md')
s.post(f'folder/{PF}/trash', {})
dexec('chmod', '644', f'{root(u1)}/{PC}.md')
s.json('tree')
first = joplin_read(text(u1, PA))['props']['deleted_time']
time.sleep(0.05)
st, j = s.post(f'folder/{PF}/trash', {})
dt = {i: joplin_read(text(u1, i))['props']['deleted_time'] for i in (PF, PS, PA, PB, PC)}
check('trash again after an interrupted one: done, one deleted_time for all, this run\'s (never the older one: Joplin purges by it)', st == 200
      and len(set(dt.values())) == 1 and '0' not in dt.values() and int(dt[PA]) > int(first), f'{st} {j} {first} {dt}')
s.json('tree')
st, j = s.post(f'folder/{PF}/untrash', {})
check('restore the notebook: everything back in one step', st == 200 and all(joplin_read(text(u1, i))['props']['deleted_time'] == '0' for i in (PF, PS, PA, PB, PC)), f'{st} {j}')
# a restore that stopped midway: the rest are in the trash below a notebook that is back: one entry, restorable
s.json('tree')
s.post(f'folder/{PF}/trash', {})
s.json('tree')
dexec('chmod', '444', f'{root(u1)}/{PA}.md')
st, j = s.post(f'folder/{PF}/untrash', {})
dexec('chmod', '644', f'{root(u1)}/{PA}.md')
left = [i for i in (PF, PS, PA, PB, PC) if joplin_read(text(u1, i))['props']['deleted_time'] != '0']
check('interrupted restore (setup): the notebook back, some notes not', st >= 400 and PF not in left and PA in left, f'{st} {j} {left}')
s.json('tree')
st, tr = s.json('trash')
grouped = {x['id'] for g in tr.get('groups', []) for x in g.get('items', [])}
alone = {x['id'] for x in tr.get('notes', [])} | {x['id'] for x in tr.get('folders', [])}
check('interrupted restore: what is left is in the trash list, two or more as one entry, one alone', set(left) <= grouped | alone
      and (set(left) <= grouped if len(left) >= 2 else set(left) <= alone), f'{left} {tr}')
for g in [g for g in tr.get('groups', []) if {x['id'] for x in g.get('items', [])} & set(left)]:
    s.post('trash/restore', {'time': g['time']})
for i in [x for x in left if x in {x['id'] for x in tr.get('notes', [])}]:
    s.post(f'note/{i}/untrash', {})
check('interrupted restore: then all back', all(joplin_read(text(u1, i))['props']['deleted_time'] == '0' for i in (PF, PS, PA, PB, PC)))

# ---- D1 export (test feature behind the gate) ----
print('--- D1 export (test feature)')
import io, zipfile, tempfile, shutil, sqlite3
st, _, _ = s.get('api/test/export?scope=all')
check('export: gate closed: 404', st == 404, st)
occ('config:app:set', 'note4all', 'test_features', '--value=yes')
occ('user:setting', u1, 'note4all', 'test_features', 'on')
check('export: gate opens (admin + opt-in)', settle(lambda: s.get('api/test/export?scope=all')[0], 200))
before = sums(u1)
st, h, b = s.get('api/test/export?scope=all&format=zip&fm=1')
z = zipfile.ZipFile(io.BytesIO(b))
names = z.namelist()
check('export all: a valid ZIP (CRC of every entry)', st == 200 and h.get('Content-Type') == 'application/zip' and z.testzip() is None, f'{st} {h.get("Content-Type")}')
check('export all: attachment download, no-store, sandbox', 'attachment' in h.get('Content-Disposition', '') and 'no-store' in h.get('Cache-Control', '')
      and 'sandbox' in h.get('Content-Security-Policy', ''))
newp = [n for n in names if n.endswith('/Neu online ÄÖÜ.md')]
check('export all: folders = notebooks, the note in "Echt Oben"', newp == ['Echt Oben/Neu online ÄÖÜ.md'], names)
md = z.read(newp[0]).decode() if newp else ''
check('export all: Front Matter with title, times and tags', md.startswith('---\ntitle: "Neu online ÄÖÜ"\nupdated: ') and '\ntags:\n' in md and '  - "echt-tag"' in md, md[:300])
check('export all: attachment links relative, files in _resources/', '](../_resources/clean.jpg)' in md and '](../_resources/Vertrag.pdf)' in md
      and '_resources/clean.jpg' in names and z.read('_resources/Vertrag.pdf') == b'%PDF-1.4\n%signed\n', md[-300:] + repr(z.read('_resources/Vertrag.pdf')[:40]))
check('export all: a sub-notebook inside its notebook', 'Echt Oben/Echt Unter/In Stand.md' in names, names)
check('export all: no note from the trash, no conflict', not any('Echt geloescht' in n for n in names), names)
unchanged(u1, before, set(), 'export (read only)')
st, h, b = s.get('api/test/export?scope=folder&id=' + TOPF + '&sub=0&format=ncnotes')
zn = zipfile.ZipFile(io.BytesIO(b)).namelist() if st == 200 else []
check('export notebook without sub-notebooks for Nextcloud Notes: Notes/<notebook>/, no Front Matter', st == 200 and zn == ['Notes/Messe 2027/In Messe.md']
      and not zipfile.ZipFile(io.BytesIO(b)).read(zn[0]).startswith(b'---'), f'{st} {zn}')
st, h, b = s.get('api/test/export?scope=note&id=' + N_TOP + '&format=md')
check('export one note as .md', st == 200 and h.get('Content-Type', '').startswith('text/markdown') and b.decode().startswith('---\ntitle: "In Messe"\n')
      and b.decode().endswith('\n\na'), f'{st} {b[:120]}')
st, _, _ = s.get('api/test/export?scope=note&id=' + NEW + '&format=md')
check('export a note with attachments as .md: 400 (ZIP)', st == 400, st)
st, h, b = s.get(f'api/test/export?scope=selection&ids={N_TOP},{NEW}')
check('export a selection: 2 notes', st == 200 and sorted(n for n in zipfile.ZipFile(io.BytesIO(b)).namelist() if n.endswith('.md')) == ['Echt Oben/Neu online ÄÖÜ.md', 'Messe 2027/In Messe.md'], st)
for bad in ('scope=bogus', 'scope=note&id=x', 'scope=selection&ids=a,b', 'scope=all&format=md', 'scope=folder&id=' + NEW):
    st, _, _ = s.get('api/test/export?' + bad)
    check(f'export: bad input refused ({bad})', st in (400, 404), st)
st, _, _ = s.req(ONLINE + 'api/test/export?scope=all', headers={'Sec-Fetch-Site': 'same-origin'})
check('export: without the X-Note4ALL header 412', st == 412, st)
# 0.5 E: one export per user at a time (it is built on the server's temp disk): a second one gets 429 "running"
HOLD_PHP = r'''
    require "/var/www/html/lib/base.php";
    $l = \OCP\Server::get(\OCP\Lock\ILockingProvider::class);
    $k = "n4a-export/" . substr(hash("sha256", $argv[1]), 0, 40);
    $l->acquireLock($k, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE, "test");
    echo "held\n"; flush();
    fgets(STDIN);
    $l->releaseLock($k, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);
    echo "released\n";'''
hold = subprocess.Popen(['docker', 'exec', '-i', '-u', 'www-data', C, 'php', '-r', HOLD_PHP, u1], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
held = hold.stdout.readline().strip()
st, h, b = s.get('api/test/export?scope=note&id=' + N_TOP + '&format=md')
try:
    jb = json.loads(b)
except ValueError:
    jb = {}
check('export while another export of this user runs: 429 running (no second export at once)', held == 'held' and st == 429 and jb.get('reason') == 'running', f'{held} {st} {b[:100]}')
other = S(U[2])
occ('user:setting', U[2], 'note4all', 'test_features', 'on')
st3, _, _ = other.get('api/test/export?scope=all')
check('another user can export meanwhile (the limit is per user)', st3 == 200, st3)
hold.communicate('\n', timeout=60)
st, _, _ = s.get('api/test/export?scope=note&id=' + N_TOP + '&format=md')
st2, _, _ = s.get('api/test/export?scope=note&id=' + N_TOP + '&format=md')
check('after it ended: export again, twice in a row (the lock goes with each request)', st == 200 and st2 == 200, f'{st} {st2}')
# critic 0.5 E3 L3: a limit for the whole server too: at most 2 exports at once (of all users), and none that would
# leave the temp disk with less than export_temp_reserve bytes free; both answer with a reason the page explains
SLOTS_PHP = r'''
    require "/var/www/html/lib/base.php";
    $l = \OCP\Server::get(\OCP\Lock\ILockingProvider::class);
    foreach (["n4a-export-slot/0", "n4a-export-slot/1"] as $k) { $l->acquireLock($k, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE, "test"); }
    echo "held\n"; flush();
    fgets(STDIN);
    foreach (["n4a-export-slot/0", "n4a-export-slot/1"] as $k) { $l->releaseLock($k, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE); }
    echo "released\n";'''
hold = subprocess.Popen(['docker', 'exec', '-i', '-u', 'www-data', C, 'php', '-r', SLOTS_PHP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
held = hold.stdout.readline().strip()
st, h, b = other.get('api/test/export?scope=all')
try:
    jb = json.loads(b)
except ValueError:
    jb = {}
check('two exports running on the server (of other users): 429 server', held == 'held' and st == 429 and jb.get('reason') == 'server', f'{held} {st} {b[:100]}')
hold.communicate('\n', timeout=60)
st, _, _ = other.get('api/test/export?scope=all')
check('a slot free again: export 200', st == 200, st)
occ('config:app:set', 'note4all', 'export_temp_reserve', '--value=999999999999999999')
time.sleep(4)  # Nextcloud keeps app config in the web server's local cache for 3 s (AppConfig::LOCAL_CACHE_TTL)
st, h, b = other.get('api/test/export?scope=all')
occ('config:app:delete', 'note4all', 'export_temp_reserve')
time.sleep(4)
try:
    jb = json.loads(b)
except ValueError:
    jb = {}
check('too little free space on the temp disk for this export: 507 space', st == 507 and jb.get('reason') == 'space', f'{st} {b[:100]}')
st, _, _ = other.get('api/test/export?scope=all')
check('with the default reserve: export 200', st == 200, st)
# the estimate counts the attachments' data, not only their small item files (critic 0.5 E3b M1): a note with 40 MiB of
# attachments; the 507 answer says how much it needs
BIG = s.post('create/note', {'folder': BOOK_SUB, 'title': 'Grosse Anhaenge', 'body': 'x'})[1].get('id', '')
T0 = '2026-12-25T10:00:00.000Z'
links = []
for k in range(2):
    rid = f'{k:02d}' + 'bc' * 15
    dexec('sh', '-c', f'head -c {20 * 1024 * 1024} /dev/urandom > {root(u1)}/.resource/{rid}')
    meta = (f"big{k}.bin\n\nid: {rid}\nmime: application/octet-stream\nfilename: big{k}.bin\ncreated_time: {T0}\nupdated_time: {T0}\n"
            f"user_created_time: {T0}\nuser_updated_time: {T0}\nfile_extension: bin\nencryption_cipher_text: \nencryption_applied: 0\n"
            f"encryption_blob_encrypted: 0\nsize: {20 * 1024 * 1024}\nis_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: \n"
            f"blob_updated_time: 0\nocr_text: \nocr_details: \nocr_status: 0\nocr_error: \ntype_: 4")
    dexec('sh', '-c', f'cat > {root(u1)}/{rid}.md', input_=meta.encode())
    links.append(f'[big{k}.bin](:/{rid})')
dexec('sh', '-c', f'cat > {root(u1)}/{BIG}.md', input_=text(u1, BIG).replace('Grosse Anhaenge\n\nx\n', 'Grosse Anhaenge\n\n' + '\n\n'.join(links) + '\n', 1).encode())
dexec('chown', '-R', 'www-data:www-data', root(u1))
occ('files:scan', '--path', f'/{u1}/files/Joplin')
for _ in range(5):
    s.json('tree')
occ('config:app:set', 'note4all', 'export_temp_reserve', '--value=999999999999999999')
time.sleep(4)
st, _, b = s.get(f'api/test/export?scope=note&id={BIG}&format=zip')
occ('config:app:delete', 'note4all', 'export_temp_reserve')
time.sleep(4)
try:
    jb = json.loads(b)
except ValueError:
    jb = {}
check('export space: the estimate counts the 40 MiB of attachment data (507, need >= 40 MiB)', st == 507 and jb.get('reason') == 'space'
      and 40 * 1024 * 1024 <= jb.get('need', 0) < 41 * 1024 * 1024, f'{st} {b[:100]}')
st, _, _ = s.get(f'api/test/export?scope=note&id={BIG}&format=zip')
check('export space: with the default reserve that note exports (200)', st == 200, st)
J = os.environ.get('JOPLIN', '')
if J:
    st, h, b = s.get('api/test/export?scope=all&format=zip&fm=1')
    work = tempfile.mkdtemp()
    try:
        zipfile.ZipFile(io.BytesIO(b)).extractall(work + '/exp')

        def joplin_import(prof):
            r = subprocess.run(['node', J, '--profile', prof, 'import', '--format', 'md_frontmatter', work + '/exp'], capture_output=True, text=True, timeout=300)
            con = sqlite3.connect(f'file:{prof}/database.sqlite?mode=ro', uri=True)
            notes = {t: b for t, b in con.execute('SELECT title, body FROM notes')}
            tags = sorted(t for (t,) in con.execute('SELECT title FROM tags'))
            rtitles = sorted(t for (t,) in con.execute('SELECT title FROM resources'))
            con.close()
            return r, notes, tags, rtitles

        # The Joplin CLI importer (seen with 3.7.4, also with a hand-written export and no server at all, about 1 in 30)
        # now and then loses its last save of a note: it has made the resources from the linked files, but the note keeps
        # the export's relative links. Only that exact state is imported again into a fresh profile (at most 3 times);
        # any other result is checked as it is: a link to a missing file or a missing resource still fails.
        def lost_relink(notes, rtitles):
            body = notes.get('Neu online ÄÖÜ', '')
            rel = re.findall(r'\]\(\.\./_resources/([^)\s]+)\)', body)
            return (bool(rel) and ':/' not in body and all(os.path.isfile(f'{work}/exp/_resources/{urllib.parse.unquote(x)}') for x in rel)
                    and all(urllib.parse.unquote(x) in rtitles for x in rel))

        for attempt in range(1, 4):
            prof = f'{work}/p{attempt}'
            r, notes, tags, rtitles = joplin_import(prof)
            if not lost_relink(notes, rtitles) or attempt == 3:
                break
            print(f'(Joplin importer lost its last note save, known Joplin flake: imported again, attempt {attempt + 1})', flush=True)
        res = len(rtitles)
        check('Joplin imports the export (md_frontmatter): the notes with their titles', r.returncode == 0 and 'Neu online ÄÖÜ' in notes and 'In Messe' in notes, (r.stdout + r.stderr)[-300:])
        check('Joplin imports the export: text and attachments linked again', notes.get('In Messe') == 'a' and res >= 2 and re.search(r'!\[clean\.jpg\]\(:/[0-9a-f]{32}\)', notes.get('Neu online ÄÖÜ', '')),
              f'{res} {rtitles} {notes.get("In Messe")!r} {notes.get("Neu online ÄÖÜ", "")[-300:]!r}')
        check('Joplin imports the export: tags from the Front Matter', 'echt-tag' in tags, tags)
    finally:
        shutil.rmtree(work, ignore_errors=True)
else:
    print('(JOPLIN not set: the Joplin import of the export is not checked)')
occ('config:app:delete', 'note4all', 'test_features')

# ---- 0.6 P1: marks (icon, colour, order, favourite, pin) and bulk move/trash ----
print('--- 0.6 P1 marks and bulk')
MP = 'io.github.notdirk.notebook-multitool'
it = items(u1)
mk_book = next(i for i, x in it.items() if x['props'].get('type_') == '2' and x['props'].get('deleted_time', '0') in ('', '0'))


def put_user_data(uid, nid, value):
    """Sets the user_data line of an item on disk (as another app would), then lets Nextcloud see the change."""
    new = re.sub(r'(?m)^user_data: .*$', lambda m: 'user_data: ' + value, text(uid, nid), count=1)
    dexec('sh', '-c', f'cat > {root(uid)}/{nid}.md && chown www-data:www-data {root(uid)}/{nid}.md', input_=new.encode())
    occ('files:scan', uid)


for bad in [{}, {'icon': 'ab'}, {'icon': None}, {'color': 'magenta'}, {'order': 'x'}, {'order': 'NaN'},
            {'favourite': 1}, {'pin': 'yes'}, {'foo': 1}]:
    st, _ = s.post(f'folder/{mk_book}/marks', bad)
    check(f'folder marks: bad input 400 {bad}', st == 400, st)
for bad in [{}, {'icon': '📚'}, {'color': 'red'}, {'pin': 1}]:
    st, _ = s.post(f'note/{NOTE_MD}/marks', bad)
    check(f'note marks: bad input 400 {bad}', st == 400, st)
before = sums(u1)
raw0 = text(u1, mk_book)
st, j = s.post(f'folder/{mk_book}/marks', {'icon': '📚', 'color': 'blue', 'order': 1500, 'favourite': True, 'pin': True})
raw1 = text(u1, mk_book)
o1 = joplin_read(raw1)
ud = json.loads(o1['props'].get('user_data') or '{}')
check('folder marks: written', st == 200 and j.get('same') is False, f'{st} {j}')
check('folder marks: Joplin icon prop', json.loads(o1['props'].get('icon') or '{}') == {'type': 1, 'emoji': '📚', 'name': '', 'dataUrl': ''}, o1['props'].get('icon'))
check('folder marks: Multitool entry m v1', ud.get(MP, {}).get('m', {}).get('v') == {'v': 1, 'o': 1500, 'f': True, 'c': 'blue'}, ud)
check('folder marks: pin in its own key', ud.get(MP, {}).get('pin', {}).get('v') == 1, ud)
strip = lambda r: re.sub(r'(?m)^(icon|user_data|updated_time): .*$', '', r)
check('folder marks: only icon, user_data, updated_time changed', strip(raw0) == strip(raw1), '')
unchanged(u1, before, {f'{mk_book}.md'}, 'folder marks')
st, j = s.post(f'folder/{mk_book}/marks', {'color': 'blue', 'pin': True})
check('folder marks: the same again: nothing written', st == 200 and j.get('same') is True and text(u1, mk_book) == raw1, f'{st} {j}')
# a foreign entry stays byte-identical; remove marks
foreign = '{"other.plugin":{"k":{"v":{"x":[1,"\\u00fc"]},"t":7}},  "' + MP + '":' + json.dumps(ud.get(MP, {}), separators=(',', ':')) + '}'
put_user_data(u1, mk_book, foreign)
st, j = s.post(f'folder/{mk_book}/marks', {'icon': '', 'pin': False, 'favourite': False})
o2 = joplin_read(text(u1, mk_book))
line = o2['props'].get('user_data', '')
check('marks removed: icon empty, pin/favourite gone', st == 200 and o2['props'].get('icon') == '' and json.loads(line or '{}').get(MP, {}).get('m', {}).get('v') == {'v': 1, 'o': 1500, 'c': 'blue'}
      and json.loads(line or '{}').get(MP, {}).get('pin', {}).get('d') == 1, f'{st} {j} {line}')
check('marks removed: foreign entry byte-identical', line.startswith('{"other.plugin":{"k":{"v":{"x":[1,"\\u00fc"]},"t":7}},  "' + MP + '":'), line)
# a note: favourite + pin
raw0 = text(u1, NOTE_MD)
st, j = s.post(f'note/{NOTE_MD}/marks', {'favourite': True, 'pin': True})
o3 = joplin_read(text(u1, NOTE_MD))
check('note marks: written', st == 200 and json.loads(o3['props'].get('user_data') or '{}').get(MP, {}).get('m', {}).get('v') == {'v': 1, 'f': True}
      and json.loads(o3['props'].get('user_data') or '{}').get(MP, {}).get('pin', {}).get('v') == 1 and o3['body'] == joplin_read(raw0)['body'], f'{st} {j} {o3["props"].get("user_data")}')
# a newer Multitool version is not ours to change
put_user_data(u1, mk_book, '{"' + MP + '":{"m":{"v":{"v":9},"t":1}}}')
rawv = text(u1, mk_book)
st, j = s.post(f'folder/{mk_book}/marks', {'color': 'red'})
check('marks: newer Multitool data version refused, nothing written', st == 403 and j.get('reason') == 'userdata' and text(u1, mk_book) == rawv, f'{st} {j}')
st, j = s.post(f'note/{TRASHED}/marks', {'pin': True})
check('marks: a note in the trash refused', st == 403 and j.get('reason') == 'trash', f'{st} {j}')
st, j = s.post(f'folder/{"a" * 32}/marks', {'pin': True})
check('marks: unknown notebook 404', st == 404, st)
# bulk
for bad in [{'action': 'x', 'items': [{'type': 'note', 'id': NOTE_MD}]}, {'action': 'trash', 'items': []},
            {'action': 'trash', 'items': [{'type': 'tag', 'id': NOTE_MD}]}, {'action': 'trash', 'items': [{'type': 'note', 'id': 'x'}]},
            {'action': 'trash', 'items': [{'type': 'note', 'id': NOTE_MD}, {'type': 'note', 'id': NOTE_MD}]},
            {'action': 'move', 'items': [{'type': 'note', 'id': NOTE_MD}], 'target': ''},
            {'action': 'move', 'items': [{'type': 'note', 'id': NOTE_MD}], 'target': 'zz'},
            {'action': 'trash', 'items': [{'type': 'note', 'id': NOTE_MD}] * 201}, {'action': 'trash', 'items': {'a': 1}}]:
    st, _ = s.post('bulk', bad)
    check(f'bulk: bad input 400 ({str(bad)[:60]})', st == 400, st)
st, j = s.post('create/note', {'folder': BOOK_TOP, 'title': 'Bulk A', 'body': 'a'})
na = j.get('id')
st, j = s.post('create/note', {'folder': BOOK_TOP, 'title': 'Bulk B', 'body': 'b'})
nb = j.get('id')
st, j = s.post('create/folder', {'parent': BOOK_TOP, 'title': 'Bulk F'})
fb = j.get('id')
before = sums(u1)
st, j = s.post('bulk', {'action': 'move', 'items': [{'type': 'note', 'id': na}, {'type': 'note', 'id': nb}], 'target': BOOK_SUB})
it = items(u1)
check('bulk move: both moved', st == 200 and j.get('ok') is True and j.get('done') == 2 and it[na]['props']['parent_id'] == BOOK_SUB == it[nb]['props']['parent_id'], f'{st} {j}')
unchanged(u1, before, {f'{na}.md', f'{nb}.md'}, 'bulk move')
# B30 (0.6): moved and moved back within the same second, the file keeps size and mtime, and Nextcloud keeps its etag
# (its scanner reuses the etag of an unchanged storage mtime): the index must still see the second move. Repeated until
# both moves landed in one second (the two answers' versions share the etag), else the case was not reached.
st, j = s.post('create/note', {'folder': BOOK_TOP, 'title': 'Same second', 'body': 's'})
ns = j.get('id')
in_list = lambda f: ns in [n['id'] for n in (s.json(f'notes?folder={f}')[1] or {}).get('notes', [])]
reached = stale = 0
for _ in range(15):
    if reached >= 3:
        break
    while time.time() % 1 > 0.2:
        time.sleep(0.05)
    _, j1 = s.post(f'note/{ns}/move', {'folder': BOOK_SUB})
    in_list(BOOK_SUB)  # the index reads the note in its new notebook
    _, j2 = s.post(f'note/{ns}/move', {'folder': BOOK_TOP})
    same = (j1 or {}).get('ver', 'a').split(':')[0] == (j2 or {}).get('ver', 'b').split(':')[0]
    if same:
        reached += 1
        stale += 0 if (in_list(BOOK_TOP) and not in_list(BOOK_SUB)) else 1
    else:
        in_list(BOOK_TOP)
    time.sleep(1.1)
check('B30: a note moved and moved back in one second is listed where it is (index not stale)', reached > 0 and stale == 0,
      f'same-second cases {reached}, stale {stale}')
s.post(f'note/{ns}/trash', {})
# stops at the first failing item: the one after it stays untouched
before = sums(u1)
st, j = s.post('bulk', {'action': 'trash', 'items': [{'type': 'note', 'id': na}, {'type': 'note', 'id': 'b' * 32}, {'type': 'note', 'id': nb}]})
it = items(u1)
codes = [r.get('code') for r in j.get('results', [])]
check('bulk trash: stops safely, reports each item', st == 200 and j.get('ok') is False and j.get('done') == 1 and codes == ['ok', 'notfound', 'skipped'] and j.get('stopped') == 'b' * 32
      and it[na]['props']['deleted_time'] not in ('', '0') and it[nb]['props']['deleted_time'] == '0', f'{st} {j}')
unchanged(u1, before, {f'{na}.md'}, 'bulk trash with a stop')
st, j = s.post('bulk', {'action': 'trash', 'items': [{'type': 'note', 'id': nb}, {'type': 'folder', 'id': fb}]})
it = items(u1)
check('bulk trash: note and notebook', st == 200 and j.get('done') == 2 and it[nb]['props']['deleted_time'] != '0' and it[fb]['props']['deleted_time'] != '0', f'{st} {j}')
st, j = s.post('bulk', {'action': 'move', 'items': [{'type': 'note', 'id': na}], 'target': BOOK_SUB})
check('bulk: first item fails (in the trash): its status, nothing done', st == 403 and j.get('reason') == 'trash', f'{st} {j}')

# ---- every file is a valid Joplin item ----
bad = [i for i, x in items(u1).items() if x is None or x['props'].get('id') != i or not x['props'].get('type_')]
check('every item file of the sync folder parses as Joplin reads it', bad == [], bad)
print(f'{checks - fails}/{checks} write checks passed')
sys.exit(1 if fails else 0)
