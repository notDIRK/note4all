<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\PageResponse;
use OCA\Note4All\Service\Origins;
use OCA\Note4All\Service\Tokens;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Hand-over from the Nextcloud address to the notes address.
 *
 * The entry page on the Nextcloud address (PageController::index) posts a one-time code to redeem() on the notes
 * address; redeem() turns it into the web app's token there: a session cookie `__Host-n4a_session` (https:
 * Secure, Path=/, no Domain, HttpOnly, SameSite=Strict); `n4a_session` on http, which only test setups allow.
 *
 * Threat model (SECURITY.md):
 * - The code never appears in a URL (POST body), so not in history, logs or a Referer; it is 256 bit, valid 60 s,
 *   and used up by the first attempt to use it, also a failed one, so a code seen once is worthless. (No brute
 *   force throttle: guessing 256 bit is hopeless, and failed posts from other sites would only slow the user down.)
 * - The code is issued only on the configured Nextcloud address and bound to the notes address (redeem only there)
 *   and to that Nextcloud address: the browser's Origin header of the post must be exactly that address. Another
 *   site cannot make a browser redeem a code (login CSRF: the victim's notes app logged in to the attacker's
 *   account), and a script on the notes address cannot post one there itself (its Origin is the notes address).
 * - Planted login cookies of another account: the name `__Host-` cannot be set with a Domain or another path, and the
 *   server refuses requests that carry the name twice or under a name it would decode to it (cookieToken()). A script
 *   in the app can still replace the cookie after pushing it out of the cookie jar; the passthrough then refuses the
 *   other account (the app names its own), every online start of the app goes through this hand-over again (which
 *   sets the cookie anew; the done page leaves the mark the bridge looks for), and codes are issued only to browser
 *   sessions, not app passwords (PageController). Left (SECURITY.md): a script that runs can use such a cookie
 *   itself, and it can set the mark itself and reload: that tab then stays with the other account until it is closed
 *   (also a tab brought back by session restore after a browser restart, if the script set the mark again; a new
 *   tab or a browser start without session restore goes through the hand-over again).
 * - No token while the browser has a Nextcloud login on the notes address (it would share the web app's origin);
 *   Nextcloud logins on the notes address are canceled (LoginListener).
 * - The token is useless outside the notes address (bound there, checked on every use) and for anything but the
 *   sync passthrough; it ends with the Nextcloud login it was opened from (logout, session revoked or expired), with
 *   the browser session (session cookie), by revoke(), by a password change, by deleting or disabling the user,
 *   after 7 days unused and after 30 days in any case.
 */
class HandoverController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private Origins $origins,
		private Tokens $tokens,
		private IUserSession $userSession,
		private IUserManager $userManager,
		private IURLGenerator $urlGenerator,
	) {
		parent::__construct($appName, $request);
	}

	/** Name of the web app's login cookie on the notes address (http only in test setups). */
	public static function cookieName(IRequest $request): string {
		return $request->getServerProtocol() === 'https' ? '__Host-n4a_session' : 'n4a_session';
	}

	/**
	 * The web app's token from the request's cookies, or null. Read from the raw Cookie header, not from PHP's
	 * $_COOKIE: PHP keeps the first of two cookies of the same name and turns "." and " " in names into "_", so a
	 * cookie planted by another page (another path, Domain= from another host of the site, or a name like
	 * `n4a.session`) could choose the account. The token counts only if exactly one cookie has a name PHP would read
	 * as the cookie's name, and that one has exactly the name; otherwise the request has no token.
	 */
	public static function cookieToken(IRequest $request): ?string {
		$name = self::cookieName($request);
		$found = [];
		foreach (explode(';', (string)$request->getHeader('Cookie')) as $part) {
			$eq = strpos($part, '=');
			$raw = ltrim($eq === false ? $part : substr($part, 0, $eq));
			$php = strtr((string)preg_replace('/\[.*$/s', '', urldecode(rtrim($raw))), ' .', '__');
			if ($php === $name || rtrim($raw) === $name) {
				$found[] = [rtrim($raw), $eq === false ? '' : trim(substr($part, $eq + 1))];
			}
		}
		return count($found) === 1 && $found[0][0] === $name && $found[0][1] !== '' ? $found[0][1] : null;
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function redeem(): Response {
		// Taken out of the store first: whatever is checked below, the code cannot be used a second time.
		$code = $this->tokens->takeCode((string)$this->request->getParam('code', ''));
		$notes = $this->origins->notes();
		$main = $this->origins->main();
		$here = $this->origins->request();
		if (!$this->origins->webApp()) {
			return $this->failed(); // the admin switched the web app off (0.6): no new notes login
		}
		if ($code === null || $notes === null || $main === null || !$this->origins->onNotes()
			|| !hash_equals($code['origin'], $here) || !hash_equals($code['origin'], $notes)
			|| !hash_equals($code['issuer'], $main)
			|| !hash_equals($code['issuer'], (string)$this->request->getHeader('Origin'))) {
			return $this->failed();
		}
		if ($this->userSession->isLoggedIn()) {
			return PageController::sessionNotice($this->origins->main(), $this->origins);
		}
		$user = $this->userManager->get($code['uid']);
		if ($user === null || !$user->isEnabled()) {
			return $this->failed();
		}
		$token = $this->tokens->issueToken($user->getUID(), $notes, $code['parent']);
		if ($token === null) {
			return PageController::busyNotice($this->origins, $this->urlGenerator, 'Too many sign-ins of the notes app',
				'<p>Your account has many recent sign-ins of the notes app, so no new one was added (the others stay '
				. 'signed in). Wait a day, or end them all under Personal settings → Security → Note4ALL → Sign out everywhere.</p>');
		}
		// A session cookie (ends with the browser session; the token ends with the Nextcloud login, too). Path=/ for
		// the __Host- prefix, also with a web root: the notes address serves only the notes app.
		setcookie(self::cookieName($this->request), $token, [
			'path' => '/',
			'secure' => $this->request->getServerProtocol() === 'https',
			'httponly' => true,
			'samesite' => 'Strict',
		]);
		// Go on with a navigation of the notes address itself: the redirect of a cross-site post would not carry the
		// SameSite=Strict cookie to the web app's page.
		$web = $this->origins->app('web/');
		return new PageResponse('n4a-handover-done', 'Note4ALL',
			'<p><a id="n4a-go" href="' . PageResponse::e($web) . '">Open your notes</a></p>', Http::STATUS_OK,
			// The mark tells the bridge that this start came through the hand-over (it takes it once).
			'try { sessionStorage.setItem("n4a-fresh", "1"); } catch (e) {} location.replace(' . json_encode($web, JSON_UNESCAPED_SLASHES) . ')');
	}

	private function failed(): Response {
		$main = $this->origins->main();
		$link = $main !== null ? $this->origins->app('', $main) : null;
		return new PageResponse('n4a-handover-failed', 'This link has expired',
			'<p>The hand-over to the notes address has expired or was already used.</p>'
			. ($link !== null ? '<p><a href="' . PageResponse::e($link) . '">Open Note4ALL from your Nextcloud again</a></p>' : ''),
			Http::STATUS_FORBIDDEN);
	}

	/** "Sign out everywhere": ends all notes-address logins of the user (personal settings, Nextcloud login + CSRF token). */
	#[NoAdminRequired]
	public function revoke(): Response {
		$user = $this->userSession->getUser();
		if ($user !== null && !$this->origins->onNotes()) {
			$this->tokens->revokeUser($user->getUID());
		}
		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.PersonalSettings.index', ['section' => 'security']) . '?n4a=revoked');
	}
}
