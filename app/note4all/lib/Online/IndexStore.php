<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCA\Note4All\Service\OnlineSettings;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Storage of the online view's index: one gzip'd file per user in the app's own app data
 * (`appdata_<instance>/note4all/online/<sha256(uid)>.idx`), the note texts for the full-text search beside it
 * (`<sha256(uid)>.txt`: lower-case plain text per note, capped; written under the same lock), and a lock per user so that only one process (a request
 * or the background job) builds or updates a user's index at a time. The only class of the online view that writes,
 * and it has no access to users' files (only IAppData of this app). The index of a deleted user is removed
 * (OnlineCleanupListener), all of them when the app is disabled or removed (RemoveOnlineData).
 *
 * The lock: a fatal error or timeout of the holder releases it (Nextcloud's shutdown handler releases all locks of the
 * process); a holder killed hard (OOM killer, a web server's request timeout) leaves it in the locking provider for its
 * TTL (filelocking.ttl, 1 h). So claim() also writes a heartbeat (`<sha256(uid)>.run`, Unix time); a lock whose
 * heartbeat is older than OnlineSettings::lockStale() (default 300 s; one step of the index takes seconds) is taken
 * over. A lock without heartbeat is respected.
 */
class IndexStore {
	private IAppData $appData;

	public function __construct(
		IAppDataFactory $appDataFactory,
		private ILockingProvider $locks,
		private OnlineSettings $settings,
		private LoggerInterface $logger,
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
		foreach (['idx', 'txt', 'run'] as $ext) {
			try {
				$this->dir()->getFile(self::file($uid, $ext))->delete();
			} catch (NotFoundException $e) {
			}
		}
	}

	/**
	 * Takes the user's build lock without waiting; false if another process holds it (and its heartbeat is fresh).
	 */
	public function claim(string $uid): bool {
		if ($this->acquire($uid)) {
			return true;
		}
		$beat = $this->heartbeat($uid);
		if ($beat === null || time() - $beat <= $this->settings->lockStale()) {
			return false;
		}
		// The holder stopped without releasing it (killed): take it over.
		$this->logger->warning('Note4ALL online: index lock of a stopped process taken over (heartbeat ' . (time() - $beat) . ' s old)');
		$this->locks->releaseLock(self::lockKey($uid), ILockingProvider::LOCK_EXCLUSIVE);
		return $this->acquire($uid);
	}

	private function acquire(string $uid): bool {
		try {
			$this->locks->acquireLock(self::lockKey($uid), ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL online index');
		} catch (LockedException $e) {
			return false;
		}
		$this->put(self::file($uid, 'run'), (string)time());
		return true;
	}

	/** Unix time of the lock holder's claim, or null if there is none. */
	private function heartbeat(string $uid): ?int {
		try {
			$t = $this->dir()->getFile(self::file($uid, 'run'))->getContent();
		} catch (NotFoundException $e) {
			return null;
		}
		return ctype_digit($t) ? (int)$t : null;
	}

	/** Removes the whole online view data of all users (indexes, note texts, heartbeats): the app is disabled or removed. */
	public function deleteAll(): void {
		try {
			$this->appData->getFolder('online')->delete();
		} catch (NotFoundException $e) {
		}
	}

	private function put(string $name, string $data): void {
		$dir = $this->dir();
		try {
			$dir->getFile($name)->putContent($data);
		} catch (NotFoundException $e) {
			$dir->newFile($name, $data);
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
