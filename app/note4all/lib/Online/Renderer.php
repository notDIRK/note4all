<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCA\Note4All\Vendor\Parsedown;

/**
 * Note body to safe HTML, on the server: Markdown (markup_language 1) with Parsedown (raw HTML allowed, as in Joplin),
 * HTML notes (markup_language 2) as they are; in both cases the result goes through the Sanitizer.
 * Joplin renders a single newline as a line break by default (soft breaks off), so breaks are enabled.
 * Task list items (`- [ ]`, `- [x]`) become disabled checkboxes. Not rendered (shown as text/code): math (KaTeX),
 * Mermaid, Joplin plugin syntax.
 */
class Renderer {
	public function __construct(
		private Sanitizer $sanitizer,
	) {
	}

	public function body(string $source, int $markup): string {
		if ($markup === 2) {
			return $this->sanitizer->clean($source);
		}
		$pd = new Parsedown();
		$pd->setBreaksEnabled(true);
		$pd->setMarkupEscaped(false);
		$pd->setUrlsLinked(true);
		$html = (string)$pd->text($source);
		$html = preg_replace_callback('#<li>(\s*<p>)?\[([ xX])\]\s#', fn ($m) => '<li>' . ($m[1] ?? '')
			. '<input type="checkbox"' . ($m[2] === ' ' ? '' : ' checked') . '> ', $html) ?? $html;
		return $this->sanitizer->clean($html);
	}
}
