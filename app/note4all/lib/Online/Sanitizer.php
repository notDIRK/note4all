<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Allowlist HTML sanitizer for note content (Markdown output and HTML notes; both may hold any HTML).
 *
 * The input is parsed with an HTML parser (PHP 8.4+: the HTML5 parser \Dom\HTMLDocument, as browsers parse; older
 * PHP: libxml's DOMDocument) and written out again by this class, never by the parser's serializer: only allowlisted
 * elements and attributes, every text and attribute value escaped. So the output contains no markup the input could
 * smuggle through a parser difference (mutation XSS): it is a fresh, fully escaped document.
 *
 * - Elements with active or loading content (script, style, iframe, object, svg, math, form, media, template,
 *   noscript, meta, link, base, …) are dropped with their content; unknown elements are unwrapped (children kept).
 * - No event handlers, no style, class or id attributes (nothing can change the page outside the note's box).
 * - Links: http(s) and mailto open in a new tab without referrer; `:/id` (Joplin) and Joplin's own
 *   `joplin://x-callback-url/openNote|openFolder?id=…` go to the note in the online view or to the attachment
 *   endpoint; everything else (javascript:, data:, other joplin: links, …) loses its target.
 * - Images: only attachments (`:/id`, served by the app's endpoint) and inline raster data: URLs. External images
 *   become a link: showing a note never loads anything from outside.
 *
 * This is the first of three layers; the note document additionally has a CSP without script and with images only
 * from the server itself, and is shown in an iframe sandbox without scripts (OnlineController).
 */
class Sanitizer {
	private const KEEP = ['p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'strike',
		'del', 'ins', 'sub', 'sup', 'mark', 'code', 'pre', 'kbd', 'samp', 'var', 'blockquote', 'ul', 'ol', 'li', 'dl', 'dt',
		'dd', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col', 'a', 'img', 'span', 'div',
		'details', 'summary', 'figure', 'figcaption', 'abbr', 'small', 'big', 'q', 'cite', 'center', 'section', 'article',
		'header', 'footer', 'aside', 'main', 'time', 'input', 'wbr'];
	private const VOID = ['br', 'hr', 'img', 'col', 'input', 'wbr'];
	private const DROP = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'param', 'svg',
		'math', 'template', 'noscript', 'noembed', 'noframes', 'textarea', 'title', 'head', 'meta', 'link', 'base', 'form',
		'button', 'select', 'option', 'optgroup', 'datalist', 'xmp', 'plaintext', 'listing', 'video', 'audio', 'source', 'track',
		'canvas', 'picture', 'map', 'area', 'portal', 'dialog', 'slot', 'marquee', 'fencedframe', 'search', 'selectedcontent'];
	private const MAX_DEPTH = 100;
	/** Characters a kept URL may not contain (the browser would percent-encode them; refusing keeps output simple). */
	private const URL = '[^\\s"<>`]+';

	/** Inside a kept link: no link in it (the HTML parser would split nested links, so the output would change). */
	private int $inLink = 0;

	/**
	 * @param \Closure(string): string $resourceUrl URL of the attachment endpoint for an id
	 * @param \Closure(string): string $noteUrl URL of a note in the online view
	 * @param \Closure(string): ?array $lookup what an id is: ['kind' => 'note'|'resource', 'mime' => …] or null
	 * @param string $imageLabel text of the link that replaces an external image (%s = alt text or URL)
	 * @param string|null $unsharedLink shared links (0.3): a link to a note or attachment that $lookup does not know is
	 *                                  replaced as a whole by this text (its link text may be the other note's title)
	 */
	public function __construct(
		private \Closure $resourceUrl,
		private \Closure $noteUrl,
		private \Closure $lookup,
		private string $imageLabel = '[Image: %s]',
		private ?string $unsharedLink = null,
	) {
	}

	/**
	 * The HTML cleaned. The parser only gets HtmlNormalizer's canonical HTML (so its cost is bounded by what that
	 * wrote); throws \OverflowException if that is over its limits (the caller shows plain text instead).
	 */
	public function clean(string $html): string {
		$this->inLink = 0; // an earlier call may have ended inside a link (\OverflowException)
		$html = HtmlNormalizer::normalize($html, self::KEEP, self::DROP);
		if ($html === null) {
			throw new \OverflowException('Note4ALL: HTML over the normalizer\'s limits');
		}
		if (class_exists(\Dom\HTMLDocument::class)) {
			$doc = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html,
				LIBXML_NOERROR, 'UTF-8');
			$body = $doc->body;
		} else {
			$doc = new \DOMDocument();
			$prev = libxml_use_internal_errors(true);
			$doc->loadHTML('<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'
				. $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
			libxml_clear_errors();
			libxml_use_internal_errors($prev);
			$body = $doc->getElementsByTagName('body')->item(0);
		}
		return $body === null ? '' : $this->children($body, 0);
	}

	private function children(object $node, int $depth): string {
		$out = '';
		foreach ($node->childNodes as $child) {
			$out .= $this->node($child, $depth);
		}
		return $out;
	}

	private function node(object $node, int $depth): string {
		$type = $node->nodeType;
		if ($type === XML_TEXT_NODE || $type === XML_CDATA_SECTION_NODE) {
			return self::e((string)$node->textContent);
		}
		if ($type !== XML_ELEMENT_NODE) {
			return ''; // comments, processing instructions
		}
		$name = strtolower((string)$node->localName);
		$ns = (string)$node->namespaceURI;
		if (in_array($name, self::DROP, true) || ($ns !== '' && $ns !== 'http://www.w3.org/1999/xhtml')) {
			return ''; // with content; also every SVG/MathML element
		}
		if ($depth >= self::MAX_DEPTH) {
			return self::e((string)$node->textContent);
		}
		StackGuard::check(); // recursion per level: near Xdebug's nesting limit \OverflowException (plain text)
		if (!in_array($name, self::KEEP, true)) {
			return $this->children($node, $depth + 1);
		}
		$attrs = [];
		foreach ($node->attributes as $a) {
			$attrs[strtolower((string)$a->name)] = (string)$a->value;
		}
		$keep = [];
		foreach (['title', 'lang'] as $k) {
			if (isset($attrs[$k])) {
				$keep[$k] = $attrs[$k];
			}
		}
		if (isset($attrs['dir']) && in_array(strtolower($attrs['dir']), ['ltr', 'rtl', 'auto'], true)) {
			$keep['dir'] = strtolower($attrs['dir']);
		}
		switch ($name) {
			case 'a':
				$link = $this->inLink > 0 ? null : $this->href($attrs['href'] ?? '');
				// Shared links: a link to anything of Joplin that is not part of the link (`:/id`, joplin://…) becomes
				// the placeholder as a whole, so its text (maybe the other note's title) is not shown.
				$url = self::url($attrs['href'] ?? '');
				if ($link === null && $this->inLink === 0 && $this->unsharedLink !== null
					&& (preg_match('#^:/[0-9a-f]{32}(\#[A-Za-z0-9_-]*)?\z#', $url) || preg_match('#^joplin:#i', $url))) {
					return '<span class="n4a-unshared">' . self::e($this->unsharedLink) . '</span>';
				}
				if ($link === null) {
					return $this->children($node, $depth + 1);
				}
				$keep = $link + $keep;
				$this->inLink++;
				try {
					return '<a' . self::attrs($keep) . '>' . $this->children($node, $depth + 1) . '</a>';
				} finally {
					$this->inLink--;
				}
			case 'img':
				return $this->img($attrs, $keep);
			case 'input':
				if (strtolower($attrs['type'] ?? '') !== 'checkbox') {
					return '';
				}
				$keep = ['type' => 'checkbox'] + (isset($attrs['checked']) ? ['checked' => null] : []) + ['disabled' => null];
				break;
			case 'td':
			case 'th':
				foreach (['colspan', 'rowspan'] as $k) {
					if (isset($attrs[$k]) && preg_match('/^[1-9][0-9]{0,2}\z/', $attrs[$k])) {
						$keep[$k] = $attrs[$k];
					}
				}
				break;
			case 'ol':
				if (isset($attrs['start']) && preg_match('/^-?[0-9]{1,9}\z/', $attrs['start'])) {
					$keep['start'] = $attrs['start'];
				}
				break;
			case 'details':
				if (isset($attrs['open'])) {
					$keep['open'] = null;
				}
				break;
		}
		$tag = '<' . $name . self::attrs($keep) . '>';
		return in_array($name, self::VOID, true) ? $tag : $tag . $this->children($node, $depth + 1) . '</' . $name . '>';
	}

	/** Attributes of a kept link, or null if the link goes nowhere allowed. */
	private function href(string $href): ?array {
		$href = self::url($href);
		// Joplin's own links to a note or notebook mean the same as `:/id`.
		if (preg_match('#^joplin://x-callback-url/open(?:Note|Folder)\?id=([0-9a-f]{32})\z#i', $href, $m)) {
			$href = ':/' . $m[1];
		}
		if (preg_match('#^:/([0-9a-f]{32})(\#[A-Za-z0-9_-]*)?\z#', $href, $m)) {
			$what = ($this->lookup)($m[1]);
			if (($what['kind'] ?? null) === 'note') {
				return ['href' => ($this->noteUrl)($m[1]), 'target' => '_top'];
			}
			if (($what['kind'] ?? null) === 'resource') {
				return ['href' => ($this->resourceUrl)($m[1]), 'target' => '_blank', 'rel' => 'noopener noreferrer'];
			}
			return null;
		}
		if (preg_match('/^#[A-Za-z0-9_-]+\z/', $href)) {
			return ['href' => $href];
		}
		if (preg_match('#^(https?://' . self::URL . '|mailto:' . self::URL . ')\z#i', $href)) {
			return ['href' => $href, 'target' => '_blank', 'rel' => 'noopener noreferrer nofollow'];
		}
		return null;
	}

	/** @param array<string, string> $attrs @param array<string, ?string> $keep */
	private function img(array $attrs, array $keep): string {
		$src = self::url($attrs['src'] ?? '');
		$alt = $attrs['alt'] ?? '';
		$out = null;
		if (preg_match('#^:/([0-9a-f]{32})\z#', $src, $m)) {
			$what = ($this->lookup)($m[1]);
			if (($what['kind'] ?? null) === 'resource' && str_starts_with((string)($what['mime'] ?? ''), 'image/')) {
				$out = ($this->resourceUrl)($m[1]);
			}
		} elseif (preg_match('#^data:image/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/=]+\z#', $src)) {
			$out = $src;
		} elseif (preg_match('#^https?://' . self::URL . '\z#i', $src)) {
			// Not loaded: a link the user may follow (inside a link: only the label).
			if ($this->inLink > 0) {
				return self::e(sprintf($this->imageLabel, $alt !== '' ? $alt : $src));
			}
			return '<a' . self::attrs(['href' => $src, 'target' => '_blank', 'rel' => 'noopener noreferrer nofollow',
				'class' => 'n4a-external']) . '>' . self::e(sprintf($this->imageLabel, $alt !== '' ? $alt : $src)) . '</a>';
		}
		if ($out === null) {
			return $alt !== '' ? self::e('[' . $alt . ']') : '';
		}
		$keep = ['src' => $out] + ($alt !== '' ? ['alt' => $alt] : []) + $keep;
		foreach (['width', 'height'] as $k) {
			if (isset($attrs[$k]) && preg_match('/^[0-9]{1,5}\z/', $attrs[$k])) {
				$keep[$k] = $attrs[$k];
			}
		}
		return '<img' . self::attrs($keep) . '>';
	}

	/** URL as the browser reads it: without surrounding space and without the tabs and newlines it ignores. */
	private static function url(string $u): string {
		return trim(preg_replace('/[\x00-\x1F\x7F]/', '', $u) ?? '');
	}

	/** @param array<string, ?string> $attrs */
	private static function attrs(array $attrs): string {
		$s = '';
		foreach ($attrs as $k => $v) {
			$s .= ' ' . $k . ($v === null ? '' : '="' . self::e($v) . '"');
		}
		return $s;
	}

	public static function e(string $s): string {
		return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
	}
}
