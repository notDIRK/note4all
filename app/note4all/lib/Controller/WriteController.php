<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Online\JoplinFormat;
use OCA\Note4All\Online\Marks;
use OCA\Note4All\Online\NoteWriter;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Online\Upload;
use OCA\Note4All\Online\UserData;
use OCA\Note4All\Service\Origins;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * The write types of 0.5 stage C: create notes and notebooks, move, tags, attachments, trash.
 * Protection exactly as editing (EditController): only the logged-in owner, the own sync folder (NoteWriter takes it
 * from the session's user, there is no parameter for a user or a path), header X-Note4ALL, Sec-Fetch-Site not
 * cross-site/same-site, Nextcloud's CSRF check (POST, header requesttoken; no #[NoCSRFRequired]), never on the notes
 * address (404); the admin switch "Allow editing" covers all of them (NoteWriter: refused/disabled).
 * #[PublicPage] only so that a missing login gets 401 instead of a redirect. Shared links have no route here.
 *
 * Answers (JSON, no-store): 200 with the result; 403 {reason}; 409 {reason: parent} (restore: the notebook is gone);
 * 413 {reason: toolarge, max}; 415 {reason: type, kind: html|svg}; 422 {reason: clean}; 423 {busy}; 404; 400;
 * 507 {reason: quota}; 500 {error, reason}.
 */
class WriteController extends Controller {
	/** Most items of one bulk request (0.6 P1). */
	private const BULK_MAX = 200;

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private Origins $origins,
		private NoteWriter $writer,
	) {
		parent::__construct($appName, $request);
	}

	/** C1: JSON {folder, title, body} -> {id, ver, title}. */
	#[PublicPage]
	public function createNote(): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$folder = $this->request->getParam('folder');
		$title = $this->request->getParam('title', '');
		$body = $this->request->getParam('body', '');
		$title = is_string($title) ? JoplinFormat::cleanTitle($title) : null;
		$body = is_string($body) ? JoplinFormat::cleanBody($body) : null;
		if (!self::id($folder) || $title === null || $body === null) {
			return self::bad();
		}
		$r = $this->writer->createNote($user->getUID(), $folder, $title, $body);
		return self::result($r, ['id', 'ver'], ['title' => $title]);
	}

	/** C1: JSON {parent: id|'', title} -> {id, title}. */
	#[PublicPage]
	public function createFolder(): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$parent = $this->request->getParam('parent', '');
		$title = $this->request->getParam('title');
		$title = is_string($title) ? JoplinFormat::cleanName($title) : null;
		if (!is_string($parent) || ($parent !== '' && !self::id($parent)) || $title === null) {
			return self::bad();
		}
		$r = $this->writer->createFolder($user->getUID(), $parent, $title);
		return self::result($r, ['id'], ['title' => $title]);
	}

	/** C2: JSON {folder} -> {ok, from}. */
	#[PublicPage]
	public function moveNote(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$folder = $this->request->getParam('folder');
		if (!self::id($folder)) {
			return self::bad();
		}
		// ver: an open editor goes on with it (critic 0.5 M4), but only if prev is the version it has (critic merge 0.5 B1)
		return self::result($this->writer->moveNote($user->getUID(), $id, $folder), ['from', 'ver', 'prev']);
	}

	/** C2: JSON {parent: id|''} -> {ok, from}; 403 cycle. */
	#[PublicPage]
	public function moveFolder(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$parent = $this->request->getParam('parent');
		if (!is_string($parent) || ($parent !== '' && !self::id($parent))) {
			return self::bad();
		}
		return self::result($this->writer->moveFolder($user->getUID(), $id, $parent), ['from']);
	}

	/** 0.5 E: JSON {title, from} -> {ok, from, title}; 403 conflict (the name changed elsewhere), trash, name. */
	#[PublicPage]
	public function renameFolder(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$title = $this->request->getParam('title');
		$from = $this->request->getParam('from');
		$title = is_string($title) ? JoplinFormat::cleanName($title) : null;
		if ($title === null || !is_string($from) || strlen($from) > 65536) {
			return self::bad();
		}
		return self::result($this->writer->renameFolder($user->getUID(), $id, $title, $from), ['from', 'title']);
	}

	/** C3: JSON {add: tagId} | {create: title} | {remove: tagId} (exactly one) -> {ok, tag} / {ok, removed}. */
	#[PublicPage]
	public function tags(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$p = array_intersect_key($this->request->getParams(), ['add' => 1, 'create' => 1, 'remove' => 1]);
		if (count($p) !== 1) {
			return self::bad();
		}
		$uid = $user->getUID();
		if (isset($p['add'])) {
			return self::id($p['add']) ? self::result($this->writer->addTag($uid, $id, $p['add']), ['tag']) : self::bad();
		}
		if (isset($p['remove'])) {
			return self::id($p['remove']) ? self::result($this->writer->removeTag($uid, $id, $p['remove']), ['removed']) : self::bad();
		}
		return is_string($p['create']) ? self::result($this->writer->addTag($uid, $id, '', $p['create']), ['tag']) : self::bad();
	}

	/**
	 * C4: the raw bytes of one file as the body (any Content-Type but a form), ?name=…&keep=1|0&append=1|0
	 * -> {id, name, mime, size, image, markdown, meta, ver?}. At most Upload::MAX bytes (read up to one byte more).
	 */
	#[PublicPage]
	public function attach(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$name = $this->request->getParam('name', '');
		$keep = $this->request->getParam('keep'); // required: never a silent default for location data (critic 0.5 L1)
		$append = $this->request->getParam('append', '0');
		if (!is_string($name) || strlen($name) > 1024 || !in_array($keep, ['0', '1'], true) || !in_array($append, ['0', '1'], true)
			|| str_starts_with(strtolower((string)$this->request->getHeader('Content-Type')), 'multipart/')) {
			return self::bad();
		}
		$max = min(Upload::MAX, self::phpLimit());
		$length = $this->request->getHeader('Content-Length');
		if ($length !== '' && ctype_digit($length) && (int)$length > $max) {
			return self::status(['reason' => 'toolarge', 'max' => $max], Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}
		$h = fopen('php://input', 'rb');
		$data = $h === false ? false : stream_get_contents($h, Upload::MAX + 1);
		if ($h !== false) {
			fclose($h);
		}
		if ($data === false) {
			return self::bad();
		}
		if (strlen($data) > Upload::MAX) {
			return self::status(['reason' => 'toolarge', 'max' => $max], Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}
		if ($data === '' && $length !== '' && $length !== '0') {
			// PHP dropped the body (post_max_size below the request): too large for this server
			return self::status(['reason' => 'toolarge', 'max' => $max], Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}
		$r = $this->writer->attach($user->getUID(), $id, $name, $data, $keep === '1', $append === '1');
		unset($data);
		return self::result($r, ['id', 'name', 'mime', 'size', 'image', 'markdown', 'meta', 'ver']);
	}

	/** C4: JSON {resource} -> {ok, removed, ver}. */
	#[PublicPage]
	public function unlinkResource(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$rid = $this->request->getParam('resource');
		return self::id($rid) ? self::result($this->writer->unlinkResource($user->getUID(), $id, $rid), ['removed', 'ver']) : self::bad();
	}

	/** C5: -> {ok}. */
	#[PublicPage]
	public function trashNote(string $id): Response {
		$user = $this->apiUser();
		return $user instanceof Response ? $user : self::result($this->writer->trashNote($user->getUID(), $id), []);
	}

	/** C5: -> {ok, notes, folders}. */
	#[PublicPage]
	public function trashFolder(string $id): Response {
		$user = $this->apiUser();
		return $user instanceof Response ? $user : self::result($this->writer->trashFolder($user->getUID(), $id), ['notes', 'folders']);
	}

	/** C5: JSON {folder?} -> {ok, folder}; 409 parent. */
	#[PublicPage]
	public function untrashNote(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$folder = $this->request->getParam('folder', '');
		if (!is_string($folder) || ($folder !== '' && !self::id($folder))) {
			return self::bad();
		}
		return self::result($this->writer->untrashNote($user->getUID(), $id, $folder), ['folder']);
	}

	/** C5: -> {ok, notes, folders, top}. */
	#[PublicPage]
	public function untrashFolder(string $id): Response {
		$user = $this->apiUser();
		return $user instanceof Response ? $user : self::result($this->writer->untrashFolder($user->getUID(), $id), ['notes', 'folders', 'top']);
	}

	/** 0.5 E: JSON {time} -> {ok, notes, folders, left}: what went into the trash together at that time, as a whole. */
	#[PublicPage]
	public function restoreGroup(): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$t = $this->request->getParam('time');
		if (!is_string($t) || !preg_match('/^[1-9][0-9]{0,15}\z/', $t)) {
			return self::bad();
		}
		return self::result($this->writer->untrashGroup($user->getUID(), $t), ['notes', 'folders', 'left']);
	}

	/**
	 * 0.6 P1: marks of a notebook. POST /online/api/folder/{id}/marks, JSON with any of
	 *   icon: "📚" (one emoji) | "" (remove)          -> Joplin's prop `icon` (shown by Joplin desktop/mobile)
	 *   color: "red"|"orange"|"yellow"|"green"|"teal"|"blue"|"purple"|"pink"|"grey" (Marks::COLORS) | null (remove)
	 *   order: number (custom order, smaller first) | null (remove)
	 *   favourite: true|false, pin: true|false
	 * (color/order/favourite: the Notebook Multitool's user_data entry `m`, fields c/o/f, data version 1/2 as the Multitool
	 * writes it; pin: Note4ALL's own key `pin` of the same plugin id, {v: 1, t} / deleted {v: 0, t, d: 1}, so a
	 * Multitool 0.4 keeps the notebook fully editable). At least one key. -> 200 {ok, same: true if nothing had to change}; 403 {reason: trash|encrypted|
	 * userdata|icon|readonly|disabled}; 400 bad input; 404; 423 {busy}.
	 */
	#[PublicPage]
	public function folderMarks(string $id): Response {
		return $this->marks($id, SyncItem::FOLDER);
	}

	/** 0.6 P1: marks of a note. POST /online/api/note/{id}/marks, JSON {favourite?: bool, pin?: bool} -> as folderMarks. */
	#[PublicPage]
	public function noteMarks(string $id): Response {
		return $this->marks($id, SyncItem::NOTE);
	}

	private function marks(string $id, int $type): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$p = $this->request->getParams();
		$allowed = $type === SyncItem::FOLDER ? ['icon', 'color', 'order', 'favourite', 'pin'] : ['favourite', 'pin'];
		$given = array_intersect_key($p, array_flip($allowed));
		if ($given === []) {
			return self::bad();
		}
		$icon = null;
		$meta = [];
		foreach ($given as $k => $v) {
			switch ($k) {
				case 'icon':
					if (!is_string($v) || ($v !== '' && UserData::icon($v) === null)) {
						return self::bad();
					}
					$icon = $v;
					break;
				case 'color':
					if ($v !== null && !(is_string($v) && isset(Marks::COLORS[$v]))) {
						return self::bad();
					}
					$meta['c'] = $v;
					break;
				case 'order':
					if ($v !== null && !((is_int($v) || is_float($v)) && is_finite((float)$v) && abs($v) < 2 ** 53)) {
						return self::bad();
					}
					$meta['o'] = $v;
					break;
				default: // favourite, pin
					if (!is_bool($v)) {
						return self::bad();
					}
					$meta[$k === 'pin' ? 'p' : 'f'] = $v ? true : null;
			}
		}
		// ver/prev: an open editor goes on with the new version (as after a move)
		return self::result($this->writer->setMarks($user->getUID(), $id, $type, $icon, $meta), ['same', 'ver', 'prev']);
	}

	/**
	 * 0.6 P1: several items at once. POST /online/api/bulk, JSON
	 *   {action: "move"|"trash", items: [{type: "note"|"folder", id}, …] (1–200, no repeats), target: notebook id
	 *   (move; "" = top level, notebooks only)}
	 * Done one by one through the single operations; stops at the first item that fails. -> 200 {ok: true only if all
	 * were done, done: n ≥ 1, results: [{type, id, code: ok|refused|busy|notfound|error|skipped, reason?}], stopped?: id}.
	 * 400 bad input; the first item failed (nothing done): its status as for the single operation (403 {reason}, 404, 423).
	 */
	#[PublicPage]
	public function bulk(): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$action = $this->request->getParam('action');
		$items = $this->request->getParam('items');
		$target = $this->request->getParam('target', '');
		if (!in_array($action, ['move', 'trash'], true) || !is_array($items) || !array_is_list($items) || $items === []
			|| count($items) > self::BULK_MAX || !is_string($target)) {
			return self::bad();
		}
		$list = [];
		$seen = [];
		$notes = false;
		foreach ($items as $it) {
			if (!is_array($it) || !in_array($it['type'] ?? null, ['note', 'folder'], true) || !self::id($it['id'] ?? null) || isset($seen[$it['id']])) {
				return self::bad();
			}
			$seen[$it['id']] = true;
			$notes = $notes || $it['type'] === 'note';
			$list[] = ['type' => $it['type'], 'id' => $it['id']];
		}
		if ($action === 'move' && !($target === '' ? !$notes : self::id($target))) {
			return self::bad();
		}
		$r = $this->writer->bulk($user->getUID(), $action, $list, $action === 'move' ? $target : '');
		if ($r['done'] === 0) { // nothing done: the answer of the first item (e.g. 403 disabled/e2ee, 423 busy)
			return self::result($r['results'][0], []);
		}
		return OnlineResponse::json(['ok' => $r['done'] === count($list)] + array_intersect_key($r, ['done' => 1, 'results' => 1, 'stopped' => 1]));
	}

	/** The answer to a NoteWriter result: 'ok' with its $keys (and $extra), else the status of the refusal or error. */
	private static function result(array $r, array $keys, array $extra = []): Response {
		$code = $r['code'] ?? 'error';
		if ($code === 'ok') {
			return OnlineResponse::json(['ok' => true] + array_intersect_key($r, array_flip($keys)) + $extra);
		}
		$reason = $r['reason'] ?? '';
		return match (true) {
			$code === 'busy' => self::status(['busy' => true], Http::STATUS_LOCKED),
			$code === 'notfound' => OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found'),
			$code === 'refused' && $reason === 'toolarge' => self::status(['reason' => 'toolarge', 'max' => min(Upload::MAX, self::phpLimit())], Http::STATUS_REQUEST_ENTITY_TOO_LARGE),
			$code === 'refused' && $reason === 'toomany' => self::status(['reason' => 'toomany', 'max' => $r['max'] ?? 0], Http::STATUS_REQUEST_ENTITY_TOO_LARGE),
			$code === 'refused' && $reason === 'type' => self::status(['reason' => 'type', 'kind' => $r['kind'] ?? ''], Http::STATUS_UNSUPPORTED_MEDIA_TYPE),
			$code === 'refused' && $reason === 'clean' => self::status(['reason' => 'clean'], Http::STATUS_UNPROCESSABLE_ENTITY),
			$code === 'refused' && $reason === 'quota' => self::status(['reason' => 'quota'], Http::STATUS_INSUFFICIENT_STORAGE),
			$code === 'refused' && $reason === 'parent' => self::status(['reason' => 'parent'], Http::STATUS_CONFLICT),
			$code === 'refused' && $reason === 'empty' => self::status(['reason' => 'empty'], Http::STATUS_BAD_REQUEST),
			$code === 'refused' => self::status(['reason' => $reason], Http::STATUS_FORBIDDEN),
			default => self::status(['error' => true, 'reason' => $reason] + array_intersect_key($r, ['id' => 1, 'markdown' => 1]), Http::STATUS_INTERNAL_SERVER_ERROR),
		};
	}

	/** The request body limit of PHP (post_max_size; 0 = none), in bytes. */
	private static function phpLimit(): int {
		$v = trim((string)ini_get('post_max_size'));
		if ($v === '' || $v === '0') {
			return PHP_INT_MAX;
		}
		$n = (int)$v;
		$u = strtolower(substr($v, -1));
		return $n * match ($u) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
	}

	private static function id(mixed $v): bool {
		return is_string($v) && preg_match(SyncItem::ID, $v) === 1;
	}

	private static function bad(): Response {
		return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
	}

	private static function status(array $data, int $status): Response {
		$r = OnlineResponse::json($data);
		$r->setStatus($status);
		return $r;
	}

	/** As EditController: own header, same origin, login, not the notes address. */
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
