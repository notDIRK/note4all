<?php

declare(strict_types=1);

namespace OCA\Note4All\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ICallbackResponse;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\Response;

/**
 * One response of the app (a web app file, generated content or a stream) with the app's own
 * Content-Security-Policy.
 *
 * Nextcloud's middleware merges its default policy (script nonces, no wasm) into every
 * response; the web app needs WebAssembly, workers and plugin iframes, so the header
 * is replaced last, in getHeaders().
 *
 * On the notes address (D-b83) the web app has an origin of its own, without the Nextcloud session; with the
 * admin's opt-in for the shared origin (D-b89) it runs under the Nextcloud origin, where a script injected into it
 * would run with the user's Nextcloud session. In both cases policy() keeps such a script from running in the
 * first place (scripts only from the web app's files: no inline script, no eval, no blob:/data: script; the frames that need inline script and eval
 * load the frame document, see framePolicy()) and limits what it could reach if it ran anyway: scripts, styles,
 * fonts, images and media only from the web app (images and media
 * also data:, blob: and external https:; never other files or images of the user's Nextcloud, whose pixels a
 * canvas would make readable), network requests only to the web app's own files and the app's
 * sync passthrough (which serves only the user's sync folder), workers only from the web app's
 * worker scripts, frames only blob:/data:/about: and the frame document (no other same-origin URL, whose
 * response could carry a weaker policy), no forms, no object/embed, no framing of the app. Every response of the
 * app carries this policy; responses that are not HTML pages additionally get `sandbox`, so that
 * opened as a document they run in an opaque origin without scripts.
 */
class WebAppFileResponse extends Response implements ICallbackResponse {
	/** Worker scripts of the web app (service worker, OPFS proxy, SQLite, file system). */
	public const WORKERS = ['serviceWorker.bundle.js', '528.bundle.js', '665.bundle.js', '804.bundle.js'];

	/** Frame document of the note viewer, the editors and the attachment viewer (patches/patch-sandbox-frame.sh). */
	public const FRAME = 'sandbox-frame.html';

	/** Sandbox flags the web app gives its frames, all together (each frame's own attribute narrows them); never allow-same-origin. */
	private const FRAME_SANDBOX = 'allow-scripts allow-modals allow-popups allow-popups-to-escape-sandbox allow-top-navigation allow-downloads';

	/** @var resource|null */
	private $stream = null;

	/**
	 * The app's policy for the address the web app runs on (absolute URLs, with and without index.php).
	 * @param string $base origin + web root of that address (Origins::base())
	 * @param string[] $hashes 'sha256-…' sources for inline scripts of a page of the build (never for content)
	 */
	public static function policy(string $base, array $hashes = []): string {
		return self::build($base, "'wasm-unsafe-eval'" . implode('', array_map(fn ($h) => " '$h'", $hashes)), "'none'");
	}

	/**
	 * Policy of the frame document: the note viewer and the editors run inline scripts and eval (upstream code and
	 * note content), so it allows both, but only sandboxed (opaque origin without the Nextcloud session, also when
	 * the document is opened by itself) and framed only by pages of this origin. Everything else as policy().
	 */
	public static function framePolicy(string $base): string {
		return self::build($base, "'unsafe-eval' 'unsafe-inline' 'wasm-unsafe-eval' blob: data:", "'self'") . '; sandbox ' . self::FRAME_SANDBOX;
	}

	private static function build(string $base, string $script, string $ancestors): string {
		$both = fn (string $p) => [$base . '/index.php/apps/note4all/' . $p, $base . '/apps/note4all/' . $p];
		$web = $both('web/');
		$w = implode(' ', $web);
		$pass = implode(' ', $both('dav/'));
		$workers = implode(' ', array_merge(...array_map(fn ($f) => [$web[0] . $f, $web[1] . $f], self::WORKERS)));
		$frames = 'blob: data: about: ' . $web[0] . self::FRAME . ' ' . $web[1] . self::FRAME;
		return "default-src $w; "
			. "script-src $w $script; "
			. "style-src $w 'unsafe-inline' blob: data:; "
			. "img-src $w data: blob: https:; "
			. "font-src $w data: blob:; "
			. "media-src $w data: blob: https:; "
			. "connect-src $w $pass blob: data:; "
			. "worker-src $workers blob:; "
			. "frame-src $frames; "
			. "child-src $frames; "
			. "manifest-src $w; "
			. "object-src 'none'; "
			. "frame-ancestors $ancestors; "
			. "base-uri 'self'; form-action 'none'";
	}

	/**
	 * @param string|null $file file to send, or null for $content / a stream (withStream())
	 * @param string $csp the app's policy (policy()); `sandbox` is added unless $mime is HTML or $worker
	 * @param bool $worker a worker script: a sandboxed policy would turn the worker's origin opaque (it would
	 *                     lose its network access); opened as a document it still has the app's policy
	 */
	public function __construct(
		private ?string $file,
		string $mime,
		bool $immutable,
		private ?string $content,
		string $csp,
		int $status = Http::STATUS_OK,
		bool $worker = false,
	) {
		parent::__construct($status);
		$html = str_starts_with($mime, 'text/html');
		$this->csp = $html || $worker ? $csp : $csp . '; sandbox';
		$this->addHeader('Content-Type', $mime);
		if ($file !== null || $content !== null) {
			$this->addHeader('Content-Length', (string)($content !== null ? strlen($content) : filesize($file)));
		}
		$this->addHeader('X-Content-Type-Options', 'nosniff');
		if ($html) {
			// Pages opened from here (window.open) get their own browsing context group, without a
			// handle back into them, also before the web app's service worker adds this header.
			$this->addHeader('Cross-Origin-Opener-Policy', 'same-origin');
		}
		if ($immutable) {
			$this->cacheFor(31536000, false, true);
		} else {
			$this->addHeader('Cache-Control', 'no-cache');
		}
	}

	private string $csp;

	/** Not-found answer of the app: plain text, with the app's policy. */
	public static function notFound(string $csp): self {
		return new self(null, 'text/plain; charset=utf-8', false, "Not found\n", $csp, Http::STATUS_NOT_FOUND);
	}

	/** @param resource $stream sent as body (and closed) */
	public function withStream($stream, int $size): self {
		$this->stream = $stream;
		$this->addHeader('Content-Length', (string)$size);
		return $this;
	}

	public function getHeaders(): array {
		$headers = parent::getHeaders();
		$headers['Content-Security-Policy'] = $this->csp;
		return $headers;
	}

	public function callback(IOutput $output): void {
		if ($output->getHttpResponseCode() === Http::STATUS_NOT_MODIFIED) {
			return;
		}
		if ($this->stream !== null) {
			fpassthru($this->stream);
			fclose($this->stream);
		} elseif ($this->content !== null) {
			$output->setOutput($this->content);
		} elseif ($this->file !== null) {
			$output->setReadfile($this->file);
		}
	}
}
