#!/usr/bin/env python3
"""HTTP checks of the stricter rules of "share by link" (0.3) against a test container prepared by check-share.sh
(environment: NC, CONTAINER, HELPER, GROUP, GW, USER_1/PASS_1):
- wrong passwords sent at the same time are all counted: 25 parallel wrong passwords lock the link (then the right
  password is refused too). They are sent from inside the container (address 127.0.0.1), so Nextcloud's rate limit
  and brute-force throttle of the test's own address stay untouched;
- a note changed in the sync folder after the index was made (moved, trash, conflict, encrypted, other id) is the
  same 404 on its page;
- every answer (401, 403, 303, 404) has X-Robots-Tag noindex, nofollow, noarchive;
- no token in nextcloud.log after wrong passwords and a lock (Nextcloud adds the request's URL to every entry);
- a password post to a link that shows nothing (its item is gone) answers the same 404 as an unknown token;
- stricter admin settings apply at once to existing links: password required -> a link without password is the same
  404 until its owner sets one; a smaller maximum expiry -> a link ends at its last change + the new maximum, and the
  owner can extend it again; the owner's list (online/api/shares) tells the reason.
Exit code 0 = all pass."""
import http.cookiejar, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

NC, C, HELPER, GW = (os.environ[k] for k in ('NC', 'CONTAINER', 'HELPER', 'GW'))
U1 = os.environ['USER_1']
PW = {U1: os.environ['PASS_1']}
API = NC + '/index.php/apps/note4all/online/api/shares'
AUSSAAT, TOMATEN = 'd' * 31 + '1', 'e' * 31 + '1'
FORM = {'Content-Type': 'application/x-www-form-urlencoded', 'Origin': NC}
fails = checks = 0
tokens = []


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'))
    if not ok:
        fails += 1


def occ(*args):
    return subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', 'occ', *args], capture_output=True, text=True).stdout


def helper(**a):
    out = subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', HELPER, json.dumps(a)], capture_output=True, text=True)
    try:
        return json.loads(out.stdout.strip().splitlines()[-1])
    except Exception:
        raise SystemExit(f'helper failed: {a.get("op")}: {out.stdout[-500:]} {out.stderr[-500:]}')


def unthrottle():
    occ('security:bruteforce:reset', GW)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class B:
    """A browser (own cookie jar); logged in to Nextcloud as `user` if given."""
    def __init__(self, user=None):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())
        if user:
            page = self.req(NC + '/index.php/login')[2]
            tok = re.search(r'data-requesttoken="([^"]+)"', page).group(1)
            st, h, _ = self.req(NC + '/index.php/login', data=urllib.parse.urlencode({'user': user, 'password': PW[user], 'requesttoken': tok}).encode(),
                                headers={'Origin': NC})
            assert st == 303 and 'login' not in h.get('Location', ''), (user, st, h.get('Location'))

    def req(self, url, data=None, headers=None, method=None):
        r = urllib.request.Request(url, data=data, headers=headers or {}, method=method)
        try:
            with self.op.open(r, timeout=120) as resp:
                return resp.status, resp.headers, resp.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read().decode('utf-8', 'replace')

    def shares(self):
        st, _, body = self.req(API, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})
        return {x['id']: x for x in json.loads(body)['shares']} if st == 200 else {}


def url(token, sub=''):
    return NC + '/index.php/apps/note4all/s/' + token + sub


def get(token):
    r = B().req(url(token))
    unthrottle()
    return r


def post(token, password):
    r = B().req(url(token), data=urllib.parse.urlencode({'password': password}).encode(), headers=FORM)
    unthrottle()
    return r


def create(kind, item, **kw):
    r = helper(op='create', uid=U1, kind=kind, item=item, **kw)
    assert 'ok' in r, r
    tokens.append(r['ok']['token'])
    return r['ok']['id'], r['ok']['token']


def settle(cond, tries=40):
    """Nextcloud keeps app config in APCu for a few seconds (occ runs in another process): wait until cond() holds."""
    for _ in range(tries):
        if cond():
            return True
        time.sleep(0.5)
    return False


def same404(name, r):
    st, _, body = r
    check(f'{name}: identical 404', st == 404 and body == NOT_FOUND, f'{st} {body[:200]}')


unthrottle()
st, _, NOT_FOUND = get('A' * 43)
check('reference: unknown token 404', st == 404 and 'n4a-invalid' in NOT_FOUND, str(st))
owner = B(U1)

