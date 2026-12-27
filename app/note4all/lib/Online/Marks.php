<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Marks shown with notebooks and notes, read from sync items, validated strictly; anything unknown is ignored.
 * Read only (pure functions on parsed props).
 *
 * - Joplin's notebook icon: folder prop `icon` = JSON.stringify({type, emoji, name, dataUrl}) (@joplin/lib 3.7
 *   Folder.serializeIcon, FolderIconType 1 emoji, 2 dataUrl, 3 FontAwesome). Kept: one emoji (isIcon), a
 *   FontAwesome class list (`fas fa-book`; shown only if the page ships the font, nothing is loaded from outside), a
 *   data URL only as a small PNG/JPEG/GIF/WebP whose bytes really are that image (no SVG: it can carry script).
 * - Notebook Multitool plugin (io.github.notdirk.notebook-multitool): folder prop `user_data` = JSON
 *   {"<plugin id>": {"<key>": {v: value, t: time, d?: 1}}} (@joplin/lib models/utils/userData.ts; the plugin writes with
 *   joplin.data.userDataSet). Key `m` {v, o order, f favourite, c colour name, i emoji} read like the plugin's
 *   src/meta.ts readMeta (only known colour names, isIcon); key `pin` {v: 1} = pinned (Note4ALL 0.6, D-cb1);
 *   key `h` {v: 1, p: {childNote: parentNote}} = subpages
 *   (notes below notes, src/hierarchy.ts), resolved like effectiveParents.
 * - Notes: todo due time (`todo_due`, Unix ms) and the ids linked in the body (`:/<id>`; attachments among them).
 */
class Marks {
	public const PLUGIN = 'io.github.notdirk.notebook-multitool';
	public const COLORS = ['red' => '#e5484d', 'orange' => '#f76b15', 'yellow' => '#e2b308', 'green' => '#30a46c',
		'teal' => '#12a594', 'blue' => '#3e63dd', 'purple' => '#8e4ec6', 'pink' => '#d6409f', 'grey' => '#8b8d98'];
	private const MAX_IMAGE = 100 * 1024;
	private const MAX_LINKS = 200;
	private const MAX_SUBPAGES = 10000;
	private const IMAGES = ['image/png' => IMAGETYPE_PNG, 'image/jpeg' => IMAGETYPE_JPEG, 'image/gif' => IMAGETYPE_GIF,
		'image/webp' => IMAGETYPE_WEBP];

	/**
	 * Marks of a notebook from its props.
	 * @param array<string, string> $props
	 * @return array{icon?: array, color?: string, mark?: string, order?: int|float, favorite?: bool, pinned?: bool, subpages?: array<string, string>}
	 */
	public static function folder(array $props): array {
		$out = [];
		$icon = self::icon($props['icon'] ?? '');
		if ($icon !== null) {
			$out['icon'] = $icon;
		}
		$data = self::userData($props['user_data'] ?? '');
		$m = $data['m'] ?? null;
		if (is_array($m) && !array_is_list($m)) {
			if (isset($m['c']) && is_string($m['c']) && isset(self::COLORS[$m['c']])) {
				$out['color'] = $m['c'];
			}
			if (self::isIcon($m['i'] ?? null)) {
				$out['mark'] = $m['i'];
			}
			if (isset($m['o']) && (is_int($m['o']) || is_float($m['o'])) && is_finite((float)$m['o'])) {
				$out['order'] = $m['o'];
			}
			if (($m['f'] ?? null) === true) {
				$out['favorite'] = true;
			}
		}
		if (($data['pin'] ?? null) === 1) {
			$out['pinned'] = true; // Note4ALL 0.6 (D-cb1): own key `pin` {v: 1}
		}
		$h = $data['h'] ?? null;
		if (is_array($h) && is_array($h['p'] ?? null)) {
			$sp = [];
			foreach ($h['p'] as $child => $parent) {
				if (is_string($child) && is_string($parent) && preg_match(SyncItem::ID, $child) && preg_match(SyncItem::ID, $parent)
					&& $child !== $parent && count($sp) < self::MAX_SUBPAGES) {
					$sp[$child] = $parent;
				}
			}
			if ($sp) {
				$out['subpages'] = $sp;
			}
		}
		return $out;
	}

