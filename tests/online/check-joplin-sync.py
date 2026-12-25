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
   normal note (D-c71), which A receives as a normal note;
 6 a fresh client B syncs everything: same notebooks and notes as A, including A's conflict note (Joplin 3.7 syncs a
   conflict note that has a conflict_original_id: BaseItem.itemsThatNeedSync, @joplin/lib 3.7.1 models/BaseItem.js 639);
 6b the server restores an earlier version of X (0.5 B1, Nextcloud Versions): A and B fetch it as a normal change, no
   conflict, nothing uploaded back; restored as a note of its own it reaches A as a new normal note;
 7 A turns on end-to-end encryption and syncs: the server refuses to open or save (D-c73), nothing written.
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

# 7. End-to-end encryption on in the client: the server refuses to edit (D-c73).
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
