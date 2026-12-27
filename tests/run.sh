#!/bin/bash
# All checks except the browser test, in one command:
# static checks, self-tests of the checks, bridge unit check, info.xml schema, private-data scan, online view units, deploy to a
# running test container, HTTP checks (also of the online view; with PW and CHROME set also its browser checks).
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 ENVFILE=<file with NC_USER/NC_PASS> ADMINENV=<file with ADMIN_PASS> \
#        [NOTES=http://notes.n4a.test:8183] tests/run.sh
# NOTES (default notes.n4a.test on NC's port) must be in the container's trusted_domains.
# Opt-in, slow: JOPLIN_SYNC=1 JOPLIN=<Joplin terminal app main.js> also runs tests/online/check-joplin-sync.sh (a real
# Joplin client against the edit routes, in its own throwaway container n4a-synctest).
set -euo pipefail
# Git hooks run with GIT_DIR etc. set; throwaway repos below must not reach the real repository.
unset $(git rev-parse --local-env-vars)
cd "$(dirname "$0")/.."
C=${CONTAINER:?CONTAINER missing (running Nextcloud 33-35 test container, see README)}
: "${NC:?NC missing, e.g. http://127.0.0.1:8183}" "${ENVFILE:?ENVFILE missing}" "${ADMINENV:?ADMINENV missing}"
NOTES=${NOTES:-http://notes.n4a.test:${NC##*:}}
tests/check-syntax.sh tests/*.sh tests/online/*.sh tests/share/*.sh fetch-webapp.sh deploy-test.sh patches/*.sh
tests/test-checks.sh >/dev/null
tests/check-syntax.sh release/*.sh webapp-build/*.sh
tests/test-release.sh >/dev/null
tests/test-git-isolation.sh >/dev/null
for f in tests/*.js tests/online/*.js tests/share/*.js app/note4all/bridge/bridge.js app/note4all/online/nav.js app/note4all/online/online.js app/note4all/online/editor.js app/note4all/online/graph.js editor-build/*.js; do node --check "$f"; done
node tests/check-bridge.js >/dev/null
python3 tests/check-l10n.py >/dev/null
# notDIRK style (0.5): one palette, WCAG AA contrast in light and dark, cyan never text, own fonts with their licence.
python3 tests/check-style.py >/dev/null
# No internal decision IDs in published files.
tests/check-ids.sh >/dev/null
# Every help popover's guide section exists in the three guides (skipped without the guides).
python3 tests/check-help-anchors.py >/dev/null
python3 tests/check-store.py >/dev/null
for f in $(git ls-files "*.php"); do php -l "$f" >/dev/null; done
tests/check-infoxml.sh
tests/check-private.sh
# The formatted editor (0.5): supply chain + reproducible bundle; with PW and CHROME its safe mode over the 432-sample corpus.
tests/check-editor-build.sh
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then node tests/online/check-editor-corpus.js; fi
# Online view: parser/sanitizer/renderer units (XSS corpus), editing (JoplinFormat, NoteWriter), read-only code, vendored licences; shared links: units.
php tests/online/unit.php >/dev/null
php tests/online/unit-locks.php >/dev/null
php tests/online/unit-edit.php >/dev/null
php tests/online/unit-writer.php >/dev/null
php tests/online/unit-struct.php >/dev/null
php tests/online/unit-export.php >/dev/null
php tests/online/unit-graph.php >/dev/null
php tests/online/unit-diff.php >/dev/null
php tests/share/unit.php >/dev/null
php tests/share/unit-image.php >/dev/null
python3 tests/online/check-readonly-code.py >/dev/null
python3 tests/online/check-testgate.py >/dev/null
python3 tests/online/check-vendor.py >/dev/null
# Source patches of the web app build on the upstream source (optional: JOPLIN_SRC = clone of the build's tag).
if [[ -n ${JOPLIN_SRC:-} ]]; then tests/check-source-patches.sh "$JOPLIN_SRC" >/dev/null; fi
if [[ $(docker inspect -f '{{.State.Running}}' "$C" 2>/dev/null) != true ]]; then
	echo "run.sh: test container $C is not running (README: Testing)." >&2; exit 1
fi
[[ -r $ENVFILE ]] || { echo "run.sh: ENVFILE $ENVFILE not readable" >&2; exit 1; }
[[ -f app/note4all/webapp/index~html.n4a ]] || ./fetch-webapp.sh
CONTAINER=$C ./deploy-test.sh >/dev/null
CONTAINER=$C NC=$NC ENVFILE=$ENVFILE WEBAPP=app/note4all/webapp tests/check-http.sh
CONTAINER=$C NC=$NC NOTES=$NOTES ENVFILE=$ENVFILE ADMINENV=$ADMINENV tests/check-origin.sh
CONTAINER=$C NC=$NC ENVFILE=$ENVFILE ADMINENV=$ADMINENV tests/check-delegation.sh
CONTAINER=$C tests/online/unit-in-container.sh >/dev/null
CONTAINER=$C NC=$NC tests/online/check-online.sh
CONTAINER=$C NC=$NC tests/online/check-graph.sh
CONTAINER=$C NC=$NC tests/online/check-edit.sh
CONTAINER=$C tests/online/check-lock.sh
CONTAINER=$C NC=$NC tests/online/check-filelock.sh
CONTAINER=$C NC=$NC tests/online/check-history.sh
CONTAINER=$C NC=$NC tests/online/check-write.sh
CONTAINER=$C tests/online/check-folder-gone.sh
CONTAINER=$C tests/online/check-bad-files.sh
CONTAINER=$C NC=$NC NOTES=$NOTES tests/share/check-share.sh
# The style and the help popovers in a browser (light, dark, phone); with SHOTS also their screenshots.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then CONTAINER=$C NC=$NC SHOTS=${SHOTS:+$SHOTS/style} tests/online/check-style-browser.sh; fi
# The usability fixes of 0.5 (links to notes, shortcuts, phone, trash date, Delete, rename, fresh lists) in a browser.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then CONTAINER=$C NC=$NC SHOTS=${SHOTS:+$SHOTS/ux} tests/online/check-ux-browser.sh; fi
# Settings and place on several devices (B37-B40 0.6): hidden items, view settings, the address, refresh on the phone.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then CONTAINER=$C NC=$NC SHOTS=${SHOTS:+$SHOTS/prefs} tests/online/check-prefs-browser.sh; fi
# Slow, hanging and failing answers (B25 "frozen columns"): time limits, "Wiederholen" in the column, one tree poll.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then CONTAINER=$C NC=$NC SHOTS=${SHOTS:+$SHOTS/robust} tests/online/check-robust-browser.sh; fi
# Quick note and the default notebook (B11 0.6): the head's button, Alt+N, the server's check of the setting.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then CONTAINER=$C NC=$NC SHOTS=${SHOTS:+$SHOTS/quick} tests/online/check-quick-browser.sh; fi
# The diagnostics log (B27 0.6): no titles, texts, search words or ids in the copied text; at most 500 events.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then CONTAINER=$C NC=$NC SHOTS=${SHOTS:+$SHOTS/diag} tests/online/check-diag-browser.sh; fi
# The navigation of 0.6 P1 (multi-select, drag, sort, favourites, pins, menus, symbols, sections) in a browser.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then CONTAINER=$C NC=$NC SHOTS=${SHOTS:+$SHOTS/nav} tests/online/check-nav-browser.sh; fi
# The network view (0.6 B36) in a browser: graph, mind map, keyboard, list, dark, phone, layout time.
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then CONTAINER=$C NC=$NC SHOTS=${SHOTS:+$SHOTS/graph} tests/online/check-graph-browser.sh; fi
# 0.6 note column: open in the editor (B16), note head (B22), links by dragging (B35).
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then CONTAINER=$C NC=$NC SHOTS=${SHOTS:+$SHOTS/note} tests/online/check-note-browser.sh; fi
tests/check-static.sh
if [[ -n ${JOPLIN_SYNC:-} ]]; then JOPLIN=${JOPLIN:?JOPLIN missing (JOPLIN_SYNC=1)} tests/online/check-joplin-sync.sh; fi
