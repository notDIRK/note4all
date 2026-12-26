<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\PageResponse;
use OCA\Note4All\Http\WebAppFileResponse;
use OCA\Note4All\Service\Origins;
use OCA\Note4All\Service\Tokens;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\Authentication\Token\IProvider;
use OCP\Authentication\Token\IToken;
use OCP\IL10N;
use OCP\IRequest;
use OCP\ISession;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Settings\IManager;

class PageController extends Controller {
	/** List of the web app's files (path => [SHA-256 base64, type, size]), written by patches/pack-webapp.sh. */
	private const LIST = 'n4a-files.json';

	public function __construct(
		string $appName,
		IRequest $request,
		private IURLGenerator $urlGenerator,
		private IUserSession $userSession,
		private IUserManager $userManager,
		private IManager $settingsManager,
		private Origins $origins,
		private Tokens $tokens,
		private ISession $session,
		private IProvider $tokenProvider,
		private IL10N $l,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Entry from the navigation. With a notes address: on the Nextcloud address a page that hands the user over
	 * (one-time code, posted, see HandoverController); on the notes address the web app. Shared origin (opt-in): the
	 * web app (it needs a trailing slash for its relative paths). Neither: a notice how to set it up.
	 * Public on purpose: on the notes address nobody may be sent to Nextcloud's login (a Nextcloud session there would
	 * share the web app's origin again); on the Nextcloud address the login is asked for here.
	 * The web app switched off by the admin (0.6, the default): a notice with the way to the online view.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function index(): Response {
		$web = rtrim($this->urlGenerator->linkToRoute('note4all.page.asset', ['path' => '']), '/') . '/';
		if (!$this->origins->webApp()) {
			$user = $this->origins->onNotes() ? null : $this->userSession->getUser();
			if ($user === null && !$this->origins->onNotes()) {
				return $this->toLogin();
			}
			return $this->webAppOffNotice($user, Http::STATUS_OK);
		}
		if ($this->origins->onNotes()) {
			return new RedirectResponse($web);
		}
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->toLogin();
		}
		return match ($this->origins->mode()) {
			'notes' => $this->handover($user),
			'shared' => new RedirectResponse($web),
			default => $this->setupNotice($user, Http::STATUS_OK),
		};
	}

	private function toLogin(): RedirectResponse {
		return new RedirectResponse($this->urlGenerator->linkToRoute('core.login.showLoginForm',
			['redirect_url' => $this->urlGenerator->linkToRoute('note4all.page.index')]));
	}

	/**
	 * Hand-over page: posts a fresh one-time code to the notes address (no code in any URL, no referrer). Only on the
	 * configured Nextcloud address (main_origin), and only from a Nextcloud login with an auth token (a browser
	 * session; or an app password): the notes login is bound to it and ends with it.
	 */
	private function handover(IUser $user): Response {
		$notes = (string)$this->origins->notes();
		$main = $this->origins->main();
		if ($main === null || $this->origins->request() !== $main) {
			$link = $main !== null ? $this->origins->app('', $main) : null;
			return new PageResponse('n4a-notice-address', 'Open Note4ALL from your Nextcloud address',
				'<p>The notes app is opened only from the Nextcloud address your admin set up'
				. ($link !== null ? ': <a href="' . PageResponse::e($link) . '">' . PageResponse::e($link) . '</a>' : ' (not set yet: the admin saves the settings page once at that address)')
				. '.</p>', Http::STATUS_FORBIDDEN);
		}
		$parent = $this->loginTokenId();
		if ($parent === null) {
			return new PageResponse('n4a-notice-login', 'Log in to Nextcloud in your browser',
				'<p>The notes app is opened from a Nextcloud login in the browser (it ends with that login). Log in to '
				. 'Nextcloud and open Note4ALL from its menu.</p>', Http::STATUS_FORBIDDEN);
		}
		$action = $this->origins->app('handover', $notes);
		$code = $this->tokens->issueCode($user->getUID(), $notes, $main, $parent);
		if ($code === null) {
			return self::busyNotice($this->origins, $this->urlGenerator, 'Opened too often',
				'<p>The notes app was opened very often in the last minutes. Wait a few minutes and open it again.</p>');
		}
		$e = [PageResponse::class, 'e'];
		return new PageResponse('n4a-handover', 'Note4ALL',
			'<form id="n4a" method="post" action="' . $e($action) . '"><input type="hidden" name="code" value="' . $e($code) . '">'
			. '<p>Opening your notes at ' . $e($notes) . ' …</p><noscript><button type="submit">Continue</button></noscript></form>',
			Http::STATUS_OK, 'document.getElementById("n4a").submit()', $action, 'strict-origin');
	}

