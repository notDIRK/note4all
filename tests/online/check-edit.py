#!/usr/bin/env python3
"""HTTP checks of "edit a note in the online view" (0.4, .planning BEARBEITEN-0.4.md §3, §4, §11.3), run by
tests/online/check-edit.sh (test users, synthetic data, config lock). Also the round trip: every written file is read
back from the container's disk and parsed with the app's own SyncItem (PHP in the container) and with a port of
Joplin's BaseItem.unserialize().

check-edit.py --gen DIR MANIFEST   writes the extra synthetic notes into DIR (sync target of user 1) and their ids
env: NC, CONTAINER, DATA, MANIFEST, FX, USER_1..4, PASS_1..4. Exit 0 = all checks pass.
"""
import hashlib, http.cookiejar, json, os, re, subprocess, sys, threading, time, urllib.error, urllib.parse, urllib.request

FOLDER = '0f2f6882e0d64b558494df9cfa58cac8'   # "Echt Unter" of the Joplin CLI fixture
MD = '1c1d26a1379141268dd9ec9591f07bab'       # "Echte Notiz Markdown"
TRASHED = '25a6bbd640b94205b54082735bc62ce4'
HTML = '7046729da5014577ad5b4b4a84c57571'
ENCRYPTED = '231c937440404f2a892776666640f571'  # from the E2EE fixture
TAG = 'e7091df7fb784a7b9d1d2758b5716886'


def gen(out, manifest):
    """Notes for the single checks (one note per check, so that they do not depend on each other)."""
    import random
    random.seed(4712)
    ids = {}

    def note(key, title, body, extra=None, t='2026-12-16T23:12:12.194Z'):
        nid = '%032x' % random.getrandbits(128)
        p = {'id': nid, 'parent_id': FOLDER, 'created_time': '2026-12-16T23:12:10.924Z', 'updated_time': t, 'is_conflict': '0',
             'latitude': '0.00000000', 'longitude': '0.00000000', 'altitude': '0.0000', 'author': '', 'source_url': '',
             'is_todo': '0', 'todo_due': '0', 'todo_completed': '0', 'source': 'joplin', 'source_application': 'net.cozic.joplin-cli',
             'application_data': '', 'order': '1797462730924', 'user_created_time': '2026-12-16T23:12:10.924Z', 'user_updated_time': t,
             'encryption_cipher_text': '', 'encryption_applied': '0', 'markup_language': '1', 'is_shared': '0', 'share_id': '',
             'conflict_original_id': '', 'master_key_id': '', 'user_data': '', 'deleted_time': '0', 'is_locked': '0',
             'extracted_resource_ids': '', 'type_': '1'}
        p.update(extra or {})
        parts = [title] + ([body] if body else []) + ['\n'.join(f'{k}: {v}' for k, v in p.items())]
        open(f'{out}/{nid}.md', 'w', encoding='utf-8').write('\n\n'.join(parts))
        ids[key] = nid
    for k in ('save', 'conflict', 'dav', 'disk', 'lock', 'nclock', 'race', 'input', 'off', 'share', 'notes', 'gone', 'race2'):
        note(k, f'Edit {k}', f'Text of {k}\n\nwith a blank line')
    note('future', 'Edit future', 'clock', t='2030-01-01T00:00:00.000Z')
    note('conflictnote', 'Edit conflict note', 'x', {'is_conflict': '1', 'conflict_original_id': MD})
    note('locked', 'Edit locked', 'x', {'is_locked': '1'})
    note('big', 'Edit big', 'x' * (1024 * 1024 + 10))
    note('empty', 'Edit empty', '')
    for k in ('ui', 'uiconflict', 'uibusy', 'uiguard', 'uiphone', 'uiauto', 'uiauto2', 'uiauto3'):  # browser checks (check-edit-browser.js)
        note(k, f'Edit {k}', f'Text of {k}\n\nwith a blank line')
    # The formatted editor (0.5, W; tests/online/check-editor-browser.js): one PNG attachment and notes in Joplin's Markdown.
    import struct, zlib
    raw = b''.join(b'\x00' + bytes((230, 120, 30)) * 160 for _ in range(90))
    chunk = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    png = b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', 160, 90, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(raw)) + chunk(b'IEND', b'')
    rid = '%032x' % random.getrandbits(128)
    os.makedirs(f'{out}/.resource', exist_ok=True)
    open(f'{out}/.resource/{rid}', 'wb').write(png)
    t0 = '2026-12-16T23:12:10.924Z'
    open(f'{out}/{rid}.md', 'w').write(f"bild.png\n\nid: {rid}\nmime: image/png\nfilename: \ncreated_time: {t0}\nupdated_time: {t0}\nuser_created_time: {t0}\n"
        f"user_updated_time: {t0}\nfile_extension: png\nencryption_cipher_text: \nencryption_applied: 0\nencryption_blob_encrypted: 0\nsize: {len(png)}\n"
        f"is_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: \nblob_updated_time: 0\nocr_text: \nocr_details: \nocr_status: 0\nocr_error: \nocr_driver_id: 1\nis_locked: 0\ntype_: 4")
    ids['res'] = rid
    rich = (f'# Wochenplan\n\nMontag *Team* und **Kunde**, ==wichtig==, H~2~O, x^2^, ++neu++ und $E=mc^2$.\n\n'
            f'* [ ] Angebot schreiben\n* [X] Rechnung prüfen\n* [ ] Termin\n\n'
            f'| Tag | Ort |\n|---|---|\n| Mo | Büro |\n\n'
            f'![pic](:/{rid})\n\n<img src=":/{rid}" width="80"/>\n\n'
            f'```mermaid\ngraph TD\n  A-->B\n```\n\n'
            f'Siehe Fußnote[^1].\n\n[^1]: Die Fußnote.\n\n'
            f'Link: [https://example.com/sehr/lange/adresse/mit/vielen/teilen/und/tracking?utm_source=x&utm_medium=y](https://example.com/a)\n\n'
            f'Letzte Zeile')
    for k in ('wys', 'wyskbd', 'wysimg', 'wysmd', 'wysview', 'wyspaste', 'wysphone', 'wysprot'):
        note(k, f'Edit {k}', rich)
    note('wysmath', 'Edit wysmath', 'Formel:\n\n$$\nB = h \\times r\n$$\n\nEnde')
    note('wysbig', 'Edit wysbig', ('Absatz mit Text. ' * 30 + '\n\n') * 900)
    open(f'{out}/info.json', 'w').write('{"version":3,"e2ee":{"value":false,"updatedTime":0},"activeMasterKeyId":{"value":"","updatedTime":0},"masterKeys":[],"ppk":{"value":null,"updatedTime":0},"appMinVersion":"3.0.0"}')
    os.makedirs(f'{out}/locks', exist_ok=True)
    os.makedirs(f'{out}/temp', exist_ok=True)
    json.dump(ids, open(manifest, 'w'))


if len(sys.argv) > 1 and sys.argv[1] == '--gen':
    gen(sys.argv[2], sys.argv[3])
    sys.exit(0)

