<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\BackgroundJob\BuildOnlineIndex;
use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Online\Index;
use OCA\Note4All\Online\ShareScope;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Service\OnlineSettings;
use OCA\Note4All\Service\Origins;
use OCA\Note4All\Service\Shares;
use OCA\Note4All\Service\ShareSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Share by link (0.3, stage 2): the owner's API behind the online view's share dialog and its overview "Shared".
 * Only the logged-in owner's own links (another user's link id answers 404 like an unknown one); never a token in a
 * list: the link URL only right after creating or renewing it and when the owner asks to copy it (POST).
 *
 * Protection as the online view's API: header `X-Note4ALL: 1`, no cross-site or same-site Sec-Fetch-Site, Nextcloud
 * login, never on the notes address (404); every POST also needs Nextcloud's CSRF token (header requesttoken; the
 * check of the framework is kept). Public on purpose (#[PublicPage]), as OnlineController: the login is checked here.
 *
 * Sharing switched off by the admin or the user not in an allowed group: 403 for everything that makes or keeps a link
 * usable (create, change, activate, new link, copy); the list (with `allowed: false`) and revoking stay possible.
 * Expiry: whole days from now, 1 .. the admin's maximum (never over 90), checked here before anything is changed.
 * Only shareable items: the item must be in the owner's index and give a scope (ShareScope: not encrypted, not in the
 * trash, no conflict, not hidden by the owner, of the given kind) – the same rule as on every visit of the link.
 * Reads the owner's notes only through Index (read only); writes nothing but the share table (Shares).
 */
