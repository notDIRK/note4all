<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\WebAppFileResponse;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\NotFoundResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Util;

class PageController extends Controller {
	private const TYPES = [
		'html' => 'text/html; charset=utf-8',
		'js' => 'text/javascript; charset=utf-8',
		'css' => 'text/css; charset=utf-8',
		'json' => 'application/json',
		'wasm' => 'application/wasm',
		'svg' => 'image/svg+xml',
		'png' => 'image/png',
		'ttf' => 'font/ttf',
		'woff' => 'font/woff',
		'woff2' => 'font/woff2',
		'txt' => 'text/plain; charset=utf-8',
	];

	public function __construct(
		string $appName,
		IRequest $request,
		private IURLGenerator $urlGenerator,
		private IUserSession $userSession,
	) {
		parent::__construct($appName, $request);
	}

	/** Entry from the navigation: the web app needs a trailing slash for its relative paths. */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): RedirectResponse {
		return new RedirectResponse(rtrim($this->urlGenerator->linkToRoute('note4all.page.asset', ['path' => '']), '/') . '/');
	}

	/** A file of the web app (index.html for the folder itself). */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function asset(string $path = ''): Response {
		$rel = $path === '' ? 'index.html' : $path;
		// Our own files live outside the downloaded web app.
		$root = str_starts_with($rel, 'nd/') ? realpath(__DIR__ . '/../../bridge') : realpath(__DIR__ . '/../../webapp');
		if (str_starts_with($rel, 'nd/')) {
			$rel = substr($rel, 3);
		}
		$file = $root === false ? false : realpath($root . '/' . $rel);
		if ($file === false || !str_starts_with($file, $root . '/') || !is_file($file)) {
			return new NotFoundResponse();
		}
		$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
		if (!isset(self::TYPES[$ext])) {
			return new NotFoundResponse();
		}
		// Files with a content hash in their name never change.
		$immutable = (bool)preg_match('/(^|\/)[0-9a-f]{20}\.[a-z0-9]+$/', $rel);
		if ($path === '' || $path === 'index.html') {
			return new WebAppFileResponse(null, self::TYPES['html'], false, $this->withBridge((string)file_get_contents($file)));
		}
		return new WebAppFileResponse($file, self::TYPES[$ext], $immutable);
	}

	/** Puts the config for the bridge and the bridge script in front of the web app's own scripts. */
	private function withBridge(string $html): string {
		$uid = $this->userSession->getUser()?->getUID() ?? '';
		$config = [
			'user' => $uid,
			'davRoot' => $this->urlGenerator->getAbsoluteURL('/remote.php/dav/'),
			'davUrl' => $this->urlGenerator->getAbsoluteURL('/remote.php/dav/files/' . rawurlencode($uid) . '/Joplin'),
			'token' => Util::callRegister(),
			'tokenUrl' => $this->urlGenerator->linkToRoute('core.CSRFToken.index'),
		];
		$tags = '<meta name="nd-config" content="' . htmlspecialchars(json_encode($config, JSON_UNESCAPED_SLASHES), ENT_QUOTES) . '"/>'
			. "\n\t\t<script src=\"./nd/bridge.js\"></script>\n\t\t";
		return preg_replace('/<script /', $tags . '<script ', $html, 1) ?? $html;
	}
}
