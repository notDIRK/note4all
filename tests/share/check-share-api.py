#!/usr/bin/env python3
"""HTTP checks of the owner's API of "share by link" (0.3 stage 2, …/apps/note4all/online/api/shares) against a test
container prepared by check-share.sh (environment: NC, CONTAINER, NOTES, HELPER, GROUP, GW, USER_1/PASS_1,
USER_2/PASS_2). The API is what the online view's share dialog and its overview "Shared" use:
- list (GET, also when sharing is off: `allowed`), preview of what a link would show (GET), create, change (expiry,
  password, display name, active), new link, copy the link, revoke (POST, Nextcloud CSRF token + X-Note4ALL,
  same origin only);
- only the owner: another user's link id answers 404 like an unknown one; never a token in a list, never a Joplin
  item the owner cannot share (encrypted, trash, conflict, hidden, missing);
- 403 when sharing is off or the user is not in an allowed group (list and revoke still work: less exposure only);
- expiry over the maximum (90 days, or less set by the admin) refused by the server, nothing changed;
- life cycle: deactivate -> link 404 at once, activate -> 200; new link -> old token 404, new 200, counter kept;
  revoke -> 404; the table holds no plaintext token; after a change of the instance secret copying asks for a new link.
Exit code 0 = all pass."""
import http.cookiejar, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

NC, C, NOTES, HELPER, GROUP, GW = (os.environ[k] for k in ('NC', 'CONTAINER', 'NOTES', 'HELPER', 'GROUP', 'GW'))
U1, U2 = os.environ['USER_1'], os.environ['USER_2']
PW = {U1: os.environ['PASS_1'], U2: os.environ['PASS_2']}
API = NC + '/index.php/apps/note4all/online/api/shares'
GARTEN, HOCH, ANDERE = 'a' * 31 + '1', 'b' * 31 + '1', 'c' * 31 + '1'
AUSSAAT, TOMATEN, HOCHBEET, BODEN = 'd' * 31 + '1', 'e' * 31 + '1', 'f' * 31 + '1', '0' * 31 + '1'
ENC, TRASH, CONFLICT, HIDDEN, TAG = '1' * 31 + '2', '2' * 31 + '2', '3' * 31 + '2', '4' * 31 + '2', '5' * 31 + '2'
fails = checks = 0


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


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class S:
    """A browser-like session (own cookies); logged in as `user` if given."""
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

    def token(self):
        return json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']

    def get(self, path='', header=True, site='same-origin', host=None, **params):
        hd = {'Sec-Fetch-Site': site}
        if header: hd['X-Note4ALL'] = '1'
        if host: hd['Host'] = host
        st, h, body = self.req(API + path + (('?' + urllib.parse.urlencode(params)) if params else ''), headers=hd)
        return st, (json.loads(body) if st == 200 else body)

    def post(self, sub='', body=None, token=True, header=True, site='same-origin', method='POST'):
        hd = {'Content-Type': 'application/json', 'Origin': NC, 'Sec-Fetch-Site': site}
        if header: hd['X-Note4ALL'] = '1'
        if token: hd['requesttoken'] = self.token()
        st, h, b = self.req(API + sub, data=json.dumps(body or {}).encode(), headers=hd, method=method)
        try:
            return st, json.loads(b)
        except ValueError:
            return st, b


def public(url):
    """The link without any login: status and page (valid link with password: 401 with the password form)."""
    st, _, body = S().req(url)
    occ('security:bruteforce:reset', GW)
    return st, body


def settle(cond, tries=40):
    """Nextcloud keeps app config in APCu for a few seconds (occ runs in another process): wait until cond() holds."""
    for _ in range(tries):
        if cond():
            return True
        time.sleep(0.5)
    return False


def shares(s):
    st, r = s.get()
    return {x['id']: x for x in r['shares']} if st == 200 else {}


u1, u2, anon = S(U1), S(U2), S()
occ('security:bruteforce:reset', GW)

# ---- access: login, own header, same origin, Nextcloud CSRF token ----
st, _ = anon.get()
check('list without login: 401', st == 401, str(st))
st, _ = u1.get(header=False)
check('list without X-Note4ALL: 412', st == 412, str(st))
st, _ = u1.get(site='cross-site')
check('list from another site: 403', st == 403, str(st))
st, _ = u1.get(site='same-site')
check('list from a sibling site: 403', st == 403, str(st))
st, r = u1.get()
check('list: 200', st == 200, str(r)[:300])
check('list: sharing allowed for a member of the group', st == 200 and r['allowed'] is True, str(r)[:300])
check('list: admin settings for the dialog', st == 200 and r['settings'] == {'defaultDays': 14, 'maxDays': 90, 'passwordRequired': False,
      'folders': True, 'tags': True}, str(r.get('settings') if st == 200 else r))