NC = os.environ['NC']
C = os.environ['CONTAINER']
DATA = os.environ['DATA']
M = json.load(open(os.environ['MANIFEST']))
FX = os.environ['FX']
APP = NC + '/index.php/apps/note4all/'
ONLINE = APP + 'online/'
U = [os.environ[f'USER_{i}'] for i in (1, 2, 3, 4, 5)]
PW = {U[i]: os.environ[f'PASS_{i + 1}'] for i in range(5)}
fails = 0
checks = 0


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'))
    if not ok:
        fails += 1


def dexec(*cmd, user=None, check_=True, input_=None):
    return subprocess.run(['docker', 'exec'] + (['-i'] if input_ is not None else []) + (['-u', user] if user else []) + [C] + list(cmd),
                          capture_output=True, text=True, check=check_, input=input_).stdout


def occ(*args):
    return dexec('php', 'occ', *args, user='www-data', check_=False)


def path(uid, nid, folder='Joplin'):
    return f'{DATA}/{uid}/files/{folder}/{nid}.md'


def disk(uid, nid, folder='Joplin'):
    """The file's bytes on the container's disk ('' if missing)."""
    r = subprocess.run(['docker', 'exec', C, 'cat', path(uid, nid, folder)], capture_output=True)
    return r.stdout.decode('utf-8') if r.returncode == 0 else ''


def sha(s):
    return hashlib.sha256(s.encode('utf-8')).hexdigest()


SYNCITEM = r'''require "/var/www/html/custom_apps/note4all/lib/Online/SyncItem.php";
echo json_encode(\OCA\Note4All\Online\SyncItem::parse(file_get_contents($argv[1])));'''


def syncitem(uid, nid, folder='Joplin'):
    """The file parsed by the app's SyncItem, in the container (round trip)."""
    return json.loads(dexec('php', '-r', SYNCITEM, path(uid, nid, folder)) or 'null')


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
    title = body[0] if body else None
    return {'title': title, 'body': '\n'.join(body[2:]), 'props': out}


def iso_ms(s):
    m = re.fullmatch(r'(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d):(\d\d)\.(\d{3})Z', s or '')
    if not m:
        return 0
    import calendar
    return calendar.timegm(tuple(int(x) for x in m.groups()[:6])) * 1000 + int(m.group(7))


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class S:
    """A browser-like session of one user (form login, cookies)."""
    def __init__(self, user=None):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())
        if user:
            page = self.req(NC + '/index.php/login')[2].decode()
            tok = re.search(r'data-requesttoken="([^"]+)"', page).group(1)
            st, h, _ = self.req(NC + '/index.php/login', data=urllib.parse.urlencode({'user': user, 'password': PW[user], 'requesttoken': tok}).encode(), headers={'Origin': NC})
            assert st == 303 and 'login' not in h.get('Location', ''), (user, st, h.get('Location'))

    def req(self, url, data=None, headers=None, method=None):
        r = urllib.request.Request(url, data=data, headers=headers or {}, method=method)
        try:
            with self.op.open(r, timeout=120) as resp:
                return resp.status, resp.headers, resp.read()
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read()

    def token(self):
        return json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']

    def source(self, nid, headers=None):
        h = {'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'} if headers is None else headers
        st, hd, body = self.req(ONLINE + f'api/note/{nid}/source', headers=h)
        try:
            j = json.loads(body)
        except ValueError:
            j = {}
        return st, hd, j

    def save(self, nid, data, token=True, header=True, raw=None, extra=None):
        h = {'Content-Type': 'application/json', 'Sec-Fetch-Site': 'same-origin'}
        if header: h['X-Note4ALL'] = '1'
        if token: h['requesttoken'] = self.token()
        h.update(extra or {})
        st, hd, body = self.req(ONLINE + f'api/note/{nid}', data=raw if raw is not None else json.dumps(data).encode(), headers=h, method='POST')
        try:
            j = json.loads(body)
        except ValueError:
            j = {}
        return st, hd, j


def settle(fn, want, tries=40):
    """Nextcloud keeps app config in APCu for a few seconds (occ runs in another process)."""
    for _ in range(tries):
        got = fn()
        if got == want:
            return True
        time.sleep(0.5)
    return False


u1, u2, u3 = S(U[0]), S(U[1]), None

