<?php

declare(strict_types=1);

namespace OCA\Note4All\Listener;

use OC\User\LoginException;
use OCA\Note4All\Service\Origins;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\User\Events\BeforeUserLoggedInEvent;
use OCP\User\Events\PostLoginEvent;
use OCP\User\Events\UserLoggedInWithCookieEvent;
use Sabre\DAV\Exception\NotAuthenticated;

/**
 * No Nextcloud login on the notes address (D-b83): the web app runs there, and a Nextcloud session in its origin
 * would give a script in it the whole account again. Every login there is stopped:
 * - before it happens (BeforeUserLoggedInEvent): login page, password on WebDAV/OCS, and single sign-on apps that log
 *   in through Nextcloud's Apache backend path (user_saml and others), which fire no PostLoginEvent;
 * - after it happened (PostLoginEvent: app passwords and other token logins; remember-me cookie).
 * WebDAV gets a plain 401 (Sabre's NotAuthenticated, not logged as an error); elsewhere Nextcloud answers its "login
 * canceled" error (401).
 *
 * @template-implements IEventListener<Event>
 */
class LoginListener implements IEventListener {
	public function __construct(
		private Origins $origins,
		private IUserSession $userSession,
		private IRequest $request,
	) {
	}

	public function handle(Event $event): void {
		if (!$this->origins->onNotes()) {
			return;
		}
		if ($event instanceof UserLoggedInWithCookieEvent) {
			$this->userSession->logout();
			return;
		}
		if ($event instanceof BeforeUserLoggedInEvent) {
			// (The Apache backend path has set the user already.)
			$this->userSession->setUser(null);
			$this->cancel();
		}
		if ($event instanceof PostLoginEvent) {
			$this->userSession->logout();
			$this->cancel();
		}
	}

	private function cancel(): void {
		$message = 'No Nextcloud login on the notes address of Note4ALL';
		if (str_ends_with($this->request->getScriptName(), 'remote.php')) {
			throw new NotAuthenticated($message);
		}
		throw new LoginException($message);
	}
}
