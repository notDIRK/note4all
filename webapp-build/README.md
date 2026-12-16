# Web app build (Joplin web app from source)

Note4ALL ships the Joplin web app (`packages/app-mobile` of [laurent22/joplin](https://github.com/laurent22/joplin),
`yarn web`, AGPL-3.0-or-later), built from source with the source patches in `patches/`. This folder holds everything needed to
rebuild it and to check that the shipped build is that build.

| File | What |
|---|---|
| `build.sh` | Build script: clones Joplin at a ref, applies `patches/*.py`, runs `yarn install --immutable` and `yarn web` in `packages/app-mobile`, checks that every patch is in the bundle (`--list-markers`), packs `web/dist` reproducibly (sorted, owner 0, mtime of the commit) |
| `patches/0001-preset-nextcloud-sync-target.py` | The source patch: a startup task that presets the sync target (Nextcloud, folder `Joplin/`) from `window.ndConfig` (set by the app's bridge script), only if no sync target is set; fails if its anchor in upstream changed |
| `patches/0002-no-welcome-notes.py` | Under Note4ALL (`window.ndConfig`) a startup task switches off upstream's `welcome.enabled` before the welcome items are built: no "Welcome!" notebook and notes; existing items untouched |
| `patches/0003-fetch-progress-total.py` | `basicDelta` (`packages/lib/file-api.ts`) counts once, on a fresh listing, the items all its pages return and reports it beside (not in) the context; `Synchronizer.ts` shows it as the total of "Fetched items: x/y". Display only |
| `notdirk.patch` | The resulting diff against upstream (`git diff` written by `build.sh`) |
| `BUILDINFO.txt` | Ref, upstream commit, Node and Yarn versions, file count and size of the build |
| `webapp.conf` | The pinned build: asset name, SHA-256, size, upstream commit, download location |
| `fetch-asset.sh` | Download with SHA-256 and size check (used by `../fetch-webapp.sh` and the release workflow) |
| `third-party-licenses.py`, `THIRD-PARTY-LICENSES.md`, `third-party-licenses-npm.json` | Licence list of the packages in the web app (below) |
| `bundled-files.json` | Which package each shipped plugin asset, font and wasm file comes from (and its own licence, e.g. Font Awesome OFL-1.1), vendored code with its licence file, copyright holders for packages without a licence file |

## The current build

- Upstream: tag `v3.7.24`, commit `20301fdae662c52eae22ba6b2f008e83a00fd5bf`
- Node 22.24.0 (from nodejs.org, checked against its SHASUMS256), Yarn 4.16.0 (corepack)
- Asset `joplin-web-v3.7.24-notdirk.tar.gz`, 11 388 249 bytes,
  SHA-256 `24db191a0a3998cfe2a1c7828444a858f346b6237e002db3ad5a93e1bc546f31` (64 files)

`../fetch-webapp.sh` downloads exactly this file (`WEBAPP_URL`, default `WEBAPP_URL_DEFAULT` in `webapp.conf`),
refuses it if hash or size differ, and then applies the Note4ALL build steps (`../patches/`, listed with dates in
`../NOTICE.md`). The build in a release archive is therefore: this asset + those steps, nothing else.

## The web app release

The release `webapp-v3.7.24-nd1` (below: 8 files) has source patch 0001 only. The next build (`nd2`, patches
0001-0003) carries every `patches/NNNN-*.py` (10 files); `asset-manifest.txt`, `webapp.conf`, `BUILDINFO.txt`,
`notdirk.patch` and the file list in `tests/test-release.sh` change with it.

The build asset is published as release `webapp-v<version>-nd<n>` of this repository, together with everything
needed to rebuild it and the licences, so that release is complete on its own whatever commit its tag points to
(8 files): `joplin-web-...-notdirk.tar.gz`, `build.sh`, `0001-preset-nextcloud-sync-target.py`, `notdirk.patch`,
`BUILDINFO.txt`, this `README.md`, `LICENSE` (Joplin's licence notice and the AGPL-3.0 text; from `asset-LICENSE`)
and `THIRD-PARTY-LICENSES.md`. `build.sh` finds the source patch next to itself, so the release files can be built
as they are: put them in one folder and run `WORK=$PWD/joplin ./build.sh v3.7.24 "$PWD/out"` (isolated
environment only, see below).

- `asset-manifest.txt` pins name, size and SHA-256 of the 8 files of the current release.
- `make-asset-release.sh <build archive> <dir>` puts the 8 files into a folder for the upload and checks them
  against the manifest.
- `check-asset-release.sh` checks the published release against the manifest: downloads every file (size and
  SHA-256); `check-asset-release.sh --api` asks GitHub that the release has exactly these assets (name, size,
  digest), is published as pre-release and that its tag is on `main`. Each prints `... OK` or what is wrong (exit 1).
- CI does not run on these tags (`ci.yml`: tags `v*` only).

`build.sh` differs from the script the current build ran with in two places: a comment (it named an internal host)
and the patch lookup (`patches/` or next to the script, `--list-patches`); the build steps are unchanged.

## Rebuild and compare

The build runs the install scripts of thousands of npm packages. Run it only in an isolated throwaway environment
(a container or VM with no access to your network and no credentials; delete it afterwards), never on a machine
you work on. Requirements: git, python3, build-essential, rsync, Node as in `engines.node` of upstream
(3.7: `>=22.19`), corepack.

```bash
git clone https://github.com/notDIRK/note4all && cd note4all/webapp-build
WORK=$PWD/joplin ./build.sh v3.7.24 "$PWD/out"
sha256sum out/joplin-web-v3.7.24-notdirk.tar.gz   # compare with WEBAPP_SHA256 in webapp.conf
diff out/notdirk.patch notdirk.patch               # the source patch
cat out/BUILDINFO.txt                              # upstream commit
```

With the same Node and Yarn versions the build is expected to give the same `web/dist` (not yet verified by a second build); if the archive hash differs, compare the unpacked files
(`tar -xzf` both, `diff -r`). A new Joplin version: run `build.sh <new tag>`, publish the asset (release
`webapp-v<version>-nd<n>` in this repository), update `webapp.conf`, `BUILDINFO.txt`, `notdirk.patch`,
`THIRD-PARTY-LICENSES.md` and the CHANGELOG.

## Third-party licences

`THIRD-PARTY-LICENSES.md` lists every package the web app build can contain, with its licence and licence text.
It is shipped in the App Store archive (`note4all/THIRD-PARTY-LICENSES.md`) and in the web app
(`third-party-licenses.txt`, linked from `source.html`, which the web app links from Configuration > More info).
It was produced from the upstream source at the build's commit, without installing anything:

```bash
git clone --filter=blob:none --no-checkout https://github.com/laurent22/joplin.git joplin && cd joplin
git sparse-checkout init --no-cone
git sparse-checkout set /yarn.lock /package.json '/packages/*/package.json' '/packages/*/LICENSE*' /readme/licenses.md
git checkout 20301fdae662c52eae22ba6b2f008e83a00fd5bf
python3 -I ../third-party-licenses.py --cache ../third-party-licenses-npm.json . ../THIRD-PARTY-LICENSES.md
```

- Packages: the dependency closure in `yarn.lock` of `packages/app-mobile` `dependencies`, the devDependencies the
  webpack build bundles (`BUNDLED_DEV` in the script: react-dom, react-native-web, sqlite-wasm, ...), webpack's
  fallbacks, and the `dependencies` of each Joplin workspace package on the way; root `resolutions` applied.
  Plus the packages whose files the build ships as they are (`bundled-files.json`), with their dependencies: e.g.
  mermaid, a devDependency of `@joplin/renderer` whose build copies `mermaid.min.js` (Mermaid and everything it
  bundles) into `pluginAssets/`.
  It is a superset (native-only packages that the web build replaces by empty mocks are listed too).
- Joplin workspace packages count as Joplin unless their `package.json` names another licence; those forks
  (`@joplin/turndown`, `fork-htmlparser2`, `fork-sax`, ...) are listed with the LICENSE file of their folder.
- Licence texts: from upstream's own report `readme/licenses.md` (1407 packages); for packages that file does not
  name yet, from the published npm package (licence field + LICENSE/COPYING/NOTICE file of the tarball, read in
  memory, never installed). Packages without a licence file (53, mostly React Native and Expo) get the standard
  text of their SPDX licence (spdx/license-list-data, pinned version) with the author or the holder from
  `bundled-files.json` as copyright holder. Every download is cached in `third-party-licenses-npm.json`, so
  `--offline` reproduces the file exactly.
- `../tests/check-licence-coverage.py` fails when a shipped plugin asset, font or wasm file has no entry in
  `bundled-files.json`, an entry matches no shipped file, or its package is not in the list;
  `../tests/check-webapp-build.sh` also checks each font file's family name.
- Joplin's own licence: AGPL-3.0-or-later (upstream `LICENSE`). The webpack licence comments of the build
  (`*.bundle.js.LICENSE.txt`) are shipped unchanged.

## Changing the licence wording of Note4ALL

`../release/release.conf` `NOTE4ALL_LICENSE` sets what the source page and the link in the web app name. The same
wording is in text in `../LICENSE` (header), `../README.md` / `../README.de.md` (section License / Lizenz),
`../NOTICE.md` and `../app/note4all/appinfo/info.xml` (`<licence>agpl</licence>` is the App Store's only AGPL
value and stays). `ATTACH_UPSTREAM_SOURCE=1` in the same file attaches the pinned upstream source archive of the
build's commit (with a `.sha256`) to every GitHub release.
