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
 * over MAX_MARKDOWN bytes and HTML over MAX_HTML bytes are shown as plain text (escaped, in <pre>; cheap, also for MB
 * of text), and $plain says so (the caller shows a notice). Parsedown runs with a time and memory budget
 * (SafeParsedown). The HTML parser only gets HtmlNormalizer's output (Sanitizer::clean: HTML notes, raw HTML in
 * Markdown, Parsedown's output); over its limits, plain text too.
 */
class Renderer {
	public const MAX_MARKDOWN = 262144;
	/**
	 * U+FFFC OBJECT REPLACEMENT CHARACTER: imports (e.g. from rich text) left it where line breaks were; browsers show
	 * it as a box "OBJ". Shown as a line break; the note file is not changed (D-c66).
	 */
	public const OBJ = "\u{FFFC}";
	public const MAX_HTML = 2097152;
	public const MAX_PLAIN = 8388608; // = what the note view reads at most
	/** Asked for explicitly ("Show formatted", D-bc4): notes up to this size are formatted, same brake and limits. */
	public const MAX_FORMATTED = 4194304;
	private const MAX_MARKERS = 20;
	/** Budget of Parsedown (SafeParsedown): over it, plain text. */
	private const BRAKE_SECONDS = 2.0;
	private const BRAKE_BYTES = 100 * 1024 * 1024;

	/** The last body() was shown as plain text (too large or too deeply nested to format). */
	public bool $plain = false;
	/** Why: 'large' (over the size limit only: "Show formatted" may help) or 'complex' (brake or a limit). */
	public string $why = '';

	public function __construct(
		private Sanitizer $sanitizer,
	) {
	}

	/** @param bool $formatted asked for explicitly: the size limit is MAX_FORMATTED (the brake and limits stay) */
	public function body(string $source, int $markup, bool $formatted = false): string {
		$this->plain = false;
		$this->why = '';
		$limit = $formatted ? self::MAX_FORMATTED : ($markup === 2 ? self::MAX_HTML : self::MAX_MARKDOWN);
		if (strlen($source) > $limit) {
			$this->why = 'large';
			return $this->plainText($source);
		}
		if ($markup === 2) {
			return self::objBreaks($this->clean($source, $source));
		}
		$capped = self::capMarkers(str_replace(self::OBJ, "\n", $source));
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
		$html = preg_replace_callback('#<li>(\s*<p>)?\[([ xX])\]\s#', fn ($m) => '<li>' . ($m[1] ?? '')
			. '<input type="checkbox"' . ($m[2] === ' ' ? '' : ' checked') . '> ', $html) ?? $html;
		return $this->clean($html, $source); // the Sanitizer normalizes Parsedown's output too
	}

	/** Sanitized HTML, or the source as plain text if the HTML is over HtmlNormalizer's limits. */
	private function clean(string $html, string $source): string {
		try {
			return $this->sanitizer->clean($html);
		} catch (\OverflowException $e) {
			return $this->plainText($source);
		}
	}

	/** The text escaped, at most MAX_PLAIN bytes (cut at a character boundary). */
	private function plainText(string $source): string {
		$this->plain = true;
		$this->why = $this->why === '' ? 'complex' : $this->why;
		$source = str_replace(self::OBJ, "\n", $source);
		if (strlen($source) > self::MAX_PLAIN) {
			$source = mb_strcut($source, 0, self::MAX_PLAIN, 'UTF-8');
		}
		return '<pre>' . Sanitizer::e(mb_scrub($source, 'UTF-8')) . '</pre>';
	}

	/**
	 * U+FFFC in sanitized HTML: a <br> in text, a space inside a tag (attribute values, quoted values with `>` too), so
	 * no markup gets into an attribute. The input is the Sanitizer's serialized output (well-formed, `<` in text escaped).
	 */
	private static function objBreaks(string $html): string {
		if (!str_contains($html, self::OBJ)) {
			return $html;
		}
		// a tag runs to the first ">" outside quoted attribute values (H2, critic 0.4: the Sanitizer escapes ">" in
		// values, but this must not depend on it)
		return preg_replace_callback('/<(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>|[^<]+/u',
			fn (array $m): string => str_replace(self::OBJ, $m[0][0] === '<' ? ' ' : '<br>', $m[0]), $html) ?? $html;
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

}