# --- Guards (§3, §11.3.1): login, own header, same origin, CSRF ---
st, _, _ = S().source(MD)
check('source without login: 401', st == 401, str(st))
st, _, _ = u1.source(MD, headers={'Sec-Fetch-Site': 'same-origin'})
check('source without X-Note4ALL: 412', st == 412, str(st))
st, _, _ = u1.source(MD, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'cross-site'})
check('source cross-site: 403', st == 403, str(st))
st, _, _ = u1.source(MD, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-site'})
check('source same-site (sibling subdomain): 403', st == 403, str(st))
before = disk(U[0], MD)
st, h, j = u1.source(MD)
check('source: 200 for the owner', st == 200, f'{st} {j}')
check('source: no-store', 'no-store' in h.get('Cache-Control', ''), h.get('Cache-Control', ''))
it = joplin_read(before)
check('source: title and text as in the file', j.get('title') == it['title'] and j.get('body') == it['body'], str(j)[:200])
check('source: editable', j.get('editable') is True, str(j)[:200])
ver = j.get('ver', '')
check('source: version = ETag ":" SHA-256 of the bytes', re.fullmatch(r'[^:]+:[0-9a-f]{64}', ver or '') is not None and ver.endswith(':' + sha(before)), ver)
st, _, _ = u1.save(MD, {'title': 'x', 'body': 'y', 'ver': ver}, token=False)
check('save without CSRF token refused', st in (403, 412), str(st))
st, _, _ = u1.save(MD, {'title': 'x', 'body': 'y', 'ver': ver}, header=False)
check('save without X-Note4ALL: 412', st == 412, str(st))
st, _, _ = u1.save(MD, {'title': 'x', 'body': 'y', 'ver': ver}, extra={'Sec-Fetch-Site': 'cross-site'})
check('save cross-site: 403', st == 403, str(st))
st, _, _ = S().save(MD, {'title': 'x', 'body': 'y', 'ver': ver}, token=False)
check('save without login refused', st in (401, 403, 412), str(st))
check('refused saves changed nothing', disk(U[0], MD) == before)

# --- Wrong ids: other ids, not a note, path tricks (§11.3.3) ---
WELL = 'abc:' + '0' * 64  # a well-formed version token
for name, nid in (('unknown id', 'f' * 32), ('folder', FOLDER), ('tag', TAG)):
    b = disk(U[0], nid)
    st, _, _ = u1.source(nid)
    check(f'source {name}: 404', st == 404, str(st))
    st, _, j = u1.save(nid, {'title': 'x', 'body': 'y', 'ver': 'a:b'})
    check(f'save {name} with a malformed version: 400', st == 400, f'{st} {j}')
    cnt0 = dexec('sh', '-c', f'ls {DATA}/{U[0]}/files/Joplin | wc -l').strip()
    st, _, j = u1.save(nid, {'title': 'x', 'body': 'y', 'ver': WELL})
    check(f'save {name}: 404, no copy', st == 404, f'{st} {j}')
    check(f'save {name}: file unchanged, no new file', disk(U[0], nid) == b and dexec('sh', '-c', f'ls {DATA}/{U[0]}/files/Joplin | wc -l').strip() == cnt0)
for nid in ('..%2F..%2Fx', 'ABCDEF' + '0' * 26, '0' * 31, '0' * 33):
    st, _, _ = u1.source(nid)
    check(f'source id {nid!r}: 404', st == 404, str(st))
    st, _, _ = u1.save(nid, {'title': 'x', 'body': 'y', 'ver': 'a:b'})
    check(f'save id {nid!r}: not found / not allowed', st in (404, 405), str(st))
# Another user's note: user 2 asks for a note that is only in user 1's target (user 2's target has E2EE: 403 first).
st, _, _ = u2.source(M['save'])
check("source of another user's note: 403 (E2EE target of user 2)", st == 403, str(st))
st, _, _ = u2.save(M['save'], {'title': 'x', 'body': 'y', 'ver': WELL})
check("save of another user's note: 403 (E2EE target of user 2)", st == 403, str(st))

AUTH1 = 'Basic ' + __import__('base64').b64encode(f'{U[0]}:{PW[U[0]]}'.encode()).decode()


def real_ver(uid_auth, uid, nid, folder='Joplin'):
    """The version token the server would give: the ETag from WebDAV (Nextcloud's file cache) and the bytes' hash."""
    st, _, b = S().req(NC + f'/remote.php/dav/files/{uid}/{folder}/{nid}.md', headers={'Authorization': uid_auth, 'Depth': '0'}, method='PROPFIND')
    m = re.search(r'<d:getetag>&quot;([^&<]+)&quot;</d:getetag>|<d:getetag>"([^"<]+)"</d:getetag>', b.decode())
    return ((m.group(1) or m.group(2)) if m else 'none') + ':' + sha(disk(uid, nid, folder))


# --- Notes that cannot be edited (§8) ---
# The page opens the list before a note (the stored index knows the notes: notebook of a copy, m1).
u1.req(ONLINE + 'api/notes?' + urllib.parse.urlencode({'folder': FOLDER}), headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})
for name, nid, reason in (('encrypted note', ENCRYPTED, 'encrypted'), ('HTML note', HTML, 'html'), ('note in the trash', TRASHED, 'trash'),
                          ('locked note', M['locked'], 'locked'), ('note over 1 MiB', M['big'], 'toolarge')):
    b = disk(U[0], nid)
    st, _, j = u1.source(nid)
    check(f'source {name}: 403 {reason}', st == 403 and j.get('editable') is False and j.get('reason') == reason, f'{st} {j}')
    st, _, j = u1.save(nid, {'title': 'x', 'body': 'y', 'ver': real_ver(AUTH1, U[0], nid)})
    if reason == 'toolarge':  # no version is ever handed out for it: a save means it grew after opening -> copy
        check(f'save {name}: 409, the text kept as a copy', st == 409 and j.get('conflict') is True, f'{st} {j}')
        check(f'save {name}: the copy is in the same notebook', (syncitem(U[0], j.get('copyId', '0' * 32)) or {}).get('parent_id') == FOLDER, f'{j}')
    else:
        check(f'save {name} with its current version: 403 {reason}', st == 403 and j.get('reason') == reason, f'{st} {j}')
    check(f'save {name}: file unchanged', disk(U[0], nid) == b)
# H1: a locked note changed meanwhile (old version): the copy is not locked, it can be edited.
st, _, j = u1.save(M['locked'], {'title': 'Gesperrt', 'body': 'meins', 'ver': WELL})
c = syncitem(U[0], j.get('copyId', '0' * 32)) or {}
check('locked note with an old version: 409, the copy is not locked', st == 409 and c.get('props', {}).get('is_locked') == '0' and c.get('parent_id') == FOLDER, f'{st} {j} {str(c)[:200]}')
st, _, j = u1.source(j.get('copyId', '0' * 32))
check('the copy of a locked note can be edited', st == 200 and j.get('editable') is True, f'{st} {j}')
st, _, j = u1.source(M['conflictnote'])
check('source of a conflict note: editable', st == 200 and j.get('editable') is True, f'{st} {j}')

# --- Success (§4.2, §11.3.4): bytes as expected, round trip with SyncItem and Joplin's reader, version, index ---
nid = M['save']
old = disk(U[0], nid)
st, _, j = u1.source(nid)
ver0 = j.get('ver', '')
etag0 = ver0.split(':')[0]
title, body = 'Neu bearbeitet: Grüße 😀', '# Neu\n\n- [ ] Aufgabe\n\nZeile mit key: value\n\n'
t0 = int(time.time() * 1000)
st, _, j = u1.save(nid, {'title': title + '\n', 'body': body.replace('\n', '\r\n'), 'ver': ver0})
t1 = int(time.time() * 1000)
check('save: 200 ok', st == 200 and j.get('ok') is True, f'{st} {j}')
new = disk(U[0], nid)
p = syncitem(U[0], nid) or {}
check('round trip (SyncItem in the container): title, line breaks as spaces', p.get('title') == title + ' ', repr(p.get('title')))
check('round trip (SyncItem): text with CRLF as LF', p.get('body') == body, repr(p.get('body'))[:200])
jr = joplin_read(new)
check("round trip (Joplin's unserialize): title and text", jr['title'] == title + ' ' and jr['body'] == body, repr(jr)[:200])
op = joplin_read(old)['props']
changed = {k for k in set(op) | set(jr['props']) if op.get(k) != jr['props'].get(k)}
check('only updated_time and user_updated_time changed in the props', changed == {'updated_time', 'user_updated_time'}, str(changed))
check('props block byte-equal but the two times', re.sub(r'(?m)^(user_)?updated_time: .*$', '', old.split('\n\n')[-1]) == re.sub(r'(?m)^(user_)?updated_time: .*$', '', new.split('\n\n')[-1]))
nt = iso_ms(jr['props'].get('updated_time'))
check('updated_time = user_updated_time', jr['props'].get('updated_time') == jr['props'].get('user_updated_time'))
check('updated_time is the server time of the save', t0 - 5000 <= nt <= t1 + 5000 and nt > iso_ms(op['updated_time']), f'{nt} not in [{t0}, {t1}]')
check('answer: new version = new ETag ":" hash of the written bytes', j.get('ver', '').endswith(':' + sha(new)) and j.get('ver', '').split(':')[0] != etag0, str(j))
st, _, j2 = u1.source(nid)
check('source after save: new text, the version the save answered', st == 200 and j2.get('body') == body and j2.get('ver') == j.get('ver'), f'{st} {j2}'[:200])
ver_ok = []
for _ in range(20):
    st, _, b = u1.req(ONLINE + 'api/notes?' + urllib.parse.urlencode({'folder': FOLDER}), headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})
    if st == 200 and title + ' ' in [n.get('title') for n in json.loads(b).get('notes', [])]:
        ver_ok.append(1)
        break
    time.sleep(0.5)
