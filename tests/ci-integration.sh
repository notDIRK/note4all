#!/bin/bash
# Integration test as run in CI, and locally the same way: throwaway Nextcloud <major> in Docker, a test
# user, the app deployed, then the HTTP checks. Passwords are random, made at run time and never printed.
# Usage: tests/ci-integration.sh <nextcloud major, e.g. 33> [host port, default 8080]
set -euo pipefail
cd "$(dirname "$0")/.."
V=${1:?Nextcloud major version missing, e.g. 33}
P=${2:-8080}
C=note4all-ci-$V
T=$(mktemp -d)
trap 'docker rm -f "$C" >/dev/null 2>&1 || true; rm -rf "$T"' EXIT
rnd() { printf '%sAa1' "$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9')"; }
AP=$(rnd); UP=$(rnd)
if [[ -n ${GITHUB_ACTIONS:-} ]]; then echo "::add-mask::$AP"; echo "::add-mask::$UP"; fi

docker run -d --name "$C" -p "127.0.0.1:$P:80" -e SQLITE_DATABASE=nc -e NEXTCLOUD_ADMIN_USER=admin \
	-e NEXTCLOUD_ADMIN_PASSWORD="$AP" -e NEXTCLOUD_TRUSTED_DOMAINS="localhost 127.0.0.1" \
	"mirror.gcr.io/library/nextcloud:$V-apache" >/dev/null
for _ in $(seq 1 100); do
	curl -sf "http://127.0.0.1:$P/status.php" | grep -q '"installed":true' && break
	sleep 3
done
curl -sf "http://127.0.0.1:$P/status.php" | grep -q '"installed":true' || { docker logs --tail 50 "$C"; exit 1; }
docker exec "$C" php -r 'echo "PHP ", PHP_VERSION, "\n";'
docker exec -u www-data "$C" php occ status | grep -E 'version'

docker exec -u www-data -e OC_PASS="$UP" "$C" php occ user:add --password-from-env ci-user >/dev/null
printf 'NC_USER=ci-user\nNC_PASS=%s\n' "$UP" > "$T/nc.env"
printf 'ADMIN_PASS=%s\n' "$AP" > "$T/admin.env"
# A second name of the same Nextcloud for the notes address (curl resolves it to 127.0.0.1 itself).
docker exec -u www-data "$C" php occ config:system:set trusted_domains 3 --value=notes.n4a.test >/dev/null

[[ -f app/note4all/webapp/index~html.n4a ]] || ./fetch-webapp.sh
CONTAINER=$C ./deploy-test.sh
CONTAINER=$C NC=http://127.0.0.1:$P ENVFILE=$T/nc.env WEBAPP=app/note4all/webapp tests/check-http.sh
CONTAINER=$C NC=http://127.0.0.1:$P NOTES=http://notes.n4a.test:$P ENVFILE=$T/nc.env ADMINENV=$T/admin.env tests/check-origin.sh
CONTAINER=$C NC=http://127.0.0.1:$P ENVFILE=$T/nc.env ADMINENV=$T/admin.env tests/check-delegation.sh
php tests/online/unit.php
php tests/online/unit-locks.php
php tests/online/unit-edit.php
php tests/online/unit-writer.php
php tests/online/unit-struct.php
php tests/online/unit-export.php
php tests/online/unit-graph.php
php tests/online/unit-diff.php
php tests/share/unit.php
php tests/share/unit-image.php
CONTAINER=$C tests/online/unit-in-container.sh # PHP 8.5 (\Dom\HTMLDocument): renderer limits as on the server
python3 tests/online/check-readonly-code.py
python3 tests/online/check-testgate.py
python3 tests/online/check-vendor.py
CONTAINER=$C NC=http://127.0.0.1:$P tests/online/check-online.sh
CONTAINER=$C NC=http://127.0.0.1:$P tests/online/check-graph.sh
CONTAINER=$C NC=http://127.0.0.1:$P tests/online/check-edit.sh
CONTAINER=$C NC=http://127.0.0.1:$P tests/online/check-filelock.sh
CONTAINER=$C tests/online/check-lock.sh
CONTAINER=$C NC=http://127.0.0.1:$P tests/online/check-history.sh
CONTAINER=$C NC=http://127.0.0.1:$P tests/online/check-write.sh
CONTAINER=$C tests/online/check-folder-gone.sh
CONTAINER=$C tests/online/check-bad-files.sh
CONTAINER=$C NC=http://127.0.0.1:$P NOTES=http://notes.n4a.test:$P tests/share/check-share.sh
tests/check-static.sh
