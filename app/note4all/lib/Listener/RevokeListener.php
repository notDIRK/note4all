<?php

declare(strict_types=1);

namespace OCA\Note4All\Listener;

use OCA\Note4All\Service\Tokens;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Authentication\Events\TokenInvalidatedEvent;
use OCP\User\Events\PasswordUpdatedEvent;
use OCP\User\Events\UserChangedEvent;
use OCP\User\Events\UserDeletedEvent;

/** @template-implements IEventListener<Event> */
class RevokeListener implements IEventListener {
	public function __construct(
		private Tokens $tokens,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof TokenInvalidatedEvent) {
			// The Nextcloud login a notes login came from ended (logout, session or device revoked).
			$this->tokens->revokeParent($event->getToken()->getId());
		} elseif ($event instanceof PasswordUpdatedEvent || $event instanceof UserDeletedEvent) {
			$this->tokens->revokeUser($event->getUser()->getUID());
		} elseif ($event instanceof UserChangedEvent && $event->getFeature() === 'enabled' && !$event->getValue()) {
			$this->tokens->revokeUser($event->getUser()->getUID());
		}
	}
}
