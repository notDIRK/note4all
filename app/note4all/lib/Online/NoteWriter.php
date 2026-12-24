<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCA\Note4All\Service\OnlineSettings;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\StorageInvalidException;
use OCP\Files\StorageNotAvailableException;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Edit a note in the online view (0.4, D-c69): the ONLY class of the app that writes users' files
 * (tests/online/check-readonly-code.py: one putContent for the note, one newFile for the conflict copy, nothing else).
 *
 * Writes only `<id>.md` files of notes in the user's own sync folder (Index::syncFolder(): the folder of the logged-in
 * user, through Nextcloud's Node API, so shares, group folders, external storages, server-side encryption, access
 * control, versions and the audit log apply), never anything else of it. Steps of a save (BEARBEITEN-0.4.md §4):
 * 1. editing allowed (admin switch D-c76), the target is Joplin's format version 3 without end-to-end encryption
 *    (D-c73), no active lock file of an old Joplin client in `locks/` (D-c72);
 * 2. the current file is read again; its version (Nextcloud ETag + SHA-256 of the bytes) must be the one the page
 *    opened, else the user's text is saved as a new note (conflict copy, D-c71) and nothing is overwritten;
 * 3. the new content is built from the current bytes (JoplinFormat::rewrite) and checked before writing;
 * 4. File::putContent(); then read back: the bytes must be exactly the new content.
 * Nextcloud has no atomic conditional write: between step 2 and 4 lies a window of milliseconds; an upload of a
 * Joplin client in exactly that window is overwritten, its version stays in Nextcloud's file versions (if the app
 * files_versions is on) and as the client's own note. Two saves of one user on the same note never run at once (own
 * lock n4a-edit/…).
 *
 * Results: ['code' => 'ok'|'conflict'|'busy'|'refused'|'notfound'|'error', ...]; 'refused' carries 'reason'
 * (disabled, e2ee, format, readonly, encrypted, html, locked, trash, toolarge).
 */
class NoteWriter {
	private const INFO_MAX = 65536;
	private const LOCKS_MAX = 1000;
	/** Key of the own lock this request holds (released in finally, or at shutdown if the request is killed). */
	private ?string $held = null;

