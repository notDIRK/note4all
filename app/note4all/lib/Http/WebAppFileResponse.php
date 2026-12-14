<?php

declare(strict_types=1);

namespace OCA\Note4All\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ICallbackResponse;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\Response;

/**
 * One file of the web app (from disk, or generated content) with its own Content-Security-Policy.
 *
 * Nextcloud's middleware merges its default policy (script nonces, no wasm) into every
 * response; the web app needs WebAssembly, workers and plugin iframes, so the header
 * is replaced last, in getHeaders().
 */
class WebAppFileResponse extends Response implements ICallbackResponse {
	public const CSP = "default-src 'self'; "
		. "script-src 'self' 'unsafe-eval' 'unsafe-inline' 'wasm-unsafe-eval' blob: data:; "
		. "style-src 'self' 'unsafe-inline' blob: data:; "
		. "img-src 'self' data: blob: https:; "
		. "font-src 'self' data: blob:; "
		. "media-src 'self' data: blob: https:; "
		. "connect-src 'self' blob: data:; "
		. "worker-src 'self' blob:; "
		. "frame-src 'self' blob: data: about:; "
		. "child-src 'self' blob: data: about:; "
		. "frame-ancestors 'self'; "
		. "base-uri 'self'; form-action 'self'";

	public function __construct(
		private ?string $file,
		string $mime,
		bool $immutable,
		private ?string $content = null,
	) {
		parent::__construct(Http::STATUS_OK);
		$this->addHeader('Content-Type', $mime);
		$this->addHeader('Content-Length', (string)($content !== null ? strlen($content) : filesize($file)));
		$this->addHeader('X-Content-Type-Options', 'nosniff');
		if ($immutable) {
			$this->cacheFor(31536000, false, true);
		} else {
			$this->addHeader('Cache-Control', 'no-cache');
		}
	}

	public function getHeaders(): array {
		$headers = parent::getHeaders();
		$headers['Content-Security-Policy'] = self::CSP;
		return $headers;
	}

	public function callback(IOutput $output): void {
		if ($output->getHttpResponseCode() === Http::STATUS_NOT_MODIFIED) {
			return;
		}
		if ($this->content !== null) {
			$output->setOutput($this->content);
		} else {
			$output->setReadfile($this->file);
		}
	}
}