check('list: no links yet', st == 200 and r['shares'] == [], str(r)[:300])
body = {'kind': 'folder', 'item': GARTEN, 'sub': True, 'days': 14, 'password': 'Garten' + 'zaun-7', 'showName': True}
st, _ = u1.post(body=body, token=False)
check('create without CSRF token: refused (412)', st == 412, str(st))
st, _ = u1.post(body=body, header=False)
check('create without X-Note4ALL: refused (412)', st == 412, str(st))
st, _ = u1.post(body=body, site='cross-site')
check('create from another site: 403', st == 403, str(st))
st, _ = anon.post(body=body)
check('create without login: refused', st in (401, 412), str(st))
check('nothing created by the refused requests', helper(op='count')['ok'] == 0)

# ---- preview: what a link would show ----
st, p = u1.get('/preview', kind='folder', item=GARTEN, sub='1')
check('preview notebook + sub: 4 notes, 1 encrypted left out', st == 200 and p.get('notes') == 4 and p.get('encrypted') == 1, str(p))
check('preview notebook: sub-notebooks counted', st == 200 and p.get('subFolders') == 1, str(p))
st, p = u1.get('/preview', kind='folder', item=GARTEN, sub='0')
check('preview notebook without sub: 3 notes', st == 200 and p.get('notes') == 3, str(p))
st, p = u1.get('/preview', kind='tag', item=TAG)
check('preview tag: 2 notes (all notebooks)', st == 200 and p.get('notes') == 2, str(p))
st, p = u1.get('/preview', kind='note', item=ENC)
check('preview encrypted note: not shareable', st == 200 and p.get('shareable') is False, str(p))
st, _ = u1.get('/preview', kind='folder', item='../x')
check('preview bad id: 400', st == 400, str(st))

# ---- create ----
st, r = u1.post(body=body)
check('create notebook link: 200', st == 200, str(r)[:300])
gid, gurl = (r['share']['id'], r['url']) if st == 200 else (0, '')
check('create: the link URL with a 43-character token', re.fullmatch(re.escape(NC) + r'/index\.php/apps/note4all/s/[A-Za-z0-9]{43}', gurl) is not None, gurl[:60])
gtok = gurl.rsplit('/', 1)[-1]
st, page = public(gurl)
check('created link: password page for the recipient (401)', st == 401 and 'type="password"' in page, f'{st} {page[:200]}')
st, r = u1.get()
g = {x['id']: x for x in r['shares']}.get(gid, {})
check('list: the new link with object title and kind', g.get('title') == 'Garten' and g.get('kind') == 'folder' and g.get('withSub') is True, str(g))
check('list: password set, active, display name shown, 0 views', g.get('password') is True and g.get('active') is True
      and g.get('showName') is True and g.get('hits') == 0, str(g))
check('list: location data not shared unless chosen (0.5, D-c81)', g.get('geo') is False, str(g))
check('list: number of notes the link shows', g.get('count') == 4 and g.get('available') is True, str(g))
check('list: expiry 14 days from now', abs(g.get('expires', 0) - time.time() - 14 * 86400) < 120, str(g.get('expires')))
check('list: no token, no hash, no password hash', gtok not in json.dumps(r) and 'token' not in json.dumps(r).lower()
      and 'hash' not in json.dumps(r).lower(), json.dumps(r)[:300])
for name, item, kind in (('encrypted note', ENC, 'note'), ('note in the trash', TRASH, 'note'), ('conflict', CONFLICT, 'note'),
                         ('unknown note', '9' * 32, 'note'), ('notebook as note', GARTEN, 'note'), ('note as tag', AUSSAAT, 'tag')):
    st, r = u1.post(body={'kind': kind, 'item': item, 'days': 3})
    check(f'create: {name} refused (400 item)', st == 400 and r.get('error') == 'item', f'{st} {r}')
for name, b in (('bad kind', {'kind': 'file', 'item': AUSSAAT, 'days': 3}), ('bad id', {'kind': 'note', 'item': '../' + AUSSAAT, 'days': 3}),
                ('days as text', {'kind': 'note', 'item': AUSSAAT, 'days': '3'}), ('no days', {'kind': 'note', 'item': AUSSAAT}),
                ('password not text', {'kind': 'note', 'item': AUSSAAT, 'days': 3, 'password': 5}),
                ('password over 1024 characters', {'kind': 'note', 'item': AUSSAAT, 'days': 3, 'password': 'x' * 1025})):
    st, r = u1.post(body=b)
    check(f'create: {name} refused (400)', st == 400, f'{st} {r}')
