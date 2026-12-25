#!/usr/bin/env python3
"""HTTP checks of "share by link" (0.3) against a test container prepared by check-share.sh (environment: NC,
CONTAINER, NOTES, HELPER, GROUP, GW, USER_1/PASS_1, USER_2). Links are made with the app's Shares service through
tests/share/helper.php (the owner's dialog comes in stage 2). Cases of .planning/TEILEN-0.3-ENTWURF.md §7 that the
backend and the public page cover: headers, one identical 404 for every invalid state, scope (notebook with and
without sub-notebooks, tag, note), no Joplin ids and no unshared titles, attachments only of shared notes, password
with a cookie bound to the link, lock after wrong passwords, Nextcloud's brute force throttle, methods, the notes
address, copying, no plaintext token in the table, user deleted. Exit code 0 = all pass."""
import base64, http.cookiejar, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

NC, C, NOTES, HELPER, GROUP, GW = (os.environ[k] for k in ('NC', 'CONTAINER', 'NOTES', 'HELPER', 'GROUP', 'GW'))
U1, U2 = os.environ['USER_1'], os.environ['USER_2']
APP = NC + '/index.php/apps/note4all/'
fails = checks = 0
GARTEN, HOCH, ANDERE = 'a' * 31 + '1', 'b' * 31 + '1', 'c' * 31 + '1'
AUSSAAT, TOMATEN, HOCHBEET, BODEN = 'd' * 31 + '1', 'e' * 31 + '1', 'f' * 31 + '1', '0' * 31 + '1'
ENC, TRASH, CONFLICT, HIDDEN, TAG = '1' * 31 + '2', '2' * 31 + '2', '3' * 31 + '2', '4' * 31 + '2', '5' * 31 + '2'
TITLES = {'Aussaatkalender', 'Tomatensorten', 'Hochbeet bauen', 'Bodenproben geheim', 'Im Papierkorb', 'Konfliktfassung', 'Später ausgeblendet'}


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
    """A browser without Nextcloud login (own cookie jar)."""
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())

    def req(self, url, data=None, headers=None, method=None):
        r = urllib.request.Request(url, data=data, headers=headers or {}, method=method)
        try:
            with self.op.open(r, timeout=120) as resp:
                return resp.status, resp.headers, resp.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read().decode('utf-8', 'replace')


def url(token, sub='', base=NC):
    return base + '/index.php/apps/note4all/s/' + token + sub


def get(token, sub='', b=None, headers=None, base=NC):
    return (b or B()).req(url(token, sub, base), headers=headers)


def create(kind, item, **kw):
    r = helper(op='create', uid=U1, kind=kind, item=item, **kw)
    assert 'ok' in r, r
    return r['ok']['id'], r['ok']['token']


def settle(token, want, sub=''):
    """Nextcloud keeps app config in APCu for a few seconds (occ runs in another process): wait for the status."""
    for _ in range(40):
        st = get(token, sub)[0]
        unthrottle()
        if st == want:
            return True
        time.sleep(0.5)
    return False


def refs(body, token, kind):
    return re.findall(r'/s/' + re.escape(token) + '/' + kind + r'/([0-9a-f]+)"', body)


unthrottle()
# ---- the reference 404: unknown token ----
st, h, NOT_FOUND = get('A' * 43)
unthrottle()
check('unknown token: 404', st == 404, str(st))
check('404 page: the neutral page', 'n4a-invalid' in NOT_FOUND, NOT_FOUND[:300])


def invalid(name, token, sub=''):
    st, h, body = get(token, sub)
    unthrottle()
    check(f'{name}: identical 404', st == 404 and body == NOT_FOUND, f'{st} {body[:200]}')
    return h


# ---- notebook link with sub-notebooks, no password ----
gid, gtok = create('folder', GARTEN, sub=True, days=14, showName=True)
check('token: 43 characters [A-Za-z0-9]', re.fullmatch(r'[A-Za-z0-9]{43}', gtok) is not None, gtok[:4] + '…')
st, h, body = get(gtok)
unthrottle()
check('notebook link: 200', st == 200, f'{st} {body[:300]}')
csp = h.get('Content-Security-Policy', '')
for part in ("default-src 'none'", "script-src 'none'", "frame-ancestors 'none'", "base-uri 'none'", "form-action 'none'"):
    check(f'header CSP: {part}', part in csp, csp)
