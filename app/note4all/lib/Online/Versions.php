<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\StorageInvalidException;
use OCP\Files\StorageNotAvailableException;
use OCP\IUserManager;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Version history of a note (0.5 B1): the earlier states Nextcloud keeps of its file (app files_versions),
 * READ ONLY. Lists them and reads one; it never restores, deletes, labels or creates a version (restoring goes through
 * NoteWriter: the old text is written as a new current version, the current one stays in the history).
 *
 * Reaches only `<id>.md` of the user's sync folder (Index::syncFolder(), checked id) and its versions through
 * Nextcloud's version manager (the backend of the file's storage: also shares and group folders, as in Files →
 * Versions). Listing lets Nextcloud bring its own version table in line with the version files (as the Files app does
 * on every look at the versions); no user file is changed by it.
 *
 * Not for: end-to-end encrypted notes (Joplin E2EE: the server has no key; the caller refuses them), versions over
 * JoplinFormat::MAX_EDIT bytes (refused 'toolarge'), items in a version that are not this note.
 */
class Versions {
	private const MAX_VERSIONS = 200;
	private const MANAGER = 'OCA\Files_Versions\Versions\IVersionManager';

	public function __construct(
		private Index $index,
		private IAppManager $apps,
		private IUserManager $users,
		private LoggerInterface $logger,
	) {
	}

	/** The title of an earlier version restored as a note of its own: "<title> (version of <date>)", cleaned. */
	public static function copyTitle(\OCP\IL10N $l, string $title, int $time, string $tz = ''): string {
		// date and time with seconds (critic: two versions of one day, also of one minute, must not give the same
		// title), in the time zone of the browser that asks (the page history lists the times in it; else UTC)
		$at = (new \DateTime('@' . $time))->setTimezone(new \DateTimeZone(self::zone($tz)));
		return JoplinFormat::cleanTitle($l->t('%1$s (version of %2$s)', [$title, (string)$l->l('datetime', $at, ['width' => 'medium'])])) ?? $title;
	}

	/** An IANA time zone name the PHP knows (e.g. Europe/Berlin), else UTC. */
	public static function zone(string $tz): string {
		return $tz !== '' && strlen($tz) <= 64 && in_array($tz, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) ? $tz : 'UTC';
	}

	/** Whether Nextcloud keeps versions of this user's files (app files_versions on for the user). */
	public function available(string $uid): bool {
		$user = $this->users->get($uid);
		return $user !== null && $this->apps->isEnabledForUser('files_versions', $user) && interface_exists(self::MANAGER);
	}

	/**
	 * The versions of the note, newest first: rev (Nextcloud's revision id as a string), time (Unix s), size,
	 * current (the file as it is now), label (a name given in Files, else '').
	 * @return array{code: string, versions?: list<array{rev: string, time: int, size: int, current: bool, label: string}>}
	 */
	public function list(string $uid, string $id): array {
		$ctx = $this->context($uid, $id);
		if (isset($ctx['code'])) {
			return $ctx;
		}
		[$user, $file, $vm] = $ctx;
		try {
			$all = $vm->getVersionsForFile($user, $file);
			$mtime = (int)$file->getMTime();
		} catch (NotFoundException|NotPermittedException|LockedException|StorageNotAvailableException|StorageInvalidException $e) {
			return ['code' => 'error'];
		} catch (\Throwable $e) {
			$this->logger->warning('Note4ALL versions: listing failed: ' . get_class($e));
			return ['code' => 'error'];
		}
		$out = [];
		$hasCurrent = false;
		foreach ($all as $v) {
			$time = (int)$v->getTimestamp();
			$current = !$hasCurrent && $time === $mtime && (int)$v->getSize() === (int)$file->getSize(); // one only (critic)
			$hasCurrent = $hasCurrent || $current;
			$label = '';
			if (method_exists($v, 'getMetadataValue')) {
				$label = (string)($v->getMetadataValue('label') ?? '');
			}
			$out[] = ['rev' => (string)$v->getRevisionId(), 'time' => $time, 'size' => (int)$v->getSize(), 'current' => $current,
				'label' => mb_substr($label, 0, 200)];
		}
		if (!$hasCurrent) { // a backend that lists only the earlier versions: the file itself is the current one
			$out[] = ['rev' => 'current', 'time' => $mtime, 'size' => (int)$file->getSize(), 'current' => true, 'label' => ''];
		}
		usort($out, fn ($a, $b) => [$b['current'], $b['time']] <=> [$a['current'], $a['time']]);
		return ['code' => 'ok', 'versions' => array_slice($out, 0, self::MAX_VERSIONS)];
	}

