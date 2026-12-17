<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Turns any HTML into a small, canonical, well-formed HTML before an HTML parser sees it (Sanitizer::clean).
 *
 * Why: the HTML5 parser does work the input does not show (it rebuilds unclosed formatting elements in every
 * following block, runs the adoption agency, moves misplaced table content), and a scanner that tries to predict it
 * from the raw text can be fooled (end tags in comments, quotes, stray `</p>`). Here a linear tokenizer reads the
 * input once and this class writes the output itself, so the parser only gets markup whose cost is bounded by what
 * was written:
 * - only the Sanitizer's allowlisted elements; unknown elements are unwrapped (their content stays); elements the
 *   Sanitizer drops are dropped with their content; script, style, textarea, title, xmp, iframe, noembed, noframes
 *   and noscript with their raw text, plaintext with the rest of the input; comments, doctype and processing
 *   instructions are dropped;
 * - only the attributes the Sanitizer reads, the first of each name, every value escaped and quoted;
 * - text decoded once and escaped;
 * - every element closed explicitly, strictly nested: an end tag closes the matching open element and what was
 *   opened inside it (formatting elements are closed, not rebuilt); an end tag without an open element is dropped;
 *   a start tag that would make the parser close something itself (a block in a paragraph, a list item in a list
 *   item, a link in a link, a heading in a heading, a table part) gets those end tags written first;
 * - tables: rows, sections and cells are written complete (tbody and tr added where the parser would add them);
 *   anything else directly in a table, row or section (text, other elements) is dropped, so nothing is moved out;
 * - at most MAX_DEPTH open elements (deeper start tags are not written, their content is) and MAX_ELEMENTS
 *   elements (else null: the caller shows plain text).
 * Broken HTML may thus look different than in a browser; the result is never more than what is written here.
 */
final class HtmlNormalizer {
	public const MAX_DEPTH = 100;
	public const MAX_ELEMENTS = 120000;

