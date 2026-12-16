#!/usr/bin/env python3
"""Checks a signed App Store archive independently of Nextcloud's own code.

Usage: verify-package.py <note4all-X.Y.Z.tar.gz> <archive signature, base64> <certificate> <X.Y.Z>

Checks:
- archive: only regular files and folders, all under exactly one top folder note4all/, no .git, no development
  files (release/dev-files.re), size <= 20 MB (N4A_MAX_BYTES overrides it for tests);
  note4all/appinfo/info.xml with <id>note4all</id> and <version>X.Y.Z</version>;
- archive signature: `openssl dgst -sha512 -sign` (RSA PKCS#1 v1.5, SHA-512) by the certificate's key;
- app signature appinfo/signature.json (as `occ integrity:sign-app` writes it): certificate CN = note4all and the
  same public key as the given certificate; RSA-PSS signature (MGF1 SHA-512, salt length 0, message hash SHA-1:
  phpseclib's default, as Nextcloud's Checker verifies it) over the JSON of the sorted hashes; every file of the
  app has exactly its listed SHA-512, no file is missing, none is extra (except the names Nextcloud skips).
Exit 0 = all checks pass; otherwise each failed check is printed.
"""
import base64, hashlib, io, json, os, re, sys, tarfile
from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import padding
from cryptography.x509.oid import NameOID

MAX = int(os.environ.get('N4A_MAX_BYTES', '20000000'))  # App Store limit; smaller only in tests
DEV = re.compile(open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'dev-files.re')).read().strip())
# Files Nextcloud's integrity check does not hash (lib/private/IntegrityCheck/Iterator/ExcludeFileByNameFilterIterator.php).
SKIPPED = {'.DS_Store', '.directory', '.rnd', '.webapp', 'Thumbs.db', 'nextcloud-init-sync.lock'}


def main(archive, sigfile, certfile, version):
    errors = []
    err = errors.append
    data = open(archive, 'rb').read()
    if len(data) > MAX:
        err(f'archive {len(data)} bytes, over {MAX}')
    cert = x509.load_pem_x509_certificate(open(certfile, 'rb').read())
    pub = cert.public_key()
    try:
        pub.verify(base64.b64decode(open(sigfile).read().strip()), data, padding.PKCS1v15(), hashes.SHA512())
    except Exception:  # noqa: BLE001
        err('archive signature does not verify with the certificate')
    files = {}
    with tarfile.open(fileobj=io.BytesIO(data), mode='r:gz') as t:
        for m in t.getmembers():
            n = m.name[2:] if m.name.startswith('./') else m.name
            if m.isdir():
                continue
            if not m.isfile():
                err(f'not a regular file: {n}')
                continue
            if n.startswith('/') or '..' in n.split('/') or not n.startswith('note4all/'):
                err(f'outside note4all/: {n}')
                continue
            if '/.git/' in n or n.endswith('/.git'):
                err(f'.git in archive: {n}')
            elif DEV.search('./' + n[len('note4all/'):]):
                err(f"development file in archive: {n[len('note4all/'):]}")
            files[n[len('note4all/'):]] = t.extractfile(m).read()
    info = files.get('appinfo/info.xml', b'').decode('utf-8', 'replace')
    if '<id>note4all</id>' not in info:
        err('appinfo/info.xml missing or id is not note4all')
    vm = re.search(r'<version>([^<]+)</version>', info)
    if not vm or vm.group(1) != version:
        err(f'info.xml version {vm.group(1) if vm else None} is not {version}')
    sj = files.get('appinfo/signature.json')
    if sj is None:
        err('appinfo/signature.json missing (app not signed)')
    else:
        s = json.loads(sj)
        c2 = x509.load_pem_x509_certificate(s['certificate'].encode())
        cn = c2.subject.get_attributes_for_oid(NameOID.COMMON_NAME)
        if not cn or cn[0].value != 'note4all':
            err(f'signature.json certificate CN is {cn[0].value if cn else None}, not note4all')
        spki = serialization.Encoding.PEM, serialization.PublicFormat.SubjectPublicKeyInfo
        if c2.public_key().public_bytes(*spki) != pub.public_bytes(*spki):
            err('signature.json certificate is not the given certificate')
        h = dict(sorted(s['hashes'].items()))
        msg = json.dumps(h, separators=(',', ':')).replace('/', '\\/').encode()
        try:
            c2.public_key().verify(base64.b64decode(s['signature']), msg,
                                   padding.PSS(mgf=padding.MGF1(hashes.SHA512()), salt_length=0), hashes.SHA1())
        except Exception:  # noqa: BLE001
            err('signature.json signature does not verify')
        for f, content in sorted(files.items()):
            if f == 'appinfo/signature.json' or f.split('/')[-1] in SKIPPED:
                continue
            if f not in h:
                err(f'file not in signature.json: {f}')
            elif hashlib.sha512(content).hexdigest() != h.get(f):
                err(f'file changed after signing: {f}')
        for f in h:
            if f not in files:
                err(f'signed file missing: {f}')
    for e in errors:
        print('FAIL', e)
    if not errors:
        print(f'verify-package: {archive} ok ({len(files)} files, {len(data)} bytes, version {version})')
    return 1 if errors else 0


if __name__ == '__main__':
    if len(sys.argv) != 5:
        sys.exit(__doc__)
    sys.exit(main(*sys.argv[1:]))
