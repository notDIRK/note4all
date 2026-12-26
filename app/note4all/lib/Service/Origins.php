<?php

declare(strict_types=1);

namespace OCA\Note4All\Service;

use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Where the web app runs.
 *
 * - Notes address (`notes_origin`, e.g. https://notes.example.com): a second name of this Nextcloud, used only for
 *   the web app. The web app runs there with its own login (Tokens), never with the Nextcloud session; on the
 *   Nextcloud address the app only hands the user over. This is the safe setup.
 * - Shared origin (`shared_origin` = yes, admin opt-in): no notes address; the web app runs on the Nextcloud address
 *   with the Nextcloud session, with a visible warning (weaker isolation, README "Security").
 * - Neither: the web app does not start; a notice tells the admin how to set it up.
 *
 * Config (also by occ): `occ config:app:set note4all notes_origin --value=https://notes.example.com`,
 * `occ config:app:set note4all shared_origin --value=yes`. `main_origin` (the Nextcloud address: the only one that
 * hands users over, and the way back from the notes address) is written by the admin page.
 *
 * The notes address must be https (its login cookie is then `__Host-`: Secure, Path=/, no Domain, so no other page
 * can plant one of the same name). `test_insecure` = yes (occ only, for test setups) also accepts an http notes
 * address and a Nextcloud address on localhost / 127.0.0.1.
 *
 * The Joplin web app itself is off unless the admin switches it on (`webapp_enabled` = yes, admin page; 0.6): the
 * Nextcloud menu then gets its entry, and its pages, the hand-over and the sync passthrough answer. Off, only the
 * online view and the shared links run (they do not need the web app; shared links keep their notes address).
 */
class Origins {
	public const APP = 'note4all';
	public const NOTES = 'notes_origin';
	public const SHARED = 'shared_origin';
	public const MAIN = 'main_origin';
	public const TEST_INSECURE = 'test_insecure';
	public const WEBAPP = 'webapp_enabled';
	/** 'pending' after an update from before 0.6 (Migration\WebAppNotice): admins see once how to switch it on. */
	public const WEBAPP_NOTICE = 'webapp_notice';

	public function __construct(
		private IAppConfig $config,
		private IRequest $request,
		private IURLGenerator $urls,
	) {
	}

	/**
	 * scheme://host[:port] in lower case, without default port and without anything after the host; null if $url is
	 * not such an http(s) address (paths, user info, query, IPv6 and other schemes are refused).
	 */
	public static function normalize(string $url): ?string {
		$url = strtolower(trim($url));
		$label = '[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?';
		if (!preg_match('#^(https?)://(' . $label . '(\.' . $label . ')*)(:([0-9]{1,5}))?/?\z#', $url, $m)) {
			return null;
		}
		$port = $m[7] ?? '';
		if ($port !== '' && ((int)$port < 1 || (int)$port > 65535)) {
			return null;
		}
		if (($m[1] === 'http' && $port === '80') || ($m[1] === 'https' && $port === '443')) {
			$port = '';
		}
		return $m[1] . '://' . $m[2] . ($port === '' ? '' : ':' . (int)$port);
	}

	/** Test setups only (occ): http notes address and a Nextcloud address on localhost allowed. */
	public function testInsecure(): bool {
		return $this->config->getValueString(self::APP, self::TEST_INSECURE, '') === 'yes';
	}

	/** The notes address as configured (valid or not), '' if none. */
	public function notesConfigured(): string {
		return $this->config->getValueString(self::APP, self::NOTES, '');
	}

	/** The admin switched the Joplin web app on (default off since 0.6). */
	public function webApp(): bool {
		return $this->config->getValueString(self::APP, self::WEBAPP, '') === 'yes';
	}

	/** The configured notes address, or null (not set, not valid, or http without the test switch). */
	public function notes(): ?string {
		$v = $this->config->getValueString(self::APP, self::NOTES, '');
		$n = $v === '' ? null : self::normalize($v);
		return $n !== null && (str_starts_with($n, 'https://') || $this->testInsecure()) ? $n : null;
	}

	/** Shared origin allowed by the admin (only counts without a notes address). */
	public function sharedOptIn(): bool {
		return in_array(strtolower($this->config->getValueString(self::APP, self::SHARED, '')), ['yes', '1', 'true'], true);
	}

	/**
	 * The Nextcloud address users come from, or null: the only address that hands users over to the notes address
	 * (other names of this Nextcloud, e.g. localhost, do not), and the way back from it. localhost / 127.0.0.1 only
	 * with the test switch.
	 */
	public function main(): ?string {
		$v = $this->config->getValueString(self::APP, self::MAIN, '');
		$m = $v === '' ? null : self::normalize($v);
		return $m !== null && (!self::local($m) || $this->testInsecure()) ? $m : null;
	}

	/** localhost, *.localhost or a loopback address. */
	public static function local(string $origin): bool {
		$host = (string)parse_url($origin, PHP_URL_HOST);
		return $host === 'localhost' || str_ends_with($host, '.localhost') || str_starts_with($host, '127.');
	}

	/**
	 * 'notes' (notes address set), 'shared' (opt-in) or 'off'. A configured notes address that cannot be used
	 * (e.g. http) means 'off', never a silent fall back to the shared origin.
	 */
	public function mode(): string {
		if ($this->notesConfigured() !== '') {
			return $this->notes() !== null ? 'notes' : 'off';
		}
		return $this->sharedOptIn() ? 'shared' : 'off';
	}

	/** Origin of this request as the browser sees it (the Host header, or the forwarded host from a trusted proxy). */
	public function request(): string {
		$o = self::normalize($this->request->getServerProtocol() . '://' . $this->request->getInsecureServerHost());
		return $o ?? '';
	}

	/** This request came in on the notes address. */
	public function onNotes(): bool {
		$n = $this->notes();
		return $n !== null && $this->request() === $n;
	}

	/** Web root of this Nextcloud ('' or '/path'). */
	public function webroot(): string {
		return rtrim($this->urls->getWebroot(), '/');
	}

	/**
	 * Base of all URLs the app puts into its pages and policies (origin + web root, no trailing slash): the notes
	 * address on the notes address, otherwise what Nextcloud generates for this request.
	 */
	public function base(): string {
		return $this->onNotes() ? $this->notes() . $this->webroot() : rtrim($this->urls->getAbsoluteURL('/'), '/');
	}

	/** Absolute URL of an app path below base(), with index.php (always routed, also without pretty URLs). */
	public function app(string $path, ?string $origin = null): string {
		return ($origin !== null ? $origin . $this->webroot() : $this->base()) . '/index.php/apps/note4all/' . ltrim($path, '/');
	}

	/**
	 * Public URL of a shared link (0.3): on the notes address if there is one (F3: an origin without Nextcloud
	 * cookies), else on the Nextcloud address users come from, else on this request's address.
	 */
	public function share(string $token): string {
		$origin = $this->mode() === 'notes' ? $this->notes() : $this->main();
		return $this->app('s/' . $token, $origin);
	}

	/** Same site (scheme + registrable domain, approximated by the last two labels), for the admin page's hint. */
	public static function sameSite(string $a, string $b): bool {
		$site = function (string $o): string {
			$p = parse_url($o);
			$host = (string)($p['host'] ?? '');
			if (preg_match('/^[0-9.]+\z/', $host)) {
				return ($p['scheme'] ?? '') . '://' . $host;
			}
			$labels = explode('.', $host);
			return ($p['scheme'] ?? '') . '://' . implode('.', array_slice($labels, -2));
		};
		return $site($a) === $site($b);
	}
}
