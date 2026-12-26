#!/usr/bin/env python3
"""HTTP checks of location and photo data on shared links (0.5, and) against a test container prepared
by check-share.sh (environment: NC, CONTAINER, HELPER, GW, USER_1/PASS_1, USER_2/PASS_2):
- a link without "share location data" (the default) delivers JPEG, PNG, WebP and GIF attachments cleaned: exactly
  what ImageMeta::strip makes of the file (unit-tested in unit-image.php), none of the test data left;
- a TIFF (location data that cannot be removed here) and videos (MP4, MOV: phones write the place into them) are
  withheld (403 with a reason), not sent;
- a (signed) PDF, a file declared as an image that is a PDF, and any other file: byte for byte the file;
- with "share location data" on: every attachment byte for byte as it is (TIFF too); off again: cleaned again;
- the owner's own online view still gets the original; the files in the sync folder stay unchanged (SHA-256 before
  and after).
Adds a notebook "Fotos" with one note and its attachments to user 1's sync folder and removes it at the end.
Exit code 0 = all pass."""
import hashlib, http.cookiejar, json, os, re, subprocess, sys, tempfile, urllib.error, urllib.parse, urllib.request

NC, C, HELPER, GW = (os.environ[k] for k in ('NC', 'CONTAINER', 'HELPER', 'GW'))
U1 = os.environ['USER_1']
PW = {U1: os.environ['PASS_1']}
API = NC + '/index.php/apps/note4all/online/api/shares'
ROOT = os.path.dirname(os.path.abspath(__file__)) + '/../..'
FIX = ROOT + '/tests/share/fixtures/geo'
T = '2026-12-25T10:00:00.000Z'
FOTOS, NOTE = 'ab' * 15 + 'c1', 'ab' * 15 + 'c2'
NEEDLES = [b'SecretCam', b'Geo42', b'xmpsecret', b'IptcSecretCity', b'ComSecret', b'PngTextSecret', b'GPS', b'xmpmeta']
fails = checks = 0


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'))
    if not ok:
        fails += 1


def occ(*args):
    return subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', 'occ', *args], capture_output=True, text=True).stdout


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


class S:
    def __init__(self, user=None):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())
        if user:
            page = self.req(NC + '/index.php/login')[2].decode()
            tok = re.search(r'data-requesttoken="([^"]+)"', page).group(1)
            st, h, _ = self.req(NC + '/index.php/login', data=urllib.parse.urlencode({'user': user, 'password': PW[user], 'requesttoken': tok}).encode(),
                                headers={'Origin': NC})
            assert st == 303 and 'login' not in h.get('Location', ''), (user, st)

    def req(self, url, data=None, headers=None, method=None):
        r = urllib.request.Request(url, data=data, headers=headers or {}, method=method)
        try:
            with self.op.open(r, timeout=120) as resp:
                return resp.status, resp.headers, resp.read()
        except urllib.error.HTTPError as e:
            return e.code, e.headers, e.read()

    def post(self, sub='', body=None):
        tok = json.loads(self.req(NC + '/index.php/csrftoken')[2])['token']
        st, _, b = self.req(API + sub, data=json.dumps(body or {}).encode(), method='POST',
                            headers={'Content-Type': 'application/json', 'Origin': NC, 'Sec-Fetch-Site': 'same-origin', 'X-Note4ALL': '1', 'requesttoken': tok})
        try:
            return st, json.loads(b)
        except ValueError:
            return st, b


def meta(id_, title, mime, ext, size):
    return (f"{title}\n\nid: {id_}\nmime: {mime}\nfilename: {title}\ncreated_time: {T}\nupdated_time: {T}\nuser_created_time: {T}\n"
            f"user_updated_time: {T}\nfile_extension: {ext}\nencryption_cipher_text: \nencryption_applied: 0\n"
            f"encryption_blob_encrypted: 0\nsize: {size}\nis_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: \n"
            f"blob_updated_time: 0\nocr_text: \nocr_details: \nocr_status: 0\nocr_error: \ntype_: 4")


# A PDF with a signature dictionary (/ByteRange, /Contents): any changed byte would break a real signature.
PDF = (b'%PDF-1.7\n%\xe2\xe3\xcf\xd3\n1 0 obj <</Type/Catalog/Pages 2 0 R>> endobj\n'
       b'2 0 obj <</Type/Pages/Kids[]/Count 0>> endobj\n3 0 obj <</Type/Sig/Filter/Adobe.PPKLite/SubFilter/ETSI.CAdES.detached'
       b'/ByteRange[0 200 300 100]/Contents<3082' + b'ab' * 64 + b'>/M(D:20261225100000Z)/Location(GPS 52.5 13.3)>> endobj\n'
       b'\xff\xd8\xff\xe1 not a JPEG inside a PDF\ntrailer <</Root 1 0 R>>\n%%EOF\n')