class SharingController extends Controller {
	private const STEP_SECONDS = 1.0;
	private const MAX_PASSWORD = 1024;

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private Shares $shares,
		private ShareSettings $shareSettings,
		private Index $index,
		private OnlineSettings $settings,
		private Origins $origins,
		private IJobList $jobs,
	) {
		parent::__construct($appName, $request);
	}

	/** The owner's links with what the dialog needs to know of the admin's settings. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function list(): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$uid = $user->getUID();
		$ctx = $this->context($uid);
		$out = [];
		foreach ($this->shares->listFor($uid) as $s) {
			$out[] = $this->describe($s, $ctx);
		}
		// blocked 'reshare': the sync folder is shared with the user without the right to share it again (no links).
		return OnlineResponse::json(['allowed' => $this->shareSettings->mayShare($uid), 'blocked' => $this->shares->folderShareable($uid) ? '' : 'reshare',
			'settings' => $this->settingsOut($uid), 'shares' => $out]);
	}

	/** What a link to this item would show: number of notes, encrypted and hidden notes left out, sub-notebooks. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function preview(string $kind = '', string $item = '', string $sub = ''): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		if (!in_array($kind, Shares::KINDS, true) || !preg_match(SyncItem::ID, $item)) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$ctx = $this->context($user->getUID());
		if ($ctx === null) {
			return OnlineResponse::json(['shareable' => false, 'notes' => 0, 'encrypted' => 0, 'hidden' => 0, 'subFolders' => 0]);
		}
		$withSub = $sub === '1';
		$scope = ShareScope::compute($ctx['items'], $kind, $item, $withSub, $ctx['hidden']);
		$open = ShareScope::compute($ctx['items'], $kind, $item, $withSub, ['tags' => $ctx['hidden']['tags'] ?? []]);
		$subFolders = 0;
		if ($kind === 'folder') {
			$all = ShareScope::compute($ctx['items'], 'folder', $item, true, $ctx['hidden']);
			$subFolders = $all === null ? 0 : count($all['folders']) - 1;
		}
		return OnlineResponse::json(['shareable' => $scope !== null, 'notes' => $scope === null ? 0 : count($scope['notes']),
			'encrypted' => $scope['encrypted'] ?? 0,
			'hidden' => $scope !== null && $open !== null ? max(0, count($open['notes']) - count($scope['notes'])) : 0,
			'subFolders' => $subFolders]);
	}

	/** A new link: JSON {kind, item, sub?, days, password?, showName?, geo?}. Answers the link and its URL. */
	#[PublicPage] // login checked here (apiUser); the CSRF check stays
	public function create(): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$uid = $user->getUID();
		$p = $this->request->getParams();
		$kind = $p['kind'] ?? null;
		$item = $p['item'] ?? null;
		$sub = $p['sub'] ?? false;
		$days = $p['days'] ?? null;
		$password = $p['password'] ?? null;
		$showName = $p['showName'] ?? true;
		$geo = $p['geo'] ?? false;
		if (!is_string($kind) || !in_array($kind, Shares::KINDS, true) || !is_string($item) || !preg_match(SyncItem::ID, $item)
			|| !is_bool($sub) || !is_bool($showName) || !is_bool($geo)) {
			return self::error(Http::STATUS_BAD_REQUEST, 'bad-request');
		}
		if (!$this->shareSettings->mayShare($uid) || ($kind === 'folder' && !$this->shareSettings->foldersAllowed())
			|| ($kind === 'tag' && !$this->shareSettings->tagsAllowed())) {
			return self::error(Http::STATUS_FORBIDDEN, 'not-allowed');
		}
		if (!$this->shares->folderShareable($uid)) {
			return self::error(Http::STATUS_FORBIDDEN, 'reshare');
		}
		$bad = $this->checkDays($days) ?? $this->checkPassword($password, true, $uid);
		if ($bad !== null) {
			return $bad;
		}
		$ctx = $this->context($uid);
		if ($ctx === null || ShareScope::compute($ctx['items'], $kind, $item, $sub, $ctx['hidden']) === null) {
			return self::error(Http::STATUS_BAD_REQUEST, 'item');
		}
		try {
			$made = $this->shares->create($uid, $kind, $item, $sub, $days, $password, $showName, $geo);
		} catch (\InvalidArgumentException $e) {
			return self::error(in_array($e->getMessage(), ['not-allowed', 'reshare', 'kind'], true) ? Http::STATUS_FORBIDDEN : Http::STATUS_BAD_REQUEST, $e->getMessage());
		}
		return OnlineResponse::json(['share' => $this->describe($this->shares->get($uid, $made['id']), $ctx),
			'url' => $this->origins->share($made['token'])]);
	}

	/** Changes a link: JSON with some of {days, password, showName, active, geo}; all checked before anything is changed. */
	#[PublicPage]
	public function change(int $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$uid = $user->getUID();
		if ($this->shares->get($uid, $id) === null) {
			return self::error(Http::STATUS_NOT_FOUND, 'not-found');
		}
		$p = array_intersect_key($this->request->getParams(), ['days' => 1, 'password' => 1, 'showName' => 1, 'active' => 1, 'geo' => 1]);
		if ($p === [] || (array_key_exists('showName', $p) && !is_bool($p['showName'])) || (array_key_exists('active', $p) && !is_bool($p['active']))
			|| (array_key_exists('geo', $p) && !is_bool($p['geo']))) {
			return self::error(Http::STATUS_BAD_REQUEST, 'bad-request');
		}
		if (!$this->shareSettings->mayShare($uid)) {
			return self::error(Http::STATUS_FORBIDDEN, 'not-allowed');
		}
		$bad = (array_key_exists('days', $p) ? $this->checkDays($p['days']) : null)
			?? (array_key_exists('password', $p) ? $this->checkPassword($p['password'], false, $uid) : null);
		if ($bad !== null) {
			return $bad;
		}
		if (array_key_exists('days', $p)) {
			$this->shares->setExpiry($uid, $id, $p['days']);
		}
		if (array_key_exists('password', $p)) {
			$this->shares->setPassword($uid, $id, $p['password']);
		}
		if (isset($p['showName'])) {
			$this->shares->setShowName($uid, $id, $p['showName']);
		}
		if (isset($p['active'])) {
			$this->shares->setActive($uid, $id, $p['active']);
		}
		if (isset($p['geo'])) {
			$this->shares->setGeo($uid, $id, $p['geo']);
		}
		return OnlineResponse::json(['share' => $this->describe($this->shares->get($uid, $id), $this->context($uid))]);
	}

	/** New link: the old one is invalid at once (expiry, password, counter stay). Answers the new URL. */
	#[PublicPage]
	public function renew(int $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$uid = $user->getUID();
		if ($this->shares->get($uid, $id) === null) {
			return self::error(Http::STATUS_NOT_FOUND, 'not-found');
		}
		if (!$this->shareSettings->mayShare($uid)) {
			return self::error(Http::STATUS_FORBIDDEN, 'not-allowed');
		}
		$token = $this->shares->renew($uid, $id);
		if ($token === null) {
			return self::error(Http::STATUS_NOT_FOUND, 'not-found');
		}
		return OnlineResponse::json(['share' => $this->describe($this->shares->get($uid, $id), $this->context($uid)), 'url' => $this->origins->share($token)]);
	}

	/** The link's URL again (owner only); 409 `renew` if it cannot be decrypted any more (instance secret changed). */
	#[PublicPage]
	public function copyLink(int $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$uid = $user->getUID();
		if ($this->shares->get($uid, $id) === null) {
			return self::error(Http::STATUS_NOT_FOUND, 'not-found');
		}
		if (!$this->shareSettings->mayShare($uid)) {
			return self::error(Http::STATUS_FORBIDDEN, 'not-allowed');
		}
		$got = $this->shares->copy($uid, $id);
		if ($got === null) {
			return self::error(Http::STATUS_NOT_FOUND, 'not-found');
		}
		if ($got['token'] === null) {
			return self::error(Http::STATUS_CONFLICT, 'renew');
		}
		return OnlineResponse::json(['url' => $this->origins->share($got['token'])]);
	}

	/** Deletes the link for good (also while sharing is off: it only takes something away). */
	#[PublicPage]
	public function revoke(int $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		return $this->shares->revoke($user->getUID(), $id)
			? OnlineResponse::json(['revoked' => $id])
			: self::error(Http::STATUS_NOT_FOUND, 'not-found');
	}

	private function settingsOut(string $uid): array {
		return ['defaultDays' => $this->shareSettings->defaultDays(), 'maxDays' => $this->shareSettings->maxDays(),
			'passwordRequired' => $this->shareSettings->passwordRequired($uid), 'folders' => $this->shareSettings->foldersAllowed(),
			'tags' => $this->shareSettings->tagsAllowed()];
	}

	private function checkDays(mixed $days): ?Response {
		return is_int($days) && Shares::expiry(0, $days, $this->shareSettings->maxDays()) !== null ? null : self::error(Http::STATUS_BAD_REQUEST, 'days');
	}

	/** null / '' = none (refused if the admin requires one); else a text of at most MAX_PASSWORD bytes. */
	private function checkPassword(mixed $password, bool $create, string $uid): ?Response {
		if ($password !== null && (!is_string($password) || strlen($password) > self::MAX_PASSWORD)) {
			return self::error(Http::STATUS_BAD_REQUEST, 'bad-request');
		}
		if (($password === null || $password === '') && $this->shareSettings->passwordRequired($uid) && ($create || $password === '')) {
			return self::error(Http::STATUS_BAD_REQUEST, 'password');
		}
		return null;
	}

	/**
	 * The owner's index (one step further) and hidden items, or null while it is first built or has no sync folder.
	 * @return array{items: array<string, array>, hidden: array<string, list<string>>}|null
	 */
	private function context(string $uid): ?array {
		$idx = $this->index->load($uid, self::STEP_SECONDS);
		if ($idx !== null && !$idx['complete']) {
			$this->jobs->add(BuildOnlineIndex::class, ['uid' => $uid]);
		}
		if ($idx === null || !$idx['built']) {
			return null;
		}
		$hidden = [];
		foreach (OnlineSettings::HIDDEN_KEYS as $kind => $_) {
			$hidden[$kind] = $this->settings->hidden($uid, $kind);
		}
		return ['items' => $idx['items'], 'hidden' => $hidden];
	}

	/**
	 * A link as the page shows it: Shares' fields plus the object's title (and the notebook of a note), the number of
	 * notes it shows now, whether it shows anything (`available`) and whether it has expired. No token, no hash.
	 */
	private function describe(array $s, ?array $ctx): array {
		$items = $ctx['items'] ?? [];
		$r = $items[$s['item']] ?? null;
		$scope = $ctx === null ? null : ShareScope::compute($items, $s['kind'], $s['item'], $s['withSub'], $ctx['hidden']);
		$s['title'] = $scope !== null && $r !== null ? (string)$r['n'] : '';
		$s['folder'] = $scope !== null && $s['kind'] === 'note' && isset($items[$r['p']]) && $items[$r['p']]['t'] === SyncItem::FOLDER ? (string)$items[$r['p']]['n'] : '';
		$s['count'] = $scope === null ? 0 : count($scope['notes']);
		$s['available'] = $scope !== null;
		$s['expired'] = $s['expires'] <= time();
		return $s;
	}

	private static function error(int $status, string $code): Response {
		$r = OnlineResponse::json(['error' => $code]);
		$r->setStatus($status);
		return $r;
	}

	/** As OnlineController::apiUser: own header, same origin, login; never on the notes address. */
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
		return $this->userSession->getUser() ?? OnlineResponse::text(Http::STATUS_UNAUTHORIZED, 'Not logged in');
	}
}
