#!/bin/bash
# The online view's index when the sync folder cannot be read (second review): a sync folder on an external storage
# that is offline for a moment keeps its index; only a sync folder that does not exist removes it (under the lock).
# In a test container with the app deployed: enables files_external for the run (and disables it again if it was
# off), a user of its own with a local external storage as sync folder (Joplin CLI fixtures), PHP in the container
# (Index::load as the background job runs it, no HTTP). Removes user, mount and folder at the end.
# Usage: CONTAINER=n4afix2-nc tests/online/check-folder-gone.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}
U=n4a-gone-$$
D=/srv/$U
fails=0; n=0
check() { n=$((n + 1)); if [[ $2 == "$3" ]]; then echo "PASS $1"; else echo "FAIL $1: want $3, got $2"; fails=$((fails + 1)); fi; }
occ() { docker exec -u www-data "$C" php occ "$@"; }
state() { # index stored for the user? and what load() answers
	docker exec -u www-data "$C" php -r '
		require "/var/www/html/lib/base.php";
		\OCP\Server::get(\OCP\App\IAppManager::class)->loadApp("note4all");
		$i = \OCP\Server::get(\OCA\Note4All\Online\Index::class);
		$s = \OCP\Server::get(\OCA\Note4All\Online\IndexStore::class);
		try { $r = $i->load($argv[1], 30.0); $l = $r === null ? "null" : ($r["complete"] ? "complete" : "partial"); }
		catch (\Throwable $e) { $l = "error"; }
		$v = (new \ReflectionClassConstant(\OCA\Note4All\Online\Index::class, "VERSION"))->getValue(); // the current index version
		echo $l, " ", $s->read($argv[1], $v) === null ? "no-index" : "index";' "$U" 2>/dev/null | tail -1
}
LOCK=/tmp/note4all-config-test.lock; locked=; ext_was=; mount=
cleanup() {
	if [[ -n $locked ]]; then
		docker exec "$C" sh -c "[ -d $D.off ] && mv $D.off $D" 2>/dev/null
		[[ -n $mount ]] && occ files_external:delete --yes "$mount" >/dev/null 2>&1
		occ user:delete "$U" >/dev/null 2>&1
		docker exec "$C" rm -rf "$D"
		[[ $ext_was == no ]] && occ app:disable files_external >/dev/null 2>&1
		docker exec "$C" rmdir "$LOCK" 2>/dev/null
	fi
}
trap cleanup EXIT
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
ext_was=$(occ app:list --output=json | python3 -c "import json, sys; print('yes' if 'files_external' in json.load(sys.stdin)['enabled'] else 'no')")
occ app:enable files_external >/dev/null
docker exec -u www-data -e OC_PASS="N4a-$(head -c 18 /dev/urandom | base64 | tr -dc A-Za-z0-9)" "$C" php occ user:add --password-from-env "$U" >/dev/null
docker exec "$C" mkdir -p "$D"
docker cp -q tests/online/fixtures/joplin-cli-3.7.4/plain/. "$C:$D/"
docker exec "$C" chown -R www-data:www-data "$D"
mount=$(occ files_external:create /ExtJoplin local null::null -c datadir="$D" | grep -oE '[0-9]+$')
occ files_external:applicable --add-user "$U" "$mount" >/dev/null
occ user:setting "$U" note4all online_folder ExtJoplin
occ files:scan "$U" >/dev/null 2>&1; occ files:scan "$U" >/dev/null 2>&1

check 'index built from the external storage' "$(state)" 'complete index'
docker exec "$C" mv "$D" "$D.off"   # the external storage is gone for a moment (server down, share offline)
check 'external storage offline: no error, index kept' "$(state)" 'null index'
docker exec "$C" mv "$D.off" "$D"
check 'readable again: index used' "$(state)" 'complete index'
occ user:setting "$U" note4all online_folder Gibt-es-nicht
check 'sync folder does not exist: index removed' "$(state)" 'null no-index'
echo "$n checks, $fails failed"
exit $((fails > 0))
