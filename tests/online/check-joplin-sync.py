#!/usr/bin/env python3
"""Real Joplin client against "edit a note in the online view" (0.4, .planning BEARBEITEN-0.4.md §11.4), run by
tests/online/check-joplin-sync.sh (throwaway container, one test user, synthetic data only).

The Joplin terminal app (JOPLIN = its main.js) syncs with the Nextcloud target (sync.target 5, the normal basic delta
algorithm of a remote Nextcloud) to the user's folder Joplin/, which is also the online view's sync folder:
 1 client A creates a notebook and notes, syncs;
 2 the server edits note X (online view edit route: title + text);
 3 A syncs: new title/text, updated_time/user_updated_time as the server wrote them, no conflict note, other notes
   unchanged, nothing uploaded back (also not by a second sync);
 4 A edits X locally, the server edits X too, A syncs: Joplin's own conflict note with A's text, X has the server's text;
 5 the server saves with a stale version (A synced a change in between): nothing overwritten, the text becomes a new
   normal note, which A receives as a normal note;
 6 a fresh client B syncs everything: same notebooks and notes as A, including A's conflict note (Joplin 3.7 syncs a
   conflict note that has a conflict_original_id: BaseItem.itemsThatNeedSync, @joplin/lib 3.7.1 models/BaseItem.js 639);
 6b the server restores an earlier version of X (0.5 B1, Nextcloud Versions): A and B fetch it as a normal change, no
   conflict, nothing uploaded back; restored as a note of its own it reaches A as a new normal note;
 6c stage C (0.5): the server creates a notebook, a sub-notebook and a note, moves them, sets and removes a tag, adds
   attachments (photo with and without its data, a text file) and removes a link, puts a note and a notebook into the
   trash and back; after each, A syncs: Joplin shows it right, uploads nothing, no other server file changed; a fresh
   client gets the same;
 6p 0.6 P1: the server sets a notebook's icon/colour/order/favourite/pin and a note's favourite/pin, moves two notes in
   one bulk request; A receives them, uploads nothing, keeps icon and user_data byte for byte when it writes the
   notebook itself (rename); a fresh client gets the same;
 6w the formatted editor (0.5) edits one paragraph and one checkbox of a rich note (tests/online/editor-edit.js, needs
   PW and CHROME): A and B read the note byte for byte outside the two edits;
 7 A turns on end-to-end encryption and syncs: the server refuses to open or save, nothing written.
Each server write waits a little over a second after the last sync: Joplin's WebDAV delta sees file times in whole
seconds (a second write in the same second as a fetch is seen only with the next change, BEARBEITEN-0.4.md §6.2).

env: NC, CONTAINER, DATA, JOPLIN, WORK (empty dir for the profiles), ST_USER, ST_PASS, SABOTAGE (optional, harness
probes: presync, dropfile; the server probes are patched in by the shell script). Exit 0 = all checks pass.
"""
import hashlib, http.cookiejar, json, os, re, sqlite3, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

NC = os.environ['NC']
C = os.environ['CONTAINER']
DATA = os.environ['DATA']
JOPLIN = os.environ['JOPLIN']
WORK = os.environ['WORK']
USER = os.environ['ST_USER']
PASS = os.environ['ST_PASS']
SABOTAGE = os.environ.get('SABOTAGE', '')
ONLINE = NC + '/index.php/apps/note4all/online/'
DAV = f'{NC}/remote.php/dav/files/{USER}/Joplin'
fails = 0
checks = 0


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'), flush=True)
    if not ok:
        fails += 1
    return ok


# --- Server side: files on the container's disk, parsed as Joplin reads them ---

def path(nid):
    return f'{DATA}/{USER}/files/Joplin/{nid}.md'


def disk(nid):
    r = subprocess.run(['docker', 'exec', C, 'cat', path(nid)], capture_output=True)
    return r.stdout.decode('utf-8') if r.returncode == 0 else ''


def disk_ids():
    r = subprocess.run(['docker', 'exec', C, 'ls', f'{DATA}/{USER}/files/Joplin'], capture_output=True, text=True)
    return sorted(f[:-3] for f in r.stdout.split() if re.fullmatch(r'[0-9a-f]{32}\.md', f))


def sha(s):
    return hashlib.sha256(s.encode('utf-8')).hexdigest()


def joplin_read(content):
    """Port of Joplin's BaseItem.unserialize() (title, body, props)."""
    lines = content.split('\n')
    out, body = {}, []
    for i in range(len(lines) - 1, -1, -1):
        line = lines[i].strip()
        if line == '':
            body = lines[:i]
            break
        p = line.index(':')
        out[line[:p].strip()] = line[p + 1:].strip()
    return {'title': body[0] if body else None, 'body': '\n'.join(body[2:]), 'props': out}


def iso_ms(s):
    m = re.fullmatch(r'(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d):(\d\d)\.(\d{3})Z', s or '')
    if not m:
        return 0
    import calendar
    return calendar.timegm(tuple(int(x) for x in m.groups()[:6])) * 1000 + int(m.group(7))


# --- The online view's edit routes, as the page calls them (login session, X-Note4ALL, requesttoken) ---

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class Session:
    def __init__(self):
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())
        page = self.req(NC + '/index.php/login')[2].decode()
        tok = re.search(r'data-requesttoken="([^"]+)"', page).group(1)
        st, h, _ = self.req(NC + '/index.php/login', data=urllib.parse.urlencode({'user': USER, 'password': PASS, 'requesttoken': tok}).encode(), headers={'Origin': NC})
        assert st == 303 and 'login' not in h.get('Location', ''), (st, h.get('Location'))

    def req(self, url, data=None, headers=None, method=None):
        r = urllib.request.Request(url, data=data, headers=headers or {}, method=method)
        try:
            with self.op.open(r, timeout=120) as resp:
                return resp.status, resp.headers, resp.read()
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read()

    @staticmethod
    def _json(body):
        try:
            return json.loads(body)
        except ValueError:
            return {}

    def source(self, nid):
        st, _, body = self.req(ONLINE + f'api/note/{nid}/source', headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})
        return st, self._json(body)

    def save(self, nid, title, body, ver):
        tok = json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']
        h = {'Content-Type': 'application/json', 'Sec-Fetch-Site': 'same-origin', 'X-Note4ALL': '1', 'requesttoken': tok}
        st, _, b = self.req(ONLINE + f'api/note/{nid}', data=json.dumps({'title': title, 'body': body, 'ver': ver}).encode(), headers=h, method='POST')
        return st, self._json(b)

    def versions(self, nid, rev=''):
        st, _, body = self.req(ONLINE + f'api/note/{nid}/versions' + (f'/{rev}' if rev else ''), headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})
        return st, self._json(body)

    def restore(self, nid, data):
        tok = json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']
        h = {'Content-Type': 'application/json', 'Sec-Fetch-Site': 'same-origin', 'X-Note4ALL': '1', 'requesttoken': tok}
        st, _, b = self.req(ONLINE + f'api/note/{nid}/restore', data=json.dumps(data).encode(), headers=h, method='POST')
        return st, self._json(b)

    def post(self, path, data=None, raw=None, ctype='application/json', query=None):
        tok = json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']
        h = {'Content-Type': ctype, 'Sec-Fetch-Site': 'same-origin', 'X-Note4ALL': '1', 'requesttoken': tok}
        url = ONLINE + 'api/' + path + ('?' + urllib.parse.urlencode(query) if query else '')
        st, _, b = self.req(url, data=raw if raw is not None else json.dumps(data or {}).encode(), headers=h, method='POST')
        return st, self._json(b)

    def json(self, path):
        st, _, body = self.req(ONLINE + 'api/' + path, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})
        return st, self._json(body)

    def etag(self, nid):
        auth = 'Basic ' + __import__('base64').b64encode(f'{USER}:{PASS}'.encode()).decode()
        st, _, b = self.req(f'{DAV}/{nid}.md', headers={'Authorization': auth, 'Depth': '0'}, method='PROPFIND')
        m = re.search(r'<d:getetag>(?:&quot;|")([^&"<]+)(?:&quot;|")</d:getetag>', b.decode())
        return m.group(1) if m else 'none'


