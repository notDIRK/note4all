#!/usr/bin/env python3
"""HTTP test of the online view (spike D-bb9) against a throwaway Nextcloud container with the app deployed and the
synthetic sync target of gen-sync.py in the files of user online1 (online2: Joplin CLI target, online3: Joplin CLI
E2EE target). Includes the read-only proof: sync folder files (content hash, size, mtime, inode, mode) and Nextcloud's
file cache rows (etag, mtime, size) of all three users before and after the whole run must be identical.

env: NC (http://127.0.0.1:8190), CONTAINER (nc-online), MANIFEST (gen-sync.py manifest.json), PASS_<user>
Exit 0 = all checks pass. Prints measurements (Server-Timing and wall clock).
"""
import hashlib, http.cookiejar, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

NC = os.environ.get('NC', 'http://127.0.0.1:8190')
C = os.environ.get('CONTAINER', 'nc-online')
M = json.load(open(os.environ['MANIFEST']))
APP = NC + '/index.php/apps/note4all/online/'
USERS = ['online1', 'online2', 'online3']
fails = 0
checks = 0
measure = {}

def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    if not ok:
        fails += 1
        print(f'FAIL {name}' + (f': {detail}' if detail else ''))

def dexec(*cmd, user=None):
    return subprocess.run(['docker', 'exec'] + (['-u', user] if user else []) + [C] + list(cmd), capture_output=True, text=True, check=True).stdout

def snapshot():
    """Sync folders of all test users: every file and folder with size, mtime (ns), inode, mode and content hash;
    plus the file cache rows (etag, mtime, size, storage_mtime) below files/Joplin of each user."""
    files = dexec('sh', '-c', 'cd /var/www/html/data && for u in ' + ' '.join(USERS) + '; do find $u/files/Joplin -printf "%p %s %T@ %i %m %y\\n" | sort; '
                  'find $u/files/Joplin -type f -print0 | sort -z | xargs -0 sha256sum; done')
    cache = dexec('php', '-r', '$db = new PDO("sqlite:/var/www/html/data/nc.db"); foreach ($db->query("SELECT s.id AS sid, f.path, f.etag, f.mtime, f.size, f.storage_mtime FROM oc_filecache f JOIN oc_storages s ON s.numeric_id = f.storage WHERE f.path LIKE \'files/Joplin%\' ORDER BY s.id, f.path") as $r) { echo implode(" ", [$r["sid"], $r["path"], $r["etag"], $r["mtime"], $r["size"], $r["storage_mtime"]]), "\\n"; }')
    return files, cache

