<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Search and tag filter of the online view (pure functions; the controller applies them to the index).
 * Query: words (each must be found in the title, the note's text or a tag name, case-insensitive) and `#prefix`
 * terms (each must be the beginning of one of the note's tag names). Tag filter: included tags (all of them or any
 * of them) and excluded tags (none of them), by tag id.
 */
class Search {
	private const MAX_TERMS = 10;
	private const MAX_IDS = 20;

	/** @return array{words: list<string>, tags: list<string>} */
	public static function parse(string $q): array {
		$out = ['words' => [], 'tags' => []];
		$n = 0;
		foreach (preg_split('/\s+/u', mb_strtolower(trim($q)), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $term) {
			if ($n >= self::MAX_TERMS) {
				break;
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
		if ($q['words'] === [] && $q['tags'] === []) {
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