files = [  # (id, file name, declared mime, ext, bytes, expected: clean | same | withheld)
    ('ab' * 15 + 'd1', 'photo.jpg', 'image/jpeg', 'jpg', open(FIX + '/geo.jpg', 'rb').read(), 'clean'),
    ('ab' * 15 + 'd2', 'shot.png', 'image/png', 'png', open(FIX + '/geo.png', 'rb').read(), 'clean'),
    ('ab' * 15 + 'd3', 'pic.webp', 'image/webp', 'webp', open(FIX + '/geo.webp', 'rb').read(), 'clean'),
    ('ab' * 15 + 'd4', 'anim.gif', 'image/gif', 'gif', open(FIX + '/geo.gif', 'rb').read(), 'clean'),
    ('ab' * 15 + 'd5', 'scan.tif', 'image/tiff', 'tif', open(FIX + '/geo.tif', 'rb').read(), 'withheld'),
    ('ab' * 15 + 'd6', 'contract-signed.pdf', 'application/pdf', 'pdf', PDF, 'same'),
    ('ab' * 15 + 'd7', 'not-a-png.png', 'image/png', 'png', PDF, 'same'),
    ('ab' * 15 + 'd8', 'data.bin', 'application/octet-stream', 'bin', b'GPS ' + os.urandom(3000), 'same'),
    # videos carry the place (phones), not cleaned here: withheld while off (0.5), byte for byte when on
    ('ab' * 15 + 'db', 'clip.mp4', 'video/mp4', 'mp4', b'\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom' + b'\x00\x00\x00\x08free' + os.urandom(2000), 'withheld'),
    ('ab' * 15 + 'dc', 'IMG_0001.MOV', 'video/quicktime', 'mov', b'\x00\x00\x00\x14ftypqt  \x00\x00\x00\x00qt  ' + b'\x00\x00\x00\x08wide' + os.urandom(2000), 'withheld'),
    ('ab' * 15 + 'd9', 'photo-as-bin.dat', 'application/octet-stream', 'dat', open(FIX + '/geo-prog.jpg', 'rb').read(), 'clean'),
    # over ImageMeta::MAX_CLEAN (20 MiB; not read into memory on a public link): withheld while off, as stored when on
    ('ab' * 15 + 'da', 'huge.jpg', 'image/jpeg', 'jpg', open(FIX + '/geo.jpg', 'rb').read() + b'\0' * (20 * 1024 * 1024), 'withheld'),
]

data_dir = occ('config:system:get', 'datadirectory').strip()
sync = f'{data_dir}/{U1}/files/Joplin'
tmp = tempfile.mkdtemp()
os.makedirs(tmp + '/.resource')
body = 'Pictures and files.\n\n' + '\n\n'.join((f'![{n}](:/{i})' if m.startswith('image/') else f'[{n}](:/{i})') for i, n, m, *_ in files)
open(f'{tmp}/{FOTOS}.md', 'w').write(
    f"Fotos\n\nid: {FOTOS}\ncreated_time: {T}\nupdated_time: {T}\nuser_created_time: {T}\nuser_updated_time: {T}\n"
    f"encryption_cipher_text: \nencryption_applied: 0\nparent_id: \nis_shared: 0\nshare_id: \nmaster_key_id: \n"
    f"icon: \nuser_data: \ndeleted_time: 0\ntype_: 2")
open(f'{tmp}/{NOTE}.md', 'w').write(
    f"Urlaubsbilder\n\n{body}\n\nid: {NOTE}\nparent_id: {FOTOS}\ncreated_time: {T}\nupdated_time: {T}\nis_conflict: 0\n"
    f"is_todo: 0\ntodo_due: 0\ntodo_completed: 0\nuser_created_time: {T}\nuser_updated_time: {T}\n"
    f"encryption_cipher_text: \nencryption_applied: 0\nmarkup_language: 1\nis_shared: 0\nshare_id: \n"
    f"conflict_original_id: \nmaster_key_id: \nuser_data: \ndeleted_time: 0\ntype_: 1")
for i, n, m, ext, b, _ in files:
    open(f'{tmp}/{i}.md', 'w').write(meta(i, n, m, ext, len(b)))
    open(f'{tmp}/.resource/{i}', 'wb').write(b)
