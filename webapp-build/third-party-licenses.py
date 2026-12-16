#!/usr/bin/env python3
"""Licence list of the third-party packages in the Joplin web app (webapp-build/THIRD-PARTY-LICENSES.md).

Usage: third-party-licenses.py [--offline] [--extra FILE.json] [--cache FILE.json] [--files bundled-files.json]
                               <joplin checkout> <output.md>

Input is the upstream Joplin source at the commit the web app is built from; only these files are read:
yarn.lock, package.json, packages/*/package.json and readme/licenses.md (upstream's own licence report with the
licence texts). Nothing is installed and no package code runs.

1. Packages: every package the web app build can contain = the dependency closure in yarn.lock of
   packages/app-mobile "dependencies", plus the devDependencies its webpack build bundles (BUNDLED_DEV), plus
   the "dependencies" of every Joplin workspace package reached on the way (root "resolutions" applied).
   This is a superset: it also lists native-only packages the web build replaces by empty mocks.
2. Licence per package: the section of upstream readme/licenses.md that names it (name@version); for packages
   that file does not name, the licence field and licence file of the published package on the npm registry
   (metadata and tarball are downloaded and read, never installed), kept in --cache. --extra gives the same data
   by hand ({"name@version": {"license": ..., "text": ...}}).
3. Bundled files (--files, default bundled-files.json next to this script): plugin assets, fonts and wasm files of
   the build with the package they come from (added as roots with all their dependencies, e.g. mermaid, a
   devDependency of @joplin/renderer that its build copies into pluginAssets), fonts with their own licence (Font
   Awesome Free: OFL-1.1), and vendored code with its licence file (pinned URL).
4. Joplin workspace packages count as Joplin (AGPL-3.0-or-later) unless their package.json names another licence
   (forks such as @joplin/turndown, MIT); those are listed with the LICENSE file of their folder.
5. Packages that ship no licence file get the standard text of their SPDX licence (spdx/license-list-data, pinned
   version) and the author from the npm metadata as copyright holder.
With --offline nothing is downloaded (everything comes from --cache/--extra); any package without licence data is
an error (exit 1, names listed). Every download is kept in --cache, so --offline reproduces the file exactly.
"""
import fnmatch, io, json, os, re, subprocess, sys, tarfile, urllib.parse, urllib.request

# devDependencies of packages/app-mobile that the web build bundles (imported by app code or named in
# web/webpack.config.ts as alias or fallback). Build tools (webpack, babel plugins, jest, ...) are not bundled.
BUNDLED_DEV = ['react-dom', 'react-native-web', '@sqlite.org/sqlite-wasm', '@babel/runtime', 'timers-browserify',
               'punycode', 'fast-deep-equal', '@joplin/turndown', '@joplin/turndown-plugin-gfm']
WS = '\x00workspace'  # marker of workspace entries in Closure.seen (never a package name)
WEBPACK_FALLBACKS = ['url', 'events', 'path-browserify', 'stream-browserify', 'crypto-browserify', 'buffer']


def parse_lock(path):
    blocks, cur, sect = [], None, None
    for ln in open(path, encoding='utf-8').read().split('\n'):
        if ln and not ln.startswith((' ', '#')) and ln.endswith(':'):
            keys = [k.strip().strip('"') for k in ln[:-1].strip().strip('"').split('", "')]
            keys = [k2.strip().strip('"') for k in keys for k2 in k.split(', ')]
            cur = {'keys': keys, 'deps': {}}; sect = None
            blocks.append(cur)
        elif cur is not None and ln.startswith('  ') and not ln.startswith('    '):
            k, _, v = ln.strip().partition(':')
            v = v.strip()
            if v == '':
                sect = k
            else:
                sect = None; cur[k] = v.strip('"')
        elif cur is not None and ln.startswith('    ') and sect in ('dependencies', 'optionalDependencies'):
            k, _, v = ln.strip().partition(':')
            cur['deps'][k.strip().strip('"')] = v.strip().strip('"')
    by_key, by_name = {}, {}
    for b in blocks:
        if '__metadata' in b['keys']:
            continue
        for k in b['keys']:
            by_key[k] = b
            by_name.setdefault(split_name(k)[0], []).append(b)
    return by_key, by_name


def split_name(desc):
    i = desc.index('@', 1)
    return desc[:i], desc[i + 1:]


