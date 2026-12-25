<?php

// Unit tests of editing in the online view (0.4, BEARBEITEN-0.4.md §6, §7, §5, §8): JoplinFormat, the pure part of
// the writer (no Nextcloud needed). Golden files: the notes the Joplin terminal app 3.7.4 wrote
// (fixtures/joplin-cli-3.7.4): rewritten with their own title and text, only the two time lines may differ.
// Run: php tests/online/unit-edit.php   (exit code 0 = all pass)
declare(strict_types=1);

$lib = __DIR__ . '/../../app/note4all/lib';
require $lib . '/Online/SyncItem.php';
require $lib . '/Online/JoplinFormat.php';

use OCA\Note4All\Online\JoplinFormat as J;
use OCA\Note4All\Online\SyncItem;

$fail = 0;
$n = 0;
function check(string $name, bool $ok, string $detail = ''): void {
	global $fail, $n;
	$n++;
	if (!$ok) {
		$fail++;
		echo "FAIL $name" . ($detail !== '' ? ": $detail" : '') . "\n";
	}
}
function eq(string $name, $want, $got): void {
	check($name, $want === $got, 'want ' . var_export($want, true) . ', got ' . var_export($got, true));
}
/** Props block of a note as Joplin writes it (CLI 3.7.4 order). */
function props(string $id, string $pid, string $t = '2025-01-02T03:04:05.678Z', array $over = []): string {
	$p = ['id' => $id, 'parent_id' => $pid, 'created_time' => '2025-01-01T00:00:00.000Z', 'updated_time' => $t,
		'is_conflict' => '0', 'latitude' => '0.00000000', 'longitude' => '0.00000000', 'altitude' => '0.0000', 'author' => '',
		'source_url' => '', 'is_todo' => '0', 'todo_due' => '0', 'todo_completed' => '0', 'source' => 'joplin',
		'source_application' => 'net.cozic.joplin-cli', 'application_data' => '', 'order' => '1797462730924',
		'user_created_time' => '2025-01-01T00:00:00.000Z', 'user_updated_time' => $t, 'encryption_cipher_text' => '',
		'encryption_applied' => '0', 'markup_language' => '1', 'is_shared' => '0', 'share_id' => '',
		'conflict_original_id' => '', 'master_key_id' => '', 'user_data' => '', 'deleted_time' => '0', 'is_locked' => '0',
		'extracted_resource_ids' => '', 'type_' => '1'];
	$lines = [];
	foreach (array_merge($p, $over) as $k => $v) {
		$lines[] = "$k: $v";
	}
	return implode("\n", $lines);
}
/** What Joplin's BaseItem.unserialize() reads (title, body, props), ported line by line (models/BaseItem.ts 617-650). */
function joplinRead(string $content): ?array {
	$lines = explode("\n", $content);
	$out = [];
	$body = [];
	for ($i = count($lines) - 1; $i >= 0; $i--) {
		$line = trim($lines[$i]);
		if ($line === '') {
			$body = array_slice($lines, 0, $i);
			break;
		}
		$p = strpos($line, ':');
		if ($p === false) {
			return null;
		}
		$out[trim(substr($line, 0, $p))] = trim(substr($line, $p + 1));
	}
	if (($out['type_'] ?? '') === '') {
		return null;
	}
	$title = null;
	if ($body !== []) {
		$title = array_splice($body, 0, 2)[0];
	}
	return ['title' => $title, 'body' => implode("\n", $body), 'props' => $out];
}

$id = str_repeat('a', 32);
$pid = str_repeat('b', 32);
$now = 1766000000123; // 2025-12-17T19:33:20.123Z

// ---- Time format and rule (§6.2: updated_time = user_updated_time = max(now, old + 1)) ----
eq('iso: whole second', '2025-01-03T00:00:00.000Z', J::isoTime(1735862400000));
eq('iso: milliseconds padded', '2025-01-03T00:00:00.007Z', J::isoTime(1735862400007));
eq('iso: now', '2025-12-17T19:33:20.123Z', J::isoTime($now));
eq('parse time', 1735862400678, J::parseTime('2025-01-03T00:00:00.678Z'));
eq('parse time round trip', $now, J::parseTime(J::isoTime($now)));
eq('parse time: empty', 0, J::parseTime(''));
eq('parse time: garbage', 0, J::parseTime('2025-01-03 00:00:00'));
eq('next time: clock ahead', $now, J::nextTime($now, $now - 5000));
eq('next time: clock behind the file', $now + 3600001, J::nextTime($now, $now + 3600000));
eq('next time: same millisecond', $now + 1, J::nextTime($now, $now));
eq('next time: no old time', $now, J::nextTime($now, 0));

