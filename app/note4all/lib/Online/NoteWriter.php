<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCA\Note4All\Service\OnlineSettings;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Events\Node\BeforeNodeWrittenEvent;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotEnoughSpaceException;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\StorageInvalidException;
use OCP\Files\StorageNotAvailableException;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Edit a note in the online view (0.4): the ONLY class of the app that writes users' files
 * (tests/online/check-readonly-code.py: one putContent for the note, one newFile for the conflict copy, nothing else).
 *
 * Writes only `<id>.md` files of notes in the user's own sync folder (Index::syncFolder(): the folder of the logged-in
 * user, through Nextcloud's Node API, so shares, group folders, external storages, server-side encryption, access
 * control, versions and the audit log apply), never anything else of it. Steps of a save (BEARBEITEN-0.4.md §4):
 * 1. editing allowed (admin switch), the target is Joplin's format version 3 without end-to-end encryption
 *, no active lock file of an old Joplin client in `locks/`;
 * 2. the current file is read again; its version (Nextcloud ETag + SHA-256 of the bytes) must be the one the page
 *    opened, else the user's text is saved as a new note (conflict copy) and nothing is overwritten;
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
	/** ms around a notebook's deleted_time within which what is below it went into the trash with it (restoreFolder). */
	private const WINDOW = 2000;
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

	/** Nextcloud's shared lock of an item file until the write hands it over (or unlockFile() releases it). */
	private function lockFile(File $node): void {
		$node->lock(ILockingProvider::LOCK_SHARED);
		$this->fileLock = $node;
	}

	/** The only overwrite of a user's file in the app: an item file of the sync folder, after all checks. */
	private function writeFile(File $file, string $content): void {
		$file->putContent($content);
	}

	/**
	 * The only new file of the app: a new item `<id>.md` or attachment `.resource/<id>`; never over an existing one
	 * (Folder::newFile() would replace it without an error: checked first).
	 */
	private function createFile(Folder $dir, string $name, string $content): ?File {
		if ($dir->nodeExists($name)) {
			return null;
		}
		$f = $dir->newFile($name, $content);
		return $f instanceof File ? $f : null;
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
			$this->lockFile($node);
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
		$this->writeFile($file, $new);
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

	/** The user's text as a new note next to the original; never over an existing file. */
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
		$this->createFile($folder, $newId . '.md', $content);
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

	/** Whether an old Joplin client holds a sync or exclusive lock (`locks/`). Unreadable: locked. */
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
	private function read(Folder $folder, string $id, int $max = JoplinFormat::MAX_EDIT): array {
		try {
			$file = $folder->get($id . '.md');
		} catch (NotFoundException $e) {
			return [null, null];
		}
		if (!$file instanceof File || !$file->isReadable()) {
			return [null, null];
		}
		if ($file->getSize() > $max) {
			return [$file, null];
		}
		$h = $file->fopen('r');
		if ($h === false) {
			return [null, null];
		}
		$s = stream_get_contents($h, $max + 1);
		fclose($h);
		return $s === false ? [null, null] : [$file, strlen($s) > $max ? null : $s];
	}

	/**
	 * read() after a write: a lock (e.g. a Joplin upload starting right after), a refusal or an offline storage give
	 * [null, null] (= not confirmed), never an exception, which save() would report as "busy" or "refused" (= nothing
	 * written).
	 * @return array{0: ?File, 1: ?string}
	 */
	private function readBack(Folder $folder, string $id, int $max = JoplinFormat::MAX_EDIT): array {
		try {
			return $this->read($folder, $id, $max);
		} catch (LockedException|NotPermittedException|StorageNotAvailableException|StorageInvalidException $e) {
			return [null, null];
		}
	}

	private static function now(): int {
		return (int)floor(microtime(true) * 1000);
	}

	// ======== 0.5 stage C: create, move, tags, attachments, trash ========
	// Same rules as editing: the admin switch, Joplin's format version 3 without E2EE, no active lock of an old Joplin
	// client, the own lock per item (n4a-edit/…, the same key as a save of that note) and Nextcloud's shared lock of the
	// file from the read to the write, a change computed from the CURRENT bytes (only the named properties, or the text
	// through JoplinFormat::rewrite), checked before writing and read back afterwards. New items never replace a file.
	// Operations on more than one item (a notebook and what is in it) and on the tree (moving notebooks, new tags) hold
	// one more own lock per sync folder (n4a-tree/…). Nothing is ever deleted except the link file of a tag removed from
	// a note (a note-tag item, Joplin's own way; checked to be exactly that link before; Nextcloud's trash bin keeps it).

	/** Largest item file changed by its properties (a note of up to this size can be moved or put into the trash). */
	public const MAX_ITEM = 16777216;
	/** Most items one notebook trash or restore changes (each is written and read back; more would run into timeouts). */
	public const MAX_TREE = 2000;
	/** Own locks of the current stage C operation (released in finally, or at shutdown). */
	private array $ownLocks = [];
	/** 0.5 E: attachment bytes written by this request whose item is not written yet: [folder .resource, sync folder, id, etag]. */
	private ?array $pendingBlob = null;

	/**
	 * C1: a new Markdown note in notebook $folderId; $title/$body from cleanTitle()/cleanBody().
	 * @return array{code: string, reason?: string, id?: string, ver?: string}
	 */
	public function createNote(string $uid, string $folderId, string $title, string $body): array {
		return $this->op($uid, $folderId, function (Folder $root) use ($folderId, $title, $body): array {
			$why = $this->folderReason($root, $folderId);
			if ($why !== null) {
				return $why;
			}
			$id = $this->newId($root);
			$content = JoplinFormat::newNote($id, $folderId, $title, $body, self::now());
			if ($content === null) {
				return ['code' => 'error', 'reason' => 'format'];
			}
			$r = $this->create($root, $id, $content);
			return $r['code'] === 'ok' ? ['code' => 'ok', 'id' => $id, 'ver' => $r['ver']] : $r;
		}, true); // the tree lock: never into a notebook going into the trash meanwhile (critic 0.5 M1)
	}

	/**
	 * C1: a new notebook at the top level ($parentId '') or below $parentId.
	 * @return array{code: string, reason?: string, id?: string}
	 */
	public function createFolder(string $uid, string $parentId, string $title): array {
		return $this->op($uid, $parentId === '' ? 'tree' : $parentId, function (Folder $root) use ($parentId, $title): array {
			if ($parentId !== '' && ($why = $this->folderReason($root, $parentId)) !== null) {
				return $why;
			}
			$id = $this->newId($root);
			$content = JoplinFormat::newNotebook($id, $parentId, $title, self::now());
			if ($content === null) {
				return ['code' => 'refused', 'reason' => 'name'];
			}
			$r = $this->create($root, $id, $content);
			return $r['code'] === 'ok' ? ['code' => 'ok', 'id' => $id] : $r;
		}, true);
	}

	/**
	 * C2: a note into another notebook (only parent_id and updated_time change). 'from' = the notebook before.
	 * @return array{code: string, reason?: string, from?: string}
	 */
	public function moveNote(string $uid, string $id, string $folderId): array {
		return $this->op($uid, $id, function (Folder $root) use ($id, $folderId): array {
			$why = $this->folderReason($root, $folderId);
			if ($why !== null) {
				return $why;
			}
			$from = '';
			$r = $this->change($root, $id, SyncItem::NOTE, function (array $item, string $bytes) use ($folderId, &$from) {
				$from = $item['parent_id'];
				if ($item['deleted']) {
					return ['code' => 'refused', 'reason' => 'trash'];
				}
				return $from === $folderId ? false : JoplinFormat::setProps($bytes, SyncItem::NOTE, ['parent_id' => $folderId], self::now());
			});
			return $r['code'] === 'ok' ? ['code' => 'ok', 'from' => $from, 'ver' => $r['ver'] ?? '', 'prev' => $r['prev'] ?? ''] : $r;
		}, true);
	}

	/**
	 * C2: a notebook below another one ($parentId) or to the top level (''); never below itself or one of its own
	 * notebooks (walked up from the target through the files, not the index).
	 * @return array{code: string, reason?: string, from?: string}
	 */
	public function moveFolder(string $uid, string $id, string $parentId): array {
		return $this->op($uid, $id, function (Folder $root) use ($id, $parentId): array {
			if ($parentId !== '') {
				$why = $this->folderReason($root, $parentId);
				if ($why !== null) {
					return $why;
				}
				for ($p = $parentId, $depth = 0; $p !== ''; $depth++) {
					if ($p === $id || $depth > 100) {
						return ['code' => 'refused', 'reason' => 'cycle'];
					}
					$f = $this->readItem($root, $p);
					$p = $f !== null && $f['type'] === SyncItem::FOLDER ? $f['parent_id'] : '';
				}
			}
			$from = '';
			$r = $this->change($root, $id, SyncItem::FOLDER, function (array $item, string $bytes) use ($parentId, &$from) {
				$from = $item['parent_id'];
				if ($item['deleted']) {
					return ['code' => 'refused', 'reason' => 'trash'];
				}
				return $from === $parentId ? false : JoplinFormat::setProps($bytes, SyncItem::FOLDER, ['parent_id' => $parentId], self::now());
			});
			return $r['code'] === 'ok' ? ['code' => 'ok', 'from' => $from] : $r;
		}, true);
	}

	/**
	 * 0.5 E: renames notebook $id to $title (cleanName), only if its current name is still $from (the name the page
	 * showed; else 'conflict': changed elsewhere meanwhile, nothing written). As Joplin's rename: the title line,
	 * updated_time and user_updated_time change, nothing else. The same name: nothing written.
	 * @return array{code: string, reason?: string, from?: string, title?: string}
	 */
	public function renameFolder(string $uid, string $id, string $title, string $from): array {
		$title = JoplinFormat::cleanName($title);
		if ($title === null) {
			return ['code' => 'refused', 'reason' => 'name'];
		}
		return $this->op($uid, $id, function (Folder $root) use ($id, $title, $from): array {
			$r = $this->change($root, $id, SyncItem::FOLDER, function (array $item, string $bytes) use ($title, $from) {
				if ($item['deleted']) {
					return ['code' => 'refused', 'reason' => 'trash'];
				}
				if ($item['title'] !== $from) {
					return ['code' => 'refused', 'reason' => 'conflict'];
				}
				return $item['title'] === $title ? false : JoplinFormat::renameFolder($bytes, $title, self::now());
			});
			return $r['code'] === 'ok' ? ['code' => 'ok', 'from' => $from, 'title' => $title] : $r;
		});
	}

	/**
	 * C3: tag $tagId on note $id (a new note-tag link; nothing if the note already has it), or with $title a tag of
	 * that name (an existing one, compared without case, else a new tag).
	 * @return array{code: string, reason?: string, tag?: array{id: string, title: string}}
	 */
	public function addTag(string $uid, string $id, string $tagId, ?string $title = null): array {
		return $this->op($uid, $id, function (Folder $root) use ($uid, $id, $tagId, $title): array {
			$note = $this->readItem($root, $id);
			if ($note === null || $note['type'] !== SyncItem::NOTE) {
				return ['code' => 'notfound'];
			}
			if ($note['encrypted']) {
				return ['code' => 'refused', 'reason' => 'encrypted'];
			}
			if ($note['deleted']) {
				return ['code' => 'refused', 'reason' => 'trash'];
			}
			// a tag by name needs the complete index: else an existing tag of that name could be missed (critic 0.5 L4)
			$items = $title !== null ? $this->items($uid, true) : $this->items($uid);
			if ($items === null) {
				return ['code' => 'busy'];
			}
			if ($title !== null) {
				$title = JoplinFormat::cleanName($title);
				if ($title === null) {
					return ['code' => 'refused', 'reason' => 'name'];
				}
				$tagId = '';
				foreach ($items as $tid => $r) {
					if ($r['t'] === SyncItem::TAG && !($r['f'] & 5) && mb_strtolower($r['n']) === mb_strtolower($title)) {
						$tagId = (string)$tid;
						break;
					}
				}
				if ($tagId === '') {
					$tagId = $this->newId($root);
					$content = JoplinFormat::newTag($tagId, $title, self::now());
					$r = $content === null ? ['code' => 'refused', 'reason' => 'name'] : $this->create($root, $tagId, $content);
					if ($r['code'] !== 'ok') {
						return $r;
					}
				}
			}
			$tag = $this->readItem($root, $tagId);
			if ($tag === null || $tag['type'] !== SyncItem::TAG) {
				return ['code' => 'notfound'];
			}
			if ($tag['encrypted']) {
				return ['code' => 'refused', 'reason' => 'encrypted'];
			}
			$out = ['code' => 'ok', 'tag' => ['id' => $tagId, 'title' => $tag['title']]];
			if ($this->tagLinks($items, $id, $tagId) !== []) {
				return $out; // already tagged
			}
			$lid = $this->newId($root);
			$content = JoplinFormat::newNoteTag($lid, $id, $tagId, self::now());
			$r = $content === null ? ['code' => 'error', 'reason' => 'format'] : $this->create($root, $lid, $content);
			return $r['code'] === 'ok' ? $out : $r;
		}, $title !== null);
	}

	/**
	 * C3: removes tag $tagId from note $id: deletes its note-tag link file(s), each checked to be exactly that link.
	 * The tag stays (for other notes).
	 * @return array{code: string, reason?: string, removed?: int}
	 */
	public function removeTag(string $uid, string $id, string $tagId): array {
		return $this->op($uid, $id, function (Folder $root) use ($uid, $id, $tagId): array {
			$removed = 0;
			foreach ($this->tagLinks($this->items($uid), $id, $tagId) as $lid) {
				try {
					$file = $root->get($lid . '.md');
				} catch (NotFoundException $e) {
					continue;
				}
				if (!$file instanceof File || $file->getSize() > 65536) {
					continue;
				}
				$this->lockFile($file);
				[, $bytes] = $this->read($root, $lid);
				$item = $bytes === null ? null : SyncItem::parse($bytes);
				if ($item === null || $item['type'] !== SyncItem::NOTE_TAG || $item['id'] !== $lid || $item['encrypted']
					|| ($item['props']['note_id'] ?? '') !== $id || ($item['props']['tag_id'] ?? '') !== $tagId) {
					$this->unlockFile();
					continue;
				}
				$this->unlockFile(); // Nextcloud's delete takes its own exclusive lock
				$this->deleteLink($file);
				$removed++;
			}
			return $removed > 0 ? ['code' => 'ok', 'removed' => $removed] : ['code' => 'notfound'];
		});
	}

	/** The only delete of the app: a note-tag link file that removeTag() has just checked. */
	private function deleteLink(File $file): void {
		$file->delete();
	}

	/**
	 * C4: an attachment for note $id: `.resource/<new id>` with $data (images without photo data if $keep is false,
	 * through ImageMeta::strip; a format that cannot be cleaned is refused), then its item `<new id>.md`; with $append
	 * the link at the end of the note's current text. The note must be editable (noteReason).
	 * @return array{code: string, reason?: string, kind?: string, id?: string, name?: string, mime?: string, size?: int,
	 *   image?: bool, markdown?: string, meta?: array, ver?: string}
	 */
	public function attach(string $uid, string $id, string $name, string $data, bool $keep, bool $append): array {
		$name = Upload::name($name);
		if ($data === '') {
			return ['code' => 'refused', 'reason' => 'empty'];
		}
		if (strlen($data) > Upload::MAX) {
			return ['code' => 'refused', 'reason' => 'toolarge'];
		}
		$kind = Upload::kind(substr($data, 0, Upload::HEAD), $name);
		if (isset($kind['refuse'])) {
			return ['code' => 'refused', 'reason' => 'type', 'kind' => $kind['refuse']];
		}
		if (!$keep) {
			$how = ImageMeta::classify(substr($data, 0, ImageMeta::HEAD), $kind['mime']);
			if ($how === ImageMeta::WITHHOLD) {
				return ['code' => 'refused', 'reason' => 'clean'];
			}
			if ($how === ImageMeta::CLEAN) {
				$data = ImageMeta::strip($data);
				if ($data === null) {
					return ['code' => 'refused', 'reason' => 'clean'];
				}
			}
		}
		$meta = $kind['image'] ? ImageMeta::info(substr($data, 0, 262144)) : [];
		return $this->op($uid, $id, function (Folder $root) use ($id, $name, $data, $kind, $meta, $append): array {
			$note = $this->readItem($root, $id);
			$why = JoplinFormat::noteReason($note, $id);
			if ($why !== null) {
				return $why === 'notfound' ? ['code' => 'notfound'] : ['code' => 'refused', 'reason' => $why];
			}
			try {
				$res = $root->get('.resource');
			} catch (NotFoundException $e) {
				$res = null;
			}
			if (!$res instanceof Folder) {
				return ['code' => 'refused', 'reason' => 'format']; // every Joplin sync target has it (syncTargetInit)
			}
			if (!$res->isCreatable() || !$root->isCreatable()) {
				return ['code' => 'refused', 'reason' => 'readonly'];
			}
			$rid = $this->newId($root);
			$item = JoplinFormat::newResource($rid, $name, $kind['mime'], $kind['ext'], strlen($data), self::now());
			if ($item === null || $res->nodeExists($rid)) {
				return ['code' => 'error', 'reason' => 'format'];
			}
			// the bytes first: a Joplin client that sees the item fetches them (an item without bytes would fail there).
			// Until the item is written they are pending: any way out before (an error, an exception, the request ending)
			// removes them again (0.5 E: no orphan .resource file), see dropPendingBlob().
			// pending before the write: a write that fails partway may leave a part of the file (critic E2 L6); the
			// id is new (checked above, 128 random bits), so a file of that name without an item is this request's
			$this->pendingBlob = [$res, $root, $rid, null];
			register_shutdown_function(fn () => $this->dropPendingBlob());
			$blob = $this->createFile($res, $rid, $data);
			if ($blob === null) {
				$this->pendingBlob = null; // nothing written by this request (a file of that name appeared: not ours)
				$this->logger->warning('Note4ALL attach: an attachment did not read back as written');
				return ['code' => 'error', 'reason' => 'unconfirmed'];
			}
			$this->pendingBlob[3] = (string)$blob->getEtag();
			if (!$this->sameBytes($blob, $data)) {
				$this->logger->warning('Note4ALL attach: an attachment did not read back as written');
				return ['code' => 'error', 'reason' => 'unconfirmed'];
			}
			$r = $this->create($root, $rid, $item);
			if ($root->nodeExists($rid . '.md')) {
				$this->pendingBlob = null; // the item is there (confirmed or not): its bytes stay with it
			}
			if ($r['code'] !== 'ok') {
				return $r;
			}
			$link = JoplinFormat::resourceLink($rid, $name, $kind['image']);
			$out = ['code' => 'ok', 'id' => $rid, 'name' => $name, 'mime' => $kind['mime'], 'size' => strlen($data), 'image' => $kind['image'],
				'markdown' => $link, 'meta' => $meta];
			if ($append) {
				$w = $this->change($root, $id, SyncItem::NOTE, function (array $item, string $bytes) use ($id, $link) {
					$why = JoplinFormat::noteReason($item, $id);
					return $why !== null ? ['code' => 'refused', 'reason' => $why]
						: JoplinFormat::rewrite($bytes, $item['title'], JoplinFormat::appendLink($item['body'], $link), self::now());
				}, JoplinFormat::MAX_EDIT);
				if ($w['code'] !== 'ok') {
					return $w + ['id' => $rid, 'markdown' => $link]; // the attachment exists; the page can insert the link
				}
				$out['ver'] = $w['ver'];
			}
			return $out;
		});
	}

	/**
	 * C4: removes the links to attachment $rid from note $id's current text (the attachment's files stay).
	 * @return array{code: string, reason?: string, removed?: int, ver?: string}
	 */
	public function unlinkResource(string $uid, string $id, string $rid): array {
		return $this->op($uid, $id, function (Folder $root) use ($id, $rid): array {
			$n = 0;
			$r = $this->change($root, $id, SyncItem::NOTE, function (array $item, string $bytes) use ($id, $rid, &$n) {
				$why = JoplinFormat::noteReason($item, $id);
				if ($why !== null) {
					return ['code' => 'refused', 'reason' => $why];
				}
				[$body, $n] = JoplinFormat::removeLinks($item['body'], $rid);
				return $n === 0 ? ['code' => 'notfound'] : JoplinFormat::rewrite($bytes, $item['title'], $body, self::now());
			}, JoplinFormat::MAX_EDIT);
			return $r['code'] === 'ok' ? ['code' => 'ok', 'removed' => $n, 'ver' => $r['ver']] : $r;
		});
	}

	/**
	 * C5: a note into Joplin's trash (deleted_time; never deleted here).
	 * @return array{code: string, reason?: string}
	 */
	public function trashNote(string $uid, string $id): array {
		return $this->op($uid, $id, fn (Folder $root): array => $this->change($root, $id, SyncItem::NOTE,
			fn (array $item, string $bytes) => $item['deleted'] ? false
				: JoplinFormat::setProps($bytes, SyncItem::NOTE, ['deleted_time' => JoplinFormat::NOW], self::now())));
	}

	/**
	 * 0.6 P1 (D-cad): the marks of a notebook or note. $icon (notebooks only): one emoji, '' = remove, null = leave;
	 * Joplin's own prop `icon` (UserData::icon). $meta: fields of the Multitool's user_data entry `m` (o order, f
	 * favourite, c colour; p pin = own key `pin`, D-cb1; null value = remove; notes: f/p only), spliced by UserData::setMeta so other entries
	 * stay byte-identical. Written by change() (conditional, read back); nothing changes: nothing written ('same').
	 * Refused: trash, encrypted, 'userdata' (user_data not ours to change: not JSON, a newer Multitool version).
	 * @param array<string, mixed> $meta
	 * @return array{code: string, reason?: string, same?: bool}
	 */
	public function setMarks(string $uid, string $id, int $type, ?string $icon, array $meta): array {
		return $this->op($uid, $id, function (Folder $root) use ($id, $type, $icon, $meta): array {
			$r = $this->change($root, $id, $type, function (array $item, string $bytes) use ($type, $icon, $meta) {
				if ($item['deleted']) {
					return ['code' => 'refused', 'reason' => 'trash'];
				}
				$set = [];
				if ($icon !== null && $type === SyncItem::FOLDER) {
					$v = UserData::icon($icon === '' ? null : $icon);
					if ($v === null) {
						return ['code' => 'refused', 'reason' => 'icon'];
					}
					if ($v !== ($item['props']['icon'] ?? '')) {
						$set['icon'] = $v;
					}
				}
				if ($meta !== []) {
					$old = $item['props']['user_data'] ?? '';
					$v = UserData::setMeta($old, $meta, self::now());
					if ($v === null) {
						return ['code' => 'refused', 'reason' => 'userdata'];
					}
					if ($v !== $old) {
						$set['user_data'] = $v;
					}
				}
				return $set === [] ? false : JoplinFormat::setProps($bytes, $type, $set, self::now());
			});
			return $r['code'] === 'ok' ? ['code' => 'ok', 'same' => !empty($r['same'])] + array_intersect_key($r, ['ver' => 1, 'prev' => 1]) : $r;
		});
	}

	/**
	 * 0.6 P1: several notes/notebooks moved ($action 'move', into $target; notebooks: '' = top level) or into the trash
	 * ('trash'), one after the other through the single operations (moveNote/moveFolder/trashNote/trashFolder, each
	 * with its own locks, checks and read-back). Stops at the first item that is not 'ok' (nothing after it is
	 * touched); every item is reported: code ok|refused|busy|notfound|error (+ reason; a moved note + ver/prev), or
	 * 'skipped' after a stop; after BULK_SECONDS the rest is 'skipped' (the first of them with reason 'time').
	 * @param list<array{type: string, id: string}> $items
	 * @return array{code: string, done: int, results: list<array<string, mixed>>, stopped?: string}
	 */
	private const BULK_SECONDS = 20;

	public function bulk(string $uid, string $action, array $items, string $target): array {
		$results = [];
		$done = 0;
		$stopped = null;
		$until = microtime(true) + self::BULK_SECONDS;
		foreach ($items as $it) {
			$row = ['type' => $it['type'], 'id' => $it['id']];
			if ($stopped === null && $done > 0 && microtime(true) > $until) {
				// out of time: the answer must reach the page (PHP's time limit would lose it); the rest is not touched
				$stopped = $it['id'];
				$results[] = $row + ['code' => 'skipped', 'reason' => 'time'];
				continue;
			}
			if ($stopped !== null) {
				$results[] = $row + ['code' => 'skipped'];
				continue;
			}
			$note = $it['type'] === 'note';
			$r = match (true) {
				$action === 'trash' && $note => $this->trashNote($uid, $it['id']),
				$action === 'trash' => $this->trashFolder($uid, $it['id']),
				$note => $this->moveNote($uid, $it['id'], $target),
				default => $this->moveFolder($uid, $it['id'], $target),
			};
			$row['code'] = $r['code'] ?? 'error';
			$row += array_intersect_key($r, ['reason' => 1, 'ver' => 1, 'prev' => 1]);
			$results[] = $row;
			if ($row['code'] === 'ok') {
				$done++;
			} else {
				$stopped = $it['id'];
			}
		}
		return ['code' => 'ok', 'done' => $done, 'results' => $results] + ($stopped !== null ? ['stopped' => $stopped] : []);
	}

	/**
	 * C5: a note back from the trash, into its notebook, or into $folderId if that one is gone or in the trash
	 * ('parent' if no $folderId was given then).
	 * @return array{code: string, reason?: string, folder?: string}
	 */
	public function untrashNote(string $uid, string $id, string $folderId = ''): array {
		return $this->op($uid, $id, function (Folder $root) use ($id, $folderId): array {
			if ($folderId !== '' && ($why = $this->folderReason($root, $folderId)) !== null) {
				return $why;
			}
			$to = '';
			$r = $this->change($root, $id, SyncItem::NOTE, function (array $item, string $bytes) use ($root, $folderId, &$to) {
				$to = $item['parent_id'];
				$set = ['deleted_time' => '0'];
				if ($folderId !== '' && $folderId !== $to) {
					$set['parent_id'] = $to = $folderId;
				} elseif ($this->folderReason($root, $to) !== null) {
					return ['code' => 'refused', 'reason' => 'parent'];
				}
				return !$item['deleted'] && !isset($set['parent_id']) ? false : JoplinFormat::setProps($bytes, SyncItem::NOTE, $set, self::now());
			});
			return $r['code'] === 'ok' ? ['code' => 'ok', 'folder' => $to] : $r;
		}, true);
	}

	/**
	 * C5: a notebook into the trash with everything in it (notes, notebooks below; as Joplin: one deleted_time for
	 * all). Children first, the notebook last. Needs a complete index (else busy).
	 * @return array{code: string, reason?: string, notes?: int, folders?: int}
	 */
	public function trashFolder(string $uid, string $id): array {
		return $this->op($uid, $id, function (Folder $root) use ($uid, $id): array {
			$items = $this->items($uid, true);
			if ($items === null) {
				return ['code' => 'busy'];
			}
			$top = $this->readItem($root, $id);
			if ($top === null || $top['type'] !== SyncItem::FOLDER) {
				return ['code' => 'notfound'];
			}
			if ($top['encrypted']) {
				return ['code' => 'refused', 'reason' => 'encrypted'];
			}
			if ($top['deleted']) {
				return ['code' => 'ok', 'notes' => 0, 'folders' => 0];
			}
			[$folders, $notes] = self::below($items, $id);
			foreach (array_merge($folders, $notes) as $cid) {
				if (((int)($items[$cid]['f'] ?? 0)) & 4) {
					return ['code' => 'refused', 'reason' => 'encrypted'];
				}
			}
			if (count($folders) + count($notes) > self::MAX_TREE) {
				return ['code' => 'refused', 'reason' => 'toomany', 'max' => self::MAX_TREE];
			}
			// an earlier run of the online view that stopped midway (0.5 E): its items get this run's time too, so that
			// restoring the notebook brings everything back in one step. Never the earlier (older) time for the rest:
			// Joplin deletes items for good by their deleted_time (after the period set there), an older one would bring
			// that day closer. Only a recorded run of this notebook (or one below it) in this sync folder counts, never
			// items that merely share a time (critic 0.5 E3 M1: Joplin's multi-select delete gives notes one time).
			$rootId = (string)$root->getId();
			$mine = array_flip(array_merge([$id], $folders));
			$runTimes = [];
			foreach ($this->settings->trashRuns($uid) as $run) {
				if ($run['root'] === $rootId && isset($mine[$run['folder']])) {
					$runTimes[$run['t']] = true;
				}
			}
			$old = self::interrupted($items, array_merge($folders, $notes), $runTimes);
			$t = (string)self::now();
			$this->settings->addTrashRun($uid, $rootId, $id, $t); // before the first write: a stop leaves the record
			$count = ['notes' => 0, 'folders' => 0];
			$steps = array_merge(array_map(fn ($n) => [$n, SyncItem::NOTE], $notes), array_map(fn ($f) => [$f, SyncItem::FOLDER], array_reverse($folders)));
			foreach ($steps as [$cid, $type]) {
				$r = $this->change($root, $cid, $type, fn (array $item, string $bytes) => $item['deleted'] && ($old === null || ($item['props']['deleted_time'] ?? '') !== $old) ? false
					: JoplinFormat::setProps($bytes, $type, ['deleted_time' => $t], self::now()), self::MAX_ITEM, true);
				if ($r['code'] === 'ok' && empty($r['same'])) {
					$count[$type === SyncItem::NOTE ? 'notes' : 'folders']++;
				} elseif ($r['code'] !== 'ok' && $r['code'] !== 'notfound') {
					return $r + $count; // stopped: what is done so far stays (each item is valid on its own)
				}
			}
			// the notebook itself under the operation's own lock (taken in op())
			$r = $this->change($root, $id, SyncItem::FOLDER, fn (array $item, string $bytes) => $item['deleted'] ? false
				: JoplinFormat::setProps($bytes, SyncItem::FOLDER, ['deleted_time' => $t], self::now()));
			if ($r['code'] !== 'ok') {
				return $r + $count;
			}
			// done: the whole notebook is in the trash now, no record of it (or of one below it) is needed any more
			$this->settings->removeTrashRuns($uid, array_merge([$t], array_map('strval', array_keys($runTimes))));
			return ['code' => 'ok'] + $count;
		}, true);
	}

	/**
	 * C5: a notebook back from the trash with what went into it together (same deleted_time); to the top level if its
	 * parent is gone or in the trash ('top' true). The notebook first, then the notebooks below, then the notes.
	 * @return array{code: string, reason?: string, notes?: int, folders?: int, top?: bool}
	 */
	public function untrashFolder(string $uid, string $id): array {
		return $this->op($uid, $id, function (Folder $root) use ($uid, $id): array {
			$items = $this->items($uid, true);
			if ($items === null) {
				return ['code' => 'busy'];
			}
			if (array_sum(array_map('count', self::below($items, $id))) > self::MAX_TREE) {
				return ['code' => 'refused', 'reason' => 'toomany', 'max' => self::MAX_TREE];
			}
			return $this->restoreFolder($root, $items, $id);
		}, true);
	}

	/**
	 * A notebook back from the trash, then the notebooks and notes below it that went into the trash at the same time.
	 * @return array{code: string, reason?: string, notes?: int, folders?: int, top?: bool}
	 */
	private function restoreFolder(Folder $root, array $items, string $id, ?string $expect = null): array {
		$top = $this->readItem($root, $id);
		if ($top === null || $top['type'] !== SyncItem::FOLDER) {
			return ['code' => 'notfound'];
		}
		$t = (string)($top['props']['deleted_time'] ?? '0');
		if (!$top['deleted'] || ($expect !== null && $t !== $expect)) { // a group restore: trashed again meanwhile = not ours
			return ['code' => 'ok', 'notes' => 0, 'folders' => 0, 'top' => false, 'same' => true];
		}
		$toTop = $top['parent_id'] !== '' && $this->folderReason($root, $top['parent_id']) !== null;
		$set = ['deleted_time' => '0'] + ($toTop ? ['parent_id' => ''] : []);
		$r = $this->change($root, $id, SyncItem::FOLDER, fn (array $item, string $bytes) => ($item['props']['deleted_time'] ?? '') !== $t ? ['code' => 'refused', 'reason' => 'conflict']
			: JoplinFormat::setProps($bytes, SyncItem::FOLDER, $set, self::now()));
		if ($r['code'] !== 'ok') {
			return $r;
		}
		[$folders, $notes] = self::below($items, $id);
		$count = ['notes' => 0, 'folders' => 0];
		// what went into the trash with it: Joplin's own notebook trash (Folder.batchDelete) gives the notes, the
		// notebooks below and the notebook times some milliseconds apart, so within WINDOW ms of the notebook's time
		// (also Note4ALL's own: one time). Only below a notebook that is back (or was never in the trash): what is inside
		// a sub-notebook that stays in the trash stays with it. Deleted on their own outside the window: stay.
		$back = [$id => true];
		$steps = array_merge(array_map(fn ($f) => [$f, SyncItem::FOLDER], $folders), array_map(fn ($n) => [$n, SyncItem::NOTE], $notes));
		foreach ($steps as [$cid, $type]) {
			$r = $this->change($root, $cid, $type, function (array $item, string $bytes) use ($t, $type, $items, &$back) {
				$p = $item['parent_id'];
				$under = isset($back[$p]) || (isset($items[$p]) && !($items[$p]['f'] & 1));
				$dt = (string)($item['props']['deleted_time'] ?? '');
				if (!$item['deleted'] || !$under || !preg_match('/^[1-9][0-9]{0,15}\z/', $dt) || abs((int)$dt - (int)$t) > self::WINDOW) {
					return false;
				}
				return JoplinFormat::setProps($bytes, $type, ['deleted_time' => '0'], self::now());
			}, self::MAX_ITEM, true);
			if ($r['code'] === 'ok' && empty($r['same'])) {
				$count[$type === SyncItem::NOTE ? 'notes' : 'folders']++;
				if ($type === SyncItem::FOLDER) {
					$back[$cid] = true;
				}
			} elseif ($r['code'] !== 'ok' && $r['code'] !== 'notfound') {
				return $r + $count + ['top' => $toTop];
			}
		}
		return ['code' => 'ok', 'top' => $toTop] + $count;
	}

	/**
	 * 0.5 E: what went into the trash together at time $t and is not inside another item of the trash, back as a whole:
	 * the rest of a notebook trash that stopped midway (its notebook is not in the trash), or of a restore that stopped
	 * midway. Notebooks with what went in with them (restoreFolder), notes into their notebook; a note whose notebook is
	 * gone or in the trash stays in the trash ('left': restore it on its own, choosing where).
	 * @return array{code: string, reason?: string, notes?: int, folders?: int, left?: int}
	 */
	public function untrashGroup(string $uid, string $t): array {
		if (!preg_match('/^[1-9][0-9]{0,15}\z/', $t)) {
			return ['code' => 'notfound'];
		}
		return $this->op($uid, 'tree', function (Folder $root) use ($uid, $t): array {
			$items = $this->items($uid, true);
			if ($items === null) {
				return ['code' => 'busy'];
			}
			$members = TrashGroups::byTime($items)[$t] ?? [];
			if ($members === []) {
				return ['code' => 'notfound'];
			}
			$n = count($members);
			foreach ($members as $mid) {
				if ($items[$mid]['t'] === SyncItem::FOLDER) {
					$n += array_sum(array_map('count', self::below($items, $mid)));
				}
			}
			if ($n > self::MAX_TREE) {
				return ['code' => 'refused', 'reason' => 'toomany', 'max' => self::MAX_TREE];
			}
			$count = ['notes' => 0, 'folders' => 0, 'left' => 0];
			// notebooks first: a note of this time may be in one of them (then it comes back with it)
			usort($members, fn ($a, $b) => $items[$b]['t'] <=> $items[$a]['t']);
			foreach ($members as $mid) {
				if ($items[$mid]['t'] === SyncItem::FOLDER) {
					$this->own('n4a-edit/' . substr(hash('sha256', $root->getId() . '/' . $mid), 0, 40));
					try {
						$r = $this->restoreFolder($root, $items, $mid, $t);
					} finally {
						$key = (string)array_pop($this->ownLocks);
						try {
							$this->locks->releaseLock($key, ILockingProvider::LOCK_EXCLUSIVE);
						} catch (\Throwable $e) {
						}
					}
					if ($r['code'] !== 'ok') {
						return $r + $count;
					}
					if (!empty($r['same'])) {
						continue; // restored or trashed again elsewhere meanwhile: left as it is (critic E2 L4)
					}
					$count['folders'] += ($r['folders'] ?? 0) + 1;
					$count['notes'] += $r['notes'] ?? 0;
					continue;
				}
				$r = $this->change($root, $mid, SyncItem::NOTE, function (array $item, string $bytes) use ($root, $t) {
					if (!$item['deleted'] || ($item['props']['deleted_time'] ?? '') !== $t) {
						return false; // changed meanwhile (restored or trashed again elsewhere): left as it is
					}
					return $this->folderReason($root, $item['parent_id']) !== null ? ['code' => 'refused', 'reason' => 'parent']
						: JoplinFormat::setProps($bytes, SyncItem::NOTE, ['deleted_time' => '0'], self::now());
				}, self::MAX_ITEM, true);
				if ($r['code'] === 'refused' && ($r['reason'] ?? '') === 'parent') {
					$count['left']++;
				} elseif ($r['code'] === 'ok' && empty($r['same'])) {
					$count['notes']++;
				} elseif ($r['code'] !== 'ok' && $r['code'] !== 'notfound') {
					return $r + $count;
				}
			}
			return ['code' => 'ok'] + $count;
		}, true);
	}

	/** The time of an interrupted trash of the notebook with these items below it (two or more of them in the trash, all
	 * not inside another notebook of the trash, at one time that is a recorded run of it: $runs), or null. */
	private static function interrupted(array $items, array $below, array $runs): ?string {
		$times = [];
		foreach (TrashGroups::byTime($items) as $t => $ids) {
			if (isset($runs[(string)$t]) && array_intersect($ids, $below) !== []) {
				$times[] = (string)$t;
			}
		}
		return count($times) === 1 ? $times[0] : null;
	}

	// ---- stage C helpers ----

	/**
	 * Runs a stage C operation: the checks of the sync target, the own lock of the item $lockId (and of the tree with
	 * $tree), the exceptions as results; the index is forgotten afterwards (the next request reads the change).
	 */
	private function op(string $uid, string $lockId, callable $fn, bool $tree = false): array {
		$root = $this->folder($uid, preg_match(SyncItem::ID, $lockId) ? $lockId : str_repeat('0', 32));
		if (is_array($root)) {
			return $root;
		}
		try {
			if ($tree) {
				$this->own('n4a-tree/' . substr(hash('sha256', (string)$root->getId()), 0, 40));
			}
			$this->own('n4a-edit/' . substr(hash('sha256', $root->getId() . '/' . $lockId), 0, 40));
			register_shutdown_function(fn () => $this->releaseOwn());
			if ($this->joplinLocked($root)) {
				return ['code' => 'busy'];
			}
			return $fn($root);
		} catch (LockedException $e) {
			return ['code' => 'busy'];
		} catch (NotPermittedException $e) {
			return ['code' => 'refused', 'reason' => 'readonly'];
		} catch (StorageNotAvailableException|StorageInvalidException $e) {
			return ['code' => 'error', 'reason' => 'storage'];
		} catch (NotEnoughSpaceException $e) {
			return ['code' => 'refused', 'reason' => 'quota'];
		} catch (\Exception $e) {
			$this->logger->warning('Note4ALL write: failed: ' . get_class($e));
			return ['code' => 'error', 'reason' => 'write'];
		} finally {
			$this->dropPendingBlob();
			$this->unlockFile();
			$this->releaseOwn();
			$this->index->reset();
		}
	}

	/**
	 * 0.5 E: removes attachment bytes this request wrote whose item was not written (an orphan `.resource/<id>`
	 * otherwise): only if there is still no item `<id>.md` (else the bytes belong to it) and the file is still the one
	 * written here (same ETag). Runs in op()'s finally and at shutdown (a request ended by a fatal error or timeout).
	 */
	private function dropPendingBlob(): void {
		$p = $this->pendingBlob;
		$this->pendingBlob = null;
		if ($p === null) {
			return;
		}
		[$res, $root, $rid] = $p;
		try {
			if ($root->nodeExists($rid . '.md')) {
				return;
			}
			$blob = $res->get($rid);
			if ($blob instanceof File && ($p[3] === null || (string)$blob->getEtag() === $p[3])) {
				$this->deleteBlob($blob);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Note4ALL attach: unused attachment bytes could not be removed: ' . get_class($e));
		}
	}

	/** The second delete of the app: attachment bytes of this request without an item (dropPendingBlob() checked it). */
	private function deleteBlob(File $file): void {
		$file->delete();
	}

	/** Takes an own exclusive lock (LockedException: another request has it: busy). */
	private function own(string $key): void {
		$this->locks->acquireLock($key, ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL write');
		$this->ownLocks[] = $key;
	}

	private function releaseOwn(): void {
		while (($key = array_pop($this->ownLocks)) !== null) {
			try {
				$this->locks->releaseLock($key, ILockingProvider::LOCK_EXCLUSIVE);
			} catch (\Throwable $e) {
			}
		}
	}

	/**
	 * Changes one item file: Nextcloud's shared lock, the current bytes, $change(item, bytes) gives the new content
	 * (false: nothing to change, an array: a refusal, null: the builder refused = error format), checked, written, read back. 'same' marks "nothing changed".
	 * @return array{code: string, reason?: string, ver?: string, same?: bool}
	 */
	private function change(Folder $root, string $id, int $type, callable $change, int $max = self::MAX_ITEM, bool $lockEach = false): array {
		$mine = false;
		try {
			if ($lockEach) {
				$this->own('n4a-edit/' . substr(hash('sha256', $root->getId() . '/' . $id), 0, 40));
				$mine = true;
			}
			try {
				$node = $root->get($id . '.md');
			} catch (NotFoundException $e) {
				return ['code' => 'notfound'];
			}
			if (!$node instanceof File) {
				return ['code' => 'notfound'];
			}
			$this->lockFile($node);
			[$file, $bytes] = $this->read($root, $id, $max);
			if ($file === null) {
				return ['code' => 'notfound'];
			}
			if ($bytes === null) {
				return ['code' => 'refused', 'reason' => 'toolarge'];
			}
			$item = SyncItem::parse($bytes);
			if ($item === null || $item['id'] !== $id || $item['type'] !== $type) {
				return ['code' => 'notfound'];
			}
			if ($item['encrypted']) {
				return ['code' => 'refused', 'reason' => 'encrypted'];
			}
			// prev: the version that is changed, taken before the write (the file object's ETag changes with it); a page
			// with the note open checks it is the one it has (critic merge 0.5 B1)
			$prev = JoplinFormat::version((string)$file->getEtag(), $bytes);
			$new = $change($item, $bytes);
			if (is_array($new)) {
				return $new;
			}
			if ($new === false) {
				return ['code' => 'ok', 'same' => true, 'ver' => $prev, 'prev' => $prev];
			}
			if (!is_string($new)) { // the builder could not make a valid item (never "ok" without writing; critic 0.5 H1)
				$this->logger->warning('Note4ALL write: a change could not be built for an item (format)');
				return ['code' => 'error', 'reason' => 'format'];
			}
			if (!$file->isUpdateable()) {
				return ['code' => 'refused', 'reason' => 'readonly'];
			}
			$this->beforeWrite($file);
			$this->writeFile($file, $new);
			[$after, $back] = $this->readBack($root, $id, $max);
			if ($after === null || $back !== $new) {
				$this->logger->warning('Note4ALL write: a changed item did not read back as written');
				return ['code' => 'error', 'reason' => 'unconfirmed'];
			}
			return ['code' => 'ok', 'ver' => JoplinFormat::version((string)$after->getEtag(), $back), 'prev' => $prev];
		} finally {
			$this->unlockFile();
			if ($mine) {
				$key = (string)array_pop($this->ownLocks);
				try {
					$this->locks->releaseLock($key, ILockingProvider::LOCK_EXCLUSIVE);
				} catch (\Throwable $e) {
				}
			}
		}
	}

	/** A new item file `<id>.md`, read back. */
	private function create(Folder $root, string $id, string $content): array {
		if (!$root->isCreatable()) {
			return ['code' => 'refused', 'reason' => 'readonly'];
		}
		$f = $this->createFile($root, $id . '.md', $content);
		[$file, $back] = $this->readBack($root, $id);
		if ($f === null || $file === null || $back !== $content) {
			$this->logger->warning('Note4ALL write: a new item did not read back as written');
			return ['code' => 'error', 'reason' => 'unconfirmed'];
		}
		return ['code' => 'ok', 'ver' => JoplinFormat::version((string)$file->getEtag(), $back)];
	}

	/** Whether an attachment file holds exactly $data (read in parts). */
	private function sameBytes(File $file, string $data): bool {
		try {
			if ($file->getSize() !== strlen($data)) {
				return false;
			}
			$h = $file->fopen('r');
			if ($h === false) {
				return false;
			}
			$ok = true;
			for ($at = 0; $ok && !feof($h);) {
				$part = fread($h, 1048576);
				if ($part === false) {
					$ok = false;
					break;
				}
				$ok = substr($data, $at, strlen($part)) === $part;
				$at += strlen($part);
			}
			fclose($h);
			return $ok && $at === strlen($data);
		} catch (\Exception $e) {
			return false;
		}
	}

	/** A random new item id that is not a file of the sync folder (a clash of 128 random bits: tried again). */
	private function newId(Folder $root): string {
		for ($try = 0; $try < 5; $try++) {
			$id = bin2hex(random_bytes(16));
			if (!$root->nodeExists($id . '.md')) {
				return $id;
			}
		}
		throw new \RuntimeException('no free id');
	}

	/** An item read from its file (no lock; for checks of other items than the one written), or null. */
	private function readItem(Folder $root, string $id): ?array {
		if (!preg_match(SyncItem::ID, $id)) {
			return null;
		}
		[, $bytes] = $this->read($root, $id, self::MAX_ITEM); // LockedException passes through: busy
		$item = $bytes === null ? null : SyncItem::parse($bytes);
		return $item !== null && $item['id'] === $id ? $item : null;
	}

	/** Why notebook $id cannot take notes or notebooks: not found, in the trash, encrypted; null if it can. */
	private function folderReason(Folder $root, string $id): ?array {
		$f = $this->readItem($root, $id);
		if ($f === null || $f['type'] !== SyncItem::FOLDER) {
			return ['code' => 'refused', 'reason' => 'notfolder'];
		}
		if ($f['encrypted']) {
			return ['code' => 'refused', 'reason' => 'encrypted'];
		}
		return $f['deleted'] ? ['code' => 'refused', 'reason' => 'trash'] : null;
	}

	/** The index items of the user's sync folder, brought up to date; with $complete null while it is incomplete. */
	private function items(string $uid, bool $complete = false): ?array {
		$this->index->reset();
		$idx = $this->index->load($uid, 5.0);
		if ($idx === null || !$idx['built'] || ($complete && !$idx['complete'])) {
			return $complete ? null : ($idx['items'] ?? []);
		}
		return $idx['items'];
	}

	/** Ids of the note-tag links of tag $tagId on note $id. */
	private function tagLinks(array $items, string $id, string $tagId): array {
		$out = [];
		foreach ($items as $lid => $r) {
			if ($r['t'] === SyncItem::NOTE_TAG && ($r['note'] ?? '') === $id && ($r['tag'] ?? '') === $tagId) {
				$out[] = (string)$lid;
			}
		}
		return $out;
	}

	/**
	 * The notebooks below $id (top-down) and the notes in it and in them, from the index (loops in broken data stop).
	 * @return array{0: list<string>, 1: list<string>}
	 */
	private static function below(array $items, string $id): array {
		$byParent = [];
		foreach ($items as $iid => $r) {
			if ($r['t'] === SyncItem::FOLDER || $r['t'] === SyncItem::NOTE) {
				$byParent[$r['p']][$r['t']][] = (string)$iid;
			}
		}
		$folders = [];
		$seen = [$id => true];
		for ($queue = [$id]; $queue !== [];) {
			$p = array_shift($queue);
			foreach ($byParent[$p][SyncItem::FOLDER] ?? [] as $c) {
				if (!isset($seen[$c])) {
					$seen[$c] = true;
					$folders[] = $c;
					$queue[] = $c;
				}
			}
		}
		$notes = [];
		foreach (array_merge([$id], $folders) as $f) {
			foreach ($byParent[$f][SyncItem::NOTE] ?? [] as $n) {
				$notes[] = $n;
			}
		}
		return [$folders, $notes];
	}
}
