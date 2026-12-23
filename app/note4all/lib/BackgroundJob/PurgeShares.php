<?php

declare(strict_types=1);

namespace OCA\Note4All\BackgroundJob;

use OCA\Note4All\Service\Shares;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Once a day: deletes shared links that ended more than 30 days ago (Shares::PURGE_AFTER; until then the owner's list
 * shows them as expired and they can be extended). Only the app's table; no file.
 */
class PurgeShares extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private Shares $shares,
	) {
		parent::__construct($time);
		$this->setInterval(24 * 3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$this->shares->purgeExpired();
	}
}
