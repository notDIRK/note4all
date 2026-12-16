#!/bin/bash
# The notes address over https (D-b83): the login cookie is then __Host-n4a_session (Secure, Path=/, no Domain),
# which plain http test runs cannot show. Nextcloud (a test container) behind tests/tls-proxy.js: Nextcloud at
# https://cloud.n4a-other.test:<port>, notes address https://notes.n4a.test:<port> (different sites), the app's test
# switch off (the setup of a real server). Runs check-origin.sh and, with PW/CHROME, check-notes-origin.js.
# Usage: CONTAINER=nc-v35 ENVFILE=<file with NC_USER/NC_PASS> ADMINENV=<file with ADMIN_PASS> \
#        [PW=<playwright-core> CHROME=<chrome> PROFILE=<empty dir> EXPECT_NOTE=..] [HTTPS_PORT=9485] tests/run-https.sh
# It sets trusted_proxies (the container network's gateway: the proxy's address as Nextcloud sees it) for the run and
# adds cloud.n4a-other.test to trusted_domains (stays).
set -u
C=${CONTAINER:?CONTAINER missing}; : "${ENVFILE:?}" "${ADMINENV:?}"
cd "$(dirname "$0")/.."
occ() { docker exec -u www-data "$C" php occ "$@"; }
LP=$(docker port "$C" 80 | head -1); LP=${LP##*:}; HP=${HTTPS_PORT:-$((LP + 1300))}
GW=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$C")
old=$(occ config:system:get trusted_proxies --output=json 2>/dev/null)
occ config:system:set trusted_proxies 0 --value="$GW" >/dev/null
if ! occ config:system:get trusted_domains | grep -qx 'cloud.n4a-other.test'; then
	occ config:system:set trusted_domains "$(occ config:system:get trusted_domains | wc -l)" --value=cloud.n4a-other.test >/dev/null
fi
log=$(mktemp); node tests/tls-proxy.js "$HP" "$LP" >"$log" 2>&1 & proxy=$!
cleanup() {
	kill $proxy 2>/dev/null; rm -f "$log"
	if [[ -n $old && $old != null ]]; then occ config:system:set trusted_proxies --type=json --value="$old" >/dev/null 2>&1 || true
	else occ config:system:delete trusted_proxies >/dev/null; fi
}
trap cleanup EXIT
for i in $(seq 1 50); do grep -q ready "$log" && break; sleep 0.2; done
grep -q ready "$log" || { echo "FAIL tls proxy did not start: $(cat "$log")"; exit 1; }
export NC="https://cloud.n4a-other.test:$HP" NOTES="https://notes.n4a.test:$HP"
echo "INFO Nextcloud $NC, notes $NOTES (via tls-proxy.js to port $LP)"
rc=0
CONTAINER=$C tests/check-origin.sh || rc=1
if [[ -n ${PW:-} && -n ${CHROME:-} ]]; then
	CONTAINER=$C node tests/check-notes-origin.js || rc=1
fi
exit $rc
