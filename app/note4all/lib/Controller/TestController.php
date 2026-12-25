<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Service\TestGate;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Test features of the online view (D-c8a), routes below /online/api/test/. Every method passes TestGate first
 * (tests/online/check-testgate.py). No test feature yet: ping only shows that the gate is open (for the checks).
 */
class TestController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private TestGate $gate,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage] // the gate answers 404 without login (not Nextcloud's login redirect)
	#[NoCSRFRequired] // GET, changes nothing
	public function ping(): Response {
		$user = $this->gate->user();
		if ($user instanceof Response) {
			return $user;
		}
		return OnlineResponse::json(['ok' => true]);
	}
}
