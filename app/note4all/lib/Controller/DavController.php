<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\WebAppFileResponse;
use OCA\Note4All\Service\Origins;
use OCA\Note4All\Service\Tokens;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\ForbiddenException;
use OCP\Files\IFilenameValidator;
use OCP\Files\InvalidPathException;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\StorageNotAvailableException;
use OCP\IRequest;
use OCP\ITempManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Sync passthrough for the web app: a minimal WebDAV for the user's sync folder `Joplin/` only.
 *
 * The web app's policy allows network requests only to the web app and to this passthrough, never to
 * Nextcloud's own WebDAV. So whatever runs in the web app reaches nothing but the sync folder, with
 * only the operations Joplin's WebDAV sync uses: GET, HEAD, PUT, DELETE, MKCOL and PROPFIND (depth 0 or 1).
 * No COPY/MOVE (no Destination header), no PROPPATCH/REPORT/LOCK, no path outside the folder.
 * Paths are made of names Joplin uses (letters, digits, `.`, `_`, `-`; no name ending in `.`, which Windows
 * clients cannot create; no hidden names except Joplin's
 * folders `.resource`, `.sync`, `.lock`) that Nextcloud's own file name rules accept as well.
 * Uploads go to a temporary file first; only a complete body (as long as Content-Length says) that fits the
 * quota replaces the target, so an aborted upload never cuts a note or an attachment. Only raw bodies
 * (application/octet-stream, which the bridge sends) are taken: Nextcloud would read form or JSON bodies
 * into memory. The route parameter is read from the URL only, so nothing reads the body before that check.
 *
 * CSRF: instead of Nextcloud's token (which the page would have to carry) every request must send the
 * header `X-Note4ALL: 1`. A custom header cannot be sent cross-site without a CORS preflight, which
 * Nextcloud does not grant; a `Sec-Fetch-Site` other than same-origin is refused as well.
 * PROPFIND answers with the hrefs of Nextcloud's WebDAV, so the sync target URL stays the usual one.
 *
 * Login: on the notes address only the web app's token (HttpOnly cookie, HandoverController), never
 * a Nextcloud session — with a Nextcloud login on the notes address it refuses (`X-Note4ALL-Refused:
 * nextcloud-session`, the bridge then reloads and the page shows the notice). On the Nextcloud address only with the
 * admin's shared-origin opt-in, with the Nextcloud session; otherwise closed there. Closed everywhere while the admin
 * has the web app switched off (0.6, the default; `X-Note4ALL-Refused: web-app-off`).
 */
class DavController extends Controller {
	private const NAME = '/^[A-Za-z0-9_-]([A-Za-z0-9._-]*[A-Za-z0-9_-])?\z/'; // no leading or trailing dot
	private const HIDDEN = ['.resource', '.sync', '.lock'];
	private const FOLDER = 'Joplin';

