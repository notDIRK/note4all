#!/usr/bin/env python3
"""HTTP checks: "share by link" (0.3) follows Nextcloud's own sharing rules, in addition to the app's settings (the
stricter one wins), against a test container prepared by check-share.sh (environment: NC, CONTAINER, HELPER, GROUP,
GW, USER_1/PASS_1, USER_2/PASS_2):
- Nextcloud's "Allow users to share via link" off (core shareapi_allow_links = no), or sharing off altogether
  (shareapi_enabled = no): no new link (API 403 not-allowed, service "not-allowed"); every existing link, its
  attachments and its password post are the same 404 as an unknown link; on again: the links work again;
- Nextcloud enforces a password for links (shareapi_enforce_links_password): a link without one is the same 404
  until its owner sets one, the owner's list says why (reason "password"), a new link needs one; not for a member
  of a group Nextcloud excludes from the rule;
- Nextcloud enforces an expiry (shareapi_default_expire_date + shareapi_enforce_expire_date +
  shareapi_expire_after_n_days): the maximum is the smaller of the app's and Nextcloud's days, at once also for
  existing links (end = last change + maximum, reason "max-days");
- the sync folder lies in a folder shared with the user without the right to share it again (user 1 shares to user
  2, who uses it as sync folder; the shared folder itself, and a folder below a shared one): no new link (reason
  "reshare"), existing links the same 404, the owner's list says why; with the right to share: links work.
Every core option set here is set back to its earlier value (check-share.sh also does it on exit).
Exit code 0 = all pass."""
import http.cookiejar, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

NC, C, HELPER, GW = (os.environ[k] for k in ('NC', 'CONTAINER', 'HELPER', 'GW'))
U1, U2 = os.environ['USER_1'], os.environ['USER_2']
PW = {U1: os.environ['PASS_1'], U2: os.environ['PASS_2'], os.environ['ADMIN_USER']: os.environ['ADMIN_PW']}
ADMIN_PAGE = NC + '/index.php/settings/admin/note4all'
API = NC + '/index.php/apps/note4all/online/api/shares'
OCS = NC + '/ocs/v2.php/apps/files_sharing/api/v1/shares'
GARTEN, TOMATEN, IMG = 'a' * 31 + '1', 'e' * 31 + '1', '8' * 31 + '2'
CORE = ['shareapi_allow_links', 'shareapi_enabled', 'shareapi_enforce_links_password', 'shareapi_enforce_links_password_excluded_groups',
        'shareapi_default_expire_date', 'shareapi_enforce_expire_date', 'shareapi_expire_after_n_days']
fails = checks = 0


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'))
    if not ok:
        fails += 1


def occ(*args):
    return subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', 'occ', *args], capture_output=True, text=True)


def helper(**a):
    out = subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', HELPER, json.dumps(a)], capture_output=True, text=True)
    try:
        return json.loads(out.stdout.strip().splitlines()[-1])
    except Exception:
        raise SystemExit(f'helper failed: {a.get("op")}: {out.stdout[-500:]} {out.stderr[-500:]}')


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class S:
    """A browser-like session (own cookies); logged in as `user` if given."""
    def __init__(self, user=None):
        self.user = user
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

    def list(self):
        st, _, body = self.req(API, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})
        return json.loads(body) if st == 200 else {}

    def shares(self):
        return {x['id']: x for x in self.list().get('shares', [])}

    def create(self, **body):
        tok = json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']
        st, _, b = self.req(API, data=json.dumps(body).encode(), headers={'Content-Type': 'application/json', 'Origin': NC,
                            'Sec-Fetch-Site': 'same-origin', 'X-Note4ALL': '1', 'requesttoken': tok})
        try:
            return st, json.loads(b)
        except ValueError:
            return st, b

    def ocs(self, url, data=None, method=None):
        """Nextcloud's sharing API with basic auth (no session)."""
        import base64
        auth = base64.b64encode(f'{self.user}:{PW[self.user]}'.encode()).decode()
        r = urllib.request.Request(url + ('&' if '?' in url else '?') + 'format=json', data=urllib.parse.urlencode(data).encode() if data else None,
                                   headers={'OCS-APIRequest': 'true', 'Authorization': 'Basic ' + auth}, method=method)
        try:
            with urllib.request.urlopen(r, timeout=60) as resp:
                return resp.status, json.loads(resp.read())
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode('utf-8', 'replace')