# --- The Joplin client (terminal app), one profile per client ---

class Client:
    def __init__(self, name):
        self.name = name
        self.dir = f'{WORK}/{name}'
        os.makedirs(self.dir, exist_ok=True)
        self.batch(['config locale en_GB', 'config sync.target 5', f'config sync.5.path {DAV}',
                    f'config sync.5.username {USER}', f'config sync.5.password {PASS}'])

    def run(self, *args, timeout=300):
        r = subprocess.run(['node', JOPLIN, '--profile', self.dir] + list(args), capture_output=True, text=True, timeout=timeout)
        if r.returncode != 0:
            raise RuntimeError(f'joplin {args[0]} ({self.name}) exit {r.returncode}: {(r.stdout + r.stderr)[-400:]}')
        return r.stdout

    def batch(self, lines):
        f = f'{self.dir}/.batch'
        fd = os.open(f, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
        with os.fdopen(fd, 'w') as h:
            h.write('\n'.join(lines) + '\n')
        try:
            return self.run('batch', f)
        finally:
            os.remove(f)

    def sync(self):
        """Syncs; returns the report as {'Created local items': n, ...}."""
        out = self.run('sync')
        if 'Completed' not in out:
            raise RuntimeError(f'sync ({self.name}) did not complete: {out[-400:]}')
        rep = {}
        for k, v in re.findall(r'((?:Created|Updated|Deleted) (?:local|remote) items): (\d+)\.', out):
            rep[k] = max(rep.get(k, 0), int(v))
        return rep

    def db(self, sql, args=()):
        con = sqlite3.connect(f'file:{self.dir}/database.sqlite?mode=ro', uri=True)
        try:
            con.row_factory = sqlite3.Row
            return [dict(r) for r in con.execute(sql, args)]
        finally:
            con.close()

    def note(self, nid):
        r = self.db('SELECT * FROM notes WHERE id = ?', (nid,))
        return r[0] if r else None

    def notes(self):
        return self.db('SELECT id, parent_id, title, body, updated_time, user_updated_time, is_conflict, deleted_time FROM notes ORDER BY id')

    def conflicts(self):
        return self.db('SELECT * FROM notes WHERE is_conflict = 1')

    def folders(self):
        return self.db('SELECT id, parent_id, title FROM folders ORDER BY id')


def uploads(rep):
    return {k: v for k, v in rep.items() if 'remote' in k and v}


def pause():
    """Next write in a later second than the last fetch (Joplin's delta: file times in whole seconds)."""
    time.sleep(1.2)


def server_edit(s, nid, title, body):
    st, j = s.source(nid)
    if st != 200:
        return st, j, None
    pause()
    st2, j2 = s.save(nid, title, body, j['ver'])
    return st2, j2, j


def step(n, text):
    print(f'--- step {n}: {text}', flush=True)


s = Session()

# 1. Client A creates a notebook and notes, syncs.
step(1, 'client A creates a notebook and notes, syncs')
A = Client('A')
A.batch(['mkbook Synctest', 'use Synctest', 'mknote "Note X"', 'mknote "Note Y"', 'mknote "Note Z"', 'mknote "Note W"'])
ids = {n['title']: n['id'] for n in A.notes()}
X, Y, Z, W = ids['Note X'], ids['Note Y'], ids['Note Z'], ids['Note W']
BOOK = A.folders()[0]['id']
A.batch([f'set {X} body "Body of X from the client"', f'set {Y} body "Body of Y"', f'set {Z} body "Body of Z"',
         f'set {W} body "Body of W"'])
rep = A.sync()
check('1 A sync uploads the notebook and 4 notes', rep.get('Created remote items') == 5, str(rep))
check('1 all notes are on the server', all(disk(i) for i in (X, Y, Z, W)) and disk(BOOK) != '')
check('1 server file of X has the client text', joplin_read(disk(X))['body'] == 'Body of X from the client')

# 2. The server edits note X (title + text).
step(2, 'the server edits X through the online view edit route')
before = {i: A.note(i) for i in (Y, Z, W)}
x_old = A.note(X)
NEW_TITLE = 'Note X edited online ÄÖÜ'
NEW_BODY = 'Line one from the online view\n\n- [ ] a task\n\nkey: value line that is text\nEmoji 🚀'
st, j, src = server_edit(s, X, NEW_TITLE, NEW_BODY)
check('2 source of X: 200, editable, text as the client wrote it', src is not None and src.get('editable') is True and src.get('body') == 'Body of X from the client', str(src)[:200])
check('2 save X: 200 ok', st == 200 and j.get('ok') is True, f'{st} {j}')
x_file = disk(X)
x_srv = joplin_read(x_file)
check('2 server file of X has the new title and text', x_srv['title'] == NEW_TITLE and x_srv['body'] == NEW_BODY, str(x_srv)[:200])
check('2 server bumped updated_time past the client\'s', iso_ms(x_srv['props'].get('updated_time')) > x_old['updated_time'],
      f"{x_srv['props'].get('updated_time')} vs {x_old['updated_time']}")

# 3. A syncs: takes the server version, no conflict, nothing else changes, nothing uploaded back.
step(3, 'client A syncs the server edit')
rep = A.sync()
x_new = A.note(X)
check('3 A shows the new title', x_new['title'] == NEW_TITLE, repr(x_new['title']))
check('3 A shows the new text', x_new['body'] == NEW_BODY, repr(x_new['body'])[:200])
check('3 A updated_time = the one the server wrote', x_new['updated_time'] == iso_ms(x_srv['props']['updated_time']),
      f"{x_new['updated_time']} vs {x_srv['props']['updated_time']}")
check('3 A user_updated_time = the one the server wrote', x_new['user_updated_time'] == iso_ms(x_srv['props']['user_updated_time']),
      f"{x_new['user_updated_time']} vs {x_srv['props']['user_updated_time']}")
check('3 A created_time unchanged', x_new['created_time'] == x_old['created_time'])
check('3 no conflict note in A', A.conflicts() == [], str([c['title'] for c in A.conflicts()]))
check('3 the sync reports one updated local item, no upload', rep.get('Updated local items') == 1 and not uploads(rep), str(rep))
check('3 other notes unchanged in A', all(A.note(i) == before[i] for i in (Y, Z, W)))
rep = A.sync()
check('3 second sync: nothing uploaded or fetched', not rep, str(rep))
check('3 server file of X still as the server wrote it', disk(X) == x_file)

# 4. A edits X locally (no sync), the server edits X too, A syncs: Joplin's normal conflict note.
step(4, 'X changed in A (not synced) and on the server, then A syncs')
LOCAL_BODY = 'Local change of X in client A'
A.batch([f'set {X} body "{LOCAL_BODY}"'])
if SABOTAGE == 'presync':  # probe: A's change reaches the server first, so there is no conflict
    A.sync()
SRV4_BODY = 'Second online edit of X'
st, j, _ = server_edit(s, X, NEW_TITLE, SRV4_BODY)
check('4 save X on the server: 200 ok', st == 200 and j.get('ok') is True, f'{st} {j}')
rep = A.sync()
conf = A.conflicts()
check('4 Joplin created exactly one conflict note', len(conf) == 1, str([c['title'] for c in conf]))
check('4 the conflict note keeps A\'s local text', len(conf) == 1 and conf[0]['body'] == LOCAL_BODY, str(conf)[:300])
check('4 the conflict note points to X', len(conf) == 1 and conf[0]['conflict_original_id'] == X, str(conf)[:300])
check('4 X in A has the server text', A.note(X)['body'] == SRV4_BODY, repr(A.note(X)['body']))
check('4 server file of X still has the server text', joplin_read(disk(X))['body'] == SRV4_BODY)
check('4 other notes unchanged in A', all(A.note(i) == before[i] for i in (Y, Z, W)))
check('4 nothing lost: the conflict note reached the server too (Joplin 3.7 syncs it)', len(conf) == 1 and joplin_read(disk(conf[0]['id']))['body'] == LOCAL_BODY,
      str(rep))

# 5. Stale version token: the server saves after A synced a change in between -> copy as a normal note.
step(5, 'server save with a stale version (A synced a change in between)')
st, src = s.source(Y)
check('5 source of Y: 200', st == 200, f'{st} {src}')
pause()
A_Y = 'Change of Y by client A between open and save'
A.batch([f'set {Y} body "{A_Y}"'])
rep = A.sync()
check('5 A uploaded its change of Y', rep.get('Updated remote items') == 1, str(rep))
y_file = disk(Y)
ids_before = disk_ids()
SRV_Y = 'Online text of Y, written against the old version'
pause()
st, j = s.save(Y, 'Note Y online', SRV_Y, src.get('ver', ''))
check('5 save with the stale version: 409 conflict with a copy', st == 409 and j.get('conflict') is True and re.fullmatch(r'[0-9a-f]{32}', j.get('copyId', '')) is not None, f'{st} {j}')
COPY = j.get('copyId', '')
check('5 server file of Y not overwritten', disk(Y) == y_file)
check('5 exactly one new file on the server: the copy', sorted(set(disk_ids()) - set(ids_before)) == [COPY], str(sorted(set(disk_ids()) - set(ids_before))))
cp = joplin_read(disk(COPY)) if COPY else {'props': {}, 'body': None}
check('5 the copy is a normal note in the same notebook', cp['props'].get('is_conflict') == '0' and cp['props'].get('parent_id') == BOOK and cp['props'].get('type_') == '1', str(cp['props'])[:300])
n_conf = len(A.conflicts())
rep = A.sync()
an = A.note(COPY) if COPY else None
check('5 A received the copy', an is not None and rep.get('Created local items') == 1, str(rep))
check('5 in A the copy is a normal note (not a conflict)', an is not None and an['is_conflict'] == 0 and an['deleted_time'] == 0, str(an)[:300])
check('5 in A the copy has the online text and title', an is not None and an['body'] == SRV_Y and an['title'] == j.get('copyTitle'), str(an)[:300])
check('5 in A the copy is in the notebook', an is not None and an['parent_id'] == BOOK)
check('5 Y in A keeps A\'s text', A.note(Y)['body'] == A_Y)
check('5 no new conflict note in A', len(A.conflicts()) == n_conf)
copy_file = disk(COPY) if COPY else ''
rep = A.sync()
check('5 next sync: nothing uploaded, copy unchanged on the server', not uploads(rep) and (disk(COPY) if COPY else '') == copy_file, str(rep))

# 6. A fresh client B syncs everything: same content as A.
step(6, 'a fresh client B syncs from scratch')
if SABOTAGE == 'dropfile':  # probe: one note missing on the server
    subprocess.run(['docker', 'exec', C, 'rm', path(W)], check=True)
    subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', 'occ', 'files:scan', '--path', f'{USER}/files/Joplin'], capture_output=True)
B = Client('B')
B.sync()
a_notes = A.notes()
b_notes = B.notes()
check('6 B has the same notes as A, conflict note included (id, notebook, title, text, times, flags)', a_notes == b_notes,
      f'A only: {[n["title"] for n in a_notes if n not in b_notes]}, B only: {[n["title"] for n in b_notes if n not in a_notes]}')
check('6 B has the same notebooks as A', A.folders() == B.folders())
check('6 B has A\'s conflict note with A\'s local text', [c['body'] for c in B.conflicts()] == [LOCAL_BODY], str([c['title'] for c in B.conflicts()]))
check('6 B has X as the server wrote it last', (B.note(X) or {}).get('body') == SRV4_BODY)
check('6 B has the copy as a normal note', (B.note(COPY) or {}).get('is_conflict') == 0 and (B.note(COPY) or {}).get('body') == SRV_Y)

# 6b. Restore an earlier version (0.5 B1): the server writes the old text as a new current version; the clients fetch it
# as a normal change (no conflict note, nothing uploaded back); as a note of its own it arrives as a new normal note.
step('6b', 'the server restores an earlier version of X (Nextcloud Versions); A and B sync')
st, j = s.versions(X)
vs = j.get('versions', [])
old_rev = None
for v in vs:
    if v['current']:
        continue
    st2, j2 = s.versions(X, v['rev'])
    if st2 == 200 and j2.get('body') == 'Body of X from the client':
        old_rev, cur_ver, old_title = v['rev'], j2['current']['ver'], j2['title']
        break
check('6b X has versions in Nextcloud, one with the first client text', st == 200 and j.get('available') is True and old_rev is not None, f'{st} {len(vs)}')
n_conf = len(A.conflicts())
pause()
st, j = s.restore(X, {'rev': old_rev or 'x', 'ver': cur_ver if old_rev else 'a:' + '0' * 64, 'copy': False})
check('6b restore: 200 ok', st == 200 and j.get('ok') is True, f'{st} {j}')
x_srv = joplin_read(disk(X))
check('6b server file of X has the old title and text again', x_srv['title'] == old_title and x_srv['body'] == 'Body of X from the client' if old_rev else False, str(x_srv)[:200])
x_file = disk(X)
rep = A.sync()
check('6b A shows the restored text, as a normal update', A.note(X)['body'] == 'Body of X from the client' and rep.get('Updated local items') == 1 and not uploads(rep), f'{rep} {A.note(X)["body"]!r}')
check('6b no new conflict note in A', len(A.conflicts()) == n_conf)
rep = A.sync()
check('6b second sync: nothing uploaded or fetched, the file as the server wrote it', not rep and disk(X) == x_file, str(rep))
B.sync()
check('6b B has the restored text', (B.note(X) or {}).get('body') == 'Body of X from the client')
pause()
ids_before = disk_ids()
st, j = s.restore(X, {'rev': old_rev or 'x', 'copy': True})
NEWC = j.get('copyId', '')
check('6b restore as a note of its own: 200 copied, exactly one new file', st == 200 and j.get('copied') is True and sorted(set(disk_ids()) - set(ids_before)) == [NEWC], f'{st} {j}')
rep = A.sync()
an = A.note(NEWC) if NEWC else None
check('6b A received it as a normal note in the notebook with the old text', an is not None and an['is_conflict'] == 0 and an['parent_id'] == BOOK
      and an['body'] == 'Body of X from the client' and an['title'] == j.get('copyTitle') and rep.get('Created local items') == 1 and not uploads(rep), f'{rep} {str(an)[:200]}')
check('6b X in A unchanged by it', A.note(X)['body'] == 'Body of X from the client')

# 6c. Stage C (0.5): every new write type through the server, then the client syncs; nothing else changes.
def server_sums():
    r = subprocess.run(['docker', 'exec', C, 'sh', '-c', f'cd {DATA}/{USER}/files/Joplin && find . -type f ! -path "./locks/*" ! -path "./temp/*" -exec sha256sum {{}} +'],
                       capture_output=True, text=True)
    return {p[2:]: h for h, p in (l.split('  ', 1) for l in r.stdout.splitlines())}


def others_same(before, touched, name):
    now = server_sums()
    changed = sorted(p for p in set(before) | set(now) if before.get(p) != now.get(p) and p not in touched)
    return check(name + ': no other server file changed', changed == [], changed)


def a_rows(sql, args=()):
    return A.db(sql, args)


step('6c', 'stage C: create, move, tags, attachments, trash through the server; A syncs')
A.sync()
pause()
before = server_sums()
st, j = s.post('create/folder', {'parent': '', 'title': 'Online Buch'})
NB = j.get('id', '')
st2, j2 = s.post('create/folder', {'parent': NB, 'title': 'Online Unterbuch'})
NSB = j2.get('id', '')
st3, j3 = s.post('create/note', {'folder': NSB, 'title': 'Online neu', 'body': 'Neu im Browser\n\n- [ ] Häkchen'})
NN = j3.get('id', '')
check('6c create notebook, sub-notebook, note: 200', st == 200 and st2 == 200 and st3 == 200, f'{st} {st2} {st3} {j3}')
others_same(before, {NB + '.md', NSB + '.md', NN + '.md'}, '6c create')
rep = A.sync()
fa = {f['id']: f for f in A.folders()}
na = A.note(NN) or {}
check('6c A received 3 items, uploaded nothing', rep.get('Created local items') == 3 and not uploads(rep), str(rep))
check('6c A: notebooks with titles and parents', fa.get(NB, {}).get('title') == 'Online Buch' and fa.get(NB, {}).get('parent_id') == ''
      and fa.get(NSB, {}).get('parent_id') == NB and fa.get(NSB, {}).get('title') == 'Online Unterbuch', str({k: fa.get(k) for k in (NB, NSB)}))
check('6c A: the note in the sub-notebook with title and text', na.get('parent_id') == NSB and na.get('title') == 'Online neu'
      and na.get('body') == 'Neu im Browser\n\n- [ ] Häkchen' and na.get('is_conflict') == 0 and na.get('deleted_time') == 0, str(na)[:300])
rep = A.sync()
check('6c second sync: nothing', not rep, str(rep))

pause()
before = server_sums()
st, j = s.post(f'note/{NN}/move', {'folder': BOOK})
st2, j2 = s.post(f'folder/{NSB}/move', {'parent': ''})
check('6c move note to "Synctest", sub-notebook to the top: 200', st == 200 and j.get('from') == NSB and st2 == 200 and j2.get('from') == NB, f'{st} {j} {st2} {j2}')
others_same(before, {NN + '.md', NSB + '.md'}, '6c move')
rep = A.sync()
check('6c A: note moved, notebook moved, 2 updates, nothing uploaded', (A.note(NN) or {}).get('parent_id') == BOOK
      and {f['id']: f for f in A.folders()}.get(NSB, {}).get('parent_id') == '' and rep.get('Updated local items') == 2 and not uploads(rep), str(rep))
check('6c A: the moved note kept title and text', (A.note(NN) or {}).get('body') == 'Neu im Browser\n\n- [ ] Häkchen')

pause()
before = server_sums()
st, j = s.post(f'note/{NN}/tags', {'create': 'Online Tag'})
TG = (j.get('tag') or {}).get('id', '')
check('6c new tag on the note: 200', st == 200 and re.fullmatch(r'[0-9a-f]{32}', TG or ''), f'{st} {j}')
new_files = set(server_sums()) - set(before)
rep = A.sync()
tags = a_rows('SELECT id, title FROM tags')
nt = a_rows('SELECT note_id, tag_id FROM note_tags WHERE note_id = ?', (NN,))
check('6c A: the tag and the link', {'id': TG, 'title': 'Online Tag'} in tags and nt == [{'note_id': NN, 'tag_id': TG}] and not uploads(rep), f'{rep} {tags} {nt}')
pause()
before = server_sums()
st, j = s.post(f'note/{NN}/tags', {'remove': TG})
check('6c remove the tag: 200, its link file gone', st == 200 and j.get('removed') == 1 and len(set(before) - set(server_sums())) == 1, f'{st} {j}')
rep = A.sync()
check('6c A: the link gone, the tag stays, nothing uploaded', a_rows('SELECT * FROM note_tags WHERE note_id = ?', (NN,)) == []
      and {'id': TG, 'title': 'Online Tag'} in a_rows('SELECT id, title FROM tags') and not uploads(rep), str(rep))

pause()
JPG = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '../share/fixtures/geo/geo.jpg'), 'rb').read()
before = server_sums()
st, j = s.post(f'note/{NN}/attach', raw=JPG, ctype='application/octet-stream', query={'name': 'Foto Baustelle.jpg', 'keep': '1', 'append': '1'})
R1 = j.get('id', '')
st2, j2 = s.post(f'note/{NN}/attach', raw=JPG, ctype='application/octet-stream', query={'name': 'ohne Ort.jpg', 'keep': '0', 'append': '1'})
R2 = j2.get('id', '')
st3, j3 = s.post(f'note/{NN}/attach', raw='Liste\nzwei\n'.encode(), ctype='application/octet-stream', query={'keep': '1', 'name': 'liste.txt', 'append': '1'})
R3 = j3.get('id', '')
check('6c three attachments (photo kept, photo cleaned, text file): 200', st == 200 and st2 == 200 and st3 == 200, f'{st} {j} {st2} {j2} {st3} {j3}')
others_same(before, {NN + '.md'} | {f'{r}.md' for r in (R1, R2, R3)} | {f'.resource/{r}' for r in (R1, R2, R3)}, '6c attach')
rep = A.sync()
res = {r['id']: r for r in a_rows('SELECT id, title, mime, size, file_extension FROM resources')}
check('6c A: 3 resources with name, type and size', res.get(R1, {}).get('mime') == 'image/jpeg' and res.get(R1, {}).get('title') == 'Foto Baustelle.jpg'
      and res.get(R1, {}).get('size') == len(JPG) and res.get(R3, {}).get('mime') == 'text/plain' and res.get(R3, {}).get('file_extension') == 'txt'
      and not uploads(rep), f'{rep} {res}')