for days in (0, -1, 91, 365, 100000):
    st, r = u1.post(body={'kind': 'note', 'item': AUSSAAT, 'days': days})
    check(f'create: {days} days refused (400 days)', st == 400 and r.get('error') == 'days', f'{st} {r}')
st, r = u1.post(body={'kind': 'note', 'item': AUSSAAT, 'days': 90, 'showName': False})
check('create: 90 days accepted', st == 200 and abs(r['share']['expires'] - time.time() - 90 * 86400) < 120, f'{st} {str(r)[:200]}')
aid, aurl = (r['share']['id'], r['url']) if st == 200 else (0, '')
check('created note link without password opens the note', public(aurl)[0] == 200 and 'Aussaatkalender' in public(aurl)[1])
check('display name off: not on the page', 'Anna Beispiel' not in public(aurl)[1])
st, r = u1.post(body={'kind': 'note', 'item': AUSSAAT, 'days': 3, 'geo': 1})
check('create: geo not a boolean refused (400)', st == 400, f'{st} {r}')
st, r = u1.post(body={'kind': 'note', 'item': AUSSAAT, 'days': 3, 'geo': True})
check('create with "share location data": stored', st == 200 and r['share']['geo'] is True and shares(u1)[r['share']['id']]['geo'] is True, f'{st} {str(r)[:200]}')
if st == 200:
    u1.post(f"/{r['share']['id']}/revoke")
st, r = u1.post(body={'kind': 'tag', 'item': TAG, 'days': 2})
tid = r['share']['id'] if st == 200 else 0
check('create tag link: 200, title and count', st == 200 and shares(u1).get(tid, {}).get('title') == 'familie' and shares(u1)[tid]['count'] == 2, f'{st} {str(r)[:200]}')
st, r = u1.post(body={'kind': 'note', 'item': TOMATEN, 'days': 5})
nid = r['share']['id'] if st == 200 else 0
check('note link: notebook of the note listed', shares(u1).get(nid, {}).get('folder') == 'Garten', str(shares(u1).get(nid)))
# hidden by the owner (F4): not shareable
occ('user:setting', U1, 'note4all', 'online_hidden_notes', json.dumps([HIDDEN]))
st, r = u1.post(body={'kind': 'note', 'item': HIDDEN, 'days': 3})
check('create: note hidden by the owner refused (400 item)', st == 400 and r.get('error') == 'item', f'{st} {r}')
st, p = u1.get('/preview', kind='folder', item=GARTEN, sub='1')
check('preview: hidden notes counted apart', st == 200 and p.get('hidden') == 1 and p.get('notes') == 3, str(p))
occ('user:setting', '--delete', U1, 'note4all', 'online_hidden_notes')
# maximum set lower by the admin
occ('config:app:set', 'note4all', 'share_max_days', '--value=30')
check('admin maximum 30 days: shown to the dialog', settle(lambda: u1.get()[1]['settings']['maxDays'] == 30))
st, r = u1.post(body={'kind': 'note', 'item': HOCHBEET, 'days': 31})
check('create: 31 days over the admin maximum 30 refused', st == 400 and r.get('error') == 'days', f'{st} {r}')
st, r = u1.post(f'/{aid}', body={'days': 31})
check('change: 31 days over the admin maximum 30 refused', st == 400 and r.get('error') == 'days', f'{st} {r}')
occ('config:app:delete', 'note4all', 'share_max_days')
settle(lambda: u1.get()[1]['settings']['maxDays'] == 90)
# password required by the admin
occ('config:app:set', 'note4all', 'share_password_required', '--value=yes')
check('password required: shown to the dialog', settle(lambda: u1.get()[1]['settings']['passwordRequired'] is True))
st, r = u1.post(body={'kind': 'note', 'item': HOCHBEET, 'days': 3})
check('create without password while required: 400 password', st == 400 and r.get('error') == 'password', f'{st} {r}')
st, r = u1.post(f'/{gid}', body={'password': ''})
check('removing the password while required: 400 password', st == 400 and r.get('error') == 'password', f'{st} {r}')
occ('config:app:set', 'note4all', 'share_password_required', '--value=no')
settle(lambda: u1.get()[1]['settings']['passwordRequired'] is False)

