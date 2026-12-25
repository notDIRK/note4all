<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Search and tag filter of the online view (pure functions; the controller applies them to the index).
 * Query: words (each must be found in the title, the note's text or a tag name, case-insensitive), `#prefix`
 * terms (each must be the beginning of one of the note's tag names) and `link:` terms (each: the note links to a
 * note with that in its title, or with that id; matched by the controller). Tag filter: included tags (all of them or any
 * of them) and excluded tags (none of them), by tag id.
 */
class Search {
	private const MAX_TERMS = 10;
	private const MAX_IDS = 20;

	/**
	 * Words, `#prefix` terms and `link:` terms (B2, 0.5: `link:word`, `link:"several words"` or `link:<note id>`; the
	 * notes that link to such a note; the controller resolves them with Links::targets).
	 * @return array{words: list<string>, tags: list<string>, links: list<string>}
	 */
	public static function parse(string $q): array {
		$out = ['words' => [], 'tags' => [], 'links' => []];
		$n = 0;
		// a quoted link: term may hold spaces (an unclosed quote takes the rest); whitespace in it collapsed
		preg_match_all('/link:"([^"]*)"?|(\S+)/u', mb_strtolower(trim($q)), $mm, PREG_SET_ORDER);
		foreach ($mm as $m) {
			if ($n >= self::MAX_TERMS) {
				break;
			}
			if (isset($m[2]) && $m[2] !== '') {
				$term = $m[2];
			} else {
				$phrase = trim((string)preg_replace('/\s+/u', ' ', $m[1]));
				if ($phrase !== '') {
					$out['links'][] = $phrase;
					$n++;
				}
				continue;
			}
			if (str_starts_with($term, 'link:') && $term !== 'link:') {
				$out['links'][] = substr($term, 5);
				$n++;
				continue;
			}
			if ($term[0] === '#') {
				$term = mb_substr($term, 1);
				if ($term === '') {
					continue;
				}
				$out['tags'][] = $term;
			} else {
				$out['words'][] = $term;
			}
			$n++;
		}
		return $out;
	}

	/**
	 * Whether a note matches: every `#prefix` starts one of its tag titles, every word is in its title, text or a tag
	 * title. $inText: words already found in the text (Index::textHits), for callers that do not hold the text.
	 * @param list<string> $tagTitles
	 * @param array<string, true> $inText
	 */
	public static function matches(string $title, string $text, array $tagTitles, array $q, array $inText = []): bool {
		if ($q['words'] === [] && $q['tags'] === [] && ($q['links'] ?? []) === []) {
			return false;
		}
		$tags = array_map('mb_strtolower', $tagTitles);
		foreach ($q['tags'] as $prefix) {
			$hit = false;
			foreach ($tags as $t) {
				if (str_starts_with($t, $prefix)) {
					$hit = true;
					break;
				}
			}
			if (!$hit) {
				return false;
			}
		}
		$title = mb_strtolower($title);
		foreach ($q['words'] as $w) {
			if (isset($inText[$w]) || str_contains($title, $w) || str_contains($text, $w)) {
				continue;
			}
			$hit = false;
			foreach ($tags as $t) {
				if (str_contains($t, $w)) {
					$hit = true;
					break;
				}
			}
			if (!$hit) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Tags the query points at (for chips): name begins with a #prefix or contains a word.
	 * @param array<string, string> $tags id => title
	 * @return list<string>
	 */
	public static function matchingTags(array $tags, array $q): array {
		$out = [];
		foreach ($tags as $id => $title) {
			$t = mb_strtolower($title);
			foreach ($q['tags'] as $p) {
				if (str_starts_with($t, $p)) {
					$out[] = (string)$id;
					continue 2;
				}
			}
			foreach ($q['words'] as $w) {
				if (str_contains($t, $w)) {
					$out[] = (string)$id;
					continue 2;
				}
			}
		}
		return $out;
	}

	/**
	 * @param list<string> $noteTags
	 * @param list<string> $include
	 * @param list<string> $exclude
	 */
	public static function tagFilter(array $noteTags, array $include, array $exclude, string $mode): bool {
		if (array_intersect($exclude, $noteTags) !== []) {
			return false;
		}
		if ($include === []) {
			return true;
		}
		$have = count(array_intersect($include, $noteTags));
		return $mode === 'any' ? $have > 0 : $have === count(array_unique($include));
	}

	/**
	 * Tag ids from a comma-separated parameter: unique, at most 20. Invalid entries are skipped, or with $strict
	 * make the whole list invalid (null).
	 * @return list<string>|null
	 */
	public static function ids(string $s, bool $strict = false): ?array {
		$out = [];
		foreach (explode(',', $s) as $id) {
			if ($id === '') {
				continue;
			}
			if (!preg_match(SyncItem::ID, $id)) {
				if ($strict) {
					return null;
				}
				continue;
			}
			if (!in_array($id, $out, true) && count($out) < self::MAX_IDS) {
				$out[] = $id;
			}
		}
		return $out;
	}
}