blob = lambda rid, ext: open(f'{A.dir}/resources/{rid}.{ext}', 'rb').read() if os.path.exists(f'{A.dir}/resources/{rid}.{ext}') else None
check('6c A: the kept photo byte for byte', blob(R1, 'jpg') == JPG)
b2 = blob(R2, 'jpg') or b''
check('6c A: the cleaned photo without capture time and place', b2.startswith(b'\xff\xd8') and b'2026:12:24' not in b2 and b'GPS' not in b2 and len(b2) < len(JPG))
check('6c A: the text file', blob(R3, 'txt') == 'Liste\nzwei\n'.encode())
body = (A.note(NN) or {}).get('body', '')
check('6c A: the three links at the end of the text, in order', body.endswith(f'![Foto Baustelle.jpg](:/{R1})\n\n![ohne Ort.jpg](:/{R2})\n\n[liste.txt](:/{R3})'), body[-200:])
pause()
st, j = s.post(f'note/{NN}/unlink', {'resource': R2})
rep = A.sync()
check('6c remove one link: A has the text without it, the resource stays', st == 200 and f':/{R2}' not in (A.note(NN) or {}).get('body', '')
      and f':/{R1}' in (A.note(NN) or {}).get('body', '') and R2 in {r['id'] for r in a_rows('SELECT id FROM resources')} and not uploads(rep), f'{st} {rep}')