def name_version(b):
    name, _ = split_name(b['resolution'])
    return name, b['version']


class Closure:
    def __init__(self, root):
        self.root = root
        self.by_key, self.by_name = parse_lock(os.path.join(root, 'yarn.lock'))
        rootpj = json.load(open(os.path.join(root, 'package.json')))
        self.resolutions = rootpj.get('resolutions', {})
        self.workspaces, self.ws_dir = {}, {}
        pk = os.path.join(root, 'packages')
        for d in sorted(os.listdir(pk)) if os.path.isdir(pk) else []:
            f = os.path.join(pk, d, 'package.json')
            if os.path.isfile(f):
                pj = json.load(open(f))
                self.workspaces[pj.get('name')] = pj
                self.ws_dir[pj.get('name')] = os.path.join(pk, d)
        self.seen, self.unresolved = {}, []

    def lookup(self, name, rng):
        for key in (name, f'{name}@{rng}'):
            r = self.resolutions.get(key)
            if r is not None:
                if r.startswith('link:'):
                    return 'skip'
                m = re.match(r'patch:.*?@npm%3A([^#]+)#', r)
                rng = 'npm:' + (m.group(1) if m else r)
                break
        if not rng.startswith(('npm:', 'workspace:', 'patch:', 'link:', 'file:', 'portal:')):
            rng = 'npm:' + rng
        if rng.startswith(('link:', 'portal:')):
            return 'skip'
        b = self.by_key.get(f'{name}@{rng}')
        if b:
            return b
        cands = self.by_name.get(name, [])
        for c in cands:  # patched entries carry the npm range inside their key
            if any(rng.replace(':', '%3A') in k or rng in k for k in c['keys']):
                return c
        uniq = {id(c): c for c in cands}
        if len(uniq) == 1:
            return next(iter(uniq.values()))
        return None

    def add(self, name, rng):
        if name in self.workspaces and (rng.startswith('workspace:') or name.startswith('@joplin/')):
            if (WS, name) in self.seen:
                return
            self.seen[(WS, name)] = None
            for n, r in self.workspaces[name].get('dependencies', {}).items():
                self.add(n, r)
            return
        b = self.lookup(name, rng)
        if b == 'skip':
            return
        if b is None:
            self.unresolved.append(f'{name}@{rng}')
            return
        self.add_block(b)

    def add_block(self, b):
        if '@workspace:' in b['resolution']:
            name = split_name(b['resolution'])[0]
            if name in self.workspaces:
                self.add(name, 'workspace:*')
            return
        nv = name_version(b)
        if nv in self.seen:
            return
        self.seen[nv] = b
        for n, r in b['deps'].items():
            self.add(n, r)

    def run(self, files=()):
        mob = self.workspaces['@joplin/app-mobile']
        self.seen[(WS, '@joplin/app-mobile')] = None
        for n, r in mob.get('dependencies', {}).items():
            self.add(n, r)
        dev = mob.get('devDependencies', {})
        for n in BUNDLED_DEV:
            if n in dev:
                self.add(n, dev[n])
        for n in WEBPACK_FALLBACKS:  # resolved by webpack from app-mobile; take every locked version not yet in
            if not any(k[0] == n for k in self.seen):
                for b in {id(b): b for b in self.by_name.get(n, [])}.values():
                    self.add_block(b)
        self.file_versions = {}
        for f in files:  # bundled files: their package (and its dependencies) as declared by the 'from' workspace
            name, ws = f['package'], self.workspaces.get(f.get('from'), {})
            if name in self.workspaces:
                self.add(name, 'workspace:*')
                continue
            rng = ws.get('dependencies', {}).get(name) or ws.get('devDependencies', {}).get(name)
            if rng is None:
                raise SystemExit(f"bundled file {f['match']}: package {name} is not in the dependency closure "
                                 f"(not declared by {f.get('from')})")
            b = self.lookup(name, rng)
            if b in (None, 'skip'):
                raise SystemExit(f"bundled file {f['match']}: package {name}@{rng} is not in the dependency closure")
            self.add_block(b)
            self.file_versions[f['match']] = name_version(b)
        return sorted(k for k in self.seen if k[0] != WS)

    def workspaces_seen(self):
        return sorted(k[1] for k in self.seen if k[0] == WS)


