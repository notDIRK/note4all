<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Links between notes (backlinks, 0.5 B2, D-c88): from the index's link list of each note (row 'l', the `:/<id>` in its
 * body; Index reads all of a large note for it). Pure functions of the index rows; no file access.
 * - A note links to another note if its list holds the id of a note that is not in the trash. Attachments are no
 *   links here. A note does not link to itself.
 * - Only notes that $visible lets through count, as sources and as targets (the online view: not in the trash, no
 *   conflict, not hidden; a shared link: only notes inside the share, so no title of a note outside it leaks).
 */
final class Links {
	/**
	 * Notes that link to $target, among the visible ones (in index order).
	 * @param array<string, array> $items index rows by id
	 * @param \Closure(string): bool $visible
	 * @return list<string>
	 */
	public static function backlinks(array $items, string $target, \Closure $visible): array {
		if (!self::isNote($items, $target) || !$visible($target)) {
			return [];
		}
		$out = [];
		foreach ($items as $id => $r) {
			$id = (string)$id;
			if ($id !== $target && self::isNote($items, $id) && in_array($target, $r['l'] ?? [], true) && $visible($id)) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * The visible notes that take part in a link between two visible notes (as source or as target); every other
	 * visible note is "without links".
	 * @param array<string, array> $items
	 * @param \Closure(string): bool $visible
	 * @return array<string, true>
	 */
	public static function linked(array $items, \Closure $visible): array {
		$out = [];
		foreach ($items as $id => $r) {
			$id = (string)$id;
			if (!self::isNote($items, $id) || empty($r['l']) || !$visible($id)) {
				continue;
			}
			foreach ($r['l'] as $to) {
				$to = (string)$to;
				if ($to !== $id && self::isNote($items, $to) && $visible($to)) {
					$out[$id] = true;
					$out[$to] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * The notes a `link:` term points at: a note id, or (lower case) a part of a title; only visible notes.
	 * @param array<string, array> $items
	 * @param \Closure(string): bool $visible
	 * @return array<string, true>
	 */
	public static function targets(array $items, string $term, \Closure $visible): array {
		$out = [];
		if (preg_match(SyncItem::ID, $term)) {
			if (self::isNote($items, $term) && $visible($term)) {
				$out[$term] = true;
			}
			return $out;
		}
		if ($term === '') {
			return $out;
		}
		foreach ($items as $id => $r) {
			$id = (string)$id;
			if (($r['t'] ?? 0) === SyncItem::NOTE && !(($r['f'] ?? 0) & 4) && str_contains(mb_strtolower((string)($r['n'] ?? '')), $term) && $visible($id)) {
				$out[$id] = true;
			}
		}
		return $out;
	}

	/** Whether the note's link list holds one of the targets. */
	public static function linksTo(array $row, array $targets): bool {
		foreach ($row['l'] ?? [] as $to) {
			if (isset($targets[(string)$to])) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The block "Linked from (n)" below a note (server-rendered, the note document runs no script): every value escaped.
	 * @param list<array{href: string, title: string, path: string}> $entries
	 * @param string $target link target attribute ('_top': out of the note's frame in the online view; '' none)
	 */
	public static function section(array $entries, string $heading, string $hint, string $target, int $max = 100): string {
		if ($entries === []) {
			return '';
		}
		$e = [Sanitizer::class, 'e'];
		$li = '';
		foreach (array_slice($entries, 0, $max) as $x) {
			$li .= '<li><a href="' . $e($x['href']) . '"' . ($target !== '' ? ' target="' . $e($target) . '"' : '') . '>' . $e($x['title']) . '</a>'
				. ($x['path'] !== '' ? ' <span class="m">' . $e($x['path']) . '</span>' : '') . '</li>';
		}
		$more = count($entries) > $max ? '<li class="m">… +' . (count($entries) - $max) . '</li>' : '';
		return '<section class="n4a-bl" id="n4a-backlinks"><h3>' . $e($heading) . '</h3><ul>' . $li . $more . '</ul>'
			. ($hint !== '' ? '<p class="m">' . $e($hint) . '</p>' : '') . '</section>';
	}

	/**
	 * "Notebook › Sub-notebook" of a note (at most 3 levels, the nearest last), only through notebooks $known allows.
	 * @param \Closure(string): bool $known
	 */
	public static function path(array $items, string $noteId, \Closure $known, string $encrypted): string {
		$parts = [];
		$p = (string)($items[$noteId]['p'] ?? '');
		for ($d = 0; $p !== '' && $d < 3 && ($items[$p]['t'] ?? 0) === SyncItem::FOLDER && $known($p); $d++) {
			array_unshift($parts, (($items[$p]['f'] ?? 0) & 4) ? $encrypted : (string)$items[$p]['n']);
			$p = (string)($items[$p]['p'] ?? '');
		}
		return implode(' › ', $parts);
	}

	private static function isNote(array $items, string $id): bool {
		$r = $items[$id] ?? null;
		return is_array($r) && ($r['t'] ?? 0) === SyncItem::NOTE && !(($r['f'] ?? 0) & 1);
	}
}