	/**
	 * One version of the note, parsed: the bytes must be a sync item of this very note. 'current' (or the current
	 * revision) reads the file itself and also gives its etag (the version token of a conditional write).
	 * @return array{code: string, reason?: string, item?: array, time?: int, current?: bool, etag?: string, bytes?: string}
	 */
	public function read(string $uid, string $id, string $rev): array {
		if (!preg_match('/^[A-Za-z0-9._-]{1,128}\z/', $rev)) {
			return ['code' => 'notfound'];
		}
		$ctx = $this->context($uid, $id);
		if (isset($ctx['code'])) {
			return $ctx;
		}
		[$user, $file, $vm] = $ctx;
		try {
			$mtime = (int)$file->getMTime();
			$found = null;
			if ($rev !== 'current') {
				foreach ($vm->getVersionsForFile($user, $file) as $v) {
					if ((string)$v->getRevisionId() === $rev) {
						$found = $v;
						break;
					}
				}
				if ($found === null) {
					return ['code' => 'notfound'];
				}
			}
			$current = $found === null || ((int)$found->getTimestamp() === $mtime && (int)$found->getSize() === (int)$file->getSize());
			if ($current) {
				$size = (int)$file->getSize();
				$h = $size > JoplinFormat::MAX_EDIT ? null : $file->fopen('r');
				$time = $mtime;
			} else {
				$size = (int)$found->getSize();
				$h = $size > JoplinFormat::MAX_EDIT ? null : $vm->read($found);
				$time = (int)$found->getTimestamp();
			}
			if ($size > JoplinFormat::MAX_EDIT) {
				return ['code' => 'refused', 'reason' => 'toolarge'];
			}
			if (!is_resource($h)) {
				return ['code' => 'error'];
			}
			$bytes = stream_get_contents($h, JoplinFormat::MAX_EDIT + 1);
			fclose($h);
			$etag = $current ? (string)$file->getEtag() : '';
		} catch (NotFoundException $e) {
			return ['code' => 'notfound'];
		} catch (LockedException $e) {
			return ['code' => 'busy'];
		} catch (NotPermittedException|StorageNotAvailableException|StorageInvalidException $e) {
			return ['code' => 'error'];
		} catch (\Throwable $e) {
			$this->logger->warning('Note4ALL versions: reading failed: ' . get_class($e));
			return ['code' => 'error'];
		}
		if ($bytes === false || strlen($bytes) > JoplinFormat::MAX_EDIT) {
			return ['code' => 'refused', 'reason' => 'toolarge'];
		}
		$item = SyncItem::parse($bytes);
		if ($item === null || $item['type'] !== SyncItem::NOTE || $item['id'] !== $id) {
			return ['code' => 'refused', 'reason' => 'format'];
		}
		if ($item['encrypted']) {
			return ['code' => 'refused', 'reason' => 'encrypted'];
		}
		return ['code' => 'ok', 'item' => $item, 'time' => $time, 'current' => $current, 'etag' => $etag, 'bytes' => $bytes];
	}

	/**
	 * The user, the note file and Nextcloud's version manager, or why not.
	 * @return array{0: \OCP\IUser, 1: File, 2: object}|array{code: string, reason?: string}
	 */
	private function context(string $uid, string $id): array {
		if (!preg_match(SyncItem::ID, $id)) {
			return ['code' => 'notfound'];
		}
		$user = $this->users->get($uid);
		if ($user === null) {
			return ['code' => 'notfound'];
		}
		if (!$this->available($uid)) {
			return ['code' => 'refused', 'reason' => 'off'];
		}
		$folder = $this->index->syncFolder($uid);
		try {
			$file = $folder?->get($id . '.md');
		} catch (NotFoundException $e) {
			return ['code' => 'notfound'];
		} catch (NotPermittedException|LockedException|StorageNotAvailableException|StorageInvalidException $e) {
			return ['code' => 'error'];
		}
		if (!$file instanceof File || !$file->isReadable()) {
			return ['code' => 'notfound'];
		}
		try {
			$vm = \OCP\Server::get(self::MANAGER);
		} catch (\Throwable $e) {
			return ['code' => 'refused', 'reason' => 'off'];
		}
		return [$user, $file, $vm];
	}
}