class S:
    """A browser-like session of one user (form login, cookies)."""
    def __init__(self, user=None, host=None):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())
        self.base = NC if host is None else host
        if user:
            page = self.get(self.base + '/index.php/login')[2].decode()
            tok = re.search(r'data-requesttoken="([^"]+)"', page).group(1)
            st, h, _ = self.req(self.base + '/index.php/login', data=urllib.parse.urlencode({'user': user, 'password': os.environ['PASS_' + user], 'requesttoken': tok}).encode(), headers={'Origin': self.base})
            assert st == 303 and 'login' not in h.get('Location', ''), (user, st, h.get('Location'))

    def req(self, url, data=None, headers=None, method=None):
        r = urllib.request.Request(url, data=data, headers=headers or {}, method=method)
        try:
            with self.op.open(r, timeout=300) as resp:
                return resp.status, resp.headers, resp.read()
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read()

    def get(self, url, **kw):
        return self.req(url, **kw)

    def api(self, path, **params):
        q = ('?' + urllib.parse.urlencode(params)) if params else ''
        return self.get(APP.replace(NC, self.base) + 'api/' + path + q, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None

def timing(h):
    return {m.group(1): float(m.group(2)) for m in re.finditer(r'(\w+);dur=([0-9.]+)', h.get('Server-Timing', ''))}

def timed(fn):
    t = time.perf_counter(); r = fn(); return r, round((time.perf_counter() - t) * 1000, 1)

before = snapshot()
check('snapshot has the sync folders', before[0].count('\n') > 40000 and before[1].count('\n') > 21000, f'{before[0].count(chr(10))} / {before[1].count(chr(10))}')

# --- Login and the notes-address rule ---
anon = S()
st, h, _ = anon.get(APP)
check('page without login goes to the login', st == 303 and '/login' in h.get('Location', ''), f'{st} {h.get("Location")}')
for path in ('api/tree', 'api/notes?view=all'):
    st, _, _ = anon.get(APP + path, headers={'X-Note4ALL': '1'})
    check(f'{path} without login: 401', st == 401, str(st))
st, _, _ = anon.get(APP + 'note/' + M['notes'][0])
check('note without login: 401', st == 401, str(st))
st, _, _ = anon.get(APP + 'res/' + M['images'][0])
check('attachment without login: 401', st == 401, str(st))

u1 = S('online1')
# First index: drop the stored index, then the first tree request builds it.
dexec('sh', '-c', 'rm -f /var/www/html/data/appdata_*/note4all/online/*.idx')
dexec('php', 'occ', 'files:scan-app-data', 'note4all', user='www-data')
(st, h, body), wall = timed(lambda: u1.api('tree'))
tree = json.loads(body)
measure['first_index'] = {'wall_ms': wall, **tree.get('index', {})}
check('tree 200', st == 200, str(st))
check('tree: all visible notes', tree['all'] == M['notes_visible'], f"{tree['all']} != {M['notes_visible']}")
check('tree: conflicts', tree['conflicts'] == 10, str(tree['conflicts']))
check('tree: orphan', tree['orphans'] == 1, str(tree['orphans']))
check('tree: encrypted notes', tree['encrypted'] == 21, str(tree['encrypted']))
check('tree: 300 notebooks + 1 encrypted, trashed one hidden', len(tree['folders']) == 301 and not any(f['title'] == 'Gelöschtes Buch' for f in tree['folders']), str(len(tree['folders'])))
check('tree: revisions not indexed', tree['items'] == M['items'] - 1000, f"{tree['items']} vs {M['items']}")
check('tree: nested', any(f['title'] == 'Buch 00.0.0 tief' and any(p['id'] == f['parent'] and p['title'] == 'Buch 00.0.0' for p in tree['folders']) for f in tree['folders']))
check('no-store on JSON', h.get('Cache-Control') == 'no-store', h.get('Cache-Control'))
runs = []
for _ in range(5):
    (st, h, _), wall = timed(lambda: u1.api('tree'))
    runs.append({'wall_ms': wall, **timing(h)})
measure['tree_followup'] = runs
check('follow-up tree uses the stored index (no parse)', all(r['index'] < 500 for r in runs), str(runs))

# --- Lists, search ---
b00 = next(f for f in tree['folders'] if f['title'] == 'Buch 00')
(st, h, body), wall = timed(lambda: u1.api('notes', folder=b00['id']))
lst = json.loads(body)
measure['list_folder'] = {'wall_ms': wall, **timing(h), 'notes': lst['total']}
check('folder list count = tree count', lst['total'] == b00['count'], f"{lst['total']} {b00['count']}")
check('folder list sorted newest first', all(a['updated'] >= b['updated'] for a, b in zip(lst['notes'], lst['notes'][1:])))
(st, h, body), wall = timed(lambda: u1.api('notes', view='all'))
lst = json.loads(body)
measure['list_all'] = {'wall_ms': wall, **timing(h), 'total': lst['total'], 'page': len(lst['notes'])}
check('all list paged (500)', lst['total'] == M['notes_visible'] and len(lst['notes']) == 500)
st, _, body = u1.api('notes', view='all', offset=17000)
check('all list offset', len(json.loads(body)['notes']) == M['notes_visible'] - 17000)
(st, h, body), wall = timed(lambda: u1.api('notes', q='riesennotiz'))
measure['search'] = {'wall_ms': wall, **timing(h)}
hits = json.loads(body)['notes']
check('title search (case-insensitive)', [n['id'] for n in hits] == [M['big_note']], str(hits))
st, _, body = u1.api('notes', view='conflicts')
check('conflicts list', json.loads(body)['total'] == 10)
st, _, body = u1.api('notes', view='orphans')
check('orphans list', [n['id'] for n in json.loads(body)['notes']] == [M['orphan']])
st, _, body = u1.api('notes', q='Im Papierkorb')
check('trashed notes not found', json.loads(body)['total'] == 0)
for bad in ({'folder': '../../etc'}, {'folder': 'A' * 32}, {'view': 'x'}, {'q': 'x' * 201}, {'offset': '-1'}):
    st, _, _ = u1.api('notes', **bad)
    check(f'bad list parameter refused {list(bad)[0]}', st == 400, str(st))

# --- CSRF-ish: own header, Sec-Fetch-Site ---
st, _, _ = u1.get(APP + 'api/tree')
check('API without X-Note4ALL: 412', st == 412, str(st))
st, _, _ = u1.get(APP + 'api/tree', headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'cross-site'})
check('API cross-site: 403', st == 403, str(st))
st, _, _ = u1.get(APP + 'note/' + M['notes'][0], headers={'Sec-Fetch-Site': 'cross-site'})
check('note cross-site: 403', st == 403, str(st))
st, _, _ = u1.get(APP + 'res/' + M['images'][0], headers={'Sec-Fetch-Site': 'same-site'})
check('attachment same-site (sibling subdomain): 403', st == 403, str(st))
for m in ('POST', 'PUT', 'DELETE', 'PROPFIND', 'MKCOL', 'MOVE', 'LOCK'):
    st, _, _ = u1.req(APP + 'note/' + M['notes'][0], method=m, data=b'' if m in ('POST', 'PUT') else None)
    check(f'{m} on the online view not allowed', st in (404, 405), str(st))

