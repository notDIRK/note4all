<?php

declare(strict_types=1);

namespace OCA\Note4All\Migration;

use OCA\Note4All\Service\Origins;
use OCP\IConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * 0.6: the Joplin web app is behind an admin switch, off by default (also after an update). An update from a version
 * before 0.6 marks that admins are shown once how to switch it on again (online view, OnlineController). Runs after
 * the migrations of an update only (Nextcloud does not run post-migration steps on a new installation, so a new
 * installation shows no hint); the installed version is still the old one here. Marks it only once, never again
 * after the mark is gone or done. Touches no user file, changes no setting of the web app.
 */
class WebAppNotice implements IRepairStep {
	public function __construct(
		private IConfig $config,
	) {
	}

	public function getName(): string {
		return 'Note4ALL: hint for admins how to switch the Joplin web app on';
	}

	public function run(IOutput $output): void {
		$before = (string)$this->config->getAppValue(Origins::APP, 'installed_version', '');
		if ($before === '' || version_compare($before, '0.6.0', '>=')
			|| $this->config->getAppValue(Origins::APP, Origins::WEBAPP_NOTICE, '') !== ''
			|| $this->config->getAppValue(Origins::APP, Origins::WEBAPP, '') === 'yes') {
			return;
		}
		$this->config->setAppValue(Origins::APP, Origins::WEBAPP_NOTICE, 'pending');
		$output->info('Note4ALL: the Joplin web app is now off by default; admins see how to switch it on (Administration settings → Note4ALL).');
	}
}