	public function __construct(
		string $appName,
		IRequest $request,
		private IRootFolder $rootFolder,
		private IUserSession $userSession,
		private IFilenameValidator $filenameValidator,
		private ITempManager $tempManager,
		private LoggerInterface $logger,
		private Origins $origins,
		private Tokens $tokens,
		private IUserManager $userManager,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'note4all_dav')]
	public function get(): Response {
		return $this->handle();
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'note4all_dav')]
	public function put(): Response {
		return $this->handle();
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'note4all_dav')]
	public function delete(): Response {
		return $this->handle();
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'note4all_dav')]
	public function mkcol(): Response {
		return $this->handle();
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'note4all_dav')]
	public function propfind(): Response {
		return $this->handle();
	}

	private function handle(): Response {
		try {
			return $this->handle_((string)($this->request->urlParams['path'] ?? ''));
		} catch (\Throwable $e) {
			$this->logger->error('Note4ALL sync passthrough failed', ['exception' => $e]);
			return $this->status(Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	private function handle_(string $path): Response {
		if ($this->request->getHeader('X-Note4ALL') !== '1') {
			return $this->status(Http::STATUS_PRECONDITION_FAILED);
		}
		$site = $this->request->getHeader('Sec-Fetch-Site');
		if ($site !== '' && $site !== 'same-origin') {
			return $this->status(Http::STATUS_FORBIDDEN);
		}
		$user = $this->user();
		if ($user instanceof Response) {
			return $user;
		}
		$method = strtoupper($this->request->getMethod());
		try {
			$names = $this->names($path);
			if ($names === null) {
				return $this->status(Http::STATUS_BAD_REQUEST);
			}
			$home = $this->rootFolder->getUserFolder($user->getUID());
			if (!$home->nodeExists(self::FOLDER)) {
				// A new account has no sync folder yet. Joplin never creates it (its first write is MKCOL locks/),
				// so any MKCOL creates it first: only this folder, the user's own.
				if ($method !== 'MKCOL') {
					return $this->status(Http::STATUS_NOT_FOUND);
				}
				$home->newFolder(self::FOLDER);
				if ($names === []) {
					return $this->status(Http::STATUS_CREATED);
				}
			}
			$base = $home->get(self::FOLDER);
			if (!$base instanceof Folder) {
				return $this->status(Http::STATUS_CONFLICT);
			}
			$rel = implode('/', $names);
			return match ($method) {
				'GET', 'HEAD' => $this->get_($base, $rel),
				'PUT' => $this->put_($base, $names),
				'DELETE' => $this->delete_($base, $rel),
				'MKCOL' => $this->mkcol_($base, $names),
				'PROPFIND' => $this->propfind_($base, $rel, $user->getUID()),
				default => $this->status(Http::STATUS_METHOD_NOT_ALLOWED),
			};
		} catch (NotFoundException $e) {
			return $this->status(Http::STATUS_NOT_FOUND);
		} catch (InvalidPathException $e) {
			return $this->status(Http::STATUS_BAD_REQUEST);
		} catch (NotPermittedException|ForbiddenException $e) {
			return $this->status(Http::STATUS_FORBIDDEN);
		} catch (LockedException $e) {
			return $this->status(Http::STATUS_LOCKED);
		} catch (StorageNotAvailableException $e) {
			return $this->status(Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}

	/** The user this request may act for, or the refusal. */
	private function user(): IUser|Response {
		if (!$this->origins->webApp()) {
			return $this->refused(Http::STATUS_FORBIDDEN, 'web-app-off'); // the admin switched the web app off (0.6)
		}
		if ($this->origins->onNotes()) {
			if ($this->userSession->isLoggedIn()) {
				return $this->refused(Http::STATUS_FORBIDDEN, 'nextcloud-session');
			}
			$uid = $this->tokens->user((string)HandoverController::cookieToken($this->request),
				(string)$this->origins->notes());
			$user = $uid !== null ? $this->userManager->get($uid) : null;
			if ($user === null || !$user->isEnabled()) {
				$r = $this->refused(Http::STATUS_UNAUTHORIZED, 'token');
				$r->throttle();
				return $r;
			}
			// The bridge sends the account the app was started for. A login cookie of another account (a script in
			// the app can plant one after pushing the real one out of the cookie jar) is refused; the bridge then goes
			// through the hand-over again, which replaces the cookie.
			$for = $this->request->getHeader('X-Note4ALL-User');
			if ($for !== '' && $for !== $user->getUID()) {
				return $this->refused(Http::STATUS_UNAUTHORIZED, 'account');
			}
			// For this request only (file hooks, versions, activity see the user); nothing goes into the session.
			$this->userSession->setVolatileActiveUser($user);
			return $user;
		}
		if ($this->origins->mode() !== 'shared') {
			return $this->status(Http::STATUS_FORBIDDEN);
		}
		return $this->userSession->getUser() ?? $this->status(Http::STATUS_UNAUTHORIZED);
	}

	private function refused(int $status, string $why): Response {
		$r = $this->status($status);
		$r->addHeader('X-Note4ALL-Refused', $why);
		return $r;
	}

	/**
	 * Path below the sync folder as names, or null if it is not one Joplin would use.
	 * @throws InvalidPathException if Nextcloud's file name rules refuse a name
	 */
	private function names(string $path): ?array {
		$path = rtrim($path, '/');
		if ($path === '') {
			return [];
		}
		$names = explode('/', $path);
		foreach ($names as $n) {
			if (!in_array($n, self::HIDDEN, true) && !preg_match(self::NAME, $n)) {
				return null;
			}
			if (preg_match('/\.(part|filepart)\z/i', $n)) {
				return null; // Nextcloud's upload part files
			}
			$this->filenameValidator->validateFilename($n);
		}
		return $names;
	}

	private function get_(Folder $base, string $rel): Response {
		$node = $rel === '' ? $base : $base->get($rel);
		if (!$node instanceof File) {
			return $this->status(Http::STATUS_METHOD_NOT_ALLOWED);
		}
		$r = $this->response(Http::STATUS_OK, null, 'application/octet-stream');
		$r->addHeader('Last-Modified', gmdate('D, d M Y H:i:s', $node->getMTime()) . ' GMT');
		$r->addHeader('Content-Disposition', 'attachment');
		return $r->withStream($node->fopen('rb'), $node->getSize());
	}

	/** @param string[] $names */
	private function put_(Folder $base, array $names): Response {
		if ($names === []) {
			return $this->status(Http::STATUS_METHOD_NOT_ALLOWED);
		}
		$type = strtolower(trim(explode(';', $this->request->getHeader('Content-Type'))[0]));
		if ($type !== '' && $type !== 'application/octet-stream') {
			return $this->status(Http::STATUS_UNSUPPORTED_MEDIA_TYPE);
		}
		$length = $this->request->getHeader('Content-Length');
		if (!preg_match('/^[0-9]{1,15}\z/', $length)) {
			return $this->status(Http::STATUS_LENGTH_REQUIRED);
		}
		$rel = implode('/', $names);
		$node = $base->nodeExists($rel) ? $base->get($rel) : null;
		if ($node !== null && !$node instanceof File) {
			return $this->status(Http::STATUS_CONFLICT);
		}
		$parent = $node?->getParent() ?? $this->parent($base, $names);
		if (!$parent instanceof Folder) {
			return $this->status(Http::STATUS_CONFLICT);
		}
		$free = $parent->getFreeSpace();
		if ($free >= 0 && (int)$length > $free) {
			return $this->status(Http::STATUS_INSUFFICIENT_STORAGE);
		}
		// The whole body first, into a temporary file; the target is touched only once it is complete.
		$tmp = $this->tempManager->getTemporaryFile();
		if ($tmp === false) {
			return $this->status(Http::STATUS_INTERNAL_SERVER_ERROR);
		}
		try {
			$in = fopen('php://input', 'rb');
			$out = fopen($tmp, 'wb');
			$got = stream_copy_to_stream($in, $out, (int)$length + 1);
			fclose($in);
			fclose($out);
			if ($got !== (int)$length) {
				return $this->status(Http::STATUS_BAD_REQUEST);
			}
			$body = fopen($tmp, 'rb');
			try {
				if ($node !== null) {
					$node->putContent($body);
					return $this->status(Http::STATUS_NO_CONTENT);
				}
				try {
					$parent->newFile(end($names), $body);
				} catch (\Throwable $e) {
					if ($parent->nodeExists(end($names))) {
						$parent->get(end($names))->delete(); // no partial new file
					}
					throw $e;
				}
				return $this->status(Http::STATUS_CREATED);
			} finally {
				if (is_resource($body)) {
					fclose($body);
				}
			}
		} finally {
			@unlink($tmp);
		}
	}

	private function delete_(Folder $base, string $rel): Response {
		if ($rel === '') {
			return $this->status(Http::STATUS_FORBIDDEN); // never the sync folder itself
		}
		$base->get($rel)->delete();
		return $this->status(Http::STATUS_NO_CONTENT);
	}

	/** @param string[] $names */
	private function mkcol_(Folder $base, array $names): Response {
		if ($names === [] || $base->nodeExists(implode('/', $names))) {
			return $this->status(Http::STATUS_METHOD_NOT_ALLOWED);
		}
		$parent = $this->parent($base, $names);
		if ($parent === null) {
			return $this->status(Http::STATUS_CONFLICT);
		}
		$parent->newFolder(end($names));
		return $this->status(Http::STATUS_CREATED);
	}

	private function propfind_(Folder $base, string $rel, string $uid): Response {
		$depth = $this->request->getHeader('Depth');
		if ($depth !== '0' && $depth !== '1') {
			return $this->status(Http::STATUS_FORBIDDEN);
		}
		$node = $rel === '' ? $base : $base->get($rel);
		$href = $this->origins->webroot() . '/remote.php/dav/files/' . rawurlencode($uid) . '/' . self::FOLDER;
		$href .= $rel === '' ? '' : '/' . implode('/', array_map('rawurlencode', explode('/', $rel)));
		$xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<d:multistatus xmlns:d="DAV:">' . $this->entry($node, $href);
		if ($depth === '1' && $node instanceof Folder) {
			foreach ($node->getDirectoryListing() as $child) {
				$xml .= $this->entry($child, $href . '/' . rawurlencode($child->getName()));
			}
		}
		$xml .= '</d:multistatus>' . "\n";
		return $this->response(207, $xml, 'application/xml; charset=utf-8');
	}

	private function entry(Node $node, string $href): string {
		$dir = $node instanceof Folder;
		$props = '<d:getlastmodified>' . gmdate('D, d M Y H:i:s', $node->getMTime()) . ' GMT</d:getlastmodified>'
			. ($dir ? '<d:resourcetype><d:collection/></d:resourcetype>' : '<d:resourcetype/><d:getcontentlength>' . $node->getSize() . '</d:getcontentlength>');
		return '<d:response><d:href>' . htmlspecialchars($href . ($dir ? '/' : ''), ENT_XML1) . '</d:href>'
			. '<d:propstat><d:prop>' . $props . '</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
	}

	/** @param string[] $names */
	private function parent(Folder $base, array $names): ?Folder {
		$up = implode('/', array_slice($names, 0, -1));
		if ($up === '') {
			return $base;
		}
		if (!$base->nodeExists($up)) {
			return null;
		}
		$p = $base->get($up);
		return $p instanceof Folder ? $p : null;
	}

	private function status(int $status): Response {
		return $this->response($status, '', 'text/plain; charset=utf-8');
	}

	private function response(int $status, ?string $body, string $mime): WebAppFileResponse {
		return new WebAppFileResponse(null, $mime, false, $body, WebAppFileResponse::policy($this->origins->base()), $status);
	}
}
