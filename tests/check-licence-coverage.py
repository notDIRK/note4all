#!/usr/bin/env python3
"""Every shipped plugin asset, font and wasm file has a source with a licence in the licence list.

Usage: check-licence-coverage.py [--banners DIR] <webapp-files.txt> <bundled-files.json> <THIRD-PARTY-LICENSES.md>

- each file of the build list under pluginAssets/ or ending in .ttf/.woff/.woff2/.wasm matches an entry of
  bundled-files.json;
- each entry matches at least one shipped file (a stale entry means the build changed);
- the entry's package is in the licence list ("## Packages", or a Joplin package named in the Joplin line);
- the entry is in the "## Bundled files" section of the list, with its own licence when it has one;
- with --banners DIR: every licence comment (/*...*/) in DIR/*.LICENSE.txt matches an entry of "banners" in
  bundled-files.json whose package (or vendored code) is in the list.
"""
import fnmatch, glob, json, os, re, sys

SHIPPED = re.compile(r'^pluginAssets/|\.(ttf|woff2?|wasm)$')


def main(files_txt, cfg_path, list_path, banners_dir=None):
    errs = []
    files = [l.strip() for l in open(files_txt) if l.strip()]
    cfg = json.load(open(cfg_path))
    entries = cfg.get('files', [])
    text = open(list_path, encoding='utf-8').read()
    pk_section = text.split('## Packages', 1)[1].split('\n## ', 1)[0] if '## Packages' in text else ''
    listed = {m.group(1) for m in re.finditer(r'^- ((?:@[^/\s]+/)?[^@\s]+)@', pk_section, flags=re.M)}
    jm = re.search(r'Joplin packages in the web app: ([^\n]*)', text)
    joplin = set(jm.group(1).rstrip('.').split(', ')) if jm else set()
    bundled = text.split('## Bundled files', 1)[1].split('\n## ', 1)[0] if '## Bundled files' in text else ''
    for f in files:
        if SHIPPED.search(f) and not any(fnmatch.fnmatchcase(f, e['match']) for e in entries):
            errs.append(f'{f}: shipped, but no source in bundled-files.json')
    for e in entries:
        if not any(fnmatch.fnmatchcase(f, e['match']) for f in files):
            errs.append(f"{e['match']}: in bundled-files.json, but no shipped file matches (build changed?)")
        if e['package'] not in listed and e['package'] not in joplin:
            errs.append(f"{e['match']}: package {e['package']} not in the licence list")
        line = next((l for l in bundled.splitlines() if l.startswith(f"- `{e['match']}`")), None)
        if line is None:
            errs.append(f"{e['match']}: not in the section Bundled files of the licence list")
        elif e.get('license') and f"**{e['license']}**" not in line:
            errs.append(f"{e['match']}: licence {e['license']} not named in the licence list")
    for v in cfg.get('vendored', []):
        if f"### {v['name']}" not in text:
            errs.append(f"vendored {v['name']}: not in the licence list")
    if banners_dir:
        bmap = {k: v for k, v in cfg.get('banners', {}).items() if not k.startswith('_')}
        for f in sorted(glob.glob(os.path.join(banners_dir, '*.LICENSE.txt'))):
            for b in re.findall(r'/\*.*?\*/', open(f, encoding='utf-8').read(), flags=re.S):
                hit = next((v for k, v in bmap.items() if k in b), None)
                first = ' '.join(b.split())[:80]
                if hit is None:
                    errs.append(f'{os.path.basename(f)}: licence banner without source in bundled-files.json: {first}')
                elif hit.startswith('vendored:'):
                    if f"### {hit[len('vendored:'):]}" not in text:
                        errs.append(f'{os.path.basename(f)}: vendored {hit} not in the licence list')
                elif hit not in listed:
                    errs.append(f'{os.path.basename(f)}: package {hit} of a licence banner not in the licence list')
    for e in errs:
        print('FAIL', e)
    if not errs:
        print(f'licence coverage: ok ({sum(1 for f in files if SHIPPED.search(f))} shipped asset files, {len(entries)} sources)')
    return 1 if errs else 0


if __name__ == '__main__':
    a = sys.argv[1:]
    bd = None
    if a[:1] == ['--banners']:
        bd, a = a[1], a[2:]
    sys.exit(main(*a[:3], banners_dir=bd))
