#!/bin/bash
# Sync files the index cannot read (third review): a step that runs out of memory on a file must not stop the index
# for good. A user of its own (removed at the end) with a normal note, a 32 MB file without properties (not a sync
# item; the whole-file fallback once read and split it: out of memory in every step) and a 15 MB encrypted note
# (properties longer than the tail: read whole). Steps as the background job does them, each in its own PHP process:
# 1. memory_limit=512M (as a web request): the index completes, the normal and the encrypted note are in it;
# 2. memory_limit=48M, index removed first: the step that dies on the encrypted note is not repeated, the next one
#    skips that file and the index completes.
# Usage: CONTAINER=n4a-x tests/online/check-bad-files.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}
U=n4a-bad-$$
fails=0; n=0
check() { n=$((n + 1)); if [[ $2 == "$3" ]]; then echo "PASS $1"; else echo "FAIL $1: want $3, got $2"; fails=$((fails + 1)); fi; }
occ() { docker exec -u www-data "$C" php occ "$@"; }
cleanup() { occ user:delete "$U" >/dev/null 2>&1; }
trap cleanup EXIT
docker exec -u www-data -e OC_PASS="N4a-$(head -c 18 /dev/urandom | base64 | tr -dc A-Za-z0-9)" "$C" php occ user:add --password-from-env "$U" >/dev/null
DATA=$(occ config:system:get datadirectory)
docker exec -u www-data "$C" php -r '
	$d = $argv[1]; mkdir($d, 0770, true);
	$F = str_repeat("f", 32); $A = str_repeat("1", 32); $B = str_repeat("2", 32); $E = str_repeat("3", 32);
	$p = fn ($id, $t, $x = "") => "\n\nid: $id\nparent_id: " . ($t === 1 ? $F : "") . "\nupdated_time: 2025-01-01T00:00:00.000Z\n{$x}deleted_time: 0\ntype_: $t";
	file_put_contents("$d/$F.md", "Buch" . $p($F, 2));
	file_put_contents("$d/$A.md", "Normal\n\nHallo" . $p($A, 1));
	file_put_contents("$d/$B.md", str_repeat("x\n", 16 * 1048576));
	file_put_contents("$d/$E.md", "id: $E\nparent_id: $F\nencryption_applied: 1\nencryption_cipher_text: " . str_repeat("Q", 15 * 1048576) . "\nupdated_time: 2025-01-01T00:00:00.000Z\ntype_: 1");
' "$DATA/$U/files/Joplin"
occ files:scan "$U" >/dev/null 2>&1
php_index() { # $1 memory_limit, $2 code with $i = Index, $s = IndexStore, $u = user
	docker exec -u www-data "$C" php -d memory_limit="$1" -r '
		require "/var/www/html/lib/base.php";
		\OCP\Server::get(\OCP\App\IAppManager::class)->loadApp("note4all");
		$i = \OCP\Server::get(\OCA\Note4All\Online\Index::class);
		$s = \OCP\Server::get(\OCA\Note4All\Online\IndexStore::class);
		$u = $argv[1];
		'"$2" "$U" 2>&1 | grep -E '^(R |ok)|Fatal|Uncaught' | tail -1
}
steps() { # $1 memory_limit: steps until complete (at most 12); prints "complete steps fatal-steps items"
	local k out fatal=0 complete=0
	for ((k = 1; k <= 12; k++)); do
		out=$(php_index "$1" '$r = $i->load($u, 3.0); $ids = array_map(fn ($id) => ((string)$id)[0], array_keys($r["items"] ?? [])); sort($ids); echo "R ", (int)($r !== null && $r["complete"]), " ", implode(",", $ids), "\n";')
		if [[ $out == R\ * ]]; then
			read -r _ complete items <<<"$out"
			[[ $complete == 1 ]] && break
		else
			fatal=$((fatal + 1)); [[ -n ${DEBUG:-} ]] && echo "step $k: ${out:0:300}" >&2
		fi
	done
	echo "$complete $k $fatal ${items:-}"
}
read -r complete k fatal items <<<"$(steps 512M)"
check '512M: index complete' "$complete" 1
check '512M: no step died' "$fatal" 0
check '512M: notebook, normal and encrypted note indexed, the file without properties not' "$items" '1,3,f'
php_index 512M '$s->delete($u); echo "ok";' >/dev/null
read -r complete k fatal items <<<"$(steps 48M)"
check '48M: index complete after the step that died' "$complete" 1
check '48M: exactly one step died (the file is skipped after it)' "$fatal" 1
check '48M: the file it died on is left out, the rest indexed' "$items" '1,f'
echo "$n checks, $fails failed"
exit $((fails > 0))
