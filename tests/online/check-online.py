#!/usr/bin/env python3
"""HTTP checks of the online view against a test container with the app deployed. Run by tests/online/check-online.sh,
which creates the test users (synthetic data only) and takes the config lock of the shared test containers.

Users: USER_1 (synthetic sync target of gen-sync.py, manifest MANIFEST), USER_2 (sync target written by the Joplin CLI,
fixtures/joplin-cli-3.7.4/plain), USER_3 (Joplin CLI with end-to-end encryption, fixtures/.../e2ee); passwords PASS_1..3.
Includes the read-only proof: the sync folders (content hash, size, mtime, inode, mode) and Nextcloud's file cache rows
of all three users (etag, mtime, size, storage_mtime) before and after the whole run must be identical.

env: NC, CONTAINER, MANIFEST, EDGE (gen-edge.py), USER_1..3, PASS_1..3, DATA (data directory in the container)
Exit 0 = all checks pass. Prints measurements (Server-Timing and wall clock) as JSON.
"""
import base64, hashlib, http.cookiejar, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

NC = os.environ['NC']
C = os.environ['CONTAINER']
DATA = os.environ.get('DATA', '/var/www/html/data')
M = json.load(open(os.environ['MANIFEST']))
APP = NC + '/index.php/apps/note4all/online/'
U = [os.environ['USER_1'], os.environ['USER_2'], os.environ['USER_3']]
PW = {U[i]: os.environ[f'PASS_{i + 1}'] for i in range(3)}
fails = 0
checks = 0
measure = {}


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'))
    if not ok:
        fails += 1


def dexec(*cmd, user=None, check_=True):
    return subprocess.run(['docker', 'exec'] + (['-u', user] if user else []) + [C] + list(cmd), capture_output=True, text=True, check=check_).stdout


def occ(*args):
    return dexec('php', 'occ', *args, user='www-data', check_=False)


# Any database: the rows through Nextcloud's own connection.
CACHE_PHP = r'''require "/var/www/html/lib/base.php";
$db = \OCP\Server::get(\OCP\IDBConnection::class);
$q = $db->getQueryBuilder();
$q->select("s.id", "f.path", "f.etag", "f.mtime", "f.size", "f.storage_mtime")->from("filecache", "f")
  ->innerJoin("f", "storages", "s", $q->expr()->eq("s.numeric_id", "f.storage"))
  ->where($q->expr()->like("f.path", $q->createNamedParameter("files/Joplin%")))
  ->andWhere($q->expr()->in("s.id", $q->createNamedParameter(array_map(fn ($u) => "home::" . $u, array_slice($argv, 1)), \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)))
  ->orderBy("s.id")->addOrderBy("f.path");
foreach ($q->executeQuery()->fetchAll() as $r) { echo implode(" ", $r), "\n"; }'''


def snapshot():
    """Sync folders of the test users: every file and folder with size, mtime (ns), inode, mode and content hash;
    plus the file cache rows (etag, mtime, size, storage_mtime) below files/Joplin of each user."""
    files = dexec('sh', '-c', f'cd {DATA} && for u in ' + ' '.join(U) + '; do find $u/files/Joplin -printf "%p %s %T@ %i %m %y\\n" | sort; '
                  'find $u/files/Joplin -type f -print0 | sort -z | xargs -0 sha256sum; done')
    cache = dexec('php', '-r', CACHE_PHP, *U, user='www-data')
    return files, cache


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class S:
    """A browser-like session of one user (form login, cookies)."""
    def __init__(self, user=None, host=None):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())
        self.base = NC if host is None else host
        if user:
            page = self.get(self.base + '/index.php/login')[2].decode()
            tok = re.search(r'data-requesttoken="([^"]+)"', page).group(1)
            st, h, _ = self.req(self.base + '/index.php/login', data=urllib.parse.urlencode({'user': user, 'password': PW[user], 'requesttoken': tok}).encode(), headers={'Origin': self.base})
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

    def tree(self):
        st, h, body = self.api('tree')
        return st, h, json.loads(body) if st == 200 else {}

    def token(self):
        return json.loads(self.get(self.base + '/index.php/csrftoken')[2])['token']

    def set_folder(self, folder, token=True):
        data = {'folder': folder}
        if token:
            data['requesttoken'] = self.token()
        st, h, _ = self.req(self.base + '/index.php/apps/note4all/settings/online', data=urllib.parse.urlencode(data).encode(), headers={'Origin': self.base})
        return st, h.get('Location', '')

    def built_tree(self, tries=120):
        """The tree once the index is complete (the page asks again the same way)."""
        for _ in range(tries):
            st, h, t = self.tree()
            if st != 200 or not t.get('building') and not t.get('updating'):
                return st, h, t
            time.sleep(0.2)
        return st, h, t


def timing(h):
    return {m.group(1): float(m.group(2)) for m in re.finditer(r'(\w+);dur=([0-9.]+)', h.get('Server-Timing', ''))}


def timed(fn):
    t = time.perf_counter(); r = fn(); return r, round((time.perf_counter() - t) * 1000, 1)


def index_file(uid, ext='idx'):
    """The user's index file (ext idx), or with ext 'txt' its note text parts (`.t00` … `.tff`), as ls lists them."""
    h = hashlib.sha256(uid.encode()).hexdigest()
    pattern = f'{h}.t[0-9a-f][0-9a-f]' if ext == 'txt' else f'{h}.{ext}'
    return dexec('sh', '-c', f'ls {DATA}/appdata_*/note4all/online/{pattern} 2>/dev/null || true').strip()


def drop_index(uid):
    dexec('sh', '-c', f'rm -f {DATA}/appdata_*/note4all/online/{hashlib.sha256(uid.encode()).hexdigest()}.idx')
    occ('files:scan-app-data', 'note4all')


def jobs(uid):
    """Ids of queued BuildOnlineIndex jobs for the user."""
    out = occ('background-job:list', '--class=OCA\\Note4All\\BackgroundJob\\BuildOnlineIndex', '--output=json', '--limit=500')
    try:
        rows = json.loads(out)
    except ValueError:
        return []
    return [str(r['id']) for r in rows if uid in str(r.get('argument', ''))]


before = snapshot()
check('snapshot has the sync folders', before[0].count('\n') > M['items'] and before[1].count('\n') > M['items'], f'{before[0].count(chr(10))} / {before[1].count(chr(10))}')

# --- Login and the notes-address rule ---
anon = S()
st, h, body = anon.get(APP)
# B39 (0.6): a tiny page sends to the login with the place of the address (#…) in redirect_url; its one script by hash
lp = body.decode(errors='replace')
lcsp = h.get('Content-Security-Policy', '')
lscript = re.search(r'<script>([^<]*)</script>', lp)
check('page without login goes to the login (B39: keeping the address\'s #place)', st == 200 and re.search(r'data-login="(/index\.php)?/login\?redirect_url="', lp)
      and re.search(r'data-back="(/index\.php)?/apps/note4all/online/"', lp) and lscript is not None and "'sha256-" + base64.b64encode(hashlib.sha256(lscript.group(1).encode()).digest()).decode() + "'" in lcsp
      and "default-src 'none'" in lcsp and "'unsafe" not in lcsp and 'no-store' in h.get('Cache-Control', '') and lp.count('<script') == 1, f'{st} {lcsp} {lp[:300]}')