# --- Note documents ---
runs = []
for nid in M['notes'][:5]:
    (st, h, body), wall = timed(lambda: u1.get(APP + 'note/' + nid))
    runs.append({'wall_ms': wall, **timing(h), 'bytes': len(body)})
measure['note'] = runs
check('note 200 html', st == 200 and h.get('Content-Type', '').startswith('text/html'))
csp = h.get('Content-Security-Policy', '')
check('note CSP: no script, sandbox without scripts, images only own endpoint', "script-src 'none'" in csp and 'sandbox ' in csp and 'allow-scripts' not in csp
      and re.search(r"img-src \S+/online/res/ data:;", csp) is not None and "default-src 'none'" in csp, csp)
check('note no-store', h.get('Cache-Control') == 'no-store', h.get('Cache-Control'))
for name, nid in M['attack'].items():
    st, h, body = u1.get(APP + 'note/' + nid)
    html = body.decode()
    art = html[html.index('<article>'):]
    bad = [p for p in (r'<script', r'onerror', r'onload', r'javascript:', r'src="https?://(?!' + re.escape(APP.split('://', 1)[1]) + r'res/[0-9a-f]{32}")', r'<iframe', r'<link', r'<video', r'<form', r'<svg', r'style=', r'<meta', r'srcset') if re.search(p, art, re.I)]
    check(f'attack note {name} sanitized', st == 200 and not bad, f'{bad}: {art[:400]}')
st, _, body = u1.get(APP + 'note/' + M['attack']['external'])
check('external image shown as link only', 'href="https://evil.example/t.png"' in body.decode() and 'src="https://evil.example' not in body.decode())
st, _, body = u1.get(APP + 'note/' + M['attack']['notelink'])
check('note link to the online view, image to the endpoint', f'#note={M["notes"][0]}"' in body.decode() and f'online/res/{M["images"][0]}"' in body.decode(), body.decode()[-600:])
(st, h, body), wall = timed(lambda: u1.get(APP + 'note/' + M['big_note']))
measure['big_note'] = {'wall_ms': wall, **timing(h), 'bytes': len(body)}
check('big note (2.5 MB) renders whole', st == 200 and 'Anfang der Riesennotiz' in body.decode() and 'Ende' in body.decode()[-200:])
st, _, body = u1.get(APP + 'note/' + M['encrypted'][0])
check('encrypted note: notice, no cipher text', st == 200 and 'verschlüsselt' in body.decode() and 'JED01' not in body.decode())
st, _, _ = u1.get(APP + 'note/' + M['deleted'][0])
check('trashed note: 404', st == 404, str(st))
st, _, body = u1.get(APP + 'note/' + M['conflicts'][0])
check('conflict note readable', st == 200 and 'Konfliktfassung' in body.decode())