def url(token, sub=''):
    return NC + '/index.php/apps/note4all/s/' + token + sub


def unthrottle():
    occ('security:bruteforce:reset', GW)


def get(token, sub=''):
    r = S().req(url(token, sub))
    unthrottle()
    return r


def post(token, password):
    r = S().req(url(token), data=urllib.parse.urlencode({'password': password}).encode(),
                headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': NC})
    unthrottle()
    return r


def settle(cond, tries=40):
    """Nextcloud keeps app config in APCu for a few seconds (occ runs in another process): wait until cond() holds."""
    for _ in range(tries):
        if cond():
            return True
        time.sleep(0.5)
    return False


def create(uid, kind, item, **kw):
    r = helper(op='create', uid=uid, kind=kind, item=item, **kw)
    assert 'ok' in r, r
    return r['ok']['id'], r['ok']['token']


def core(key, value):
    if value is None:
        occ('config:app:delete', 'core', key)
    else:
        occ('config:app:set', 'core', key, '--value=' + value)


def same404(name, r):
    st, _, body = r
    check(f'{name}: identical 404', st == 404 and body == NOT_FOUND, f'{st} {body[:200]}')


def ref(token, item):
    import hashlib, hmac
    return hmac.new(hashlib.sha256(token.encode()).hexdigest().encode(), item.encode(), 'sha256').hexdigest()[:16]


old = {k: (occ('config:app:get', 'core', k).stdout.strip() if occ('config:app:get', 'core', k).returncode == 0 else None) for k in CORE}
unthrottle()
st, _, NOT_FOUND = get('A' * 43)
check('reference: unknown token 404', st == 404 and 'n4a-invalid' in NOT_FOUND, str(st))
owner = S(U1)
admin = S(os.environ['ADMIN_USER'])
admin_page = lambda: admin.req(ADMIN_PAGE)[2]
check('admin page: no Nextcloud rule shown while there is none', 'n4a-share-core' not in admin_page())
try:
    # ---- Nextcloud's "allow links" off, sharing off ----
    gid, gtok = create(U1, 'folder', GARTEN, days=5)
    pid, ptok = create(U1, 'note', TOMATEN, days=5, password='Kernpass-7')
    st, _, body = get(gtok)
    check('before: notebook link 200', settle(lambda: get(gtok)[0] == 200))
    st, _, page = get(gtok, '/n/' + ref(gtok, 'd' * 31 + '1'))
    m = re.search(r'/s/' + gtok + r'/r/([0-9a-f]{16})', page)
    check('before: an attachment of the link', m is not None and get(gtok, '/r/' + m.group(1))[0] == 200)
    for key in ('shareapi_allow_links', 'shareapi_enabled'):
        core(key, 'no')
        check(f'{key} = no: the link settles to 404', settle(lambda: get(gtok)[0] == 404))
        same404(f'{key} = no: notebook link', get(gtok))
        if m:
            same404(f'{key} = no: its attachment', get(gtok, '/r/' + m.group(1)))
        same404(f'{key} = no: password post', post(ptok, 'Kernpass-7'))
        check(f'{key} = no: new link refused by the service', helper(op='create', uid=U1, kind='note', item=TOMATEN, days=3).get('error') == 'not-allowed')
        st, r = owner.create(kind='note', item=TOMATEN, days=3)
        check(f'{key} = no: new link refused by the API (403 not-allowed)', st == 403 and isinstance(r, dict) and r.get('error') == 'not-allowed', f'{st} {r}')
        check(f'{key} = no: the owner\'s list says not allowed', owner.list().get('allowed') is False)
        check(f'{key} = no: the admin page tells', 'id="n4a-share-core-links"' in admin_page())
        core(key, old[key])
        check(f'{key} back: the link works again', settle(lambda: get(gtok)[0] == 200))

    # ---- Nextcloud enforces a password ----
    core('shareapi_enforce_links_password', 'yes')
    check('core password enforced: link without password settles to 404', settle(lambda: get(gtok)[0] == 404))
    same404('core password enforced: link without password', get(gtok))
    check('core password enforced: link with password asks for it', get(ptok)[0] == 401)
    check('core password enforced: owner list reason "password"', owner.shares().get(gid, {}).get('reason') == 'password', str(owner.shares().get(gid)))
    check('core password enforced: the dialog is told', owner.list().get('settings', {}).get('passwordRequired') is True)
    check('core password enforced: the admin page tells', 'id="n4a-share-core-password"' in admin_page())
    check('core password enforced: the admin page keeps the app\'s own setting (off)', not re.search(r'id="n4a-share-password"[^>]*checked', admin_page()))
    check('core password enforced: new link without password refused', helper(op='create', uid=U1, kind='note', item=TOMATEN, days=3).get('error') == 'password')
    core('shareapi_enforce_links_password_excluded_groups', json.dumps([os.environ['GROUP']]))
    check('core password enforced, owner in an excluded group: the link works', settle(lambda: get(gtok)[0] == 200))
    core('shareapi_enforce_links_password_excluded_groups', old['shareapi_enforce_links_password_excluded_groups'])
    core('shareapi_enforce_links_password', old['shareapi_enforce_links_password'])
    check('core password back: the link works again', settle(lambda: get(gtok)[0] == 200))

    # ---- Nextcloud enforces an expiry ----
    aid, atok = create(U1, 'note', TOMATEN, days=20)
    helper(op='age', id=aid, days=10)   # last changed 10 days ago, own end in 10 days
    cid, ctok = create(U1, 'note', TOMATEN, days=20)   # changed now, own end in 20 days
    core('shareapi_expire_after_n_days', '7')
    core('shareapi_default_expire_date', 'yes')
    core('shareapi_enforce_expire_date', 'yes')
    check('core expiry 7 days: the link changed 10 days ago settles to 404', settle(lambda: get(atok)[0] == 404))
    same404('core expiry 7 days: link changed 10 days ago', get(atok))
    check('core expiry 7 days: a link changed now still works', get(gtok)[0] == 200)
    s = owner.shares()
    check('core expiry 7 days: owner list reason "max-days"', s.get(aid, {}).get('reason') == 'max-days' and s.get(aid, {}).get('expired') is True, str(s.get(aid)))
    check('core expiry 7 days: a link of 20 days changed now ends in 7 days', abs(s.get(cid, {}).get('expires', 0) - (time.time() + 7 * 86400)) < 300, str(s.get(cid)))
    check('core expiry 7 days: a link of 5 days keeps its end', abs(s.get(gid, {}).get('expires', 0) - (time.time() + 5 * 86400)) < 900, str(s.get(gid)))
    check('core expiry 7 days: the dialog is told', owner.list().get('settings', {}).get('maxDays') == 7)
    pg = admin_page()
    check('core expiry 7 days: the admin page tells', 'id="n4a-share-core-days"' in pg and '7' in pg[pg.find('n4a-share-core-days'):pg.find('n4a-share-core-days') + 200])
    check('core expiry 7 days: the admin page keeps the app\'s own maximum (90)', re.search(r'name="share_max_days"[^>]*value="90"', pg) is not None)
    check('core expiry 7 days: 8 days refused', helper(op='create', uid=U1, kind='note', item=TOMATEN, days=8).get('error') == 'days')
    r = helper(op='create', uid=U1, kind='note', item=TOMATEN, days=7)
    check('core expiry 7 days: 7 days allowed', 'ok' in r, str(r))
    core('shareapi_enforce_expire_date', old['shareapi_enforce_expire_date'])
    check('core expiry not enforced: the link changed 10 days ago works again', settle(lambda: get(atok)[0] == 200))
    for k in ('shareapi_default_expire_date', 'shareapi_expire_after_n_days'):
        core(k, old[k])

    # ---- sync folder in a folder shared without the right to share it again ----
    a, b = S(U1), S(U2)
    data = occ('config:system:get', 'datadirectory').stdout.strip()
    # user 1 also has a copy of the notes below a folder "Ablage" (case: sync folder below the shared folder)
    subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'sh', '-c', 'mkdir -p "$0/Ablage" && cp -r "$0/Joplin" "$0/Ablage/"', f'{data}/{U1}/files'], check=True)
    occ('files:scan', '--path', f'/{U1}/files/Ablage')
    for case, path, below in (('the shared folder itself', '/Joplin', ''), ('a folder below the shared folder', '/Ablage', '/Joplin')):
        for i in [x['id'] for x in helper(op='list', uid=U2)['ok']]:
            helper(op='revoke', uid=U2, id=i)
        # positive control first: shared with the right to share it again (read + share = 17)
        st, r = a.ocs(OCS, {'path': path, 'shareType': '0', 'shareWith': U2, 'permissions': '17'})
        ok = st == 200 and isinstance(r, dict)
        check(f'{case}: user 1 shares it to user 2 (read, re-share)', ok, f'{st} {str(r)[:300]}')
        if not ok:
            continue
        sid = r['ocs']['data']['id']
        st, r = b.ocs(OCS + '?shared_with_me=true')
        target = next((x['file_target'] for x in r['ocs']['data'] if str(x['id']) == str(sid)), None) if st == 200 else None
        check(f'{case}: user 2 has it', target is not None, str(r)[:300])
        if target is None:
            continue
        occ('user:setting', U2, 'note4all', 'online_folder', target.strip('/') + below)
        bid, btok = create(U2, 'folder', GARTEN, days=5)
        check(f'{case}, re-share allowed: user 2\'s link works', settle(lambda: get(btok)[0] == 200, 80), str(get(btok)[0]))
        check(f'{case}, re-share allowed: no reason', b.shares().get(bid, {}).get('reason') == '', str(b.shares().get(bid)))
        st, r = a.ocs(f'{OCS}/{sid}', {'permissions': '1'}, method='PUT')
        check(f'{case}: user 1 takes the right to share it again away (read only)', st == 200, f'{st} {str(r)[:200]}')
        check(f'{case}, no re-share: user 2\'s link settles to 404', settle(lambda: get(btok)[0] == 404))
        same404(f'{case}, no re-share: user 2\'s link', get(btok))
        same404(f'{case}, no re-share: password post', post(btok, 'x'))
        check(f'{case}, no re-share: owner list reason "reshare"', b.shares().get(bid, {}).get('reason') == 'reshare', str(b.shares().get(bid)))
        check(f'{case}, no re-share: the owner\'s list says why', b.list().get('blocked') == 'reshare', str(b.list().get('blocked')))
        check(f'{case}, no re-share: new link refused by the service', helper(op='create', uid=U2, kind='folder', item=GARTEN, days=3).get('error') == 'reshare')
        st, r = b.create(kind='folder', item=GARTEN, days=3)
        check(f'{case}, no re-share: new link refused by the API (403 reshare)', st == 403 and isinstance(r, dict) and r.get('error') == 'reshare', f'{st} {r}')
        a.ocs(f'{OCS}/{sid}', method='DELETE')
    occ('user:setting', '--delete', U2, 'note4all', 'online_folder')
    for i in [x['id'] for x in helper(op='list', uid=U2)['ok']]:
        helper(op='revoke', uid=U2, id=i)
finally:
    for k in CORE:
        core(k, old[k])
    occ('user:setting', '--delete', U2, 'note4all', 'online_folder')
for i in [x['id'] for x in helper(op='list', uid=U1)['ok']]:
    helper(op='revoke', uid=U1, id=i)
print(f'share core rules checks: {checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
