<?php

declare(strict_types=1);

namespace OCA\Note4All\Settings;

use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

/** Personal settings > Note4ALL (the online view's sync folder). */
class PersonalSection implements IIconSection {
	public function __construct(
		private IURLGenerator $urls,
	) {
	}

	public function getID(): string {
		return 'note4all';
	}

	public function getName(): string {
		return 'Note4ALL';
	}

	public function getPriority(): int {
		return 80;
	}

	public function getIcon(): string {
		return $this->urls->imagePath('note4all', 'app-dark.svg');
	}
}
