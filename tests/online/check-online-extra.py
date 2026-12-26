#!/usr/bin/env python3
"""Online view checks that change the instance (apps, mounts, audit log, two-factor): ONLY for a throwaway test
container of your own, never for the shared ones (it enables admin_audit, twofactor_totp, files_external, installs
groupfolders from the App Store once, and sets the log level). Synthetic data only (the Joplin CLI fixtures).

- Audit log: opening a note in the online view is recorded as a file read of exactly that file (the online view
  reads through Nextcloud's file API).
- Two-factor login: after the password, before the second factor, the online view gives nothing (page, API, note,
  attachment); after the TOTP code it works.
- Group folder and external storage (local) as the sync folder: the online view reads them (folder setting).
- Read only also there: files and file cache rows of the group folder / external folder unchanged.

Usage: THROWAWAY=yes CONTAINER=<own container> NC=http://127.0.0.1:<port> python3 tests/online/check-online-extra.py
"""
import base64, hashlib, hmac, json, os, re, struct, subprocess, sys, time, urllib.error, urllib.parse, urllib.request, http.cookiejar

if os.environ.get('THROWAWAY') != 'yes':
    sys.exit('check-online-extra: only for a throwaway container of your own (THROWAWAY=yes); it changes the instance')
C = os.environ['CONTAINER']
NC = os.environ['NC']
APP = NC + '/index.php/apps/note4all/online/'
FX = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'fixtures/joplin-cli-3.7.4/plain')
NOTE = '1c1d26a1379141268dd9ec9591f07bab'
fails = checks = 0


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'))
    fails += 0 if ok else 1


def sh(*cmd, user=None, ok=False, env=None):
    e = []
    for k, v in (env or {}).items():
        e += ['-e', f'{k}={v}']
    r = subprocess.run(['docker', 'exec'] + e + (['-u', user] if user else []) + [C] + list(cmd), capture_output=True, text=True)
    if r.returncode and not ok:
        raise RuntimeError(f'{cmd}: {r.stderr[-500:]}')
    return r.stdout


def occ(*a, ok=True):
    return sh('php', 'occ', *a, user='www-data', ok=ok)


def php(code, *args):
    return sh('php', '-r', 'require "/var/www/html/lib/base.php"; ' + code, *args, user='www-data')


def totp(secret, t=None):
    key = base64.b32decode(secret.upper() + '=' * (-len(secret) % 8))
    msg = struct.pack('>Q', int((t or time.time()) // 30))
    h = hmac.new(key, msg, hashlib.sha1).digest()
    o = h[-1] & 15
    return '%06d' % ((struct.unpack('>I', h[o:o + 4])[0] & 0x7fffffff) % 1000000)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class S:
    def __init__(self):
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())

    def req(self, url, data=None, headers=None):
        try:
            with self.op.open(urllib.request.Request(url, data=data, headers=headers or {}), timeout=120) as r:
                return r.status, r.headers, r.read()
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read()

    def login(self, user, pw):
        page = self.req(NC + '/index.php/login')[2].decode()
        tok = re.search(r'data-requesttoken="([^"]+)"', page).group(1)
        return self.req(NC + '/index.php/login', urllib.parse.urlencode({'user': user, 'password': pw, 'requesttoken': tok}).encode(), {'Origin': NC})

    def api(self, path):
        return self.req(APP + 'api/' + path, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})

    def token(self):
        return json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']

    def set_folder(self, folder):
        return self.req(NC + '/index.php/apps/note4all/settings/online', urllib.parse.urlencode({'folder': folder, 'requesttoken': self.token()}).encode(), {'Origin': NC})

    def tree(self, wait_mount=False):
        """The tree once built; with wait_mount also while a just added mount is not visible yet (Nextcloud's
        caches in other server processes), up to 5 minutes; the time it took is printed."""
        t0 = time.time()
        while time.time() - t0 < (300 if wait_mount else 30):
            st, _, b = self.api('tree')
            t = json.loads(b) if st == 200 else {}
            if not t.get('building') and not (wait_mount and t.get('missing')):
                if wait_mount:
                    print(f'INFO mount visible after {time.time() - t0:.1f} s')
                return st, t
            time.sleep(0.5)
        return st, t


DATA = occ('config:system:get', 'datadirectory').strip()
# Nextcloud caches a user's mounts for 5 minutes (fs_mount_cache_duration): a group folder or external storage added
# after the user's last full setup is found by path only after that. Off for this check (restored at the end).
occ('config:system:set', 'fs_mount_cache_duration', '--value=0', '--type=integer')
U, G = 'n4a-x1', 'n4a-xg'
PW = 'N4a-' + base64.b64encode(os.urandom(18)).decode().replace('/', 'a').replace('+', 'b')
occ('user:delete', U, ok=True)
sh('php', 'occ', 'user:add', '--password-from-env', U, user='www-data', env={'OC_PASS': PW})
sh('mkdir', '-p', f'{DATA}/{U}/files')
subprocess.run(['docker', 'cp', '-q', FX, f'{C}:{DATA}/{U}/files/Joplin'], check=True)
sh('chown', '-R', 'www-data:www-data', f'{DATA}/{U}')
occ('files:scan', U, ok=True); occ('files:scan', U, ok=True)