check('header CSP: fonts only from the app (notDIRK style)', re.search(r"font-src \S+/index\.php/apps/note4all/font/;", csp) is not None, csp)
check('page: brand with logo in the dark header, fonts of the app', '<header><h1 class="brand"><svg class="logo"' in body and '/apps/note4all/font/Montserrat.woff2' in body)
check('header X-Robots-Tag: noindex', 'noindex' in h.get('X-Robots-Tag', ''), h.get('X-Robots-Tag', ''))
check('header Referrer-Policy: no-referrer', h.get('Referrer-Policy') == 'no-referrer')
check('header Cache-Control: no-store', 'no-store' in h.get('Cache-Control', ''))
check('meta robots noindex', '<meta name="robots" content="noindex' in body)
check('no script in the page', '<script' not in body.lower() and 'onerror' not in body.lower())
check('shared by: display name', 'Anna Beispiel 1' in body)
check('no owner user id', U1 not in body)
for t in ('Aussaatkalender', 'Tomatensorten', 'Hochbeet bauen'):
    check(f'notebook + sub: lists {t}', t in body)
for t in ('Bodenproben geheim', 'Im Papierkorb', 'Konfliktfassung', 'Andere', 'familie'):
    check(f'notebook + sub: does not show {t}', t not in body)
check('notebook: says how many encrypted notes are left out', 'n4a-enc' in body)
check('no Joplin id in the page', not re.search(r'[0-9a-f]{32}', body))
nrefs = refs(body, gtok, 'n')
check('notebook + sub: four note links ("Später ausgeblendet" is hidden only later)', len(set(nrefs)) == 4, str(nrefs))
pages = {}
for r in set(nrefs):
    s2, h2, b2 = get(gtok, '/n/' + r)
    pages[r] = (s2, h2, b2)
aus = [b for s2, _, b in pages.values() if '<h2>Aussaatkalender' in b]
check('note page: 200 for each listed note', all(s2 == 200 for s2, _, _ in pages.values()), str([s2 for s2, _, _ in pages.values()]))
check('note page: Aussaatkalender found', len(aus) == 1)
a = aus[0] if aus else ''
check('note page: link to a shared note goes to its reference', re.search(r'href="[^"]*/s/' + gtok + r'/n/[0-9a-f]{16}"', a) is not None)
check('note page: link to a note not shared: placeholder, no title', 'n4a-unshared' in a and 'Bodenproben' not in a, a[a.find('Siehe'):a.find('Siehe') + 400])
j = a[a.find('In Joplin'):a.find('In Joplin') + 600]
check('note page: joplin:// link to a shared note goes to its reference',
      re.search(r'<a href="[^"]*/s/' + gtok + r'/n/[0-9a-f]{16}" target="_top">Tomaten öffnen</a>', j) is not None, j)
check('note page: joplin:// links to a note and a notebook not shared: placeholders, no title',
      j.count('n4a-unshared') == 2 and 'Bodenproben' not in j and 'Andere' not in j and 'joplin:' not in a, j)
check('note page: no script, no handler', '<script' not in a.lower() and 'onerror' not in a.lower())
check('note page: no Joplin id', not re.search(r'[0-9a-f]{32}', a))
rrefs = refs(a, gtok, 'r')
check('note page: one attachment reference', len(rrefs) == 1, str(rrefs))
if rrefs:
    s3, h3, b3 = B().req(url(gtok, '/r/' + rrefs[0]))
    check('attachment of a shared note: 200 image/png', s3 == 200 and h3.get('Content-Type', '').startswith('image/png'), f'{s3} {h3.get("Content-Type")}')
    check('attachment: nosniff, no-store', h3.get('X-Content-Type-Options') == 'nosniff' and 'no-store' in h3.get('Cache-Control', ''))
    invalid('attachment reference with another token', 'B' * 43, '/r/' + rrefs[0])
invalid('Joplin id instead of a reference', gtok, '/n/' + AUSSAAT)
invalid('Joplin id of an attachment', gtok, '/r/' + '8' * 31 + '2')
invalid('reference of a note not in the link (Bodenproben, by its ref under this token)', gtok, '/n/' + 'f' * 16)
for p in ('/n/../../online/', '%2F..', '/n/' + nrefs[0] + '/../../../online/api/tree' if nrefs else '/x'):
    st, h, body = get(gtok, p)
    unthrottle()
    check(f'path trick {p}: 404 without content', st == 404 and not any(t in body for t in TITLES), str(st))

# ---- notebook without sub-notebooks ----
nid_, ntok = create('folder', GARTEN, sub=False, days=14, showName=False)
st, h, body = get(ntok)
check('notebook without sub: 200 without Hochbeet bauen', st == 200 and 'Aussaatkalender' in body and 'Hochbeet bauen' not in body)
check('show name off: no display name', 'Anna Beispiel' not in body)

