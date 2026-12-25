#!/bin/bash
# A real Joplin client against "edit a note in the online view" (0.4, BEARBEITEN-0.4.md §11.4; the steps are in
# tests/online/check-joplin-sync.py). Slow (a few minutes), so not part of run.sh unless JOPLIN_SYNC=1 is set there.
#
# Starts its OWN throwaway Nextcloud container (name n4a-synctest, label n4a.synctest=1, bound to 127.0.0.1 only),
# deploys the app of this tree, adds one test user (random password, never printed), runs the Joplin terminal app
# with the Nextcloud sync target against it, and removes the container with its anonymous volume at the end
# (docker rm -f -v; KEEP=1 keeps it for debugging). A container of that name without the label is never touched.
# Synthetic data only.
#
# The Joplin terminal app: npm package `joplin` in a scratch dir (3.7.1 is the newest on npm, 2026-12-24); its sqlite3
# needs its install script, run for that one package only (the global ignore-scripts stays):
#   mkdir jcli && cd jcli && echo '{"private":true}' > package.json && npm install joplin@3.7.1 \
#     && npm rebuild sqlite3 --ignore-scripts=false
# (PW is the playwright-core path, as in the other browser checks; the test user's password is UPW.)
# Usage: JOPLIN=<jcli>/node_modules/joplin/main.js PW=<playwright-core> CHROME=<chromium> [IMAGE=nextcloud:34-apache] [PORT=8190] [SYNC_NAME=n4a-synctest] [KEEP=1] \
#        [SABOTAGE=notime|overwrite|conflictflag|e2ee|presync|dropfile|restore|createbody|propsnotime|notag|trash] tests/online/check-joplin-sync.sh
# SABOTAGE runs a probe that must make the checks fail (exit 1): notime = the server keeps updated_time (step 3),
# overwrite = the version check is skipped (step 5), conflictflag = the copy is written with is_conflict 1 (step 5),
# e2ee = the E2EE refusal is removed (step 7), presync = A syncs its local change first (step 4), dropfile = a note
# file is missing on the server before client B syncs (step 6), restore = a restore writes another text (step 6b);
# stage C (step 6c): createbody = a new note is written without its text, propsnotime = a move/trash keeps updated_time,
# notag = a note-tag link names note and tag the wrong way round, trash = "trash" writes deleted_time 0. All but
# presync and dropfile patch the deployed app in the container.
set -u
cd "$(dirname "$0")/../.."
JOPLIN=${JOPLIN:?JOPLIN missing: path to the Joplin terminal app main.js (see the header of this script)}
[[ -f $JOPLIN ]] || { echo "JOPLIN $JOPLIN not found" >&2; exit 2; }
IMAGE=${IMAGE:-nextcloud:34-apache}
PORT=${PORT:-8190}
C=${SYNC_NAME:-n4a-synctest}   # another name for a second run in parallel (e.g. another worktree)
NC=http://127.0.0.1:$PORT
SAB=${SABOTAGE:-}
case $SAB in ''|notime|overwrite|conflictflag|e2ee|presync|dropfile|restore|createbody|propsnotime|notag|trash) ;; *) echo "unknown SABOTAGE $SAB" >&2; exit 2;; esac
WORK=$(mktemp -d)
cleanup() {
	[[ -z ${KEEP:-} ]] && docker rm -f -v "$C" >/dev/null 2>&1
	rm -rf "$WORK"
}
if docker inspect "$C" >/dev/null 2>&1; then
	if [[ $(docker inspect -f '{{index .Config.Labels "n4a.synctest"}}' "$C") != 1 ]]; then
		echo "refused: a container $C exists that this script did not start" >&2; rm -rf "$WORK"; exit 3
	fi
	docker rm -f -v "$C" >/dev/null   # leftover of an interrupted run of this script
fi
trap cleanup EXIT
rnd() { printf '%sAa1' "$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9')"; }
docker run -d --name "$C" --label n4a.synctest=1 -p "127.0.0.1:$PORT:80" -e SQLITE_DATABASE=nc -e NEXTCLOUD_ADMIN_USER=admin \
	-e NEXTCLOUD_ADMIN_PASSWORD="$(rnd)" -e NEXTCLOUD_TRUSTED_DOMAINS="localhost 127.0.0.1" "$IMAGE" >/dev/null \
	|| { echo "FAIL setup: container" >&2; exit 1; }
