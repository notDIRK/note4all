#!/bin/bash
# Nextcloud's file lock in the save path of the online editor (stage B of 0.5; critic of stage A): a Joplin upload
# (real WebDAV PUT through Nextcloud's Sabre server) in the moment between NoteWriter's version check and its write
# must be refused with 423 (Joplin tries again at its next sync) instead of landing and being overwritten. PHP in the
# test container with Nextcloud's own locking provider: a subclass of NoteWriter puts the upload into the protected,
# otherwise empty hook beforeWrite(); then checks the file, and that the upload goes through after the save.
# Own test user (random password, never printed), synthetic note, removed at the end; takes the config lock of the
# other checks (editing must stay on meanwhile).
# Usage: CONTAINER=nc-v35 NC=http://127.0.0.1:8185 tests/online/check-filelock.sh
set -u
cd "$(dirname "$0")/../.."
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}
U=n4a-fl-$$
occ() { docker exec -u www-data "$C" php occ "$@"; }
LOCK=/tmp/note4all-config-test.lock; locked=
cleanup() {
	if [[ -n $locked ]]; then
		occ user:delete "$U" >/dev/null 2>&1
		docker exec "$C" rmdir "$LOCK" 2>/dev/null
	fi
}
trap cleanup EXIT
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
DATA=$(occ config:system:get datadirectory)
PASS="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
docker exec -u www-data -e OC_PASS="$PASS" "$C" php occ user:add --password-from-env "$U" >/dev/null || { echo "FAIL setup: user" >&2; exit 1; }
ID=$(head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n')
PARENT=$(head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n')
T=2026-12-25T10:00:00.000Z
NOTE="Sperrtest

Text vor dem Speichern

id: $ID
parent_id: $PARENT
created_time: $T
updated_time: $T
is_conflict: 0
latitude: 0.00000000
longitude: 0.00000000
altitude: 0.0000
author: 
source_url: 
is_todo: 0
todo_due: 0
todo_completed: 0
source: joplin
source_application: net.cozic.joplin-cli
application_data: 
order: 0
user_created_time: $T
user_updated_time: $T
encryption_cipher_text: 
encryption_applied: 0
markup_language: 1
is_shared: 0
share_id: 
conflict_original_id: 
master_key_id: 
user_data: 
deleted_time: 0
is_locked: 0
type_: 1"
docker exec "$C" mkdir -p "$DATA/$U/files/Joplin"
printf '%s' "$NOTE" | docker exec -i "$C" sh -c "cat > '$DATA/$U/files/Joplin/$ID.md'"
printf '{"version":3,"e2ee":{"value":false,"updatedTime":0}}' | docker exec -i "$C" sh -c "cat > '$DATA/$U/files/Joplin/info.json'"
docker exec "$C" chown -R www-data:www-data "$DATA/$U"
occ files:scan "$U" >/dev/null 2>&1; occ files:scan "$U" >/dev/null 2>&1
HOST=${NC#*://}; HOST=${HOST%%/*}
docker exec -u www-data -e N4A_PASS="$PASS" "$C" php -r '
	require "/var/www/html/lib/base.php";
	\OCP\Server::get(\OCP\App\IAppManager::class)->loadApp("note4all");
	[$uid, $id, $host] = [$argv[1], $argv[2], $argv[3]];
	$n = 0; $fails = 0;
	$check = function (string $name, bool $ok, string $detail = "") use (&$n, &$fails) {
		$n++; if (!$ok) { $fails++; } echo ($ok ? "PASS " : "FAIL ") . $name . ($ok || $detail === "" ? "" : ": $detail") . "\n";
	};
	// A Joplin client uploading the note through Nextcloud`s WebDAV (Sabre, with its locks), as the same user.
	$put = function (string $body) use ($uid, $id, $host): int {
		$ctx = stream_context_create(["http" => ["method" => "PUT", "ignore_errors" => true, "timeout" => 30, "content" => $body,
			"header" => "Host: $host\r\nAuthorization: Basic " . base64_encode($uid . ":" . getenv("N4A_PASS")) . "\r\nContent-Type: text/markdown\r\n"]]);
		@file_get_contents("http://127.0.0.1/remote.php/dav/files/" . rawurlencode($uid) . "/Joplin/" . $id . ".md", false, $ctx);
		return preg_match("#^HTTP/\S+ (\d{3})#", $http_response_header[0] ?? "", $m) ? (int)$m[1] : 0;
	};
	$c = \OCP\Server::get(\OCP\IServerContainer::class);
	$w = new class(\OCP\Server::get(\OCA\Note4All\Online\Index::class), \OCP\Server::get(\OCA\Note4All\Service\OnlineSettings::class),
		\OCP\Server::get(\OCP\Lock\ILockingProvider::class), \OCP\Server::get(\Psr\Log\LoggerInterface::class),
		\OCP\Server::get(\OCP\EventDispatcher\IEventDispatcher::class)) extends \OCA\Note4All\Online\NoteWriter {
		public $hook = null;
		protected function beforeWrite(\OCP\Files\File $file): void { if ($this->hook) { ($this->hook)(); } }
	};
	$o = $w->open($uid, $id);
	$check("open the synthetic note", $o["code"] === "ok", json_encode($o));
	$joplin = str_replace("Text vor dem Speichern", "Text aus der Joplin-App", file_get_contents("php://stdin") ?: "");
	$st = [];
	$w->hook = function () use (&$st, $put, $joplin) { $st[] = $put($joplin); };
	$r = $w->save($uid, $id, "Sperrtest", "Text aus der Online-Ansicht", $o["ver"] ?? "", "Sperrtest (Kopie)");
	$check("a Joplin upload between version check and write: 423 Locked", $st === [423], json_encode($st));
	$check("the online save itself: ok", $r["code"] === "ok", json_encode($r));
	$f = \OCP\Server::get(\OCP\Files\IRootFolder::class)->getUserFolder($uid)->get("Joplin/" . $id . ".md");
	$now = $f->getContent();
	$check("the file holds the online text (the upload did not land)", str_contains($now, "Text aus der Online-Ansicht") && !str_contains($now, "Joplin-App"), substr($now, 0, 80));
	$check("an upload that landed is never overwritten unseen", $st === [423] || str_contains($now, "Joplin-App"), json_encode($st));
	$after = $put(str_replace("Text aus der Online-Ansicht", "Text aus der Joplin-App, später", $now));
	$check("after the save the upload goes through (lock released)", in_array($after, [201, 204], true), (string)$after);
	echo "file lock: $n checks, $fails failed\n";
	exit($fails === 0 ? 0 : 1);
' "$U" "$ID" "$HOST" <<<"$NOTE"
