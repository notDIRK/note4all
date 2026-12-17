<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * Storage of the online view's index: one gzip'd file per user in the app's own app data
 * (`appdata_<instance>/note4all/online/<sha256(uid)>.idx`). The only class of the online view that writes, and it
 * has no access to users' files (only IAppData of this app).
 */
class IndexStore {
	private IAppData $appData;

	public function __construct(IAppDataFactory $appDataFactory) {
		$this->appData = $appDataFactory->get('note4all');
	}

	public function read(string $uid, int $version): ?array {
		try {
			$data = $this->dir()->getFile(self::file($uid))->getContent();
		} catch (NotFoundException $e) {
			return null;
		}
		$idx = @unserialize((string)@gzdecode($data), ['allowed_classes' => false]);
		return is_array($idx) && ($idx['v'] ?? 0) === $version ? $idx : null;
	}

	public function write(string $uid, array $index): void {
		$dir = $this->dir();
		$data = (string)gzencode(serialize($index), 1);
		try {
			$dir->getFile(self::file($uid))->putContent($data);
		} catch (NotFoundException $e) {
			$dir->newFile(self::file($uid), $data);
		}
	}

	private function dir(): ISimpleFolder {
		try {
			return $this->appData->getFolder('online');
		} catch (NotFoundException $e) {
			return $this->appData->newFolder('online');
		}
	}

	private static function file(string $uid): string {
		return hash('sha256', $uid) . '.idx';
	}
}