check('the index shows the new title', bool(ver_ok))
check("Nextcloud kept the old version (files_versions)", dexec('sh', '-c', f'ls {DATA}/{U[0]}/files_versions/Joplin/ 2>/dev/null | grep -c "^{nid}.md.v" || true').strip() not in ('', '0'))
# A second save with the version of the answer works (no reload needed).
st, _, j3 = u1.save(nid, {'title': 'Zweite Fassung', 'body': '', 'ver': j.get('ver', '')})
check('second save with the answered version: 200', st == 200 and j3.get('ok') is True, f'{st} {j3}')
check('empty text: file is title, blank line, props', disk(U[0], nid).startswith('Zweite Fassung\n\nid: '))
# Server clock behind the file: old + 1 ms.
st, _, j = u1.source(M['future'])
st, _, j = u1.save(M['future'], {'title': 'Zukunft', 'body': 'b', 'ver': j.get('ver', '')})
check('file time in the future: updated_time = old + 1 ms', st == 200 and joplin_read(disk(U[0], M['future']))['props'].get('updated_time') == '2030-01-01T00:00:00.001Z', f'{st} {j}')
# An empty note can be filled.
st, _, j = u1.source(M['empty'])
st, _, j = u1.save(M['empty'], {'title': 'Edit empty', 'body': 'jetzt mit Text', 'ver': j.get('ver', '')})
check('empty note filled', st == 200 and (syncitem(U[0], M['empty']) or {}).get('body') == 'jetzt mit Text', f'{st} {j}')


def copy_checks(name, orig_id, j, want_body, want_title_start):
    cid = j.get('copyId', '')
    check(f'{name}: 409 with the copy', j.get('conflict') is True and re.fullmatch(r'[0-9a-f]{32}', cid or '') is not None, str(j))
    if not cid:
        return
    c = syncitem(U[0], cid) or {}
    check(f'{name}: copy is a normal note in the same notebook', c.get('type') == 1 and c.get('parent_id') == FOLDER and c.get('props', {}).get('is_conflict') == '0', str(c)[:300])
    check(f'{name}: copy has the user\'s text and the title suffix', c.get('body') == want_body and c.get('title', '').startswith(want_title_start) and c.get('title') != want_title_start and c.get('title') == j.get('copyTitle'), str(c)[:300])
    check(f'{name}: copy names the original, not shared', c.get('props', {}).get('conflict_original_id') == orig_id and c.get('props', {}).get('is_shared') == '0', str(c)[:300])


# --- Conflict (§4.3, §11.3.5): never overwrite, the user's version as a new note ---
nid = M['conflict']
st, _, j = u1.source(nid)
v = j.get('ver', '')
st, _, j = u1.save(nid, {'title': 'Erste', 'body': 'erste Fassung', 'ver': v})
check('conflict setup: first save 200', st == 200, f'{st} {j}')
cur = disk(U[0], nid)
st, _, j = u1.save(nid, {'title': 'Zweite', 'body': 'meine Fassung', 'ver': v})
check('save with an old version: 409', st == 409, f'{st} {j}')
check('conflict: original unchanged', disk(U[0], nid) == cur)
copy_checks('conflict', nid, j, 'meine Fassung', 'Zweite')
# A1 autosave: a save with copy=false and an old version writes nothing at all (no copy): 409 stale, then the page
# stops and asks; a later save with the copy (the default) makes the copy as before
before_n = dexec('sh', '-c', f'ls {DATA}/{U[0]}/files/Joplin/*.md | wc -l', check_=False).strip()
st, _, j = u1.save(nid, {'title': 'Auto', 'body': 'automatisch', 'ver': v, 'copy': False})
check('autosave with an old version: 409 stale, nothing written, no copy', st == 409 and j.get('stale') is True and j.get('conflict') is True
      and 'copyId' not in j and disk(U[0], nid) == cur and dexec('sh', '-c', f'ls {DATA}/{U[0]}/files/Joplin/*.md | wc -l', check_=False).strip() == before_n, f'{st} {j}')