def parse_licenses_md(path):
    """name@version -> section index; sections = [(heading, body)] of '### ' entries."""
    sections, index = [], {}
    if not os.path.isfile(path):
        return sections, index
    text = open(path, encoding='utf-8').read()
    parts = re.split(r'^(### .*)$', text, flags=re.M)
    for i in range(1, len(parts), 2):
        heading = parts[i][4:].strip()
        body = re.split(r'^## ', parts[i + 1], maxsplit=1, flags=re.M)[0].strip('\n')
        sections.append((heading, body))
        for item in heading.split(', '):
            item = item.strip()
            if '@' in item[1:]:
                index.setdefault(item, len(sections) - 1)
    return sections, index


def registry_data(name, version):
    q = urllib.parse.quote(name, safe='@')
    meta = json.load(urllib.request.urlopen(f'https://registry.npmjs.org/{q}/{version}', timeout=60))
    lic = meta.get('license') or meta.get('licenses') or 'UNKNOWN'
    if isinstance(lic, dict):
        lic = lic.get('type', 'UNKNOWN')
    if isinstance(lic, list):
        lic = ' OR '.join(x.get('type', str(x)) if isinstance(x, dict) else str(x) for x in lic)
    text = ''
    tb = meta.get('dist', {}).get('tarball')
    if tb:
        data = urllib.request.urlopen(tb, timeout=120).read()
        with tarfile.open(fileobj=io.BytesIO(data), mode='r:gz') as t:
            for m in sorted(t.getmembers(), key=lambda m: m.name):
                base = m.name.split('/')[-1].upper()
                if m.isfile() and m.name.count('/') == 1 and re.match(r'^(LICEN[CS]E|COPYING|NOTICE)', base):
                    text += t.extractfile(m).read().decode('utf-8', 'replace').strip() + '\n\n'
    return {'license': str(lic), 'text': text.strip()}


def fetch_url(url, extra, offline):
    key = 'url:' + url
    if key not in extra:
        if offline:
            raise KeyError(url)
        extra[key] = urllib.request.urlopen(url, timeout=60).read().decode('utf-8', 'replace').strip()
        print('downloaded:', url, file=sys.stderr)
    return extra[key]


def registry_author(name, version):
    q = urllib.parse.quote(name, safe='@')
    meta = json.load(urllib.request.urlopen(f'https://registry.npmjs.org/{q}/{version}', timeout=60))
    a = meta.get('author') or ''
    return (a.get('name', '') if isinstance(a, dict) else re.sub(r'\s*[<(].*$', '', str(a))).strip()


def spdx_ids(expr):
    return [x for x in re.findall(r'[A-Za-z0-9.+-]+', expr) if x not in ('OR', 'AND', 'WITH')]