	/**
	 * Id of the Nextcloud auth token of this request's browser session, or null. Not for app passwords: they never end,
	 * so a notes login from one would live on (an attacker's, planted in a victim's browser, for 30 days).
	 */
	private function loginTokenId(): ?int {
		if ($this->session->get('app_password') !== null) {
			return null;
		}
		try {
			$token = $this->tokenProvider->getToken($this->session->getId());
		} catch (\Throwable $e) {
			return null;
		}
		return $token->getType() === IToken::TEMPORARY_TOKEN ? $token->getId() : null;
	}

	/** Too many openings or sign-ins (abuse protection, Tokens): try later. */
	public static function busyNotice(Origins $origins, IURLGenerator $urls, string $title, string $body): Response {
		return new PageResponse('n4a-notice-busy', $title, $body, Http::STATUS_TOO_MANY_REQUESTS);
	}

	/**
	 * No notes address and no opt-in: the web app does not start. Whoever may open the Note4ALL admin settings (admins,
	 * and groups the admin delegated that setting to) gets the way there.
	 */
	private function setupNotice(?IUser $user, int $status): Response {
		$admin = $user !== null && $this->settingsManager->getAllowedAdminSettings('note4all', $user) !== [];
		$body = '<p>Note4ALL is installed, but your Nextcloud admin has not set it up yet: the notes app needs its own '
			. 'address (for example notes.example.com next to cloud.example.com), so that it runs apart from your '
			. 'Nextcloud login.</p>';
		if ($admin) {
			$link = $this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'note4all']);
			$body .= '<p class="n4a-box">You are an admin: set the notes address in <a href="' . PageResponse::e($link)
				. '">Administration settings → Note4ALL</a>. The page explains the steps (second DNS name, certificate, '
				. 'trusted_domains), also for Hetzner Storage Share.</p>';
		} else {
			$body .= '<p>Please ask your admin.</p>';
		}
		return new PageResponse('n4a-notice-setup', 'Note4ALL is not set up yet', $body, $status);
	}

	/**
	 * The Joplin web app is switched off (admin switch, default off since 0.6). Nothing of the user's notes changes: the
	 * sync folder stays as it is; what the web app holds in this browser and has not synced yet stays in the browser and
	 * is synced once the web app is on again. The way on is the online view; whoever may open the Note4ALL admin
	 * settings gets the way to the switch. On the notes address (no Nextcloud login there) the links lead to the
	 * Nextcloud address.
	 */
	private function webAppOffNotice(?IUser $user, int $status): Response {
		$e = [PageResponse::class, 'e'];
		$main = $this->origins->onNotes() ? $this->origins->main() : null;
		$online = $main !== null ? $this->origins->app('online/', $main) : $this->urlGenerator->linkToRoute('note4all.online.page');
		$body = '<p>' . $e($this->l->t('The Joplin web app is switched off on this Nextcloud. Your notes are unchanged: open them in the online view, or in your Joplin apps.')) . '</p>'
			. '<p><a id="n4a-online" href="' . $e($online) . '">' . $e($this->l->t('Open the online view')) . '</a></p>'
			. '<p>' . $e($this->l->t('Changes the web app has not synced yet stay in this browser; they are synced when the web app is switched on again.')) . '</p>';
		if ($user !== null && $this->settingsManager->getAllowedAdminSettings('note4all', $user) !== []) {
			$link = $this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'note4all']);
			$body .= '<p class="n4a-box">' . $e($this->l->t('You are an admin: the web app can be switched on in')) . ' <a href="' . $e($link . '#n4a-webapp') . '">'
				. $e($this->l->t('Administration settings → Note4ALL')) . '</a>.</p>';
		} else {
			$body .= '<p>' . $e($this->l->t('Your admin can switch the web app on.')) . '</p>';
		}
		return new PageResponse('n4a-notice-webapp-off', $this->l->t('The Joplin web app is switched off'), $body, $status);
	}

	/** Notes address without a valid token: the way back to the entry on the Nextcloud address. */
	private function openNotice(): Response {
		$main = $this->origins->main();
		$link = $main !== null ? $this->origins->app('', $main) : null;
		$body = '<p>To open your notes, start Note4ALL from your Nextcloud. Your notes login here has ended or was signed out.</p>'
			. ($link !== null ? '<p><a href="' . PageResponse::e($link) . '">Open Note4ALL from Nextcloud</a></p>' : '');
		return new PageResponse('n4a-notice-open', 'Open Note4ALL from your Nextcloud', $body, Http::STATUS_UNAUTHORIZED);
	}

	/** A Nextcloud login exists on the notes address: the web app would share its origin with it, so it does not start. */
	public static function sessionNotice(?string $main, Origins $origins): Response {
		$link = $main !== null ? $origins->app('', $main) : null;
		$body = '<p>You are logged in to Nextcloud itself at this notes address. The notes app does not start here '
			. 'while that login exists: it runs on its own address precisely so that it never shares your Nextcloud login.</p>'
			. '<p class="n4a-box">Log out of Nextcloud at this address (or clear the cookies of this address in your '
			. 'browser), then open Note4ALL from your Nextcloud' . ($link !== null ? ' (<a href="' . PageResponse::e($link) . '">'
			. PageResponse::e($link) . '</a>)' : '') . '. Use Nextcloud itself only at its usual address.</p>';
		return new PageResponse('n4a-notice-session', 'Nextcloud login found on the notes address', $body, Http::STATUS_CONFLICT);
	}

	/**
	 * Service worker for addresses that no longer serve the web app (the Nextcloud address once a notes address is
	 * set, or with neither): a worker the web app registered there earlier (shared origin) replaces itself with this
	 * one, which deletes the web app's cache, unregisters and reloads its pages.
	 */
	private function retiredWorker(): Response {
		$js = "// Note4ALL: the web app is no longer served at this address; this worker removes itself and its cache.\n"
			. "self.addEventListener('install', () => self.skipWaiting());\n"
			. "self.addEventListener('activate', e => e.waitUntil((async () => {\n"
			. "\tawait caches.delete('v1');\n"
			. "\tawait self.registration.unregister();\n"
			. "\tfor (const c of await self.clients.matchAll({ type: 'window' })) c.navigate(c.url);\n"
			. "})()));\n";
		return new WebAppFileResponse(null, 'text/javascript; charset=utf-8', false, $js,
			WebAppFileResponse::policy($this->origins->base()), 200, true);
	}

	/** The user the web app runs for at this address, or a response that replaces the web app. */
	private function webUser(): IUser|Response {
		if ($this->origins->onNotes()) {
			if ($this->userSession->isLoggedIn()) {
				return self::sessionNotice($this->origins->main(), $this->origins);
			}
			$uid = $this->tokens->user((string)HandoverController::cookieToken($this->request), (string)$this->origins->notes());
			$user = $uid !== null ? $this->userManager->get($uid) : null;
			return $user !== null && $user->isEnabled() ? $user : $this->openNotice();
		}
		$user = $this->userSession->getUser();
		return match ($this->origins->mode()) {
			'shared' => $user ?? $this->toLogin(),
			'notes' => new RedirectResponse($this->urlGenerator->linkToRoute('note4all.page.index')),
			default => $this->setupNotice($user, Http::STATUS_FORBIDDEN),
		};
	}

	/**
	 * A file of the web app (index.html for the folder itself). Every answer carries the app's policy.
	 * The files are stored compressed under names no web server serves as a page or script
	 * (patches/pack-webapp.sh); only files in the build's list are served, so no path leads elsewhere.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function asset(string $path = ''): Response {
		$csp = WebAppFileResponse::policy($this->origins->base());
		$rel = $path === '' ? 'index.html' : $path;
		// The web app's files are the published build, the same for everyone; only the entry page carries the
		// user's config. On the notes address they are served without a Nextcloud login (there is none there), on the
		// Nextcloud address only with the shared-origin opt-in and a Nextcloud login.
		$user = null;
		if (!$this->origins->webApp()) {
			// Switched off: a service worker the web app registered here earlier removes itself (its cache only, never
			// the web app's database in the browser), the page itself says why, nothing else is served.
			return $rel === 'serviceWorker.bundle.js' ? $this->retiredWorker()
				: ($rel === 'index.html' ? $this->webAppOffNotice($this->origins->onNotes() ? null : $this->userSession->getUser(), Http::STATUS_FORBIDDEN)
				: WebAppFileResponse::notFound($csp));
		}
		if (!$this->origins->onNotes()) {
			if ($this->origins->mode() !== 'shared') {
				return $rel === 'serviceWorker.bundle.js' ? $this->retiredWorker()
					: ($rel === 'index.html' ? $this->webUser() : WebAppFileResponse::notFound($csp));
			}
			$user = $this->webUser();
			if ($user instanceof Response) {
				return $user;
			}
		} elseif ($rel === 'index.html') {
			$user = $this->webUser();
			if ($user instanceof Response) {
				return $user;
			}
		}
		if ($rel === 'nd/bridge.js') {
			return new WebAppFileResponse(self::bridge(), 'text/javascript; charset=utf-8', false, null, $csp);
		}
		$files = self::files();
		if (!isset($files[$rel]) || !is_file(self::stored($rel))) {
			return WebAppFileResponse::notFound($csp);
		}
		[, $mime, $size] = $files[$rel];
		if ($rel === 'index.html' && $user instanceof IUser) {
			return new WebAppFileResponse(null, $mime, false, $this->withBridge(self::read($rel), $user), $csp);
		}
		$pages = str_starts_with($mime, 'text/html') || $rel === 'serviceWorker.bundle.js' ? $this->pagePolicies($files) : [];
		if (isset($pages[$rel])) {
			// The frame document under its versioned URL (?v=<first 16 hex digits of its SHA-256>, set by the build in
			// the app's bundle) never changes: cached for good, so the browser has it offline (the service worker does
			// not answer sandboxed frames).
			$versioned = $rel === WebAppFileResponse::FRAME
				&& $this->request->getParam('v') === substr(bin2hex((string)base64_decode($files[$rel][0])), 0, 16);
			$response = new WebAppFileResponse(null, $mime, $versioned, self::read($rel), $pages[$rel]);
			if ($rel === WebAppFileResponse::FRAME) {
				// The frame is embedded in the cross-origin isolated app; as a sandboxed (opaque) document the app's
				// service worker does not answer for it, so the server sends the embedder policy itself.
				$response->addHeader('Cross-Origin-Embedder-Policy', 'require-corp');
			}
			return $response;
		}
		if ($rel === 'serviceWorker.bundle.js') {
			// The service worker puts the app's policy on every answer it gives and serves from its cache only
			// files of this list whose content has the listed hash.
			$list = [];
			foreach ($files as $f => [$sha, $type]) {
				$list[$f] = [$sha, $type];
			}
			$list['nd/bridge.js'] = [base64_encode(hash_file('sha256', self::bridge(), true)), 'text/javascript; charset=utf-8'];
			$sw = 'self.N4A_CSP = ' . json_encode($csp, JSON_UNESCAPED_SLASHES) . ";\n"
				. 'self.N4A_CSP_PAGES = ' . json_encode((object)$pages, JSON_UNESCAPED_SLASHES) . ";\n"
				. 'self.N4A_FILES = ' . json_encode($list, JSON_UNESCAPED_SLASHES) . ";\n" . self::KEEP_RUNNING . self::read($rel);
			return new WebAppFileResponse(null, $mime, false, $sw, $csp, 200, true);
		}
		// Files with a content hash in their name never change.
		$immutable = (bool)preg_match('/(^|\/)[0-9a-f]{20}\.[a-z0-9]+$/', $rel);
		$worker = in_array($rel, WebAppFileResponse::WORKERS, true);
		$stream = fopen('compress.zlib://' . self::stored($rel), 'rb');
		if ($stream === false) {
			return WebAppFileResponse::notFound($csp);
		}
		return (new WebAppFileResponse(null, $mime, $immutable, null, $csp, 200, $worker))->withStream($stream, (int)$size);
	}

	/**
	 * Page side of the service worker script (the page loads the same file): the web app reloads itself as soon as
	 * a new service worker is found ("updatefound"), which after every app update happened while the app was
	 * starting or syncing; the reload then hung (navigation never committed, or the app stayed at "Loading" with its
	 * database still held by the page before; update test on NC 33/34, 0.1.2 and 0.1.3). A page that already runs
	 * cross-origin isolated under a service worker does not need that reload (the new worker takes over by itself,
	 * skipWaiting and clients.claim): it keeps running, the next start uses the new version. Pages without a
	 * controlling worker or isolation still reload as before.
	 */
	private const KEEP_RUNNING = "if (typeof window !== 'undefined' && window.ServiceWorkerRegistration && navigator.serviceWorker.controller"
		. " && window.crossOriginIsolated) { const add = ServiceWorkerRegistration.prototype.addEventListener;"
		. " ServiceWorkerRegistration.prototype.addEventListener = function (type, ...rest) {"
		. " if (type === 'updatefound') { console.log('Note4ALL: new service worker found, the running app keeps running'); return; }"
		. " return add.call(this, type, ...rest); }; }\n";

	/** Any other path or method of the app: not found / not allowed, with the app's policy (not Nextcloud's error page). */
	#[PublicPage]
	#[NoCSRFRequired]
	public function notFound(string $path = ''): Response {
		return WebAppFileResponse::notFound(WebAppFileResponse::policy($this->origins->base()));
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function notAllowed(): Response {
		return new WebAppFileResponse(null, 'text/plain; charset=utf-8', false, "Method not allowed\n",
			WebAppFileResponse::policy($this->origins->base()), Http::STATUS_METHOD_NOT_ALLOWED);
	}

	/**
	 * Pages of the build with a policy of their own (path => policy): the frame document (framePolicy()) and pages
	 * with inline scripts, which get the app's policy plus the hashes of exactly these scripts.
	 * @param array<string, array{0: string, 1: string, 2: int}> $files
	 * @return array<string, string>
	 */
	private function pagePolicies(array $files): array {
		$pages = [];
		foreach ($files as $f => [, $type]) {
			if ($f === WebAppFileResponse::FRAME) {
				$pages[$f] = WebAppFileResponse::framePolicy($this->origins->base());
			} elseif ($f !== 'index.html' && str_starts_with($type, 'text/html')
				&& preg_match_all('#<script>(.*?)</script>#s', self::read($f), $m) > 0) {
				$pages[$f] = WebAppFileResponse::policy($this->origins->base(),
					array_map(fn ($js) => 'sha256-' . base64_encode(hash('sha256', $js, true)), $m[1]));
			}
		}
		ksort($pages);
		return $pages;
	}

	private static function bridge(): string {
		return __DIR__ . '/../../bridge/bridge.js';
	}

	/** Stored name of a web app file: "." in the file name becomes "~", plus ".n4a" (patches/pack-webapp.sh). */
	private static function stored(string $rel): string {
		$dir = dirname($rel);
		return __DIR__ . '/../../webapp/' . ($dir === '.' ? '' : $dir . '/') . str_replace('.', '~', basename($rel)) . '.n4a';
	}

	private static function read(string $rel): string {
		return (string)gzdecode((string)file_get_contents(self::stored($rel)));
	}

	/** @return array<string, array{0: string, 1: string, 2: int}> */
	private static function files(): array {
		$f = __DIR__ . '/../../webapp/' . str_replace('.', '~', self::LIST) . '.n4a';
		$list = is_file($f) ? json_decode((string)gzdecode((string)file_get_contents($f)), true) : null;
		return is_array($list) ? $list : [];
	}

	/**
	 * Fills in the config for the bridge (the build put the empty config element and the bridge script into the page).
	 * The sync target stays Nextcloud's usual WebDAV URL of the sync folder, on the address the web app runs on; the
	 * bridge sends those requests to the passthrough. No token, no CSRF token: on the notes address the login is an
	 * HttpOnly cookie, on the shared origin the Nextcloud session; the passthrough wants its own header (DavController).
	 */
	private function withBridge(string $html, IUser $user): string {
		$base = $this->origins->base();
		$config = [
			'user' => $user->getUID(),
			'davRoot' => $base . '/remote.php/dav/',
			'davUrl' => $base . '/remote.php/dav/files/' . rawurlencode($user->getUID()) . '/Joplin',
			'passUrl' => $this->origins->app('dav/'),
		];
		if (!$this->origins->onNotes()) {
			$config['shared'] = true; // the bridge shows the warning
			// In the user's language (l10n/); the bridge falls back to English without it.
			$config['warning'] = $this->l->t('Note4ALL runs on the Nextcloud address itself (set by your admin). Weaker isolation: a flaw in the notes app could reach your whole Nextcloud account. Ask your admin for a notes address.');
		} else {
			// Every online start goes through the hand-over from here (the bridge), which sets the login cookie again.
			$main = $this->origins->main();
			if ($main !== null) {
				$config['entry'] = $this->origins->app('', $main);
			}
		}
		$meta = '<meta name="nd-config" content="' . htmlspecialchars(json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES) . '"/>';
		$pos = strpos($html, '<meta name="nd-config" content=""/>');
		return $pos === false ? $html : substr_replace($html, $meta, $pos, strlen('<meta name="nd-config" content=""/>'));
	}
}