pause()
before = server_sums()
st, j = s.post(f'note/{NN}/trash', {})
rep = A.sync()
check('6c trash the note: A has it in the trash (deleted_time), nothing uploaded', st == 200 and (A.note(NN) or {}).get('deleted_time', 0) > 0
      and not uploads(rep), f'{st} {rep} {(A.note(NN) or {}).get("deleted_time")}')
others_same(before, {NN + '.md'}, '6c trash note')
pause()
st, j = s.post(f'note/{NN}/untrash', {})
rep = A.sync()
check('6c restore it: A has it back in its notebook', st == 200 and (A.note(NN) or {}).get('deleted_time') == 0 and (A.note(NN) or {}).get('parent_id') == BOOK
      and not uploads(rep), f'{st} {j} {rep}')
st, j = s.post('create/note', {'folder': NB, 'title': 'Im Online-Buch', 'body': 'x'})
NB_NOTE = j.get('id', '')
st, j = s.post(f'folder/{NSB}/move', {'parent': NB})
A.sync()
s.json('tree')
pause()
before = server_sums()
st, j = s.post(f'folder/{NB}/trash', {})
check('6c trash the notebook: 1 note and 1 sub-notebook went along', st == 200 and j.get('notes') == 1 and j.get('folders') == 1, f'{st} {j}')
others_same(before, {NB + '.md', NSB + '.md', NB_NOTE + '.md'}, '6c trash notebook')
rep = A.sync()
fa = {f['id']: f for f in A.db('SELECT id, deleted_time FROM folders')}
check('6c A: notebook, sub-notebook and note in the trash', fa.get(NB, {}).get('deleted_time', 0) > 0 and fa.get(NSB, {}).get('deleted_time', 0) > 0
      and (A.note(NB_NOTE) or {}).get('deleted_time', 0) > 0 and not uploads(rep), f'{rep} {fa.get(NB)} {fa.get(NSB)}')
