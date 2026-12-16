<?php

declare(strict_types=1);

namespace OCA\Note4All\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;

/**
 * Small pages of the app outside the web app (notices, the hand-over to the notes address), self-contained HTML
 * with a policy of their own: nothing loads, no frames, no forms unless given, only the one inline script given
 * (by hash). Never stored; no referrer (the hand-over page: only its origin, never a path).
 */
class PageResponse extends Response {
	private string $html;
	private string $csp;

	/**
	 * @param string $id marker of the page (id of its main element, used by the tests)
	 * @param string $body HTML of the content (already escaped)
	 * @param string|null $script one inline script, allowed by its hash
	 * @param string|null $formAction the only URL a form of the page may post to
	 * @param string $referrer referrer policy: no-referrer, or strict-origin for the hand-over page (with no-referrer
	 *                         the browser sends `Origin: null` with the form post, which redeem() must check)
	 */
	public function __construct(string $id, string $title, string $body, int $status = Http::STATUS_OK,
		?string $script = null, ?string $formAction = null, string $referrer = 'no-referrer') {
		parent::__construct($status);
		$this->html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="referrer" content="' . self::e($referrer) . '">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . self::e($title) . '</title>'
			. '<style>body{font:15px/1.5 system-ui,sans-serif;max-width:40em;margin:3em auto;padding:0 1em;color:#222}'
			. 'h1{font-size:1.3em}a,button{color:#0b5cad}.n4a-box{border-left:4px solid #b45309;padding:.2em 1em;background:#fff7ed}</style></head>'
			. '<body><main id="' . self::e($id) . '"><h1>' . self::e($title) . '</h1>' . $body . '</main>'
			. ($script !== null ? '<script>' . $script . '</script>' : '') . '</body></html>';
		$this->csp = "default-src 'none'; style-src 'unsafe-inline'; "
			. ($script !== null ? "script-src 'sha256-" . base64_encode(hash('sha256', $script, true)) . "'; " : "script-src 'none'; ")
			. 'form-action ' . ($formAction ?? "'none'") . "; frame-ancestors 'none'; base-uri 'none'";
		$this->addHeader('Content-Type', 'text/html; charset=utf-8');
		$this->addHeader('Cache-Control', 'no-store');
		$this->addHeader('Referrer-Policy', $referrer);
		$this->addHeader('X-Content-Type-Options', 'nosniff');
		$this->addHeader('Cross-Origin-Opener-Policy', 'same-origin');
	}

	public static function e(string $s): string {
		return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	public function render(): string {
		return $this->html;
	}

	public function getHeaders(): array {
		$headers = parent::getHeaders();
		$headers['Content-Security-Policy'] = $this->csp;
		return $headers;
	}
}
