# Releasing Note4ALL

A release is a tag `vX.Y.Z` on a commit of `main`. The tag starts `.github/workflows/release.yml`; its job waits
in the environment `appstore` until notDIRK approves it, then checks, builds, signs and publishes (GitHub release +
Nextcloud App Store). Each release needs notDIRK's approval before the tag is pushed.

**A failed release costs a version number:** the tag ruleset keeps `v*` tags from being moved or deleted. If the
release job stops after the tag was pushed (CI red, check-tag refused, build failed), fix the cause on `main` and
release the next patch version (e.g. 0.1.0 failed -> 0.1.1). A re-run of the same job continues only if the
published GitHub assets are byte-identical (`release/publish-github.sh`). So everything below is checked locally
on exactly the release commit before the tag is pushed. A stop before anything is published (the CI gate
waited too long or saw a flaky red CI run; nothing on GitHub or in the App Store yet) does not cost a version: re-run
the CI run until it is green, then re-run the release job with the same tag. A new patch version is needed only when
the code has to be corrected.

## 1. The release commit

One commit on `main` that changes the version and nothing else. For X.Y.Z (example: the first release, 0.0.2 ->
0.1.0):

- `app/note4all/appinfo/info.xml`: `<version>X.Y.Z</version>`.
- `app/note4all/appinfo/info.xml`, `<screenshot>`: the URLs point to the tag `vX.Y.Z` (raw.githubusercontent.com,
  pinned to the release; `tests/check-store.py` checks tag = version), so the store shows the pictures of this release.
- `app/note4all/appinfo/info.xml`, `<description>`: still right for this version? For 0.1.0 the closing line
  "Prototype. Not affiliated with ..." loses "Prototype."; the disclaimer stays.
- `CHANGELOG.md`: `## [Unreleased]` becomes `## [X.Y.Z] - YYYY-MM-DD` (at the start of the line, exactly this
  form: the workflow cuts the release notes there and `release/check-tag.sh` refuses anything else); a new empty
  `## [Unreleased]` above it. Texts that name an interim version are corrected (for 0.1.0: "app version 0.0.2
  (runs the token migration on existing installs)" -> the version change runs the token migration).
- Nothing else: no code change in the release commit.

## 2. Checks on exactly this commit, before the tag

Clean working tree (`git status` empty), the release commit checked out:

    tests/test-release.sh                                 # release tooling, offline
    MAIN_REF=origin/main release/check-tag.sh vX.Y.Z HEAD # after the push of main: commit is on origin/main
    WEBAPP_URL=<web app asset> PHP=<php 8.2+> release/dry-run.sh <work dir>   # release build, throwaway key
    CONTAINER=.. NC=.. CA=<work dir>/throwaway.crt release/install-test.sh <work dir>/dist/note4all-X.Y.Z.tar.gz
                                                          # on Nextcloud 33, 34 and 35; then tests/run.sh and
                                                          # the browser checks (README, "Testing")

Real Joplin client against the online edit (required for every release since 0.4):
`JOPLIN=<jcli>/node_modules/joplin/main.js tests/online/check-joplin-sync.sh` (own throwaway container, a few
minutes; setup of the terminal app in the script's header). It must pass all checks; once per release one
`SABOTAGE=` probe (e.g. `overwrite`) must make it fail (calibration). Its limits (same second, clock skew untested)
are in SECURITY.md, "Limits".

Before `main` is pushed, `release/check-tag.sh` can be run with `MAIN_REF=HEAD` to check version and CHANGELOG.

Update test, required when the web app build or the sync changes (for 0.1.3: after the `webapp-v3.7.24-nd2` build is
pinned), on Nextcloud 33, 34 and 35: `tests/check-update.sh` with `OLD_APP` = the previous release's app (with its
web app) and `NEW_VERSION` = X.Y.Z. It must end with "done": the sync folder unchanged except the note changed
locally before the update, nothing deleted, no conflicts, no new items. Once per run, `PROBE=delete-note` must make
it fail (calibration).
`release/dry-run.sh` must end with "dry run passed" and the archive name `note4all-X.Y.Z.tar.gz`.

## 3. CI green, then the tag

- Push `main`. The CI run of this commit (`.github/workflows/ci.yml`: HTTP checks and online view checks on
  Nextcloud 33, 34, 35, web app source patches, secret scan, `info.xml` schema) must be green. The runner's PHP has
  Xdebug and PCRE2 10.42 (Ubuntu 24.04) and is slower than a desktop machine: a check that passes locally can fail
  there on timing or on Xdebug's nesting limit, so a release waits for this run.
- notDIRK approves the release (skill `veroeffentlichen`); then `git tag vX.Y.Z <commit> && git push origin vX.Y.Z`.
- The release job checks again before it builds anything: `release/check-tag.sh` (tag = info.xml = CHANGELOG,
  commit on `origin/main`) and `release/check-ci.sh` (every job of `release/ci-required.txt` passed for exactly the
  tagged commit). A tag push starts no CI of its own: the gate takes the CI run of the same commit on `main`, so
  tag only a commit whose CI on `main` is green; if that run is still going, the gate waits up to 40 minutes for it.
  A local tag push skips the project tests when exactly this commit just passed them in a clean tree.

## 4. After the release

- GitHub release `vX.Y.Z` has `note4all-X.Y.Z.tar.gz` and `.sig`; the App Store lists X.Y.Z.
- Install test with the official archive: `CONTAINER=.. NC=.. release/install-test.sh <archive> --official`.

## Rehearsal

2026-12-16, first release 0.0.2 -> 0.1.0, offline on a throwaway branch (never pushed, deleted afterwards): release
commit as in section 1 (info.xml 0.1.0 without "Prototype.", CHANGELOG `## [0.1.0] - 2026-12-16` under an empty
`[Unreleased]`, token-migration wording) on top of the review fixes. Results on exactly that commit:
`release/check-tag.sh v0.1.0` ok (v0.0.2 refused); `tests/check-infoxml.sh` valid; `tests/test-release.sh` 214 PASS,
0 FAIL; `release/dry-run.sh` with the pinned web app asset (`WEBAPP_SHA256` 24db191a...) and occ of Nextcloud
33.0.12: "dry run passed", `note4all-0.1.0.tar.gz` (95 files, about 11.2 MB, one top folder `note4all/`), all
hardening checks PASS, 12 of 12 sabotages caught; `verify-package.py` and the install test's archive gate accept
it; the release notes cut from CHANGELOG are not empty. Not rehearsed: install test in Nextcloud 33-35 and the
real workflow (CI gate, App Store upload).