for path in ('api/tree', 'api/notes?view=all', 'api/graph?all=1'):
    st, _, _ = anon.get(APP + path, headers={'X-Note4ALL': '1'})
    check(f'{path} without login: 401', st == 401, str(st))
st, _, _ = anon.get(APP + 'note/' + M['notes'][0])
check('note without login: 401', st == 401, str(st))
st, _, _ = anon.get(APP + 'res/' + M['images'][0])
check('attachment without login: 401', st == 401, str(st))

u1 = S(U[0])
st, h, body = u1.get(APP)
page = body.decode()
check('page 200 with its own script and translated texts', st == 200 and '/online/app.js"' in page and 'data-l10n="' in page, str(st))
csp = h.get('Content-Security-Policy', '')
check('page CSP: only its script (+ the editor, loaded on Edit, and the network view, loaded when opened), no inline script, images only data: (notebook icons), the web app icons and attachments (editor), no forms, not framed',
      "script-src " + APP + "app.js " + APP + "editor.js " + APP + "graph.js;" in csp and "'unsafe" not in csp
      and "img-src data: " + APP + "icon/ " + APP + "res/;" in csp and re.search(r"style-src 'sha256-[A-Za-z0-9+/=]+' " + re.escape(APP + 'editor.css') + ";", csp) and "manifest-src " + APP + "manifest.webmanifest;" in csp and "form-action 'none'" in csp and "frame-ancestors 'none'" in csp and "default-src 'none'" in csp, csp)
# notDIRK style (0.5): the app's own fonts, nothing from elsewhere; logo and brand in the dark header.
FONT = NC + '/index.php/apps/note4all/font/'
check('page CSP: fonts only from the app (font-src = its font route)', re.search(r"(^|; )font-src " + re.escape(FONT) + r";", csp) is not None, csp)
style = re.search(r'<style>([^<]*)</style>', page)
urls = re.findall(r'url\(\s*["\']?([^"\')]*)', style.group(1)) if style else []
check('page: brand with logo in the header; the style loads only the two fonts of the app', '<header><a class="ncback" id="nc-back"' in page and '<span class="vsep" aria-hidden="true"></span><h1 class="brand"><svg class="logo"' in page
      and sorted(urls) == [FONT + 'Montserrat.woff2', FONT + 'RobotoMono.woff2'] and '@import' not in style.group(1), str(urls))
for name in ('Montserrat.woff2', 'RobotoMono.woff2'):
    st, h, body = anon.get(FONT + name)
    # Cached for a week (the same file for everyone, no user data): a note switch does not fetch it again.
    check(f'font {name}: 200 woff2 without login, cached (public, a week), nosniff, CORP same-origin', st == 200 and body[:4] == b'wOF2' and h.get('Content-Type') == 'font/woff2'
          and h.get('Cache-Control') == 'public, max-age=604800' and 'Pragma' not in h and h.get('X-Content-Type-Options') == 'nosniff'
          and h.get('Cross-Origin-Resource-Policy') == 'same-origin', f'{st} {h.get("Content-Type")} {h.get("Cache-Control")}')
for bad in ('Other.woff2', 'Montserrat.ttf', '..%2Finfo.xml'):
    st, _, _ = anon.get(FONT + bad)
    check(f'font route refuses {bad}', st == 404, str(st))

# --- First index in steps: each request reads a few files, the background job does the rest ---
occ('config:app:set', 'note4all', 'online_index_step', '--value=50')
first = None
for _ in range(40):  # Nextcloud caches app config for a few seconds per process
    drop_index(U[0])
    (st, h, body), wall = timed(lambda: u1.api('tree'))
    t = json.loads(body) if st == 200 else {}
    if t.get('building', {}).get('done') == 50:
        first = (t, wall)
        break
    time.sleep(0.5)
check('first request: building, 50 files read, progress of the total', first is not None and first[0]['building']['total'] == M['items'] and first[0]['folders'] == [], str(first and first[0].get('building')))
if first:
    measure['first_step'] = {'wall_ms': first[1], **first[0].get('index', {})}
st, _, body = u1.api('notes', view='all')
check('list while building: empty, no error', st == 200 and json.loads(body)['total'] == 0, str(st))
check('list while building says so (updating: the page asks again after saving a note)', st == 200 and json.loads(body).get('updating') is True, body[:200])
st, _, t2 = u1.tree()
check('every request reads one more step (list 100, tree 150)', t2.get('building', {}).get('done') == 150, str(t2.get('building')))
ids = jobs(U[0])
check('background job queued for the user', len(ids) == 1, str(ids))
occ('config:app:set', 'note4all', 'online_index_step', '--value=0')
t0 = time.perf_counter()
runs = 0
while ids and runs < 10:  # a run ends after 5 minutes and queues the job again (very large collections)
    occ('background-job:execute', '--force-execute', ids[0])
    runs += 1
    ids = jobs(U[0])
measure['job_ms'] = round((time.perf_counter() - t0) * 1000)
measure['job_runs'] = runs
st, h, tree = u1.tree()
check('after the background job the index is complete (no building, nothing read)', st == 200 and 'building' not in tree and tree.get('index', {}).get('parsed') == 0, str({k: tree.get(k) for k in ('building', 'index')}))
check('job left the queue', jobs(U[0]) == [], str(jobs(U[0])))
st, _, body = u1.api('notes', view='all')
check('list with a complete index: no updating', st == 200 and 'updating' not in json.loads(body), body[:200])

# --- Full first index in one go (no step limit), measured ---
drop_index(U[0])
(st, h, tree), wall = timed(lambda: u1.built_tree())
measure['first_index_requests'] = {'wall_ms': wall, **tree.get('index', {})}
check('tree 200', st == 200, str(st))
check('tree: all visible notes', tree.get('all') == M['notes_visible'], f"{tree.get('all')} != {M['notes_visible']}")
check('tree: conflicts', tree.get('conflicts') == 10, str(tree.get('conflicts')))
check('tree: orphan', tree.get('orphans') == 1, str(tree.get('orphans')))
check('tree: encrypted notes', tree.get('encrypted') == 21, str(tree.get('encrypted')))
check('tree: 300 notebooks + 1 encrypted, trashed one hidden', len(tree.get('folders', [])) == 301 and not any(f['title'] == 'Gelöschtes Buch' for f in tree['folders']), str(len(tree.get('folders', []))))
check('tree: revisions not indexed', tree.get('items') == M['items'] - 1000, f"{tree.get('items')} vs {M['items']}")
check('tree: nested', any(f['title'] == 'Buch 00.0.0 tief' and any(p['id'] == f['parent'] and p['title'] == 'Buch 00.0.0' for p in tree['folders']) for f in tree['folders']))
check('no-store on JSON', h.get('Cache-Control') == 'no-store', h.get('Cache-Control'))
runs = []
for _ in range(5):
    (st, h, _), wall = timed(lambda: u1.api('tree'))
    runs.append({'wall_ms': wall, **timing(h)})