# ---- tag link: tagged notes, wherever they are; the other note's image too ----
tid, ttok = create('tag', TAG, days=14)
st, h, body = get(ttok)
check('tag link: Aussaatkalender and Bodenproben geheim', st == 200 and 'Aussaatkalender' in body and 'Bodenproben geheim' in body)
check('tag link: not Tomatensorten', 'Tomatensorten' not in body)

# ---- note link ----
oid, otok = create('note', TOMATEN, days=14)
st, h, body = get(otok)
check('note link: the note itself', st == 200 and 'Tomatensorten' in body and 'Rote und gelbe' in body)
check('note link: nothing else', not any(t in body for t in TITLES - {'Tomatensorten'}))

# ---- links that are never valid ----
for name, kind, item in (('encrypted note', 'note', ENC), ('note in the trash', 'note', TRASH), ('conflict', 'note', CONFLICT),
                         ('unknown id', 'note', '9' * 32), ('a notebook id as note', 'note', GARTEN), ('note id as tag', 'tag', AUSSAAT)):
    _, t = create(kind, item, days=1)
    invalid(f'link to {name}', t)
# hidden by the owner in the online view (F4)
hid, htok = create('note', HIDDEN, days=1)
check('note to be hidden: 200 before', get(htok)[0] == 200)
occ('user:setting', U1, 'note4all', 'online_hidden_notes', json.dumps([HIDDEN]))
invalid('note hidden by the owner', htok)
occ('user:setting', U1, 'note4all', 'online_hidden', json.dumps([HOCH]))
st, h, body = get(gtok)
check('hidden sub-notebook: left out of the notebook link', st == 200 and 'Hochbeet bauen' not in body and 'Aussaatkalender' in body)
occ('user:setting', '--delete', U1, 'note4all', 'online_hidden')

# ---- life cycle of a link ----
check('deactivate', helper(op='active', uid=U1, id=oid, value=False)['ok'] is True)
invalid('deactivated', otok)
helper(op='active', uid=U1, id=oid, value=True)
check('activated again: 200', get(otok)[0] == 200)
hits = helper(op='get', uid=U1, id=oid)['ok']['hits']
check('counter counts visits', hits >= 2, str(hits))
new = helper(op='renew', uid=U1, id=oid)['ok']
invalid('old token after "new link"', otok)
check('new token: 200', get(new)[0] == 200)
check('new link keeps the counter', helper(op='get', uid=U1, id=oid)['ok']['hits'] > hits)
check('copy: owner gets the current token', helper(op='copy', uid=U1, id=oid)['ok'] == {'token': new})
check('copy: other user gets nothing', helper(op='copy', uid=U2, id=oid)['ok'] is None)
check('other user cannot deactivate', helper(op='active', uid=U2, id=oid, value=False)['ok'] is False)
check('expiry over 90 days refused', helper(op='expiry', uid=U1, id=oid, days=91)['ok'] is False)
check('expiry 0 days refused', helper(op='expiry', uid=U1, id=oid, days=0)['ok'] is False)
check('create with 91 days refused', helper(op='create', uid=U1, kind='note', item=TOMATEN, days=91).get('error') == 'days')
occ('config:app:set', 'note4all', 'share_max_days', '--value=30')
time.sleep(6)
check('admin maximum 30: 31 days refused', helper(op='expiry', uid=U1, id=oid, days=31)['ok'] is False)
occ('config:app:delete', 'note4all', 'share_max_days')
check('expiry 90 days accepted', helper(op='expiry', uid=U1, id=oid, days=90)['ok'] is True)
helper(op='expire', id=oid)
invalid('expired', new)
helper(op='expiry', uid=U1, id=oid, days=1)
check('extended again: 200', get(new)[0] == 200)
helper(op='otherSecret', id=oid)
check('instance secret changed: copy says new link needed', helper(op='copy', uid=U1, id=oid)['ok'] == {'token': None})
check('instance secret changed: link still valid', get(new)[0] == 200)
dump = json.dumps(helper(op='dump')['ok'])
check('table holds no plaintext token', not any(t in dump for t in (gtok, ntok, ttok, new)))
check('revoke', helper(op='revoke', uid=U1, id=oid)['ok'] is True)
invalid('revoked', new)

