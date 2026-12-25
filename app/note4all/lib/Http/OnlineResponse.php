<?php

declare(strict_types=1);

namespace OCA\Note4All\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ICallbackResponse;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\Response;

/**
 * Response of the online view (spike): content or a stream with a policy of its own, never stored by the browser
 * (`Cache-Control: no-store`, so no note content, list or attachment ends up in the HTTP cache), not sniffed, not
 * readable or embeddable by other sites (CORP same-origin), no referrer. Nextcloud's own CSP is replaced in getHeaders().
 */
class OnlineResponse extends Response implements ICallbackResponse {
	/** @var resource|null */
	private $stream = null;
	private string $prefix = '';
	private string $cache = 'no-store';

	public function __construct(
		private ?string $content,
		string $mime,
		private string $csp,
		int $status = Http::STATUS_OK,
	) {
		parent::__construct($status);
		$this->addHeader('Content-Type', $mime);
		$this->addHeader('Cache-Control', 'no-store');
		$this->addHeader('Pragma', 'no-cache');
		$this->addHeader('X-Content-Type-Options', 'nosniff');
		$this->addHeader('Cross-Origin-Resource-Policy', 'same-origin');
		$this->addHeader('Referrer-Policy', 'no-referrer');
		if ($content !== null) {
			$this->addHeader('Content-Length', (string)strlen($content));
		}
	}

	/** Plain text answer with a policy that allows nothing. */
	public static function text(int $status, string $text): self {
		return new self($text . "\n", 'text/plain; charset=utf-8', "default-src 'none'; frame-ancestors 'none'; sandbox", $status);
	}

	public static function json(array $data, string $timing = ''): self {
		$r = new self((string)json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
			'application/json; charset=utf-8', "default-src 'none'; frame-ancestors 'none'; sandbox");
		if ($timing !== '') {
			$r->addHeader('Server-Timing', $timing);
		}
		return $r;
	}

	/** @param resource $stream sent as body (and closed), after $prefix (bytes already read from it) */
	public function withStream($stream, int $size, string $prefix = ''): self {
		$this->stream = $stream;
		$this->prefix = $prefix;
		$this->addHeader('Content-Length', (string)$size);
		return $this;
	}

	/** Only for files of the app that are the same for everyone (the fonts): public, for $seconds. */
	public function cacheable(int $seconds): self {
		$this->cache = 'public, max-age=' . $seconds;
		$this->addHeader('Pragma', null);
		return $this;
	}

	public function getHeaders(): array {
		$headers = parent::getHeaders();
		$headers['Content-Security-Policy'] = $this->csp;
		$headers['Cache-Control'] = $this->cache;
		return $headers;
	}

	public function callback(IOutput $output): void {
		if ($this->stream !== null) {
			if ($this->prefix !== '') {
				echo $this->prefix;
			}
			fpassthru($this->stream);
			fclose($this->stream);
		} elseif ($this->content !== null) {
			$output->setOutput($this->content);
		}
	}
}