# ---- parallel wrong passwords: all counted, the link locks ----
rid, rtok = create('note', TOMATEN, days=3, password='Garten' + 'pass-1')
# First visit: builds the owner's index (while it is built, parallel requests get "being prepared", 503).
check('password link: asks for the password', settle(lambda: get(rtok)[0] == 401))
race = subprocess.run(['docker', 'exec', C, 'sh', '-c',
                       'seq 25 | xargs -P 25 -I{} curl -s -o /dev/null -w "%{http_code}\\n" --max-time 120 '
                       '--data "password=falsch-{}" "http://localhost/index.php/apps/note4all/s/$0"', rtok],
                      capture_output=True, text=True).stdout.split()
occ('security:bruteforce:reset', '127.0.0.1')
unthrottle()
check('25 parallel wrong passwords: all answered (401 wrong, 429 locked)', len(race) == 25 and set(race) <= {'401', '429'}, str(sorted(race)))
row = next(r for r in helper(op='dump')['ok'] if int(r['id']) == rid)
check('25 parallel wrong passwords: the link is locked', int(row['locked_until']) > time.time(), f'fail_count={row["fail_count"]} locked_until={row["locked_until"]}')
st, h, body = post(rtok, 'Garten' + 'pass-1')
check('after 25 parallel wrong passwords: even the right one is refused', st == 429 and 'n4a-locked' in body and 'n4a_share' not in str(h.get_all('Set-Cookie')),
      f'{st} {body[:200]}')

# ---- every answer of the public page says noindex, nofollow, noarchive (also 401, 403, 303, 404) ----
# As the app makes them (helper op "public"): Nextcloud's .htaccess replaces the header by its own "noindex, nofollow"
# on Apache, other web servers may not.
ROBOTS = 'noindex, nofollow, noarchive'
xid, xtok = create('folder', 'a' * 31 + '1', days=3, password='Garten' + 'pass-2')
for name, a, want in (
        ('password page', {'action': 'show'}, 401),
        ('attachment without the password cookie', {'action': 'resource', 'ref': '0' * 16}, 401),
        ('password post from another site', {'action': 'unlock', 'server': {'HTTP_ORIGIN': 'https://evil.example', 'REQUEST_METHOD': 'POST'}}, 403),
        ('wrong password', {'action': 'unlock', 'server': {'REQUEST_METHOD': 'POST'}, 'post': {'password': 'falsch'}}, 401),
        ('right password (redirect)', {'action': 'unlock', 'server': {'REQUEST_METHOD': 'POST'}, 'post': {'password': 'Garten' + 'pass-2'}}, 303),
        ('unknown link', {'action': 'show', 'token': 'C' * 43}, 404)):
    r = helper(op='public', **{'token': xtok, **a}).get('ok', {})
    check(f'X-Robots-Tag on the {name} ({want})', r.get('status') == want and r.get('robots') == ROBOTS, str(r))
st, h, _ = B().req(url(xtok, '/r/' + '0' * 16))
unthrottle()
check('over HTTP: the 401 of an attachment says noindex', st == 401 and 'noindex' in (h.get('X-Robots-Tag') or ''), f'{st} {h.get("X-Robots-Tag")}')

# ---- a note changed in the sync folder after the index was made: checked again when shown ----
# The file is changed on disk without a files scan: Nextcloud's etag stays, so the index still has the old state
# (as between a sync and the next index update); the page reads the file itself and must check it against the link.
import hashlib, hmac
DATA = occ('config:system:get', 'datadirectory').strip()
TFILE = f'{DATA}/{U1}/files/Joplin/{TOMATEN}.md'
ORIG = subprocess.run(['docker', 'exec', C, 'cat', TFILE], capture_output=True, text=True).stdout
def put(text):
    subprocess.run(['docker', 'exec', '-i', '-u', 'www-data', C, 'sh', '-c', 'cat > "$0"', TFILE], input=text, text=True, check=True)
def ref(token, item):
    return hmac.new(hashlib.sha256(token.encode()).hexdigest().encode(), item.encode(), 'sha256').hexdigest()[:16]
fid, ftok = create('folder', 'a' * 31 + '1', sub=True, days=3)
nlid, nltok = create('note', TOMATEN, days=3)
st, _, body = get(ftok + '/n/' + ref(ftok, TOMATEN))
check('changed note: before, its page shows it', st == 200 and '<h2>Tomatensorten' in body, str(st))
for name, new in (('moved to a notebook not shared', ORIG.replace('parent_id: ' + 'a' * 31 + '1', 'parent_id: ' + 'c' * 31 + '1')),
                  ('moved to the trash', ORIG.replace('deleted_time: 0', 'deleted_time: 1797462744549')),
                  ('a conflict now', ORIG.replace('is_conflict: 0', 'is_conflict: 1')),
                  ('encrypted now', ORIG.replace('encryption_applied: 0', 'encryption_applied: 1')),
                  ('another id in the file', ORIG.replace('id: ' + TOMATEN, 'id: ' + '9' * 32))):
    assert new != ORIG, name
    put(new)
    same404(f'changed note ({name}), notebook link', get(ftok + '/n/' + ref(ftok, TOMATEN)))
    same404(f'changed note ({name}), note link', get(nltok))
