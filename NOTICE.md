# Notice

Note4ALL — Copyright (C) 2026 notDIRK. Licensed under the GNU Affero General Public License version 3
or (at your option) any later version (see `LICENSE`, in the App Store package `COPYING`).

## Joplin web app: modified by notDIRK

Note4ALL ships the Joplin web app (https://github.com/laurent22/joplin, `packages/app-mobile`, AGPL-3.0-or-later,
Copyright (c) Laurent Cozic and contributors; Joplin is a trademark of JOPLIN SAS). It is **not** the upstream
build: notDIRK modified it as listed below. Upstream source: commit `20301fdae662c52eae22ba6b2f008e83a00fd5bf`
(tag v3.7.24). How it is built: `webapp-build/README.md`.

| Date | Change | Where |
|---|---|---|
| 2026-12-14 | Startup task presets the sync target (Nextcloud, the user's `Joplin/` folder) when the app is opened from Note4ALL and no sync target is set | source patch `webapp-build/patches/0001-preset-nextcloud-sync-target.py`, diff `webapp-build/notdirk.patch` |
| 2026-12-14 | React Native dev mode always off (`environment.js`) | `fetch-webapp.sh` |
| 2026-12-14 | Note4ALL logo instead of the Joplin logo (favicon, manifest icons) | `patches/replace-logos.sh` |
| 2026-12-14 | Service worker: the app's security policy on every answer, cache only for the app's own files | `patches/patch-serviceworker.sh` |
| 2026-12-15 | Sandboxed frames as a document of their own with their own security policy | `patches/patch-sandbox-frame.sh` |
| 2026-12-15 | Source offer: page `source.html`, `third-party-licenses.txt`, link "Note4ALL: source code and licences" in Configuration > More info | `patches/add-source-notice.sh` |
| 2026-12-15 | Files stored compressed with a file list, entry page carries the bridge script | `patches/pack-webapp.sh` |
| 2026-12-16 | Joplin Cloud logo drawn by the bundle in the sync wizard removed (the component draws nothing); no upstream logo is shipped (D-b95) | `patches/replace-logos.sh` |
| 2026-12-16 | Note4ALL as the app name in the browser and as an installed app: manifest `name`/`short_name` and screenshot labels, page titles, home screen name, page descriptions ("based on the Joplin web app"), the closed/one-tab pages, the due-date notice; attribution, licences and translated texts unchanged | `patches/rename-app.sh` |
| 2026-12-16 | No welcome notebook and welcome notes when the app is opened from Note4ALL (upstream's setting `welcome.enabled` off); existing items untouched | source patch `webapp-build/patches/0002-no-welcome-notes.py` |
| 2026-12-16 | Sync progress "Fetched items: x/y" with the total number of items from the first page of the basic delta (WebDAV); display only | source patch `webapp-build/patches/0003-fetch-progress-total.py` |

Third-party packages in the web app and their licences: `webapp-build/THIRD-PARTY-LICENSES.md`
(in the App Store package `THIRD-PARTY-LICENSES.md`, in the web app `third-party-licenses.txt`).

## Fonts of the online view and the shared pages

| Font | Licence | Copyright | Where | Changes |
|---|---|---|---|---|
| Montserrat (https://github.com/JulietaUla/Montserrat), variable 100-900 | SIL Open Font License 1.1, text in `fonts/OFL.txt` | (c) 2011 The Montserrat Project Authors | `fonts/Montserrat.woff2` (headings, buttons) | Latin subset as woff2 (fontTools) |
| Roboto Mono (https://github.com/googlefonts/robotomono), weight 400 | SIL Open Font License 1.1, text in `fonts/OFL.txt` | (c) 2015 The Roboto Mono Project Authors | `fonts/RobotoMono.woff2` (dates, codes) | weight 400 instance, Latin subset as woff2 (fontTools) |

## Third-party code in the app itself (server side)

| Component | Version | Licence | Copyright | Where | Changes |
|---|---|---|---|---|---|
| Parsedown (https://github.com/erusev/parsedown) | 1.7.4 | MIT, text in `lib/Vendor/LICENSE-Parsedown.txt` | (c) 2013-2018 Emanuil Rusev | `lib/Vendor/Parsedown.php` (Markdown of the online view) | namespace `OCA\Note4All\Vendor`; two parameters made explicitly nullable (PHP 8.4) |

## Third-party code in the online view (browser side)

The formatted editor of the online view (`online/editor.js`, loaded only when a note is edited) is built from
`editor-build/src` (Note4ALL, AGPL-3.0-or-later) and npm packages at the exact versions of
`editor-build/package-lock.json`: Milkdown 7.25.0 (MIT, (c) Mirone) with ProseMirror (MIT, (c) Marijn Haverbeke and
others), remark/micromark/mdast (MIT, (c) Titus Wormer), markdown-it 15.1.0 and its plugins (MIT, (c) Vitaly Puzrin,
Alex Kocharin) and their dependencies. Build: `editor-build/build.sh` (reproducible, no install scripts; checked by
`tests/check-editor-build.sh`). Unchanged packages; Note4ALL's own code is in `editor-build/src`. Every bundled package
with version, licence and licence text: `online/editor.js.LICENSES.txt`.