measure['tree_followup'] = runs
check('follow-up tree uses the stored index (no parse)', all(r.get('index', 1e9) < 500 for r in runs), str(runs))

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
check('all list paged (500)', lst['total'] == M['notes_visible'] and len(lst['notes']) == min(500, M['notes_visible']))
st, _, body = u1.api('notes', view='all', offset=M['notes_visible'] - 3)
check('all list offset', len(json.loads(body)['notes']) == 3)
(st, h, body), wall = timed(lambda: u1.api('notes', q='riesennotiz'))
measure['search'] = {'wall_ms': wall, **timing(h)}
hits = json.loads(body)['notes']
check('title search (case-insensitive)', [n['id'] for n in hits] == [M['big_note']], str(hits))
(st, h, body), wall = timed(lambda: u1.api('notes', q='QuokkaSonnenhut'))
measure['search_text'] = {'wall_ms': wall, **timing(h)}
check('full-text search finds a word only in the text', [n['id'] for n in json.loads(body)['notes']] == [M['fulltext']], body[:300])
(st, h, body), wall = timed(lambda: u1.api('notes', q='absatz punkt'))
measure['search_text_common'] = {'wall_ms': wall, **timing(h), 'total': json.loads(body)['total']}
st, _, body = u1.api('notes', folder=b00['id'])
byid = {n['id']: n for n in json.loads(body)['notes']}
check('note with an image link: attachments', byid.get(M['notes'][0], {}).get('attachments') is True, str(byid.get(M['notes'][0]))[:200])
check('note without links: no attachments', all(not n['attachments'] for n in byid.values() if n['id'] == M['fulltext']))
st, _, body = u1.api('notes', view='conflicts')
check('conflicts list', json.loads(body)['total'] == 10)
st, _, body = u1.api('notes', view='orphans')
check('orphans list', [n['id'] for n in json.loads(body)['notes']] == [M['orphan']])
st, _, body = u1.api('notes', q='Im Papierkorb')
check('trashed notes not found', json.loads(body)['total'] == 0)
for bad in ({'folder': '../../etc'}, {'folder': 'A' * 32}, {'view': 'x'}, {'q': 'x' * 201}, {'offset': '-1'}):
    st, _, _ = u1.api('notes', **bad)
    check(f'bad list parameter refused {list(bad)[0]}', st == 400, str(st))

# --- CSRF: own header, Sec-Fetch-Site; read only: no other method ---
st, _, _ = u1.get(APP + 'api/tree')
check('API without X-Note4ALL: 412', st == 412, str(st))
st, _, _ = u1.get(APP + 'api/tree', headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'cross-site'})
check('API cross-site: 403', st == 403, str(st))
st, _, _ = u1.get(APP + 'note/' + M['notes'][0], headers={'Sec-Fetch-Site': 'cross-site'})
check('note cross-site: 403', st == 403, str(st))
st, _, _ = u1.get(APP + 'res/' + M['images'][0], headers={'Sec-Fetch-Site': 'same-site'})
check('attachment same-site (sibling subdomain): 403', st == 403, str(st))
for m in ('POST', 'PUT', 'DELETE', 'PROPFIND', 'MKCOL', 'MOVE', 'LOCK', 'PATCH'):
    for p in ('note/' + M['notes'][0], 'api/tree', 'res/' + M['images'][0]):
        st, _, _ = u1.req(APP + p, method=m, data=b'' if m in ('POST', 'PUT', 'PATCH') else None)
        check(f'{m} {p.split("/")[0]} on the online view not allowed', st in (404, 405), str(st))

# --- Note documents ---
runs = []
for nid in M['notes'][:5]:
    (st, h, body), wall = timed(lambda: u1.get(APP + 'note/' + nid))
    runs.append({'wall_ms': wall, **timing(h), 'bytes': len(body)})
measure['note'] = runs
check('note 200 html', st == 200 and h.get('Content-Type', '').startswith('text/html'))
csp = h.get('Content-Security-Policy', '')
check('note CSP: no script, sandbox without scripts, images only own endpoint', "script-src 'none'" in csp and 'sandbox ' in csp and 'allow-scripts' not in csp
      and re.search(r"img-src \S+/online/res/ data:;", csp) is not None and "default-src 'none'" in csp and "form-action 'none'" in csp and "base-uri 'none'" in csp, csp)
check('note CSP: fonts only from the app', re.search(r"font-src \S+/apps/note4all/font/;", csp) is not None and 'font-src * ' not in csp, csp)
check('note no-store, nosniff, CORP', h.get('Cache-Control') == 'no-store' and h.get('X-Content-Type-Options') == 'nosniff' and h.get('Cross-Origin-Resource-Policy') == 'same-origin')
OWN_RES = re.escape(APP.split('://', 1)[1]) + r'res/[0-9a-f]{32}'
for name, nid in M['attack'].items():
    st, h, body = u1.get(APP + 'note/' + nid)
    html = body.decode()
    art = html[html.index('<article>'):]
    bad = [p for p in (r'<script', r'\son\w+\s*=', r'javascript:', r'src="(?!https?://' + OWN_RES + r'")', r'<iframe', r'<link', r'<video', r'<form', r'<svg', r'style=', r'<meta', r'srcset', r'<style') if re.search(p, art, re.I)]
    check(f'attack note {name} sanitized', st == 200 and not bad, f'{bad}: {art[:400]}')
st, _, body = u1.get(APP + 'note/' + M['attack']['external'])
check('external image shown as link only', 'href="https://evil.example/t.png"' in body.decode() and 'src="https://evil.example' not in body.decode())
check('external link opens a new tab without referrer and opener', re.search(r'<a href="https://evil\.example/t\.png" target="_blank" rel="noopener noreferrer nofollow"', body.decode()) is not None)
st, _, body = u1.get(APP + 'note/' + M['attack']['notelink'])
check('note link to the online view, image to the endpoint', f'#note={M["notes"][0]}"' in body.decode() and f'online/res/{M["images"][0]}"' in body.decode(), body.decode()[-600:])
(st, h, body), wall = timed(lambda: u1.get(APP + 'note/' + M['big_note']))
measure['big_note'] = {'wall_ms': wall, **timing(h), 'bytes': len(body)}
check('big note (2.5 MB) shown whole, as plain text with the notice (over the Markdown limit of 256 KB)', st == 200 and 'Anfang der Riesennotiz' in body.decode() and 'Ende' in body.decode()[-200:] and 'n4a-notice' in body.decode() and '<pre>' in body.decode())
st, _, body = u1.get(APP + 'note/' + M['encrypted'][0])
check('encrypted note: notice, no cipher text', st == 200 and 'n4a-notice' in body.decode() and 'JED01' not in body.decode())
st, _, _ = u1.get(APP + 'note/' + M['deleted'][0])
check('trashed note: 404', st == 404, str(st))
st, _, body = u1.get(APP + 'note/' + M['conflicts'][0])
check('conflict note readable', st == 200 and 'Konfliktfassung' in body.decode())

