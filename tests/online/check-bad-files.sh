#!/bin/bash
# Sync files the index cannot read (third and fourth review): a step that runs out of memory on a file must not stop
# the index for good, nor skip a file after one crash. A user of its own (removed at the end) with a normal note, a
# 32 MB file without properties (not a sync item), a 15 MB encrypted note (properties longer than the tail: read
# whole) and a 300 KB note (read by head and tail). Steps as the background job does them, each in its own PHP process:
# 1. memory_limit=512M (as a web request): the index completes, notebook and notes are in it, the file without
#    properties is counted as unreadable, the beginning of the 300 KB note is in the full-text search;
# 2. memory_limit=48M, index removed first: steps die on the encrypted note; the file is skipped only after the
#    second step died on it (same signature), counted as unreadable, and the index completes;
# 3. text part limit 1 KB (app config), index removed first: notes whose text does not fit are counted, not indexed.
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
	$F = str_repeat("f", 32); $A = str_repeat("1", 32); $B = str_repeat("2", 32); $E = str_repeat("3", 32); $L = str_repeat("4", 32);
	$p = fn ($id, $t, $x = "") => "\n\nid: $id\nparent_id: " . ($t === 1 ? $F : "") . "\nupdated_time: 2025-01-01T00:00:00.000Z\n{$x}deleted_time: 0\ntype_: $t";
	file_put_contents("$d/$F.md", "Buch" . $p($F, 2));
	file_put_contents("$d/$A.md", "Normal\n\nHallo" . $p($A, 1));
	file_put_contents("$d/$B.md", str_repeat("x\n", 16 * 1048576));
	file_put_contents("$d/$L.md", "Gross\n\nAnfangswortzz " . str_repeat("Fuelltext ", 30000) . "Endwortzz" . $p($L, 1));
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
steps() { # $1 memory_limit: steps until complete (at most 12); prints "complete steps fatal-steps unreadable noText items"
	local k out fatal=0 complete=0 bad=x notext=x
	for ((k = 1; k <= 12; k++)); do
		out=$(php_index "$1" '$r = $i->load($u, 3.0); $ids = array_map(fn ($id) => ((string)$id)[0], array_keys($r["items"] ?? [])); sort($ids); echo "R ", (int)($r !== null && $r["complete"]), " ", count($r["bad"] ?? []), " ", count($r["noText"] ?? []), " ", implode(",", $ids), "\n";')
		if [[ $out == R\ * ]]; then
			read -r _ complete bad notext items <<<"$out"
			[[ $complete == 1 ]] && break
		else
			fatal=$((fatal + 1)); [[ -n ${DEBUG:-} ]] && echo "step $k: ${out:0:300}" >&2
		fi
	done
	echo "$complete $k $fatal $bad $notext ${items:-}"
}
search() { # words found in the full-text search: "id-initial:word ..."
	php_index 512M '$i->load($u, 3.0); $o = []; foreach ($i->textHits($u, ["anfangswortzz", "endwortzz", "hallo"]) as $id => $w) { foreach ($w as $x => $_) { $o[] = $id[0] . ":" . $x; } } sort($o); echo "R ", implode(",", $o), "\n";' | sed 's/^R //'
}
read -r complete k fatal bad notext items <<<"$(steps 512M)"
check '512M: index complete' "$complete" 1
check '512M: no step died' "$fatal" 0
check '512M: notebook and notes indexed, the file without properties not' "$items" '1,3,4,f'
check '512M: the file without properties counted as unreadable' "$bad" 1
check '512M: beginning of the 300 KB note searchable (not its end), the normal note too' "$(search)" '1:hallo,4:anfangswortzz'
php_index 512M '$s->delete($u); echo "ok";' >/dev/null
read -r complete k fatal bad notext items <<<"$(steps 48M)"
check '48M: index complete after the steps that died' "$complete" 1
check '48M: two steps died on the encrypted note before it was skipped' "$fatal" 2
check '48M: the file they died on is left out, the rest indexed' "$items" '1,4,f'
check '48M: both files counted as unreadable' "$bad" 2
php_index 512M '$s->delete($u); echo "ok";' >/dev/null
occ config:app:set note4all online_text_part_max --value=1024 >/dev/null
read -r complete k fatal bad notext items <<<"$(steps 512M)"
occ config:app:delete note4all online_text_part_max >/dev/null
check 'part limit 1 KB: index complete' "$complete" 1
check 'part limit 1 KB: the text of the 300 KB note over the limit, counted' "$notext" 1
check 'part limit 1 KB: the short note still searchable' "$(search)" '1:hallo'
echo "$n checks, $fails failed"
exit $((fails > 0))