pause()
s.json('tree')
st, j = s.post(f'folder/{NB}/untrash', {})
rep = A.sync()
fa = {f['id']: f for f in A.db('SELECT id, deleted_time FROM folders')}
check('6c restore the notebook: all back in A', st == 200 and fa.get(NB, {}).get('deleted_time') == 0 and fa.get(NSB, {}).get('deleted_time') == 0
      and (A.note(NB_NOTE) or {}).get('deleted_time') == 0 and not uploads(rep), f'{st} {j} {rep}')

# 6e. Stage E (0.5): rename a notebook; a notebook trash that stopped midway, restored as a whole.
step('6e', 'stage E: rename a notebook (server and Joplin), an interrupted notebook trash restored as a whole; A syncs')
pause()
before = server_sums()
f0 = {f['id']: f for f in A.db('SELECT id, title, updated_time, user_updated_time FROM folders')}.get(NB, {})
st, j = s.post(f'folder/{NB}/rename', {'title': 'Online Buch neu', 'from': 'Online Buch'})
check('6e rename on the server: 200', st == 200 and j.get('title') == 'Online Buch neu', f'{st} {j}')
others_same(before, {NB + '.md'}, '6e rename')
rep = A.sync()
f1 = {f['id']: f for f in A.db('SELECT id, title, parent_id, updated_time, user_updated_time FROM folders')}.get(NB, {})
check('6e A: the new name, one update, nothing uploaded', f1.get('title') == 'Online Buch neu' and rep.get('Updated local items') == 1 and not uploads(rep), f'{rep} {f1}')
check('6e A: updated_time and user_updated_time later than before (as Joplin\'s own rename)', f1.get('updated_time', 0) > f0.get('updated_time', 0)
      and f1.get('user_updated_time', 0) > f0.get('user_updated_time', 0), f'{f0} {f1}')