st, _, j = u1.save(nid, {'title': 'Auto', 'body': 'automatisch', 'ver': v, 'copy': 'no'})
check('copy not a boolean: 400', st == 400, f'{st} {j}')
st, _, j2 = u1.source(nid)
st, _, j = u1.save(nid, {'title': j2.get('title'), 'body': j2.get('body', '') + ' auto', 'ver': j2.get('ver', ''), 'copy': False})
check('autosave with the current version: 200 and the next version', st == 200 and j.get('ok') is True and j.get('ver') not in ('', None, j2.get('ver')), f'{st} {j}')
st, _, j = u1.save(nid, {'title': j2.get('title'), 'body': j2.get('body', '') + ' auto 2', 'ver': j.get('ver', ''), 'copy': False})
check('autosave: the answer\'s version is good for the next save', st == 200 and j.get('ok') is True, f'{st} {j}')
cur = disk(U[0], nid)   # v stays the old version (the checks below need a stale one)
# A5: the list entry of one note by its id (a note opened by its link shows title and notebook)
gj = lambda q: (lambda r: (r[0], json.loads(r[2]) if r[0] == 200 else None))(u1.req(ONLINE + 'api/notes?' + q, headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'}))
st, j = gj('note=' + nid)
check('notes?note=<id>: exactly that note with title and notebook', st == 200 and [x['id'] for x in j['notes']] == [nid] and j['notes'][0]['title'] != '' and j['notes'][0]['folder'] == FOLDER, f'{st} {str(j)[:200]}')
st, j = gj('note=' + 'f' * 32)
check('notes?note=<unknown>: no note', st == 200 and j['notes'] == [], f'{st} {j}')
st, _ = gj('note=../x')
check('notes?note=<bad id>: 400', st == 400, str(st))
# H5 (critic 0.4): at most 30 conflict copies per user and hour; over it 429, nothing written
nfiles = lambda: dexec('sh', '-c', f'ls {DATA}/{U[0]}/files/Joplin/*.md | wc -l', check_=False).strip()
occ('user:setting', U[0], 'note4all', 'edit_copies', json.dumps([int(time.time()) - 5] * 30))
before_n = nfiles()
st, _, j = u1.save(nid, {'title': 'Dritte', 'body': 'noch eine Fassung', 'ver': v})
check('copy limit: 429 copyLimit, nothing written', st == 429 and j.get('copyLimit') is True and nfiles() == before_n and disk(U[0], nid) == cur, f'{st} {j} {before_n} {nfiles()}')
occ('user:setting', U[0], 'note4all', 'edit_copies', json.dumps([int(time.time()) - 4000] * 30))
st, _, j = u1.save(nid, {'title': 'Dritte', 'body': 'noch eine Fassung', 'ver': v})
check('copy limit: copies older than an hour do not count', st == 409 and j.get('conflict') is True, f'{st} {j}')
occ('user:setting', '--delete', U[0], 'note4all', 'edit_copies')
# Changed by another client through WebDAV between opening and saving.
nid = M['dav']
st, _, j = u1.source(nid)
v = j.get('ver', '')
other = disk(U[0], nid).replace('Text of dav', 'Text from another client')
auth = 'Basic ' + __import__('base64').b64encode(f'{U[0]}:{PW[U[0]]}'.encode()).decode()
st, _, _ = S().req(NC + f'/remote.php/dav/files/{U[0]}/Joplin/{nid}.md', data=other.encode(), headers={'Authorization': auth}, method='PUT')
check('dav setup: changed by WebDAV', st in (201, 204), str(st))
st, _, j = u1.save(nid, {'title': 'Online', 'body': 'online Fassung', 'ver': v})
check('changed by WebDAV meanwhile: 409', st == 409, f'{st} {j}')
check('changed by WebDAV: the other client\'s version stays', disk(U[0], nid) == other)
copy_checks('changed by WebDAV', nid, j, 'online Fassung', 'Online')
# Changed on the disk without Nextcloud knowing (ETag unchanged): the content hash catches it (§4.2 step 3).
nid = M['disk']
st, _, j = u1.source(nid)
v = j.get('ver', '')
dexec('sed', '-i', 's/Text of disk/Text changed on disk/', path(U[0], nid))
changed_disk = disk(U[0], nid)
st, _, j = u1.save(nid, {'title': 'Online', 'body': 'online', 'ver': v})
check('changed on disk, ETag unchanged: 409 by the content hash', st == 409, f'{st} {j}')
check('changed on disk: not overwritten', disk(U[0], nid) == changed_disk)
# The note went to the trash meanwhile: copy (not in the trash).
st, _, j = u1.source(M['notes'])
v = j.get('ver', '')
dexec('sed', '-i', 's/^deleted_time: 0$/deleted_time: 1797462744549/', path(U[0], M['notes']))
st, _, j = u1.save(M['notes'], {'title': 'Papierkorb', 'body': 'b', 'ver': v})
c = syncitem(U[0], j.get('copyId', '0' * 32)) or {}
check('note moved to the trash meanwhile: 409 with a copy not in the trash', st == 409 and c.get('deleted') is False and c.get('parent_id') == FOLDER, f'{st} {j}')

# The note file was deleted meanwhile (Joplin emptied its trash): the text is kept as a new note in the notebook the
# stored index last knew (m1). The list is opened first, as the page does (the index knows the note).
u1.req(ONLINE + 'api/notes?' + urllib.parse.urlencode({'folder': FOLDER}), headers={'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'})
st, _, j = u1.source(M['gone'])
v = j.get('ver', '')
st, _, _ = S().req(NC + f'/remote.php/dav/files/{U[0]}/Joplin/{M["gone"]}.md', headers={'Authorization': auth}, method='DELETE')
check('gone setup: deleted by WebDAV', st == 204, str(st))
st, _, j = u1.save(M['gone'], {'title': 'Weg', 'body': 'gerettet', 'ver': v})
c = syncitem(U[0], j.get('copyId', '0' * 32)) or {}
check('note deleted meanwhile: 409, the text saved as a new note', st == 409 and c.get('body') == 'gerettet' and c.get('type') == 1, f'{st} {j} {c}'[:300])
check('note deleted meanwhile: the copy is in the notebook the index knew', c.get('parent_id') == FOLDER, str(c.get('parent_id')))
check('note deleted meanwhile: the original is not created again', disk(U[0], M['gone']) == '')

# --- Joplin's lock files of old clients (§5) and Nextcloud's file lock (§11.3.7) ---
nid = M['lock']
locks = f'{DATA}/{U[0]}/files/Joplin/locks'


def scan_locks():
    # A run killed during a scan leaves Nextcloud's exclusive lock "scanner::<path>" (database locking, 1 h); its key
    # does not depend on the user, so every later scan of locks/ is refused and the lock files stay unknown to Nextcloud.
    out = occ('files:scan', '--path', f'/{U[0]}/files/Joplin/locks')
    check('setup: locks/ scanned', 'already scanning' not in out,
          'stale Nextcloud scanner lock (oc_file_locks, from an interrupted run; expires 1 h after it was taken)')


for name in ('2_1_abc123.json', '1_2_def456.json'):
    dexec('sh', '-c', f'echo "{{}}" > {locks}/{name} && chown www-data {locks}/{name}')
    scan_locks()
    st, _, j = u1.source(nid)
    b = disk(U[0], nid)
    st, _, j = u1.save(nid, {'title': 'gesperrt', 'body': 'b', 'ver': j.get('ver', '')})
    check(f'active lock {name}: 423 busy', st == 423 and j.get('busy') is True, f'{st} {j}')
    check(f'active lock {name}: file unchanged', disk(U[0], nid) == b)
    dexec('touch', '-d', '-4 minutes', f'{locks}/{name}')
    scan_locks()
st, _, j = u1.source(nid)
st, _, j = u1.save(nid, {'title': 'nach Sperre', 'body': 'b', 'ver': j.get('ver', '')})
check('locks 4 minutes old: saved', st == 200, f'{st} {j}')
dexec('sh', '-c', f'rm -f {locks}/*.json')
scan_locks()
# Nextcloud holds an exclusive lock on the file (another upload running): 423, nothing written.
nid = M['nclock']
st, _, j = u1.source(nid)
b = disk(U[0], nid)
HOLD = r'''require "/var/www/html/lib/base.php";
$v = new \OC\Files\View("/" . $argv[1] . "/files");
$v->lockFile("Joplin/" . $argv[2] . ".md", \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);
echo "locked\n"; fflush(STDOUT); sleep(6);
$v->unlockFile("Joplin/" . $argv[2] . ".md", \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);'''
holder = subprocess.Popen(['docker', 'exec', '-u', 'www-data', C, 'php', '-r', HOLD, U[0], nid], stdout=subprocess.PIPE, text=True)
check('Nextcloud lock setup: held', holder.stdout.readline().strip() == 'locked')
st, _, j2 = u1.save(nid, {'title': 'x', 'body': 'y', 'ver': j.get('ver', '')})
check('file locked by Nextcloud: 423 busy', st == 423 and j2.get('busy') is True, f'{st} {j2}')
holder.wait()
check('file locked by Nextcloud: file unchanged', disk(U[0], nid) == b)

# --- Saves at once of the same version from separate sessions (laptop and phone): exactly one writes (§11.3.9) ---
# (One session alone is serialized by PHP's session lock; separate sessions reach NoteWriter's own lock n4a-edit/.)
nid = M['race']
sessions = [S(U[0]) for _ in range(4)]
rounds = []
for rnd in range(4):
    st, _, j = u1.source(nid)
    v = j.get('ver', '')
    res = []
    gate = threading.Barrier(len(sessions))
    pre = [(s0, s0.token()) for s0 in sessions]

    def one(i, s0, tok):
        h = {'Content-Type': 'application/json', 'Sec-Fetch-Site': 'same-origin', 'X-Note4ALL': '1', 'requesttoken': tok}
        data = json.dumps({'title': f'Runde {rnd} Gerät {i}', 'body': f'Fassung {i}', 'ver': v}).encode()
        gate.wait()
        res.append(s0.req(ONLINE + f'api/note/{nid}', data=data, headers=h, method='POST')[0])

    ts = [threading.Thread(target=one, args=(i, s0, tok)) for i, (s0, tok) in enumerate(pre)]
    [t.start() for t in ts]
    [t.join() for t in ts]
    rounds.append(sorted(res))
check('saves at once from 4 sessions, 4 rounds: exactly one 200 each, the others 409 or 423',
      all(r.count(200) == 1 and all(x in (200, 409, 423) for x in r) for r in rounds), str(rounds))

# --- Two users with a writable share of the same sync folder save at once (m2): exactly one writes, never silently both ---
st, _, b = S().req(NC + '/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json', data=urllib.parse.urlencode(
    {'path': '/Joplin', 'shareType': 0, 'shareWith': U[4], 'permissions': 31}).encode(), headers={'Authorization': AUTH1, 'OCS-APIRequest': 'true'})
check('writable share setup (user 1 -> user 5)', st == 200, f'{st} {b[:200]}')
nid = M['race2']
u5 = S(U[4])
st, _, j = u5.source(nid)
check('writable share: user 5 can open the note for editing', st == 200 and j.get('editable') is True, f'{st} {j}')
# Deterministic (the race above may miss the window): while a save of user 1 holds the note's edit lock, user 5's save
# of the same file gets 423 and writes nothing. The holder takes the lock as NoteWriter does (key from the file: sync
# folder's file id and note id), in another process.
EDITHOLD = r'''require "/var/www/html/lib/base.php";
$f = \OC::$server->get(\OCP\Files\IRootFolder::class)->getUserFolder($argv[1])->get("Joplin");
$key = "n4a-edit/" . substr(hash("sha256", $f->getId() . "/" . $argv[2]), 0, 40);
$l = \OC::$server->get(\OCP\Lock\ILockingProvider::class);
$l->acquireLock($key, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);
echo "locked\n"; fflush(STDOUT); sleep(6);
$l->releaseLock($key, \OCP\Lock\ILockingProvider::LOCK_EXCLUSIVE);'''
st, _, j = u5.source(nid)
b5 = disk(U[0], nid)
holder = subprocess.Popen(['docker', 'exec', '-u', 'www-data', C, 'php', '-r', EDITHOLD, U[0], nid], stdout=subprocess.PIPE, text=True)
check('edit lock of user 1 held (setup)', holder.stdout.readline().strip() == 'locked')
st, _, j2 = u5.save(nid, {'title': 'Nutzer 5', 'body': 'b', 'ver': j.get('ver', '')})
check("user 5 saves while user 1's save holds the file: 423 busy", st == 423 and j2.get('busy') is True, f'{st} {j2}')
holder.wait()
check("user 5 while locked: the file unchanged", disk(U[0], nid) == b5)
pair = [S(U[0]), S(U[0]), S(U[4]), S(U[4])]
rounds2 = []
for rnd in range(6):
    st, _, j = u1.source(nid)
    v = j.get('ver', '')
    res = []
    gate = threading.Barrier(len(pair))
    pre = [(s0, s0.token()) for s0 in pair]

    def one2(i, s0, tok):
        h = {'Content-Type': 'application/json', 'Sec-Fetch-Site': 'same-origin', 'X-Note4ALL': '1', 'requesttoken': tok}
        data = json.dumps({'title': f'Runde {rnd} Nutzer {i}', 'body': f'Fassung {i}', 'ver': v}).encode()
        gate.wait()
        res.append(s0.req(ONLINE + f'api/note/{nid}', data=data, headers=h, method='POST')[0])

    ts = [threading.Thread(target=one2, args=(i, s0, tok)) for i, (s0, tok) in enumerate(pre)]
    [t.start() for t in ts]
    [t.join() for t in ts]
    rounds2.append(sorted(res))
check('two users at once on a shared folder, 6 rounds: exactly one 200 each, the others 409 or 423',
      all(r.count(200) == 1 and all(x in (200, 409, 423) for x in r) for r in rounds2), str(rounds2))

# --- Input (§4.2 step 1) ---
nid = M['input']
st, _, j = u1.source(nid)
v = j.get('ver', '')
b = disk(U[0], nid)
for name, data in (('no version', {'title': 'x', 'body': 'y'}), ('title not a string', {'title': 5, 'body': 'y', 'ver': v}),
                   ('text not a string', {'title': 'x', 'body': ['y'], 'ver': v}), ('no text', {'title': 'x', 'ver': v}),
                   ('text over 1 MiB', {'title': 'x', 'body': 'y' * (1024 * 1024 + 1), 'ver': v}),
                   ('title over 64 KiB', {'title': 'x' * 65537, 'body': 'y', 'ver': v}), ('version too long', {'title': 'x', 'body': 'y', 'ver': 'v' * 300})):
    st, _, _ = u1.save(nid, data)
    check(f'input {name}: 400', st == 400, str(st))
st, _, _ = u1.save(nid, None, raw=b'{"title": "x", "body": "\xff", "ver": "' + v.encode() + b'"}')
check('input invalid UTF-8 / JSON: 400', st == 400, str(st))
check('refused input changed nothing', disk(U[0], nid) == b)

# --- Sync target with end-to-end encryption: no editing at all ---
st, _, j = u2.source(MD)
check('E2EE target: source 403 e2ee', st == 403 and j.get('reason') == 'e2ee', f'{st} {j}')
b = disk(U[1], MD)
st, _, j = u2.save(MD, {'title': 'x', 'body': 'y', 'ver': 'a:' + sha(b)})
check('E2EE target: save 403', st == 403 and j.get('reason') == 'e2ee', f'{st} {j}')
check('E2EE target: file unchanged', disk(U[1], MD) == b)

# --- Sync folder shared read only (Nextcloud's permissions count) ---
auth = 'Basic ' + __import__('base64').b64encode(f'{U[0]}:{PW[U[0]]}'.encode()).decode()
st, _, b = S().req(NC + '/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json', data=urllib.parse.urlencode(
    {'path': '/Geteilt-Joplin', 'shareType': 0, 'shareWith': U[2], 'permissions': 1}).encode(), headers={'Authorization': auth, 'OCS-APIRequest': 'true'})
check('read-only share setup', st == 200, f'{st} {b[:200]}')
u3 = S(U[2])
st, loc = u3.req(APP + 'settings/online', data=urllib.parse.urlencode({'folder': 'Geteilt-Joplin', 'requesttoken': u3.token()}).encode(), headers={'Origin': NC})[:2]
check('read-only share: folder set', 'n4a-online=saved' in loc.get('Location', ''), str(loc.get('Location')))
st, _, j = u3.source(MD)
check('read-only share: source 403 readonly', st == 403 and j.get('reason') == 'readonly', f'{st} {j}')
b = disk(U[0], MD, 'Geteilt-Joplin')
st, _, j = u3.save(MD, {'title': 'x', 'body': 'y', 'ver': 'a:' + sha(b)})
check('read-only share: save 403', st == 403, f'{st} {j}')
check('read-only share: file unchanged', disk(U[0], MD, 'Geteilt-Joplin') == b)
st, _, _ = u3.source(M['save'])
check("source of another user's note (only in user 1's own target): 404", st == 404, str(st))
cnt = dexec('sh', '-c', f'ls {DATA}/{U[0]}/files/Joplin | wc -l').strip()
st, _, j = u3.save(M['save'], {'title': 'x', 'body': 'y', 'ver': WELL})
check("save of another user's note: 404 (not in user 3's folder, m1), no copy", st == 404, f'{st} {j}')
check("save of another user's note: no file in user 1's target", dexec('sh', '-c', f'ls {DATA}/{U[0]}/files/Joplin | wc -l').strip() == cnt)

# --- Never on shared links: no route writes (§3, §11.3.2) ---
b = disk(U[0], MD)
for m, url in (('PUT', 's/abc'), ('POST', f's/abc/n/{MD}'), ('PUT', f's/abc/n/{MD}'), ('POST', f's/abc/n/{MD}/source'), ('POST', f's/abc/note/{MD}')):
    st, _, _ = S().req(APP + url, data=json.dumps({'title': 'x', 'body': 'y', 'ver': 'a:b'}).encode(), headers={'Content-Type': 'application/json', 'X-Note4ALL': '1'}, method=m)
    check(f'{m} /{url}: 405 (or 404)', st in (404, 405), str(st))
st, _, _ = S().req(APP + 's/abc', data=b'title=x&body=y', method='POST')
check('POST /s/{token} (password form): no edit', st in (200, 400, 403, 404, 429) and disk(U[0], MD) == b, str(st))

# --- Admin switch "allow editing": default on; off = 403 disabled ---
nid = M['off']
occ('config:app:set', 'note4all', 'edit_enabled', '--value=no')
check('switch off: source 403 disabled', settle(lambda: (lambda r: (r[0], r[2].get('reason')))(u1.source(nid)), (403, 'disabled')))
b = disk(U[0], nid)
st, _, j = u1.save(nid, {'title': 'x', 'body': 'y', 'ver': 'a:' + sha(b)})
check('switch off: save 403 disabled', st == 403 and j.get('reason') == 'disabled', f'{st} {j}')
check('switch off: file unchanged', disk(U[0], nid) == b)
occ('config:app:delete', 'note4all', 'edit_enabled')
check('switch back to the default (on): source 200', settle(lambda: u1.source(nid)[0], 200))
adm = S(U[3])
st, _, page = adm.req(NC + '/index.php/settings/admin/note4all')
page = page.decode('utf-8', 'replace')
check('admin page: the switch, on by default', re.search(r'<input[^>]*id="n4a-edit-enabled"[^>]*checked', page) is not None, str(st))
st, h, _ = adm.req(APP + 'settings/edit', data=urllib.parse.urlencode({'requesttoken': adm.token()}).encode(), headers={'Origin': NC})
check('admin saves "off" (checkbox not posted)', st == 303 and occ('config:app:get', 'note4all', 'edit_enabled').strip() == 'no', f'{st} {h.get("Location")}')
st, _, page = adm.req(NC + '/index.php/settings/admin/note4all')
check('admin page shows it off', re.search(r'<input[^>]*id="n4a-edit-enabled"[^>]*checked', page.decode('utf-8', 'replace')) is None)
st, h, _ = adm.req(APP + 'settings/edit', data=urllib.parse.urlencode({'edit_enabled': 'yes', 'requesttoken': adm.token()}).encode(), headers={'Origin': NC})
check('admin saves "on"', st == 303 and occ('config:app:get', 'note4all', 'edit_enabled').strip() == 'yes', f'{st} {h.get("Location")}')
st, _, _ = adm.req(APP + 'settings/edit', data=urllib.parse.urlencode({'edit_enabled': 'no'}).encode(), headers={'Origin': NC})
check('admin save without CSRF token refused', st in (403, 412) and occ('config:app:get', 'note4all', 'edit_enabled').strip() == 'yes', str(st))
st, _, _ = u1.req(APP + 'settings/edit', data=urllib.parse.urlencode({'requesttoken': u1.token()}).encode(), headers={'Origin': NC})
check('a normal user cannot switch it', st in (403, 412) or occ('config:app:get', 'note4all', 'edit_enabled').strip() == 'yes', str(st))
check('a normal user changed nothing', occ('config:app:get', 'note4all', 'edit_enabled').strip() == 'yes')
occ('config:app:delete', 'note4all', 'edit_enabled')
# H3 (critic 0.4): whether Nextcloud keeps earlier file versions (app Versions), the safety net of the last milliseconds
st, _, page = adm.req(NC + '/index.php/settings/admin/note4all')
page = page.decode('utf-8', 'replace')
m = re.search(r'<p[^>]*id="n4a-versions"[^>]*data-on="([01])"', page)
check('admin page: file versions shown as on', m is not None and m.group(1) == '1', page[page.find('n4a-versions') - 80:][:300] if 'n4a-versions' in page else 'missing')
st, _, op = u1.req(ONLINE)
check('online page: file versions on for the user', 'data-versions="1"' in op.decode('utf-8', 'replace'))
was_on = 'files_versions' in occ('app:list', '--enabled')
occ('app:disable', 'files_versions')
try:
    def admin_versions():
        page = adm.req(NC + '/index.php/settings/admin/note4all')[2].decode('utf-8', 'replace')
        m = re.search(r'<p[^>]*id="n4a-versions"[^>]*data-on="([01])"', page)
        return m is not None and m.group(1) == '0' and 'n4a-warn' in page[m.start():m.start() + 300]
    check('admin page: file versions off shown, with a warning', settle(admin_versions, True))
    check('online page: file versions off for the user', settle(lambda: 'data-versions="0"' in u1.req(ONLINE)[2].decode('utf-8', 'replace'), True))
finally:
    if was_on:
        occ('app:enable', 'files_versions')

# --- Home screen web app (PWA stage 1): manifest and icons without login, no user data ---
st, h, b = S().req(ONLINE + 'manifest.webmanifest')
check('manifest without login: 200, application/manifest+json, no-store', st == 200 and h.get('Content-Type', '').startswith('application/manifest+json')
      and 'no-store' in h.get('Cache-Control', ''), f"{st} {h.get('Content-Type')}")
check('manifest: no user name in it', U[0] not in b.decode('utf-8', 'replace'))
mf = json.loads(b)
check('manifest (0.5 D2): home screen shortcut "New note" to the online view #new', [x.get('url') for x in mf.get('shortcuts', [])] == [ONLINE + '#new'], mf.get('shortcuts'))
check('manifest (0.5 D2): share target = the online view by GET (title, text, url; nothing is saved without the user)',
      mf.get('share_target') == {'action': ONLINE, 'method': 'GET', 'enctype': 'application/x-www-form-urlencoded', 'params': {'title': 'st_title', 'text': 'st_text', 'url': 'st_url'}}, mf.get('share_target'))
for name in ('192.png', '512.png', 'maskable-512.png', 'apple-180.png'):
    st, h, b = S().req(ONLINE + 'icon/' + name)
    check(f'icon {name} without login: 200 image/png', st == 200 and h.get('Content-Type', '').startswith('image/png') and b[:4] == b'\x89PNG', f"{st} {h.get('Content-Type')}")
st2, _, _ = S().req(ONLINE + 'icon/64.png')
check('icon: only the four names', st2 == 404, str(st2))

# --- Test features: admin switch (off by default) + per-user opt-in; off = the server's test routes answer 404 ---
ROUTES = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '../../app/note4all/appinfo/routes.php')).read()
TEST_ROUTES = re.findall(r"\['name' => '(test#\w+)', 'url' => '([^']+)', 'verb' => '(GET|POST)'", ROUTES)
check('test routes: the gate probe test#ping exists (a test of the gate itself, no feature)', ('test#ping', '/online/api/test/ping', 'GET') in TEST_ROUTES, str(TEST_ROUTES))
check('test routes: all below /online/api/test/', TEST_ROUTES != [] and all(u.startswith('/online/api/test/') for _, u, _ in TEST_ROUTES), str(TEST_ROUTES))