# --- Audit log: the online view's reads are recorded ---
log = f'{DATA}/n4a-audit.log'
occ('app:enable', 'admin_audit')
occ('config:app:set', 'admin_audit', 'logfile', f'--value={log}')
old_level = occ('config:system:get', 'loglevel', ok=True).strip()
occ('config:system:set', 'loglevel', '--value=1', '--type=integer')
sh('sh', '-c', f': > {log}; chown www-data {log}')
s = S()
st, h, _ = s.login(U, PW)
check('login', st == 303 and 'login' not in h.get('Location', ''), f'{st} {h.get("Location")}')
st, t = s.tree()
check('tree of the CLI target', st == 200 and t.get('all') == 3, str(t)[:200])
sh('sh', '-c', f': > {log}')
st, _, body = s.req(APP + 'note/' + NOTE)
time.sleep(1)
audit = sh('cat', log)
check('audit log records the online view reading the note file', st == 200 and f'/{U}/files/Joplin/{NOTE}.md' in audit and 'accessed' in audit, audit[-600:])
occ('app:disable', 'admin_audit')
if old_level:
    occ('config:system:set', 'loglevel', f'--value={old_level}', '--type=integer')
else:
    occ('config:system:delete', 'loglevel')

# --- External storage (local) as the sync folder ---
occ('app:enable', 'files_external')
occ('config:system:set', 'files_external_allow_create_new_local', '--value=true', '--type=boolean')  # local mounts (off by default)
sh('sh', '-c', 'rm -rf /srv/n4a-ext && mkdir -p /srv/n4a-ext')
subprocess.run(['docker', 'cp', '-q', FX + '/.', f'{C}:/srv/n4a-ext/'], check=True)
sh('chown', '-R', 'www-data:www-data', '/srv/n4a-ext')
mid = re.search(r'\d+', occ('files_external:create', '/JoplinExt', 'local', 'null::null', '-c', 'datadir=/srv/n4a-ext')).group(0)
occ('files_external:applicable', '--add-user', U, mid)
check('external mount verified', 'ok' in occ('files_external:verify', mid, ok=True).lower(), occ('files_external:verify', mid, ok=True)[-200:])
before = sh('sh', '-c', 'cd /srv/n4a-ext && find . -printf "%p %s %T@ %i %m\\n" | sort && find . -type f -print0 | sort -z | xargs -0 sha256sum')
st, h, _ = s.set_folder('JoplinExt')
check('folder setting JoplinExt saved', st == 303 and h.get('Location', '').endswith('n4a-online=saved'), f'{st} {h.get("Location")}')
st, t = s.tree(wait_mount=True)
check('external storage as sync folder: notes listed', st == 200 and t.get('all') == 3, str(t)[:200])
st, _, body = s.req(APP + 'note/' + NOTE)
check('external storage: note opens', st == 200 and b'<table>' in body, str(st))
check('external storage: files unchanged (read only)', before == sh('sh', '-c', 'cd /srv/n4a-ext && find . -printf "%p %s %T@ %i %m\\n" | sort && find . -type f -print0 | sort -z | xargs -0 sha256sum'))
# A change made outside Nextcloud (replace the file, as sync tools do): seen once Nextcloud notices it.
src = sh('cat', f'/srv/n4a-ext/{NOTE}.md')
p = subprocess.run(['docker', 'exec', '-i', '-u', 'www-data', C, 'sh', '-c', f'cat > /srv/n4a-ext/.tmp-n && touch -d "+2 seconds" /srv/n4a-ext/.tmp-n && mv /srv/n4a-ext/.tmp-n /srv/n4a-ext/{NOTE}.md'],
                   input=src.replace('Echte Notiz Markdown', 'Echte Notiz EXTERN GEÄNDERT', 1), text=True)
time.sleep(1)
st, t = s.tree()
st, _, body = s.api('notes?q=EXTERN')
seen = json.loads(body).get('total') if st == 200 else None
print(f'INFO external storage: change made outside Nextcloud seen without a scan: {seen == 1}')
occ('files:scan', f'--path=/{U}/files/JoplinExt', ok=True)
st, t = s.tree()
st, _, body = s.api('notes?q=EXTERN')
seen = json.loads(body).get('total') if st == 200 else None
check('external storage: change made outside Nextcloud seen once Nextcloud scanned it', seen == 1, f'found {seen}')
occ('files_external:delete', '-y', mid)
occ('config:system:delete', 'files_external_allow_create_new_local')
occ('app:disable', 'files_external')