pause()
A.run('ren', NB, 'Joplin Name')
rep = A.sync()
check('6e Joplin renames it, syncs: uploaded', uploads(rep) != {}, str(rep))
s.json('tree')
before = server_sums()
st, j = s.post(f'folder/{NB}/rename', {'title': 'Zurück', 'from': 'Online Buch neu'})
check('6e a server rename with the name before Joplin\'s: 403 conflict, nothing written', st == 403 and j.get('reason') == 'conflict', f'{st} {j}')
others_same(before, set(), '6e refused rename')
st, j = s.post(f'folder/{NB}/rename', {'title': 'Online Buch', 'from': 'Joplin Name'})
rep = A.sync()
check('6e rename back from Joplin\'s name: A has it, nothing uploaded', st == 200 and {f['id']: f for f in A.folders()}.get(NB, {}).get('title') == 'Online Buch'
      and not uploads(rep), f'{st} {j} {rep}')
# interrupted notebook trash: a note file that cannot be written (read-only on the disk) stops it midway
st, j = s.post('create/folder', {'parent': '', 'title': 'Halb weg'})
HF = j.get('id', '')
HN = [s.post('create/note', {'folder': HF, 'title': f'Halb {k}', 'body': k})[1].get('id', '') for k in ('a', 'b', 'c')]
rep = A.sync()
s.json('tree')
pause()
# the notes are trashed in index order; make the last one of them read-only. A note restored after a try moves to
# the end of that order, so it is the next one to block; else the next one not tried yet
blocked = None
tries = []
queue = list(HN)
for _ in range(6):
    if not queue:
        break
    cand = queue.pop(0)
    subprocess.run(['docker', 'exec', C, 'chmod', '444', f'{DATA}/{USER}/files/Joplin/{cand}.md'])
    st, j = s.post(f'folder/{HF}/trash', {})
    subprocess.run(['docker', 'exec', C, 'chmod', '644', f'{DATA}/{USER}/files/Joplin/{cand}.md'])
    gone = [n for n in HN if joplin_read(disk(n))['props'].get('deleted_time', '0') != '0']
    tries.append((cand[:6], st, j.get('reason'), [n[:6] for n in gone]))
    if len(gone) == 2:
        blocked = cand
        break
    for n in gone:  # not the state wanted (fewer than two went): back, it is last now
        tries.append(('untrash', n[:6]) + s.post(f'note/{n}/untrash', {}))
        queue.insert(0, n)
    s.json('tree')
check('6e interrupted trash (setup): two notes in the trash, the third and the notebook not', blocked is not None
      and joplin_read(disk(HF))['props'].get('deleted_time') == '0', f'{blocked} {st} {j} {tries}')
rep = A.sync()
an = {n['id']: n for n in A.notes()}
check('6e A: the two notes in the trash, the notebook not, nothing uploaded', sum(1 for n in HN if an.get(n, {}).get('deleted_time', 0) > 0) == 2
      and {f['id']: f for f in A.db('SELECT id, deleted_time FROM folders')}.get(HF, {}).get('deleted_time') == 0 and not uploads(rep), f'{rep}')
s.json('tree')
st, tr = s.json('trash')
g = [x for x in tr.get('groups', []) if sorted(i['id'] for i in x.get('items', [])) == sorted(n for n in HN if n != blocked)]
check('6e the trash list shows them as one entry', len(g) == 1, str(tr)[:300])
pause()
conf0 = len(A.conflicts())
st, j = s.post('trash/restore', {'time': g[0]['time'] if g else '1'})
rep = A.sync()
an = {n['id']: n for n in A.notes()}
check('6e restore as a whole: A has all three back, nothing uploaded, no conflict note', st == 200 and j.get('notes') == 2
      and all(an.get(n, {}).get('deleted_time') == 0 for n in HN) and not uploads(rep) and len(A.conflicts()) == conf0, f'{st} {j} {rep} {[an.get(n, {}).get("deleted_time") for n in HN]}')
# critic 0.5 E3 M1: notes deleted together in Joplin (multi-select delete: Note.batchDelete gives them one
# deleted_time) are not an interrupted notebook trash: trashing their notebook online keeps their time, restoring the
# notebook online leaves them in Joplin's trash
st, j = s.post('create/folder', {'parent': '', 'title': 'Mehrfach Joplin'})
MB = j.get('id', '')
MN = [s.post('create/note', {'folder': MB, 'title': t, 'body': t})[1].get('id', '') for t in ('Mjx eins', 'Mjx zwei', 'Anders drei')]
A.sync()
A.batch(['use "Mehrfach Joplin"', 'rmnote -f "Mjx*"'])
dts = [A.note(n)['deleted_time'] for n in MN]
check('6e Joplin multi-delete (rmnote of two notes): one deleted_time for both, the third not', dts[0] > 0 and dts[0] == dts[1] and dts[2] == 0, str(dts))
A.sync()
s.json('tree')
pause()
st, tr = s.json('trash')
g = [x for x in tr.get('groups', []) if sorted(i['id'] for i in x.get('items', [])) == sorted(MN[:2])]
check('6e the trash list: one entry, not called a notebook trash that stopped (run false)', len(g) == 1 and g[0].get('run') is False, str(tr)[:300])
st, j = s.post(f'folder/{MB}/trash', {})
rep = A.sync()
an = {n['id']: n for n in A.notes()}
check('6e notebook trashed online: A has it and the third note in the trash, the two keep Joplin\'s own time', st == 200
      and [an[n]['deleted_time'] for n in MN[:2]] == dts[:2] and an[MN[2]]['deleted_time'] > 0
      and {f['id']: f for f in A.db('SELECT id, deleted_time FROM folders')}.get(MB, {}).get('deleted_time', 0) > 0 and not uploads(rep), f'{st} {j} {rep}')