def test_call(sess, url, verb):
    u = APP + url.lstrip('/').replace('{id}', '0' * 32)
    h = {'X-Note4ALL': '1', 'Sec-Fetch-Site': 'same-origin'}
    if verb == 'POST':
        h.update({'Content-Type': 'application/json', 'requesttoken': sess.token()})
        return sess.req(u, data=b'{}', headers=h, method='POST')[0]
    return sess.req(u, headers=h)[0]


def gate_checks(state, want_open):
    """Every test route: 404 while closed (not 403: as if it did not exist), a non-404 answer while open."""
    for name, url, verb in TEST_ROUTES:
        if want_open:
            check(f'test features {state}: {name} answers', settle(lambda: test_call(u1, url, verb) != 404, True), name)
        else:
            check(f'test features {state}: {name} 404', settle(lambda: test_call(u1, url, verb), 404), name)
            check(f'test features {state}: {name} 404 without login too', test_call(S(), url, verb) in (401, 404), name)


page_html = lambda: u1.req(ONLINE)[2].decode('utf-8', 'replace')
check('test features: off by default (admin), page says so', 'data-test="0"' in page_html())
gate_checks('off (default)', False)
occ('user:setting', U[0], 'note4all', 'test_features', 'on')
gate_checks('user opted in, admin off', False)
occ('config:app:set', 'note4all', 'test_features', '--value=yes')
gate_checks('admin on, user opted in', True)
check('test features on: page says so', settle(lambda: 'data-test="1"' in page_html(), True))
occ('user:setting', '--delete', U[0], 'note4all', 'test_features')
gate_checks('admin on, user not opted in', False)
check('test features, user not opted in: page says off', 'data-test="0"' in page_html())
# the admin page: switch, off by default, saved by the form; the personal page: opt-in only when the admin allows it
occ('config:app:delete', 'note4all', 'test_features')
admin_page = lambda: adm.req(NC + '/index.php/settings/admin/note4all')[2].decode('utf-8', 'replace')
check('admin page: switch "test features", off by default', settle(lambda: re.search(r'<input[^>]*id="n4a-test-enabled"', p := admin_page()) is not None
      and re.search(r'<input[^>]*id="n4a-test-enabled"[^>]*checked', p) is None, True))
