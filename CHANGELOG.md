# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Nextcloud app that serves the Joplin web app (AGPL-3.0) under the Nextcloud address, for Nextcloud 33–35.
- Sync pre-configured to the folder `Joplin/` in the user's Nextcloud files; login = Nextcloud session
  (bridge adds the CSRF token to WebDAV requests).
- Own Content Security Policy for the web app (wasm, workers, plugin iframes).
- Note4ALL logo: navigation icon (`img/app.svg`, `img/app-dark.svg`) and the web app's favicon,
  manifest icons and apple-touch-icon (`patches/replace-logos.sh`).
- HTTP checks (`tests/check-http.sh`), browser end-to-end check (`tests/check-browser.js`), CI with
  Nextcloud 33/34/35, secret scan and `info.xml` schema check.

### Upstream
- Web app taken from the hosted build of [laurent22/joplin](https://github.com/laurent22/joplin)
  (`packages/app-mobile`, `yarn web`); the upstream commit will be recorded here once it is built from source.
