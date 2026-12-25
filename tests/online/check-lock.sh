#!/bin/bash
# The online view's index lock (IndexStore::claim) after a process that held it died, in a test container with the app
# deployed (PHP in the container with Nextcloud's own locking provider, no HTTP):
# 1. fatal error (memory) while holding it: Nextcloud's shutdown handler releases it, the next claim succeeds;
# 2. killed hard (SIGKILL: no shutdown handler, e.g. the OOM killer or a web server's request timeout): the lock stays
#    in the locking provider (TTL 1 h); a fresh lock is respected, one older than online_lock_stale seconds (default
#    300, here 5) is taken over;
# 3. races: 8 processes claim at once, in 6 normal rounds and 10 after a killed holder: exactly one wins.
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

# Heartbeat of a long step (third review): beat() renews it for the holder, not for another process.
run_t() { docker exec "$C" sh -c "cat $DATA/appdata_*/note4all/online/$(printf %s "$U" | sha256sum | cut -c1-64).run 2>/dev/null | cut -d: -f1"; }
DATA=$(occ config:system:get datadirectory)
php_store '$s->claim($u); echo "x";' >/dev/null # holder ends without release (lock freed by the shutdown handler)
before=$(run_t)
check 'heartbeat of the holder present' "$([[ $before =~ ^[0-9]{10}$ ]] && echo yes)" 'yes'
sleep 2
php_store '$s->beat($u); echo "x";' >/dev/null # another process: holds no token
check 'beat of a process without the lock changes nothing' "$(run_t)" "$before"
out=$(docker exec -u www-data "$C" php -r '
	require "/var/www/html/lib/base.php";
	\OCP\Server::get(\OCP\App\IAppManager::class)->loadApp("note4all");
	$s = \OCP\Server::get(\OCA\Note4All\Online\IndexStore::class);
	$u = $argv[1];
	$s->release($u); // the lock of the call before (released by its shutdown handler already)
	$s->claim($u);
	$f = glob($argv[2] . "/appdata_*/note4all/online/" . hash("sha256", $u) . ".run")[0];
	$t0 = (int)explode(":", file_get_contents($f))[0];
	sleep(2); clearstatcache();
	$s->beat($u);
	$t1 = (int)explode(":", file_get_contents($f))[0];
	echo $t1 > $t0 ? "renewed" : "same";
	$s->release($u);' "$U" "$DATA" 2>&1 | tail -1)
check 'beat of the holder renews the heartbeat' "$out" 'renewed'

# Heartbeat gone on disk while the file cache still knows it (the holder releasing: run file deleted, or written at the
# same moment): another request asks for the lock and must get "busy", not a server error (GenericFileException seen
# 2026-12-25 on the note view right after saving an edit).
php_store 'echo $s->claim($u) ? "claimed\n" : "busy\n"; posix_kill(getmypid(), SIGKILL);' >/dev/null
docker exec "$C" sh -c "rm -f $DATA/appdata_*/note4all/online/$(printf %s "$U" | sha256sum | cut -c1-64).run"
check 'heartbeat missing on disk (still in the file cache): busy, no error' "$(php_store 'try { echo $s->claim($u) ? "yes" : "no"; } catch (\Throwable $e) { echo get_class($e); }' | tail -1)" 'no'
# Back to a stale heartbeat on disk: the next claim takes the lock over, then it is free for the races below.
docker exec -u www-data "$C" sh -c "printf 1:aaaaaaaaaaaaaaaa > \$(echo $DATA/appdata_*/note4all/online)/$(printf %s "$U" | sha256sum | cut -c1-64).run"
check 'after that a stale heartbeat is taken over as before' "$(php_store '$c = $s->claim($u); echo $c ? "yes" : "no"; if ($c) { $s->release($u); }' | tail -1)" 'yes'

# Races (second review): 8 processes claim within 0.2 s, a winner holds the lock 3 s. Exactly one may win,
# in normal rounds (the last holder released it) and after the holder was killed (heartbeat older than 5 s).
race() {
	local start=$(( $(date +%s) + 4 )) i
	for i in 1 2 3 4 5 6 7 8; do
		docker exec -u www-data "$C" php -r '
			require "/var/www/html/lib/base.php";
			\OCP\Server::get(\OCP\App\IAppManager::class)->loadApp("note4all");
			$s = \OCP\Server::get(\OCA\Note4All\Online\IndexStore::class);
			time_sleep_until((float)$argv[2] + 0.004 * (int)$argv[3]); // staggered by 4 ms: also claimers just after a take-over
			if ($s->claim($argv[1])) { echo "won\n"; sleep(3); $s->release($argv[1]); }' "$U" "$start" "$i" 2>&1 &
	done
	wait
}
for r in 1 2 3 4 5 6; do
	check "race, normal round $r: one winner" "$(race | grep -c '^won')" '1'
done
for r in $(seq 1 10); do
	php_store 'echo $s->claim($u) ? "claimed\n" : "busy\n"; posix_kill(getmypid(), SIGKILL);' >/dev/null
	sleep 7
	check "race after a killed holder, round $r: one winner" "$(race | grep -c '^won')" '1'
done
echo "$n checks, $fails failed"
exit $((fails > 0))
