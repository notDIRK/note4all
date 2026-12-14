#!/bin/bash
# All checks except the browser test, in one command:
# static checks, self-tests of the checks, info.xml schema, private-data scan, deploy to a running test container, HTTP checks.
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 ENVFILE=<file with NC_USER/NC_PASS> tests/run.sh
set -euo pipefail
cd "$(dirname "$0")/.."
C=${CONTAINER:?CONTAINER missing (running Nextcloud 33-35 test container, see README)}
: "${NC:?NC missing, e.g. http://127.0.0.1:8183}" "${ENVFILE:?ENVFILE missing}"
tests/check-syntax.sh tests/*.sh fetch-webapp.sh deploy-test.sh patches/*.sh
tests/test-checks.sh >/dev/null
node --check tests/check-browser.js
node --check app/note4all/bridge/bridge.js
for f in $(git ls-files "*.php"); do php -l "$f" >/dev/null; done
tests/check-infoxml.sh
tests/check-private.sh
if [[ $(docker inspect -f '{{.State.Running}}' "$C" 2>/dev/null) != true ]]; then
	echo "run.sh: test container $C is not running (README: Testing)." >&2; exit 1
fi
[[ -r $ENVFILE ]] || { echo "run.sh: ENVFILE $ENVFILE not readable" >&2; exit 1; }
[[ -f app/note4all/webapp/index.html ]] || ./fetch-webapp.sh
CONTAINER=$C ./deploy-test.sh >/dev/null
NC=$NC ENVFILE=$ENVFILE WEBAPP=app/note4all/webapp tests/check-http.sh
