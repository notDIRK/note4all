<?php

declare(strict_types=1);

namespace OCA\Note4All\Migration;

use OCA\Note4All\Online\IndexStore;
use OCA\Note4All\Service\ShareCache;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Uninstall step (Nextcloud runs it when the app is disabled, also as the first step of removing it): removes the online
 * view's data of all users from the app's app data (indexes with note titles, note texts of the full-text search,
 * lock heartbeats) and the cleaned copies of pictures of shared links (ShareCache). Nothing in the users' files. Enabled again, the online view builds its index anew.
 */
class RemoveOnlineData implements IRepairStep {
	public function __construct(
		private IndexStore $store,
		private ShareCache $cache,
	) {
	}

	public function getName(): string {
		return 'Remove the Note4ALL online view index (app data)';
	}

	public function run(IOutput $output): void {
		$this->store->deleteAll();
		$this->cache->deleteAll(); // cleaned copies of shared links' pictures: made again when needed
	}
}
