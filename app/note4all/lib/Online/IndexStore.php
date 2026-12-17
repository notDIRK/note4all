<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

/**
 * Storage of the online view's index: one gzip'd file per user in the app's own app data
 * (`appdata_<instance>/note4all/online/<sha256(uid)>.idx`), the note texts for the full-text search beside it
 * (`<sha256(uid)>.txt`: lower-case plain text per note, capped; written under the same lock), and a lock per user so that only one process (a request
 * or the background job) builds or updates a user's index at a time. The only class of the online view that writes,
 * and it has no access to users' files (only IAppData of this app). The index of a deleted user is removed
 * (OnlineCleanupListener).
 */
class IndexStore {
	private IAppData $appData;

	public function __construct(
		IAppDataFactory $appDataFactory,
		private ILockingProvider $locks,
	) {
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

	/** The note texts of the user's index (id => text), [] if none or of another index version or folder. */
	public function readText(string $uid, int $version, int $folder): array {
		try {
			$data = $this->dir()->getFile(self::file($uid, 'txt'))->getContent();
		} catch (NotFoundException $e) {
			return [];
		}
		$t = @unserialize((string)@gzdecode($data), ['allowed_classes' => false]);
		return is_array($t) && ($t['v'] ?? 0) === $version && ($t['folder'] ?? 0) === $folder && is_array($t['t'] ?? null) ? $t['t'] : [];
	}

	public function writeText(string $uid, int $version, int $folder, array $texts): void {
		$dir = $this->dir();
		$data = (string)gzencode(serialize(['v' => $version, 'folder' => $folder, 't' => $texts]), 1);
		try {
			$dir->getFile(self::file($uid, 'txt'))->putContent($data);
		} catch (NotFoundException $e) {
			$dir->newFile(self::file($uid, 'txt'), $data);
		}
	}

	/** Removes the user's index and texts (user deleted, or the sync folder setting changed). */
	public function delete(string $uid): void {
		foreach (['idx', 'txt'] as $ext) {
			try {
				$this->dir()->getFile(self::file($uid, $ext))->delete();
			} catch (NotFoundException $e) {
			}
		}
	}

	/** Takes the user's build lock without waiting; false if another process holds it. */
	public function claim(string $uid): bool {
		try {
			$this->locks->acquireLock(self::lockKey($uid), ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL online index');
			return true;
		} catch (LockedException $e) {
			return false;
		}
	}

	public function release(string $uid): void {
		$this->locks->releaseLock(self::lockKey($uid), ILockingProvider::LOCK_EXCLUSIVE);
	}

	private function dir(): ISimpleFolder {
		try {
			return $this->appData->getFolder('online');
		} catch (NotFoundException $e) {
			return $this->appData->newFolder('online');
		}
	}

	private static function file(string $uid, string $ext = 'idx'): string {
		return hash('sha256', $uid) . '.' . $ext;
	}

	/** Lock key: at most 64 characters (oc_file_locks.key is varchar(64) on PostgreSQL and MySQL). */
	private static function lockKey(string $uid): string {
		return 'n4a-online/' . substr(hash('sha256', $uid), 0, 48);
	}
}
