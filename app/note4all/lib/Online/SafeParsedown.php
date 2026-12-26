<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCA\Note4All\Vendor\Parsedown;

/**
 * Parsedown with a brake: before every block line it continues, every inline construct it tries and every element it
 * writes, the time and memory used since the start are checked; over the budget it stops with an \OverflowException
 * (the Renderer then shows the note as plain text). Parsedown 1.7.4 is quadratic in many constructs (it copies the open
 * block per line and the rest of the text per inline marker; emphasis like `___…x___…` nests a copy per level), so
 * limits on the input alone cannot bound it; the brake does, whatever the construct. The brake also stops near Xdebug's
 * nesting limit (StackGuard): Parsedown recurses once per nesting level. The vendored file stays as it is.
 */
class SafeParsedown extends Parsedown {
	private int $deadline;
	private int $memoryLimit;

	/** @param float $seconds time budget; @param int $bytes memory budget above the current use */
	public function __construct(float $seconds, int $bytes) {
		$this->deadline = hrtime(true) + (int)($seconds * 1e9);
		$this->memoryLimit = memory_get_usage() + $bytes;
	}

	private function brake(): void {
		StackGuard::check();
		if (hrtime(true) > $this->deadline || memory_get_usage() > $this->memoryLimit) {
			throw new \OverflowException('Note4ALL: Markdown rendering over its budget');
		}
	}

	protected function lines(array $lines) {
		$this->brake();
		return parent::lines($lines);
	}

	public function line($text, $nonNestables = []) {
		$this->brake();
		return parent::line($text, $nonNestables);
	}

	protected function element(array $Element) {
		$this->brake();
		return parent::element($Element);
	}

	protected function paragraph($Line) {
		$this->brake();
		return parent::paragraph($Line);
	}

	protected function blockCodeContinue($Line, $Block) {
		$this->brake();
		return parent::blockCodeContinue($Line, $Block);
	}

	protected function blockCommentContinue($Line, array $Block) {
		$this->brake();
		return parent::blockCommentContinue($Line, $Block);
	}

	protected function blockFencedCodeContinue($Line, $Block) {
		$this->brake();
		return parent::blockFencedCodeContinue($Line, $Block);
	}

	protected function blockListContinue($Line, array $Block) {
		$this->brake();
		return parent::blockListContinue($Line, $Block);
	}

	protected function blockQuoteContinue($Line, array $Block) {
		$this->brake();
		return parent::blockQuoteContinue($Line, $Block);
	}

	protected function blockMarkupContinue($Line, array $Block) {
		$this->brake();
		return parent::blockMarkupContinue($Line, $Block);
	}

	protected function blockTableContinue($Line, array $Block) {
		$this->brake();
		return parent::blockTableContinue($Line, $Block);
	}

	protected function inlineCode($Excerpt) {
		$this->brake();
		return parent::inlineCode($Excerpt);
	}

	protected function inlineEmailTag($Excerpt) {
		$this->brake();
		return parent::inlineEmailTag($Excerpt);
	}

	protected function inlineEmphasis($Excerpt) {
		$this->brake();
		return parent::inlineEmphasis($Excerpt);
	}

	/**
	 * A backslash before any ASCII punctuation character gives that character as text (CommonMark, markdown-it as in
	 * Joplin; A6, 0.5): Parsedown 1.7.4 knows only some of them, so `\<` stayed visible as "\<" (OneNote imports write
	 * `\<[url](url)\>`). The character is escaped: an escaped "<" never opens a tag. Not in code (Parsedown does not
	 * call this there); a backslash before anything else stays as it is.
	 * A backslash before the line end is a hard line break (CommonMark; the editor writes Shift+Enter that way, B1 0.5.1):
	 * the line end itself still follows, so the break is the one breaksEnabled gives it, without the backslash.
	 */
	protected function inlineEscapeSequence($Excerpt) {
		$this->brake();
		$c = $Excerpt['text'][1] ?? '';
		if ($c === "\n") {
			return ['markup' => '', 'extent' => 1];
		}
		if ($c !== '' && strpbrk($c, '!"#$%&\'()*+,-./:;<=>?@[\\]^_`{|}~') !== false) {
			return ['markup' => htmlspecialchars($c, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'extent' => 2];
		}
		return null;
	}

	protected function inlineImage($Excerpt) {
		$this->brake();
		return parent::inlineImage($Excerpt);
	}

	protected function inlineLink($Excerpt) {
		$this->brake();
		return parent::inlineLink($Excerpt);
	}

	protected function inlineMarkup($Excerpt) {
		$this->brake();
		return parent::inlineMarkup($Excerpt);
	}

	protected function inlineSpecialCharacter($Excerpt) {
		$this->brake();
		return parent::inlineSpecialCharacter($Excerpt);
	}

	protected function inlineStrikethrough($Excerpt) {
		$this->brake();
		return parent::inlineStrikethrough($Excerpt);
	}

	protected function inlineUrl($Excerpt) {
		$this->brake();
		return parent::inlineUrl($Excerpt);
	}

	protected function inlineUrlTag($Excerpt) {
		$this->brake();
		return parent::inlineUrlTag($Excerpt);
	}

	protected function unmarkedText($text) {
		$this->brake();
		return parent::unmarkedText($text);
	}
}