// ---- Input (§4.2 step 1) ----
eq('title: newline becomes a space', 'a b', J::cleanTitle("a\nb"));
eq('title: CRLF and CR become one space each', 'a b c', J::cleanTitle("a\r\nb\rc"));
eq('title: invalid UTF-8 refused', null, J::cleanTitle("a\xC3("));
eq('title: too long refused', null, J::cleanTitle(str_repeat('x', J::MAX_TITLE + 1)));
eq('title: longest allowed', J::MAX_TITLE, strlen((string)J::cleanTitle(str_repeat('x', J::MAX_TITLE))));
eq('body: CRLF becomes LF', "a\nb\n", J::cleanBody("a\r\nb\r\n"));
eq('body: a lone CR becomes LF', "a\nb", J::cleanBody("a\rb"));
eq('body: invalid UTF-8 refused', null, J::cleanBody("ok \xFF"));
eq('body: too large refused', null, J::cleanBody(str_repeat('x', J::MAX_EDIT + 1)));
eq('body: largest allowed', J::MAX_EDIT, strlen((string)J::cleanBody(str_repeat('x', J::MAX_EDIT))));
eq('body: umlauts and emoji kept', "Grüße 😀", J::cleanBody("Grüße 😀"));

// ---- Version token (§4.1 step 5) ----
eq('version token', 'abc:' . hash('sha256', 'x'), J::version('abc', 'x'));
check('version token differs with content', J::version('abc', 'x') !== J::version('abc', 'y'));

// ---- Rewrite: golden files written by Joplin itself ----
$fx = __DIR__ . '/fixtures/joplin-cli-3.7.4';
$golden = 0;
foreach (['plain', 'marks'] as $set) {
	foreach (glob("$fx/$set/*.md") as $file) {
		$raw = file_get_contents($file);
		$it = SyncItem::parse($raw);
		if ($it === null || $it['type'] !== SyncItem::NOTE || $it['encrypted']) {
			continue;
		}
		$golden++;
		$name = "golden $set/" . basename($file);
		$new = J::rewrite($raw, $it['title'], $it['body'], $now);
		$t = J::isoTime(J::nextTime($now, J::parseTime($it['props']['updated_time'])));
		$want = preg_replace(['/^updated_time: .*$/m', '/^user_updated_time: .*$/m'], ["updated_time: $t", "user_updated_time: $t"], $raw);
		eq("$name: only the two time lines change", $want, $new);
		$j = $new === null ? null : joplinRead($new);
		eq("$name: Joplin reads the same title", $it['title'], $j['title'] ?? null);
		eq("$name: Joplin reads the same body", $it['body'], $j['body'] ?? null);
	}
}
check('golden files found', $golden >= 8, (string)$golden);

// ---- Rewrite: new title and text (§6.1) ----
$file = "Alt\n\nalter Text\n\n" . props($id, $pid);
$cases = [
	'title and text' => ['Neu', 'neuer Text'],
	'empty text' => ['Neu', ''],
	'empty title' => ['', 'nur Text'],
	'empty title and text' => ['', ''],
	'text with blank lines at the end' => ['T', "a\n\n\n"],
	'text with blank lines at the start' => ['T', "\n\na"],
	'text of blank lines only' => ['T', "\n\n"],
	'text of spaces only' => ['T', "   "],
	'text ending in key: value lines' => ['T', "a\n\nid: " . str_repeat('c', 32) . "\ntype_: 2"],
	'text ending in a spaces line' => ['T', "a\n  "],
	'title looking like a property' => ['type_: 2', 'x'],
	'umlauts and emoji' => ['Grüße 😀', "Ä\nö\nß 🎉"],
	'very long line' => ['T', str_repeat('lang ', 40000)],
	'markdown with a table and a task list' => ['T', "- [ ] a\n- [x] b\n\n| a | b |\n|---|---|\n| 1 | 2 |"],
];
foreach ($cases as $name => [$title, $body]) {
	$new = J::rewrite($file, $title, $body, $now);
	check("rewrite $name: written", $new !== null);
	if ($new === null) {
		continue;
	}
	$p = SyncItem::parse($new);
	eq("rewrite $name: SyncItem title", $title, $p['title'] ?? null);
	eq("rewrite $name: SyncItem body", $body, $p['body'] ?? null);
	$j = joplinRead($new);
	eq("rewrite $name: Joplin title", $title, $j['title'] ?? null);
	eq("rewrite $name: Joplin body", $body, $j['body'] ?? null);
	eq("rewrite $name: id kept", $id, $p['id'] ?? null);
	$want = SyncItem::parse($file)['props'];
	$want['updated_time'] = $want['user_updated_time'] = J::isoTime($now);
	eq("rewrite $name: props as before but the times", $want, $p['props'] ?? null);
	check("rewrite $name: props block byte-equal but the times", str_ends_with($new, "\n\n" . props($id, $pid, J::isoTime($now))));
}
eq('rewrite: empty text gives title, blank line, props', "Neu\n\n" . props($id, $pid, J::isoTime($now)), J::rewrite($file, 'Neu', '', $now));
eq('rewrite: as BaseItem.serialize', "Neu\n\nText\n\n" . props($id, $pid, J::isoTime($now)), J::rewrite($file, 'Neu', 'Text', $now));
// The file's time is in the future (server clock behind): old + 1 ms.
$future = "T\n\nx\n\n" . props($id, $pid, '2030-01-01T00:00:00.000Z');
eq('rewrite: clock behind the file gives old + 1 ms', '2030-01-01T00:00:00.001Z', SyncItem::parse((string)J::rewrite($future, 'T', 'y', $now))['props']['updated_time'] ?? null);
// Created times stay.
eq('rewrite: created time kept', '2025-01-01T00:00:00.000Z', SyncItem::parse((string)J::rewrite($file, 'T', 'y', $now))['props']['user_created_time'] ?? null);

