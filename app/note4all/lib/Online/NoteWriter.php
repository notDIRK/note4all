<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCA\Note4All\Service\OnlineSettings;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Events\Node\BeforeNodeWrittenEvent;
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
 * Nextcloud's file lock is held from step 2 to step 4 (stage B, critic of stage A): a shared lock on the note file
 * before it is read; a Joplin upload (WebDAV PUT needs the file alone) then gets 423 and Joplin tries again at its next
 * sync, so nothing can land between the check and the write. putContent() takes its own shared lock and changes it to
 * an exclusive one, which Nextcloud allows only to a single holder: the own lock is handed over in Nextcloud's
 * pre-write hook (BeforeNodeWrittenEvent of this file, fired by the View after its shared lock and before the exclusive
 * one), so the file is never unlocked in between. Without that hook (fail closed) Nextcloud refuses the exclusive lock:
 * busy, nothing written. Another client reading the file at that moment: busy too. Two saves of the same note file never run at once, also not of
 * two users with a writable share of one sync folder (own lock n4a-edit/…, keyed by the sync folder's file id and the
 * note id). Not covered: the same files reached through two separate mounts (e.g. each user mounts the same SMB share
 * with own credentials) or changed outside Nextcloud (directly on an external storage): Nextcloud sees other storages
 * or no lock there; an upload in that window is then overwritten, its version stays in Nextcloud's file versions (if
 * the app files_versions is on) and as the client's own note.
 *
 * Results: ['code' => 'ok'|'conflict'|'copied'|'stale'|'copylimit'|'busy'|'refused'|'notfound'|'error', ...]; 'refused' carries 'reason'
 * (disabled, e2ee, format, readonly, encrypted, html, locked, trash, toolarge).
 */
class NoteWriter {
	private const INFO_MAX = 65536;
	private const LOCKS_MAX = 1000;
	/** Key of the own lock this request holds (released in finally, or at shutdown if the request is killed). */
	private ?string $held = null;
	/** The note file whose Nextcloud shared lock this request holds (from the read to the hand-over in the pre-write hook). */
	private ?File $fileLock = null;