# --- Path traversal and ids ---
for p in ('note/..%2F..%2F..%2Fetc%2Fpasswd', 'note/../../../../etc/passwd', 'note/%2e%2e%2fconfig%2fconfig.php', 'note/' + M['notes'][0] + '.md',
          'note/' + M['notes'][0].upper(), 'note/' + M['notes'][0] + '%00', 'note/' + M['images'][0], 'note/' + M['notes'][0][:31],
          'res/..%2F..%2Fconfig%2Fconfig.php', 'res/' + M['notes'][0], 'res/%2e%2e', 'res/' + M['images'][0] + '%2F..%2F..%2Finfo.json',
          'note/info', 'res/info.json', 'note/.sync', 'res/..'):
    st, h, body = u1.get(APP + p)
    check(f'traversal/odd id refused: {p}', st in (400, 404) and b'config' not in body and b'root:' not in body and b'"version"' not in body, f'{st} {body[:80]}')

# --- Attachments ---
st, h, body = u1.get(APP + 'res/' + M['images'][0])
want = dexec('sh', '-c', f'sha256sum /var/www/html/data/online1/files/Joplin/.resource/{M["images"][0]}').split()[0]
check('image attachment streamed, same bytes, inline png', st == 200 and h.get('Content-Type') == 'image/png' and hashlib.sha256(body).hexdigest() == want and h.get('Content-Disposition', '').startswith('inline'))
check('attachment no-store, CORP, sandbox CSP', h.get('Cache-Control') == 'no-store' and h.get('Cross-Origin-Resource-Policy') == 'same-origin' and 'sandbox' in h.get('Content-Security-Policy', ''))
st, h, _ = u1.get(APP + 'res/' + M['svg'])
check('SVG attachment only as download (no script in our origin)', st == 200 and h.get('Content-Type') == 'application/octet-stream' and h.get('Content-Disposition', '').startswith('attachment'), str(dict(h)))
st, h, _ = u1.get(APP + 'res/' + M['html_res'])
check('HTML attachment only as download', st == 200 and h.get('Content-Type') == 'application/octet-stream' and h.get('Content-Disposition', '').startswith('attachment'))
big = M['big'][0]
t = time.perf_counter()
r = urllib.request.Request(APP + 'res/' + big)
n = 0
first = None
with u1.op.open(r, timeout=600) as resp:
    size = int(resp.headers['Content-Length'])
    while True:
        chunk = resp.read(1 << 20)
        if first is None: first = round((time.perf_counter() - t) * 1000, 1)
        if not chunk: break
        n += len(chunk)
measure['big_attachment'] = {'bytes': n, 'first_chunk_ms': first, 'total_ms': round((time.perf_counter() - t) * 1000, 1)}
check('large attachment (220 MB) streamed completely', n == size and n >= 200 * 1024 * 1024, f'{n} {size}')

# --- Users: only the own folder ---
u2 = S('online2')
st, _, body = u2.api('tree')
t2 = json.loads(body)
check('online2 sees only its own notes', st == 200 and t2['all'] == 3 and {f['title'] for f in t2['folders']} == {'Echt Oben', 'Echt Unter'}, str(t2)[:300])
st, _, _ = u2.get(APP + 'note/' + M['notes'][0])
check("online2 cannot open online1's note", st == 404, str(st))
st, _, _ = u2.get(APP + 'res/' + M['images'][0])
check("online2 cannot open online1's attachment", st == 404, str(st))
st, _, body = u2.api('notes', view='all')
own2 = json.loads(body)['notes']
st, _, _ = u1.get(APP + 'note/' + own2[0]['id'])
check("online1 cannot open online2's note", st == 404, str(st))
st, _, body = u2.api('notes', q='Notiz 0000')
check("online2's search finds nothing of online1", json.loads(body)['total'] == 0)

