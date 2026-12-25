<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Online\Theme;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;

/**
 * The two fonts of the online view and the shared pages (0.5, notDIRK style): files of the app (fonts/, SIL OFL 1.1),
 * the same for everyone, no user data. Also on the notes address, where the pages of shared links are; the pages'
 * policies allow exactly this route as font-src. The route allows only the two names. Cached for a week (not for
 * longer: an update may bring a new file under the same name).
 */
class FontController extends Controller {
	#[PublicPage]
	#[NoCSRFRequired]
	public function font(string $name): Response {
		$data = in_array($name, Theme::FONTS, true) ? (string)@file_get_contents(__DIR__ . '/../../fonts/' . $name) : '';
		return $data === '' ? OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found')
			: (new OnlineResponse($data, 'font/woff2', "default-src 'none'; frame-ancestors 'none'; sandbox"))->cacheable(7 * 86400);
	}
}