put(ORIG)
st, _, body = get(ftok + '/n/' + ref(ftok, TOMATEN))
check('changed note: restored, its page shows it again', st == 200 and '<h2>Tomatensorten' in body, str(st))

# ---- a password post to a link that shows nothing: the same 404 as GET ----
gid, gtok = create('note', '9' * 32, days=3)
same404('GET of a link whose note is gone', get(gtok))
same404('POST to a link whose note is gone (no password)', post(gtok, 'x'))
pgid, pgtok = create('note', '9' * 32, days=3, password='Garten' + 'pass-1')
same404('POST to a link whose note is gone (password)', post(pgtok, 'falsch'))
same404('POST with the right password to a link whose note is gone', post(pgtok, 'Garten' + 'pass-1'))

# ---- password required later by the admin ----
nid, ntok = create('note', AUSSAAT, days=3)
check('link without password: 200 before', get(ntok)[0] == 200)
occ('config:app:set', 'note4all', 'share_password_required', '--value=yes')
check('password required: the link without password settles to 404', settle(lambda: get(ntok)[0] == 404))
same404('password required, link without password (GET)', get(ntok))
same404('password required, link without password (POST)', post(ntok, 'x'))
check('password required: a link with password still asks for it', get(rtok)[0] in (401, 429))
s = owner.shares().get(nid, {})
check('owner list: reason "password required by the admin"', s.get('reason') == 'password', str(s))
check('owner list: the link with password has no reason', owner.shares().get(rid, {}).get('reason') == '', str(owner.shares().get(rid)))
check('owner sets a password', helper(op='password', uid=U1, id=nid, password='Neu-Pass-3')['ok'] is True)
st, _, body = get(ntok)
check('password set: the link works again (asks for the password)', st == 401 and 'n4a-password' in body, str(st))
check('owner list: reason gone after the password is set', owner.shares().get(nid, {}).get('reason') == '')
occ('config:app:set', 'note4all', 'share_password_required', '--value=no')
settle(lambda: owner.req(API, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})[2].find('"passwordRequired":false') > 0)

# ---- smaller maximum expiry later by the admin ----
oid, otok = create('note', AUSSAAT, days=60)
yid, ytok = create('note', TOMATEN, days=60)
helper(op='age', id=oid, days=40)   # created and last changed 40 days ago, still 20 days to go
helper(op='age', id=yid, days=10)   # created and last changed 10 days ago
check('aged link: 200 under the maximum of 90 days', get(otok)[0] == 200)
occ('config:app:set', 'note4all', 'share_max_days', '--value=30')
check('maximum 30 days: the link changed 40 days ago settles to 404', settle(lambda: get(otok)[0] == 404))
same404('maximum 30 days, link changed 40 days ago', get(otok))
st, _, body = get(ytok)
check('maximum 30 days: the link changed 10 days ago still works', st == 200, str(st))
s = owner.shares()
o, y = s.get(oid, {}), s.get(yid, {})
check('owner list: expired with reason "admin maximum"', o.get('expired') is True and o.get('reason') == 'max-days', str(o))
check('owner list: the other link ends at its change + 30 days', y.get('expired') is False and y.get('reason') == ''
      and abs(y.get('expires', 0) - (time.time() + 20 * 86400)) < 120, str(y))
check('owner extends within the maximum', helper(op='expiry', uid=U1, id=oid, days=30)['ok'] is True)
check('extended: the link works again', get(otok)[0] == 200)
o = owner.shares().get(oid, {})
check('owner list: extended link not expired, no reason', o.get('expired') is False and o.get('reason') == '', str(o))
occ('config:app:delete', 'note4all', 'share_max_days')

# ---- no token in nextcloud.log (wrong passwords and a lock happened above) ----
log = occ('config:system:get', 'logfile').strip() or occ('config:system:get', 'datadirectory').strip() + '/nextcloud.log'
present = subprocess.run(['docker', 'exec', C, 'test', '-r', log]).returncode == 0
check('nextcloud.log exists', present, log)
leaked = [t[:4] + '…' for t in tokens if subprocess.run(['docker', 'exec', C, 'grep', '-qF', t, log]).returncode == 0]
check('nextcloud.log holds none of the tokens', present and not leaked, str(leaked))

for i in list(owner.shares()):
    helper(op='revoke', uid=U1, id=i)
print(f'share strict checks: {checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