# ---- change ----
before = shares(u1)[aid]
for b in ({'days': 91}, {'days': 0}, {'days': '5'}, {'active': 'no'}, {'showName': 1}, {'password': 7}, {}, {'geo': 'yes'}, {'geo': None}):
    st, r = u1.post(f'/{aid}', body=b)
    check(f'change {b}: 400', st == 400, f'{st} {r}')
check('refused changes changed nothing', shares(u1)[aid] == before, f'{before} {shares(u1)[aid]}')
st, r = u1.post(f'/{aid}', body={'geo': True})
check('change: share location data on', st == 200 and r['share']['geo'] is True and shares(u1)[aid]['geo'] is True, f'{st} {str(r)[:200]}')
check('change: location data does not move the expiry', shares(u1)[aid]['expires'] == before['expires'], f"{before['expires']} {shares(u1)[aid]['expires']}")
st, r = u1.post(f'/{aid}', body={'geo': False})
check('change: share location data off again', st == 200 and r['share']['geo'] is False, f'{st} {str(r)[:200]}')
st, r = u1.post(f'/{aid}', body={'days': 1})
check('change expiry to 1 day', st == 200 and abs(r['share']['expires'] - time.time() - 86400) < 120, f'{st} {str(r)[:200]}')
st, r = u1.post(f'/{aid}', body={'days': 90, 'showName': True})
check('extend to 90 days at any time, display name on', st == 200 and abs(r['share']['expires'] - time.time() - 90 * 86400) < 120
      and r['share']['showName'] is True, f'{st} {str(r)[:200]}')
check('display name on: shown on the page', 'Anna Beispiel 1' in public(aurl)[1])
st, r = u1.post(f'/{aid}', body={'active': False})
check('deactivate: 200, inactive', st == 200 and r['share']['active'] is False, f'{st} {r}')
check('deactivated link: 404 at once', public(aurl)[0] == 404)
st, r = u1.post(f'/{aid}', body={'active': True})
check('activate again: link 200', st == 200 and r['share']['active'] is True and public(aurl)[0] == 200, f'{st} {r}')
st, r = u1.post(f'/{aid}', body={'password': 'Neu-' + 'Passwort-1'})
check('set a password: page asks for it', st == 200 and r['share']['password'] is True and 'type="password"' in public(aurl)[1], f'{st} {r}')
st, r = u1.post(f'/{aid}', body={'password': ''})
check('remove the password (not required): page open again', st == 200 and r['share']['password'] is False and 'Aussaatkalender' in public(aurl)[1], f'{st} {r}')

# ---- copy, new link ----
st, r = u1.post(f'/{gid}/copy')
check('copy: the same link again', st == 200 and r.get('url') == gurl, f'{st} {str(r)[:80]}')
hits = shares(u1)[aid]['hits']
check('views counted (no IP)', hits >= 5, str(hits))
st, r = u1.post(f'/{aid}/renew')
newurl = r.get('url', '') if st == 200 else ''
check('new link: 200, other token', st == 200 and newurl != aurl and re.search(r'/s/[A-Za-z0-9]{43}$', newurl) is not None, f'{st} {str(r)[:80]}')
check('new link: old token 404', public(aurl)[0] == 404)
check('new link: new token 200', public(newurl)[0] == 200)
after = shares(u1)[aid]
check('new link: counter, expiry, settings kept', after['hits'] >= hits and after['expires'] == r['share']['expires']
      and after['showName'] is True, f'{hits} {after}')
st, r = u1.post(f'/{aid}/copy')
check('copy after a new link: the new link', st == 200 and r.get('url') == newurl)
dump = json.dumps(helper(op='dump')['ok'])
check('table holds no plaintext token (new, old, others)', all(t not in dump for t in (newurl.rsplit('/', 1)[-1], aurl.rsplit('/', 1)[-1], gtok)))
helper(op='otherSecret', id=gid)
st, r = u1.post(f'/{gid}/copy')
check('instance secret changed: copy asks for a new link (409)', st == 409 and r.get('error') == 'renew', f'{st} {r}')
check('instance secret changed: link itself still valid (password page)', public(gurl)[0] == 401)

# ---- only the owner ----
for what, sub, b in (('change', f'/{gid}', {'days': 3}), ('deactivate', f'/{gid}', {'active': False}), ('copy', f'/{gid}/copy', None),
                     ('new link', f'/{gid}/renew', None), ('revoke', f'/{gid}/revoke', None)):
    st, r = u2.post(sub, body=b)
    check(f"another user's link: {what} 404", st == 404, f'{st} {r}')
for what, sub in (('change', '/999999'), ('copy', '/999999/copy'), ('revoke', '/999999/revoke'), ('new link', '/999999/renew')):
    st, r = u1.post(sub, body={'days': 3})
    check(f'unknown link id: {what} 404', st == 404, f'{st} {r}')
