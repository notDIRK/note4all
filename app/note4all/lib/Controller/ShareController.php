<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\BackgroundJob\BuildOnlineIndex;
use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Online\ImageMeta;
use OCA\Note4All\Online\Index;
use OCA\Note4All\Online\Links;
use OCA\Note4All\Online\Renderer;
use OCA\Note4All\Online\Sanitizer;
use OCA\Note4All\Online\Theme;
use OCA\Note4All\Online\ShareScope;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Service\OnlineSettings;
use OCA\Note4All\Service\Origins;
use OCA\Note4All\Service\ShareCache;
use OCA\Note4All\Service\Shares;
use OCA\Note4All\Service\ShareSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Public page of a shared link (0.3): `…/apps/note4all/s/<token>`, without any login, READ ONLY. Never uses the
 * Nextcloud session (no IUserSession here; static check), never writes to the user's files (it writes the link's
 * counter and password attempts in the app's table, and Index::load brings the owner's online view index in the app
 * data up to date). Works on the notes address (preferred, F3) and on the Nextcloud address.
 *
 * - Rendered on the server, no JavaScript at all: CSP `script-src 'none'` and a sandbox without allow-scripts; note
 *   content through the online view's Sanitizer (allowlist), links to notes that are not part of the link become a
 *   placeholder without title or id, attachments only those linked from shared notes. Notes and attachments are
 *   addressed by per-link references (ShareScope::ref), never by Joplin ids.
 * - Every invalid state (unknown, expired, revoked, deactivated, owner disabled or deleted or without the right to
 *   share, sharing off here or in Nextcloud, sync folder shared with the owner without the right to share it again,
 *   item gone or hidden) answers the same 404 page, and counts for Nextcloud's brute force
 *   throttle (#[BruteForceProtection]); so do wrong passwords.
 * - Password: a form (no Nextcloud CSRF token, no session): refused from other origins; the right password sets an
 *   HttpOnly, SameSite=Strict cookie for the link's path only (Secure on https), valid 12 h at most and bound to the
 *   link, its token and its password (Shares::cookieValue).
 * - `noindex, nofollow, noarchive` on every answer, `no-referrer` (the token is in the path), `no-store`.
 */
class ShareController extends Controller {
	private const MAX_NOTE = 8 * 1024 * 1024;
	private const STEP_SECONDS = 1.0;
	private const COOKIE = 'n4a_share';
	private const INLINE_IMAGES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/bmp'];
	private const THROTTLE = 'note4all_share';

	/** The page's own rules; colours, fonts and the brand come from Theme (notDIRK style, 0.5). */
	private const CSS = '*{box-sizing:border-box}html,body{margin:0}body{font:15px/1.55 var(--fb);color:var(--fg);background:var(--bg);min-height:100vh;display:flex;flex-direction:column}'
		. 'header{background:var(--hdr);color:var(--hdrfg);display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;padding:10px 14px;border-bottom:1px solid var(--hdrline)}'
		. 'header .by{font-size:13px;color:var(--hdrmuted)}header .until{margin-left:auto;font:12px var(--fm);color:var(--hdrmuted);border:1px solid #4a4a4a;border-radius:12px;padding:1px 10px}'
		. 'main{flex:1;display:flex;min-height:0}nav{width:300px;flex:none;background:var(--bg2);border-right:1px solid var(--line);padding:6px 0;overflow:auto}'
		. 'nav h2,nav h3{font:700 11px var(--fh);text-transform:uppercase;letter-spacing:1px;color:var(--muted);margin:10px 12px 4px}nav h3{padding-left:var(--ind,0)}'
		. 'nav a{display:block;padding:6px 12px 6px calc(12px + var(--ind,0px));color:inherit;text-decoration:none;border-bottom:1px solid var(--line)}nav a:hover{background:var(--hov)}'
		. 'nav a.sel{background:var(--sel);font-weight:600;box-shadow:inset 4px 0 0 var(--selbar)}'
		. '.m{font:12px var(--fm);color:var(--muted)}.n4a-enc,.empty{font-size:12px;color:var(--muted);margin:10px 12px}'
		. 'article{flex:1;min-width:0;padding:18px 26px;overflow-wrap:anywhere;max-width:860px}article h2{margin:0 0 6px;font:700 26px/1.25 var(--fh)}article .back{display:none}'
		. 'article h1,article h3,article h4{font-family:var(--fh);line-height:1.25}'
		. 'article img{max-width:100%;height:auto}li>img:first-child,li>p:first-child>img:first-child{display:block;margin:4px 0}pre{background:var(--bg2);padding:8px;overflow:auto}code{background:var(--bg2);padding:0 2px}'
		. 'pre,code,kbd{font-family:var(--fm);font-size:.92em}mark{background:#ffe066;color:#1a1a1a}'
		. 'table{border-collapse:collapse}td,th{border:1px solid var(--field);padding:3px 6px}blockquote{border-left:4px solid var(--line);margin:0;padding-left:12px;color:var(--muted)}'
		. '.n4a-bl{margin-top:28px;border-top:1px solid var(--line);padding-top:6px}.n4a-bl h3{font:700 13px var(--fh);color:var(--muted);margin:6px 0}.n4a-bl li{margin:3px 0}'
		. '.n4a-unshared{color:var(--muted)}.n4a-notice{border-left:4px solid var(--mag);background:var(--note);color:var(--fg);padding:8px 12px}a{color:var(--link)}'
		. 'a:focus-visible,button:focus-visible,input:focus-visible{outline:2px solid var(--ring);outline-offset:2px}'
		. 'footer{font:12px var(--fm);color:var(--muted);text-align:center;padding:10px;border-top:1px solid var(--line)}'
		. '.box{max-width:28em;margin:3em auto;padding:0 1em}.box h2{font:700 22px/1.3 var(--fh)}'
		. '.box input{font:inherit;color:var(--fg);background:var(--bg);border:1px solid var(--field);border-radius:6px;padding:7px 10px;width:100%;margin:8px 0}'
		. '.box button{font:600 14px var(--fh);padding:8px 16px;background:var(--acc);color:var(--on);border:0;border-radius:6px;cursor:pointer}.box button:hover{background:var(--acch)}'
		. '.err{color:var(--danger)}.d1{--ind:16px}.d2{--ind:32px}.d3{--ind:48px}.d4{--ind:64px}.d5{--ind:80px}.d6{--ind:96px}'
		. '@media (max-width:760px){main{display:block}nav{width:auto;border:0}.has-note nav{display:none}.no-note article{display:none}article{padding:14px 16px}article .back{display:inline-block;margin-bottom:8px}}';

	public function __construct(
		string $appName,
		IRequest $request,
		private Shares $shares,
		private ShareSettings $shareSettings,
		private Index $index,
		private OnlineSettings $settings,
		private Origins $origins,
		private IJobList $jobs,
		private ITimeFactory $time,
		private IL10N $l,
		private ShareCache $cache,
	) {
		parent::__construct($appName, $request);
	}

	/** The link: a note link shows its note; a notebook or tag link its list (and no note yet). */
	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: self::THROTTLE)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function show(string $token): Response {
		return $this->page($token, null);
	}

	/** One note of a notebook or tag link, by its reference. */
	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: self::THROTTLE)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function note(string $token, string $ref): Response {
		return $this->page($token, $ref);
	}

	/** An attachment linked from a shared note, by its reference (images inline, everything else as a download). */
	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: self::THROTTLE)]
	#[AnonRateLimit(limit: 600, period: 60)]
	public function resource(string $token, string $ref): Response {
		$open = $this->open($token);
		if ($open instanceof Response) {
			return $open;
		}
		[$row, $items, $scope] = $open;
		if (!$this->unlocked($row)) {
			return $this->text(Http::STATUS_UNAUTHORIZED, 'Password required');
		}
		$rid = $this->byRef($row, array_keys($scope['resources']), $ref);
		$r = $rid === null ? null : $items[$rid];
		$data = $r === null || ($r['f'] & 4) || !empty($r['be']) ? null : $this->index->openResource($row['uid'], $rid);
		if ($data === null) {
			return $this->invalid();
		}
		$mime = strtolower((string)($r['mime'] ?? ''));
		$inline = in_array($mime, self::INLINE_IMAGES, true);
		$resp = new OnlineResponse(null, $inline ? $mime : 'application/octet-stream', "default-src 'none'; frame-ancestors 'none'; sandbox");
		$name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $r['n'] !== '' ? $r['n'] : 'attachment') ?: 'attachment';
		$resp->addHeader('Content-Disposition', ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
		$resp->addHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
		[$h, $size] = $data;
		if ($row['geo'] === 1) {
			return $resp->withStream($h, $size);   // the owner shares location data: the file as it is
		}
		// images without location and photo data (a cleaned copy; the file in the sync folder stays as it is);
		// what cannot be cleaned is withheld; everything else (PDFs: signatures) goes out byte for byte.
		$head = '';
		while (strlen($head) < ImageMeta::HEAD && !feof($h)) {
			$part = fread($h, ImageMeta::HEAD - strlen($head));
			if ($part === false || $part === '') {
				break;
			}
			$head .= $part;
		}
		$kind = ImageMeta::classify($head, $mime);
		if ($kind === ImageMeta::KEEP) {
			return $resp->withStream($h, $size, $head);
		}
		$clean = null;
		if ($kind === ImageMeta::CLEAN && $size <= ImageMeta::MAX_CLEAN) {
			// made once per file version and link (critic 0.5 E3 L2: not up to 20 MiB of cleaning on every request)
			$key = ShareCache::key((int)$data[2], (string)$data[3]);
			$clean = $this->cache->get((int)$row['id'], $key);
			if ($clean === null) {
				$rest = stream_get_contents($h, ImageMeta::MAX_CLEAN + 1 - strlen($head));
				$all = $head . ($rest === false ? '' : $rest);
				unset($rest); // one copy less in memory while cleaning
				$complete = strlen($all) === $size;
				$clean = $complete ? ImageMeta::strip($all) : null;
				unset($all);
				if ($data[3] !== '' && $complete) { // a short read (storage hiccup) is not remembered as "cannot be cleaned"
					$this->cache->put((int)$row['id'], $key, $clean ?? '');
				}
			} elseif ($clean === '') {
				$clean = null; // known: cannot be cleaned
			}
		}
		fclose($h);
		if ($clean === null) {
			return $this->text(Http::STATUS_FORBIDDEN, $this->l->t('This attachment is not shown: it may contain location data that cannot be removed. Its owner can allow location data for this link.'));
		}
		$cleaned = new OnlineResponse($clean, $inline ? $mime : 'application/octet-stream', "default-src 'none'; frame-ancestors 'none'; sandbox");
		$cleaned->addHeader('Content-Disposition', ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
		$cleaned->addHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
		return $cleaned;
	}

	/** The password form's post: the right password sets the link's cookie and goes back to the link. */
	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: self::THROTTLE)]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function unlock(string $token): Response {
		$origin = $this->request->getHeader('Origin');
		$site = $this->request->getHeader('Sec-Fetch-Site');
		// The page says Referrer-Policy no-referrer: a browser sends its own form with "Origin: null"; then only a
		// same-origin Sec-Fetch-Site counts.
		$nullOk = $origin === 'null' && $site === 'same-origin';
		if (($origin !== '' && !$nullOk && Origins::normalize($origin) !== $this->origins->request())
			|| in_array($site, ['cross-site', 'same-site'], true)) {
			return $this->text(Http::STATUS_FORBIDDEN, 'Cross-site request');
		}
		// As GET: a link that shows nothing (its item gone or hidden) is the same 404, also for its password form.
		$open = $this->open($token);
		if ($open instanceof Response) {
			return $open;
		}
		$row = $open[0];
		$link = $this->origins->app('s/' . $token);
		if ($row['pw_hash'] === '') {
			return $this->redirect($link);
		}
		if ($this->shares->locked($row)) {
			return $this->passwordPage($row, $token, 'locked');
		}
		$password = $this->request->getParam('password');
		// The lock read again just before the check: parallel wrong passwords may have set it meanwhile.
		if ($this->shares->lockedNow($row['id'])) {
			return $this->passwordPage($row, $token, 'locked');
		}
		if (!is_string($password) || $password === '' || strlen($password) > 1024 || !$this->shares->passwordMatches($row, $password)) {
			$this->shares->passwordFailed($row);
			$r = $this->passwordPage($row, $token, 'wrong');
			$r->throttle(['share' => 'password']);
			return $r;
		}
		$this->shares->passwordAccepted($row);
		$now = $this->time->getTime();
		$until = min($now + Shares::COOKIE_TTL, $row['expires']);
		$r = $this->redirect($link);
		$path = (string)parse_url($link, PHP_URL_PATH);
		$r->addHeader('Set-Cookie', self::COOKIE . '=' . Shares::cookieValue($this->shares->cookieKey(), $row['id'], $row['token_hash'], $row['pw_hash'], $until)
			. '; Max-Age=' . max(1, $until - $now) . '; Path=' . $path . '; HttpOnly; SameSite=Strict'
			. (str_starts_with($this->origins->request(), 'https://') ? '; Secure' : ''));
		return $r;
	}

	/**
	 * The link if it is valid in every respect (exists, active, not expired also under the current maximum, has a
	 * password if the app's or Nextcloud's settings require one, owner may share also by Nextcloud's rules, the sync
	 * folder may be shared further, kind allowed), else null.
	 */
	private function valid(string $token): ?array {
		$row = $this->shares->find($token);
		// A password required later by the admin applies at once: a link without one is invalid until its owner sets one.
		if ($row === null || ($row['pw_hash'] === '' && $this->shareSettings->passwordRequired($row['uid'])) || !$this->shareSettings->mayShare($row['uid'])
			|| !$this->shares->folderShareable($row['uid'])
			|| ($row['kind'] === 'folder' && !$this->shareSettings->foldersAllowed())
			|| ($row['kind'] === 'tag' && !$this->shareSettings->tagsAllowed())) {
			return null;
		}
		return $row;
	}

	/**
	 * The valid link with the owner's index and the link's scope, or the response (404, or 503 while the owner's
	 * index is first built).
	 * @return array{0: array, 1: array<string, array>, 2: array}|Response
	 */
	private function open(string $token): array|Response {
		$row = $this->valid($token);
		if ($row === null) {
			return $this->invalid();
		}
		$uid = $row['uid'];
		$idx = $this->index->load($uid, self::STEP_SECONDS);
		if ($idx !== null && !$idx['complete']) {
			$this->jobs->add(BuildOnlineIndex::class, ['uid' => $uid]);
		}
		if ($idx === null) {
			return $this->invalid();
		}
		if (!$idx['built']) {
			$r = $this->simplePage('n4a-wait', $this->l->t('Shared notes'), '<p>' . Sanitizer::e($this->l->t('These notes are being prepared. Please try again in a moment.')) . '</p>', Http::STATUS_SERVICE_UNAVAILABLE);
			$r->addHeader('Retry-After', '5');
			return $r;
		}
		$hidden = [];
		foreach (OnlineSettings::HIDDEN_KEYS as $kind => $_) {
			$hidden[$kind] = $this->settings->hidden($uid, $kind);
		}
		$scope = ShareScope::compute($idx['items'], $row['kind'], $row['item_id'], $row['with_sub'] === 1, $hidden);
		if ($scope === null) {
			return $this->invalid();
		}
		return [$row, $idx['items'], $scope];
	}

	private function unlocked(array $row): bool {
		return $row['pw_hash'] === '' || Shares::cookieValid($this->shares->cookieKey(), (string)$this->request->getCookie(self::COOKIE),
			$row['id'], $row['token_hash'], $row['pw_hash'], $this->time->getTime());
	}

	/** @param list<string> $ids */
	private function byRef(array $row, array $ids, string $ref): ?string {
		if (!preg_match('/^[0-9a-f]{16}\z/', $ref)) {
			return null;
		}
		foreach ($ids as $id) {
			if (hash_equals(ShareScope::ref($row['token_hash'], (string)$id), $ref)) {
				return (string)$id;
			}
		}
		return null;
	}

	private function page(string $token, ?string $ref): Response {
		$open = $this->open($token);
		if ($open instanceof Response) {
			return $open;
		}
		[$row, $items, $scope] = $open;
		if (!$this->unlocked($row)) {
			return $this->passwordPage($row, $token, $this->shares->locked($row) ? 'locked' : '');
		}
		$noteId = null;
		if ($ref !== null) {
			$noteId = $this->byRef($row, array_keys($scope['notes']), $ref);
			if ($noteId === null) {
				return $this->invalid();
			}
		} elseif ($row['kind'] === 'note') {
			$noteId = $row['item_id'];
		}
		$base = $this->origins->app('s/' . $token);
		$e = [Sanitizer::class, 'e'];
		$article = $noteId === null
			? '<article><p class="empty">' . $e($this->l->t('Select a note.')) . '</p></article>'
			: $this->noteHtml($row, $items, $scope, $base, $noteId);
		if ($article === null) {
			return $this->invalid();
		}
		$this->shares->countHit($row['id']);
		$list = $row['kind'] === 'note' ? '' : $this->listHtml($row, $items, $scope, $base, $noteId);
		$by = $row['show_name'] === 1 ? $this->shareSettings->displayName($row['uid']) : '';
		$html = '<header>' . Theme::brand()
			. ($by !== '' ? '<span class="by">' . $e($this->l->t('Shared by %s', [$by])) . '</span>' : '')
			. '<span class="by">' . $e($this->l->t('read only')) . '</span>'
			. '<span class="until">' . $e($this->l->t('Link valid until %s', [$this->l->l('date', $row['expires'])])) . '</span></header>'
			. '<main id="n4a-share" class="' . ($noteId === null ? 'no-note' : 'has-note') . '">' . $list . $article . '</main>'
			. '<footer>' . $e($this->l->t('Note4ALL · no login · not indexed by search engines · no scripts on this page')) . '</footer>';
		$res = $this->origins->app('s/' . $token . '/r/');
		return $this->response($this->doc($this->l->t('Shared notes'), $html), Http::STATUS_OK, 'img-src ' . $res . ' data:; form-action \'none\'');
	}

	/** List of the link's notes: notebook links grouped by notebook (the shared one first, its sub-notebooks below). */
	private function listHtml(array $row, array $items, array $scope, string $base, ?string $current): string {
		$e = [Sanitizer::class, 'e'];
		$byFolder = [];
		foreach ($scope['notes'] as $id => $folder) {
			$byFolder[$row['kind'] === 'folder' ? $folder : ''][] = (string)$id;
		}
		$link = function (string $id, int $depth) use ($row, $items, $base, $current, $e): string {
			$r = $items[$id];
			return '<a href="' . $e($base . '/n/' . ShareScope::ref($row['token_hash'], $id)) . '"' . ' class="' . ($id === $current ? 'sel ' : '') . 'd' . min(6, $depth) . '"' . ($id === $current ? ' aria-current="page"' : '') . '>'
				. $e($r['n'] !== '' ? $r['n'] : $this->l->t('(untitled)')) . '<br><span class="m">' . $e($this->l->l('date', intdiv((int)$r['u'], 1000))) . '</span></a>';
		};
		$sortNotes = function (array $ids) use ($items): array {
			usort($ids, fn ($a, $b) => $items[$b]['u'] <=> $items[$a]['u']);
			return $ids;
		};
		$out = '<nav aria-label="' . $e($this->l->t('Notes')) . '">';
		if ($row['kind'] === 'tag') {
			$out .= '<h2>' . $e($items[$row['item_id']]['n']) . '</h2>';
			foreach ($sortNotes($byFolder[''] ?? []) as $id) {
				$out .= $link($id, 0);
			}
		} else {
			$children = [];
			foreach ($scope['folders'] as $id => $parent) {
				$children[$parent][] = (string)$id;
			}
			$walk = function (string $folder, int $depth) use (&$walk, $children, $items, $byFolder, $sortNotes, $link, $e): string {
				$s = '<' . ($depth === 0 ? 'h2' : 'h3') . ' class="d' . min(6, $depth) . '">' . $e($items[$folder]['n']) . '</' . ($depth === 0 ? 'h2' : 'h3') . '>';
				foreach ($sortNotes($byFolder[$folder] ?? []) as $id) {
					$s .= $link($id, $depth);
				}
				$subs = $children[$folder] ?? [];
				usort($subs, fn ($a, $b) => strnatcasecmp($items[$a]['n'], $items[$b]['n']));
				foreach ($subs as $sub) {
					$s .= $walk($sub, $depth + 1);
				}
				return $s;
			};
			$out .= $walk($row['item_id'], 0);
		}
		if ($scope['notes'] === []) {
			$out .= '<p class="empty">' . $e($this->l->t('No notes.')) . '</p>';
		}
		if ($scope['encrypted'] > 0) {
			$out .= '<p class="n4a-enc">' . $e($this->l->n('%n encrypted note is not shown.', '%n encrypted notes are not shown.', $scope['encrypted'])) . '</p>';
		}
		return $out . '</nav>';
	}

	/**
	 * The note's article, or null if the note file read now does not belong to the link any more: the index the scope
	 * was computed from may be older than the file (changed by a sync since). It must still be this note, in the
	 * notebook the scope has for it, not deleted, no conflict, not encrypted.
	 */
	private function noteHtml(array $row, array $items, array $scope, string $base, string $id): ?string {
		$e = [Sanitizer::class, 'e'];
		$uid = $row['uid'];
		$raw = $this->index->readNote($uid, $id, self::MAX_NOTE + 1);
		$large = $raw !== null && strlen($raw) > self::MAX_NOTE;
		if ($large) {
			$tail = $this->index->readNoteTail($uid, $id, 65536);
			$item = $tail === null ? null : SyncItem::parseLarge($raw, $tail);
		} else {
			$item = $raw === null ? null : SyncItem::parse($raw);
		}
		$th = $row['token_hash'];
		if ($item === null || $item['id'] !== $id || $item['type'] !== SyncItem::NOTE || !isset($scope['notes'][$id])
			|| $item['parent_id'] !== $scope['notes'][$id] || $item['deleted'] || $item['conflict'] || $item['encrypted']) {
			return null;
		}
		$sanitizer = new Sanitizer(
			fn (string $rid) => $base . '/r/' . ShareScope::ref($th, $rid),
			fn (string $nid) => $base . '/n/' . ShareScope::ref($th, $nid),
			function (string $x) use ($items, $scope): ?array {
				if (isset($scope['notes'][$x])) {
					return ['kind' => 'note'];
				}
				if (isset($scope['resources'][$x])) {
					return ['kind' => 'resource', 'mime' => $items[$x]['mime'] ?? ''];
				}
				return null;
			},
			'[' . $this->l->t('Image: %s', ['%s']) . ']',
			$this->l->t('(note not shared)'),
		);
		$renderer = new Renderer($sanitizer);
		$body = $renderer->body($item['body'], $item['markup']);
		if ($renderer->plain) {
			$body = '<p class="n4a-notice">' . $e($this->l->t('This note is too large or too complex to be formatted here; it is shown as plain text.')) . '</p>' . $body;
		}
		if ($large || strlen($item['body']) > Renderer::MAX_PLAIN) {
			$body = '<p class="n4a-notice">' . $e($this->l->t('This note is very large; only its beginning is shown.')) . '</p>' . $body;
		}
		// B2: "Linked from" only from notes inside this share (no title of a note outside it), notebook only if shared
		$entries = [];
		foreach (Links::backlinks($items, $id, fn (string $nid) => isset($scope['notes'][$nid])) as $nid) {
			$entries[] = ['href' => $base . '/n/' . ShareScope::ref($th, $nid), 'title' => $items[$nid]['n'] !== '' ? $items[$nid]['n'] : $this->l->t('(untitled)'),
				'path' => Links::path($items, $nid, fn (string $fid) => isset($scope['folders'][$fid]), $this->l->t('(encrypted)'))];
		}
		usort($entries, fn ($a, $b) => strnatcasecmp($a['title'], $b['title']));
		$body .= Links::section($entries, $this->l->t('Linked from (%s)', [(string)count($entries)]), '', '');
		$r = $items[$id];
		$back = $row['kind'] === 'note' ? '' : '<a class="back" href="' . $e($base) . '">‹ ' . $e($this->l->t('Back')) . '</a>';
		return '<article>' . $back . '<h2>' . $e($r['n'] !== '' ? $r['n'] : $this->l->t('(untitled)')) . '</h2>'
			. '<p class="m">' . $e($this->l->t('Changed %s', [$this->l->l('date', intdiv((int)$r['u'], 1000))])) . '</p>' . $body . '</article>';
	}

	private function passwordPage(array $row, string $token, string $state): Response {
		$e = [Sanitizer::class, 'e'];
		$action = $this->origins->app('s/' . $token);
		$msg = match ($state) {
			'wrong' => '<p class="err n4a-wrong">' . $e($this->l->t('Wrong password.')) . '</p>',
			'locked' => '<p class="err n4a-locked">' . $e($this->l->t('Too many attempts. Please try again in 15 minutes.')) . '</p>',
			default => '',
		};
		$html = '<header>' . Theme::brand() . '</header><main><div class="box" id="n4a-password"><h2>' . $e($this->l->t('This share is protected')) . '</h2>'
			. '<p>' . $e($this->l->t('Enter the password you received with the link.')) . '</p>' . $msg
			. '<form method="post" action="' . $e($action) . '"><label>' . $e($this->l->t('Password'))
			. ' <input type="password" name="password" autocomplete="current-password" required autofocus></label>'
			. '<button type="submit">' . $e($this->l->t('Open')) . '</button></form></div></main>';
		return $this->response($this->doc($this->l->t('Shared notes'), $html), $state === 'locked' ? Http::STATUS_TOO_MANY_REQUESTS : Http::STATUS_UNAUTHORIZED,
			'form-action ' . $action, true);
	}

	/** The one page for every invalid state; counts for the brute force throttle. */
	private function invalid(): Response {
		$r = $this->simplePage('n4a-invalid', $this->l->t('This link is not valid (any more)'),
			'<p>' . Sanitizer::e($this->l->t('It may have expired or been withdrawn. Please ask the person who sent it to you.')) . '</p>', Http::STATUS_NOT_FOUND);
		$r->throttle(['share' => 'invalid']);
		return $r;
	}

	private function simplePage(string $id, string $title, string $body, int $status): OnlineResponse {
		$html = '<header>' . Theme::brand() . '</header><main><div class="box" id="' . $id . '"><h2>' . Sanitizer::e($title) . '</h2>' . $body . '</div></main>';
		return $this->response($this->doc($title, $html), $status, "form-action 'none'");
	}

	private function doc(string $title, string $body): string {
		return '<!DOCTYPE html><html lang="' . Sanitizer::e(str_replace('_', '-', $this->l->getLanguageCode())) . '"><head><meta charset="utf-8">'
			. '<meta name="referrer" content="no-referrer"><meta name="robots" content="noindex, nofollow, noarchive">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . Sanitizer::e($title) . '</title>'
			. '<style>' . $this->css() . '</style></head><body>' . $body . '</body></html>';
	}

	private function css(): string {
		return Theme::css($this->origins->app('font/')) . self::CSS;
	}

	/** No script can run (CSP and sandbox without allow-scripts); same origin kept for the cookie and the images. */
	private function response(string $html, int $status, string $extra, bool $form = false): OnlineResponse {
		$csp = "default-src 'none'; script-src 'none'; style-src 'sha256-" . base64_encode(hash('sha256', $this->css(), true)) . "'; font-src " . $this->origins->app('font/') . '; '
			. $extra . "; base-uri 'none'; frame-ancestors 'none'; "
			. 'sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation' . ($form ? ' allow-forms' : '');
		$r = new OnlineResponse($html, 'text/html; charset=utf-8', $csp, $status);
		$r->addHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
		$r->addHeader('Cross-Origin-Opener-Policy', 'same-origin');
		return $r;
	}

	private function redirect(string $to): OnlineResponse {
		$r = $this->text(Http::STATUS_SEE_OTHER, 'See other');
		$r->addHeader('Location', $to);
		return $r;
	}

	/** A short text answer, also not to be indexed (401, 403, 303). */
	private function text(int $status, string $text): OnlineResponse {
		$r = OnlineResponse::text($status, $text);
		$r->addHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
		return $r;
	}
}