	public function __construct(
		private Index $index,
		private OnlineSettings $settings,
		private ILockingProvider $locks,
		private LoggerInterface $logger,
		IEventDispatcher $events,
	) {
		// Hand-over of the file lock: Nextcloud's View fires this after it took its own shared lock of the file and
		// before it changes that one to exclusive (only one holder may), so the own lock can go without a gap.
		$events->addListener(BeforeNodeWrittenEvent::class, function ($event): void {
			if ($event instanceof BeforeNodeWrittenEvent && $this->fileLock !== null && $event->getNode()->getId() === $this->fileLock->getId()) {
				$this->unlockFile();
			}
		});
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
		} catch (NotPermittedException $e) {
			return ['code' => 'refused', 'reason' => 'readonly'];
		} catch (StorageNotAvailableException|StorageInvalidException $e) {
			return ['code' => 'error', 'reason' => 'storage'];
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
	 * $copy false (autosave, A1): changed meanwhile = "stale", nothing written at all (the page stops and asks).
	 * @return array{code: string, reason?: string, ver?: string, copyId?: string, copyTitle?: string}
	 */
	public function save(string $uid, string $id, string $title, string $body, string $ver, string $copyTitle, bool $copy = true): array {
		$folder = $this->folder($uid, $id);
		if (is_array($folder)) {
			return $folder;
		}
		// One save per note file at a time (two tabs, two devices, two users of a shared sync folder): the second one
		// waits for nothing, it gets "busy". The key is the file, not the user (m2): the sync folder's file id is the
		// same for every user who reaches it through a share or a group folder.
		try {
			$key = 'n4a-edit/' . substr(hash('sha256', $folder->getId() . '/' . $id), 0, 40);
			$this->locks->acquireLock($key, ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL edit');
		} catch (LockedException $e) {
			return ['code' => 'busy'];
		} catch (\Exception $e) {
			$this->logger->warning('Note4ALL edit: no lock: ' . get_class($e));
			return ['code' => 'error', 'reason' => 'storage'];
		}
		$this->held = $key;
		register_shutdown_function(fn () => $this->release());
		try {
			return $this->saveLocked($uid, $folder, $id, $title, $body, $ver, $copyTitle, $copy);
		} catch (LockedException $e) {
			return ['code' => 'busy'];
		} catch (NotPermittedException $e) {
			return ['code' => 'refused', 'reason' => 'readonly'];
		} catch (StorageNotAvailableException|StorageInvalidException $e) {
			return ['code' => 'error', 'reason' => 'storage'];
		} catch (\Exception $e) { // e.g. GenericFileException of putContent: an error, never "saved"
			$this->logger->warning('Note4ALL edit: saving failed: ' . get_class($e));
			return ['code' => 'error', 'reason' => 'write'];
		} finally {
			$this->unlockFile();
			$this->release();
			$this->index->reset();
		}
	}

	/** Releases Nextcloud's shared lock of the note file once (taken in saveLocked, handed over before the write). */
	private function unlockFile(): void {
		$file = $this->fileLock;
		if ($file === null) {
			return;
		}
		$this->fileLock = null;
		try {
			$file->unlock(ILockingProvider::LOCK_SHARED);
		} catch (\Throwable $e) {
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

	private function saveLocked(string $uid, Folder $folder, string $id, string $title, string $body, string $ver, string $copyTitle, bool $copy): array {
		if ($this->joplinLocked($folder)) {
			return ['code' => 'busy'];
		}
		// Nextcloud's shared lock of the note file from before the read until the write (LockedException: busy).
		try {
			$node = $folder->get($id . '.md');
		} catch (NotFoundException $e) {
			$node = null;
		}
		if ($node instanceof File) {
			$node->lock(ILockingProvider::LOCK_SHARED);
			$this->fileLock = $node;
		}
		[$file, $bytes] = $this->read($folder, $id);
		$item = $bytes === null ? null : SyncItem::parse($bytes);
		if ($item !== null && ($item['type'] !== SyncItem::NOTE || $item['id'] !== $id)) {
			return ['code' => 'notfound']; // a folder, tag, … of the sync target: never a note, never a copy
		}
		$current = $file !== null && $bytes !== null ? JoplinFormat::version((string)$file->getEtag(), $bytes) : null;
		if ($current === null || !hash_equals($current, $ver)) {
			// m1: the notebook of the copy: the current file's, else the one the stored index last knew; an id that
			// never existed (no file, not in the index) is not found: no copy.
			$items = $this->index->storedItems($uid, $folder->getId());
			$row = $items[$id] ?? null;
			if ($file === null && (!is_array($row) || ($row['t'] ?? null) !== SyncItem::NOTE)) {
				return ['code' => 'notfound'];
			}
			$parent = $item !== null ? $item['parent_id'] : (is_array($row) ? (string)($row['p'] ?? '') : '');
			$prow = $items[$parent] ?? null;
			if (is_array($prow) && ($prow['t'] ?? null) === SyncItem::FOLDER && (((int)($prow['f'] ?? 0)) & 1) === 1) {
				$parent = ''; // the notebook is in the trash: the copy must not be in it (H1)
			}
			if (!$copy) {
				return ['code' => 'stale']; // autosave: changed elsewhere, nothing written, no copy (A1)
			}
			return $this->limitedCopy($uid, $folder, $id, $bytes, $title, $body, $copyTitle, $parent);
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
		$this->beforeWrite($file);
		$file->putContent($new);
		[$after, $back] = $this->readBack($folder, $id);
		if ($after === null || $back !== $new) {
			$this->logger->warning('Note4ALL edit: a saved note did not read back as written');
			return ['code' => 'error', 'reason' => 'unconfirmed'];
		}
		return ['code' => 'ok', 'ver' => JoplinFormat::version((string)$after->getEtag(), $back)];
	}

	/**
	 * A conflict copy under the per-user copy limit (H5): check, copy and count under one lock per user, so that
	 * parallel saves of several notes cannot pass the limit together (critic 0.5); taken = another copy of this user
	 * is being made right now: busy (LockedException).
	 */
	private function limitedCopy(string $uid, Folder $folder, string $id, ?string $bytes, string $title, string $body, string $copyTitle, string $parent): array {
		$ukey = 'n4a-copies/' . substr(hash('sha256', $uid), 0, 40);
		$this->locks->acquireLock($ukey, ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL copies');
		try {
			if (!$this->settings->copyAllowed($uid)) {
				return ['code' => 'copylimit']; // nothing written, the text stays in the page
			}
			$r = $this->conflict($folder, $id, $bytes, $title, $body, $copyTitle, $parent);
			if ($r['code'] === 'conflict') {
				$this->settings->countCopy($uid);
			}
			return $r;
		} finally {
			try {
				$this->locks->releaseLock($ukey, ILockingProvider::LOCK_EXCLUSIVE);
			} catch (\Throwable $e) {
			}
		}
	}

	/**
	 * B1 (0.5): an earlier version as a note of its own ("as a note of its own"), next to the note (its notebook, never
	 * the trash), like a conflict copy (same format checks, read back, the copy limit H5); the note itself is not
	 * touched. $title (the copy's title) and $body must come from JoplinFormat::cleanTitle()/cleanBody().
	 * @return array{code: string, reason?: string, copyId?: string, copyTitle?: string} code 'copied' on success
	 */
	public function saveCopy(string $uid, string $id, string $title, string $body): array {
		$folder = $this->folder($uid, $id);
		if (is_array($folder)) {
			return $folder;
		}
		try {
			if ($this->joplinLocked($folder)) {
				return ['code' => 'busy'];
			}
			[$file, $bytes] = $this->read($folder, $id);
			$item = $bytes === null ? null : SyncItem::parse($bytes);
			if ($file === null || ($item !== null && ($item['type'] !== SyncItem::NOTE || $item['id'] !== $id))) {
				return ['code' => 'notfound'];
			}
			// as editing (critic stage B): no copy of a note that is encrypted, in the trash or locked in Joplin
			$why = $item === null ? null : JoplinFormat::noteReason($item, $id);
			if ($why !== null && $why !== 'html') {
				return $why === 'notfound' ? ['code' => 'notfound'] : ['code' => 'refused', 'reason' => $why];
			}
			$parent = $item !== null ? $item['parent_id'] : '';
			$items = $this->index->storedItems($uid, $folder->getId());
			$prow = $items[$parent] ?? null;
			if ($parent === '' && is_array($items[$id] ?? null)) {
				$parent = (string)($items[$id]['p'] ?? '');
				$prow = $items[$parent] ?? null;
			}
			if (is_array($prow) && ($prow['t'] ?? null) === SyncItem::FOLDER && (((int)($prow['f'] ?? 0)) & 1) === 1) {
				$parent = ''; // never into the trash (H1)
			}
			$r = $this->limitedCopy($uid, $folder, $id, $bytes, $title, $body, $title, $parent);
			return $r['code'] === 'conflict' ? ['code' => 'copied'] + $r : $r;
		} catch (LockedException $e) {
			return ['code' => 'busy'];
		} catch (NotPermittedException $e) {
			return ['code' => 'refused', 'reason' => 'readonly'];
		} catch (StorageNotAvailableException|StorageInvalidException $e) {
			return ['code' => 'error', 'reason' => 'storage'];
		} catch (\Exception $e) {
			$this->logger->warning('Note4ALL edit: saving a copy failed: ' . get_class($e));
			return ['code' => 'error', 'reason' => 'write'];
		} finally {
			$this->index->reset();
		}
	}

	/**
	 * Nothing: the moment between the version check and the write, for the test of the file lock only
	 * (tests/online/check-filelock.sh puts a Joplin upload here; it must get 423).
	 */
	protected function beforeWrite(File $file): void {
	}

	/** The user's text as a new note next to the original (D-c71); never over an existing file. */
	private function conflict(Folder $folder, string $id, ?string $bytes, string $title, string $body, string $copyTitle, string $parent): array {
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
		$content = JoplinFormat::conflictCopy($bytes, $newId, $copyTitle, $body, $id,
			preg_match(SyncItem::ID, $parent) ? $parent : '', self::now());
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
	 * JoplinFormat::MAX_EDIT. LockedException passes through (Nextcloud is writing the file: busy), so do
	 * NotPermittedException and StorageNotAvailableException (m4: refused / error, never "no such file").
	 * @return array{0: ?File, 1: ?string}
	 */
	private function read(Folder $folder, string $id): array {
		try {
			$file = $folder->get($id . '.md');
		} catch (NotFoundException $e) {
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
	 * read() after a write: a lock (e.g. a Joplin upload starting right after), a refusal or an offline storage give
	 * [null, null] (= not confirmed), never an exception, which save() would report as "busy" or "refused" (= nothing
	 * written).
	 * @return array{0: ?File, 1: ?string}
	 */
	private function readBack(Folder $folder, string $id): array {
		try {
			return $this->read($folder, $id);
		} catch (LockedException|NotPermittedException|StorageNotAvailableException|StorageInvalidException $e) {
			return [null, null];
		}
	}

	private static function now(): int {
		return (int)floor(microtime(true) * 1000);
	}
}
