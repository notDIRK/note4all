<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * 0.6 P1 (D-cad): writers for the marks Joplin and the Notebook Multitool keep in a sync item (pure functions).
 *
 * - icon(): Joplin's folder prop `icon` for one emoji, `{"type":1,"emoji":…,"name":"","dataUrl":""}` (@joplin/lib 3.7
 *   Folder.serializeIcon of {...defaultFolderIcon(), emoji}: Joplin's key order, as in fixture marks/ea4ab…); '' removes it (serializeIcon(null)).
 * - setMeta(): the Multitool's entry `m` in prop `user_data` ({"<plugin id>": {"m": {v: value, t: time[, d: 1]}}}, as
 *   @joplin/lib models/utils/userData.ts setUserData). Value {v, o order, f favourite, c colour, i emoji, p pinned}:
 *   v 1 = o/f/c only, v 2 = with i (the plugin's src/meta.ts), v 3 = with p (new in Note4ALL 0.6: a pin; a Multitool
 *   that knows only v 1/2 shows such a notebook read-only instead of dropping the pin on its next write). A stored
 *   version newer than 3 is refused (fields unknown here would be lost). Nothing left set: the entry is marked
 *   deleted (deleteItemUserData: {v: 0, t, d: 1}).
 *   Byte safety: only the bytes of our `m` entry change (or are appended); every other byte of the JSON, other
 *   plugins' entries and our other keys included, stays as it was (spliced, never re-encoded).
 */
class UserData {
	public const VERSION = 3;
	private const FIELDS = ['o', 'f', 'c', 'i', 'p'];
	private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS;
	private const MAX = 262144;

	/** Joplin's icon prop for $emoji, '' for null (no icon); null if $emoji is not one emoji. */
	public static function icon(?string $emoji): ?string {
		if ($emoji === null) {
			return '';
		}
		if (!Marks::isIcon($emoji)) {
			return null;
		}
		return '{"type":1,"emoji":' . json_encode($emoji, self::FLAGS) . ',"name":"","dataUrl":""}';
	}

	/** Favourite/pin of an item's user_data: ['f' => true, 'p' => true] as set. */
	public static function flags(string $raw): array {
		$v = self::current($raw);
		$out = [];
		foreach (['f', 'p'] as $k) {
			if (is_array($v) && ($v[$k] ?? null) === true) {
				$out[$k] = true;
			}
		}
		return $out;
	}

	/**
	 * The new user_data with $set applied to our `m` value (null = remove a field), or null if refused (not JSON, other
	 * shapes, a newer version, a bad value). Unchanged value: $raw as it is.
	 * @param array<string, mixed> $set
	 */
	public static function setMeta(string $raw, array $set, int $nowMs): ?string {
		foreach ($set as $k => $v) {
			if (!in_array($k, self::FIELDS, true) || !self::valid($k, $v)) {
				return null;
			}
		}
		if (strlen($raw) > self::MAX || ($raw !== '' && !mb_check_encoding($raw, 'UTF-8'))) {
			return null;
		}
		$doc = $raw === '' ? '{}' : $raw;
		$top = self::members($doc);
		if ($top === null) {
			return null;
		}
		$ns = $top['keys'][Marks::PLUGIN] ?? null;
		$inner = null;
		if ($ns !== null) {
			$inner = self::members(substr($doc, $ns[0], $ns[1] - $ns[0]));
			if ($inner === null) {
				return null;
			}
		}
		$m = null;
		if ($inner !== null && isset($inner['keys']['m'])) {
			[$a, $b] = $inner['keys']['m'];
			$entry = json_decode(substr($doc, $ns[0] + $a, $b - $a), true);
			if (!is_array($entry) || array_is_list($entry) && $entry !== []) {
				return null;
			}
			$m = empty($entry['d']) && array_key_exists('v', $entry) ? $entry['v'] : null;
		}
		$old = is_array($m) && !array_is_list($m) ? $m : [];
		if ($old !== [] && !in_array($old['v'] ?? null, [1, 2, self::VERSION], true)) {
			return null;
		}
		$new = $old;
		foreach ($set as $k => $v) {
			if ($v === null) {
				unset($new[$k]);
			} else {
				$new[$k] = is_float($v) && floor($v) === $v && abs($v) < 2 ** 53 ? (int)$v : $v;
			}
		}
		unset($new['v']);
		$known = array_intersect(self::FIELDS, array_keys($new));
		$ordered = ['v' => isset($new['p']) ? self::VERSION : (isset($new['i']) && Marks::isIcon($new['i']) ? 2 : 1)];
		foreach ($known as $k) {
			$ordered[$k] = $new[$k];
		}
		foreach ($new as $k => $v) {
			$ordered[$k] ??= $v;
		}
		if (self::norm($old) === self::norm($ordered) || ($old === [] && count($ordered) === 1)) {
			return $raw; // nothing changes: nothing to write
		}
		$json = json_encode($ordered, self::FLAGS);
		if ($json === false) {
			return null;
		}
		$value = count($ordered) === 1 ? '{"v":0,"t":' . $nowMs . ',"d":1}' : '{"v":' . $json . ',"t":' . $nowMs . '}';
		if ($ns === null) {
			$add = '"' . Marks::PLUGIN . '":{"m":' . $value . '}';
			return substr($doc, 0, $top['end']) . ($top['keys'] ? ',' : '') . $add . substr($doc, $top['end']);
		}
		if (isset($inner['keys']['m'])) {
			[$a, $b] = $inner['keys']['m'];
			return substr($doc, 0, $ns[0] + $a) . $value . substr($doc, $ns[0] + $b);
		}
		$at = $ns[0] + $inner['end'];
		return substr($doc, 0, $at) . ($inner['keys'] ? ',' : '') . '"m":' . $value . substr($doc, $at);
	}