# --- Path traversal and ids ---
for p in ('note/..%2F..%2F..%2Fetc%2Fpasswd', 'note/../../../../etc/passwd', 'note/%2e%2e%2fconfig%2fconfig.php', 'note/' + M['notes'][0] + '.md',
          'note/' + M['notes'][0].upper(), 'note/' + M['notes'][0] + '%00', 'note/' + M['images'][0], 'note/' + M['notes'][0][:31],
          'res/..%2F..%2Fconfig%2Fconfig.php', 'res/' + M['notes'][0], 'res/%2e%2e', 'res/' + M['images'][0] + '%2F..%2F..%2Finfo.json',
          'note/info', 'res/info.json', 'note/.sync', 'res/..', 'res/%2e%2e%2f%2e%2e%2f' + M['images'][0], 'note/..%5c..%5cinfo.json',
          'res/' + M['images'][0] + '%2500', 'note/%c0%ae%c0%ae%2finfo.json'):
    st, h, body = u1.get(APP + p)
    check(f'traversal/odd id refused: {p}', st in (400, 404) and b'config' not in body and b'root:' not in body and b'"version"' not in body, f'{st} {body[:80]}')

# --- Attachments ---
st, h, body = u1.get(APP + 'res/' + M['images'][0])
want = dexec('sh', '-c', f'sha256sum {DATA}/{U[0]}/files/Joplin/.resource/{M["images"][0]}').split()[0]
check('image attachment streamed, same bytes, inline png', st == 200 and h.get('Content-Type') == 'image/png' and hashlib.sha256(body).hexdigest() == want and h.get('Content-Disposition', '').startswith('inline'))
check('attachment no-store, CORP, sandbox CSP', h.get('Cache-Control') == 'no-store' and h.get('Cross-Origin-Resource-Policy') == 'same-origin' and 'sandbox' in h.get('Content-Security-Policy', ''))
st, h, _ = u1.get(APP + 'res/' + M['svg'])
check('SVG attachment only as download (no script in our origin)', st == 200 and h.get('Content-Type') == 'application/octet-stream' and h.get('Content-Disposition', '').startswith('attachment'), str(dict(h)))
st, h, _ = u1.get(APP + 'res/' + M['html_res'])
check('HTML attachment only as download', st == 200 and h.get('Content-Type') == 'application/octet-stream' and h.get('Content-Disposition', '').startswith('attachment'))
if M['big_bytes']:
    t = time.perf_counter()
    n, first = 0, None
    with u1.op.open(urllib.request.Request(APP + 'res/' + M['big'][0]), timeout=600) as resp:
        size = int(resp.headers['Content-Length'])
        while True:
            chunk = resp.read(1 << 20)
            if first is None: first = round((time.perf_counter() - t) * 1000, 1)
            if not chunk: break
            n += len(chunk)
    measure['big_attachment'] = {'bytes': n, 'first_chunk_ms': first, 'total_ms': round((time.perf_counter() - t) * 1000, 1)}
    check('large attachment streamed completely', n == size == M['big_bytes'], f'{n} {size}')

# --- Users: only the own folder ---
u2 = S(U[1])
st, _, t2 = u2.built_tree()
check('user 2 sees only its own notes (Joplin CLI target)', st == 200 and t2.get('all') == 3 and {f['title'] for f in t2.get('folders', [])} == {'Echt Oben', 'Echt Unter'}, str(t2)[:300])
st, _, _ = u2.get(APP + 'note/' + M['notes'][0])
check("user 2 cannot open user 1's note", st == 404, str(st))
st, _, _ = u2.get(APP + 'res/' + M['images'][0])
check("user 2 cannot open user 1's attachment", st == 404, str(st))
st, _, body = u2.api('notes', view='all')
own2 = json.loads(body)['notes']
st, _, _ = u1.get(APP + 'note/' + own2[0]['id'])
check("user 1 cannot open user 2's note", st == 404, str(st))
st, _, body = u2.api('notes', q='Notiz 0000')
check("user 2's search finds nothing of user 1", json.loads(body)['total'] == 0)
st, _, body = u2.get(APP + 'note/1c1d26a1379141268dd9ec9591f07bab')
html = body.decode()
check('real Joplin note: task list, table, image link, no onerror', st == 200 and 'type="checkbox"' in html and '<table>' in html and 'onerror' not in html, html[-500:])

# --- Real E2EE target (Joplin CLI) ---
u3 = S(U[2])
st, _, t3 = u3.built_tree()
check('user 3 (E2EE): encrypted notebook and note listed', st == 200 and t3.get('encrypted') == 1 and t3['folders'][0]['enc'], str(t3)[:300])
st, _, body = u3.get(APP + 'note/231c937440404f2a892776666640f571')
check('user 3: encrypted note shows the notice, no cipher text', st == 200 and 'n4a-notice' in body.decode() and 'JED01' not in body.decode())
st, _, _ = u3.get(APP + 'res/e8559b18d50c41bba5d098d74264a2df')
check('user 3: encrypted attachment not served', st in (403, 404), str(st))

# --- Edge cases (gen-edge.py, user 3's folder Rand-Joplin): notebook loops, very large and deeply nested notes ---
E = json.load(open(os.environ['EDGE']))
def rand_files():
    return dexec('sh', '-c', f'cd {DATA}/{U[2]}/files/Rand-Joplin && find . -printf "%p %s %T@ %i %m\\n" | sort && find . -type f -print0 | sort -z | xargs -0 sha256sum')
rand_before = rand_files()
st, loc = u3.set_folder('Rand-Joplin')
st, _, te = u3.built_tree()
fe = {f['title']: f for f in te.get('folders', [])}
check('edge: the file without properties counted as unreadable, every note text in the search', te.get('unreadable') == 1 and te.get('noText') == 0,
      str((te.get('unreadable'), te.get('noText'))))
check('edge: loop members and a self parent shown at the top level, child of a loop member kept',
      all(fe.get(t, {}).get('parent') == '' for t in ('Ring A', 'Ring B', 'Selbst', 'Normal')) and fe.get('Unter Ring', {}).get('parent') == E['Ring A'],
      str([(f['title'], f['parent'][:6]) for f in te.get('folders', [])]))
check('edge: sums not multiplied by a loop', [(fe.get(t, {}).get('count'), fe.get(t, {}).get('total')) for t in ('Selbst', 'Ring A', 'Ring B', 'Unter Ring', 'Normal')]
      == [(1, 1), (1, 2), (0, 0), (1, 1), (7, 7)] and te.get('all') == 10,
      str([(t, fe.get(t, {}).get('count'), fe.get(t, {}).get('total')) for t in ('Selbst', 'Ring A', 'Ring B', 'Unter Ring', 'Normal')]) + f" all={te.get('all')}")
(st, h, body), wall = timed(lambda: u3.get(APP + 'note/' + E['Riesig']))
html = body.decode(errors='replace')
measure['edge_note_over_8mb'] = {'wall_ms': wall, 'bytes': len(body)}
check('edge: note over 8 MB opens: its beginning as plain text with the notice (props read from the end)',
      st == 200 and 'ANFANG der großen Notiz' in html and 'n4a-notice' in html and '&lt;script&gt;' in html and '<script' not in html and wall < 10000,
      f'{st} {wall} ms ' + html[:300])