check("another user's list: none of user 1's links", u2.get()[1]['shares'] == [])
check("the owner's link untouched by the other user", public(gurl)[0] == 401 and shares(u1)[gid]['active'] is True)
st, _ = u2.get('/preview', kind='folder', item=GARTEN, sub='1')
check("preview of another user's notebook: not shareable (not in the user's notes)", st == 200 and u2.get('/preview', kind='folder', item=GARTEN)[1].get('shareable') is False)
st, r = u2.post(body={'kind': 'folder', 'item': GARTEN, 'days': 3})
check("create a link to another user's notebook: 400 item", st == 400 and r.get('error') == 'item', f'{st} {r}')

# ---- methods, routes ----
for m in ('GET', 'PUT', 'DELETE', 'PATCH'):
    st, _, _ = u1.req(API + f'/{gid}/copy', method=m, headers={'X-Note4ALL': '1', 'requesttoken': u1.token()})
    check(f'{m} on copy: refused (404/405)', st in (404, 405), str(st))
st, _ = u1.post(f'/{gid}/copy', site='cross-site')
check('copy from another site: 403', st == 403, str(st))
st, _ = u1.post(f'/{gid}/copy', token=False)
check('copy without CSRF token: 412', st == 412, str(st))
occ('config:app:set', 'note4all', 'test_insecure', '--value=yes')
occ('config:app:set', 'note4all', 'notes_origin', '--value=' + NOTES)
host = NOTES.split('//', 1)[1]
check('API on the notes address: 404', settle(lambda: u1.get(host=host)[0] == 404))
occ('config:app:delete', 'note4all', 'notes_origin')
occ('config:app:delete', 'note4all', 'test_insecure')

# ---- 403: sharing off, not in an allowed group, kind not allowed ----
occ('config:app:set', 'note4all', 'share_enabled', '--value=no')
check('sharing off: list says not allowed', settle(lambda: u1.get()[1].get('allowed') is False))
check('sharing off: list still shows the own links', len(u1.get()[1]['shares']) >= 3)
for what, sub, b in (('create', '', {'kind': 'note', 'item': HOCHBEET, 'days': 3}), ('change', f'/{gid}', {'days': 3}),
                     ('activate', f'/{gid}', {'active': True}), ('copy', f'/{gid}/copy', None), ('new link', f'/{gid}/renew', None)):
    st, r = u1.post(sub, body=b)
    check(f'sharing off: {what} 403', st == 403, f'{st} {r}')
st, r = u1.post(f'/{tid}/revoke')
check('sharing off: revoking still possible', st == 200, f'{st} {r}')
occ('config:app:set', 'note4all', 'share_enabled', '--value=yes')
settle(lambda: u1.get()[1].get('allowed') is True)
occ('group:removeuser', GROUP, U2)
check('not in an allowed group: list says not allowed', settle(lambda: u2.get()[1].get('allowed') is False))
st, r = u2.post(body={'kind': 'note', 'item': AUSSAAT, 'days': 3})
check('not in an allowed group: create 403', st == 403, f'{st} {r}')
occ('group:adduser', GROUP, U2)
occ('config:app:set', 'note4all', 'share_folders', '--value=no')
occ('config:app:set', 'note4all', 'share_tags', '--value=no')
check('notebooks/tags not allowed: shown to the dialog', settle(lambda: u1.get()[1]['settings']['folders'] is False and u1.get()[1]['settings']['tags'] is False))
st, r = u1.post(body={'kind': 'folder', 'item': HOCH, 'days': 3})
check('notebooks not allowed: create 403', st == 403, f'{st} {r}')
st, r = u1.post(body={'kind': 'tag', 'item': TAG, 'days': 3})
check('tags not allowed: create 403', st == 403, f'{st} {r}')
occ('config:app:delete', 'note4all', 'share_folders')
occ('config:app:delete', 'note4all', 'share_tags')
settle(lambda: u1.get()[1]['settings']['folders'] is True)

# ---- revoke ----
st, r = u1.post(f'/{aid}/revoke')
check('revoke: 200', st == 200, f'{st} {r}')
check('revoked link: 404 at once', public(newurl)[0] == 404)
check('revoked link: gone from the list', aid not in shares(u1))
st, _ = u1.post(f'/{aid}/revoke')
check('revoke again: 404', st == 404, str(st))
for i in list(shares(u1)):
    u1.post(f'/{i}/revoke')
check('all links revoked', helper(op='count')['ok'] == 0)

print(f'share API checks: {checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
