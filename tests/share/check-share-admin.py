#!/usr/bin/env python3
"""Admin settings of "share by link" (0.3, entwurf §4) on Administration settings > Note4ALL, over HTTP. Run by
check-share.sh (environment: NC, CONTAINER, HELPER, GROUP, GW, USER_1, USER_2/PASS_2 (not an admin),
ADMIN_USER/ADMIN_PW (an admin account of check-share.sh)). Saving as admin, refused for a plain account (403) and
without Nextcloud's CSRF token, invalid values refused with 400 (config unchanged), the number of active links,
"Delete all links" (only with the confirmation; links 404 afterwards). Restores the settings check-share.sh set.
Exit code 0 = all pass."""
import base64, http.cookiejar, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

NC, C, HELPER, GROUP, GW = (os.environ[k] for k in ('NC', 'CONTAINER', 'HELPER', 'GROUP', 'GW'))
U1 = os.environ['USER_1']
ADMIN = (os.environ['ADMIN_USER'], os.environ['ADMIN_PW'])
PLAIN = (os.environ['USER_2'], os.environ['PASS_2'])
APP = NC + '/index.php/apps/note4all/'
PAGE = NC + '/index.php/settings/admin/note4all'
KEYS = ('share_enabled', 'share_groups', 'share_default_days', 'share_max_days', 'share_password_required',
        'share_folders', 'share_tags', 'share_max_per_user')
TOMATEN = 'e' * 31 + '1'
fails = checks = 0


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'))
    if not ok:
        fails += 1


def occ(*args):
    return subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', 'occ', *args], capture_output=True, text=True).stdout.strip()


def helper(**a):
    out = subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', HELPER, json.dumps(a)], capture_output=True, text=True)
    return json.loads(out.stdout.strip().splitlines()[-1])


def config():
    return {k: occ('config:app:get', 'note4all', k) for k in KEYS}


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class Account:
    """A logged-in account (Basic auth, own cookie jar) with Nextcloud's CSRF token. (Without the token, with a real
    browser session: check-share-admin.js.)"""
    def __init__(self, cred):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())
        self.auth = 'Basic ' + base64.b64encode(f'{cred[0]}:{cred[1]}'.encode()).decode()
        self.token = json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']

    def req(self, url, data=None):
        if data is not None:
            data = urllib.parse.urlencode(data + [('requesttoken', self.token)]).encode()
        r = urllib.request.Request(url, data=data, headers={'Authorization': self.auth})
        try:
            with self.op.open(r, timeout=120) as resp:
                return resp.status, resp.headers, resp.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read().decode('utf-8', 'replace')


GOOD = [('share_enabled', 'yes'), ('share_groups[]', GROUP), ('share_default_days', '7'), ('share_max_days', '30'),
        ('share_password_required', 'yes'), ('share_folders', 'yes'), ('share_max_per_user', '50')]
WANT = {'share_enabled': 'yes', 'share_groups': json.dumps([GROUP]), 'share_default_days': '7', 'share_max_days': '30',
        'share_password_required': 'yes', 'share_folders': 'yes', 'share_tags': 'no', 'share_max_per_user': '50'}
before = config()
adm, plain = Account(ADMIN), Account(PLAIN)
st, _, body = adm.req(PAGE)
check('admin opens the admin page', st == 200 and 'note4all-admin' in body, str(st))

# ---- the page ----
st, _, body = adm.req(PAGE)
check('admin: page has the share settings', st == 200 and all(f'name="{n}' in body for n in (
    'share_enabled', 'share_groups[]', 'share_default_days', 'share_max_days', 'share_password_required',
    'share_folders', 'share_tags', 'share_max_per_user')), str(st))
check('admin: allowed group is offered and selected', re.search(r'<option value="' + re.escape(GROUP) + r'"[^>]*selected', body) is not None)
check('admin: no inline script in the share section', '<script' not in body.split('id="n4a-share"', 1)[-1].split('</section>')[0])

# ---- saving ----
st, h, _ = adm.req(APP + 'settings/share', GOOD)
time.sleep(4)
got = config()
check('admin: save redirects with "saved"', st == 303 and 'n4a-share=saved' in (h.get('Location') or ''), f'{st} {h.get("Location")}')
check('admin: settings stored (unchecked boxes = no)', got == WANT, json.dumps(got))
st, _, _ = plain.req(APP + 'settings/share', [('share_enabled', 'no'), ('share_max_days', '90'), ('share_default_days', '14')])
time.sleep(1)
check('plain account: 403, nothing changed', st == 403 and config() == WANT, str(st))
for name, change in [('default above maximum', {'share_default_days': '31'}), ('maximum 91', {'share_max_days': '91'}),
                     ('maximum 0', {'share_max_days': '0'}), ('default 0', {'share_default_days': '0'}),
                     ('days not a number', {'share_max_days': '3x'}), ('unknown group', {'share_groups[]': 'no-such-group-n4a'}),
                     ('max per user 0', {'share_max_per_user': '0'}), ('max per user not a number', {'share_max_per_user': '-5'})]:
    data = [(k, change.get(k, v)) for k, v in GOOD]
    st, _, _ = adm.req(APP + 'settings/share', data)
    check(f'invalid ({name}): 400, nothing changed', st == 400 and config() == WANT, str(st))

# ---- number of active links, delete all ----
occ('config:app:set', 'note4all', 'share_password_required', '--value=no')
occ('config:app:set', 'note4all', 'share_tags', '--value=yes')
time.sleep(4)
toks = []
for _ in range(2):
    r = helper(op='create', uid=U1, kind='note', item=TOMATEN, days=1)
    toks.append(r['ok']['token'])
n = helper(op='count')['ok']
st, _, body = adm.req(PAGE)
m = re.search(r'id="n4a-share-count"[^>]*>\s*(\d+)', body)
check('page shows the number of active links', m is not None and int(m.group(1)) == n and n >= 2, f'{m and m.group(1)} / {n}')
st, _, _ = plain.req(APP + 'settings/share/delete', [('confirm', 'yes')])
check('plain account: delete all refused (403)', st == 403 and helper(op='count')['ok'] == n, str(st))
st, _, _ = adm.req(APP + 'settings/share/delete', [])
check('delete all without confirmation: 400, nothing deleted', st == 400 and helper(op='count')['ok'] == n, str(st))
st, h, _ = adm.req(APP + 'settings/share/delete', [('confirm', 'yes')])
check('delete all with confirmation: redirect "deleted"', st == 303 and 'n4a-share=deleted' in (h.get('Location') or ''), f'{st} {h.get("Location")}')
check('delete all: table empty', helper(op='count')['ok'] == 0)
pub = urllib.request.build_opener(NoRedirect())
for t in toks:
    try:
        code = pub.open(APP + 's/' + t, timeout=60).status
    except urllib.error.HTTPError as e:
        code = e.code
    occ('security:bruteforce:reset', GW)
    check('link after delete all: 404', code == 404, str(code))

# ---- restore what check-share.sh set ----
for k, v in before.items():
    if v == '':
        occ('config:app:delete', 'note4all', k)
    else:
        occ('config:app:set', 'note4all', k, '--value=' + v)
time.sleep(4)
print(f'share admin checks: {checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