	/** Attributes the Sanitizer reads (the others would be dropped there anyway). */
	private const ATTRS = ['title', 'lang', 'dir', 'href', 'src', 'alt', 'width', 'height', 'type', 'checked',
		'colspan', 'rowspan', 'start', 'open'];
	/** Raw text and RCDATA elements: their content up to their end tag is not markup. */
	private const RAW = ['script', 'style', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'textarea', 'title'];
	/** Elements without content. */
	private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track',
		'wbr', 'param', 'keygen', 'frame', 'basefont', 'bgsound', 'image'];
	/** Start tags before which an open paragraph is closed (HTML: "close a p element" in button scope). */
	private const CLOSES_P = ['article', 'aside', 'blockquote', 'center', 'details', 'div', 'dl', 'figcaption', 'figure',
		'footer', 'header', 'main', 'ol', 'p', 'section', 'summary', 'ul', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'li',
		'dd', 'dt', 'table', 'hr'];
	private const HEADINGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
	/** Elements that end the search for an open p, li, dd/dt or for the element of an end tag (scope boundaries). */
	private const BOUNDARY = ['table', 'td', 'th', 'caption'];
	/** Kept elements that are not a boundary for li/dd/dt but are "special" in HTML (stop the search for li, dd, dt). */
	private const SPECIAL = ['article', 'aside', 'blockquote', 'center', 'details', 'dl', 'figcaption', 'figure',
		'footer', 'header', 'main', 'ol', 'section', 'summary', 'ul', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'li',
		'dd', 'dt', 'table', 'tbody', 'thead', 'tfoot', 'tr', 'td', 'th', 'caption', 'colgroup'];
	private const TABLE_CONTEXT = ['table', 'thead', 'tbody', 'tfoot', 'tr'];
	private const SECTIONS = ['thead', 'tbody', 'tfoot'];

	private string $out = '';
	/** @var list<string> open elements, innermost last */
	private array $stack = [];
	/** @var array<string, list<int>> stack indexes of the open elements by name */
	private array $at = [];
	/** @var list<int> stack indexes of open table boundaries (BOUNDARY) */
	private array $boundaries = [];
	/** @var list<int> stack indexes of open special elements (SPECIAL) */
	private array $specials = [];
	private int $elements = 0;
	private bool $over = false;
	/** @var array<string, true> */
	private array $keep;
	/** @var array<string, true> */
	private array $drop;

	/** @param list<string> $keep allowlisted elements, @param list<string> $drop elements dropped with their content */
	private function __construct(array $keep, array $drop) {
		$this->keep = array_fill_keys($keep, true);
		$this->drop = array_fill_keys($drop, true);
	}

	/**
	 * The canonical HTML, or null if it would exceed MAX_DEPTH or MAX_ELEMENTS.
	 * @param list<string> $keep @param list<string> $drop
	 */
	public static function normalize(string $html, array $keep, array $drop): ?string {
		$n = new self($keep, $drop);
		$n->run(mb_scrub(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $html), 'UTF-8'));
		return $n->over ? null : $n->out;
	}

	private function run(string $h): void {
		$len = strlen($h);
		$i = 0;
		$skip = null;   // name of a dropped element whose content is being skipped
		$skipDepth = 0;
		while ($i < $len && !$this->over) {
			$p = strpos($h, '<', $i);
			if ($p === false) {
				$p = $len;
			}
			if ($p > $i) {
				if ($skip === null) {
					$this->text(substr($h, $i, $p - $i));
				}
				$i = $p;
				continue;
			}
			// $h[$i] === '<'
			$c = $h[$i + 1] ?? '';
			if ($c === '!') {
				if (substr_compare($h, '<!--', $i, 4) === 0) {
					if (substr_compare($h, '<!-->', $i, 5) === 0) {
						$i += 5;
					} elseif (substr_compare($h, '<!--->', $i, 6) === 0) {
						$i += 6;
					} else {
						$e = strpos($h, '-->', $i + 4);
						$i = $e === false ? $len : $e + 3;
					}
				} else { // doctype, CDATA, bogus comment
					$e = strpos($h, '>', $i + 2);
					$i = $e === false ? $len : $e + 1;
				}
				continue;
			}
			if ($c === '?') {
				$e = strpos($h, '>', $i + 2);
				$i = $e === false ? $len : $e + 1;
				continue;
			}
			$close = $c === '/';
			$nameAt = $i + ($close ? 2 : 1);
			if (!ctype_alpha($h[$nameAt] ?? '')) {
				if ($close) { // `</>` is dropped, `</ …>` is a bogus comment
					$e = strpos($h, '>', $i + 2);
					$i = $e === false ? $len : $e + 1;
				} else {
					if ($skip === null) {
						$this->text('<');
					}
					$i++;
				}
				continue;
			}
			$tag = self::tag($h, $nameAt, $len);
			if ($tag === null) {
				break; // end of input inside a tag: the tag is dropped
			}
			[$name, $attrs, $i] = $tag;
			if ($skip !== null) {
				if ($name === $skip) {
					$skipDepth += $close ? -1 : 1;
					if ($skipDepth === 0) {
						$skip = null;
					}
				}
				if (!$close && in_array($name, self::RAW, true)) {
					$i = self::rawEnd($h, $i, $len, $name);
				} elseif (!$close && $name === 'plaintext') {
					$i = $len;
				}
				continue;
			}
			if ($close) {
				$this->end($name);
				continue;
			}
			if (in_array($name, self::RAW, true)) {
				$i = self::rawEnd($h, $i, $len, $name);
				continue;
			}
			if ($name === 'plaintext') {
				break;
			}
			if (isset($this->drop[$name])) {
				// Dropped with the content up to its end tag; not head, option, optgroup, whose end tag is often left
				// out (the parser ends them itself): only the tag is dropped (head's title, style, script are raw text).
				if (!in_array($name, self::VOID, true) && !in_array($name, ['head', 'option', 'optgroup'], true)) {
					$skip = $name;
					$skipDepth = 1;
				}
				continue;
			}
			if (isset($this->keep[$name])) {
				$this->start($name, $attrs);
			}
			// else: unknown element, unwrapped (its content follows as usual)
		}
		while ($this->stack !== [] && !$this->over) {
			$this->pop();
		}
	}

	/**
	 * A tag from its name at $at: [lower-case name, kept attributes, index after `>`], or null if the input ends
	 * inside it. Attributes as HTML tokenizes them: name up to space, `/`, `>` or `=`; value quoted or up to space
	 * or `>`.
	 * @return array{0: string, 1: array<string, string>, 2: int}|null
	 */
	private static function tag(string $h, int $at, int $len): ?array {
		$n = strcspn($h, "\t\n\f />", $at);
		$name = strtolower(substr($h, $at, $n));
		$i = $at + $n;
		$attrs = [];
		while (true) {
			$i += strspn($h, "\t\n\f /", $i);
			if ($i >= $len) {
				return null;
			}
			if ($h[$i] === '>') {
				return [$name, $attrs, $i + 1];
			}
			$n = 1 + strcspn($h, "\t\n\f />=", $i + 1); // the first character may be '='
			$an = strtolower(substr($h, $i, $n));
			$i += $n;
			$i += strspn($h, "\t\n\f ", $i);
			$value = '';
			if (($h[$i] ?? '') === '=') {
				$i++;
				$i += strspn($h, "\t\n\f ", $i);
				$q = $h[$i] ?? '';
				if ($q === '"' || $q === "'") {
					$e = strpos($h, $q, $i + 1);
					if ($e === false) {
						return null;
					}
					$value = substr($h, $i + 1, $e - $i - 1);
					$i = $e + 1;
				} else {
					$n = strcspn($h, "\t\n\f >", $i);
					$value = substr($h, $i, $n);
					$i += $n;
				}
			}
			if (!isset($attrs[$an]) && in_array($an, self::ATTRS, true)) {
				$attrs[$an] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			}
		}
	}

	/** Index after the end tag of a raw text element (or the end of the input). */
	private static function rawEnd(string $h, int $i, int $len, string $name): int {
		$l = strlen($name);
		while (($p = stripos($h, '</' . $name, $i)) !== false) {
			$after = $h[$p + 2 + $l] ?? '>';
			if (str_contains("\t\n\f />", $after)) {
				$e = strpos($h, '>', $p + 2 + $l);
				return $e === false ? $len : $e + 1;
			}
			$i = $p + 2;
		}
		return $len;
	}

	private function text(string $t): void {
		$cur = end($this->stack);
		if ($cur !== false && (in_array($cur, self::TABLE_CONTEXT, true) || $cur === 'colgroup')) {
			return; // text directly in a table, section or row: dropped (the parser would move it out)
		}
		$this->out .= htmlspecialchars(html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
	}

	/** @param array<string, string> $attrs */
	private function start(string $name, array $attrs): void {
		$cur = end($this->stack);
		if ($cur === 'colgroup') {
			if ($name === 'col') {
				$this->emit('col', $attrs, true);
				return;
			}
			$this->pop();
			$cur = end($this->stack);
		}
		if ($cur !== false && in_array($cur, self::TABLE_CONTEXT, true)) {
			$this->tableStart($name, $attrs, $cur);
			return;
		}
		if (in_array($name, ['tr', 'td', 'th', 'thead', 'tbody', 'tfoot', 'caption', 'colgroup', 'col'], true)) {
			// In a cell or caption: the parser ends it first, then the part belongs to the table. Elsewhere: ignored.
			$b = self::top($this->boundaries);
			if ($b >= 0 && $this->stack[$b] !== 'table') {
				$this->popTo($b);
				$this->start($name, $attrs);
			}
			return;
		}
		if (in_array($name, self::CLOSES_P, true)) {
			$this->closeInScope(['p'], self::BOUNDARY);
		}
		if (in_array($name, self::HEADINGS, true) && in_array(end($this->stack), self::HEADINGS, true)) {
			$this->pop();
		}
		if ($name === 'li') {
			$this->closeListItem(['li']);
		} elseif ($name === 'dd' || $name === 'dt') {
			$this->closeListItem(['dd', 'dt']);
		} elseif ($name === 'a') {
			$this->closeInScope(['a'], self::BOUNDARY); // no link in a link
		}
		$this->emit($name, $attrs, in_array($name, self::VOID, true));
	}

	/** A start tag while a table, section or row is the current element. */
	private function tableStart(string $name, array $attrs, string $cur): void {
		switch ($name) {
			case 'caption':
			case 'colgroup':
				if ($cur === 'table') {
					$this->emit($name, $attrs, false);
				}
				return;
			case 'thead':
			case 'tbody':
			case 'tfoot':
				$this->closeTo('table');
				$this->emit($name, $attrs, false);
				return;
			case 'tr':
				if ($cur === 'tr') {
					$this->pop();
				} elseif ($cur === 'table') {
					$this->emit('tbody', [], false);
				}
				$this->emit('tr', $attrs, false);
				return;
			case 'td':
			case 'th':
				if ($cur === 'table') {
					$this->emit('tbody', [], false);
					$this->emit('tr', [], false);
				} elseif (in_array($cur, self::SECTIONS, true)) {
					$this->emit('tr', [], false);
				}
				$this->emit($name, $attrs, false);
				return;
			case 'table': // a table directly in a table: the parser ends the open one first
				$this->closeTo('table');
				$this->pop();
				$this->start('table', $attrs);
				return;
			default:
				return; // anything else directly in a table: dropped (the parser would move it before the table)
		}
	}

	private function end(string $name): void {
		if (!isset($this->keep[$name])) {
			return;
		}
		// The matching open element, if no table boundary is open inside it (a table part: no table inside it).
		$k = $this->last($name);
		if ($k < 0) {
			return;
		}
		$tablePart = in_array($name, ['table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'caption', 'colgroup'], true);
		$limit = $tablePart ? ($name === 'table' ? -1 : $this->last('table')) : self::top($this->boundaries);
		if ($k >= $limit) {
			$this->popTo($k);
		}
	}

	/** Closes the innermost open element of $names, unless a table boundary is open inside it. */
	private function closeInScope(array $names, array $boundary): void {
		$k = max(array_map(fn ($n) => $this->last($n), $names));
		if ($k >= 0 && $k >= self::top($this->boundaries)) {
			$this->popTo($k);
		}
	}

	/** HTML's rule for li (dd, dt): close an open one unless a special element other than div and p is inside it. */
	private function closeListItem(array $names): void {
		$k = max(array_map(fn ($n) => $this->last($n), $names));
		if ($k >= 0 && $k === self::top($this->specials)) {
			$this->popTo($k);
		}
	}

	/** Stack index of the innermost open $name, -1 if none. */
	private function last(string $name): int {
		return self::top($this->at[$name] ?? []);
	}

	private static function top(array $list): int {
		return $list === [] ? -1 : $list[count($list) - 1];
	}

	/** Closes the element at stack index $k and everything inside it. */
	private function popTo(int $k): void {
		while (count($this->stack) > $k) {
			$this->pop();
		}
	}

	/** Closes open elements up to (not including) the innermost table. */
	private function closeTo(string $name): void {
		while ($this->stack !== [] && end($this->stack) !== $name) {
			$this->pop();
		}
	}

	/**
	 * Writes a start tag. Deeper than MAX_DEPTH: not written (the content goes into the element at the limit); more
	 * than MAX_ELEMENTS: the whole input is over (null).
	 * @param array<string, string> $attrs
	 */
	private function emit(string $name, array $attrs, bool $void): void {
		if (!$void && count($this->stack) >= self::MAX_DEPTH) {
			return;
		}
		if (++$this->elements > self::MAX_ELEMENTS) {
			$this->over = true;
			return;
		}
		$s = '<' . $name;
		foreach ($attrs as $k => $v) {
			$s .= ' ' . $k . '="' . htmlspecialchars($v, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}
		$this->out .= $s . '>';
		if (!$void) {
			$k = count($this->stack);
			$this->stack[] = $name;
			$this->at[$name][] = $k;
			if (in_array($name, self::BOUNDARY, true)) {
				$this->boundaries[] = $k;
			}
			if (in_array($name, self::SPECIAL, true)) {
				$this->specials[] = $k;
			}
		}
	}

	private function pop(): void {
		$name = array_pop($this->stack);
		$k = count($this->stack);
		array_pop($this->at[$name]);
		if (self::top($this->boundaries) === $k) {
			array_pop($this->boundaries);
		}
		if (self::top($this->specials) === $k) {
			array_pop($this->specials);
		}
		$this->out .= '</' . $name . '>';
	}
}