	/**
	 * Favourite and pin of a note (0.6 P1): the Multitool's `m` field f, Note4ALL's key `pin`.
	 * @param array<string, string> $props
	 * @return array{favorite?: true, pinned?: true}
	 */
	public static function noteFlags(array $props): array {
		$data = self::userData($props['user_data'] ?? '');
		$out = [];
		if (is_array($data['m'] ?? null) && ($data['m']['f'] ?? null) === true) {
			$out['favorite'] = true;
		}
		if (($data['pin'] ?? null) === 1) {
			$out['pinned'] = true;
		}
		return $out;
	}

	/**
	 * Marks of a note: due time of a todo, ids linked in the body (`:/id`, in order, unique).
	 * @return array{due: int, links: list<string>}
	 */
	public static function note(array $item): array {
		$due = (string)($item['props']['todo_due'] ?? '0');
		preg_match_all('/:\/([0-9a-f]{32})(?![0-9a-f])/', (string)($item['body'] ?? ''), $mm);
		return [
			'due' => $item['todo'] && ctype_digit($due) ? (int)$due : 0,
			'links' => array_slice(array_values(array_unique($mm[1])), 0, self::MAX_LINKS),
		];
	}

	/**
	 * One emoji (with modifiers, joiners or flags), nothing else: the plugin's meta.ts isIcon. Length counted in UTF-16
	 * code units like JavaScript.
	 */
	public static function isIcon(mixed $v): bool {
		if (!is_string($v) || $v === '' || !mb_check_encoding($v, 'UTF-8')) {
			return false;
		}
		if (strlen((string)mb_convert_encoding($v, 'UTF-16LE', 'UTF-8')) / 2 > 16) {
			return false;
		}
		if (!self::pictographic($v) || preg_match('/[\p{L}\p{N}\s<>&"\']/u', $v)) {
			return false;
		}
		return self::graphemes($v) === 1;
	}

	/** \X of this PCRE2 segments emoji sequences right (null = not probed yet). */
	private static ?bool $xEmoji = null;

	/**
	 * Number of user-perceived characters. \X is used where it segments emoji sequences right, probed once: PCRE2 10.42
	 * (Ubuntu 24.04) knows Extended_Pictographic but keeps two pictographs in one \X ('📁📁' = 1), 10.44 does not.
	 * Otherwise counted here: modifiers, variation selectors, tags and keycaps extend, a zero-width joiner joins, two
	 * regional indicators make one flag.
	 */
	private static function graphemes(string $v): int {
		self::$xEmoji ??= preg_match_all('/\X/u', "\u{1F4C1}\u{1F4C1}") === 2
			&& preg_match_all('/\X/u', "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}") === 1
			&& preg_match_all('/\X/u', "\u{1F1E9}\u{1F1EA}\u{1F1E9}\u{1F1EA}") === 2
			&& preg_match_all('/\X/u', "\u{1F44D}\u{1F3FD}") === 1;
		if (self::$xEmoji) {
			return (int)preg_match_all('/\X/u', $v);
		}
		$n = 0;
		$joined = false;
		$ri = false;
		foreach (mb_str_split($v) as $ch) {
			$c = mb_ord($ch);
			if ($c === 0xFE0F || $c === 0xFE0E || $c === 0x20E3 || ($c >= 0x1F3FB && $c <= 0x1F3FF) || ($c >= 0xE0020 && $c <= 0xE007F)) {
				continue;
			}
			if ($c === 0x200D) {
				$joined = true;
				continue;
			}
			if ($c >= 0x1F1E6 && $c <= 0x1F1FF) {
				if ($ri) {
					$ri = false;
					continue;
				}
				$ri = true;
			} else {
				$ri = false;
			}
			if (!$joined) {
				$n++;
			}
			$joined = false;
		}
		return $n;
	}

