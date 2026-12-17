<?php

declare(strict_types=1);

namespace OCA\Note4All\Listener;

use OCA\Note4All\BackgroundJob\BuildOnlineIndex;
use OCA\Note4All\Online\IndexStore;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/**
 * A deleted user's online view index (note titles, in the app's app data) is removed with the user, and a queued
 * index job for the user is dropped.
 * @template-implements IEventListener<Event>
 */
class OnlineCleanupListener implements IEventListener {
	public function __construct(
		private IndexStore $store,
		private IJobList $jobs,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$uid = $event->getUser()->getUID();
			$this->store->delete($uid);
			$this->jobs->remove(BuildOnlineIndex::class, ['uid' => $uid]);
		}
	}
}
