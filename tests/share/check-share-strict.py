#!/usr/bin/env python3
"""HTTP checks of the stricter rules of "share by link" (0.3) against a test container prepared by check-share.sh
(environment: NC, CONTAINER, HELPER, GROUP, GW, USER_1/PASS_1):
- wrong passwords sent at the same time are all counted: 25 parallel wrong passwords lock the link (then the right
  password is refused too). They are sent from inside the container (address 127.0.0.1), so Nextcloud's rate limit
  and brute-force throttle of the test's own address stay untouched;
- no token in nextcloud.log after wrong passwords and a lock (Nextcloud adds the request's URL to every entry);
- a password post to a link that shows nothing (its item is gone) answers the same 404 as an unknown token.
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

# ---- a password post to a link that shows nothing: the same 404 as GET ----
gid, gtok = create('note', '9' * 32, days=3)
same404('GET of a link whose note is gone', get(gtok))
same404('POST to a link whose note is gone (no password)', post(gtok, 'x'))
pgid, pgtok = create('note', '9' * 32, days=3, password='Garten' + 'pass-1')
same404('POST to a link whose note is gone (password)', post(pgtok, 'falsch'))
same404('POST with the right password to a link whose note is gone', post(pgtok, 'Garten' + 'pass-1'))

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