	public function __construct(
		private Index $index,
		private OnlineSettings $settings,
		private ILockingProvider $locks,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Title, text and version of a note to edit, or why it cannot be edited.
	 * @return array{code: string, reason?: string, title?: string, body?: string, ver?: string}
	 */
	public function open(string $uid, string $id): array {
		$folder = $this->folder($uid, $id);
		if (is_array($folder)) {
			return $folder;
		}
		try {
			[$file, $bytes] = $this->read($folder, $id);
		} catch (LockedException $e) {
			return ['code' => 'busy'];
		}
		if ($file === null) {
			return ['code' => 'notfound'];
		}
		if ($bytes === null) {
			return ['code' => 'refused', 'reason' => 'toolarge'];
		}
		$item = SyncItem::parse($bytes);
		$why = JoplinFormat::noteReason($item, $id);
		if ($why === 'notfound') {
			return ['code' => 'notfound'];
		}
		if ($why !== null) {
			return ['code' => 'refused', 'reason' => $why];
		}
		if (JoplinFormat::rewrite($bytes, $item['title'], $item['body'], self::now()) === null) {
			return ['code' => 'refused', 'reason' => 'format'];
		}
		if (!$file->isUpdateable()) {
			return ['code' => 'refused', 'reason' => 'readonly'];
		}
		return ['code' => 'ok', 'title' => $item['title'], 'body' => $item['body'], 'ver' => JoplinFormat::version((string)$file->getEtag(), $bytes)];
	}

	/**
	 * Saves the note if it is still the version the page opened; else saves the text as a new note (conflict copy).
	 * $title and $body must come from JoplinFormat::cleanTitle()/cleanBody(); $copyTitle is the title of a conflict copy.
	 * @return array{code: string, reason?: string, ver?: string, copyId?: string, copyTitle?: string}
	 */
	public function save(string $uid, string $id, string $title, string $body, string $ver, string $copyTitle): array {
		$folder = $this->folder($uid, $id);
		if (is_array($folder)) {
			return $folder;
		}
		// One save per user and note at a time (two tabs): the second one waits for nothing, it gets "busy".
		$key = 'n4a-edit/' . substr(hash('sha256', $uid . '/' . $id), 0, 40);
		try {
			$this->locks->acquireLock($key, ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL edit');
		} catch (LockedException $e) {
			return ['code' => 'busy'];
		}
		$this->held = $key;
		register_shutdown_function(fn () => $this->release());
		try {
			return $this->saveLocked($folder, $id, $title, $body, $ver, $copyTitle);
		} catch (LockedException $e) {
			return ['code' => 'busy'];
		} catch (NotPermittedException $e) {
			return ['code' => 'refused', 'reason' => 'readonly'];
		} catch (\Exception $e) { // e.g. GenericFileException of putContent: an error, never "saved"
			$this->logger->warning('Note4ALL edit: saving failed: ' . get_class($e));
			return ['code' => 'error', 'reason' => 'write'];
		} finally {
			$this->release();
			$this->index->reset();
		}
	}

	/** Releases the own lock once (a second release could free another request's lock). */
	private function release(): void {
		$key = $this->held;
		if ($key === null) {
			return;
		}
		$this->held = null;
		try {
			$this->locks->releaseLock($key, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (\Throwable $e) {
		}
	}

	private function saveLocked(Folder $folder, string $id, string $title, string $body, string $ver, string $copyTitle): array {
		if ($this->joplinLocked($folder)) {
			return ['code' => 'busy'];
		}
		[$file, $bytes] = $this->read($folder, $id);
		$item = $bytes === null ? null : SyncItem::parse($bytes);
		if ($item !== null && ($item['type'] !== SyncItem::NOTE || $item['id'] !== $id)) {
			return ['code' => 'notfound']; // a folder, tag, … of the sync target: never a note, never a copy
		}
		$current = $file !== null && $bytes !== null ? JoplinFormat::version((string)$file->getEtag(), $bytes) : null;
		if ($current === null || !hash_equals($current, $ver)) {
			return $this->conflict($folder, $id, $bytes, $title, $body, $copyTitle);
		}
		$why = JoplinFormat::noteReason($item, $id);
		if ($why !== null) {
			return $why === 'notfound' ? ['code' => 'notfound'] : ['code' => 'refused', 'reason' => $why];
		}
		if (!$file->isUpdateable()) {
			return ['code' => 'refused', 'reason' => 'readonly'];
		}
		$new = JoplinFormat::rewrite($bytes, $title, $body, self::now());
		if ($new === null) {
			return ['code' => 'error', 'reason' => 'format'];
		}
		$file->putContent($new);
		[$after, $back] = $this->readBack($folder, $id);
		if ($after === null || $back !== $new) {
			$this->logger->warning('Note4ALL edit: a saved note did not read back as written');
			return ['code' => 'error', 'reason' => 'unconfirmed'];
		}
		return ['code' => 'ok', 'ver' => JoplinFormat::version((string)$after->getEtag(), $back)];
	}

	/** The user's text as a new note next to the original (D-c71); never over an existing file. */
	private function conflict(Folder $folder, string $id, ?string $bytes, string $title, string $body, string $copyTitle): array {
		if (!$folder->isCreatable()) {
			return ['code' => 'refused', 'reason' => 'readonly'];
		}
		$copyTitle = JoplinFormat::cleanTitle($copyTitle) ?? $title;
		for ($try = 0; $try < 3; $try++) {
			$newId = bin2hex(random_bytes(16));
			// Folder::newFile() replaces an existing file without an error: check first (a clash of 128 random bits).
			if (!$folder->nodeExists($newId . '.md')) {
				break;
			}
			$newId = null;
		}
		if ($newId === null) {
			return ['code' => 'error', 'reason' => 'copy'];
		}
		$content = JoplinFormat::conflictCopy($bytes, $newId, $copyTitle, $body, $id, '', self::now());
		if ($content === null) {
			return ['code' => 'error', 'reason' => 'format'];
		}
		$folder->newFile($newId . '.md', $content);
		[$file, $back] = $this->readBack($folder, $newId);
		if ($file === null || $back !== $content) {
			$this->logger->warning('Note4ALL edit: a conflict copy did not read back as written');
			return ['code' => 'error', 'reason' => 'unconfirmed'];
		}
		return ['code' => 'conflict', 'copyId' => $newId, 'copyTitle' => $copyTitle];
	}

	/**
	 * The user's sync folder if editing is possible there, or the refusal.
	 * @return Folder|array{code: string, reason?: string}
	 */
	private function folder(string $uid, string $id): Folder|array {
		if (!$this->settings->editEnabled()) {
			return ['code' => 'refused', 'reason' => 'disabled'];
		}
		if (!preg_match(SyncItem::ID, $id)) {
			return ['code' => 'notfound'];
		}
		$folder = $this->index->syncFolder($uid);
		if ($folder === null) {
			return ['code' => 'notfound'];
		}
		$why = JoplinFormat::targetReason($this->info($folder));
		if ($why !== null) {
			return ['code' => 'refused', 'reason' => $why];
		}
		return $folder;
	}

	/** info.json of the sync target (Joplin's format version, E2EE), or null. */
	private function info(Folder $folder): ?string {
		try {
			$node = $folder->get('info.json');
			if (!$node instanceof File || $node->getSize() > self::INFO_MAX) {
				return null;
			}
			$h = $node->fopen('r');
			if ($h === false) {
				return null;
			}
			$s = stream_get_contents($h, self::INFO_MAX);
			fclose($h);
			return $s === false ? null : $s;
		} catch (NotFoundException|NotPermittedException|LockedException|StorageNotAvailableException|StorageInvalidException $e) {
			return null;
		}
	}

	/** Whether an old Joplin client holds a sync or exclusive lock (`locks/`, D-c72). Unreadable: locked. */
	private function joplinLocked(Folder $folder): bool {
		try {
			if (!$folder->nodeExists('locks')) {
				return false;
			}
			$locks = $folder->get('locks');
			if (!$locks instanceof Folder) {
				return false;
			}
			$files = [];
			foreach ($locks->getDirectoryListing() as $node) {
				if (count($files) >= self::LOCKS_MAX) {
					return true;
				}
				$files[] = [$node->getName(), (int)$node->getMTime()];
			}
		} catch (NotFoundException|NotPermittedException|StorageNotAvailableException|StorageInvalidException $e) {
			return true;
		}
		return JoplinFormat::activeLock($files, time());
	}

	/**
	 * The note file and its bytes: [null, null] if there is no such file, [file, null] if it is larger than
	 * JoplinFormat::MAX_EDIT. LockedException passes through (Nextcloud is writing the file: busy).
	 * @return array{0: ?File, 1: ?string}
	 */
	private function read(Folder $folder, string $id): array {
		try {
			$file = $folder->get($id . '.md');
		} catch (NotFoundException|NotPermittedException $e) {
			return [null, null];
		}
		if (!$file instanceof File || !$file->isReadable()) {
			return [null, null];
		}
		if ($file->getSize() > JoplinFormat::MAX_EDIT) {
			return [$file, null];
		}
		$h = $file->fopen('r');
		if ($h === false) {
			return [null, null];
		}
		$s = stream_get_contents($h, JoplinFormat::MAX_EDIT + 1);
		fclose($h);
		return $s === false ? [null, null] : [$file, strlen($s) > JoplinFormat::MAX_EDIT ? null : $s];
	}

	/**
	 * read() after a write: a lock (e.g. a Joplin upload starting right after) gives [null, null] (= not confirmed),
	 * never LockedException, which save() would report as "busy" (= nothing written).
	 * @return array{0: ?File, 1: ?string}
	 */
	private function readBack(Folder $folder, string $id): array {
		try {
			return $this->read($folder, $id);
		} catch (LockedException $e) {
			return [null, null];
		}
	}

	private static function now(): int {
		return (int)floor(microtime(true) * 1000);
	}
}