# ---- owner and admin state ----
occ('user:disable', U1)
invalid('owner disabled', gtok)
occ('user:enable', U1)
check('owner enabled again: 200', get(gtok)[0] == 200)
occ('group:removeuser', GROUP, U1)
invalid('owner no longer in an allowed group', gtok)
occ('group:adduser', GROUP, U1)
check('back in the group: 200', get(gtok)[0] == 200)
occ('config:app:set', 'note4all', 'share_enabled', '--value=no')
check('sharing off: settles', settle(gtok, 404))
invalid('sharing switched off by the admin', gtok)
check('create refused while sharing is off', helper(op='create', uid=U1, kind='note', item=TOMATEN, days=1).get('error') == 'not-allowed')
occ('config:app:set', 'note4all', 'share_enabled', '--value=yes')
check('sharing on again: link valid again', settle(gtok, 200))
occ('config:app:set', 'note4all', 'share_tags', '--value=no')
check('tag links off: tag link settles to 404', settle(ttok, 404))
invalid('tag links switched off by the admin', ttok)
occ('config:app:delete', 'note4all', 'share_tags')
settle(ttok, 200)

# ---- password ----
pid, ptok = create('note', TOMATEN, days=3, password='Garten' + 'pass-1')
qid, qtok = create('note', AUSSAAT, days=3, password='Garten' + 'pass-1')
st, h, body = get(ptok)
check('password link: asks for the password (no content)', st == 401 and 'n4a-password' in body and 'Tomatensorten' not in body, f'{st} {body[:200]}')
# Forms of address as in Nextcloud: the visitor's language de says du, de_DE (browser "de-DE") says Sie.
lang_pages = {al: get(ptok, headers={'Accept-Language': al})[2] for al in ('de', 'de-DE', 'en')}
check('password page by language: de informal, de_DE formal, en English', 'Gib das Passwort ein, das du' in lang_pages['de']
      and 'Geben Sie das Passwort ein, das Sie' in lang_pages['de-DE'] and 'Enter the password you received' in lang_pages['en'],
      ' | '.join(re.sub(r'<[^>]+>', ' ', v).split('geschützt')[-1][:60] for v in lang_pages.values()))