for t in ('Tiefes Zitat', 'Aufgabenliste', 'Klein'):
    (st, h, body), wall = timed(lambda: u3.get(APP + 'note/' + E[t]))
    measure['edge_' + t] = {'wall_ms': wall, 'bytes': len(body)}
    check(f'edge: note "{t}" opens within 10 s (no fatal error)', st == 200 and wall < 10000 and '<article>' in body.decode(errors='replace'), f'{st} {wall} ms')
st, _, body = u3.get(APP + 'note/' + E['Aufgabenliste'])
check('edge: 6.7 MB task list shown as plain text with the notice', 'n4a-notice' in body.decode() and '<pre' in body.decode() and '- [ ] eine Aufgabe' in body.decode())
st, _, body = u3.get(APP + 'note/' + E['Klein'])
check('edge: small note still formatted', '<h1>Kleine Notiz</h1>' in body.decode() and '<strong>Text</strong>' in body.decode(), body.decode()[-300:])
# Show formatted: Markdown over 256 KB is plain text with a button (a link to ?formatted=1, the note document
# runs no script); asked for, it is formatted with the same brake and limits; over 4 MB no button.
FMT = '?formatted=1'
st, _, body = u3.get(APP + 'note/' + E['Mittel'])
b = body.decode()
check('formatted: 340 KB note plain with the notice and the button (a link to ?formatted=1)',
      st == 200 and '<pre' in b and f'href="{FMT}"' in b and 'n4a-fmt' in b and '<h1>' not in b, b[:400])
(st, _, body), wall = timed(lambda: u3.get(APP + 'note/' + E['Mittel'] + FMT))
b = body.decode()
measure['formatted_340k'] = {'wall_ms': wall, 'bytes': len(body)}
check('formatted: asked for, the same note is formatted (no notice, no button)',
      st == 200 and '<h1>Mittlere Notiz</h1>' in b and '<strong>fettem</strong>' in b and 'n4a-notice' not in b.split('<article>', 1)[-1] and 'n4a-fmt' not in b, b[:300])
(st, _, body), wall = timed(lambda: u3.get(APP + 'note/' + E['Bombe'] + FMT))
b = body.decode()
measure['formatted_bomb'] = {'wall_ms': wall, 'bytes': len(body)}
check('formatted: emphasis bomb stays plain text with "too complex", within 10 s, no button',
      st == 200 and '<pre' in b and 'n4a-complex' in b and 'n4a-fmt' not in b and wall < 10000, f'{st} {wall} ms ' + b[:300])
st, _, body = u3.get(APP + 'note/' + E['Gross formatiert'])
b = body.decode()
check('formatted: 4.8 MB note plain without a button', st == 200 and '<pre' in b and 'n4a-fmt' not in b, b[:300])
st, _, body = u3.get(APP + 'note/' + E['Gross formatiert'] + FMT)
check('formatted: over 4 MB the parameter changes nothing', st == 200 and '<pre' in body.decode() and '<h1>' not in body.decode())
st, _, body = u3.get(APP + 'note/' + E['Klein'] + FMT)
check('formatted: small note unchanged with the parameter', '<h1>Kleine Notiz</h1>' in body.decode())
st, _, _ = anon.get(APP + 'note/' + E['Mittel'] + FMT)
check('formatted: without login refused like the note', st in (401, 403), str(st))
st, _, _ = u3.req(APP + 'note/' + E['Mittel'] + FMT, data=b'x', method='POST')
check('formatted: only GET', st in (404, 405), str(st))
# Several at once (a loop on the button): one formatted render per user at a time, the others plain text.
import concurrent.futures
with concurrent.futures.ThreadPoolExecutor(6) as ex:
    rs = list(ex.map(lambda _: timed(lambda: u3.get(APP + 'note/' + E['Bombe'] + FMT)), range(6)))
measure['formatted_parallel6'] = {'wall_ms_max': max(w for _, w in rs)}
check('formatted: 6 parallel requests all answer, within 15 s, plain text', all(r[0] == 200 and b'<pre' in r[2] for r, _ in rs) and max(w for _, w in rs) < 15000,
      str([(r[0], w) for r, w in rs]))
check('edge: READ ONLY: Rand-Joplin unchanged by the view', rand_before == rand_files())
# Sync folder gone (moved away by the user): the view says so and the index with its note texts is removed.
had = (index_file(U[2]), index_file(U[2], 'txt'))
mv = urllib.request.Request(f'{NC}/remote.php/dav/files/{U[2]}/Rand-Joplin', method='MOVE', headers={
    'Authorization': 'Basic ' + base64.b64encode(f'{U[2]}:{PW[U[2]]}'.encode()).decode(), 'Destination': f'{NC}/remote.php/dav/files/{U[2]}/Rand-Weg'})
urllib.request.urlopen(mv, timeout=60)
st, _, t = u3.tree()
check('edge: sync folder gone: view says missing, index and note texts removed', all(had) and t.get('missing') is True
      and index_file(U[2]) == '' and index_file(U[2], 'txt') == '', f'{had} {t} {index_file(U[2])!r} {index_file(U[2], "txt")!r}')
st, loc = u3.set_folder('Joplin')
u3.built_tree()

# --- Settings: the sync folder of the online view (per user), CSRF, traversal ---
st, loc = u1.set_folder('Joplin', token=False)
check('folder setting without CSRF token refused', st in (412, 403) or 'n4a-online=saved' not in loc, f'{st} {loc}')
for bad in ('../' + U[1] + '/files/Joplin', '/', '', 'Joplin/..', 'a/../b', './Joplin', 'Joplin\\..\\x', '..', 'a/ b', 'x\x00y', '//', 'a//b'):
    st, loc = u1.set_folder(bad)
    check(f'folder setting refuses {bad!r}', st == 303 and loc.endswith('n4a-online=invalid'), f'{st} {loc}')
st, _, t = u1.tree()
check('after refused settings user 1 still reads its own folder', t.get('all') == M['notes_visible'], str(t.get('all')))
st, loc = u1.set_folder('Nicht/da')
st2, _, t = u1.tree()
check('folder that does not exist: saved, view says missing (nothing created)', loc.endswith('n4a-online=saved') and t.get('missing') is True
      and dexec('sh', '-c', f'test -e {DATA}/{U[0]}/files/Nicht && echo yes || echo no').strip() == 'no', str(t)[:200])

# Shared folder: user 2 shares a sync folder (copy of its own) read only with user 1; user 1 points the online view at the share.
sh = urllib.request.Request(NC + '/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json', method='POST',
                            data=urllib.parse.urlencode({'path': '/Freigabe-Joplin', 'shareType': 0, 'shareWith': U[0], 'permissions': 1}).encode(),
                            headers={'OCS-APIRequest': 'true', 'Authorization': 'Basic ' + base64.b64encode(f'{U[1]}:{PW[U[1]]}'.encode()).decode()})
try:
    share = json.loads(urllib.request.urlopen(sh, timeout=60).read())['ocs']['data']
except urllib.error.HTTPError as e:
    share = {'error': e.code}
