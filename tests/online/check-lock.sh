#!/bin/bash
# The online view's index lock (IndexStore::claim) after a process that held it died, in a test container with the app
# deployed (PHP in the container with Nextcloud's own locking provider, no HTTP):
# 1. fatal error (memory) while holding it: Nextcloud's shutdown handler releases it, the next claim succeeds;
# 2. killed hard (SIGKILL: no shutdown handler, e.g. the OOM killer or a web server's request timeout): the lock stays
#    in the locking provider (TTL 1 h); a fresh lock is respected, one older than online_lock_stale seconds (default
#    300, here 5) is taken over.
# Uses a user id that does not exist (only the lock and its heartbeat file in the app data); removes both at the end.
# Usage: CONTAINER=n4a020-nc tests/online/check-lock.sh
set -u
C=${CONTAINER:?CONTAINER missing}
U=n4a-locktest-$$
fails=0; n=0
check() { n=$((n + 1)); if [[ $2 == "$3" ]]; then echo "PASS $1"; else echo "FAIL $1: want $3, got $2"; fails=$((fails + 1)); fi; }
occ() { docker exec -u www-data "$C" php occ "$@"; }
php_store() { # $1 = PHP code with $s = IndexStore, $u = user id; extra args to php before -r
	local code=$1; shift
	docker exec -u www-data "$C" php "$@" -r '
		require "/var/www/html/lib/base.php";
		\OCP\Server::get(\OCP\App\IAppManager::class)->loadApp("note4all");
		$s = \OCP\Server::get(\OCA\Note4All\Online\IndexStore::class);
		$u = $argv[1];
		'"$code" "$U" 2>&1
}
# The test containers are shared: the app config is changed only under the lock of tests/online/check-online.sh.
LOCK=/tmp/note4all-config-test.lock; locked=
cleanup() {
	if [[ -n $locked ]]; then
		occ config:app:delete note4all online_lock_stale >/dev/null 2>&1
		php_store '$s->release($u); $s->delete($u);' >/dev/null
		docker exec "$C" rmdir "$LOCK" 2>/dev/null
	fi
}
trap cleanup EXIT
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }

out=$(php_store 'echo $s->claim($u) ? "claimed\n" : "busy\n"; $a = []; while (true) { $a[] = str_repeat("x", 1 << 20); }' -d memory_limit=64M)
check 'fatal error while holding the lock (setup)' "$(grep -c '^claimed' <<<"$out")/$(grep -c 'Allowed memory size' <<<"$out")" '1/1'
check 'after a fatal error the lock is free (shutdown handler)' "$(php_store '$c = $s->claim($u); echo $c ? "yes" : "no"; if ($c) { $s->release($u); }')" 'yes'

out=$(php_store 'echo $s->claim($u) ? "claimed\n" : "busy\n"; posix_kill(getmypid(), SIGKILL); sleep(5);')
check 'killed while holding the lock (setup)' "$(grep -c '^claimed' <<<"$out")" '1'
check 'lock of a killed process respected while fresh' "$(php_store 'echo $s->claim($u) ? "yes" : "no";')" 'no'
occ config:app:set note4all online_lock_stale --value=5 >/dev/null
sleep 7
check 'lock older than online_lock_stale taken over' "$(php_store '$c = $s->claim($u); echo $c ? "yes" : "no"; if ($c) { $s->release($u); }')" 'yes'
check 'after the take-over the lock works as before' "$(php_store '$c = $s->claim($u); echo $c ? "yes" : "no"; if ($c) { $s->release($u); }')" 'yes'
echo "$n checks, $fails failed"
exit $((fails > 0))
