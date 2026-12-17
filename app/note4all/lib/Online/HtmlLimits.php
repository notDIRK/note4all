<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Cheap linear pre-scan of HTML before it is given to an HTML parser (Sanitizer::clean). The parsers are fast on
 * ordinary notes but not on hostile ones: deep nesting, the reconstruction of active formatting elements (each
 * unclosed `<b>` is rebuilt in every following block: 20 KB took 161 MB), many attributes on one element (lexbor
 * checks each new attribute against the others: 100 000 attributes took 34 s). Over any limit the caller shows the
 * text as plain text. The limits are far above what Joplin and normal HTML notes produce, and err on the side of
 * "too complex": the scan does not tokenize exactly as a browser does (e.g. `>` inside a quoted value ends a tag here).
 */
final class HtmlLimits {
	public const MAX_LENGTH = 4194304;
	/** Elements, counting formatting elements again each time the parser rebuilds them after a block ends. */
	public const MAX_TAGS = 120000;
	public const MAX_ATTRS = 64;
	public const MAX_ATTRS_TOTAL = 200000;
	public const MAX_DEPTH = 300;
	public const MAX_FORMATTING = 20;
	/** HTML's formatting elements: kept in the list of active formatting elements and rebuilt after a block ends. */
	public const FORMATTING = ['a', 'b', 'big', 'code', 'em', 'font', 'i', 'nobr', 's', 'small', 'strike', 'strong', 'tt', 'u'];
	/** Elements whose end tag may be left out or that have none: not counted for the nesting depth. */
	private const UNCOUNTED = ['p', 'li', 'dt', 'dd', 'tr', 'td', 'th', 'option', 'optgroup', 'thead', 'tbody', 'tfoot',
		'colgroup', 'rt', 'rp', 'rb', 'rtc', 'html', 'head', 'body', 'area', 'base', 'br', 'col', 'embed', 'hr', 'img',
		'input', 'link', 'meta', 'source', 'track', 'wbr', 'param', 'keygen', 'basefont', 'bgsound', 'frame', 'image'];

	/** Null if the HTML is within all limits, else the name of the first limit it exceeds. */
	public static function exceeded(string $html): ?string {
		if (strlen($html) > self::MAX_LENGTH) {
			return 'length';
		}
		if (!str_contains($html, '<')) {
			return null;
		}
		static $uncounted = null, $formatting = null;
		$uncounted ??= array_flip(self::UNCOUNTED);
		$formatting ??= array_flip(self::FORMATTING);
		$stack = [];   // open counted elements, innermost last
		$open = [];    // name => how often on the stack
		$pending = []; // formatting elements closed implicitly by a block end: the parser rebuilds them on the next content
		$fmt = 0;      // active formatting elements: on the stack or pending
		$tags = 0;     // elements, rebuilt ones counted again
		$attrsTotal = 0;
		$offset = 0;
		// A tag: name, then its attribute text up to `>` (quoted values may hold `>`); possessive, so linear.
		$re = '#<(/?)([a-zA-Z][a-zA-Z0-9-]*+)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\'|["\'])*+)>?#';
		while (preg_match($re, $html, $m, PREG_OFFSET_CAPTURE, $offset)) {
			$start = $m[0][1];
			$text = $start - $offset > strspn($html, " \t\n\r\f", $offset, $start - $offset); // text before the tag
			$offset = $start + strlen($m[0][0]);
			$close = $m[1][0] === '/';
			$name = strtolower($m[2][0]);
			if ($text && $pending !== [] && !self::rebuild($stack, $open, $pending, $tags)) {
				return 'tags';
			}
			if (!$close) {
				if (++$tags > self::MAX_TAGS) {
					return 'tags'; // the parsed tree needs memory per element (2 MB of `<p>x`: 355 MB)
				}
				$attrText = $m[3][0];
				if ($attrText !== '') {
					$n = (int)preg_match_all('#[^\s/>"\'=]++(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>]++))?#', $attrText);
					$attrsTotal += $n;
					if ($n > self::MAX_ATTRS || $attrsTotal > self::MAX_ATTRS_TOTAL) {
						return 'attributes';
					}
				}
				if (!isset($uncounted[$name])) {
					$stack[] = $name;
					$open[$name] = ($open[$name] ?? 0) + 1;
					if (isset($formatting[$name]) && ++$fmt > self::MAX_FORMATTING) {
						return 'formatting';
					}
				}
				// Conservative: any start tag rebuilds the pending ones, inside the new element (so its end tag makes
				// them pending again and the next block counts them again).
				if ($pending !== [] && !self::rebuild($stack, $open, $pending, $tags)) {
					return 'tags';
				}
				if (count($stack) > self::MAX_DEPTH) {
					return 'depth';
				}
				continue;
			}
			if (isset($uncounted[$name])) {
				continue;
			}
			if (($open[$name] ?? 0) > 0) {
				// Closes the matching element and what was opened after it; formatting elements among those stay
				// active (pending). At most MAX_FORMATTING of them, so this is bounded.
				while (($top = array_pop($stack)) !== $name) {
					$open[$top]--;
					if (isset($formatting[$top])) {
						$pending[] = $top;
					}
				}
				$open[$name]--;
				if (isset($formatting[$name])) {
					$fmt--;
				}
			} elseif (isset($formatting[$name]) && ($k = array_search($name, $pending, true)) !== false) {
				array_splice($pending, $k, 1); // a pending formatting element ended by its own end tag
				$fmt--;
			}
			// else: a stray end tag changes nothing
		}
		return null;
	}

	/** Puts the pending formatting elements back on the stack, counted as new elements; false if over MAX_TAGS. */
	private static function rebuild(array &$stack, array &$open, array &$pending, int &$tags): bool {
		foreach ($pending as $f) {
			$stack[] = $f;
			$open[$f] = ($open[$f] ?? 0) + 1;
		}
		$tags += count($pending);
		$pending = [];
		return $tags <= self::MAX_TAGS;
	}
}