def main(argv):
    offline, extra, cache = False, {}, None
    files_path = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'bundled-files.json')
    args = []
    it = iter(argv)
    for a in it:
        if a == '--offline':
            offline = True
        elif a == '--extra':
            extra.update(json.load(open(next(it))))
        elif a == '--cache':
            cache = next(it)
        elif a == '--files':
            files_path = next(it)
        else:
            args.append(a)
    root, out = args
    if cache and os.path.isfile(cache):
        extra = {**json.load(open(cache)), **extra}
    fcfg = json.load(open(files_path))
    c = Closure(root)
    pkgs = c.run(fcfg.get('files', []))
    sections, index = parse_licenses_md(os.path.join(root, 'readme', 'licenses.md'))
    from_md, from_reg, missing = {}, {}, []
    for name, ver in pkgs:
        nv = f'{name}@{ver}'
        if nv in index:
            from_md[nv] = index[nv]
        elif nv in extra:
            from_reg[nv] = extra[nv]
        elif not offline:
            try:
                from_reg[nv] = extra[nv] = registry_data(name, ver)
                print('registry:', nv, from_reg[nv]['license'], file=sys.stderr)
            except Exception as e:  # noqa: BLE001 - reported below as missing
                print('registry failed:', nv, e, file=sys.stderr)
                missing.append(nv)
        else:
            missing.append(nv)
    def get(nv, name, ver):
        if nv not in extra and not offline:
            extra[nv] = registry_data(name, ver)
        return extra.get(nv)
    # Copyright holder for packages without a licence file.
    for nv, d in from_reg.items():
        if not d.get('text') and 'author' not in d and not offline:
            n, v = nv.rsplit('@', 1)
            try:
                d['author'] = registry_author(n, v)
            except Exception as e:  # noqa: BLE001
                print('author lookup failed:', nv, e, file=sys.stderr)
    # Joplin workspaces: AGPL unless they say otherwise.
    joplin_ws, ws_third = [], {}
    for w in c.workspaces_seen():
        pj = c.workspaces[w]
        lic = pj.get('license') or ''
        lf = [f for f in sorted(os.listdir(c.ws_dir[w])) if re.match(r'^(LICEN[CS]E|COPYING)', f.upper())]
        if lic.startswith('AGPL') or not lf:
            joplin_ws.append(w)
            continue
        text = '\n\n'.join(open(os.path.join(c.ws_dir[w], f), encoding='utf-8').read().strip() for f in lf)
        if not lic:
            lic = 'MIT' if 'Permission is hereby granted, free of charge' in text else 'ISC' if 'ISC' in text else 'see text'
        ws_third[f"{w}@{pj.get('version', 'workspace')}"] = {'license': lic, 'text': text}
    # Font sources and other packages named by bundled files.
    sources = {}
    for f in fcfg.get('files', []):
        if f.get('source', '').count('@') >= 1 and not f['source'].startswith('Google'):
            n, v = f['source'].rsplit('@', 1)
            try:
                sources[f['source']] = get(f['source'], n, v)
            except Exception as e:  # noqa: BLE001
                print('source lookup failed:', f['source'], e, file=sys.stderr)
            if sources.get(f['source']) is None:
                missing.append(f['source'])
    # Standard texts (SPDX) for everything that has no text of its own.
    spdx_base = f"https://raw.githubusercontent.com/spdx/license-list-data/{fcfg.get('spdx_version', 'v3.27.0')}/text/"
    need = set()
    for d in from_reg.values():
        if not d.get('text'):
            need.update(spdx_ids(d['license']))
    for f in fcfg.get('files', []):
        if f.get('license'):
            need.update(spdx_ids(f['license']))
    for v in fcfg.get('vendored', []):
        need.update(spdx_ids(v['license']))
    std = {}
    for i in sorted(need):
        try:
            std[i] = fetch_url(spdx_base + i + '.txt', extra, offline)
        except Exception as e:  # noqa: BLE001
            print('no standard text for', i, e, file=sys.stderr)
            missing.append('standard text ' + i)
    vend = []
    for v in fcfg.get('vendored', []):
        try:
            vend.append((v, fetch_url(v['url'], extra, offline)))
        except Exception as e:  # noqa: BLE001
            print('vendored licence missing:', v['name'], e, file=sys.stderr)
            missing.append(v['name'])
    if cache:
        json.dump(dict(sorted(extra.items())), open(cache, 'w'), indent=1)
    if c.unresolved:
        print('not in yarn.lock (skipped, check by hand):', ', '.join(sorted(set(c.unresolved))), file=sys.stderr)
    for nv, d in from_reg.items():
        if not d.get('text'):
            print('no licence file in the package (licence field only):', nv, d.get('license'), file=sys.stderr)
    if missing:
        print('NO LICENCE FOUND for:', ', '.join(missing), file=sys.stderr)
        return 1
    try:
        commit = subprocess.run(['git', '-C', root, 'rev-parse', 'HEAD'], capture_output=True, text=True,
                                check=True).stdout.strip()
    except Exception:  # noqa: BLE001
        commit = 'unknown'

    def lic_of_section(i):
        m = [x for x in re.findall(r'^\*\*(.+?)\*\*:\s*$', sections[i][1], flags=re.M) if x != 'NOTICE']
        return ', '.join(dict.fromkeys(m)) or 'see text'

    o = io.StringIO()
    o.write('# Third-party licences of the Joplin web app in Note4ALL\n\n')
    o.write('Generated by `webapp-build/third-party-licenses.py` (see `webapp-build/README.md`) from the upstream Joplin\n'
            f'source at commit {commit}: the dependency closure of `packages/app-mobile` in `yarn.lock`\n'
            '(including the bundled devDependencies, webpack fallbacks and the packages whose files the build ships as they\n'
            'are, see "Bundled files", e.g. mermaid with everything it bundles), with the licence texts from upstream\n'
            '`readme/licenses.md` and, for packages that file does not name, from the published npm package; Joplin forks\n'
            'with a licence of their own (e.g. @joplin/turndown, MIT) with the LICENSE file of their folder; vendored code;\n'
            'fonts with a licence of their own (Font Awesome Free: SIL OFL 1.1); for packages without a licence file the\n'
            'standard licence text with the author as copyright holder.\n'
            'The list is a superset: it also names packages of the mobile app that the web build replaces by empty mocks.\n\n')
    o.write(f'Packages: {len(pkgs) + len(ws_third)} (licence text from upstream readme/licenses.md: {len(from_md)}, '
            f'from the npm registry: {len(from_reg)}, Joplin forks with their own licence: {len(ws_third)}; '
            f'standard licence text because the package has no licence file: '
            f'{sum(1 for d in from_reg.values() if not d.get("text"))})\n\n')
    o.write('Joplin itself: AGPL-3.0-or-later, Copyright (c) Laurent Cozic and contributors '
            '(https://github.com/laurent22/joplin/blob/' + commit + '/LICENSE). Joplin packages in the web app: '
            + ', '.join(joplin_ws) + '.\n\n')
    o.write('## Packages\n\n')
    rows = []
    for name, ver in pkgs:
        nv = f'{name}@{ver}'
        rows.append((nv, lic_of_section(from_md[nv]) if nv in from_md else from_reg[nv]['license']))
    rows += [(nv, d['license']) for nv, d in ws_third.items()]
    for nv, lic in sorted(rows):
        o.write(f'- {nv}: {lic}\n')
    o.write('\n## Bundled files\n\nFiles of the web app build that come from a package as they are (not compiled into a bundle).\n\n')
    for f in fcfg.get('files', []):
        fv = c.file_versions.get(f['match'])
        pk = f'{fv[0]}@{fv[1]}' if fv else f['package']
        line = f"- `{f['match']}`: {pk}"
        if f.get('font'):
            line += f", font {f['font']}"
        if f.get('source'):
            line += f", made from {f['source']}"
        if f.get('license'):
            line += f"; licence of the file: **{f['license']}**"
        if f.get('copyright'):
            line += f", {f['copyright']}"
        if f.get('note'):
            line += f" ({f['note']})"
        o.write(line + '\n')
    o.write('\n## Vendored code\n')
    for v, text in vend:
        o.write(f"\n### {v['name']}\n\n**{v['license']}** ({v['url']})\n\n```\n{text}\n```\n")
    o.write('\n## Licence texts\n')
    wanted = {f'{n}@{v}' for n, v in pkgs}
    for i in sorted(set(from_md.values())):
        heading, body = sections[i]
        names = [x.strip() for x in heading.split(', ') if x.strip() in wanted]
        o.write(f'\n### {", ".join(names)}\n\n{body}\n')
    for nv in sorted(from_reg):
        d = from_reg[nv]
        if d.get('text'):
            o.write(f'\n### {nv}\n\n**{d["license"]}** (from the npm package)\n\n```\n{d["text"]}\n```\n')
        else:
            n = nv.rsplit('@', 1)[0]
            holder = d.get('author') or next((h for pat, h in fcfg.get('copyright_holders', {}).items()
                                              if not pat.startswith('_') and fnmatch.fnmatchcase(n, pat)),
                                             'the authors named in the package')
            o.write(f'\n### {nv}\n\n**{d["license"]}**: the package ships no licence file. Copyright (c) {holder}. '
                    f'Licence text: the standard text of {d["license"]} below (section "Standard licence texts").\n')
    for nv in sorted(ws_third):
        d = ws_third[nv]
        o.write(f'\n### {nv}\n\n**{d["license"]}** (Joplin fork, LICENSE file of its folder)\n\n```\n{d["text"]}\n```\n')
    for nv in sorted(k for k, d in sources.items() if d):
        d = sources[nv]
        o.write(f'\n### {nv}\n\n**{d["license"]}** (source of bundled font files, from the npm package)\n\n```\n{d.get("text") or ""}\n```\n')
    o.write('\n## Standard licence texts\n\nFrom spdx/license-list-data ' + fcfg.get('spdx_version', 'v3.27.0') + '.\n')
    for i in sorted(std):
        o.write(f'\n### {i}\n\n```\n{std[i]}\n```\n')
    open(out, 'w', encoding='utf-8').write(o.getvalue())
    print(f'{out}: {len(pkgs)} packages ({len(from_md)} from licenses.md, {len(from_reg)} from the registry)', file=sys.stderr)
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
