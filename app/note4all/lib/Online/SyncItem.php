<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Reader of Joplin's sync item format (files `<id>.md` in the sync target), read only.
 *
 * Format as written by @joplin/lib `BaseItem.serialize()` (3.7): the title line, a blank line, the body (notes
 * only; may contain blank lines), a blank line, then one `key: value` line per property, `type_` included.
 * Missing parts are left out (empty body: title, blank, props; encrypted items from `serializeForSync()`: props only,
 * with `encryption_applied: 1` and `encryption_cipher_text`). `unserialize()` reads the props from the end up to the
 * first blank line; the rest is title (first line) and body (after the title and one more line). Property values
 * escape newlines as `\n` / `\r`. Times are ISO-8601 UTC (`YYYY-MM-DDTHH:mm:ss.SSSZ`).
 * Types (BaseModel.ModelType): 1 note, 2 folder, 4 resource, 5 tag, 6 note-tag; others (13 revision, …) are not shown.
 */
class SyncItem {
	public const NOTE = 1;
	public const FOLDER = 2;
	public const RESOURCE = 4;
	public const TAG = 5;
	public const NOTE_TAG = 6;

	public const ID = '/^[0-9a-f]{32}\z/';
	/** More property lines than this: not a sync item (Joplin writes fewer than 100). */
	private const MAX_PROPS = 1000;

	/**
	 * The whole file as an item, or null if it is not one.
	 * @return array{id: string, type: int, title: string, body: string, parent_id: string, updated: int,
	 *   deleted: bool, conflict: bool, encrypted: bool, todo: bool, done: bool, markup: int, props: array<string, string>}|null
	 */
	public static function parse(string $content): ?array {
		// From the end, line by line, without splitting the whole file (that took about 65 times its size).
		$c = str_contains($content, "\r\n") ? str_replace("\r\n", "\n", $content) : $content;
		unset($content);
		$len = strlen($c);
		$props = [];
		$end = $len;     // end of the current line (exclusive)
		$restEnd = null; // end of title and body: before the newline that precedes the blank line
		while (true) {
			$nl = $end > 0 ? strrpos($c, "\n", $end - $len - 1) : false;
			$start = $nl === false ? 0 : $nl + 1;
			$line = trim(substr($c, $start, $end - $start));
			if ($line === '') {
				$restEnd = $nl === false ? 0 : max(0, $start - 1);
				if ($nl === false) {
					$restEnd = -1; // the blank line is the first line: no title, no body
				}
				break;
			}
			if (count($props) >= self::MAX_PROPS || !self::prop($line, $props)) {
				return null;
			}
			if ($nl === false) {
				break; // props only
			}
			$end = $nl;
		}
		$title = '';
		$body = '';
		if ($restEnd !== null && $restEnd >= 0) {
			$p1 = strpos($c, "\n");
			if ($p1 === false || $p1 >= $restEnd) {
				$title = substr($c, 0, $restEnd);
			} else {
				$title = substr($c, 0, $p1);
				$p2 = strpos($c, "\n", $p1 + 1);
				if ($p2 !== false && $p2 < $restEnd) {
					$body = substr($c, $p2 + 1, $restEnd - $p2 - 1);
				}
			}
		}
		return self::item($props, $title, $body);
	}

	/**
	 * Title and props of a large file from its first and last bytes, without reading the body.
	 * $tail must reach back over the blank line before the props; its first line may be cut and is dropped.
	 * Returns null if the tail does not contain the whole props block (the caller then reads the whole file).
	 * With $complete, $head is the whole file.
	 */
	public static function parseMeta(string $head, string $tail, bool $complete): ?array {
		if ($complete) {
			return self::parse($head);
		}
		$lines = explode("\n", str_replace("\r\n", "\n", $tail));
		array_shift($lines); // possibly cut
		$props = [];
		$found = false;
		for ($i = count($lines) - 1; $i >= 0; $i--) {
			$line = trim($lines[$i]);
			if ($line === '') {
				$found = true;
				break;
			}
			if (!self::prop($line, $props)) {
				return null;
			}
		}
		if (!$found) {
			return null;
		}
		$first = explode("\n", str_replace("\r\n", "\n", $head), 2)[0];
		// A file that starts with props (encrypted) has no title line; its head starts with "id: ".
		$title = isset($props['encryption_applied']) && $props['encryption_applied'] === '1' ? '' : $first;
		return self::item($props, $title, '');
	}

	/**
	 * A note too large to read whole: props from the file's end ($tail), title and the beginning of the body from its
	 * start ($head, cut anywhere). Null if the tail does not hold the whole props block.
	 */
	public static function parseLarge(string $head, string $tail): ?array {
		$item = self::parseMeta($head, $tail, false);
		if ($item === null || $item['encrypted'] || $item['type'] !== self::NOTE) {
			return $item;
		}
		$item['body'] = explode("\n", str_replace("\r\n", "\n", $head), 3)[2] ?? '';
		return $item;
	}

	/** @param array<string, string> $props */
	private static function prop(string $line, array &$props): bool {
		$p = strpos($line, ':');
		if ($p === false) {
			return false;
		}
		$key = trim(substr($line, 0, $p));
		if (!isset($props[$key])) { // from the end: the last one wins, as in Joplin
			$props[$key] = str_replace(['\\n', '\\r'], ["\n", "\r"], trim(substr($line, $p + 1)));
		}
		return true;
	}

	/** @param array<string, string> $props */
	private static function item(array $props, string $title, string $body): ?array {
		if (!isset($props['type_']) || !ctype_digit($props['type_'])) {
			return null;
		}
		$id = $props['id'] ?? '';
		if (!preg_match(self::ID, $id)) {
			return null;
		}
		$type = (int)$props['type_'];
		$updated = self::time($props['user_updated_time'] ?? '') ?: self::time($props['updated_time'] ?? '');
		return [
			'id' => $id,
			'type' => $type,
			'title' => $title,
			'body' => $type === self::NOTE ? $body : '',
			'parent_id' => preg_match(self::ID, $props['parent_id'] ?? '') ? $props['parent_id'] : '',
			'updated' => $updated,
			'deleted' => ($props['deleted_time'] ?? '0') !== '0' && ($props['deleted_time'] ?? '') !== '',
			'conflict' => ($props['is_conflict'] ?? '0') === '1',
			'encrypted' => ($props['encryption_applied'] ?? '0') === '1',
			'todo' => ($props['is_todo'] ?? '0') === '1',
			'done' => ($props['todo_completed'] ?? '0') !== '0' && ($props['todo_completed'] ?? '') !== '',
			'markup' => (int)($props['markup_language'] ?? '1'),
			'props' => $props,
		];
	}

	/** ISO-8601 UTC time as Unix milliseconds, 0 if empty or unreadable. */
	private static function time(string $s): int {
		if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d):(\d\d)(?:\.(\d{1,3}))?Z\z/', $s, $m)) {
			return 0;
		}
		$t = gmmktime((int)$m[4], (int)$m[5], (int)$m[6], (int)$m[2], (int)$m[3], (int)$m[1]);
		return $t * 1000 + (int)str_pad($m[7] ?? '0', 3, '0');
	}
}
