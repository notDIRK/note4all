<?php

declare(strict_types=1);

namespace OCA\Note4All\AppInfo;

use OCA\Note4All\Listener\LoginListener;
use OCA\Note4All\Listener\NavigationListener;
use OCA\Note4All\Listener\OnlineCleanupListener;
use OCA\Note4All\Listener\RevokeListener;
use OCA\Note4All\Listener\ShareCleanupListener;
use OCP\Authentication\Events\TokenInvalidatedEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use OCP\User\Events\BeforeUserLoggedInEvent;
use OCP\User\Events\PasswordUpdatedEvent;
use OCP\User\Events\PostLoginEvent;
use OCP\User\Events\UserChangedEvent;
use OCP\User\Events\UserDeletedEvent;
use OCP\User\Events\UserLoggedInWithCookieEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'note4all';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		// The notes-address logins of a user end with a password change, when the user is deleted or disabled.
		$context->registerEventListener(PasswordUpdatedEvent::class, RevokeListener::class);
		$context->registerEventListener(UserDeletedEvent::class, RevokeListener::class);
		// The online view's index of a deleted user goes with the user.
		$context->registerEventListener(UserDeletedEvent::class, OnlineCleanupListener::class);
		// ... and so do the user's shared links.
		$context->registerEventListener(UserDeletedEvent::class, ShareCleanupListener::class);
		$context->registerEventListener(UserChangedEvent::class, RevokeListener::class);
		// ... and with the Nextcloud login they were opened from (logout, session or device revoked).
		$context->registerEventListener(TokenInvalidatedEvent::class, RevokeListener::class);
		// No Nextcloud login on the notes address.
		$context->registerEventListener(BeforeUserLoggedInEvent::class, LoginListener::class);
		$context->registerEventListener(PostLoginEvent::class, LoginListener::class);
		$context->registerEventListener(UserLoggedInWithCookieEvent::class, LoginListener::class);
		// The Nextcloud menu (0.6): one entry, the online view; the web app's only while the admin switched it on.
		$context->registerEventListener(LoadAdditionalEntriesEvent::class, NavigationListener::class);
	}

	public function boot(IBootContext $context): void {
	}
}
