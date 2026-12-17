#!/bin/bash
# The online view with a large collection (third review): N notes of about 20 KB text each (default 20 000, about
# 400 MB of note text). Builds the index step by step as the background job does (each step its own PHP process with
# memory_limit=512M, as a web request), measures time and peak memory per step, then searches over HTTP: a word that
# is in every note finds all of them, words that are in one note each find that note. Changes nothing but its own
# user (random password, never printed), which it removes at the end. Takes a few minutes and about 1 GB in the
# container.
# Usage: CONTAINER=n4a-x NC=http://127.0.0.1:8193 [BIG_NOTES=20000] tests/online/check-bigtext.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}
N=${BIG_NOTES:-20000}
U=n4a-big-$$
MAX_STEP_MS=${MAX_STEP_MS:-30000}; MAX_STEP_MB=${MAX_STEP_MB:-150}; MAX_SEARCH_MS=${MAX_SEARCH_MS:-10000}
fails=0; n=0
check() { n=$((n + 1)); if [[ $2 == 1 ]]; then echo "PASS $1"; else echo "FAIL $1${3:+: $3}"; fails=$((fails + 1)); fi; }
occ() { docker exec -u www-data "$C" php occ "$@"; }
pwfile=$(mktemp); chmod 600 "$pwfile"
cleanup() { occ user:delete "$U" >/dev/null 2>&1; rm -f "$pwfile"; }
trap cleanup EXIT
head -c 24 /dev/urandom | base64 | tr -dc A-Za-z0-9 | sed 's/^/N4a-/' > "$pwfile"
docker exec -u www-data -e OC_PASS="$(cat "$pwfile")" "$C" php occ user:add --password-from-env "$U" >/dev/null
DATA=$(docker exec -u www-data "$C" php occ config:system:get datadirectory)
# Notes: about 20 KB of words each; "gemeinsam" in all, "einzig<i>x" in note i (both at the start: the index keeps
# the first 20 000 characters of a note's text).
docker exec -u www-data "$C" php -r '
	[$dir, $n] = [$argv[1], (int)$argv[2]];
	mkdir($dir, 0770, true);
	mt_srand(7);
	$words = [];
	for ($i = 0; $i < 5000; $i++) { $words[] = substr(md5((string)$i), 0, mt_rand(3, 10)); }
	$F = str_repeat("e", 32);
	file_put_contents("$dir/$F.md", "Gross\n\nid: $F\nparent_id: \nupdated_time: 2025-01-01T00:00:00.000Z\ndeleted_time: 0\ntype_: 2");
	for ($i = 0; $i < $n; $i++) {
		$id = sprintf("%032x", $i + 1);
		$b = "gemeinsam einzig{$i}x";
		while (strlen($b) < 20000) { $b .= " " . $words[mt_rand(0, 4999)]; }
		file_put_contents("$dir/$id.md", "Notiz $i\n\n$b\n\nid: $id\nparent_id: $F\nupdated_time: 2025-01-01T00:00:00.000Z\nmarkup_language: 1\ndeleted_time: 0\ntype_: 1");
	}' "$DATA/$U/files/Joplin" "$N"
occ files:scan "$U" >/dev/null 2>&1
step() { # one step as the background job does it; prints "complete ms peak_mb"
	docker exec -u www-data "$C" php -d memory_limit=512M -r '
		require "/var/www/html/lib/base.php";
		\OCP\Server::get(\OCP\App\IAppManager::class)->loadApp("note4all");
		$i = \OCP\Server::get(\OCA\Note4All\Online\Index::class);
		$t = hrtime(true);
		$r = $i->load($argv[1], 3.0);
		printf("%d %d %d\n", $r !== null && $r["complete"], (hrtime(true) - $t) / 1e6, memory_get_peak_usage() / 1048576);' "$U" 2>&1 | tail -1
}
steps=0; worst_ms=0; worst_mb=0; done=0; bad=''
for ((s = 0; s < 400; s++)); do
	out=$(step)
	read -r complete ms mb <<<"$out"
	if [[ ! $complete =~ ^[01]$ ]]; then bad="step $s: ${out:0:200}"; break; fi
	steps=$((steps + 1)); ((ms > worst_ms)) && worst_ms=$ms; ((mb > worst_mb)) && worst_mb=$mb
	if [[ $complete == 1 ]]; then done=1; break; fi
done
echo "MEASURE {\"notes\": $N, \"steps\": $steps, \"worst_step_ms\": $worst_ms, \"worst_step_mb\": $worst_mb}"
check "index of $N notes complete, no step failed" "$done" "$bad"
check "each step under $MAX_STEP_MS ms and $MAX_STEP_MB MB (worst $worst_ms ms, $worst_mb MB)" "$(( worst_ms <= MAX_STEP_MS && worst_mb <= MAX_STEP_MB ))"
search() { # total of a search over HTTP and its time in ms
	local t0 t1 body
	t0=$(date +%s%N)
	body=$(curl -s -u "$U:$(cat "$pwfile")" -H 'X-Note4ALL: 1' -H 'Sec-Fetch-Site: same-origin' \
		"$NC/index.php/apps/note4all/online/api/notes?q=$1")
	t1=$(date +%s%N)
	echo "$(python3 -c 'import json, sys; print(json.loads(sys.stdin.read()).get("total", "x"))' <<<"$body" 2>/dev/null || echo x) $(( (t1 - t0) / 1000000 ))"
}
read -r total ms <<<"$(search gemeinsam)"
echo "MEASURE {\"search_all_ms\": $ms}"
check "search for a word in every note finds all $N" "$([[ $total == "$N" ]] && echo 1 || echo 0)" "total $total"
check "search under $MAX_SEARCH_MS ms ($ms ms)" "$(( ms <= MAX_SEARCH_MS ))"
missing=0
for i in 0 1 $((N / 3)) $((N / 2)) $((N - 2)) $((N - 1)) $((RANDOM % N)) $((RANDOM % N)); do
	read -r total ms <<<"$(search "einzig${i}x")"
	[[ $total == 1 ]] || missing=$((missing + 1))
done
check "words of single notes found (8 samples, first, middle, last)" "$(( missing == 0 ))" "$missing not found"
echo "$n checks, $fails failed"
exit $((fails > 0))
