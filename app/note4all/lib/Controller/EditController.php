<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Online\JoplinFormat;
use OCA\Note4All\Online\NoteWriter;
use OCA\Note4All\Online\Versions;
use OCA\Note4All\Service\Origins;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Edit a note in the online view (0.4): the routes below online/api/note/ (BEARBEITEN-0.4.md §3); 0.5 B1 adds
 * restoring an earlier version (read through Versions, written through NoteWriter like a save).
 * Only the logged-in owner, for a note of the own sync folder (there is no parameter for a user or a path: NoteWriter
 * takes the sync folder of the session's user and `<id>.md` with a checked id). Protection as the online view's
 * savePrefs: header X-Note4ALL, Sec-Fetch-Site not cross-site/same-site, Nextcloud login, never on the notes address
 * (404). The save is a POST with Nextcloud's CSRF check (header requesttoken; no #[NoCSRFRequired]). #[PublicPage] only
 * so that a missing login gets 401 here instead of a redirect to the login page. Shared links (/s/…) have no route
 * here and never get one.
 *
 * Answers (JSON, Cache-Control: no-store): source 200 {title, body, ver, editable: true}, 403 {editable: false,
 * reason}, 503 {editable: false, error, reason} (storage not available), 404 (no such note); save 200 {ok, ver}, 409 {conflict, copyId, copyTitle} (the text was saved as a new note), 409 {conflict, stale} (copy: false, autosave: changed elsewhere, nothing written), 429 {copyLimit} (too many copies this hour,
 * nothing written), 423 {busy}
 * (Joplin or Nextcloud is writing; nothing written), 403 {reason}, 400 (bad input), 404 (no such note, also no copy for
 * an id that never existed), 500 {error, reason}.
 */
class EditController extends Controller {
	/** A version token as source gives it: Nextcloud's ETag (no colon), ":", SHA-256 in hex; at most 200 bytes. */
	private const VER = '/^[^:\x00-\x1F]{1,130}:[0-9a-f]{64}\z/';

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private Origins $origins,
		private NoteWriter $writer,
		private IL10N $l,
		private Versions $versions,
	) {
		parent::__construct($appName, $request);
	}

	/** Title, text and version of a note to edit (nothing is stored on the server for it). */
	#[PublicPage]
	#[NoCSRFRequired] // GET, changes nothing; the JSON needs the X-Note4ALL header and the same origin
	public function source(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$r = $this->writer->open($user->getUID(), $id);
		return match ($r['code']) {
			'ok' => OnlineResponse::json(['title' => $r['title'], 'body' => $r['body'], 'ver' => $r['ver'], 'editable' => true]),
			'refused' => self::status(['editable' => false, 'reason' => $r['reason']], Http::STATUS_FORBIDDEN),
			'busy' => self::status(['editable' => false, 'busy' => true], Http::STATUS_LOCKED),
			'error' => self::status(['editable' => false, 'error' => true, 'reason' => $r['reason'] ?? ''], Http::STATUS_SERVICE_UNAVAILABLE),
			default => OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found'),
		};
	}

	/** Saves title and text (JSON {title, body, ver}) if the note is still the opened version, else as a new note. */
	#[PublicPage] // login checked here (apiUser), so that the notes address answers 404; the CSRF check stays
	public function save(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		// Nextcloud parses the JSON body into the request parameters.
		$title = $this->request->getParam('title');
		$body = $this->request->getParam('body');
		$ver = $this->request->getParam('ver');
		$copy = $this->request->getParam('copy', true);
		$title = is_string($title) ? JoplinFormat::cleanTitle($title) : null;
		$body = is_string($body) ? JoplinFormat::cleanBody($body) : null;
		if ($title === null || $body === null || !is_string($ver) || !preg_match(self::VER, $ver) || !is_bool($copy)) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$copyTitle = $this->l->t('%s (copy from the online view)', [$title]);
		$r = $this->writer->save($user->getUID(), $id, $title, $body, $ver, $copyTitle, $copy);
		return match ($r['code']) {
			'ok' => OnlineResponse::json(['ok' => true, 'ver' => $r['ver']]),
			'conflict' => self::status(['conflict' => true, 'copyId' => $r['copyId'], 'copyTitle' => $r['copyTitle']], Http::STATUS_CONFLICT),
			'busy' => self::status(['busy' => true], Http::STATUS_LOCKED),
			'stale' => self::status(['conflict' => true, 'stale' => true], Http::STATUS_CONFLICT),
			'copylimit' => self::status(['copyLimit' => true], Http::STATUS_TOO_MANY_REQUESTS),
			'refused' => self::status(['reason' => $r['reason']], Http::STATUS_FORBIDDEN),
			'notfound' => OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found'),
			default => self::status(['error' => true, 'reason' => $r['reason'] ?? ''], Http::STATUS_INTERNAL_SERVER_ERROR),
		};
	}

	/**
	 * B1 (0.5; mockup vh4): restores an earlier version (JSON {rev, ver, copy}). copy false: its title and text
	 * are saved as a new current version through the same conditional write as editing (ver = the current version the
	 * page compared with; the current text stays in Nextcloud's version history; changed meanwhile = the old text as
	 * a conflict copy, nothing overwritten). copy true: a note of its own "<title> (version of <date>)" next to it.
	 * Only Markdown versions of this note (an HTML version: 403 html); everything else as save().
	 * Answers 200 {ok, ver} | 200 {copied, copyId, copyTitle} | 409 {conflict, copyId, copyTitle} | as save().
	 */
	#[PublicPage] // login checked here (apiUser), so that the notes address answers 404; the CSRF check stays
	public function restore(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$rev = $this->request->getParam('rev');
		$ver = $this->request->getParam('ver');
		$copy = $this->request->getParam('copy', false);
		if (!is_string($rev) || !preg_match('/^[A-Za-z0-9._-]{1,128}\z/', $rev) || $rev === 'current' || !is_bool($copy)
			|| (!$copy && (!is_string($ver) || !preg_match(self::VER, $ver)))) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$uid = $user->getUID();
		$v = $this->versions->read($uid, $id, $rev);
		if ($v['code'] !== 'ok') {
			return match ($v['code']) {
				'refused' => self::status(['reason' => $v['reason'] ?? ''], Http::STATUS_FORBIDDEN),
				'busy' => self::status(['busy' => true], Http::STATUS_LOCKED),
				'notfound' => OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found'),
				default => self::status(['error' => true, 'reason' => 'storage'], Http::STATUS_SERVICE_UNAVAILABLE),
			};
		}
		if ($v['current']) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request'); // the current version: nothing to restore
		}
		if ($v['item']['markup'] !== 1) {
			return self::status(['reason' => 'html'], Http::STATUS_FORBIDDEN);
		}
		$title = JoplinFormat::cleanTitle($v['item']['title']);
		$body = JoplinFormat::cleanBody($v['item']['body']);
		if ($title === null || $body === null) {
			return self::status(['reason' => 'format'], Http::STATUS_FORBIDDEN);
		}
		$tz = $this->request->getParam('tz', '');
		$copyTitle = Versions::copyTitle($this->l, $title, $v['time'], is_string($tz) ? $tz : '');
		$r = $copy ? $this->writer->saveCopy($uid, $id, $copyTitle, $body)
			: $this->writer->save($uid, $id, $title, $body, (string)$ver, $copyTitle, true);
		return match ($r['code']) {
			'ok' => OnlineResponse::json(['ok' => true, 'ver' => $r['ver']]),
			'copied' => OnlineResponse::json(['copied' => true, 'copyId' => $r['copyId'], 'copyTitle' => $r['copyTitle']]),
			'conflict' => self::status(['conflict' => true, 'copyId' => $r['copyId'], 'copyTitle' => $r['copyTitle']], Http::STATUS_CONFLICT),
			'busy' => self::status(['busy' => true], Http::STATUS_LOCKED),
			'copylimit' => self::status(['copyLimit' => true], Http::STATUS_TOO_MANY_REQUESTS),
			'refused' => self::status(['reason' => $r['reason']], Http::STATUS_FORBIDDEN),
			'notfound' => OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found'),
			default => self::status(['error' => true, 'reason' => $r['reason'] ?? ''], Http::STATUS_INTERNAL_SERVER_ERROR),
		};
	}

	private static function status(array $data, int $status): Response {
		$r = OnlineResponse::json($data);
		$r->setStatus($status);
		return $r;
	}

	/** Own header (no cross-site request can send it without a preflight), same origin, login, not the notes address. */
	private function apiUser(): IUser|Response {
		if ($this->origins->onNotes()) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if ($this->request->getHeader('X-Note4ALL') !== '1') {
			return OnlineResponse::text(Http::STATUS_PRECONDITION_FAILED, 'Header missing');
		}
		if (in_array($this->request->getHeader('Sec-Fetch-Site'), ['cross-site', 'same-site'], true)) {
			return OnlineResponse::text(Http::STATUS_FORBIDDEN, 'Cross-site request');
		}
		$user = $this->userSession->getUser();
		return $user ?? OnlineResponse::text(Http::STATUS_UNAUTHORIZED, 'Not logged in');
	}
}
