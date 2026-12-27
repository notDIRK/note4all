#!/bin/bash
# tests/online/unit.php (and unit-locks.php, unit-edit.php, unit-writer.php, tests/share/unit.php) with the PHP of a test container (Nextcloud 33-35 images: PHP 8.5 with \Dom\HTMLDocument,
# the HTML parser the renderer limits are measured for; the host may have an older PHP with libxml). Copies the
# app's lib/ and tests/online/ to a temporary folder in the container and removes it afterwards.
# Usage: CONTAINER=nc-v35 tests/online/unit-in-container.sh
set -euo pipefail
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}
D=/tmp/n4a-unit-$$
trap 'docker exec "$C" rm -rf "$D" >/dev/null 2>&1 || true' EXIT
docker exec "$C" mkdir -p "$D/app/note4all" "$D/tests"
docker cp -q app/note4all/lib "$C:$D/app/note4all/"
docker cp -q tests/online "$C:$D/tests/"
docker cp -q tests/share "$C:$D/tests/"
docker exec "$C" php -r 'echo "unit.php with PHP ", PHP_VERSION, "\n";'
docker exec "$C" php "$D/tests/online/unit.php"
docker exec "$C" php "$D/tests/online/unit-locks.php"
docker exec "$C" php "$D/tests/online/unit-edit.php"
docker exec "$C" php "$D/tests/online/unit-writer.php"
docker exec "$C" php "$D/tests/online/unit-struct.php"
docker exec "$C" php "$D/tests/online/unit-userdata.php"
docker exec "$C" php "$D/tests/online/unit-export.php"
docker exec "$C" php "$D/tests/online/unit-graph.php"
docker exec "$C" php "$D/tests/share/unit.php"