target = (share.get('file_target') or '').strip('/')
check('share created (read only)', bool(target) and share.get('permissions') == 1, str(share)[:200])
if target:
    st, loc = u1.set_folder(target)
    st, _, t = u1.built_tree()
    check('online view reads a folder shared with the user', t.get('all') == 3 and {f['title'] for f in t.get('folders', [])} == {'Echt Oben', 'Echt Unter'}, str(t)[:300])
    st, _, body = u1.get(APP + 'note/1c1d26a1379141268dd9ec9591f07bab')
    check('note of the shared folder opens', st == 200 and '<table>' in body.decode(), str(st))
st, loc = u1.set_folder('/Joplin/')
check('folder setting with slashes saved as Joplin', loc.endswith('n4a-online=saved'))
st, _, t = u1.built_tree()
check('back on the own folder after the setting', t.get('all') == M['notes_visible'], str(t.get('all')))

# --- Marks: notebook icons, Notebook Multitool data, todos, tags, conflicts (Joplin CLI files, fixtures marks/) ---
st, loc = u2.set_folder('Marken-Joplin')
st, _, tm = u2.built_tree()
fb = {f['title']: f for f in tm.get('folders', [])}
check('marks: notebooks read', {'Marken Oben', 'Marken Unter', 'Marken Drei', 'Marken FA', 'Marken Bild', 'Marken Böse'} <= set(fb), str(list(fb)))
o = fb.get('Marken Oben', {})
check('marks: Joplin emoji icon, plugin colour, emoji, favourite', o.get('icon') == {'type': 'emoji', 'emoji': '📚'} and o.get('color') == 'blue' and o.get('mark') == '🚀' and o.get('favorite') is True, str(o))
check('marks: FontAwesome icon as name only', fb.get('Marken FA', {}).get('icon') == {'type': 'fa', 'name': 'fas fa-book'})
check('marks: PNG icon as data URL', str(fb.get('Marken Bild', {}).get('icon', {}).get('src', '')).startswith('data:image/png;base64,'))
check('marks: SVG icon, unknown colour, bad emoji dropped', 'icon' not in fb.get('Marken Böse', {}) and 'mark' not in fb.get('Marken Böse', {}) and fb.get('Marken Böse', {}).get('color') == 'red'
      and not ({'icon', 'color', 'mark', 'order', 'favorite'} & set(fb.get('Marken Drei', {}))), str(fb.get('Marken Böse')) + str(fb.get('Marken Drei')))
top = [f['title'] for f in tm.get('folders', []) if f['parent'] == '']
check('marks: plugin order first, then by title', top == ['Marken FA', 'Marken Oben', 'Marken Bild', 'Marken Böse', 'Marken Drei'], str(top))
check('marks: counts (notes, with sub-notebooks; conflict not counted)', o.get('count') == 5 and o.get('total') == 5 and tm.get('conflicts') == 1, str(o))
tg = {t['title']: t for t in tm.get('tags', [])}
check('marks: tags with counts (a tag name with markup stays text)', tg.get('wichtig', {}).get('count') == 2 and tg.get('<img src=x onerror=alert(1)>', {}).get('count') == 1, str(tm.get('tags')))
st, _, body = u2.api('notes', folder=o.get('id', ''))
nb = {n['title']: n for n in json.loads(body).get('notes', [])}
check('marks: todo with due time, done todo', nb.get('Aufgabe offen', {}).get('todo') is True and nb['Aufgabe offen'].get('due') == 1798761600000 and nb.get('Aufgabe erledigt', {}).get('done') is True, str(nb.get('Aufgabe offen')))
check('marks: attachment mark', nb.get('Mit Anhang', {}).get('attachments') is True and nb.get('Seite Eltern', {}).get('attachments') is False)
check('marks: tags per note', nb.get('Seite Eltern', {}).get('tags') == [tg.get('wichtig', {}).get('id')], str(nb.get('Seite Eltern')))
check('marks: subpage (Multitool), unknown child ignored', nb.get('Seite Kind', {}).get('parent') == nb.get('Seite Eltern', {}).get('id') and 'parent' not in nb.get('Seite Eltern', {}), str(nb.get('Seite Kind')))
st, _, body = u2.api('notes', view='conflicts')
check('marks: conflict note listed as conflict', [(n['title'], n['conflict']) for n in json.loads(body)['notes']] == [('Konfliktfassung', True)], body[:200])
wid = tg.get('wichtig', {}).get('id', '')
xid = tg.get('<img src=x onerror=alert(1)>', {}).get('id', '')
def titles(**q):
    st, _, b = u2.api('notes', **q)
    return sorted(n['title'] for n in json.loads(b).get('notes', [])) if st == 200 else st
check('search: tag name as word', titles(q='wichtig') == ['Aufgabe offen', 'Seite Eltern'], str(titles(q='wichtig')))
check('search: #prefix of a tag', titles(q='#WICH') == ['Aufgabe offen', 'Seite Eltern'])
check('search: #prefix and a word', titles(q='#wich aufgabe') == ['Aufgabe offen'])
check('search: markup in the query is just text', titles(q='<img') == ['Seite Kind'], str(titles(q='<img')))
st, h, body = u2.api('notes', q='<img src=x onerror=alert(1)>')
check('search: answer is JSON, matching tag listed', h.get('Content-Type', '').startswith('application/json') and json.loads(body).get('tags') == [xid], body[:200])
check('tag filter: one tag', titles(inc=wid) == ['Aufgabe offen', 'Seite Eltern'])
check('tag filter: all of two tags', titles(inc=wid + ',' + xid) == [])
check('tag filter: any of two tags', titles(inc=wid + ',' + xid, mode='any') == ['Aufgabe offen', 'Seite Eltern', 'Seite Kind'])
check('tag filter: exclude', titles(inc=wid, exc=wid) == [] and 'Seite Eltern' not in titles(exc=wid))
check('tag filter + search', titles(inc=wid, q='seite') == ['Seite Eltern'])
for bad in ({'inc': 'x'}, {'exc': wid + ',../x'}, {'mode': 'some'}):
    st, _, _ = u2.api('notes', **bad)
    check(f'bad filter parameter refused {bad}', st == 400, str(st))

# --- Settings of the page (Nextcloud user settings via api/prefs, CSRF): layout, hidden notebooks/notes/tags ---
def prefs(data, token=True, header=True):
    hd = {'Content-Type': 'application/json', 'Origin': NC, 'Sec-Fetch-Site': 'same-origin'}
    if header: hd['X-Note4ALL'] = '1'
    if token: hd['requesttoken'] = u2.token()
    return u2.req(APP + 'api/prefs', data=json.dumps(data).encode(), headers=hd, method='POST')
st, _, _ = prefs({'w1': 300}, token=False)
check('prefs without CSRF token refused', st in (403, 412), str(st))
st, _, _ = prefs({'w1': 300}, header=False)
check('prefs without X-Note4ALL refused', st == 412, str(st))
st, _, _ = S().req(APP + 'api/prefs', data=b'{"w1":300}', headers={'Content-Type': 'application/json', 'X-Note4ALL': '1'}, method='POST')
check('prefs without login refused', st in (401, 403, 412), str(st))
for bad in ({'w1': '300'}, {'c1': 1}, {'hidden': ['x']}, {'hiddenTags': 'abc'}, {}, {'other': 1}, {'pwaHint': 'no'}, {'pwaHint': 0}, {'autosave': 'on'}, {'autosave': 1}, {'openEdit': 'yes'}, {'openEdit': 1}, {'theme': 'blue'}, {'theme': 1}, {'defaultFolder': 'zz'}, {'defaultFolder': 1}, {'defaultFolder': 'f9' * 16}, {'webAppHint': True}, {'webAppHint': 'no'}):
    st, _, _ = prefs(bad)
    check(f'prefs refuse {bad}', st == 400, str(st))