unthrottle()
check('password page: form posts to the link only', re.search(r'<form method="post" action="[^"]*/s/' + ptok + '"', body) is not None)
check('password page: form-action only the link', 'form-action ' + url(ptok) in h.get('Content-Security-Policy', ''), h.get('Content-Security-Policy', ''))
b = B()
st, h, body = b.req(url(ptok), data=b'password=falsch', headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': NC})
check('wrong password: asked again', st == 401 and 'n4a-password' in body and 'n4a-wrong' in body, str(st))
st, h, body = b.req(url(ptok), data=b'password=falsch', headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': NC})
check('wrong passwords are throttled by Nextcloud', int((h.get('X-Nextcloud-Bruteforce-Throttled') or '0ms')[:-2] or 0) > 0, str(h.get('X-Nextcloud-Bruteforce-Throttled')))
unthrottle()
st, h, body = b.req(url(ptok), data=b'password=Gartenpass-1', headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': 'https://evil.example'})
check('password from another site refused', st == 403, str(st))
# The page says Referrer-Policy: no-referrer, so a browser sends its own form with "Origin: null"; Sec-Fetch-Site tells.
st, h, body = b.req(url(ptok), data=b'password=Gartenpass-1', headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': 'null', 'Sec-Fetch-Site': 'cross-site'})
check('password with Origin null from another site refused', st == 403, str(st))
st, h, body = b.req(url(ptok), data=b'password=Gartenpass-1', headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': 'null'})
check('password with Origin null without Sec-Fetch-Site refused', st == 403, str(st))
st, h, body = b.req(url(ptok), data=b'password=Gartenpass-1', headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': 'null', 'Sec-Fetch-Site': 'same-origin'})
check('password form of the page itself (Origin null, same origin, as Chrome sends it): accepted', st == 303 and h.get('Location', '').endswith('/s/' + ptok), str(st))
st, h, body = b.req(url(ptok), data=b'password=Gartenpass-1', headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': NC})
cookie = h.get('Set-Cookie', '')
check('right password: redirect to the link', st == 303 and h.get('Location', '').endswith('/s/' + ptok), f'{st} {h.get("Location")}')
check('cookie: HttpOnly, SameSite=Strict, path of the link only', 'httponly' in cookie.lower() and 'samesite=strict' in cookie.lower()
      and ('path=/index.php/apps/note4all/s/' + ptok).lower() in cookie.lower(), cookie)
check('cookie: no token in its value', ptok not in cookie.split(';')[0])
st, h, body = get(ptok, b=b)
check('with the cookie: content', st == 200 and 'Tomatensorten' in body, str(st))
val = cookie.split(';')[0].split('=', 1)[1] if '=' in cookie else ''
st, h, body = B().req(url(qtok), headers={'Cookie': 'n4a_share=' + val})
check('cookie of another link with the same password does not open it', st == 401 and 'Aussaatkalender' not in body, str(st))
helper(op='password', uid=U1, id=pid, password='Neu-2')
st, h, body = get(ptok, b=b)
check('password changed: old cookie no longer valid', st == 401, str(st))
for i in range(10):
    B().req(url(ptok), data=b'password=x', headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': NC})
    unthrottle()
st, h, body = B().req(url(ptok), data=b'password=Neu-2', headers={'Content-Type': 'application/x-www-form-urlencoded', 'Origin': NC})
check('locked after 10 wrong passwords: even the right one waits', st == 429 and 'n4a-locked' in body and 'n4a_share' not in str(h.get_all('Set-Cookie')),
      f'{st} {h.get_all("Set-Cookie")} {body[:200]}')
check('locked: shown in the owner list', helper(op='get', uid=U1, id=pid)['ok']['locked'] is True)
unthrottle()

# ---- throttling of unknown tokens ----
for i in range(3):
    get('C' * 42 + str(i))
st, h, body = get('D' * 43)
check('guessing tokens is throttled', st == 404 and int((h.get('X-Nextcloud-Bruteforce-Throttled') or '0ms')[:-2] or 0) > 0, str(h.get('X-Nextcloud-Bruteforce-Throttled')))
check('throttled 404 has the same body', body == NOT_FOUND)
unthrottle()

# ---- methods, Nextcloud login ----
for m in ('PUT', 'DELETE', 'PATCH', 'PROPFIND', 'OPTIONS'):
    st, h, _ = B().req(url(gtok), method=m)
    check(f'{m} on a link: 405', st == 405, str(st))
st, h, _ = B().req(url(gtok, '/n/' + 'a' * 16), data=b'x=1', headers={'Origin': NC})
check('POST on a note page: 405', st == 405, str(st))
unthrottle()
auth = 'Basic ' + base64.b64encode(f'{U1}:{os.environ["PASS_1"]}'.encode()).decode()
s1, _, b1 = get(ntok)
s2, _, b2 = get(ntok, headers={'Authorization': auth})
check('Nextcloud login changes nothing on the page', s1 == s2 == 200 and b1 == b2, f'{s1} {s2} same body: {b1 == b2}')

# ---- notes address (F3): the link works there; the link the owner copies points there ----
occ('config:app:set', 'note4all', 'test_insecure', '--value=yes')
occ('config:app:set', 'note4all', 'notes_origin', '--value=' + NOTES)
time.sleep(6)
host = NOTES.split('//', 1)[1]
st, h, body = B().req(url(gtok), headers={'Host': host})
check('link served on the notes address', st == 200 and 'Aussaatkalender' in body, str(st))
check('copied link points to the notes address', helper(op='url', token=gtok)['ok'] == NOTES + '/index.php/apps/note4all/s/' + gtok,
      str(helper(op='url', token=gtok)))
occ('config:app:delete', 'note4all', 'notes_origin')
occ('config:app:delete', 'note4all', 'test_insecure')

# ---- app disabled (Nextcloud runs the uninstall steps): links kept (D-c53), dead while disabled; enabled again: work ----
lid, ltok = create('note', TOMATEN, days=1)
before = helper(op='count')['ok']
occ('app:disable', 'note4all')
check('app disabled: links kept', helper(op='count')['ok'] == before > 0, f'{before} -> {helper(op="count")["ok"]}')
gone = False
for _ in range(40):  # Nextcloud's web processes keep the list of enabled apps in APCu for a few seconds
    gone = get(ltok)[0] != 200
    unthrottle()
    if gone:
        break
    time.sleep(0.5)
check('app disabled: link does not answer', gone)
occ('app:enable', 'note4all')
check('app enabled again: link of before works', settle(ltok, 200))
lid, ltok = create('note', TOMATEN, days=1)
check('app enabled again: new links work', get(ltok)[0] == 200)

# ---- user deleted: links gone ----
before = helper(op='count')['ok']
occ('user:delete', U1)
check('user deleted: the user\'s links are gone', helper(op='count')['ok'] == 0 and before > 0, f'{before} -> {helper(op="count")["ok"]}')
invalid('owner deleted', gtok)

print(f'share HTTP checks: {checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