st, h, _ = adm.req(APP + 'settings/test', data=urllib.parse.urlencode({'test_features': 'yes', 'requesttoken': adm.token()}).encode(), headers={'Origin': NC})
check('admin saves test features on', st == 303 and occ('config:app:get', 'note4all', 'test_features').strip() == 'yes', f'{st} {h.get("Location")}')
st, _, _ = u1.req(APP + 'settings/test', data=urllib.parse.urlencode({'requesttoken': u1.token()}).encode(), headers={'Origin': NC})
check('a normal user cannot switch the admin setting', occ('config:app:get', 'note4all', 'test_features').strip() == 'yes', str(st))
pp = lambda: u1.req(NC + '/index.php/settings/user/note4all')[2].decode('utf-8', 'replace')
check('personal page: opt-in box, off', settle(lambda: re.search(r'<input[^>]*id="n4a-test-optin"', pp()) is not None, True)
      and re.search(r'<input[^>]*id="n4a-test-optin"[^>]*checked', pp()) is None)
st, h, _ = u1.req(APP + 'settings/test/optin', data=urllib.parse.urlencode({'test_features': 'on', 'requesttoken': u1.token()}).encode(), headers={'Origin': NC})
check('user opts in on the personal page', st == 303 and occ('user:setting', U[0], 'note4all', 'test_features').strip() == 'on', f'{st} {h.get("Location")}')
gate_checks('both on (by the forms)', True)
st, h, _ = u1.req(APP + 'settings/test/optin', data=urllib.parse.urlencode({'requesttoken': u1.token()}).encode(), headers={'Origin': NC})
check('user opts out again', st == 303 and 'on' not in occ('user:setting', U[0], 'note4all', 'test_features'), f'{st}')
occ('config:app:delete', 'note4all', 'test_features')
check('admin off: personal page has no opt-in box, says why', settle(lambda: 'id="n4a-test-optin"' not in pp() and 'id="n4a-test-off"' in pp(), True))
gate_checks('back to the default', False)