for _ in $(seq 1 100); do
	curl -sf "$NC/status.php" | grep -q '"installed":true' && break
	sleep 3
done
curl -sf "$NC/status.php" | grep -q '"installed":true' || { echo "FAIL setup: Nextcloud did not come up" >&2; docker logs --tail 30 "$C"; exit 1; }
CONTAINER=$C ./deploy-test.sh >/dev/null || { echo "FAIL setup: deploy" >&2; exit 1; }

# Sabotage probes of the server: patch the deployed copy only (the tree stays as it is).
patch() { # file, sed expression; the line must change
	local f=/var/www/html/custom_apps/note4all/lib/Online/$1 a b
	a=$(docker exec "$C" sha256sum "$f"); docker exec "$C" sed -i "$2" "$f"; b=$(docker exec "$C" sha256sum "$f")
	[[ $a != "$b" ]] || { echo "FAIL setup: sabotage $SAB did not apply" >&2; exit 1; }
	docker exec "$C" apachectl -k graceful 2>/dev/null
}
case $SAB in
	notime) patch JoplinFormat.php 's/return max(\$now, \$old + 1);/return $old;/' ;;
	overwrite) patch NoteWriter.php 's/if (\$current === null || !hash_equals(\$current, \$ver))/if ($current === null)/' ;;
	conflictflag) patch JoplinFormat.php "s/'is_conflict' => '0', 'is_shared' => '0', 'share_id' => '', 'conflict_original_id'/'is_conflict' => '1', 'is_shared' => '0', 'share_id' => '', 'conflict_original_id'/" ;;
	e2ee) patch JoplinFormat.php "s/return \$v || \$active !== '' || \$keys !== \[\] ? 'e2ee' : null;/return null;/" ;;
	createbody) patch NoteWriter.php "s/JoplinFormat::newNote(\$id, \$folderId, \$title, \$body,/JoplinFormat::newNote(\$id, \$folderId, \$title, '',/" ;;
	propsnotime) patch JoplinFormat.php "s/\$set\['updated_time'\] = self::isoTime(\$ms);/\$set['updated_time'] = \$old['props']['updated_time'] ?? '';/" ;;
	notag) patch JoplinFormat.php "s/'note_id' => \$note, 'tag_id' => \$tag\]/'note_id' => \$tag, 'tag_id' => \$note]/" ;;
	trash) patch NoteWriter.php "s/\['deleted_time' => JoplinFormat::NOW\]/['deleted_time' => '0']/" ;;
	restore) patch ../Controller/EditController.php "s/\$body = JoplinFormat::cleanBody(\$v\['item'\]\['body'\]);/\$body = 'not the old text';/" ;;
esac

U=n4a-st1
UPW="N4a-$(rnd)"
docker exec -u www-data -e OC_PASS="$UPW" "$C" php occ user:add --password-from-env "$U" >/dev/null || { echo "FAIL setup: user" >&2; exit 1; }
[[ $(curl -s -o /dev/null -w '%{http_code}' -u "$U:$UPW" -X MKCOL "$NC/remote.php/dav/files/$U/Joplin") == 201 ]] \
	|| { echo "FAIL setup: sync folder" >&2; exit 1; }
DATA=$(docker exec -u www-data "$C" php occ config:system:get datadirectory)
echo "Nextcloud $(curl -s "$NC/status.php" | python3 -c 'import json,sys; print(json.load(sys.stdin)["versionstring"])'), Joplin terminal app $(node -p "require('$(dirname "$JOPLIN")/package.json').version")${SAB:+, SABOTAGE=$SAB}"
NC=$NC CONTAINER=$C DATA=$DATA JOPLIN=$JOPLIN WORK=$WORK ST_USER=$U ST_PASS=$UPW SABOTAGE=$SAB python3 tests/online/check-joplin-sync.py