page = u2.get(APP)[2].decode()
check('page: home screen hint on by default', '&quot;pwaHint&quot;:true' in page)
st, _, body = prefs({'pwaHint': False})
check('prefs: home screen hint switched off', st == 200 and json.loads(body).get('pwaHint') is False, body[:200])
page = u2.get(APP)[2].decode()
check('page carries the hint setting', '&quot;pwaHint&quot;:false' in page)
# 0.6 (B18): the admins' one-time hint about the Joplin web app: never for an account without the admin settings
check('page: no web app hint for a user who is no admin', '&quot;webAppHint&quot;:false' in page)
st, _, _ = prefs({'webAppHint': False})
check('prefs: the web app hint can only be closed', st == 200, str(st))
check('page: autosave on by default (A1)', '&quot;autosave&quot;:true' in page)
st, _, body = prefs({'autosave': False})
check('prefs: autosave off, kept for the account', st == 200 and json.loads(body).get('autosave') is False, body[:200])
check('page carries autosave off', '&quot;autosave&quot;:false' in u2.get(APP)[2].decode())
st, _, body = prefs({'autosave': True})
check('prefs: autosave on again', st == 200 and json.loads(body).get('autosave') is True, body[:200])
check('page: notes open in the editor off by default (0.5)', '&quot;openEdit&quot;:false' in page)
st, _, body = prefs({'openEdit': True})
check('prefs: notes open in the editor, kept for the account', st == 200 and json.loads(body).get('openEdit') is True and '&quot;openEdit&quot;:true' in u2.get(APP)[2].decode(), body[:200])
st, _, body = prefs({'openEdit': False})
check('prefs: notes open in the editor off again', st == 200 and json.loads(body).get('openEdit') is False, body[:200])
st, _, body = prefs({'w1': 333, 'w2': 99999, 'c2': True})
check('prefs: layout saved (clamped)', st == 200 and json.loads(body)['layout'] == {'w1': 333, 'w2': 900, 'c1': False, 'c2': True}, body[:200])
page = u2.get(APP)[2].decode()
check('page carries the saved layout', '&quot;w1&quot;:333' in page and '&quot;c2&quot;:true' in page, re.search(r'data-prefs="[^"]*"', page).group(0)[:200] if 'data-prefs' in page else 'none')
st, _, body = prefs({'c1': True})
check('prefs: a partial layout keeps the stored values', st == 200 and json.loads(body)['layout'] == {'w1': 333, 'w2': 900, 'c1': True, 'c2': True}, body[:200])
st, _, body = prefs({'c1': False})
uid_ = fb.get('Marken Unter', {}).get('id', '')
st, _, body = prefs({'hidden': [o.get('id', ''), 'f' * 32]})
st, _, th = u2.tree()
hid = {f['title']: f for f in th.get('hidden', [])}
check('hidden notebook: gone from the tree with its sub-notebook', 'Marken Oben' not in {f['title'] for f in th['folders']} and 'Marken Unter' not in {f['title'] for f in th['folders']}
      and hid.get('Marken Oben', {}).get('root') is True and hid.get('Marken Unter', {}).get('root') is False, str(th.get('hidden'))[:300])
check('hidden notebook: unknown id in the setting ignored', len(th['folders']) == 4 and len(th['hidden']) == 2)
check('hidden notebook: its notes out of counts and tag counts', th.get('all') == 0 and not th.get('tags'), f"{th.get('all')} {th.get('tags')}")
check('hidden notebook: its notes out of search and tag filter', titles(q='wichtig') == [] and titles(inc=wid) == [] and titles(view='all') == [])
check('hidden notebook: still opens when chosen', titles(folder=o.get('id', '')) != [])
st, _, body = prefs({'hidden': [], 'hiddenNotes': [nb['Aufgabe offen']['id']], 'hiddenTags': [xid]})
st, _, th = u2.tree()
st, _, b = u2.api('notes', folder=o.get('id', ''))
lst = json.loads(b)
check('hidden note: out of the list, listed apart', 'Aufgabe offen' not in [n['title'] for n in lst['notes']] and lst['hiddenTotal'] == 1 and lst['hidden'][0]['title'] == 'Aufgabe offen', str(lst.get('hidden'))[:200])
check('hidden note: out of search, tag counts', titles(q='aufgabe') == ['Aufgabe erledigt'] and {t['title']: t['count'] for t in th['tags']}.get('wichtig') == 1, str(th.get('tags')))
check('hidden tag: out of the tag list, listed apart, notes stay', [t['title'] for t in th['tags']] == ['wichtig'] and [t['id'] for t in th.get('hiddenTags', [])] == [xid] and 'Seite Kind' in [n['title'] for n in lst['notes']])
check('hidden tag: no chip at notes, no search hit on its name', all(xid not in n['tags'] for n in lst['notes']) and titles(q='onerror') == [])
st, _, body = prefs({'hidden': [], 'hiddenNotes': [], 'hiddenTags': []})
check('prefs: everything shown again', st == 200 and json.loads(body) == {'nav': {'sort': 'custom', 'sizes': [], 'closed': []}, 'ribbon': 'simple', 'layout': {'w1': 333, 'w2': 900, 'c1': False, 'c2': True}, 'pwaHint': False, 'autosave': True, 'keepMeta': True, 'maps': 'osm', 'editor': 'wysiwyg', 'view': {'lh': 'm', 'fs': 'm', 'ff': 'sans', 'w': 'full'}, 'openEdit': False, 'theme': 'auto', 'defaultFolder': '', 'hidden': [], 'hiddenNotes': [], 'hiddenTags': []}, body[:200])
# B38 (0.6): hide/unhide as changes applied on the server, so a page loaded earlier (another device) cannot undo what
# another one hid; GET api/prefs gives the stored settings (B37: a page takes over other devices' changes)
fd = fb.get('Marken Drei', {}).get('id', '')
ob = o.get('id', '')
st, _, body = prefs({'hide': {'hidden': [ob]}})
st2, _, body2 = prefs({'hide': {'hidden': [fd]}})   # a second device that never saw the first change
check('prefs (B38): hide adds to the stored list (two devices)', st == 200 and st2 == 200 and sorted(json.loads(body2).get('hidden', [])) == sorted([ob, fd]), body2[:200])
st, _, body = prefs({'unhide': {'hidden': [ob]}})
check('prefs (B38): unhide removes only that id', st == 200 and json.loads(body).get('hidden') == [fd], body[:200])
st, _, body = prefs({'hide': {'hiddenNotes': [nb['Aufgabe offen']['id']], 'hiddenTags': [xid]}, 'unhide': {'hidden': [fd, ob]}})
b38 = json.loads(body) if st == 200 else {}
check('prefs (B38): hide and unhide of several lists in one request', st == 200 and b38.get('hidden') == [] and b38.get('hiddenNotes') == [nb['Aufgabe offen']['id']] and b38.get('hiddenTags') == [xid], body[:200])
st, _, body = prefs({'w1': 340})   # another setting: the lists stay
check('prefs (B38): another setting keeps the hidden lists', st == 200 and json.loads(body).get('hiddenTags') == [xid], body[:200])
st, h, body = u2.api('prefs')
g = json.loads(body) if st == 200 else {}
check('prefs (B37): GET api/prefs answers the stored settings, no-store', st == 200 and g.get('hiddenTags') == [xid] and g.get('hiddenNotes') == [nb['Aufgabe offen']['id']] and g.get('layout', {}).get('w1') == 340
      and 'no-store' in h.get('Cache-Control', ''), f'{st} {body[:200]}')