# --- Real E2EE target (Joplin CLI) ---
u3 = S('online3')
st, _, body = u3.api('tree')
t3 = json.loads(body)
check('online3 (E2EE): encrypted notebook and note listed', st == 200 and t3['encrypted'] == 1 and t3['folders'][0]['enc'], str(t3)[:300])
st, _, body = u3.api('notes', view='all')
eid = json.loads(body)['notes'][0]['id']
st, _, body = u3.get(APP + 'note/' + eid)
check('online3: encrypted note shows the notice', st == 200 and 'verschlüsselt' in body.decode())
rid = dexec('sh', '-c', 'ls /var/www/html/data/online3/files/Joplin/.resource/').split()[0]
st, _, _ = u3.get(APP + 'res/' + rid)
check('online3: encrypted attachment not served', st in (403, 404), str(st))

# --- Incremental: unchanged etag = no parse; folder untouched by the view ---
st, h, body = u1.api('tree')
check('index unchanged after all requests (nothing parsed again)', json.loads(body)['index'].get('parsed', 0) == 0, str(json.loads(body)['index']))

after = snapshot()
check('READ ONLY: sync folders identical (content, size, mtime, inode, mode)', before[0] == after[0], 'differs')
check('READ ONLY: file cache rows identical (etag, mtime, size)', before[1] == after[1], 'differs')

# --- Incremental update after a change by "Joplin" (WebDAV PUT as the user, after the read-only proof) ---
nid = M['notes'][1]
src = dexec('cat', f'/var/www/html/data/online1/files/Joplin/{nid}.md')
new = src.replace('Notiz 00001', 'Notiz 00001 GEÄNDERT', 1)
dav = urllib.request.Request(f'{NC}/remote.php/dav/files/online1/Joplin/{nid}.md', data=new.encode(), method='PUT')
import base64
dav.add_header('Authorization', 'Basic ' + base64.b64encode(f"online1:{os.environ['PASS_online1']}".encode()).decode())
urllib.request.urlopen(dav, timeout=60)
(st, h, body), wall = timed(lambda: u1.api('tree'))
idx = json.loads(body)['index']
measure['incremental_one_change'] = {'wall_ms': wall, **idx}
check('after one change only that file is parsed again', idx.get('parsed') == 1 and idx.get('removed') == 0, str(idx))
st, _, body = u1.api('notes', q='GEÄNDERT')
check('changed title found', [n['id'] for n in json.loads(body)['notes']] == [nid])
dav = urllib.request.Request(f'{NC}/remote.php/dav/files/online1/Joplin/{nid}.md', data=src.encode(), method='PUT')
dav.add_header('Authorization', 'Basic ' + base64.b64encode(f"online1:{os.environ['PASS_online1']}".encode()).decode())
urllib.request.urlopen(dav, timeout=60)

# --- Never on the notes address (no Nextcloud login may happen there): 127.0.0.1 becomes the notes address ---
dexec('php', 'occ', 'config:app:set', 'note4all', 'test_insecure', '--value=yes', user='www-data')
dexec('php', 'occ', 'config:app:set', 'note4all', 'notes_origin', '--value=' + NC, user='www-data')
def settle(want):  # Nextcloud keeps app config in APCu for a few seconds (occ runs in another process)
    for _ in range(30):
        if S().get(APP)[0] == want: return True
        time.sleep(0.5)
    return False
try:
    check('notes address config active', settle(404))
    for p in ('', 'api/tree', 'note/' + M['notes'][0], 'res/' + M['images'][0]):
        st, h, _ = S().get(APP + p, headers={'X-Note4ALL': '1'})
        check(f'online view not served on the notes address: /{p}', st == 404 and '/login' not in h.get('Location', ''), str(st))
    other = NC.replace('127.0.0.1', 'localhost')
    st, h, _ = S().get(other + '/index.php/apps/note4all/online/')
    check('online view still served on the Nextcloud address (login redirect)', st == 303 and '/login' in h.get('Location', ''), f'{st} {h.get("Location")}')
finally:
    dexec('php', 'occ', 'config:app:delete', 'note4all', 'notes_origin', user='www-data')
    dexec('php', 'occ', 'config:app:delete', 'note4all', 'test_insecure', user='www-data')
    settle(303)

print(json.dumps(measure, indent=1, ensure_ascii=False))
print(f'{checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