s.json('tree')
pause()
st, j = s.post(f'folder/{MB}/untrash', {})
rep = A.sync()
an = {n['id']: n for n in A.notes()}
check('6e notebook restored online: A has it and the third note back, the two deleted in Joplin stay in the trash', st == 200
      and an[MN[2]]['deleted_time'] == 0 and [an[n]['deleted_time'] for n in MN[:2]] == dts[:2]
      and {f['id']: f for f in A.db('SELECT id, deleted_time FROM folders')}.get(MB, {}).get('deleted_time') == 0 and not uploads(rep), f'{st} {j} {rep}')
# a notebook trashed in Joplin itself (Folder.batchDelete: notes, sub-notebook and notebook some ms apart), one of its
# notes deleted on its own 10 s before: the online restore brings back everything within 2 s, not that note
A.batch(['mkbook "Joplin Weg"', 'use "Joplin Weg"', 'mknote "Jw eins"', 'mknote "Jw frueh"', 'mkbook -p "Joplin Weg" "Jw Unter"', 'use "Jw Unter"', 'mknote "Jw zwei"'])
jf = {f['title']: f['id'] for f in A.db('SELECT id, title FROM folders')}
jn = {n['title']: n['id'] for n in A.notes()}
A.batch(['use "Joplin Weg"', 'rmnote -f "Jw frueh"'])
time.sleep(10)
A.run('rmbook', '-f', 'Joplin Weg')
jt = {n: A.note(jn[n])['deleted_time'] for n in ('Jw eins', 'Jw zwei', 'Jw frueh')}
jft = {f['title']: f['deleted_time'] for f in A.db('SELECT title, deleted_time FROM folders')}
check('6e Joplin trashes a notebook: times some ms apart (not one), the early note 10 s before',
      len({jt['Jw eins'], jt['Jw zwei'], jft['Joplin Weg'], jft['Jw Unter']}) > 1 and abs(jft['Joplin Weg'] - jt['Jw eins']) <= 2000
      and jft['Joplin Weg'] - jt['Jw frueh'] >= 10000, f'{jt} {jft}')
A.sync()
s.json('tree')
pause()
st, j = s.post(f'folder/{jf["Joplin Weg"]}/untrash', {})
rep = A.sync()
an = {n['id']: n for n in A.notes()}
fa = {f['id']: f for f in A.db('SELECT id, deleted_time FROM folders')}
check('6e online restore of that notebook: it, its sub-notebook and both notes back in A, the early note stays in the trash', st == 200
      and fa[jf['Joplin Weg']]['deleted_time'] == 0 and fa[jf['Jw Unter']]['deleted_time'] == 0 and an[jn['Jw eins']]['deleted_time'] == 0
      and an[jn['Jw zwei']]['deleted_time'] == 0 and an[jn['Jw frueh']]['deleted_time'] > 0 and not uploads(rep), f'{st} {j} {rep}')
rep = A.sync()
check('6c next sync: nothing', not rep, str(rep))
C2 = Client('C')
C2.sync()
check('6c a fresh client gets the same notes and notebooks as A', A.notes() == C2.notes() and A.folders() == C2.folders(),
      f'A only: {[n["title"] for n in A.notes() if n not in C2.notes()]}')
check('6c a fresh client gets the same tags, links and resources', A.db('SELECT id, title FROM tags ORDER BY id') == C2.db('SELECT id, title FROM tags ORDER BY id')
      and A.db('SELECT note_id, tag_id FROM note_tags ORDER BY note_id, tag_id') == C2.db('SELECT note_id, tag_id FROM note_tags ORDER BY note_id, tag_id')
      and A.db('SELECT id, mime, size FROM resources ORDER BY id') == C2.db('SELECT id, mime, size FROM resources ORDER BY id'))
# 6p. 0.6 P1 (D-cad): marks through the server (Joplin's icon, the Multitool's user_data entry m, favourite/pin of a
# note) and a bulk move; Joplin keeps them (also through its own later change of the notebook) and shows the icon.
step('6p', 'marks (icon, colour, pin, favourite) and a bulk move through the server; Joplin keeps them')
MP = 'io.github.notdirk.notebook-multitool'
A.batch(['mkbook "Marken Sync"', 'use "Marken Sync"', 'mknote "Mk eins"', 'mknote "Mk zwei"'])
A.sync()
MB = next(f['id'] for f in A.folders() if f['title'] == 'Marken Sync')
MK = sorted(n['id'] for n in A.notes() if n['title'] in ('Mk eins', 'Mk zwei'))
pause()
before = server_sums()
st, j = s.post(f'folder/{MB}/marks', {'icon': '🌱', 'color': 'green', 'order': 700, 'favourite': True, 'pin': True})
st2, j2 = s.post(f'note/{MK[0]}/marks', {'favourite': True, 'pin': True})
check('6p marks of a notebook and a note: 200', st == 200 and st2 == 200, f'{st} {j} {st2} {j2}')
others_same(before, {MB + '.md', MK[0] + '.md'}, '6p marks')
srv_book = disk(MB)
rep = A.sync()
fa = A.db('SELECT icon, user_data, title FROM folders WHERE id = ?', (MB,))[0]
na = A.db('SELECT user_data, body FROM notes WHERE id = ?', (MK[0],))[0]
icon = json.loads(fa['icon'] or '{}')
WANT_M = {'v': 1, 'o': 700, 'f': True, 'c': 'green'}  # D-cb1: the pin is its own key
check('6p A: 2 updates, nothing uploaded', rep.get('Updated local items') == 2 and not uploads(rep), str(rep))
# Joplin shows a notebook's icon from folders.icon (Folder.unserializeIcon -> FolderIcon, type 1 = emoji)
check('6p A: Joplin has the icon as an emoji icon', icon.get('type') == 1 and icon.get('emoji') == '🌱', fa['icon'])
check('6p A: Joplin has the Multitool entry m', json.loads(fa['user_data'] or '{}').get(MP, {}).get('m', {}).get('v') == WANT_M, fa['user_data'])
check('6p A: the note has favourite + pin', json.loads(na['user_data'] or '{}').get(MP, {}).get('m', {}).get('v') == {'v': 1, 'f': True}
      and json.loads(na['user_data'] or '{}').get(MP, {}).get('pin', {}).get('v') == 1, na['user_data'])
