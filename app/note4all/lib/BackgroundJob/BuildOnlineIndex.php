<?php

declare(strict_types=1);

namespace OCA\Note4All\BackgroundJob;

use OCA\Note4All\Online\Index;
use OCA\Note4All\Service\OnlineSettings;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserManager;

/**
 * Builds a user's online view index in the background (queued when the page finds the index incomplete), in steps
 * of a few seconds, each stored, so the page can show the progress and continue where the job stopped. A run ends
 * after 5 minutes at the latest, within half of PHP's max_execution_time (web/AJAX cron), and queues the job again
 * if the index is not complete yet. Reads the
 * user's sync folder only through Index (read only); writes only the index in the app's app data.
 */
class BuildOnlineIndex extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private Index $index,
		private IUserManager $users,
		private IJobList $jobs,
	) {
		parent::__construct($time);
	}

	protected function run($argument): void {
		$uid = is_array($argument) ? (string)($argument['uid'] ?? '') : '';
		if ($uid === '' || !$this->users->userExists($uid)) {
			return;
		}
		$start = microtime(true);
		$seconds = OnlineSettings::jobSeconds((int)ini_get('max_execution_time'));
		while (microtime(true) - $start < $seconds) {
			$this->index->reset();
			$idx = $this->index->load($uid, 3.0);
			if ($idx === null || $idx['complete'] || ($this->index->stats['busy'] ?? 0)) {
				return; // done, no sync folder, or a request is working on it right now
			}
		}
		// Not done within this run (very large collection, slow file locking): continue in the next cron run.
		$this->jobs->add(self::class, ['uid' => $uid]);
	}
}