# --- Never on the notes address (§3): 404, also with the session cookie ---
nid = M['share']
occ('config:app:set', 'note4all', 'test_insecure', '--value=yes')
occ('config:app:set', 'note4all', 'notes_origin', '--value=' + NC)
try:
    check('notes address config active', settle(lambda: u1.source(nid)[0], 404))
    st, _, _ = S().req(ONLINE + 'manifest.webmanifest')
    check('web app manifest on the notes address: 404', st == 404, str(st))
    st, _, _ = S().req(ONLINE + 'icon/192.png')
    check('web app icon on the notes address: 404', st == 404, str(st))
    b = disk(U[0], nid)
    st, _, _ = u1.save(nid, {'title': 'x', 'body': 'y', 'ver': 'a:' + sha(b)})
    check('save on the notes address refused (404, or CSRF 412)', st in (404, 412), str(st))
    check('notes address: file unchanged', disk(U[0], nid) == b)
    occ('config:app:set', 'note4all', 'test_features', '--value=yes')
    occ('user:setting', U[0], 'note4all', 'test_features', 'on')
    for name, url, verb in TEST_ROUTES:
        check(f'notes address: test route {name} 404 even when switched on', test_call(u1, url, verb) in (404, 412), name)
finally:
    occ('config:app:delete', 'note4all', 'test_features')
    occ('user:setting', '--delete', U[0], 'note4all', 'test_features')
    occ('config:app:delete', 'note4all', 'notes_origin')
    occ('config:app:delete', 'note4all', 'test_insecure')
    settle(lambda: u1.source(nid)[0], 200)

print(f'{checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