	/** Custom order first (ascending), then by title (natural, case-insensitive), then id: the plugin's compare. */
	public static function compare(array $a, array $b): int {
		$ao = isset($a['order']);
		$bo = isset($b['order']);
		if ($ao && $bo && $a['order'] != $b['order']) {
			return $a['order'] <=> $b['order'];
		}
		if ($ao !== $bo) {
			return $ao ? -1 : 1;
		}
		return strnatcasecmp($a['title'], $b['title']) ?: strcmp($a['id'], $b['id']);
	}

	/**
	 * Subpage parents that count for the given notes of one notebook: both known, no loop (loop members go to the
	 * top level). The plugin's hierarchy.ts effectiveParents.
	 * @param array<string, string> $parents
	 * @param list<string> $noteIds
	 * @return array<string, string>
	 */
	public static function effectiveParents(array $parents, array $noteIds): array {
		$known = array_flip($noteIds);
		$valid = [];
		foreach ($parents as $child => $parent) {
			$child = (string)$child;
			if (isset($known[$child], $known[$parent]) && $child !== $parent) {
				$valid[$child] = $parent;
			}
		}
		$out = [];
		foreach ($valid as $child => $parent) {
			$seen = [];
			$loop = false;
			for ($cur = $valid[$child] ?? null; $cur !== null; $cur = $valid[$cur] ?? null) {
				if ($cur === $child) {
					$loop = true;
					break;
				}
				if (isset($seen[$cur])) {
					break;
				}
				$seen[$cur] = true;
			}
			if (!$loop) {
				$out[$child] = $parent;
			}
		}
		return $out;
	}

	/**
	 * Parent of each notebook as the tree shows it: '' (top level) for a notebook without parent, with a parent that is
	 * not a notebook of the list, and for every member of a parent loop in broken data (its own parent, A <-> B, …), so
	 * that loop members are shown and no sum runs around a loop. A notebook below a loop member keeps its parent.
	 * Linear in the number of notebooks.
	 * @param array<string, string> $parentOf notebook id => parent id
	 * @return array<string, string>
	 */
	public static function folderParents(array $parentOf): array {
		$parent = [];
		foreach ($parentOf as $id => $p) {
			$id = (string)$id;
			$parent[$id] = $p !== '' && $p !== $id && isset($parentOf[$p]) ? $p : '';
		}
		$state = []; // 1: on the path being walked, 2: done
		foreach ($parent as $start => $_) {
			if (isset($state[$start])) {
				continue;
			}
			$path = [];
			for ($cur = (string)$start; $cur !== '' && !isset($state[$cur]); $cur = $parent[$cur]) {
				$state[$cur] = 1;
				$path[$cur] = count($path);
			}
			if ($cur !== '' && $state[$cur] === 1) { // the walk came back to its own path: a loop from $cur on
				foreach (array_slice(array_keys($path), $path[$cur]) as $member) {
					$parent[(string)$member] = '';
				}
			}
			foreach ($path as $id => $_) {
				$state[(string)$id] = 2;
			}
		}
		return $parent;
	}

	/**
	 * Notebooks hidden by the user's setting: each listed notebook that exists, and every notebook below it.
	 * @param array<string, string> $parentOf notebook id => parent id ('' = top level)
	 * @param list<string> $hidden
	 * @return array<string, true>
	 */
	public static function hiddenFolders(array $parentOf, array $hidden): array {
		$hidden = array_flip(array_filter($hidden, fn ($id) => isset($parentOf[$id])));
		if ($hidden === []) {
			return [];
		}
		// The parents the tree shows (loops broken: their members at the top level), so what is hidden is what the
		// tree shows below a hidden notebook. Memoised walk: linear also for long chains.
		$parents = self::folderParents($parentOf);
		$state = []; // id => true (hidden) / false (not)
		foreach ($parents as $id => $p) {
			$path = [];
			for ($cur = (string)$id; $cur !== '' && !isset($state[$cur]); $cur = (string)($parents[$cur] ?? '')) {
				if (isset($hidden[$cur])) {
					$state[$cur] = true;
					break;
				}
				$path[] = $cur;
			}
			$h = $cur !== '' && $state[$cur];
			foreach ($path as $q) {
				$state[$q] = $h;
			}
		}
		return array_filter($state);
	}