// Refused: not a plain note, broken format, unsafe input.
eq('rewrite refuses a title with a newline', null, J::rewrite($file, "a\nb", 'x', $now));
eq('rewrite refuses a text with CR', null, J::rewrite($file, 'T', "a\r\nb", $now));
eq('rewrite refuses without updated_time', null, J::rewrite("T\n\nx\n\nid: $id\nuser_updated_time: 2025-01-01T00:00:00.000Z\ntype_: 1", 'T', 'y', $now));
eq('rewrite refuses without user_updated_time', null, J::rewrite("T\n\nx\n\nid: $id\nupdated_time: 2025-01-01T00:00:00.000Z\ntype_: 1", 'T', 'y', $now));
eq('rewrite refuses a doubled updated_time', null, J::rewrite("T\n\nx\n\nid: $id\nupdated_time: 2025-01-01T00:00:00.000Z\nupdated_time: 2025-01-01T00:00:00.000Z\nuser_updated_time: 2025-01-01T00:00:00.000Z\ntype_: 1", 'T', 'y', $now));
eq('rewrite refuses a folder', null, J::rewrite("O\n\nid: $id\nupdated_time: 2025-01-01T00:00:00.000Z\nuser_updated_time: 2025-01-01T00:00:00.000Z\ntype_: 2", 'T', 'y', $now));
eq('rewrite refuses an encrypted note', null, J::rewrite("id: $id\nupdated_time: 2025-01-01T00:00:00.000Z\nuser_updated_time: 2025-01-01T00:00:00.000Z\nencryption_applied: 1\nencryption_cipher_text: JED01ab\ntype_: 1", 'T', 'y', $now));
eq('rewrite refuses a file ending with a newline', null, J::rewrite($file . "\n", 'T', 'y', $now));
eq('rewrite refuses props only (no title line)', null, J::rewrite(props($id, $pid), 'T', 'y', $now));
eq('rewrite refuses garbage', null, J::rewrite("kein\nJoplin", 'T', 'y', $now));
eq('rewrite refuses CRLF files', null, J::rewrite(str_replace("\n", "\r\n", $file), 'T', 'y', $now));

// ---- Why a note cannot be edited (§8) ----
$item = fn (string $c) => SyncItem::parse($c);
eq('reason: plain note', null, J::noteReason($item($file), $id));
eq('reason: conflict note may be edited', null, J::noteReason($item("K\n\nx\n\n" . props($id, $pid, '2025-01-02T03:04:05.678Z', ['is_conflict' => '1'])), $id));
eq('reason: missing', 'notfound', J::noteReason(null, $id));
eq('reason: other id', 'notfound', J::noteReason($item($file), str_repeat('c', 32)));
eq('reason: folder', 'notfound', J::noteReason($item("O\n\nid: $id\nparent_id: \ntype_: 2"), $id));
eq('reason: encrypted', 'encrypted', J::noteReason($item("id: $id\nencryption_applied: 1\nencryption_cipher_text: JED01\ntype_: 1"), $id));
eq('reason: HTML note', 'html', J::noteReason($item("H\n\n<b>x</b>\n\n" . props($id, $pid, '2025-01-02T03:04:05.678Z', ['markup_language' => '2'])), $id));
eq('reason: locked note', 'locked', J::noteReason($item("L\n\nx\n\n" . props($id, $pid, '2025-01-02T03:04:05.678Z', ['is_locked' => '1'])), $id));
eq('reason: trash', 'trash', J::noteReason($item("P\n\nx\n\n" . props($id, $pid, '2025-01-02T03:04:05.678Z', ['deleted_time' => '1735862400000'])), $id));