names = [f'{FOTOS}.md', f'{NOTE}.md'] + [f'{i}.md' for i, *_ in files] + [f'.resource/{i}' for i, *_ in files]


def put():
    for n in names:
        subprocess.run(['docker', 'cp', '-q', f'{tmp}/{n}', f'{C}:{sync}/{n}'], check=True)
    subprocess.run(['docker', 'exec', C, 'chown', '-R', 'www-data:www-data', sync], check=True)
    occ('files:scan', '--path', f'/{U1}/files/Joplin')


def remove():
    subprocess.run(['docker', 'exec', C, 'rm', '-f', *[f'{sync}/{n}' for n in names]])
    occ('files:scan', '--path', f'/{U1}/files/Joplin')


def sums():
    out = subprocess.run(['docker', 'exec', C, 'sh', '-c', 'cd ' + sync + ' && sha256sum *.md .resource/*'], capture_output=True, text=True).stdout
    return out


def expected_clean(b):
    """What ImageMeta::strip makes of the bytes (host PHP, the app's own file)."""
    code = ('require $argv[1]; $o = OCA\\Note4All\\Online\\ImageMeta::strip(file_get_contents("php://stdin")); '
            'echo $o === null ? "NULL" : base64_encode($o);')
    out = subprocess.run(['php', '-r', code, ROOT + '/app/note4all/lib/Online/ImageMeta.php'], input=b, capture_output=True).stdout
    return None if out == b'NULL' else __import__('base64').b64decode(out)


