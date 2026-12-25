<?php

declare(strict_types=1);

namespace OCA\Note4All\Service;

use OCA\Note4All\Http\OnlineResponse;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * The gate of every test feature (D-c8a): a test route starts with `$user = $this->gate->user(); if ($user instanceof
 * Response) return $user;`. Closed, it answers 404 as if the route did not exist (no hint that a test feature is
 * there): on the notes address, without login, unless the admin allows test features and the user opted in. Open, it
 * also requires the online view's own header and the same origin (like the other online APIs). Test features that
 * write go through the same safeguards as the finished ones (NoteWriter: version check, read back, never overwrite).
 * tests/online/check-testgate.py checks that every test route passes this gate first; check-edit.py that it is closed.
 */
class TestGate {
	public function __construct(
		private IUserSession $userSession,
		private IRequest $request,
		private OnlineSettings $settings,
		private Origins $origins,
	) {
	}

	/** The user if the test features are open for them and this request, else the 404 (or 412/403) answer. */
	public function user(): IUser|OnlineResponse {
		$user = $this->userSession->getUser();
		if ($this->origins->onNotes() || $user === null || !$this->settings->testFeatures($user->getUID())) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if ($this->request->getHeader('X-Note4ALL') !== '1') {
			return OnlineResponse::text(Http::STATUS_PRECONDITION_FAILED, 'Header missing');
		}
		if (in_array($this->request->getHeader('Sec-Fetch-Site'), ['cross-site', 'same-site'], true)) {
			return OnlineResponse::text(Http::STATUS_FORBIDDEN, 'Cross-site request');
		}
		return $user;
	}
}
