<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\BackgroundJob\BuildOnlineIndex;
use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Online\Index;
use OCA\Note4All\Online\Renderer;
use OCA\Note4All\Online\Sanitizer;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Service\OnlineSettings;
use OCA\Note4All\Service\Origins;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\BackgroundJob\IJobList;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Online view: the user's Joplin notes, read on the server from the user's sync folder (`Joplin/` or the folder set
 * in Personal settings > Note4ALL) and shown in the browser like a web mail client, without a copy in the browser.
 * READ ONLY: no route of this controller changes anything in the user's files (Index reads through Nextcloud's file
 * API and has no write call; the index lives in the app's app data).
 *
 * Runs only on the Nextcloud address with the Nextcloud login (never on the notes address: no Nextcloud session may
 * exist there). No Joplin code runs here; the page is this app's own script. Defence against note content (any HTML):
 * 1. Sanitizer (allowlist, fresh escaped output); 2. the note document's CSP: no script at all, images only from the
 * attachment endpoint and inline data:, nothing external; 3. the note is shown in an iframe sandbox without
 * allow-scripts (also as CSP `sandbox` on the document itself, so it holds when the document is opened directly).
 *
 * Everything is answered with `Cache-Control: no-store`; the page has no service worker, no IndexedDB, no storage.
 * The JSON endpoints want the header `X-Note4ALL: 1` (not sendable cross-site without a CORS preflight) and refuse
 * a `Sec-Fetch-Site` other than same-origin; documents and attachments refuse cross-site requests the same way.
 * Public on purpose (#[PublicPage]): the login is checked here, so that the notes address never redirects to the
 * Nextcloud login; Nextcloud's two-factor middleware still applies (it also runs for public pages; tested).
 *
 * The first index of a large collection is built in steps: each request reads for a short time budget, the rest is
 * done by the background job BuildOnlineIndex and by the page's next requests; the page shows the progress.
 */
class OnlineController extends Controller {
	private const MAX_NOTE = 8 * 1024 * 1024;
	private const LIST_LIMIT = 500;
	private const STEP_SECONDS = 1.5;
	private const INLINE_IMAGES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/bmp'];

	private const PAGE_CSS = 'html,body{margin:0;height:100%;font:14px/1.4 system-ui,sans-serif;color:#222}'
		. '#n4o{display:grid;grid-template-columns:260px 340px 1fr;grid-template-rows:44px 1fr;height:100vh}'
		. 'header{grid-column:1/4;display:flex;align-items:center;gap:12px;padding:0 12px;background:#0b5cad;color:#fff}'
		. 'header h1{font-size:16px;margin:0}header input{flex:0 1 320px;padding:5px 8px;border:0;border-radius:4px}'
		. 'header .ro{margin-left:auto;font-size:12px;opacity:.9}'
		. 'nav,#list{overflow:auto;border-right:1px solid #ddd}nav ul{list-style:none;margin:0;padding-left:14px}'
		. 'nav>ul{padding:6px}nav button,#list button{all:unset;cursor:pointer;display:block;width:100%;box-sizing:border-box}'
		. 'nav button{padding:3px 6px;border-radius:4px}nav button.sel,#list button.sel{background:#e3eefb}'
		. 'nav .cnt{float:right;color:#777;font-size:12px}#list button{padding:8px 10px;border-bottom:1px solid #eee}'
		. '#list .t{font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}#list .d{font-size:12px;color:#777}'
		. '#list .more{padding:8px 10px;color:#777}#reader{display:flex;flex-direction:column;min-width:0}'
		. '#reader .head{display:flex;align-items:flex-start;gap:12px;padding:10px 16px 4px}'
		. '#reader h2{margin:0;font-size:20px;flex:1;min-width:0;overflow-wrap:anywhere}'
		. '#reader .open{flex:none;padding:4px 10px;border:1px solid #0b5cad;border-radius:4px;color:#0b5cad;text-decoration:none;font-size:13px}'
		. '#reader .meta{padding:0 16px 8px;color:#777;font-size:12px;border-bottom:1px solid #eee}'
		. '#reader iframe{flex:1;border:0;width:100%}.enc{color:#b45309}.empty{padding:16px;color:#777}'
		. '#progress{padding:12px}#progress progress{width:100%}'
		. '@media (max-width:800px){#n4o{grid-template-columns:1fr;grid-template-rows:44px 30vh 30vh 1fr}header{grid-column:1}'
		. 'nav,#list{border-right:0;border-bottom:1px solid #ddd}}';

	private const NOTE_CSS = 'body{font:15px/1.55 system-ui,sans-serif;color:#222;margin:16px;overflow-wrap:anywhere}'
		. 'img{max-width:100%;height:auto}pre{background:#f6f8fa;padding:8px;overflow:auto}code{background:#f6f8fa;padding:0 2px}'
		. 'table{border-collapse:collapse}td,th{border:1px solid #ccc;padding:3px 6px}blockquote{border-left:4px solid #ddd;margin:0;padding-left:12px;color:#555}'
		. '.n4a-notice{border-left:4px solid #b45309;background:#fff7ed;padding:8px 12px}';

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private IURLGenerator $urlGenerator,
		private Origins $origins,
		private Index $index,
		private OnlineSettings $settings,
		private IJobList $jobs,
		private IL10N $l,
	) {
		parent::__construct($appName, $request);
	}

	/** The online view's page. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function page(): Response {
		$user = $this->user(true);
		if ($user instanceof Response) {
			return $user;
		}
		$script = $this->origins->app('online/app.js');
		$e = [Sanitizer::class, 'e'];
		$folder = $this->settings->folder($user->getUID());
		// Texts with placeholders keep them (%s, %1$s): the page script fills them in.
		$text = [
			'all' => $this->l->t('All notes'),
			'notebooks' => $this->l->t('Notebooks'),
			'orphans' => $this->l->t('Without notebook'),
			'conflicts' => $this->l->t('Conflicts'),
			'untitled' => $this->l->t('(untitled)'),
			'encrypted' => $this->l->t('(encrypted)'),
			'noNotes' => $this->l->t('No notes.'),
			'more' => $this->l->t('Load %s more', ['%s']),
			'changed' => $this->l->t('Changed %s', ['%s']),
			'missing' => $this->l->t('There is no folder %s in your files. The sync folder can be changed in Personal settings > Note4ALL.', [$folder]),
			'building' => $this->l->t('Reading your notes for the first time: %1$s of %2$s files.', ['%1$s', '%2$s']),
			'updating' => $this->l->t('Updating: %1$s of %2$s changed files.', ['%1$s', '%2$s']),
			'error' => $this->l->t('Error: %s', ['%s']),
			'open' => $this->l->t('Open in Joplin'),
			'openTitle' => $this->l->t('Opens this note in the Joplin app on this device (the note must have been synced there).'),
			'note' => $this->l->t('Note'),
		];
		$title = $this->l->t('Note4ALL Online');
		$html = '<!DOCTYPE html><html lang="' . $e(str_replace('_', '-', $this->l->getLanguageCode())) . '"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $e($title) . '</title>'
			. '<style>' . self::PAGE_CSS . '</style></head><body><div id="n4o" data-base="' . $e($this->origins->app('online/')) . '"'
			. ' data-l10n="' . $e((string)json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '">'
			. '<header><h1>' . $e($title) . '</h1><input id="q" type="search" placeholder="' . $e($this->l->t('Search titles'))
			. '" aria-label="' . $e($this->l->t('Search titles')) . '" autocomplete="off">'
			. '<span class="ro">' . $e($this->l->t('Read only · no copy in the browser')) . '</span></header>'
			. '<nav id="tree" aria-label="' . $e($this->l->t('Notebooks')) . '"><div class="empty">' . $e($this->l->t('Loading …')) . '</div></nav>'
			. '<div id="list" aria-label="' . $e($this->l->t('Notes')) . '"></div>'
			. '<main id="reader"><div class="empty">' . $e($this->l->t('Select a note.')) . '</div></main></div>'
			. '<script src="' . $e($script) . '"></script></body></html>';
		$note = $this->origins->app('online/note/');
		$csp = "default-src 'none'; script-src " . $script . "; style-src 'sha256-" . base64_encode(hash('sha256', self::PAGE_CSS, true)) . "'; "
			. 'connect-src ' . $this->origins->app('online/api/') . '; frame-src ' . $note . '; child-src ' . $note . '; '
			. "img-src 'none'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'";
		$r = new OnlineResponse($html, 'text/html; charset=utf-8', $csp);
		$r->addHeader('Cross-Origin-Opener-Policy', 'same-origin');
		return $r;
	}

	/** The page's script (a file of the app; the page's policy allows exactly this URL). */
	#[PublicPage]
	#[NoCSRFRequired]
	public function script(): Response {
		if ($this->origins->onNotes()) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$js = (string)file_get_contents(__DIR__ . '/../../online/online.js');
		return new OnlineResponse($js, 'text/javascript; charset=utf-8', "default-src 'none'; frame-ancestors 'none'");
	}

	/**
	 * Notebooks (nested) with note counts, and the counts of the virtual lists. While the first index is built:
	 * `building` with the progress (and the background job queued); the page asks again.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function tree(): Response {
		$t0 = hrtime(true);
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$idx = $this->load($user->getUID());
		if ($idx === null) {
			return OnlineResponse::json(['folders' => [], 'missing' => true]);
		}
		$progress = ['done' => $idx['total'] - count($idx['pending']), 'total' => $idx['total']];
		if (!$idx['built']) {
			return OnlineResponse::json(['folders' => [], 'building' => $progress, 'index' => $this->index->stats],
				'index;dur=' . ($this->index->stats['total_ms'] ?? 0));
		}
		$folders = [];
		$counts = [];
		$all = $conflicts = $orphans = $encrypted = 0;
		foreach ($idx['items'] as $id => $r) {
			if ($r['t'] === SyncItem::FOLDER && !($r['f'] & 1)) {
				$folders[$id] = ['id' => $id, 'parent' => $r['p'], 'title' => $r['n'], 'enc' => (bool)($r['f'] & 4)];
			}
		}
		foreach ($idx['items'] as $r) {
			if ($r['t'] !== SyncItem::NOTE || ($r['f'] & 1)) {
				continue;
			}
			if ($r['f'] & 2) {
				$conflicts++;
				continue;
			}
			$all++;
			if ($r['f'] & 4) {
				$encrypted++;
			}
			if (isset($folders[$r['p']])) {
				$counts[$r['p']] = ($counts[$r['p']] ?? 0) + 1;
			} else {
				$orphans++;
			}
		}
		foreach ($folders as $id => &$f) {
			$f['count'] = $counts[$id] ?? 0;
			if (!isset($folders[$f['parent']])) {
				$f['parent'] = '';
			}
		}
		unset($f);
		$list = array_values($folders);
		usort($list, fn ($a, $b) => strnatcasecmp($a['title'], $b['title']));
		$stats = $this->index->stats;
		$total = round((hrtime(true) - $t0) / 1e6, 1);
		$out = ['folders' => $list, 'all' => $all, 'conflicts' => $conflicts, 'orphans' => $orphans,
			'encrypted' => $encrypted, 'items' => count($idx['items']), 'index' => $stats];
		if (!$idx['complete']) {
			$out['updating'] = $progress;
		}
		return OnlineResponse::json($out, 'index;dur=' . ($stats['total_ms'] ?? 0) . ', total;dur=' . $total);
	}

	/** Notes of a notebook, of a virtual list (all, conflicts, without notebook) or matching a title search. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function notes(string $folder = '', string $view = '', string $q = '', int $offset = 0): Response {
		$t0 = hrtime(true);
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		if (($folder !== '' && !preg_match(SyncItem::ID, $folder)) || !in_array($view, ['', 'all', 'conflicts', 'orphans'], true)
			|| mb_strlen($q) > 200 || $offset < 0) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$idx = $this->load($user->getUID());
		$items = ($idx['built'] ?? false) ? $idx['items'] : [];
		$q = trim($q);
		$hits = [];
		foreach ($items as $id => $r) {
			if ($r['t'] !== SyncItem::NOTE || ($r['f'] & 1)) {
				continue;
			}
			$conflict = (bool)($r['f'] & 2);
			$ok = match (true) {
				$q !== '' => !$conflict && mb_stripos($r['n'], $q) !== false,
				$view === 'conflicts' => $conflict,
				$view === 'all' => !$conflict,
				$view === 'orphans' => !$conflict && !$this->isFolder($items, $r['p']),
				default => !$conflict && $r['p'] === $folder,
			};
			if ($ok) {
				$hits[] = ['id' => $id, 'title' => $r['n'], 'updated' => $r['u'], 'folder' => $r['p'],
					'todo' => (bool)($r['f'] & 8), 'done' => (bool)($r['f'] & 16), 'enc' => (bool)($r['f'] & 4)];
			}
		}
		usort($hits, fn ($a, $b) => $b['updated'] <=> $a['updated']);
		$total = count($hits);
		$page = array_slice($hits, $offset, self::LIST_LIMIT);
		return OnlineResponse::json(['notes' => $page, 'total' => $total, 'offset' => $offset],
			'index;dur=' . ($this->index->stats['total_ms'] ?? 0) . ', total;dur=' . round((hrtime(true) - $t0) / 1e6, 1));
	}

	/** One note as a document of its own, rendered and sanitized, for the page's sandboxed iframe. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function note(string $id): Response {
		$t0 = hrtime(true);
		$user = $this->docUser();
		if ($user instanceof Response) {
			return $user;
		}
		if (!preg_match(SyncItem::ID, $id)) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$uid = $user->getUID();
		$idx = $this->load($uid);
		$row = $idx['items'][$id] ?? null;
		if ($row === null || $row['t'] !== SyncItem::NOTE || ($row['f'] & 1)) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if ($row['f'] & 4) {
			$body = '<p class="n4a-notice">' . Sanitizer::e($this->l->t('This note is end-to-end encrypted (Joplin E2EE). The online view cannot decrypt it; the key stays in your Joplin apps.')) . '</p>';
		} else {
			$raw = $this->index->readNote($uid, $id, self::MAX_NOTE + 1);
			$item = $raw === null ? null : SyncItem::parse($raw);
			if ($item === null || $item['id'] !== $id) {
				return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
			}
			$items = $idx['items'];
			$sanitizer = new Sanitizer(
				fn (string $rid) => $this->origins->app('online/res/' . $rid),
				fn (string $nid) => $this->origins->app('online/') . '#note=' . $nid,
				function (string $rid) use ($items): ?array {
					$r = $items[$rid] ?? null;
					return match ($r['t'] ?? null) {
						SyncItem::NOTE => ($r['f'] & 1) ? null : ['kind' => 'note'],
						SyncItem::RESOURCE => ['kind' => 'resource', 'mime' => $r['mime'] ?? ''],
						default => null,
					};
				},
				'[' . $this->l->t('Image: %s', ['%s']) . ']',
			);
			$body = (new Renderer($sanitizer))->body($item['body'], $item['markup']);
			if (strlen($raw) > self::MAX_NOTE) {
				$body = '<p class="n4a-notice">' . Sanitizer::e($this->l->t('This note is very large; only its beginning is shown.')) . '</p>' . $body;
			}
		}
		$html = '<!DOCTYPE html><html lang="' . Sanitizer::e(str_replace('_', '-', $this->l->getLanguageCode())) . '"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">'
			. '<style>' . self::NOTE_CSS . '</style></head><body><article>' . $body . '</article></body></html>';
		$res = $this->origins->app('online/res/');
		$csp = "default-src 'none'; img-src " . $res . " data:; style-src 'sha256-" . base64_encode(hash('sha256', self::NOTE_CSS, true)) . "'; "
			. "script-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'; "
			. 'sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation';
		$r = new OnlineResponse($html, 'text/html; charset=utf-8', $csp);
		$r->addHeader('Server-Timing', 'index;dur=' . ($this->index->stats['total_ms'] ?? 0) . ', total;dur=' . round((hrtime(true) - $t0) / 1e6, 1));
		return $r;
	}

	/** An attachment's data, streamed (images inline, everything else as a download), only when asked for. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function resource(string $id): Response {
		$user = $this->docUser();
		if ($user instanceof Response) {
			return $user;
		}
		if (!preg_match(SyncItem::ID, $id)) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$uid = $user->getUID();
		$idx = $this->load($uid);
		$row = $idx['items'][$id] ?? null;
		if ($row === null || $row['t'] !== SyncItem::RESOURCE || ($row['f'] & 1)) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if (($row['f'] & 4) || !empty($row['be'])) {
			return OnlineResponse::text(Http::STATUS_FORBIDDEN, 'Encrypted attachment');
		}
		$open = $this->index->openResource($uid, $id);
		if ($open === null) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$mime = strtolower((string)($row['mime'] ?? ''));
		$inline = in_array($mime, self::INLINE_IMAGES, true);
		$r = new OnlineResponse(null, $inline ? $mime : 'application/octet-stream', "default-src 'none'; frame-ancestors 'none'; sandbox");
		$name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $row['n'] !== '' ? $row['n'] : $id) ?: $id;
		$r->addHeader('Content-Disposition', ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
		return $r->withStream($open[0], $open[1]);
	}

	/** The index, one step further; queues the background job while it is incomplete. */
	private function load(string $uid): ?array {
		$idx = $this->index->load($uid, self::STEP_SECONDS);
		if ($idx !== null && !$idx['complete']) {
			$this->jobs->add(BuildOnlineIndex::class, ['uid' => $uid]);
		}
		return $idx;
	}

	private function isFolder(array $items, string $id): bool {
		return isset($items[$id]) && $items[$id]['t'] === SyncItem::FOLDER && !($items[$id]['f'] & 1);
	}

	/**
	 * The logged-in Nextcloud user, or the refusal. Never on the notes address (404 there: the online view must not
	 * lead to a Nextcloud login on it). Without login: the page goes to the login, everything else gets 401.
	 */
	private function user(bool $page): IUser|Response {
		if ($this->origins->onNotes()) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$user = $this->userSession->getUser();
		if ($user !== null) {
			return $user;
		}
		if ($page) {
			return new RedirectResponse($this->urlGenerator->linkToRoute('core.login.showLoginForm',
				['redirect_url' => $this->urlGenerator->linkToRoute('note4all.online.page')]));
		}
		return OnlineResponse::text(Http::STATUS_UNAUTHORIZED, 'Not logged in');
	}

	private function crossSite(): bool {
		// 'none' (typed or bookmarked URL) and 'same-origin' are fine; another site, also a sibling subdomain, is not.
		return in_array($this->request->getHeader('Sec-Fetch-Site'), ['cross-site', 'same-site'], true);
	}

	/** For the JSON endpoints: own header (no cross-site request can send it without a preflight), same origin, login. */
	private function apiUser(): IUser|Response {
		if ($this->request->getHeader('X-Note4ALL') !== '1') {
			return OnlineResponse::text(Http::STATUS_PRECONDITION_FAILED, 'Header missing');
		}
		if ($this->crossSite()) {
			return OnlineResponse::text(Http::STATUS_FORBIDDEN, 'Cross-site request');
		}
		return $this->user(false);
	}

	/** For the note document and attachments (loaded by the iframe / img, no custom header possible): same origin, login. */
	private function docUser(): IUser|Response {
		if ($this->crossSite()) {
			return OnlineResponse::text(Http::STATUS_FORBIDDEN, 'Cross-site request');
		}
		return $this->user(false);
	}
}
