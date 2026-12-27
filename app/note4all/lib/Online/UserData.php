<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * 0.6 P1 (D-cad): writers for the marks Joplin and the Notebook Multitool keep in a sync item (pure functions).
 *
 * - icon(): Joplin's folder prop `icon` for one emoji, `{"type":1,"emoji":…,"name":"","dataUrl":""}` (@joplin/lib 3.7
 *   Folder.serializeIcon of {...defaultFolderIcon(), emoji}: Joplin's key order, as in fixture marks/ea4ab…); '' removes it (serializeIcon(null)).
 * - setMeta(): the Multitool's entry `m` in prop `user_data` ({"<plugin id>": {"m": {v: value, t: time[, d: 1]}}}, as
 *   @joplin/lib models/utils/userData.ts setUserData). Value {v, o order, f favourite, c colour, i emoji}: v 1 = o/f/c
 *   only, v 2 = with i (the plugin's src/meta.ts). A stored version newer than 2 is refused (fields unknown here would be
 *   lost). Nothing left set: the entry is marked deleted (deleteItemUserData: {v: 0, t, d: 1}).
 * - The pin (Note4ALL 0.6, D-cb1) is its own key `pin` of the same plugin id: {v: 1, t} = pinned, unpinned = deleted
 *   {v: 0, t, d: 1}. Not a field of `m`: `m` stays version 1/2, so the Multitool 0.4 (knows m v 1/2) keeps such a
 *   notebook fully editable and simply does not know the pin.
 *   Byte safety: only the bytes of our `m`/`pin` entries change (or are appended); every other byte of the JSON, other
 *   plugins' entries and our other keys included, stays as it was (spliced, never re-encoded).
 */
class UserData {
	public const VERSION = 2;
	private const FIELDS = ['o', 'f', 'c', 'i', 'p']; // p: the pin key, not a field of m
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
		$v = self::current($raw, 'm');
		$out = [];
		if (is_array($v) && ($v['f'] ?? null) === true) {
			$out['f'] = true;
		}
		if (self::current($raw, 'pin') === 1) {
			$out['p'] = true;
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
		$out = $raw;
		$m = array_diff_key($set, ['p' => 1]);
		if ($m !== []) {
			$out = self::setM($out, $m, $nowMs);
		}
		if ($out !== null && array_key_exists('p', $set)) {
			$out = self::setPin($out, $set['p'] === true, $nowMs);
		}
		return $out !== null && strlen($out) <= self::MAX ? $out : null;
	}

	/**
	 * Where our entry $key is: [doc, top members, namespace span|null, namespace members|null, the stored entry (array)|
	 * null if absent]; null if the shapes are not ours to change.
	 */
	private static function locate(string $raw, string $key): ?array {
		$doc = $raw === '' ? '{}' : $raw;
		$top = self::members($doc);
		if ($top === null) {
			return null;
		}
		$ns = $top['keys'][Marks::PLUGIN] ?? null;
		$inner = null;
		$entry = null;
		if ($ns !== null) {
			$inner = self::members(substr($doc, $ns[0], $ns[1] - $ns[0]));
			if ($inner === null) {
				return null;
			}
			if (isset($inner['keys'][$key])) {
				[$a, $b] = $inner['keys'][$key];
				$entry = json_decode(substr($doc, $ns[0] + $a, $b - $a), true);
				if (!is_array($entry) || array_is_list($entry) && $entry !== []) {
					return null;
				}
			}
		}
		return [$doc, $top, $ns, $inner, $entry];
	}

	/** $doc with our entry $key set to the JSON text $value (replaced in place or appended). */
	private static function put(array $at, string $key, string $value): string {
		[$doc, $top, $ns, $inner] = $at;
		if ($ns === null) {
			$add = '"' . Marks::PLUGIN . '":{' . json_encode($key) . ':' . $value . '}';
			return substr($doc, 0, $top['end']) . ($top['keys'] ? ',' : '') . $add . substr($doc, $top['end']);
		}
		if (isset($inner['keys'][$key])) {
			[$a, $b] = $inner['keys'][$key];
			return substr($doc, 0, $ns[0] + $a) . $value . substr($doc, $ns[0] + $b);
		}
		$p = $ns[0] + $inner['end'];
		return substr($doc, 0, $p) . ($inner['keys'] ? ',' : '') . json_encode($key) . ':' . $value . substr($doc, $p);
	}

	/** The pin entry set (pinned) or deleted; unchanged state: $raw as it is; an unknown stored shape: null. */
	private static function setPin(string $raw, bool $pin, int $nowMs): ?string {
		$at = self::locate($raw, 'pin');
		if ($at === null) {
			return null;
		}
		$e = $at[4];
		$was = false;
		if ($e !== null && empty($e['d'])) {
			if (!in_array($e['v'] ?? null, [0, 1], true)) {
				return null;
			}
			$was = $e['v'] === 1;
		}
		if ($was === $pin) {
			return $raw;
		}
		return self::put($at, 'pin', $pin ? '{"v":1,"t":' . $nowMs . '}' : '{"v":0,"t":' . $nowMs . ',"d":1}');
	}

	/** The fields o/f/c/i of our entry `m` set (null = removed). */
	private static function setM(string $raw, array $set, int $nowMs): ?string {
		$at = self::locate($raw, 'm');
		if ($at === null) {
			return null;
		}
		$entry = $at[4];
		$m = $entry !== null && empty($entry['d']) && array_key_exists('v', $entry) ? $entry['v'] : null;
		$old = is_array($m) && !array_is_list($m) ? $m : [];
		if ($old !== [] && !in_array($old['v'] ?? null, [1, self::VERSION], true)) {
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
		$ordered = ['v' => isset($new['i']) && Marks::isIcon($new['i']) ? 2 : 1];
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
		return self::put($at, 'm', count($ordered) === 1 ? '{"v":0,"t":' . $nowMs . ',"d":1}' : '{"v":' . $json . ',"t":' . $nowMs . '}');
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

	/** Our current value of $key (null: none or deleted). */
	private static function current(string $raw, string $key): mixed {
		if ($raw === '' || strlen($raw) > self::MAX) {
			return null;
		}
		$d = json_decode($raw, true, 64);
		$e = is_array($d) ? ($d[Marks::PLUGIN][$key] ?? null) : null;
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
