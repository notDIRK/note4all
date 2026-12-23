<?php

declare(strict_types=1);

namespace OCA\Note4All\Migration;

use OCA\Note4All\Service\Shares;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Uninstall step (Nextcloud runs it when the app is disabled, also as the first step of removing it): deletes all
 * shared links (token hashes and ciphertexts, password hashes, counters). Nextcloud cannot tell disabling from
 * removing, so links do not survive disabling the app either. The empty table stays: Nextcloud has no step that
 * drops an app's tables and would not create it again on enabling.
 */
class RemoveShares implements IRepairStep {
	public function __construct(
		private Shares $shares,
	) {
	}

	public function getName(): string {
		return 'Remove the Note4ALL shared links';
	}

	public function run(IOutput $output): void {
		$this->shares->deleteAll();
	}
}