# --- Group folder as the sync folder (app from the App Store, installed once) ---
gf_installed = 'groupfolders' in occ('app:list', '--output=json')
if not gf_installed:
    occ('app:install', 'groupfolders', ok=True)
occ('app:enable', 'groupfolders', ok=True)
if 'groupfolders' in json.loads(occ('app:list', '--output=json')).get('enabled', {}):
    occ('group:add', G, ok=True); occ('group:adduser', G, U, ok=True)
    gid = re.search(r'\d+', occ('groupfolders:create', 'JoplinGF')).group(0)
    occ('groupfolders:group', gid, G, 'read')
    base = sh('sh', '-c', f'ls -d {DATA}/__groupfolders/{gid}/files 2>/dev/null || ls -d {DATA}/__groupfolders/{gid}').strip()
    subprocess.run(['docker', 'cp', '-q', FX + '/.', f'{C}:{base}/'], check=True)
    sh('chown', '-R', 'www-data:www-data', f'{DATA}/__groupfolders')
    occ('groupfolders:scan', gid, ok=True)
    st, h, _ = s.set_folder('JoplinGF')
    check('folder setting JoplinGF saved', st == 303 and h.get('Location', '').endswith('n4a-online=saved'), f'{st} {h.get("Location")}')
    st, t = s.tree(wait_mount=True)
    check('group folder (read only for the group) as sync folder: notes listed', st == 200 and t.get('all') == 3, str(t)[:200])
    st, _, body = s.req(APP + 'note/' + NOTE)
    check('group folder: note opens', st == 200 and b'<table>' in body, str(st))
    occ('groupfolders:delete', '-f', gid, ok=True)
    occ('group:delete', G, ok=True)
else:
    check('groupfolders app available', False, 'App Store install failed')

# --- Two-factor login (twofactor_totp) ---
occ('app:enable', 'twofactor_totp')
secret = php('$u = \\OCP\\Server::get(\\OCP\\IUserManager::class)->get($argv[1]); \\OC_App::loadApp("twofactor_totp"); echo \\OCP\\Server::get(\\OCA\\TwoFactorTOTP\\Service\\ITotp::class)->createSecret($u);', U).strip()
enabled = php('$u = \\OCP\\Server::get(\\OCP\\IUserManager::class)->get($argv[1]); \\OC_App::loadApp("twofactor_totp"); var_export(\\OCP\\Server::get(\\OCA\\TwoFactorTOTP\\Service\\ITotp::class)->enable($u, $argv[2]));', U, totp(secret)).strip()
check('TOTP enabled for the test user', enabled == 'true', enabled)
time.sleep(31)  # a fresh code for the login (TOTP codes are used once)
s.set_folder('Joplin')
s2 = S()
st, h, _ = s2.login(U, PW)
check('password accepted, second factor asked', st == 303 and 'challenge' in h.get('Location', ''), f'{st} {h.get("Location")}')
for p, hd in (('', {}), ('api/tree', {'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'}), ('api/notes?view=all', {'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'}), ('api/graph?all=1', {'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'}),
              ('note/' + NOTE, {}), ('res/f117f170bde14da4800f67034cdd016f', {})):
    st, h, body = s2.req(APP + p, headers=hd)
    check(f'before the second factor: /online/{p} gives nothing', st != 200 and b'Echt' not in body and b'<article>' not in body, f'{st} {h.get("Location")} {body[:120]}')
page = s2.req(NC + '/index.php/login/challenge/totp')[2].decode()
tok = re.search(r'data-requesttoken="([^"]+)"', page)
st, h, _ = s2.req(NC + '/index.php/login/challenge/totp', urllib.parse.urlencode({'challenge': totp(secret), 'requesttoken': tok.group(1) if tok else ''}).encode(), {'Origin': NC})
check('second factor accepted', st == 303 and 'challenge' not in h.get('Location', ''), f'{st} {h.get("Location")}')
st, t = s2.tree()
check('after the second factor the online view works', st == 200 and t.get('all') == 3, str(st))
php('$u = \\OCP\\Server::get(\\OCP\\IUserManager::class)->get($argv[1]); \\OC_App::loadApp("twofactor_totp"); \\OCP\\Server::get(\\OCA\\TwoFactorTOTP\\Service\\ITotp::class)->deleteSecret($u, true);', U)
occ('app:disable', 'twofactor_totp')

occ('user:delete', U, ok=True)
occ('config:system:delete', 'fs_mount_cache_duration')
print(f'{checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