st, _, _ = u2.get(APP + 'api/prefs')
check('prefs (B37): GET without X-Note4ALL refused', st == 412, str(st))
st, _, _ = S().get(APP + 'api/prefs', headers={'X-Note4ALL': '1'})
check('prefs (B37): GET without login refused', st in (401, 403, 412), str(st))
for bad in ({'hide': []}, {'hide': {}}, {'hide': {'other': [ob]}}, {'hide': {'hidden': ['x']}}, {'unhide': {'hidden': ob}}, {'hide': 'x'},
            {'hide': {'hidden': [ob]}, 'hidden': []}, {'hide': {'hidden': ['e' * 32]}, 'unhide': {'hidden': ['e' * 32]}}):
    st, _, _ = prefs(bad)
    check(f'prefs (B38) refuse {str(bad)[:80]}', st == 400, str(st))
st0, _, _ = prefs({'hide': {'hidden': [ob]}})
st, _, body = prefs({'hide': {'hidden': [f'{i:032x}' for i in range(1, 1001)]}})   # 1 stored + 1000 = 1001
check('prefs (B38): more than 1000 hidden ids refused, list unchanged', st0 == 200 and st == 400 and json.loads(u2.api('prefs')[2]).get('hidden') == [ob], str(st))
st, _, body = prefs({'unhide': {'hidden': [ob]}})
st, _, body = prefs({'unhide': {'hiddenNotes': [nb['Aufgabe offen']['id']], 'hiddenTags': [xid]}})
check('prefs (B38): all shown again (empty lists removed)', st == 200 and json.loads(body).get('hiddenNotes') == [] and json.loads(body).get('hiddenTags') == [], body[:200])
st, loc = u2.set_folder('Joplin')

# --- Incremental: unchanged etag = no parse; folder untouched by the view ---
st, h, t = u1.tree()
check('index unchanged after all requests (nothing parsed again)', t.get('index', {}).get('parsed', 0) == 0, str(t.get('index')))

after = snapshot()
check('READ ONLY: sync folders identical (content, size, mtime, inode, mode)', before[0] == after[0], 'differs')
check('READ ONLY: file cache rows identical (etag, mtime, size)', before[1] == after[1], 'differs')

# --- Incremental update after a change by "Joplin" (WebDAV PUT as the user, after the read-only proof) ---
nid = M['notes'][1]
src = dexec('cat', f'{DATA}/{U[0]}/files/Joplin/{nid}.md')
auth = 'Basic ' + base64.b64encode(f"{U[0]}:{PW[U[0]]}".encode()).decode()
def put(text):
    r = urllib.request.Request(f'{NC}/remote.php/dav/files/{U[0]}/Joplin/{nid}.md', data=text.encode(), method='PUT', headers={'Authorization': auth})
    urllib.request.urlopen(r, timeout=60)
put(src.replace('Notiz 00001', 'Notiz 00001 GEÄNDERT', 1))
(st, h, t), wall = timed(lambda: u1.tree())
idx = t.get('index', {})
measure['incremental_one_change'] = {'wall_ms': wall, **idx}
check('after one change only that file is read again', idx.get('parsed') == 1 and idx.get('removed') == 0 and 'updating' not in t, str(idx))
st, _, body = u1.api('notes', q='GEÄNDERT')
check('changed title found', [n['id'] for n in json.loads(body)['notes']] == [nid])
put(src)

# --- User deleted: the index (note titles in app data) goes with the user ---
had = index_file(U[2])
u2.built_tree()  # user 2 back on its own folder (real Joplin notes with text)
had_txt = index_file(U[1], 'txt')
occ('user:delete', U[2])
check('index of a deleted user removed', had != '' and index_file(U[2]) == '', f'before {had!r}, after {index_file(U[2])!r}')
occ('user:delete', U[1])
check('note texts (full-text search) of a deleted user removed', had_txt != '' and index_file(U[1], 'txt') == '' and index_file(U[1]) == '', f'before {had_txt!r}')

# --- Never on the notes address (no Nextcloud login may happen there): 127.0.0.1 becomes the notes address ---
occ('config:app:set', 'note4all', 'test_insecure', '--value=yes')
occ('config:app:set', 'note4all', 'notes_origin', '--value=' + NC)
def settle(want):  # Nextcloud keeps app config in APCu for a few seconds (occ runs in another process)
    for _ in range(40):
        if S().get(APP)[0] == want: return True
        time.sleep(0.5)
    return False
try:
    check('notes address config active', settle(404))
    for p in ('', 'app.js', 'api/tree', 'api/graph?all=1', 'note/' + M['notes'][0], 'res/' + M['images'][0]):
        st, h, _ = S().get(APP + p, headers={'X-Note4ALL': '1'})
        check(f'online view not served on the notes address: /{p}', st == 404 and '/login' not in h.get('Location', ''), str(st))
    st, _, _ = S().req(APP + 'api/prefs', data=b'{"w1":300}', headers={'Content-Type': 'application/json', 'X-Note4ALL': '1'}, method='POST')
    check('settings endpoint refused on the notes address (no session there: CSRF 412 or 404)', st in (404, 412), str(st))
    other = NC.replace('127.0.0.1', 'localhost')
    st, h, ob = S().get(other + '/index.php/apps/note4all/online/')
    check('online view still served on the Nextcloud address (login page)', st == 200 and 'redirect_url=' in ob.decode(errors='replace'), f'{st}')
finally:
    occ('config:app:delete', 'note4all', 'notes_origin')
    occ('config:app:delete', 'note4all', 'test_insecure')
    settle(200)

# --- App disabled (also the first step of removing it): the online view's app data (indexes, note texts) is removed ---
online_dir = lambda: dexec('sh', '-c', f'ls {DATA}/appdata_*/note4all/online/ 2>/dev/null || true').split()
had = online_dir()
try:
    occ('app:disable', 'note4all')
    gone = online_dir()
    check('app disabled: online view data (indexes, note texts) removed', any(f.endswith('.idx') for f in had) and not any(re.search(r'\.(idx|t[0-9a-f]{2})$', f) for f in gone), f'{had} -> {gone}')
finally:
    occ('app:enable', 'note4all')
check('app enabled again', 'note4all' in json.loads(occ('app:list', '--output=json') or '{}').get('enabled', {}))

print('MEASURE ' + json.dumps(measure, ensure_ascii=False))
print(f'{checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