check('6p A: the notebook pin in its own key', json.loads(fa['user_data'] or '{}').get(MP, {}).get('pin', {}).get('v') == 1, fa['user_data'])
rep = A.sync()
check('6p second sync: nothing', not rep, str(rep))
# Joplin changes the notebook itself: it writes the item back with icon and user_data as they were
A.batch(['ren "Marken Sync" "Marken Sync neu"'])
rep = A.sync()
back = joplin_read(disk(MB))
srv = joplin_read(srv_book)
check('6p Joplin renamed the notebook: uploaded 1', rep.get('Updated remote items') == 1, str(rep))
check('6p after Joplin wrote it: icon and user_data byte-identical', back['props'].get('icon') == srv['props'].get('icon')
      and back['props'].get('user_data') == srv['props'].get('user_data') and back['title'] == 'Marken Sync neu',
      f"{back['props'].get('icon')} {back['props'].get('user_data')}")
D = Client('D')
D.sync()
fd = D.db('SELECT icon, user_data FROM folders WHERE id = ?', (MB,))
check('6p a fresh client gets icon and user_data', fd and fd[0]['icon'] == fa['icon'] and fd[0]['user_data'] == fa['user_data'], str(fd))
pause()
before = server_sums()
st, j = s.post('bulk', {'action': 'move', 'items': [{'type': 'note', 'id': MK[0]}, {'type': 'note', 'id': MK[1]}], 'target': BOOK})
check('6p bulk move of 2 notes: 200, done 2', st == 200 and j.get('ok') is True and j.get('done') == 2, f'{st} {j}')
others_same(before, {MK[0] + '.md', MK[1] + '.md'}, '6p bulk move')
rep = A.sync()
check('6p A: both notes in "Synctest", nothing uploaded', all((A.note(n) or {}).get('parent_id') == BOOK for n in MK) and rep.get('Updated local items') == 2 and not uploads(rep), str(rep))
_ud = json.loads((A.note(MK[0]) or {}).get('user_data') or '{}').get(MP, {})
check('6p A: the moved note kept its marks', _ud.get('m', {}).get('v') == {'v': 1, 'f': True} and _ud.get('pin', {}).get('v') == 1, str(_ud))

# 6w. The formatted editor (0.5, W): a note in Joplin's Markdown, edited in one paragraph and one checkbox with the
# editor's safe mode (the built bundle, tests/online/editor-edit.js); A reads the note byte for byte outside the two
# edited spots. Needs PW and CHROME (playwright-core, Chromium).
step('6w', 'the formatted editor edits one paragraph and one checkbox of a rich note; A reads the rest unchanged')
RICH = (f'# Plan\n\nText mit **fett**, ==mark==, H~2~O, x^2^, ++ins++ und $a^2$.\n\n* [ ] eins\n* [X] zwei\n\n'
        f'| a | b |\n|---|---|\n| 1 | 2 |\n\n```mermaid\ngraph TD\n  A-->B\n```\n\nSiehe[^1] und [Note X](:/{X}).\n\n[^1]: Fußnote\n\n'
        f'<img src=":/{X}" width="10"/>\n\nZiel-Absatz hier.\n\nEnde  \nmit Umbruch\n')
st, j, _ = server_edit(s, Y, 'Rich note', RICH)
rep = A.sync()
check('6w A has the rich note as written', (A.note(Y) or {}).get('body') == RICH and st == 200, f'{st} {rep}')
ed = subprocess.run(['node', os.path.join(os.path.dirname(__file__), 'editor-edit.js')], capture_output=True, text=True, timeout=120,
                    input=json.dumps({'body': RICH, 'find': 'Ziel-Absatz', 'append': ' (online)', 'task': 0}))
out = json.loads(ed.stdout or '{}')
check('6w editor: the note opens formatted and saves unedited byte for byte', out.get('unedited') is True and not (out.get('info') or {}).get('markdownOnly'), ed.stderr[-300:] or str(out)[:200])
EDITED = out.get('body', '')
WANT = RICH.replace('* [ ] eins', '* [x] eins').replace('Ziel-Absatz hier.', 'Ziel-Absatz hier. (online)')
check('6w editor: only the paragraph and the checkbox changed', EDITED == WANT, repr(EDITED)[:300])
st, j, _ = server_edit(s, Y, 'Rich note', EDITED if EDITED == WANT else WANT)  # never an empty or broken text
check('6w save of the edited note: 200', st == 200 and j.get('ok') is True, f'{st} {j}')
rep = A.sync()
a_body = (A.note(Y) or {}).get('body')
check('6w A reads the edited note: byte for byte the original outside the two edits', a_body == WANT, repr(a_body)[:300])
check('6w no conflict note from the edit, nothing uploaded back', [c for c in A.conflicts() if c.get('conflict_original_id') == Y] == [] and not uploads(rep), str(rep))
B.sync()
check('6w fresh client B (synced before) reads the same', (B.note(Y) or {}).get('body') == WANT)

# 7. End-to-end encryption on in the client: the server refuses to edit.
step(7, 'client A turns on end-to-end encryption, syncs; the server refuses')
A.run('e2ee', 'enable', '--password', 'synctest-' + hashlib.sha256(os.urandom(16)).hexdigest()[:16])
A.sync()
A.sync()
info = subprocess.run(['docker', 'exec', C, 'cat', f'{DATA}/{USER}/files/Joplin/info.json'], capture_output=True, text=True).stdout
check('7 info.json on the server says e2ee on', (json.loads(info or '{}').get('e2ee') or {}).get('value') is True, info[:200])
z_file = disk(Z)
check('7 Z is stored encrypted on the server', 'encryption_applied: 1' in z_file)
ids_before = disk_ids()
st, j = s.source(Z)
check('7 source of Z: 403 e2ee', st == 403 and j.get('editable') is False and j.get('reason') == 'e2ee', f'{st} {j}')
st, j = s.save(Z, 'plain text title', 'plain text body', s.etag(Z) + ':' + sha(z_file))
check('7 save of Z: 403 e2ee', st == 403 and j.get('reason') == 'e2ee', f'{st} {j}')
check('7 nothing written: Z unchanged, no new file', disk(Z) == z_file and disk_ids() == ids_before)
rep = A.sync()
check('7 A still has its own Z text after a sync', (A.note(Z) or {}).get('body') == 'Body of Z' and not rep.get('Updated local items'), str(rep))

print(f'{checks - fails}/{checks} Joplin client sync checks passed')
sys.exit(1 if fails else 0)
