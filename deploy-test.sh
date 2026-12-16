#!/bin/bash
# Copies the app into a local throwaway test container (CONTAINER=<name>) and enables it.
set -euo pipefail
cd "$(dirname "$0")"
# No default: the container must run a Nextcloud version allowed in appinfo/info.xml (33-35).
C=${CONTAINER:?CONTAINER missing, e.g. CONTAINER=nc-v33 ./deploy-test.sh}
docker exec "$C" rm -rf /var/www/html/custom_apps/note4all
docker cp app/note4all "$C":/var/www/html/custom_apps/
docker exec "$C" chown -R www-data:www-data /var/www/html/custom_apps/note4all
# Same version, maybe a newer schema: without installed_version, enabling installs the app again and runs its
# migrations (they skip what exists). The app's config stays.
docker exec -u www-data "$C" php occ app:disable note4all >/dev/null 2>&1 || true
docker exec -u www-data "$C" php occ config:app:delete note4all installed_version >/dev/null
docker exec -u www-data "$C" php occ app:enable note4all
docker exec "$C" apachectl -k graceful 2>/dev/null   # drop cached PHP (opcache)