// ---- Sync target (§8, D-c73: E2EE target = no editing at all; unknown format = no editing) ----
eq('target: version 3, no E2EE', null, J::targetReason('{"version":3,"e2ee":{"value":false,"updatedTime":0}}'));
eq('target: E2EE on', 'e2ee', J::targetReason('{"version":3,"e2ee":{"value":true,"updatedTime":1}}'));
eq('target: no info.json', 'format', J::targetReason(null));
eq('target: other version', 'format', J::targetReason('{"version":2,"e2ee":{"value":false}}'));
eq('target: version as text', 'format', J::targetReason('{"version":"3","e2ee":{"value":false}}'));
eq('target: garbage', 'format', J::targetReason('{"version":3'));
// Fail-closed (m3): without the e2ee key, or with a master key, the target counts as (possibly) encrypted.
eq('target: no e2ee key = unknown, no editing', 'format', J::targetReason('{"version":3}'));
eq('target: as Joplin 3.7 writes it without E2EE', null, J::targetReason('{"version":3,"e2ee":{"value":false,"updatedTime":0},"activeMasterKeyId":{"value":"","updatedTime":0},"masterKeys":[],"ppk":{"value":null,"updatedTime":0},"appMinVersion":"3.0.0"}'));
eq('target: E2EE off but a master key exists', 'e2ee', J::targetReason('{"version":3,"e2ee":{"value":false},"masterKeys":[{"id":"abc"}]}'));
eq('target: E2EE off but an active master key', 'e2ee', J::targetReason('{"version":3,"e2ee":{"value":false},"activeMasterKeyId":{"value":"abc","updatedTime":1}}'));
eq('target: active master key as a plain string', 'e2ee', J::targetReason('{"version":3,"e2ee":{"value":false},"activeMasterKeyId":"abc"}'));
eq('target: masterKeys not a list', 'format', J::targetReason('{"version":3,"e2ee":{"value":false},"masterKeys":"x"}'));
eq('target: activeMasterKeyId of another type', 'format', J::targetReason('{"version":3,"e2ee":{"value":false},"activeMasterKeyId":{"value":5}}'));
eq('target: e2ee not a boolean', 'format', J::targetReason('{"version":3,"e2ee":{"value":"yes"}}'));

// ---- Joplin's lock files (§5, D-c72: sync and exclusive locks of old clients refuse) ----
$t = 1766000000;
eq('locks: none', false, J::activeLock([], $t));
eq('locks: fresh exclusive lock', true, J::activeLock([['2_1_abc123.json', $t - 10]], $t));
eq('locks: fresh sync lock (D-c72)', true, J::activeLock([['1_2_abc123.json', $t - 10]], $t));
eq('locks: CLI client', true, J::activeLock([['1_3_X9.json', $t]], $t));
eq('locks: 3 minutes old = expired', false, J::activeLock([['2_1_abc.json', $t - 180]], $t));
eq('locks: just under 3 minutes', true, J::activeLock([['2_1_abc.json', $t - 179]], $t));
eq('locks: 4 minutes old', false, J::activeLock([['2_1_abc.json', $t - 240]], $t));
eq('locks: other files ignored', false, J::activeLock([['readme.txt', $t], ['3_1_abc.json', $t], ['2_4_abc.json', $t], ['2_1_a-b.json', $t], ['2_1_abc.json.part', $t]], $t));
eq('locks: one active among old ones', true, J::activeLock([['2_1_old.json', $t - 999], ['1_1_new.json', $t - 1]], $t));

