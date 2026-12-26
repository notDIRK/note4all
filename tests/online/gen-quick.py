#!/usr/bin/env python3
"""Synthetic sync target for the browser test of B11 0.6 (tests/online/check-quick-browser.js): the data of gen-write.py
(Projekt › Sub › Tief, Privat, four notes) plus a notebook in Joplin's trash (Alt) and an encrypted notebook, neither of
which may become the default notebook. Usage: gen-quick.py DIR MANIFEST
"""
import importlib.util, json, os, sys

spec = importlib.util.spec_from_file_location('gen_write', os.path.join(os.path.dirname(os.path.abspath(__file__)), 'gen-write.py'))
gw = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gw)

X, E = 'a5' * 16, 'a6' * 16      # trashed notebook "Alt", encrypted notebook


def gen(out, manifest):
    gw.gen(out, manifest)
    w = lambda i, s: open(f'{out}/{i}.md', 'w', encoding='utf-8').write(s)
    w(X, gw.folder(X, 'Alt').replace('deleted_time: 0', 'deleted_time: 1766224800000'))
    # an encrypted item: props only (no title line), as Joplin's serializeForSync() writes it
    w(E, gw.meta({'id': E, 'encryption_cipher_text': 'JED01000022' + 'ab' * 40, 'encryption_applied': '1',
                  'updated_time': gw.T0, 'user_updated_time': gw.T0, 'type_': '2'}))
    m = json.load(open(manifest))
    m.update({'X': X, 'E': E})
    json.dump(m, open(manifest, 'w'))


if __name__ == '__main__':
    gen(sys.argv[1], sys.argv[2])
