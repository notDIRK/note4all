<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Writing Joplin's sync item format for "edit a note in the online view" (0.4): pure functions, no file access
 * (NoteWriter does the reading and writing).
 *
 * Format as @joplin/lib 3.7 `BaseItem.serialize()` writes it (models/BaseItem.ts 464-503): the title, then (only if
 * not empty) the text, then the `key: value` property lines, the parts joined by a blank line ("\n\n"); title and text
 * are not escaped. Joplin reads it back (`unserialize()`, 617-650) from the end up to the first blank line (the
 * properties), the first remaining line is the title, the text starts two lines later. So a title must not contain a
 * line break, and every text reads back as it was (the separator is always the last blank line).
 *
 * A changed note keeps every property line of the current file byte for byte and in its order (the order is the
 * writing client's database field order; unknown future fields stay), except `updated_time` and `user_updated_time`:
 * both become max(now, old updated_time + 1 ms) (§6.2: Joplin clients take a changed file only if its updated_time is
 * newer than theirs; a server clock behind the file must not make the change invisible).
 */
class JoplinFormat {
	/** Largest note text that can be edited (bytes; also the largest note file opened for editing). */
	public const MAX_EDIT = 1048576;
	/** Largest title (bytes). */
	public const MAX_TITLE = 65536;
	/** Joplin's lock files of old clients (LockHandler.ts): <type 1 sync | 2 exclusive>_<client 1 desktop | 2 mobile | 3 cli>_<id>.json */
	private const LOCK_NAME = '/^[12]_[123]_[0-9a-zA-Z]+\.json\z/';
	/** A lock is active while its file is younger than this (LockHandler defaultLockTtl: 3 minutes). */
	public const LOCK_TTL = 180;
	private const TIME = '/^(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d):(\d\d)\.(\d{3})Z\z/';
	/** Props of a new note if the original cannot serve as the pattern (Joplin 3.7 field order, as the CLI wrote it). */
	private const NOTE_PROPS = ['id' => '', 'parent_id' => '', 'created_time' => '', 'updated_time' => '', 'is_conflict' => '0',
		'latitude' => '0.00000000', 'longitude' => '0.00000000', 'altitude' => '0.0000', 'author' => '', 'source_url' => '',
		'is_todo' => '0', 'todo_due' => '0', 'todo_completed' => '0', 'source' => 'note4all', 'source_application' => 'io.github.notdirk.note4all',
		'application_data' => '', 'order' => '0', 'user_created_time' => '', 'user_updated_time' => '', 'encryption_cipher_text' => '',
		'encryption_applied' => '0', 'markup_language' => '1', 'is_shared' => '0', 'share_id' => '', 'conflict_original_id' => '',
		'master_key_id' => '', 'user_data' => '', 'deleted_time' => '0', 'is_locked' => '0', 'extracted_resource_ids' => '', 'type_' => '1'];

	/** Marker for setProps(): the value is the new updated_time in Unix milliseconds (deleted_time when trashing). */
	public const NOW = "\0now";
	/** Props of new items (0.5 stage C), in the order the Joplin terminal app 3.7.1 writes them (25.12.2026). */
	private const FOLDER_PROPS = ['id' => '', 'created_time' => '', 'updated_time' => '', 'user_created_time' => '', 'user_updated_time' => '',
		'encryption_cipher_text' => '', 'encryption_applied' => '0', 'parent_id' => '', 'is_shared' => '0', 'share_id' => '',
		'master_key_id' => '', 'icon' => '', 'user_data' => '', 'deleted_time' => '0', 'type_' => '2'];
	private const TAG_PROPS = ['id' => '', 'created_time' => '', 'updated_time' => '', 'user_created_time' => '', 'user_updated_time' => '',
		'encryption_cipher_text' => '', 'encryption_applied' => '0', 'is_shared' => '0', 'parent_id' => '', 'user_data' => '', 'type_' => '5'];
	private const NOTE_TAG_PROPS = ['id' => '', 'note_id' => '', 'tag_id' => '', 'created_time' => '', 'updated_time' => '', 'user_created_time' => '',
		'user_updated_time' => '', 'encryption_cipher_text' => '', 'encryption_applied' => '0', 'is_shared' => '0', 'type_' => '6'];
	private const RESOURCE_PROPS = ['id' => '', 'mime' => '', 'filename' => '', 'created_time' => '', 'updated_time' => '', 'user_created_time' => '',
		'user_updated_time' => '', 'file_extension' => '', 'encryption_cipher_text' => '', 'encryption_applied' => '0',
		'encryption_blob_encrypted' => '0', 'size' => '0', 'is_shared' => '0', 'share_id' => '', 'master_key_id' => '', 'user_data' => '',
		'blob_updated_time' => '0', 'ocr_text' => '', 'ocr_details' => '', 'ocr_status' => '0', 'ocr_error' => '', 'ocr_driver_id' => '1',
		'is_locked' => '0', 'type_' => '4'];
	/** Largest title of a notebook or tag (characters). */
	public const MAX_NAME = 200;

	/** Unix milliseconds as Joplin writes times: `YYYY-MM-DDTHH:mm:ss.SSSZ`, UTC (serialize_format()). */
	public static function isoTime(int $ms): string {
		return gmdate('Y-m-d\TH:i:s', intdiv($ms, 1000)) . sprintf('.%03dZ', $ms % 1000);
	}

	/** A time as Joplin writes it, as Unix milliseconds; 0 if empty or not in that form. */
	public static function parseTime(string $s): int {
		if (!preg_match(self::TIME, $s, $m)) {
			return 0;
		}
		return gmmktime((int)$m[4], (int)$m[5], (int)$m[6], (int)$m[2], (int)$m[3], (int)$m[1]) * 1000 + (int)$m[7];
	}

	/** The new updated_time: now, but always later than the file's (§6.2). */
	public static function nextTime(int $now, int $old): int {
		return max($now, $old + 1);
	}

	/** Title from the user: one line (line breaks become spaces), valid UTF-8, at most MAX_TITLE bytes; else null. */
	public static function cleanTitle(string $s): ?string {
		if (strlen($s) > self::MAX_TITLE || !mb_check_encoding($s, 'UTF-8')) {
			return null;
		}
		return str_replace(["\r\n", "\r", "\n"], ' ', $s);
	}

	/** Text from the user: valid UTF-8, line breaks as "\n" only, at most MAX_EDIT bytes; else null. */
	public static function cleanBody(string $s): ?string {
		if (!mb_check_encoding($s, 'UTF-8')) {
			return null;
		}
		$s = str_replace(["\r\n", "\r"], "\n", $s);
		return strlen($s) > self::MAX_EDIT ? null : $s;
	}

	/** The version token of a file: its Nextcloud ETag and the SHA-256 of its bytes (§4.1). */
	public static function version(string $etag, string $bytes): string {
		return $etag . ':' . hash('sha256', $bytes);
	}

	/**
	 * Splits a file as Joplin's unserialize() does: [lines before the separator, property lines], or null if there is
	 * no separator with a title line before it, or a property line without ':' (Joplin would refuse the file).
	 * @return array{0: list<string>, 1: list<string>}|null
	 */
	private static function split(string $content): ?array {
		$lines = explode("\n", $content);
		for ($i = count($lines) - 1; $i >= 0; $i--) {
			$line = trim($lines[$i]);
			if ($line === '') {
				return $i === 0 ? null : [array_slice($lines, 0, $i), array_slice($lines, $i + 1)];
			}
			if (!str_contains($line, ':')) {
				return null;
			}
		}
		return null;
	}

	private static function key(string $line): string {
		return trim(substr($line, 0, (int)strpos($line, ':')));
	}

	/** BaseItem.serialize(): title, the text if not empty, the property lines. */
	private static function serialize(string $title, string $body, array $propLines): string {
		return $title . "\n\n" . ($body !== '' ? $body . "\n\n" : '') . implode("\n", $propLines);
	}

	/** Title and text are safe to write: no line break in the title, no CR at all (cleanTitle/cleanBody give such). */
	private static function safe(string $title, string $body): bool {
		return !preg_match('/[\r\n]/', $title) && !str_contains($body, "\r")
			&& mb_check_encoding($title, 'UTF-8') && mb_check_encoding($body, 'UTF-8');
	}

	/** The parsed result is exactly what was meant (id, type, title, text, all props in any order). */
	private static function verify(string $content, string $id, string $title, string $body, array $props, int $type = SyncItem::NOTE): bool {
		$p = SyncItem::parse($content);
		if ($p === null) {
			return false;
		}
		$got = $p['props'];
		ksort($got);
		ksort($props);
		return $got === $props && $p['id'] === $id && $p['type'] === $type && $p['title'] === $title
			&& $p['body'] === $body && !$p['encrypted'];
	}

	/**
	 * The current file of a note with a new title and text and the new times; every other byte of the property block
	 * as it was. Null if the file is not a plain (unencrypted) note in Joplin's format, has not exactly one
	 * updated_time and user_updated_time line, or the result would not read back exactly as meant.
	 */
	public static function rewrite(string $current, string $title, string $body, int $now, int $type = SyncItem::NOTE): ?string {
		if (!self::safe($title, $body) || str_contains($current, "\r")) {
			return null;
		}
		$old = SyncItem::parse($current);
		$parts = self::split($current);
		if ($old === null || $parts === null || $old['type'] !== $type || $old['encrypted']) {
			return null;
		}
		$time = self::isoTime(self::nextTime($now, self::parseTime($old['props']['updated_time'] ?? '')));
		$lines = $parts[1];
		$seen = ['updated_time' => 0, 'user_updated_time' => 0];
		foreach ($lines as $i => $line) {
			$k = self::key($line);
			if (isset($seen[$k])) {
				$seen[$k]++;
				$lines[$i] = $k . ': ' . $time;
			}
		}
		if ($seen !== ['updated_time' => 1, 'user_updated_time' => 1]) {
			return null;
		}
		$new = self::serialize($title, $body, $lines);
		$want = $old['props'];
		$want['updated_time'] = $want['user_updated_time'] = $time;
		return self::verify($new, $old['id'], $title, $body, $want, $type) ? $new : null;
	}

	/**
	 * 0.5 E: the current file of a notebook with a new name (cleanName) and the new times, as Joplin's own rename
	 * (updated_time and user_updated_time now); every other byte of it as it was (icon, plugin data, parent, trash).
	 */
	public static function renameFolder(string $current, string $title, int $now): ?string {
		$title = self::cleanName($title);
		$old = SyncItem::parse($current);
		return $title === null || $old === null ? null : self::rewrite($current, $title, $old['body'], $now, SyncItem::FOLDER);
	}

	/**
	 * Why a note cannot be edited (§8), or null if it can: 'notfound' (no note with this id), 'encrypted', 'html'
	 * (HTML note: edit in Joplin), 'locked' (is_locked), 'trash'. A conflict note can be edited.
	 */
	public static function noteReason(?array $item, string $id): ?string {
		if ($item === null || $item['id'] !== $id || $item['type'] !== SyncItem::NOTE) {
			return 'notfound';
		}
		if ($item['encrypted']) {
			return 'encrypted';
		}
		if ($item['markup'] !== 1) {
			return 'html';
		}
		if (!in_array($item['props']['is_locked'] ?? '0', ['0', ''], true)) {
			return 'locked';
		}
		return $item['deleted'] ? 'trash' : null;
	}

	/**
	 * Why the sync target allows no editing at all, from its info.json (null: none or unreadable), or null if it
	 * allows it. Fail-closed: 'format' (not Joplin's sync target version 3, which this writer knows, or the E2EE state
	 * is not stated or not in the known form), 'e2ee' (end-to-end encryption on, or a master key set up: the server
	 * would write plain text into a target that is or was meant to be encrypted). Joplin 3.7 writes `e2ee`,
	 * `activeMasterKeyId` and `masterKeys` into every info.json (Synchronizer, syncInfoUtils.ts).
	 */
	public static function targetReason(?string $info): ?string {
		$j = $info === null ? null : json_decode($info, true);
		if (!is_array($j) || ($j['version'] ?? null) !== 3 || !array_key_exists('e2ee', $j)) {
			return 'format';
		}
		$v = is_array($j['e2ee']) ? ($j['e2ee']['value'] ?? null) : null;
		$active = $j['activeMasterKeyId'] ?? '';
		if (is_array($active)) {
			$active = $active['value'] ?? '';
		}
		$keys = $j['masterKeys'] ?? [];
		if (!is_bool($v) || !is_string($active) || !is_array($keys)) {
			return 'format';
		}
		return $v || $active !== '' || $keys !== [] ? 'e2ee' : null;
	}

	/**
	 * Whether one of the files of `locks/` is an active Joplin lock: a sync or exclusive lock of an old client (both
	 * refuse) whose file is younger than 3 minutes. Joplin 3.7 writes none (LockHandler is disabled).
	 * @param list<array{0: string, 1: int}> $files name and mtime (Unix seconds)
	 */
	public static function activeLock(array $files, int $now): bool {
		foreach ($files as [$name, $mtime]) {
			if (preg_match(self::LOCK_NAME, $name) && $now - $mtime < self::LOCK_TTL) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The copy of the user's version when the note changed meanwhile (§4.3): a normal note (is_conflict 0) with
	 * a new id in notebook $parent (NoteWriter gives the original's notebook, '' if that one is in the trash), the
	 * props of the current file (if it is still a readable note; else Joplin's note fields with defaults), with: new
	 * id; created and updated times now; not shared (as Note.createConflictNote: is_shared, share_id removed);
	 * conflict_original_id = the original; not in the trash; not locked (the copy must be editable).
	 * Null if the input cannot be written safely.
	 */
	public static function conflictCopy(?string $current, string $newId, string $title, string $body, string $originalId,
		string $parent, int $now): ?string {
		if (!preg_match(SyncItem::ID, $newId) || !preg_match(SyncItem::ID, $originalId) || !self::safe($title, $body)) {
			return null;
		}
		if ($parent !== '' && !preg_match(SyncItem::ID, $parent)) {
			return null;
		}
		$t = self::isoTime($now);
		$set = ['id' => $newId, 'parent_id' => $parent, 'created_time' => $t, 'updated_time' => $t, 'user_created_time' => $t, 'user_updated_time' => $t,
			'is_conflict' => '0', 'is_shared' => '0', 'share_id' => '', 'conflict_original_id' => $originalId, 'deleted_time' => '0'];
		$old = $current === null || str_contains($current, "\r") ? null : SyncItem::parse($current);
		$parts = $current === null ? null : self::split($current);
		$lines = [];
		if ($old !== null && $parts !== null && self::noteReason($old, $originalId) !== 'notfound' && !$old['encrypted']
			&& $old['markup'] === 1 && array_diff_key($set, $old['props']) === []) {
			if (array_key_exists('is_locked', $old['props'])) {
				$set['is_locked'] = '0';
			}
			foreach ($parts[1] as $line) {
				$k = self::key($line);
				$lines[] = array_key_exists($k, $set) ? $k . ': ' . $set[$k] : $line;
			}
			$want = array_merge($old['props'], $set);
		} else {
			$want = array_merge(self::NOTE_PROPS, $set);
			foreach ($want as $k => $v) {
				$lines[] = $k . ': ' . $v;
			}
		}
		$new = self::serialize($title, $body, $lines);
		return self::verify($new, $newId, $title, $body, $want) ? $new : null;
	}


	// ---- 0.5 stage C: new items and changed properties (create, move, tags, attachments, trash) ----

	/** A name of a notebook or tag: one line, trimmed, 1..MAX_NAME characters, valid UTF-8; else null. */
	public static function cleanName(string $s): ?string {
		if (strlen($s) > 4 * self::MAX_NAME || !mb_check_encoding($s, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $s)) {
			return null;
		}
		$s = trim($s);
		return $s === '' || mb_strlen($s) > self::MAX_NAME ? null : $s;
	}

	/** Builds a new item: the defaults of its type in Joplin's order, $set over them; checked by reading it back. */
	private static function build(array $defaults, array $set, string $title, string $body, bool $propsOnly = false): ?string {
		foreach ($set as $k => $v) {
			if (!array_key_exists($k, $defaults) || preg_match('/[\r\n]/', $v) || !mb_check_encoding($v, 'UTF-8')) {
				return null;
			}
		}
		if (!preg_match(SyncItem::ID, $set['id'] ?? '') || !self::safe($title, $body)) {
			return null;
		}
		$want = array_merge($defaults, $set);
		$lines = [];
		foreach ($want as $k => $v) {
			$lines[] = $k . ': ' . $v;
		}
		$new = $propsOnly ? implode("\n", $lines) : self::serialize($title, $body, $lines);
		$p = SyncItem::parse($new);
		if ($p === null || $p['id'] !== $set['id'] || $p['type'] !== (int)$want['type_'] || $p['title'] !== $title || $p['body'] !== $body || $p['encrypted']) {
			return null;
		}
		$got = $p['props'];
		ksort($got);
		ksort($want);
		return $got === $want ? $new : null;
	}

	private static function times(int $now): array {
		$t = self::isoTime($now);
		return ['created_time' => $t, 'updated_time' => $t, 'user_created_time' => $t, 'user_updated_time' => $t];
	}

	/** A new Markdown note in notebook $parent (required: Joplin shows no note without one). */
	public static function newNote(string $id, string $parent, string $title, string $body, int $now): ?string {
		if (!preg_match(SyncItem::ID, $parent)) {
			return null;
		}
		return self::build(self::NOTE_PROPS, ['id' => $id, 'parent_id' => $parent, 'order' => (string)$now] + self::times($now), $title, $body);
	}

	/** A new notebook, at the top level ($parent '') or below $parent. */
	public static function newNotebook(string $id, string $parent, string $title, int $now): ?string {
		$title = self::cleanName($title);
		if ($title === null || ($parent !== '' && !preg_match(SyncItem::ID, $parent))) {
			return null;
		}
		return self::build(self::FOLDER_PROPS, ['id' => $id, 'parent_id' => $parent] + self::times($now), $title, '');
	}

	/** A new tag (title as typed, trimmed; Joplin compares tag names without case). */
	public static function newTag(string $id, string $title, int $now): ?string {
		$title = self::cleanName($title);
		return $title === null ? null : self::build(self::TAG_PROPS, ['id' => $id] + self::times($now), $title, '');
	}

	/** The link of a tag to a note (Joplin: properties only, no title line). */
	public static function newNoteTag(string $id, string $note, string $tag, int $now): ?string {
		if (!preg_match(SyncItem::ID, $note) || !preg_match(SyncItem::ID, $tag)) {
			return null;
		}
		return self::build(self::NOTE_TAG_PROPS, ['id' => $id, 'note_id' => $note, 'tag_id' => $tag] + self::times($now), '', '', true);
	}

	/** The metadata item of an attachment (its bytes are the file `.resource/<id>`); title = the file name. */
	public static function newResource(string $id, string $title, string $mime, string $ext, int $size, int $now): ?string {
		if (!preg_match('/^[a-z0-9]{0,16}\z/', $ext) || !preg_match('#^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*\z#', $mime) || $size < 0
			|| preg_match('/[\r\n]/', $title)) {
			return null;
		}
		return self::build(self::RESOURCE_PROPS, ['id' => $id, 'mime' => $mime, 'file_extension' => $ext, 'size' => (string)$size,
			'blob_updated_time' => (string)$now] + self::times($now), $title, '');
	}

	/**
	 * The current file of an item of $type with some properties changed (move: parent_id; trash: deleted_time = NOW;
	 * restore: deleted_time 0) and updated_time = max(now, old + 1 ms); user_updated_time stays (as Joplin when moving
	 * or trashing). Every other byte as it was: title and text are not touched at all. Null if the file is not a plain
	 * item of that type, a property is missing or not there exactly once, or the result would not read back as meant.
	 */
	public static function setProps(string $current, int $type, array $set, int $now): ?string {
		if (isset($set['updated_time']) || $set === []) {
			return null;
		}
		$old = SyncItem::parse($current);
		if ($old === null || $old['type'] !== $type || $old['encrypted']) {
			return null;
		}
		$ms = self::nextTime($now, self::parseTime($old['props']['updated_time'] ?? ''));
		$set['updated_time'] = self::isoTime($ms);
		foreach ($set as $k => $v) {
			if ($v === self::NOW) {
				$set[$k] = (string)$ms;
			} elseif (preg_match('/[\r\n]/', $v) || !mb_check_encoding($v, 'UTF-8')) {
				return null;
			}
		}
		$lines = explode("\n", $current);
		$seen = array_fill_keys(array_keys($set), 0);
		$start = null;
		for ($i = count($lines) - 1; $i >= 0; $i--) {
			if (trim($lines[$i]) === '') {
				$start = $i + 1;
				break;
			}
			$k = self::key($lines[$i]);
			if (isset($seen[$k])) {
				$seen[$k]++;
				$lines[$i] = $k . ': ' . $set[$k];
			}
		}
		// Joplin before 2.15 wrote no deleted_time line, and it never rewrites an untouched item: added before type_
		// (the last line; Joplin reads the properties by name). No other property is ever added.
		if (($seen['deleted_time'] ?? 1) === 0 && $start !== null && self::key((string)end($lines)) === 'type_') {
			array_splice($lines, count($lines) - 1, 0, ['deleted_time: ' . $set['deleted_time']]);
			$seen['deleted_time'] = 1;
		}
		// 0.6 P1: user_data (and a notebook's icon) appeared in later Joplin versions; an older item may lack the line.
		// Added where Joplin 3.7 writes it: before the next of its props in Joplin's order that the item has, else
		// before type_ (the last line). Only these two; every other line stays as it is.
		$order = array_keys(match ($type) {
			SyncItem::NOTE => self::NOTE_PROPS, SyncItem::FOLDER => self::FOLDER_PROPS, SyncItem::TAG => self::TAG_PROPS,
			SyncItem::RESOURCE => self::RESOURCE_PROPS, default => [],
		});
		foreach (['icon', 'user_data'] as $k) {
			if (($seen[$k] ?? 1) !== 0 || $start === null || !in_array($k, $order, true) || self::key((string)end($lines)) !== 'type_') {
				continue;
			}
			$at = count($lines) - 1;
			$next = array_slice($order, (int)array_search($k, $order, true) + 1);
			for ($i = $start; $i < count($lines) - 1; $i++) {
				if (in_array(self::key($lines[$i]), $next, true)) {
					$at = $i;
					break;
				}
			}
			array_splice($lines, $at, 0, [$k . ': ' . $set[$k]]);
			$seen[$k] = 1;
		}
		// a CR is fine in the text (unchanged lines) but never in the property block
		if ($start === null || array_unique($seen) !== [array_key_first($seen) => 1] || str_contains(implode("\n", array_slice($lines, $start)), "\r")) {
			return null;
		}
		$new = implode("\n", $lines);
		$p = SyncItem::parse($new);
		$want = array_merge($old['props'], $set);
		if ($p === null) {
			return null;
		}
		$got = $p['props'];
		ksort($got);
		ksort($want);
		// title and text: the lines before the property block, unchanged by construction; checked once more
		return $got === $want && $p['id'] === $old['id'] && $p['type'] === $type && $p['title'] === $old['title'] && $p['body'] === $old['body']
			&& array_slice($lines, 0, $start) === array_slice(explode("\n", $current), 0, $start) ? $new : null;
	}

	/** Markdown link of an attachment: `![name](:/id)` for a picture, `[name](:/id)` else; the name without brackets. */
	public static function resourceLink(string $id, string $name, bool $image): string {
		$name = trim((string)preg_replace('/[\[\]\x00-\x1F\x7F]+/', ' ', $name));
		$name = (string)preg_replace('/ {2,}/', ' ', $name);
		return ($image ? '!' : '') . '[' . $name . '](:/' . $id . ')';
	}

	/** The text with $link at its end, after a blank line (nothing before it if the text is empty). */
	public static function appendLink(string $body, string $link): string {
		$t = rtrim($body, "\n");
		return $t === '' ? $link : $t . "\n\n" . $link;
	}

	/**
	 * The text without the links to attachment $id (`![…](:/id)`, `[…](:/id "title")`, `<img … src=":/id" …>`), and how
	 * many were removed. Other text stays as it was.
	 * @return array{0: string, 1: int}
	 */
	public static function removeLinks(string $body, string $id): array {
		if (!preg_match(SyncItem::ID, $id)) {
			return [$body, 0];
		}
		$n = 0;
		$out = preg_replace_callback('/!?\[[^\]\n]*\]\(:\/' . $id . '(?:\s+"[^"\n]*")?\)|<img\b[^>\n]*\bsrc=["\']:\/' . $id . '["\'][^>\n]*>/i',
			function () use (&$n) {
				$n++;
				return '';
			}, $body);
		return [$out ?? $body, $out === null ? 0 : $n];
	}
}