try:
    put()
    u1 = S(U1)
    before = sums()
    # the owner's own online view: the original
    st, _, b = u1.req(NC + '/index.php/apps/note4all/online/res/' + files[0][0], headers={'Sec-Fetch-Site': 'same-origin', 'Sec-Fetch-Dest': 'image'})
    check('owner\'s online view: the original photo (with its data)', st == 200 and b == files[0][4], f'{st} {len(b)}')
    st, r = u1.post(body={'kind': 'note', 'item': NOTE, 'days': 3})
    check('note link with pictures: created, location data off by default', st == 200 and r['share'].get('geo') is False, f'{st} {str(r)[:200]}')
    sid, url = (r['share']['id'], r['url']) if st == 200 else (0, '')
    st, _, page = S().req(url)
    refs = re.findall(r'/s/[A-Za-z0-9]{43}/r/([0-9a-f]{16})', page.decode('utf-8', 'replace'))
    refs = list(dict.fromkeys(refs))
    check('shared page: one reference per attachment', st == 200 and len(refs) == len(files), f'{st} {len(refs)}')

    def fetch(ref):
        st, h, b = S().req(url + '/r/' + ref)
        return st, h, b

    def round_(label, geo):
        for (i, n, m, ext, orig, want), ref in zip(files, refs):
            st, h, b = fetch(ref)
            if geo or want == 'same':
                check(f'{label}: {n}: byte for byte the file', st == 200 and b == orig and hashlib.sha256(b).digest() == hashlib.sha256(orig).digest(),
                      f'{st} {len(b)} vs {len(orig)}')
            elif want == 'clean':
                exp = expected_clean(orig)
                leak = [x for x in NEEDLES if x in b]
                check(f'{label}: {n}: cleaned copy (= ImageMeta::strip)', st == 200 and exp is not None and b == exp, f'{st} {len(b)}')
                check(f'{label}: {n}: no location or photo data', st == 200 and not leak, str(leak))
                check(f'{label}: {n}: Content-Length of the cleaned copy', h.get('Content-Length') == str(len(b)), str(h.get('Content-Length')))
            else:
                check(f'{label}: {n}: withheld (403, reason), not sent', st == 403 and orig[:8] not in b and b'location data' in b, f'{st} {b[:120]}')
            occ('security:bruteforce:reset', GW)

    if refs:
        round_('location data off', False)
        st, r = u1.post(f'/{sid}', body={'geo': True})
        check('owner switches "share location data" on', st == 200 and r['share'].get('geo') is True, f'{st} {str(r)[:200]}')
        round_('location data on', True)
        st, r = u1.post(f'/{sid}', body={'geo': False})
        round_('location data off again', False)
        # critic 0.5 E3 L2: the cleaned copies are cached per link (app data sharecache-<link id>), not made on each request
        appdata = subprocess.run(['docker', 'exec', C, 'sh', '-c', f'ls -d {data_dir}/appdata_*/note4all'], capture_output=True, text=True).stdout.strip()
        cdir = f'{appdata}/sharecache-{sid}'

        def entries(d):
            out = subprocess.run(['docker', 'exec', C, 'sh', '-c', f'ls -1 {d} 2>/dev/null'], capture_output=True, text=True).stdout.split()
            return out
        n_clean = sum(1 for f in files if f[5] == 'clean' and len(f[4]) <= 20 * 1024 * 1024)
        check('cache: one cleaned copy per cleaned picture of this link', len(entries(cdir)) == n_clean, f'{entries(cdir)} want {n_clean}')
        # the cache is what is served: its entries changed on the disk come back as they are (only to show it is used)
        subprocess.run(['docker', 'exec', C, 'sh', '-c', f'for f in {cdir}/*; do printf CACHED > "$f"; done'], check=True)
        jpg_ref = refs[0]
        st, _, b = fetch(jpg_ref)
        check('cache: a second request is served from the cached copy (not cleaned again)', st == 200 and b == b'CACHED', f'{st} {b[:20]}')
        # another link to the same note: its own cache, never the copies of the first link
        st, r2 = u1.post(body={'kind': 'note', 'item': NOTE, 'days': 3})
        sid2, url2 = (r2['share']['id'], r2['url']) if st == 200 else (0, '')
        st, _, page2 = S().req(url2)
        refs2 = list(dict.fromkeys(re.findall(r'/s/[A-Za-z0-9]{43}/r/([0-9a-f]{16})', page2.decode('utf-8', 'replace'))))
        st, _, b = S().req(url2 + '/r/' + refs2[0]) if refs2 else (0, None, b'')
        check('cache: another link to the same picture never gets the first link\'s copy', st == 200 and b == expected_clean(files[0][4]), f'{st} {b[:20]}')
        check('cache: the other link has a folder of its own', len(entries(f'{appdata}/sharecache-{sid2}')) == 1, entries(f'{appdata}/sharecache-{sid2}'))
        # a changed file (new ETag) is cleaned again, never the copy of the old version
        subprocess.run(['docker', 'exec', C, 'touch', '-d', '2027-01-01 10:00', f'{sync}/.resource/{files[0][0]}'], check=True)
        occ('files:scan', '--path', f'/{U1}/files/Joplin/.resource')
        st, _, b = fetch(jpg_ref)
        check('cache: a changed file is cleaned again (key has the ETag), not the cached copy', st == 200 and b == expected_clean(files[0][4]), f'{st} {b[:20]}')
        occ('security:bruteforce:reset', GW)
        u1.post(f'/{sid2}/revoke')
        check('cache: revoking a link removes its cached copies', entries(f'{appdata}/sharecache-{sid2}') == [] and len(entries(cdir)) > 0,
              f'{entries(appdata + "/sharecache-" + str(sid2))} {entries(cdir)}')
        # the daily purge (critic 0.5 E3b L5): copies of a deactivated link go, and copies older than 7 days
        JOB = 'OCA\\Note4All\\BackgroundJob\\PurgeShares'

        def purge():
            jobs = json.loads(occ('background-job:list', '-c', JOB, '--output=json') or '[]')
            if jobs:
                occ('background-job:execute', '--force-execute', str(jobs[0]['id']))
            return bool(jobs)
        u1.post(f'/{sid}', body={'active': False})
        ran = purge()
        check('cache: the daily purge removes the copies of a deactivated link', ran and entries(cdir) == [], f'{ran} {entries(cdir)}')
        u1.post(f'/{sid}', body={'active': True})
        for ref in refs[:4]:
            fetch(ref)
        have = entries(cdir)
        if have:
            subprocess.run(['docker', 'exec', C, 'touch', '-d', '10 days ago', f'{cdir}/{have[0]}'], check=True)
            occ('files:scan-app-data', 'note4all')  # Nextcloud's file cache keeps the times: let it see the older one
        purge()
        left = entries(cdir)
        check('cache: the daily purge removes copies older than 7 days, keeps the others', len(have) >= 2 and have[0] not in left and set(left) == set(have[1:]), f'{have} {left}')
        occ('security:bruteforce:reset', GW)
    check('sync folder files unchanged (SHA-256 before and after)', before != '' and sums() == before)
    if sid:
        u1.post(f'/{sid}/revoke')
        check('cache: revoked, no cached copies of the link left', not subprocess.run(['docker', 'exec', C, 'sh', '-c', f'ls -d {data_dir}/appdata_*/note4all/sharecache-{sid} 2>/dev/null'],
                                                                              capture_output=True, text=True).stdout.strip())
finally:
    remove()
    occ('security:bruteforce:reset', GW)
print(f'share geo: {checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