	private static function icon(string $raw): ?array {
		if ($raw === '' || strlen($raw) > self::MAX_IMAGE * 2) {
			return null;
		}
		$i = json_decode($raw, true);
		if (!is_array($i)) {
			return null;
		}
		return match ($i['type'] ?? null) {
			1 => self::isIcon($i['emoji'] ?? null) ? ['type' => 'emoji', 'emoji' => $i['emoji']] : null,
			3 => is_string($i['name'] ?? null) && preg_match('/^fa[srb]? fa-[a-z0-9-]{1,60}\z/', $i['name'])
				? ['type' => 'fa', 'name' => $i['name']] : null,
			2 => self::image($i['dataUrl'] ?? null),
			default => null,
		};
	}

	/** A data URL that is really a small raster image of the declared type, as a fresh data URL. */
	private static function image(mixed $url): ?array {
		if (!is_string($url) || !preg_match('#^data:(image/(?:png|jpeg|gif|webp));base64,([A-Za-z0-9+/]+={0,2})\z#', $url, $m)) {
			return null;
		}
		$bytes = base64_decode($m[2], true);
		if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_IMAGE) {
			return null;
		}
		$info = @getimagesizefromstring($bytes);
		if (!is_array($info) || ($info[2] ?? null) !== self::IMAGES[$m[1]] || $info[0] < 1 || $info[1] < 1 || $info[0] > 1024 || $info[1] > 1024) {
			return null;
		}
		return ['type' => 'image', 'src' => 'data:' . $m[1] . ';base64,' . base64_encode($bytes)];
	}

	/** The plugin's values in a user_data field (deleted entries left out). */
	private static function userData(string $raw): array {
		if ($raw === '' || strlen($raw) > 262144) { // larger: not decoded (memory per JSON value)
			return [];
		}
		$d = json_decode($raw, true, 64);
		$ours = is_array($d) ? ($d[self::PLUGIN] ?? null) : null;
		if (!is_array($ours)) {
			return [];
		}
		$out = [];
		foreach (['m', 'h', 'pin'] as $key) {
			$e = $ours[$key] ?? null;
			if (is_array($e) && empty($e['d']) && array_key_exists('v', $e)) {
				$out[$key] = $e['v'];
			}
		}
		return $out;
	}

	/** Contains an Extended_Pictographic or Regional_Indicator code point. */
	private static function pictographic(string $v): bool {
		$r = @preg_match('/\p{Extended_Pictographic}|\p{Regional_Indicator}/u', $v);
		if ($r !== false) {
			return $r === 1;
		}
		// PCRE2 before 10.40 knows no such property: the emoji blocks of Extended_Pictographic.
		foreach (mb_str_split($v) as $ch) {
			$c = mb_ord($ch);
			if (($c >= 0x1F000 && $c <= 0x1FAFF) || ($c >= 0x2600 && $c <= 0x27BF) || ($c >= 0x2190 && $c <= 0x21FF)
				|| ($c >= 0x2B00 && $c <= 0x2BFF) || ($c >= 0x2300 && $c <= 0x23FF) || ($c >= 0x1FC00 && $c <= 0x1FFFD)
				|| in_array($c, [0xA9, 0xAE, 0x203C, 0x2049, 0x2122, 0x2139, 0x24C2, 0x25AA, 0x25AB, 0x25B6, 0x25C0, 0x3030, 0x303D, 0x3297, 0x3299], true)
				|| ($c >= 0x25FB && $c <= 0x25FE) || ($c >= 0x2934 && $c <= 0x2935)) {
				return true;
			}
		}
		return false;
	}
}
