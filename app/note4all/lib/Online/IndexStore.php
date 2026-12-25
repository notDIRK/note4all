<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCA\Note4All\Service\OnlineSettings;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\GenericFileException;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Storage of the online view's index: one gzip'd file per user in the app's own app data
 * (`appdata_<instance>/note4all/online/<sha256(uid)>.idx`), the note texts for the full-text search beside it
 * (`<sha256(uid)>.t00` … `.tff`: lower-case plain text per note, capped, in 256 parts by id; written under the same
 * lock), and a lock per user so that only one process (a request
 * or the background job) builds or updates a user's index at a time. The only class of the online view that writes,
 * and it has no access to users' files (only IAppData of this app). The index of a deleted user is removed
 * (OnlineCleanupListener), all of them when the app is disabled or removed (RemoveOnlineData).
 *
 * The lock: a fatal error or timeout of the holder releases it (Nextcloud's shutdown handler releases all locks of the
 * process); a holder killed hard (OOM killer, a web server's request timeout) leaves it in the locking provider for its
 * TTL (filelocking.ttl, 1 h). So claim() also writes a heartbeat (`<sha256(uid)>.run`: Unix time and a random token;
 * removed by release()); a lock whose heartbeat is older than OnlineSettings::lockStale() (default 300 s; one step of
 * the index takes seconds) is taken over, by one process only (second lock, heartbeat checked again). A lock without
 * heartbeat is respected. If a process is killed during a take-over (milliseconds), the take-over lock waits for the
 * locking TTL.
 */
class IndexStore {
	private IAppData $appData;
	/** @var array<string, string> token of the heartbeat of each lock this process holds */
	private array $tokens = [];
	private ?string $partKey = null;
	private ?string $formatted = null; // lock path of claimFormatted()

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

	/**
	 * The note texts of one part of the user's index (id => text; the ids of textPart() $part, two hex digits), [] if
	 * none or of another index version or folder. The texts are kept in 256 parts so that a step reads and writes only
	 * the parts its notes are in, and a search holds one part at a time (a collection of 400 MB text in one block took
	 * more than 512 MB per step).
	 */
	public function readTextPart(string $uid, int $version, int $folder, string $part): array {
		try {
			$data = $this->dir()->getFile(self::file($uid, 't' . self::part($part)))->getContent();
		} catch (NotFoundException $e) {
			return [];
		}
		$t = @unserialize((string)@gzdecode($data), ['allowed_classes' => false]);
		return is_array($t) && ($t['v'] ?? 0) === $version && ($t['folder'] ?? 0) === $folder && is_array($t['t'] ?? null) ? $t['t'] : [];
	}

	/** Stores one part of the note texts (see readTextPart); an empty part removes its file. */
	public function writeTextPart(string $uid, int $version, int $folder, string $part, array $texts): void {
		$name = self::file($uid, 't' . self::part($part));
		if ($texts === []) {
			try {
				$this->dir()->getFile($name)->delete();
			} catch (NotFoundException $e) {
			}
			return;
		}
		$this->put($name, (string)gzencode(serialize(['v' => $version, 'folder' => $folder, 't' => $texts]), 1));
	}

	/**
	 * The part a note's text is stored in: from a keyed hash of its id (HMAC with a key derived from the instance's
	 * secret: ids need not be random, a sync folder may hold any `<32 hex>.md`, and without the key nobody can pick
	 * ids that all land in one part). Each part holds at most MAX_PART bytes of text (Index).
	 */
	public function textPart(string $id): string {
		$this->partKey ??= $this->settings->textPartKey();
		return bin2hex(hash_hmac('sha256', $id, $this->partKey, true)[0]);
	}

	/** @return list<string> all part names, 00 … ff */
	public static function textParts(): array {
		return array_map(fn ($i) => sprintf('%02x', $i), range(0, 255));
	}

	private static function part(string $part): string {
		if (!preg_match('/^[0-9a-f]{2}\z/', $part)) {
			throw new \InvalidArgumentException('Note4ALL: bad text part');
		}
		return $part;
	}

	/**
	 * Remembers the sync file a step is about to read (a large one): name, signature and how many steps have tried
	 * it so far, so that the next step knows if this one died on it (out of memory, killed). Null clears it.
	 * @param array{0: string, 1: string, 2: int}|null $what [name, signature, tries]
	 */
	public function setReading(string $uid, ?array $what): void {
		if ($what !== null) {
			$this->put(self::file($uid, 'cur'), json_encode([$what[0], $what[1], $what[2]]));
			return;
		}
		try {
			$this->dir()->getFile(self::file($uid, 'cur'))->delete();
		} catch (NotFoundException $e) {
		}
	}

	/**
	 * The file a step was about to read when it ended without clearing the marker (see setReading), or null.
	 * @return array{0: string, 1: string, 2: int}|null
	 */
	public function reading(string $uid): ?array {
		try {
			$t = $this->dir()->getFile(self::file($uid, 'cur'))->getContent();
		} catch (NotFoundException|NotPermittedException $e) {
			return null;
		}
		$v = json_decode((string)$t, true);
		return is_array($v) && is_string($v[0] ?? null) && preg_match(Index::NAME, $v[0]) && is_string($v[1] ?? null)
			&& is_int($v[2] ?? null) ? [$v[0], $v[1], $v[2]] : null;
	}

	/**
	 * One formatted render of a large note per user at a time ("Show formatted", D-bc4: a loop on the button must
	 * not run many renders of up to 2 s and 100 MB at once). False if one is running. Released by releaseFormatted()
	 * or, if the request dies, at its shutdown.
	 */
	public function claimFormatted(string $uid): bool {
		$path = self::lockKey($uid, 'n4a-fmt/');
		try {
			$this->locks->acquireLock($path, ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL formatted note');
		} catch (LockedException $e) {
			return false;
		}
		$this->formatted = $path;
		register_shutdown_function(fn () => $this->releaseFormatted());
		return true;
	}

	/** Releases the lock of claimFormatted() once (a second release could free another request's lock). */
	public function releaseFormatted(): void {
		if ($this->formatted === null) {
			return;
		}
		$path = $this->formatted;
		$this->formatted = null;
		try {
			$this->locks->releaseLock($path, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (\Throwable $e) {
		}
	}

	/** Renews the heartbeat of a lock this process holds (long steps: not taken over as stale). */
	public function beat(string $uid): void {
		$mine = $this->tokens[$uid] ?? null;
		if ($mine !== null && str_ends_with((string)$this->heartbeat($uid), ':' . $mine)) {
			$this->put(self::file($uid, 'run'), time() . ':' . $mine);
		}
	}

	/** Removes the user's index and texts (user deleted, or the sync folder setting changed). */
	public function delete(string $uid): void {
		foreach (['idx', 'txt', 'run', 'cur', ...array_map(fn ($p) => 't' . $p, self::textParts())] as $ext) {
			try {
				$this->dir()->getFile(self::file($uid, $ext))->delete();
			} catch (NotFoundException $e) {
			}
		}
	}

	/**
	 * Takes the user's build lock without waiting; false if another process holds it (and its heartbeat is fresh).
	 * Taking over a stale lock happens under a second lock and only if the stale heartbeat is still the one seen
	 * (so two processes never both take it over, and a lock just taken normally is never taken away).
	 */
	public function claim(string $uid): bool {
		if ($this->acquire($uid)) {
			return true;
		}
		$seen = $this->heartbeat($uid);
		if ($seen === null || time() - self::beatTime($seen) <= $this->settings->lockStale()) {
			return false; // held, and the holder is alive (or its heartbeat is not written yet)
		}
		try {
			$this->locks->acquireLock(self::lockKey($uid, 'n4a-online-t/'), ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL online index take-over');
		} catch (LockedException $e) {
			return false; // another process is taking it over
		}
		try {
			if ($this->heartbeat($uid) !== $seen) {
				return false; // taken over or released meanwhile
			}
			$this->logger->warning('Note4ALL online: index lock of a stopped process taken over (heartbeat ' . (time() - self::beatTime($seen)) . ' s old)');
			// A fresh heartbeat before the lock is free: if another process takes it directly now (between our release
			// and acquire) and has not written its heartbeat yet, a later claimer must not see the stale one and take
			// that process's lock away (two winners). Not removed if our acquire fails: the winner overwrites it.
			$this->put(self::file($uid, 'run'), time() . ':' . bin2hex(random_bytes(8)));
			$this->locks->releaseLock(self::lockKey($uid), ILockingProvider::LOCK_EXCLUSIVE);
			return $this->acquire($uid);
		} finally {
			$this->locks->releaseLock(self::lockKey($uid, 'n4a-online-t/'), ILockingProvider::LOCK_EXCLUSIVE);
		}
	}

	/** Releases the lock, unless another process took it over (its heartbeat then has another token). */
	public function release(string $uid): void {
		$beat = $this->heartbeat($uid);
		$mine = $this->tokens[$uid] ?? null;
		unset($this->tokens[$uid]);
		if ($beat !== null && $mine !== null && !str_ends_with($beat, ':' . $mine)) {
			return; // taken over: the lock is the other process's now
		}
		try {
			$this->dir()->getFile(self::file($uid, 'run'))->delete();
		} catch (NotFoundException $e) {
		}
		$this->locks->releaseLock(self::lockKey($uid), ILockingProvider::LOCK_EXCLUSIVE);
	}

	private function acquire(string $uid): bool {
		try {
			$this->locks->acquireLock(self::lockKey($uid), ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL online index');
		} catch (LockedException $e) {
			return false;
		}
		$this->tokens[$uid] = bin2hex(random_bytes(8));
		$this->put(self::file($uid, 'run'), time() . ':' . $this->tokens[$uid]);
		return true;
	}

	/** The lock holder's heartbeat (`<unix time>:<token>`), or null if there is none. */
	private function heartbeat(string $uid): ?string {
		try {
			$t = $this->dir()->getFile(self::file($uid, 'run'))->getContent();
		} catch (NotFoundException|NotPermittedException|GenericFileException|LockedException $e) {
			// GenericFileException: still in the file cache, gone on disk (the holder releasing it right now);
			// LockedException: being written right now. Both: no heartbeat to judge by, the caller treats the lock as held.
			return null;
		}
		return is_string($t) && preg_match('/^\d+:[0-9a-f]{16}\z/', $t) ? $t : null;
	}

	private static function beatTime(string $beat): int {
		return (int)explode(':', $beat, 2)[0];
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
	private static function lockKey(string $uid, string $prefix = 'n4a-online/'): string {
		return $prefix . substr(hash('sha256', $uid), 0, 48);
	}
}
