<p align="center"><img src="images/logo.svg" width="128" height="128" alt="Note4ALL logo"></p>

# Note4ALL — Markdown notes in your Nextcloud

**English** · [Deutsch](README.de.md)

**Open your notes in the browser, right inside your Nextcloud — the same notes as on your phone and desktop.**

- **Works with Joplin:** Note4ALL ships the open-source Joplin web app (AGPL-3.0) and serves it from your own
  Nextcloud. Notes you write here appear in Joplin desktop, Android and iOS, and the other way round.
- **No setup:** sync is pre-configured. The app syncs with the folder `Joplin/` in your Nextcloud files over
  WebDAV, using your Nextcloud login. No server address, no second password, no sync wizard.
- **Same address as Nextcloud:** everything runs under your Nextcloud's own address, so there is no extra
  server and no cross-origin setup; your notes and sync data stay on your server (images linked in notes
  from other sites are still loaded from there).
- **Your Nextcloud, your rules:** only logged-in Nextcloud users can open it; each user sees their own notes.

> **Status: prototype (0.0.x), not yet in the Nextcloud App Store.** The web app is currently the official
> hosted upstream build, downloaded and patched by `fetch-webapp.sh`; building it from source is planned
> before the first App Store release.

## Installation

Not yet in the Nextcloud App Store. For now, build and install it by hand on Nextcloud 33, 34 or 35:

```bash
./fetch-webapp.sh                       # downloads the web app into app/note4all/webapp and patches it
cp -r app/note4all <nextcloud>/custom_apps/
sudo -u www-data php <nextcloud>/occ app:enable note4all
```

Nextcloud 32 and older refuse the app ("not compatible with this version of the server").

## Usage

1. Open **Note4ALL** from the Nextcloud app menu.
2. The web app starts and syncs with the folder `Joplin/` in your Nextcloud files.
3. To use the same notes in Joplin desktop or mobile, choose *Nextcloud* as sync target there with the
   WebDAV URL `https://<your-nextcloud>/remote.php/dav/files/<user>/Joplin`.

The web app can be open in one browser tab at a time (an upstream limit).

## How it works

- `app/note4all/appinfo/` — `info.xml` (navigation entry), `routes.php` (`/` → `/web/`, `/web/{path}`)
- `lib/Controller/PageController.php` — serves every file of the web app through PHP (MIME types, path lock,
  cache headers) and puts `<meta name="nd-config">` (user, WebDAV URL, CSRF token) plus `nd/bridge.js` in
  front of the app bundle on the entry page
- `lib/Http/WebAppFileResponse.php` — own Content Security Policy (wasm, workers, plugin iframes) instead of
  Nextcloud's
- `bridge/bridge.js` — adds the Nextcloud CSRF token to same-origin WebDAV requests and drops Basic auth
  (otherwise Nextcloud answers "CSRF check not passed" as soon as you are logged in)
- `fetch-webapp.sh` — downloads the web app (file list `webapp-files.txt`), sets `__DEV__=false`, presets the
  sync target, and runs `patches/replace-logos.sh`
- `patches/replace-logos.sh` — replaces the Joplin logo files of the web app (favicon, manifest icons,
  apple-touch-icon) with the Note4ALL logo from `images/`
- `deploy-test.sh` — `CONTAINER=<name>` (required): copies the app into a throwaway test container, enables
  it and clears the PHP opcache

## Security

The web app runs under your Nextcloud's own origin with a Content Security Policy that allows
`'unsafe-eval'` and `'unsafe-inline'` scripts (the upstream app needs them), and it receives the Nextcloud
CSRF token. A script injection in the web app (for example through a note or a plugin) could therefore act
on your Nextcloud account. Tightening this is planned before the first App Store release; until then, use it
only with notes and plugins you trust.

## Testing (developers)

Supported: Nextcloud 33–35 (`info.xml`). One throwaway container per version (official image, sqlite, bound
to 127.0.0.1) and a test user with a Joplin sync folder `Joplin/` in their files (`docker cp` + `occ files:scan`):

    docker run -d --name nc-v33 -p 127.0.0.1:8183:80 -e SQLITE_DATABASE=nc -e NEXTCLOUD_ADMIN_USER=admin \
      -e NEXTCLOUD_ADMIN_PASSWORD=.. -e NEXTCLOUD_TRUSTED_DOMAINS="localhost 127.0.0.1" nextcloud:33-apache
    # likewise nc-v34 → 8184 (nextcloud:34-apache), nc-v35 → 8185 (nextcloud:35-apache)

Per version (`v` = 33/34/35):

    CONTAINER=nc-v$v ./deploy-test.sh
    NC=http://127.0.0.1:81$((v+50)) ENVFILE=<file with NC_USER/NC_PASS> WEBAPP=app/note4all/webapp \
      tests/check-http.sh                                                              # 37 HTTP checks
    NC=http://127.0.0.1:81$((v+50)) PRECONFIGURED=1 PW=<playwright-core> CHROME=<chrome> PROFILE=<empty dir> \
      SHOTS=<dir> NC_USER=.. NC_PASS=.. EXPECT_NOTE="Project Alpha" node tests/check-browser.js  # 13, end to end

All checks except the browser test in one command (static checks, `info.xml` schema, private-data scan,
deploy, HTTP checks); the local pre-push hook runs it against `nc-v33`:

    CONTAINER=nc-v33 NC=http://127.0.0.1:8183 ENVFILE=<file with NC_USER/NC_PASS> tests/run.sh

From Nextcloud 34 on, the navigation entry sits in the app menu (grid button); the browser test opens it and
closes the welcome dialog first. Counter-checks (done per version): without the CSP replacement 2 CSP checks
fail; without the bridge the config/sync checks fail; with the upstream logo files the logo checks fail.

**CI** (`.github/workflows/ci.yml`) runs the HTTP checks against Nextcloud 33, 34 and 35 on every push and pull
request, plus a secret scan and an `info.xml` schema check. The browser test is not run in CI: it needs a
pinned Chromium plus playwright-core and a prepared Joplin sync folder with notes, and takes minutes per
version; it is run locally before every release.

## Support

Please open an [issue](https://github.com/notDIRK/note4all/issues).

## Author

**notDIRK** – [notdirk.de](https://notdirk.de) · GitHub [@notDIRK](https://github.com/notDIRK)

## How I work

This app was written with the help of an AI coding assistant (Claude). Every change is reviewed and tested by
me before it is released. Tests are written before the code.

## Disclaimer

Note4ALL is an independent community project. It is not affiliated with or endorsed by Joplin or Nextcloud.
Joplin is a trademark of JOPLIN SAS. Nextcloud is a trademark of Nextcloud GmbH. Use at your own risk.

## License

[AGPL-3.0](LICENSE). The shipped web app is currently the official hosted build of
[laurent22/joplin](https://github.com/laurent22/joplin) (AGPL-3.0), downloaded and patched by
`fetch-webapp.sh`; its source is available there. Building it from source is planned before the first
App Store release.