	/** A value for comparing: keys sorted, whole floats as ints (3.0 and 3 are the same order). */
	private static function norm(array $m): array {
		ksort($m);
		return array_map(fn ($v) => is_float($v) && floor($v) === $v && abs($v) < 2 ** 53 ? (int)$v : $v, $m);
	}

	private static function valid(string $k, mixed $v): bool {
		if ($v === null) {
			return true;
		}
		return match ($k) {
			'o' => (is_int($v) || is_float($v)) && is_finite((float)$v),
			'f', 'p' => $v === true,
			'c' => is_string($v) && isset(Marks::COLORS[$v]),
			'i' => Marks::isIcon($v),
			default => false,
		};
	}

	/** Our current `m` value (null: none or deleted). */
	private static function current(string $raw): mixed {
		if ($raw === '' || strlen($raw) > self::MAX) {
			return null;
		}
		$d = json_decode($raw, true, 64);
		$e = is_array($d) ? ($d[Marks::PLUGIN]['m'] ?? null) : null;
		return is_array($e) && empty($e['d']) ? ($e['v'] ?? null) : null;
	}

	/**
	 * The members of a JSON object text: key => [value start, value end] (byte offsets), 'end' = offset of the closing
	 * brace. Null if it is not one valid JSON object or a key repeats.
	 * @return array{keys: array<string, array{int, int}>, end: int}|null
	 */
	private static function members(string $s): ?array {
		$d = json_decode($s, false, 64);
		if (!$d instanceof \stdClass) {
			return null;
		}
		$i = self::ws($s, 0);
		if (($s[$i] ?? '') !== '{') {
			return null;
		}
		$i = self::ws($s, $i + 1);
		$keys = [];
		if (($s[$i] ?? '') === '}') {
			return ['keys' => [], 'end' => $i];
		}
		while (true) {
			$ks = $i;
			$i = self::skipString($s, $i);
			$key = json_decode(substr($s, $ks, $i - $ks));
			if (!is_string($key) || isset($keys[$key])) {
				return null;
			}
			$i = self::ws($s, $i);
			if (($s[$i] ?? '') !== ':') {
				return null;
			}
			$vs = self::ws($s, $i + 1);
			$i = self::skipValue($s, $vs);
			$keys[$key] = [$vs, $i];
			$i = self::ws($s, $i);
			$c = $s[$i] ?? '';
			if ($c === '}') {
				return ['keys' => $keys, 'end' => $i];
			}
			if ($c !== ',') {
				return null;
			}
			$i = self::ws($s, $i + 1);
		}
	}

	private static function ws(string $s, int $i): int {
		return $i + strspn($s, " \t\r\n", $i);
	}

	/** End offset of the string starting at $i (the text is valid JSON: checked before). */
	private static function skipString(string $s, int $i): int {
		for ($i++, $n = strlen($s); $i < $n; $i++) {
			if ($s[$i] === '\\') {
				$i++;
			} elseif ($s[$i] === '"') {
				return $i + 1;
			}
		}
		return $n;
	}

	/** End offset of the value starting at $i. */
	private static function skipValue(string $s, int $i): int {
		$c = $s[$i] ?? '';
		if ($c === '"') {
			return self::skipString($s, $i);
		}
		if ($c === '{' || $c === '[') {
			$depth = 0;
			for ($n = strlen($s); $i < $n; $i++) {
				$ch = $s[$i];
				if ($ch === '"') {
					$i = self::skipString($s, $i) - 1;
				} elseif ($ch === '{' || $ch === '[') {
					$depth++;
				} elseif ($ch === '}' || $ch === ']') {
					if (--$depth === 0) {
						return $i + 1;
					}
				}
			}
			return $n;
		}
		return $i + strcspn($s, ",}] \t\r\n", $i);
	}
}