// ---- Conflict copy (§4.3, §7, D-c71: a normal note in the same notebook) ----
$newId = str_repeat('d', 32);
$src = "Alt\n\nalter Text\n\n" . props($id, $pid, '2025-01-02T03:04:05.678Z', ['is_shared' => '1', 'share_id' => 'abc', 'is_todo' => '1', 'order' => '42']);
$copy = J::conflictCopy($src, $newId, 'Meine Fassung (Kopie)', "mein\nText", $id, $pid, $now);
$c = $copy === null ? null : SyncItem::parse($copy);
eq('copy: new id', $newId, $c['id'] ?? null);
eq('copy: title', 'Meine Fassung (Kopie)', $c['title'] ?? null);
eq('copy: text', "mein\nText", $c['body'] ?? null);
eq('copy: same notebook', $pid, $c['parent_id'] ?? null);
eq('copy: a normal note (D-c71)', '0', $c['props']['is_conflict'] ?? null);
eq('copy: original named', $id, $c['props']['conflict_original_id'] ?? null);
eq('copy: not shared', '0', $c['props']['is_shared'] ?? null);
eq('copy: no share id', '', $c['props']['share_id'] ?? null);
foreach (['created_time', 'user_created_time', 'updated_time', 'user_updated_time'] as $k) {
	eq("copy: $k now", J::isoTime($now), $c['props'][$k] ?? null);
}
eq('copy: other props kept (to-do)', '1', $c['props']['is_todo'] ?? null);
eq('copy: other props kept (order)', '42', $c['props']['order'] ?? null);
eq('copy: same props in the same order', array_keys(SyncItem::parse($src)['props']), array_keys($c['props'] ?? []));
eq('copy: Joplin reads it', "mein\nText", joplinRead((string)$copy)['body'] ?? null);
// The notebook is the one NoteWriter gives (the original's, or '' if that notebook is in the trash).
$pid2 = str_repeat('e', 32);
eq('copy: in the notebook given', $pid2, SyncItem::parse((string)J::conflictCopy($src, $newId, 'T', 'x', $id, $pid2, $now))['parent_id'] ?? null);
eq('copy: top level if given none', '', SyncItem::parse((string)J::conflictCopy($src, $newId, 'T', 'x', $id, '', $now))['parent_id'] ?? null);
// H1: a copy of a locked note is not locked (the user's text must be editable).
$lockedSrc = "L\n\nx\n\n" . props($id, $pid, '2025-01-02T03:04:05.678Z', ['is_locked' => '1']);
$lc = SyncItem::parse((string)J::conflictCopy($lockedSrc, $newId, 'T', 'x', $id, $pid, $now));
eq('copy of a locked note: not locked', '0', $lc['props']['is_locked'] ?? null);
eq('copy of a locked note: editable', null, J::noteReason($lc, $newId));
// From a note in the trash: not in the trash any more.
$trashed = "P\n\nx\n\n" . props($id, $pid, '2025-01-02T03:04:05.678Z', ['deleted_time' => '1735862400000']);
$tc = SyncItem::parse((string)J::conflictCopy($trashed, $newId, 'T', 'x', $id, $pid, $now));
eq('copy of a note in the trash: not in the trash', '0', $tc['props']['deleted_time'] ?? null);
eq('copy of a note in the trash: editable', null, J::noteReason($tc, $newId));
// A note without an is_locked line (older client): the copy gets none either, and is editable.
$noLock = preg_replace('/\nis_locked: 0/', '', "N\n\nx\n\n" . props($id, $pid));
$nc = SyncItem::parse((string)J::conflictCopy($noLock, $newId, 'T', 'x', $id, $pid, $now));
eq('copy of a note without is_locked: kept the props pattern', array_keys(SyncItem::parse($noLock)['props']), array_keys($nc['props'] ?? []));
// The original is gone or no longer readable: a fixed set of note props, the notebook from the fallback.
foreach (['gone' => null, 'encrypted now' => "id: $id\nparent_id: $pid\nencryption_applied: 1\nencryption_cipher_text: JED01\ntype_: 1", 'garbage' => 'x'] as $name => $cur) {
	$copy = J::conflictCopy($cur, $newId, 'T', 'mein Text', $id, $pid, $now);
	$c = $copy === null ? null : SyncItem::parse($copy);
	eq("copy, original $name: new id", $newId, $c['id'] ?? null);
	eq("copy, original $name: note", SyncItem::NOTE, $c['type'] ?? null);
	eq("copy, original $name: notebook from the fallback", $pid, $c['parent_id'] ?? null);
	eq("copy, original $name: text", 'mein Text', $c['body'] ?? null);
	eq("copy, original $name: not encrypted", false, $c['encrypted'] ?? null);
	eq("copy, original $name: Markdown", 1, $c['markup'] ?? null);
	eq("copy, original $name: ends with type_", true, str_ends_with((string)$copy, "\ntype_: 1"));
}
eq('copy: refuses a bad id', null, J::conflictCopy($src, 'x', 'T', 'b', $id, '', $now));
eq('copy: refuses a bad title', null, J::conflictCopy($src, $newId, "a\nb", 'b', $id, '', $now));

echo "$n checks, $fail failed\n";
exit($fail === 0 ? 0 : 1);
