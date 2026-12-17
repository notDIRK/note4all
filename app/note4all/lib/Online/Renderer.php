<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Note body to safe HTML, on the server: Markdown (markup_language 1) with Parsedown (raw HTML allowed, as in Joplin),
 * HTML notes (markup_language 2) as they are; in both cases the result goes through the Sanitizer.
 * Joplin renders a single newline as a line break by default (soft breaks off), so breaks are enabled.
 * Task list items (`- [ ]`, `- [x]`) become disabled checkboxes. Not rendered (shown as text/code): math (KaTeX),
 * Mermaid, Joplin plugin syntax.
 *
 * Limits against memory and time (a note is any text; measured with PHP 8.5, Parsedown 1.7.4, tests/online/unit.php):
 * Parsedown nests one level per block marker at the start of a line (`>>>>…`, `- - - …`: 50 KB of `>` needed over
 * 512 MB) and is quadratic in several constructs (1 MB table: 79 s, 380 MB); the HTML parser is quadratic in deep
 * nesting (200 KB of `<div>`: 7 s). So: a run of more than MAX_MARKERS block markers is cut to MAX_MARKERS; Markdown
 * over MAX_MARKDOWN bytes, HTML over MAX_HTML bytes and HTML (also raw HTML in Markdown) nested deeper than MAX_DEPTH
 * is shown as plain text (escaped, in <pre>; cheap, also for MB of text), and $plain says so (the caller shows a
 * notice).
 */
class Renderer {
	public const MAX_MARKDOWN = 262144;
	public const MAX_HTML = 2097152;
	public const MAX_PLAIN = 8388608; // = what the note view reads at most
	private const MAX_MARKERS = 20;
	/** Budget of Parsedown (SafeParsedown): over it, plain text. */
	private const BRAKE_SECONDS = 2.0;
	private const BRAKE_BYTES = 100 * 1024 * 1024;
	/** Formatting elements: an end tag of another element above them does not end them (the HTML parser reopens them). */
	private const FORMATTING = ['a', 'b', 'big', 'code', 'em', 'font', 'i', 'nobr', 's', 'small', 'strike', 'strong', 'tt', 'u'];
	private const MAX_DEPTH = 300;
	private const MAX_ELEMENTS = 120000;
	/** Elements whose end tag may be left out or that have none: not counted for the nesting depth. */
	private const UNCOUNTED = ['p', 'li', 'dt', 'dd', 'tr', 'td', 'th', 'option', 'optgroup', 'thead', 'tbody', 'tfoot',
		'colgroup', 'rt', 'rp', 'rb', 'rtc', 'html', 'head', 'body', 'area', 'base', 'br', 'col', 'embed', 'hr', 'img',
		'input', 'link', 'meta', 'source', 'track', 'wbr', 'param', 'keygen', 'basefont', 'bgsound', 'frame', 'image'];

	/** The last body() was shown as plain text (too large or too deeply nested to format). */
	public bool $plain = false;

	public function __construct(
		private Sanitizer $sanitizer,
	) {
	}

	public function body(string $source, int $markup): string {
		$this->plain = false;
		if (strlen($source) > ($markup === 2 ? self::MAX_HTML : self::MAX_MARKDOWN) || self::tooComplex($source)) {
			return $this->plainText($source);
		}
		if ($markup === 2) {
			return $this->sanitizer->clean($source);
		}
		$capped = self::capMarkers($source);
		if ($capped === null) {
			return $this->plainText($source);
		}
		$pd = new SafeParsedown(self::BRAKE_SECONDS, self::BRAKE_BYTES);
		$pd->setBreaksEnabled(true);
		$pd->setMarkupEscaped(false);
		$pd->setUrlsLinked(true);
		try {
			$html = (string)$pd->text($capped);
		} catch (\OverflowException $e) {
			unset($pd);
			return $this->plainText($source);
		}
		unset($pd);
		if (self::tooComplex($html)) { // nesting Parsedown built (emphasis in emphasis, …)
			return $this->plainText($source);
		}
		$html = preg_replace_callback('#<li>(\s*<p>)?\[([ xX])\]\s#', fn ($m) => '<li>' . ($m[1] ?? '')
			. '<input type="checkbox"' . ($m[2] === ' ' ? '' : ' checked') . '> ', $html) ?? $html;
		return $this->sanitizer->clean($html);
	}

	/** The text escaped, at most MAX_PLAIN bytes (cut at a character boundary). */
	private function plainText(string $source): string {
		$this->plain = true;
		if (strlen($source) > self::MAX_PLAIN) {
			$source = mb_strcut($source, 0, self::MAX_PLAIN, 'UTF-8');
		}
		return '<pre>' . Sanitizer::e(mb_scrub($source, 'UTF-8')) . '</pre>';
	}

	/**
	 * A run of block markers at the start of a line (`>`, `-`, `*`, `+`, `1.`, `1)`) longer than MAX_MARKERS is cut to
	 * MAX_MARKERS; the rest of the line stays. Null if the expression fails (the caller shows plain text).
	 */
	private static function capMarkers(string $source): ?string {
		return preg_replace_callback('/^([ \t]*)((?:(?:>[ \t]*|(?:[-*+]|\d{1,9}[.)])[ \t]+)){' . (self::MAX_MARKERS + 1) . ',}+)/m',
			function (array $m): string {
				preg_match_all('/>[ \t]*|(?:[-*+]|\d{1,9}[.)])[ \t]+/', $m[2], $t);
				return $m[1] . implode('', array_slice($t[0], 0, self::MAX_MARKERS));
			}, $source);
	}

	/**
	 * Whether HTML in the text has more than MAX_ELEMENTS elements or may nest more than MAX_DEPTH (one pass, no
	 * parser): a stack of the open
	 * elements' names; an end tag closes only a matching open element (and what was opened after it, except formatting
	 * elements, which the HTML parser reopens); end tags without an open element are ignored. Elements that need no
	 * end tag are not counted. Errs on the side of "too deep" (the note is then plain text).
	 */
	private static function tooComplex(string $source): bool {
		if (substr_count($source, '<') <= self::MAX_DEPTH) {
			return false;
		}
		static $uncounted = null, $formatting = null;
		$uncounted ??= array_flip(self::UNCOUNTED);
		$formatting ??= array_flip(self::FORMATTING);
		$stack = [];
		$open = []; // name => how often on the stack
		$offset = 0;
		$elements = 0;
		while (preg_match('#<(/?)([a-zA-Z][a-zA-Z0-9-]*)#', $source, $m, PREG_OFFSET_CAPTURE, $offset)) {
			$offset = $m[0][1] + strlen($m[0][0]);
			$name = strtolower($m[2][0]);
			if ($m[1][0] === '' && ++$elements > self::MAX_ELEMENTS) {
				return true; // the parsed tree would need too much memory (2 MB of `<p>x`: 355 MB)
			}
			if (isset($uncounted[$name])) {
				continue;
			}
			if ($m[1][0] === '') {
				$stack[] = $name;
				$open[$name] = ($open[$name] ?? 0) + 1;
				if (count($stack) > self::MAX_DEPTH) {
					return true;
				}
				continue;
			}
			if (($open[$name] ?? 0) === 0) {
				continue; // stray end tag
			}
			$kept = [];
			while (($top = array_pop($stack)) !== $name) {
				if (isset($formatting[$top])) {
					$kept[] = $top; // reopened by the HTML parser
				} else {
					$open[$top]--;
				}
			}
			$open[$name]--;
			foreach (array_reverse($kept) as $k) {
				$stack[] = $k;
			}
		}
		return false;
	}
}
