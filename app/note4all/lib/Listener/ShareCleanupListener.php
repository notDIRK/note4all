<?php

declare(strict_types=1);

namespace OCA\Note4All\Listener;

use OCA\Note4All\Service\Shares;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/**
 * The shared links of a deleted user are deleted with the user (0.3).
 * @template-implements IEventListener<Event>
 */
class ShareCleanupListener implements IEventListener {
	public function __construct(
		private Shares $shares,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->shares->deleteForUser($event->getUser()->getUID());
		}
	}
}
