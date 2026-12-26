<?php

// Unit test of NoteWriter (edit in the online view, 0.4) against in-memory stand-ins for the OCP file nodes and the
// locking provider (no Nextcloud needed). Covers what the HTTP checks cannot force: the own lock n4a-edit/… (two saves
// of one note never run at once; it is taken before the file is read and always released), Nextcloud's file lock
// while writing (busy, nothing written), a write that does not read back as written, and that a conflict copy never
// replaces an existing file.
// Run: php tests/online/unit-writer.php   (exit code 0 = all pass)
declare(strict_types=1);

namespace OCP\Files {
	class NotFoundException extends \Exception {}
	class NotPermittedException extends \Exception {}
	class StorageInvalidException extends \Exception {}
	class StorageNotAvailableException extends \Exception {}
	class NotEnoughSpaceException extends \Exception {}
	interface Node {}
	interface File extends Node {}
	interface Folder extends Node {}
	interface IRootFolder {}
}
namespace OCP\Lock {
	interface ILockingProvider {
		public const LOCK_SHARED = 1;
		public const LOCK_EXCLUSIVE = 2;
	}
	class LockedException extends \Exception {}
}
namespace OCP {
	interface IConfig {}
	interface IAppConfig {}
}
namespace OCP\EventDispatcher {
	class Event {}
	interface IEventDispatcher {}
}
namespace OCP\Files\Events\Node {
	class BeforeNodeWrittenEvent extends \OCP\EventDispatcher\Event {
		public function __construct(private $node) {}
		public function getNode() { return $this->node; }
	}
}
namespace Psr\Log {
	interface LoggerInterface {}
}

namespace {
	use OCA\Note4All\Online\Index;
	use OCA\Note4All\Online\JoplinFormat;
	use OCA\Note4All\Online\NoteWriter;
	use OCA\Note4All\Online\SyncItem;
	use OCA\Note4All\Online\TrashGroups;
	use OCA\Note4All\Service\OnlineSettings;
	use OCP\Files\NotFoundException;
	use OCP\Lock\LockedException;

	$lib = __DIR__ . '/../../app/note4all/lib';
	foreach (['Service/OnlineSettings.php', 'Online/SyncItem.php', 'Online/JoplinFormat.php', 'Online/Index.php', 'Online/Upload.php', 'Online/ImageMeta.php', 'Online/TrashGroups.php', 'Online/NoteWriter.php'] as $f) {
		require $lib . '/' . $f;
	}

	$fail = 0;
	$n = 0;
	function check(string $name, bool $ok, string $detail = ''): void {
		global $fail, $n;
		$n++;
		if (!$ok) {
			$fail++;
			echo "FAIL $name" . ($detail !== '' ? ": $detail" : '') . "\n";
		}
	}

	function eq(string $name, $want, $got): void {
		check($name, $want === $got, 'want ' . json_encode($want) . ', got ' . json_encode($got));
	}

	/** Everything that happens, in order (reads, writes, locks). */
	$log = [];
	function logged(string $what): void {
		global $log;
		$log[] = $what;
	}

	class MemFile implements \OCP\Files\File {
		public bool $lockedForWrite = false;
		public ?string $readBackAs = null;
		public function __construct(public MemFolder $d, public string $name) {}
		public function getName(): string { return $this->name; }
		public function getSize(): int { return strlen($this->d->files[$this->name][0]); }
		public function getMTime(): int { return $this->d->files[$this->name][1]; }
		public function getEtag(): string { return $this->d->files[$this->name][2]; }
		public function isReadable(): bool { return true; }
		public function isUpdateable(): bool { return true; }
		public function fopen(string $mode) {
			logged('read ' . $this->name);
			$h = fopen('php://memory', 'w+');
			fwrite($h, $this->d->readBack[$this->name] ?? $this->d->files[$this->name][0]);
			rewind($h);
			if (isset($GLOBALS['onRead'])) {
				($GLOBALS['onRead'])($this->name);
			}
			return $h;
		}
		public function getId(): int { return crc32($this->name); }
		public function delete(): void {
			logged('delete ' . $this->name);
			unset($this->d->files[$this->name]);
		}
		/** Nextcloud's file lock of this file (View::lockFile/unlockFile through the node). */
		public function lock(int $type): void {
			logged('flock ' . $type . ' ' . $this->name);
			$this->d->flock($this->name, $type);
		}
		public function unlock(int $type): void {
			logged('funlock ' . $type . ' ' . $this->name);
			$this->d->funlock($this->name, $type);
		}
		/** As View::file_put_contents: own shared lock, pre hooks (BeforeNodeWrittenEvent), shared -> exclusive, write. */
		public function putContent($data): void {
			if (isset($GLOBALS['beforePut'])) { // the window between the version check and the write
				($GLOBALS['beforePut'])($this->name);
			}
			$this->d->flock($this->name, 1);
			if ($this->d->hooks) {
				($GLOBALS['events'])->dispatchTyped(new \OCP\Files\Events\Node\BeforeNodeWrittenEvent($this));
			}
			if ($this->d->writeLocked || ($this->d->fl[$this->name]['s'] ?? 0) !== 1) {
				$this->d->funlock($this->name, 1);
				logged('write refused ' . $this->name);
				throw new LockedException('locked');
			}
			logged('write ' . $this->name);
			$this->d->files[$this->name] = [(string)$data, time(), bin2hex(random_bytes(4))];
			$this->d->funlock($this->name, 1);
			if (isset($GLOBALS['onWrite'])) {
				($GLOBALS['onWrite'])();
			}
		}
	}
	class MemFolder implements \OCP\Files\Folder {
		/** @var array<string, array{0: string, 1: int, 2: string}> name => content, mtime, etag */
		public array $files = [];
		public array $readBack = [];
		public bool $writeLocked = false;
		public ?MemFolder $locks = null;
		public int $fid = 7;
		/** Nextcloud's file locks: name => ['s' => shared count, 'x' => exclusive] */
		public array $fl = [];
		/** View emits its pre hooks (BeforeNodeWrittenEvent) between its shared lock and the exclusive one. */
		public bool $hooks = true;
		public function flock(string $name, int $type): void {
			$l = $this->fl[$name] ?? ['s' => 0, 'x' => false];
			if ($l['x'] || ($type === 2 && $l['s'] > 0)) {
				throw new LockedException($name);
			}
			$type === 2 ? $l['x'] = true : $l['s']++;
			$this->fl[$name] = $l;
		}
		public function funlock(string $name, int $type): void {
			$l = $this->fl[$name] ?? ['s' => 0, 'x' => false];
			$type === 2 ? $l['x'] = false : $l['s'] = max(0, $l['s'] - 1);
			$this->fl[$name] = $l;
		}
		/** A Joplin client's WebDAV PUT (Sabre: shared lock, then exclusive): 423 while anybody else holds the file. */
		public function joplinPut(string $name, string $content): int {
			try {
				$this->flock($name, 1);
			} catch (LockedException $e) {
				return 423;
			}
			if (($this->fl[$name]['s'] ?? 0) !== 1) {
				$this->funlock($name, 1);
				logged('joplin put refused ' . $name);
				return 423;
			}
			logged('joplin put ' . $name);
			$this->files[$name] = [$content, time(), bin2hex(random_bytes(4))];
			$this->funlock($name, 1);
			return 204;
		}
		public function noLocks(): bool { return array_filter($this->fl, fn ($l) => $l['s'] > 0 || $l['x']) === []; }
		public function getId(): int { return $this->fid; }
		/** @var array<string, MemFolder> sub-folders (e.g. .resource) */
		public array $dirs = [];
		public function get(string $name) {
			if ($name === 'locks' && $this->locks !== null) {
				return $this->locks;
			}
			if (isset($this->dirs[$name])) {
				return $this->dirs[$name];
			}
			if (!isset($this->files[$name])) {
				throw new NotFoundException($name);
			}
			return new MemFile($this, $name);
		}
		public function nodeExists(string $name): bool { return ($name === 'locks' && $this->locks !== null) || isset($this->files[$name]); }
		public function isCreatable(): bool { return true; }
		public function getDirectoryListing(): array { return array_map(fn ($k) => new MemFile($this, $k), array_keys($this->files)); }
		public function newFile(string $name, $content = null): MemFile {
			logged('new ' . $name);
			if (isset($GLOBALS['onNew'])) { // a failing storage: throws, or changes what lands
				($GLOBALS['onNew'])($this, $name);
			}
			$this->files[$name] = [(string)$content, time(), 'new'];
			if (isset($GLOBALS['afterNew'])) {
				($GLOBALS['afterNew'])($this, $name);
			}
			return new MemFile($this, $name);
		}
	}
	class FakeIndex extends Index {
		/** @var array<string, array> what the stored index knows (id => row) */
		public array $items = [];
		public function __construct(public ?MemFolder $folder) {}
		public function syncFolder(string $uid, bool &$missing = false): ?\OCP\Files\Folder { return $this->folder; }
		public function load(string $uid, float $budget = 0.0): ?array { return ['built' => true, 'complete' => true, 'items' => $this->items]; }
		public function storedItems(string $uid, int $folderId): array { return $folderId === ($this->folder?->fid) ? $this->items : []; }
		public function reset(): void {}
	}
	class FakeSettings extends OnlineSettings {
		public function __construct(public bool $on = true) {}
		public function editEnabled(): bool { return $this->on; }
		public int $copies = 0;
		public function copyAllowed(string $uid): bool { return $this->copies < self::COPIES_PER_HOUR; }
		public function countCopy(string $uid): void { $this->copies++; }
		/** @var array<string, list<array{t: string, root: string, folder: string}>> the recorded notebook trash runs */
		public array $runs = [];
		public function trashRuns(string $uid): array { return $this->runs[$uid] ?? []; }
		public function addTrashRun(string $uid, string $root, string $folder, string $t): void { $this->runs[$uid][] = ['t' => $t, 'root' => $root, 'folder' => $folder]; }
		public function removeTrashRuns(string $uid, array $times): void {
			$this->runs[$uid] = array_values(array_filter($this->runs[$uid] ?? [], fn ($r) => !in_array($r['t'], $times, true)));
		}
	}
	class MemLocks implements \OCP\Lock\ILockingProvider {
		public array $held = [];
		public function acquireLock(string $path, int $type, ?string $readablePath = null): void {
			logged('lock ' . $path);
			if (isset($this->held[$path])) {
				throw new LockedException($path);
			}
			$this->held[$path] = $type;
		}
		public function releaseLock(string $path, int $type): void {
			logged('unlock ' . $path);
			unset($this->held[$path]);
		}
	}
	class FakeEvents implements \OCP\EventDispatcher\IEventDispatcher {
		public array $listeners = [];
		public function addListener(string $event, callable $listener, int $priority = 0): void { $this->listeners[$event][] = $listener; }
		public function dispatchTyped(\OCP\EventDispatcher\Event $event): void {
			logged('event ' . get_class($event));
			foreach ($this->listeners[get_class($event)] ?? [] as $l) {
				$l($event);
			}
		}
	}
	$GLOBALS['events'] = new FakeEvents();
	class NullLogger implements \Psr\Log\LoggerInterface {
		public function warning($m, array $c = []): void { logged('warning'); }
	}

	$id = str_repeat('a', 32);
	$pid = str_repeat('b', 32);
	$note = "Titel\n\nText\n\nid: $id\nparent_id: $pid\ncreated_time: 2025-01-01T00:00:00.000Z\nupdated_time: 2025-01-02T00:00:00.000Z\n"
		. "is_conflict: 0\nuser_created_time: 2025-01-01T00:00:00.000Z\nuser_updated_time: 2025-01-02T00:00:00.000Z\n"
		. "encryption_cipher_text: \nencryption_applied: 0\nmarkup_language: 1\nis_shared: 0\nshare_id: \nconflict_original_id: \n"
		. "deleted_time: 0\nis_locked: 0\ntype_: 1";
	$info = '{"version":3,"e2ee":{"value":false}}';
	function setup(string $note, string $info): array {
		global $log, $id;
		$log = [];
		$f = new MemFolder();
		$f->files = [$id . '.md' => [$note, time(), 'e1'], 'info.json' => [$info, time(), 'e0']];
		$locks = new MemLocks();
		$GLOBALS['events'] = new FakeEvents();
		$w = new NoteWriter(new FakeIndex($f), new FakeSettings(), $locks, new NullLogger(), $GLOBALS['events']);
		return [$f, $locks, $w];
	}
	$ver = JoplinFormat::version('e1', $note);

	// Normal save: own lock first, then read, write, read back, unlock.
	[$f, $locks, $w] = setup($note, $info);
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('save ok', $r['code'] === 'ok', json_encode($r));
	$key = $log[1] ?? '';
	check('own lock taken before the note is read (after info.json)', ($log[0] ?? '') === 'read info.json' && str_starts_with($key, 'lock n4a-edit/'), implode(', ', $log));
	check('own lock key fits oc_file_locks.key (64)', strlen(substr($key, 5)) <= 64, $key);
	$BW = 'event OCP\\Files\\Events\\Node\\BeforeNodeWrittenEvent';
	check('then Nextcloud\'s shared file lock, read, hand-over in the pre-write hook, write, read back, unlock',
		array_slice($log, 2) === ['flock 1 ' . $id . '.md', 'read ' . $id . '.md', $BW, 'funlock 1 ' . $id . '.md', 'write ' . $id . '.md', 'read ' . $id . '.md', 'un' . $key],
		implode(', ', $log));
	check('Nextcloud file locks all released', $f->noLocks(), json_encode($f->fl));
	check('lock released', $locks->held === []);
	check('written as JoplinFormat::rewrite', ($f->files[$id . '.md'][0] ?? '') !== $note && str_starts_with($f->files[$id . '.md'][0], "Neu\n\nneu\n\nid: $id"));

	// Stage B (critic of stage A): Nextcloud's file lock is held from the read to the write, so a Joplin upload
	// (WebDAV PUT) cannot land between the version check and the write; it gets 423 and Joplin tries again later.
	[$f, $locks, $w] = setup($note, $info);
	$puts = [];
	$GLOBALS['beforePut'] = function (string $name) use ($f, &$puts, $id) {
		if ($name === $id . '.md' && $puts === []) { // after the version check, before the write: a Joplin client uploads
			$puts[] = $f->joplinPut($name, str_replace("Titel\n\nText", "Titel\n\nJoplin-Text", $f->files[$name][0]));
		}
	};
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	unset($GLOBALS['beforePut']);
	eq('a Joplin upload between check and write: refused with 423 (Joplin retries)', [423], $puts);
	check('a Joplin upload between check and write: the save is ok', $r['code'] === 'ok', json_encode($r) . ' ' . implode(', ', $log));
	check('an upload that landed is never overwritten unseen', $puts === [423] || str_contains($f->files[$id . '.md'][0], 'Joplin-Text'),
		json_encode($puts) . ' ' . implode(', ', $log));
	check('after the save the Joplin upload goes through (lock free again)', $f->joplinPut($id . '.md', 'x') === 204 && $f->noLocks(), json_encode($f->fl));
	// Calibration of the stand-in: without any lock of the writer the upload lands in the window (the lost update).
	$f0 = new MemFolder();
	$f0->files = [$id . '.md' => [$note, time(), 'e1']];
	check('calibration: without a lock the upload lands', $f0->joplinPut($id . '.md', 'joplin') === 204);
	// A Joplin upload in progress (it holds the file) when the save starts: busy, nothing written, nothing left locked.
	[$f, $locks, $w] = setup($note, $info);
	$f->flock($id . '.md', 2);
	$log = [];
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('file locked by an upload: busy, not read, not written', $r['code'] === 'busy' && !in_array('read ' . $id . '.md', $log, true) && !preg_grep('/^write /', $log),
		json_encode($r) . ' ' . implode(', ', $log));
	$f->funlock($id . '.md', 2);
	check('file locked by an upload: own locks released', $f->noLocks() && $locks->held === [], json_encode($f->fl));
	// Another client reads the file at the moment of the write (its shared lock): Nextcloud refuses the exclusive lock,
	// nothing is written: busy.
	[$f, $locks, $w] = setup($note, $info);
	$GLOBALS['onRead'] = function (string $name) use ($f, $id) {
		static $once = false;
		if ($name === $id . '.md' && !$once) {
			$once = true;
			$f->flock($name, 1); // a reader that is still reading
		}
	};
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	unset($GLOBALS['onRead']);
	check('another reader at the moment of writing: busy, file unchanged', $r['code'] === 'busy' && $f->files[$id . '.md'][0] === $note, json_encode($r));
	$f->funlock($id . '.md', 1);
	check('another reader: own locks released', $f->noLocks() && $locks->held === [], json_encode($f->fl));
	// A Nextcloud without the pre-write hook (never seen; fail closed): the own shared lock stays, Nextcloud refuses the
	// exclusive lock: busy, nothing written, the lock released afterwards.
	[$f, $locks, $w] = setup($note, $info);
	$f->hooks = false;
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('no pre-write hook: busy, nothing written', $r['code'] === 'busy' && $f->files[$id . '.md'][0] === $note, json_encode($r));
	check('no pre-write hook: own file lock released', $f->noLocks() && $locks->held === [], json_encode($f->fl));
	// The hook of another file (e.g. a conflict copy written in the same request) does not release the lock.
	[$f, $locks, $w] = setup($note, $info);
	($GLOBALS['events'])->dispatchTyped(new \OCP\Files\Events\Node\BeforeNodeWrittenEvent(new MemFile($f, 'info.json')));
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('a pre-write hook of another file before the save: no effect, save ok', $r['code'] === 'ok' && $f->noLocks(), json_encode($r));

	// Another save of the same note holds the own lock: busy, nothing read or written.
	[$f, $locks, $w] = setup($note, $info);
	$locks->held[substr($key, 5)] = 2;
	$log = [];
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('own lock held by another save: busy', $r['code'] === 'busy', json_encode($r));
	check('own lock held: nothing written', !preg_grep('/^(write|new) /', $log) && $f->files[$id . '.md'][0] === $note, implode(', ', $log));
	check('own lock held: the other save keeps its lock', isset($locks->held[substr($key, 5)]));
	// m2: another user on the same sync folder (a writable share): the same lock, busy (never two writers at once).
	[$f, $locks, $w] = setup($note, $info);
	$locks->held[substr($key, 5)] = 2;
	$r = $w->save('v', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('own lock is per file: another user on the same folder gets busy', $r['code'] === 'busy', json_encode($r));
	check('another user on the same folder: nothing written', $f->files[$id . '.md'][0] === $note);
	// The same note id in another sync folder (another user's own copy): another lock.
	[$f, $locks, $w] = setup($note, $info);
	$locks->held[substr($key, 5)] = 2;
	$f->fid = 8;
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('own lock: the same id in another folder is not blocked', $r['code'] === 'ok', json_encode($r));

	// Nextcloud's file lock while writing: busy, own lock released, file unchanged.
	[$f, $locks, $w] = setup($note, $info);
	$f->writeLocked = true;
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('Nextcloud file lock: busy', $r['code'] === 'busy', json_encode($r));
	check('Nextcloud file lock: own lock released', $locks->held === []);
	check('Nextcloud file lock: file unchanged', $f->files[$id . '.md'][0] === $note);

	// The write does not read back as written (e.g. a storage that changed it): error, never "ok".
	[$f, $locks, $w] = setup($note, $info);
	$f2 = new class extends MemFolder {
		public int $reads = 0;
		public function get(string $name) {
			$file = parent::get($name);
			if ($name !== 'info.json' && ++$this->reads === 3) { // file lock, check read, read back
				$this->readBack[$name] = 'anders';
			}
			return $file;
		}
	};
	$f2->files = $f->files;
	$w2 = new NoteWriter(new FakeIndex($f2), new FakeSettings(), $locks, new NullLogger(), $GLOBALS['events']);
	$r = $w2->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('not read back as written: error unconfirmed', $r['code'] === 'error' && ($r['reason'] ?? '') === 'unconfirmed', json_encode($r));
	check('not read back: own lock released', $locks->held === []);

	// Written, but the read-back meets Nextcloud's lock (a Joplin upload starts right after): never "busy" (busy means
	// nothing was written), never "ok": not confirmed. Same for a conflict copy.
	foreach (['note' => $ver, 'copy' => JoplinFormat::version('e1', 'other')] as $what => $v) {
		[$f, $locks, $w] = setup($note, $info);
		$f3 = new class extends MemFolder {
			public bool $written = false;
			public function get(string $name) {
				if ($this->written && $name !== 'info.json') {
					throw new LockedException($name);
				}
				return parent::get($name);
			}
			public function newFile(string $name, $content = null): MemFile {
				$r = parent::newFile($name, $content);
				$this->written = true;
				return $r;
			}
		};
		$f3->files = $f->files;
		$w4 = new NoteWriter(new FakeIndex($f3), new FakeSettings(), $locks, new NullLogger(), $GLOBALS['events']);
		$GLOBALS['onWrite'] = fn () => $f3->written = true;
		$r = $w4->save('u', $id, 'Neu', 'neu', $v, 'Neu (Kopie)');
		check("$what written, read-back locked: error unconfirmed, not busy", $r['code'] === 'error' && ($r['reason'] ?? '') === 'unconfirmed', json_encode($r));
		check("$what written, read-back locked: own lock released", $locks->held === []);
	}
	unset($GLOBALS['onWrite']);

	// Conflict: the copy never replaces an existing file; the original stays.
	[$f, $locks, $w] = setup($note, $info);
	$r = $w->save('u', $id, 'Meins', 'mein Text', JoplinFormat::version('e1', 'other'), 'Meins (Kopie)');
	check('conflict: copy made', $r['code'] === 'conflict' && preg_match('/^[0-9a-f]{32}\z/', $r['copyId'] ?? '') === 1, json_encode($r));
	check('conflict: original unchanged', $f->files[$id . '.md'][0] === $note);
	check('conflict: exactly one new file, no write', count(preg_grep('/^new /', $log)) === 1 && !preg_grep('/^write /', $log), implode(', ', $log));
	check('conflict: looked for the new name first', in_array('new ' . ($r['copyId'] ?? '') . '.md', $log, true));
	// A1 autosave: copy = false and an old version: nothing written, no copy, "stale"; not counted as a copy
	[$f, $locks, $w] = setup($note, $info);
	$log = [];
	$r = $w->save('u', $id, 'Meins', 'mein Text', JoplinFormat::version('e1', 'other'), 'Meins (Kopie)', false);
	check('no-copy save with an old version: stale, nothing created or written', $r['code'] === 'stale' && !preg_grep('/^new /', $log) && !preg_grep('/^write /', $log), json_encode($r) . ' ' . implode(', ', $log));
	check('no-copy save: original unchanged, own lock released', $f->files[$id . '.md'][0] === $note && $locks->held === []);
	// H5, critic 0.5: count and copy under a lock per user (parallel saves of several notes cannot pass the limit together)
	[$f, $locks, $w] = setup($note, $info);
	$ukey = 'n4a-copies/' . substr(hash('sha256', 'u'), 0, 40);
	$locks->held[$ukey] = 2;
	$log = [];
	$r = $w->save('u', $id, 'Meins', 'mein Text', JoplinFormat::version('e1', 'other'), 'Meins (Kopie)');
	check('copy lock of the user held by another save: busy, nothing created', $r['code'] === 'busy' && !preg_grep('/^new /', $log), json_encode($r) . ' ' . implode(', ', $log));
	unset($locks->held[$ukey]);
	$log = [];
	$r = $w->save('u', $id, 'Meins', 'mein Text', JoplinFormat::version('e1', 'other'), 'Meins (Kopie)');
	check('copy under the user lock, both locks released after', $r['code'] === 'conflict' && preg_grep('/^lock n4a-copies\//', $log) && $locks->held === [], json_encode($r) . ' ' . implode(', ', $log));
	// H5 (critic 0.4): conflict copies are limited (per user and hour): over it nothing is written, the text stays.
	[$f, $locks, $w] = setup($note, $info);
	$lim = new FakeSettings();
	$lim->copies = OnlineSettings::COPIES_PER_HOUR;
	$wl = new NoteWriter(new FakeIndex($f), $lim, $locks, new NullLogger(), $GLOBALS['events']);
	$log = [];
	$r = $wl->save('u', $id, 'Meins', 'mein Text', JoplinFormat::version('e1', 'other'), 'Meins (Kopie)');
	check('copy limit reached: "copylimit", nothing created', $r['code'] === 'copylimit' && !preg_grep('/^new /', $log) && !preg_grep('/^write /', $log), json_encode($r) . ' ' . implode(', ', $log));
	check('copy limit reached: original unchanged, own lock released', $f->files[$id . '.md'][0] === $note && $locks->held === []);
	$lim->copies = OnlineSettings::COPIES_PER_HOUR - 1;
	$r = $wl->save('u', $id, 'Meins', 'mein Text', JoplinFormat::version('e1', 'other'), 'Meins (Kopie)');
	check('one below the limit: the copy is made and counted', $r['code'] === 'conflict' && $lim->copies === OnlineSettings::COPIES_PER_HOUR, json_encode($r) . ' ' . $lim->copies);
	// the stored times: only the last hour counts, garbage counts as nothing, the list never grows without end
	$t = 1_800_000_000;
	eq('copy window: empty', [], OnlineSettings::copyWindow('', $t));
	eq('copy window: garbage', [], OnlineSettings::copyWindow('{"x":1}', $t));
	eq('copy window: older than an hour dropped', [$t - 10], OnlineSettings::copyWindow(json_encode([$t - 4000, $t - 10, 'a']), $t));
	eq('copy window: times in the future dropped', [$t], OnlineSettings::copyWindow(json_encode([$t + 999, $t]), $t));
	check('copy window: at most the limit kept', count(OnlineSettings::copyWindow(json_encode(array_fill(0, 500, $t)), $t)) === OnlineSettings::COPIES_PER_HOUR);
	// Every new name is taken (forced): nothing written, an error.
	[$f, $locks, $w] = setup($note, $info);
	$full = new class extends MemFolder {
		public function nodeExists(string $name): bool { return $name !== 'locks'; }
	};
	$full->files = $f->files;
	$w3 = new NoteWriter(new FakeIndex($full), new FakeSettings(), $locks, new NullLogger(), $GLOBALS['events']);
	$r = $w3->save('u', $id, 'Meins', 'mein', JoplinFormat::version('e1', 'other'), 'Meins (Kopie)');
	check('conflict, every new name taken: error, nothing created', $r['code'] === 'error' && !preg_grep('/^new /', $log), json_encode($r) . ' ' . implode(', ', $log));

	// Joplin's lock file of an old client: busy before anything is read.
	[$f, $locks, $w] = setup($note, $info);
	$f->locks = new MemFolder();
	$f->locks->files = ['2_1_abc.json' => ['{}', time() - 5, 'l']];
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('Joplin lock file: busy', $r['code'] === 'busy', json_encode($r));
	check('Joplin lock file: note not read or written', !in_array('read ' . $id . '.md', $log, true) && !preg_grep('/^(write|new) /', $log), implode(', ', $log));
	check('Joplin lock file: own lock released', $locks->held === []);

	// Switch off, E2EE target: refused before any lock or note read.
	[$f, $locks, $w] = setup($note, '{"version":3,"e2ee":{"value":true}}');
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('E2EE target: refused e2ee', $r['code'] === 'refused' && $r['reason'] === 'e2ee', json_encode($r));
	check('E2EE target: note not read', !in_array('read ' . $id . '.md', $log, true), implode(', ', $log));
	[$f, $locks, $w] = setup($note, $info);
	$w = new NoteWriter(new FakeIndex($f), new FakeSettings(false), $locks, new NullLogger(), $GLOBALS['events']);
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('switch off: refused disabled', $r['code'] === 'refused' && $r['reason'] === 'disabled', json_encode($r));
	check('switch off: nothing read', $log === [], implode(', ', $log));

	// m1: an id that never existed (no file, not in the stored index): 404, no copy.
	[$f, $locks, $w] = setup($note, $info);
	$unknown = str_repeat('c', 32);
	$r = $w->save('u', $unknown, 'X', 'x', JoplinFormat::version('e1', 'other'), 'X (Kopie)');
	check('unknown id: notfound', $r['code'] === 'notfound', json_encode($r));
	check('unknown id: nothing created', !preg_grep('/^(write|new) /', $log), implode(', ', $log));
	$r = $w->open('u', $unknown);
	check('unknown id, open: notfound', $r['code'] === 'notfound', json_encode($r));
	// m1: the note file is gone but the index knew it: the copy goes to its notebook.
	$fi = new FakeIndex(null);
	$mk = function (array $items) use ($note, $info, &$fi) {
		global $id;
		$f = new MemFolder();
		$f->files = ['info.json' => [$info, time(), 'e0']];
		$fi = new FakeIndex($f);
		$fi->items = $items;
		return [$f, new NoteWriter($fi, new FakeSettings(), new MemLocks(), new NullLogger(), $GLOBALS['events'])];
	};
	$parentOf = function (MemFolder $f, array $r): ?string {
		$c = $f->files[($r['copyId'] ?? '') . '.md'][0] ?? null;
		return $c === null ? null : (\OCA\Note4All\Online\SyncItem::parse($c)['parent_id'] ?? null);
	};
	[$f, $w] = $mk([$id => ['t' => 1, 'p' => $pid, 'f' => 0], $pid => ['t' => 2, 'p' => '', 'f' => 0]]);
	$r = $w->save('u', $id, 'Weg', 'gerettet', $ver, 'Weg (Kopie)');
	check('file gone, known to the index: conflict copy', $r['code'] === 'conflict', json_encode($r));
	check('file gone: the copy is in the notebook the index knew', $parentOf($f, $r) === $pid, var_export($parentOf($f, $r), true));
	// The notebook is in the trash: the copy goes to the top level (never into the trash).
	[$f, $w] = $mk([$id => ['t' => 1, 'p' => $pid, 'f' => 1], $pid => ['t' => 2, 'p' => '', 'f' => 1]]);
	$r = $w->save('u', $id, 'Weg', 'gerettet', $ver, 'Weg (Kopie)');
	check('notebook in the trash: copy at the top level', $r['code'] === 'conflict' && $parentOf($f, $r) === '', json_encode($r) . ' ' . var_export($parentOf($f, $r), true));
	// The file still exists (changed meanwhile): the copy is in the file's notebook, not in the index's (moved).
	[$f, $locks, $w] = setup($note, $info);
	$r = $w->save('u', $id, 'Meins', 'mein', JoplinFormat::version('e1', 'other'), 'Meins (Kopie)');
	check('conflict: copy in the notebook of the current file', $parentOf($f, $r) === $pid, var_export($parentOf($f, $r), true));
	// Garbage in the note file (not parsable): notebook from the index.
	[$f, $w] = $mk([$id => ['t' => 1, 'p' => $pid, 'f' => 0], $pid => ['t' => 2, 'p' => '', 'f' => 0]]);
	$f->files[$id . '.md'] = ['kaputt', time(), 'e9'];
	$r = $w->save('u', $id, 'K', 'k', $ver, 'K (Kopie)');
	check('note file garbage: copy in the notebook the index knew', $r['code'] === 'conflict' && $parentOf($f, $r) === $pid, json_encode($r));

	// m4: Nextcloud refuses or the storage is offline while opening: a fixed answer, never an exception.
	foreach (['NotPermittedException' => ['refused', 'readonly'], 'StorageNotAvailableException' => ['error', 'storage']] as $ex => [$code, $reason]) {
		foreach (['get', 'fopen'] as $where) {
			[$f, $locks, $w] = setup($note, $info);
			$cls = '\\OCP\\Files\\' . $ex;
			$bad = new class extends MemFolder {
				public string $ex = '';
				public string $where = '';
				public function get(string $name) {
					if ($name !== 'info.json' && $name !== 'locks') {
						if ($this->where === 'get') {
							throw new $this->ex($name);
						}
						$ex = $this->ex;
						return new class($this, $name, $ex) extends MemFile {
							public function __construct(MemFolder $d, string $name, public string $ex) { parent::__construct($d, $name); }
							public function fopen(string $mode) { throw new $this->ex($this->name); }
						};
					}
					return parent::get($name);
				}
			};
			$bad->ex = $cls;
			$bad->where = $where;
			$bad->files = $f->files;
			$wb = new NoteWriter(new FakeIndex($bad), new FakeSettings(), $locks, new NullLogger(), $GLOBALS['events']);
			try {
				$r = $wb->open('u', $id);
				check("open, $ex at $where: $code $reason", $r['code'] === $code && ($r['reason'] ?? '') === $reason, json_encode($r));
			} catch (\Throwable $e) {
				check("open, $ex at $where: $code $reason", false, 'threw ' . get_class($e));
			}
			try {
				$r = $wb->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
				check("save, $ex at $where: $code $reason, no copy", $r['code'] === $code && ($r['reason'] ?? '') === $reason && !preg_grep('/^new /', $log), json_encode($r));
			} catch (\Throwable $e) {
				check("save, $ex at $where: $code $reason", false, 'threw ' . get_class($e));
			}
			check("$ex at $where: own lock released", $locks->held === []);
		}
	}

	// B1 (0.5): an earlier version as a note of its own: a new file next to the note, the note untouched.
	[$f, $locks, $w] = setup($note, $info);
	$r = $w->saveCopy('u', $id, 'Titel (Fassung vom 1.1.)', "alter Text");
	$c = $f->files[($r['copyId'] ?? '') . '.md'][0] ?? '';
	$ci = \OCA\Note4All\Online\SyncItem::parse($c);
	check('saveCopy: copied, a new note with the old text in the same notebook', $r['code'] === 'copied' && $ci !== null && $ci['title'] === 'Titel (Fassung vom 1.1.)'
		&& $ci['body'] === 'alter Text' && $ci['parent_id'] === $pid && $ci['id'] === $r['copyId'] && $ci['id'] !== $id, json_encode($r) . ' ' . $c);
	check('saveCopy: the note itself untouched, no write of it', $f->files[$id . '.md'][0] === $note && !preg_grep('/^write /', $log), implode(', ', $log));
	check('saveCopy: locks released', $locks->held === [] && $f->noLocks());
	$lim = new FakeSettings();
	$lim->copies = OnlineSettings::COPIES_PER_HOUR;
	$wl = new NoteWriter(new FakeIndex($f), $lim, $locks, new NullLogger(), $GLOBALS['events']);
	$log = [];
	$r = $wl->saveCopy('u', $id, 'X', 'x');
	check('saveCopy: under the copy limit (H5)', $r['code'] === 'copylimit' && !preg_grep('/^new /', $log), json_encode($r));
	[$f, $locks, $w] = setup($note, '{"version":3,"e2ee":{"value":true}}');
	$r = $w->saveCopy('u', $id, 'X', 'x');
	check('saveCopy: E2EE target refused, nothing created', $r['code'] === 'refused' && $r['reason'] === 'e2ee' && !preg_grep('/^new /', $log), json_encode($r));
	[$f, $locks, $w] = setup($note, $info);
	$w = new NoteWriter(new FakeIndex($f), new FakeSettings(false), $locks, new NullLogger(), $GLOBALS['events']);
	$r = $w->saveCopy('u', $id, 'X', 'x');
	check('saveCopy: switch off refused', $r['code'] === 'refused' && $r['reason'] === 'disabled', json_encode($r));
	[$f, $locks, $w] = setup($note, $info);
	$f->locks = new MemFolder();
	$f->locks->files = ['2_1_abc.json' => ['{}', time() - 5, 'l']];
	$r = $w->saveCopy('u', $id, 'X', 'x');
	check('saveCopy: Joplin lock file: busy, nothing created', $r['code'] === 'busy' && !preg_grep('/^new /', $log), json_encode($r));
	[$f, $locks, $w] = setup($note, $info);
	$r = $w->saveCopy('u', str_repeat('c', 32), 'X', 'x');
	check('saveCopy: unknown note: notfound, nothing created', $r['code'] === 'notfound' && !preg_grep('/^new /', $log), json_encode($r));
	$enc = str_replace("encryption_applied: 0", "encryption_applied: 1", str_replace("encryption_cipher_text: ", "encryption_cipher_text: JED01abc", $note));
	[$f, $locks, $w] = setup($enc, $info);
	$r = $w->saveCopy('u', $id, 'X', 'x');
	check('saveCopy: encrypted note refused, nothing created', $r['code'] === 'refused' && !preg_grep('/^new /', $log), json_encode($r));
	foreach (['trash' => str_replace('deleted_time: 0', 'deleted_time: 1766224800000', $note), 'locked' => str_replace('is_locked: 0', 'is_locked: 1', $note)] as $why => $bad) {
		[$f, $locks, $w] = setup($bad, $info);
		$r = $w->saveCopy('u', $id, 'X', 'x');
		check("saveCopy: note $why refused, nothing created (critic stage B)", $r['code'] === 'refused' && ($r['reason'] ?? '') === $why && !preg_grep('/^new /', $log), json_encode($r));
	}
	$trash = str_repeat('d', 32);
	[$f, $locks, $w] = setup($note, $info);
	$fi = new FakeIndex($f);
	$fi->items = [$pid => ['t' => 2, 'p' => '', 'f' => 1]];
	$w = new NoteWriter($fi, new FakeSettings(), $locks, new NullLogger(), $GLOBALS['events']);
	$r = $w->saveCopy('u', $id, 'X', 'x');
	$ci = \OCA\Note4All\Online\SyncItem::parse($f->files[($r['copyId'] ?? '') . '.md'][0] ?? '');
	check('saveCopy: never into a notebook in the trash (H1)', $r['code'] === 'copied' && $ci !== null && $ci['parent_id'] === '', json_encode($r));


	// ---- 0.5 E: an attachment whose item cannot be written leaves no orphan .resource file behind ----
	$attachSetup = function () use ($note, $info) {
		[$f, $locks, $w] = setup($note, $info);
		$f->dirs['.resource'] = new MemFolder();
		return [$f, $locks, $w];
	};
	$PNG = "\x89PNG\r\n\x1a\n" . str_repeat("\0", 64);
	[$f, $locks, $w] = $attachSetup();
	$r = $w->attach('u', $id, 'a.txt', 'hello', true, false);
	check('attach ok (calibration): bytes and item written', $r['code'] === 'ok' && count($f->dirs['.resource']->files) === 1 && isset($f->files[($r['id'] ?? '') . '.md']), json_encode($r));
	// the item file cannot be created (quota after the bytes): the bytes are removed again
	[$f, $locks, $w] = $attachSetup();
	$GLOBALS['onNew'] = function (MemFolder $d, string $name) use ($f) {
		if ($d === $f && str_ends_with($name, '.md')) {
			throw new \OCP\Files\NotEnoughSpaceException('quota');
		}
	};
	$r = $w->attach('u', $id, 'a.txt', 'hello', true, false);
	unset($GLOBALS['onNew']);
	check('item not written (quota): refused quota', $r['code'] === 'refused' && ($r['reason'] ?? '') === 'quota', json_encode($r));
	check('item not written: no orphan .resource file left', $f->dirs['.resource']->files === [], json_encode(array_keys($f->dirs['.resource']->files)) . ' ' . implode(', ', $log));
	check('item not written: no item file, note unchanged', array_keys($f->files) === [$id . '.md', 'info.json'] && $f->files[$id . '.md'][0] === $note, json_encode(array_keys($f->files)));
	check('item not written: locks released', $locks->held === [] && $f->noLocks());
	// the bytes do not read back as written: removed, no item
	[$f, $locks, $w] = $attachSetup();
	$GLOBALS['afterNew'] = function (MemFolder $d, string $name) use ($f) {
		if ($d === $f->dirs['.resource']) {
			$d->files[$name][0] = 'hellx';
		}
	};
	$r = $w->attach('u', $id, 'a.txt', 'hello', true, false);
	unset($GLOBALS['afterNew']);
	check('bytes not as written: error unconfirmed, nothing left', $r['code'] === 'error' && ($r['reason'] ?? '') === 'unconfirmed'
		&& $f->dirs['.resource']->files === [] && array_keys($f->files) === [$id . '.md', 'info.json'], json_encode($r) . ' ' . json_encode(array_keys($f->dirs['.resource']->files)));
	// the item file was created but does not read back as written: it may be valid, so the bytes stay with it (an
	// item without its bytes would break Joplin's sync); never a delete of anything else
	[$f, $locks, $w] = $attachSetup();
	$GLOBALS['afterNew'] = function (MemFolder $d, string $name) use ($f, $id) {
		if ($d === $f && $name !== $id . '.md') {
			$d->readBack[$name] = 'other';
		}
	};
	$r = $w->attach('u', $id, 'a.txt', 'hello', true, false);
	unset($GLOBALS['afterNew']);
	check('item not confirmed: error, the bytes stay with the item', $r['code'] === 'error' && count($f->dirs['.resource']->files) === 1 && count($f->files) === 3, json_encode($r));
	check('item not confirmed: nothing deleted', !preg_grep('/^delete /', $log), implode(', ', $log));
	// a file of that name appeared in .resource meanwhile (not ours): never deleted
	[$f, $locks, $w] = $attachSetup();
	$GLOBALS['onNew'] = function (MemFolder $d, string $name) use ($f) {
		if ($d === $f && str_ends_with($name, '.md')) {
			foreach ($f->dirs['.resource']->files as $k => $v) {
				$f->dirs['.resource']->files[$k][2] = 'replaced'; // another writer replaced it meanwhile (another etag)
			}
			throw new \OCP\Files\NotEnoughSpaceException('quota');
		}
	};
	$r = $w->attach('u', $id, 'a.txt', 'hello', true, false);
	unset($GLOBALS['onNew']);
	check('the attachment file changed by someone else before the clean-up: kept', count($f->dirs['.resource']->files) === 1 && !preg_grep('/^delete /', $log), implode(', ', $log));
	// a write of the bytes that fails partway (quota while writing): the part left is removed, no item
	[$f, $locks, $w] = $attachSetup();
	$GLOBALS['onNew'] = function (MemFolder $d, string $name) use ($f) {
		if ($d === $f->dirs['.resource']) {
			$d->files[$name] = ['hel', time(), 'part'];
			throw new \OCP\Files\NotEnoughSpaceException('quota');
		}
	};
	$r = $w->attach('u', $id, 'a.txt', 'hello', true, false);
	unset($GLOBALS['onNew']);
	check('bytes written partway (quota): refused quota, the part removed', $r['code'] === 'refused' && $f->dirs['.resource']->files === [], json_encode($r) . ' ' . implode(', ', $log));

	// ---- 0.5 E: trash groups (what went into the trash together without its notebook) ----
	$row = fn (int $t, string $p, int $f = 0, ?string $dt = null) => ['t' => $t, 'p' => $p, 'f' => $f] + ($dt === null ? [] : ['dt' => $dt]);
	$P = str_repeat('1', 32); $Q = str_repeat('2', 32); $X = str_repeat('3', 32);
	$nn = fn (string $c) => str_repeat($c, 32);
	$g = TrashGroups::byTime([
		$P => $row(2, ''), $Q => $row(2, '', 1, '50'),
		$nn('a') => $row(1, $P, 1, '100'), $nn('b') => $row(1, $P, 1, '100'), // two of a live notebook: a group
		$nn('c') => $row(1, $Q, 1, '50'), $nn('d') => $row(1, $Q, 1, '50'),   // inside a trashed notebook: with it
		$nn('e') => $row(1, $X, 1, '200'), $nn('f') => $row(1, $X, 1, '200'), // notebook gone: entries of their own
		$nn('7') => $row(2, $X, 1, '300'), $nn('8') => $row(2, $X, 1, '300'), // notebooks whose parent is gone: a group (they go to the top)
		$nn('9') => $row(1, $P, 1, '400'),                                     // alone: an entry of its own
		$nn('0') => $row(1, $P, 3, '100'),                                     // a conflict: never
	]);
	eq('trash groups: by time, only top items of two or more, no notes without a notebook, no conflicts',
		['100' => [$nn('a'), $nn('b')], '300' => [$nn('7'), $nn('8')]], $g);

	// restoring a group: a member trashed again elsewhere meanwhile (another deleted_time) stays in the trash
	$mk = function (string $nid, string $parent, string $dt) {
		$c = (string)JoplinFormat::newNote($nid, $parent, 'N ' . $nid[0], 'x', 1735700000000);
		return $dt === '0' ? $c : str_replace("deleted_time: 0\n", "deleted_time: $dt\n", $c);
	};
	$groupSetup = function (array $notes) use ($info, $P, $mk, $row) {
		global $log;
		$log = [];
		$f = new MemFolder();
		$f->files = ['info.json' => [$info, time(), 'e0'], $P . '.md' => [(string)JoplinFormat::newNotebook($P, '', 'P', 1735700000000), time(), 'p']];
		$fi = new FakeIndex($f);
		$fi->items = [$P => $row(2, '')];
		foreach ($notes as $nid => [$diskDt, $indexDt]) {
			$f->files[$nid . '.md'] = [$mk($nid, $P, $diskDt), time(), 'n' . $nid[0]];
			$fi->items[$nid] = $row(1, $P, $indexDt === '0' ? 0 : 1, $indexDt === '0' ? null : $indexDt);
		}
		$locks = new MemLocks();
		$GLOBALS['events'] = new FakeEvents();
		$GLOBALS['groupSettings'] = $settings = new FakeSettings();
		return [$f, $locks, new NoteWriter($fi, $settings, $locks, new NullLogger(), $GLOBALS['events'])];
	};
	$dtOf = fn (MemFolder $f, string $nid) => SyncItem::parse($f->files[$nid . '.md'][0])['props']['deleted_time'] ?? null;
	[$f, $locks, $w] = $groupSetup([$nn('a') => ['100', '100'], $nn('b') => ['555', '100']]); // b: trashed again (the index is behind)
	$r = $w->untrashGroup('u', '100');
	check('group restore: the member still of that time back, the one trashed again stays', $r['code'] === 'ok' && ($r['notes'] ?? -1) === 1
		&& $dtOf($f, $nn('a')) === '0' && $dtOf($f, $nn('b')) === '555', json_encode($r));
	check('group restore: locks released', $locks->held === [] && $f->noLocks(), json_encode($locks->held));
	[$f, $locks, $w] = $groupSetup([$nn('a') => ['100', '100'], $nn('b') => ['100', '100']]);
	$r = $w->untrashGroup('u', '999');
	check('group restore of a time nobody has: notfound, nothing written', $r['code'] === 'notfound' && !preg_grep('/^write /', $log), json_encode($r));
	eq('group restore: a bad time', 'notfound', $w->untrashGroup('u', '0x1')['code']);

	// trashing a notebook with two different earlier groups below it: no re-stamp (which run was interrupted is not
	// clear); the rest and the notebook get the new time, the earlier ones keep theirs
	[$f, $locks, $w] = $groupSetup([$nn('a') => ['100', '100'], $nn('b') => ['100', '100'], $nn('c') => ['200', '200'], $nn('d') => ['200', '200'], $nn('e') => ['0', '0']]);
	$r = $w->trashFolder('u', $P);
	$new = $dtOf($f, $nn('e'));
	check('two earlier groups: the rest and the notebook get the new time, the groups keep theirs', $r['code'] === 'ok' && $new !== '0' && $new !== null
		&& $dtOf($f, $P) === $new && [$dtOf($f, $nn('a')), $dtOf($f, $nn('b')), $dtOf($f, $nn('c')), $dtOf($f, $nn('d'))] === ['100', '100', '200', '200'], json_encode($r));
	// one earlier group that is a recorded Note4ALL run of this notebook (it stopped midway): its items get the new
	// time too (never the older one), all one time; the records of both runs are gone afterwards (done)
	[$f, $locks, $w] = $groupSetup([$nn('a') => ['100', '100'], $nn('b') => ['100', '100'], $nn('e') => ['0', '0']]);
	$GLOBALS['groupSettings']->runs['u'] = [['t' => '100', 'root' => (string)$f->fid, 'folder' => $P]];
	$r = $w->trashFolder('u', $P);
	$new = $dtOf($f, $nn('e'));
	check('one earlier group, a recorded run of this notebook: re-stamped to the new time, one time for all', $r['code'] === 'ok' && (int)$new > 100
		&& [$dtOf($f, $nn('a')), $dtOf($f, $nn('b')), $dtOf($f, $P)] === [$new, $new, $new], json_encode($r));
	eq('a run that is done: no record left (neither the earlier one nor its own)', [], $GLOBALS['groupSettings']->runs['u'] ?? []);
	// critic 0.5 E3 M1: notes Joplin trashed together (multi-select delete: one deleted_time) are no interrupted run:
	// trashing their notebook leaves their time, so restoring the notebook does not bring them back
	[$f, $locks, $w] = $groupSetup([$nn('a') => ['100', '100'], $nn('b') => ['100', '100'], $nn('e') => ['0', '0']]);
	$r = $w->trashFolder('u', $P);
	$new = $dtOf($f, $nn('e'));
	check('a Joplin multi-delete below the notebook (no record): not re-stamped', $r['code'] === 'ok' && (int)$new > 100
		&& $dtOf($f, $P) === $new && [$dtOf($f, $nn('a')), $dtOf($f, $nn('b'))] === ['100', '100'], json_encode($r));
	$fi2 = new FakeIndex($f);
	$fi2->items = [$P => $row(2, '', 1, $new), $nn('a') => $row(1, $P, 1, '100'), $nn('b') => $row(1, $P, 1, '100'), $nn('e') => $row(1, $P, 1, $new)];
	$r = (new NoteWriter($fi2, new FakeSettings(), $locks, new NullLogger(), $GLOBALS['events']))->untrashFolder('u', $P);
	check('restoring that notebook: the notes deleted on their own before stay in the trash', $r['code'] === 'ok' && $dtOf($f, $P) === '0'
		&& $dtOf($f, $nn('e')) === '0' && [$dtOf($f, $nn('a')), $dtOf($f, $nn('b'))] === ['100', '100'], json_encode($r));
	// two stopped runs of this notebook (two records, one of them without items left): done = no record left of either
	[$f, $locks, $w] = $groupSetup([$nn('a') => ['100', '100'], $nn('b') => ['100', '100'], $nn('e') => ['0', '0']]);
	$GLOBALS['groupSettings']->runs['u'] = [['t' => '90', 'root' => (string)$f->fid, 'folder' => $P], ['t' => '100', 'root' => (string)$f->fid, 'folder' => $P],
		['t' => '95', 'root' => (string)$f->fid, 'folder' => $Q]];
	$r = $w->trashFolder('u', $P);
	eq('two stopped runs of this notebook, then one that is done: only the record of the other notebook stays', ['95'],
		array_column($GLOBALS['groupSettings']->runs['u'] ?? [], 't'));
	// a record of another notebook or of another sync folder with the same time: not this notebook's run
	foreach (['another notebook' => [(string)7, $Q], 'another sync folder' => ['8', $P]] as $what => [$rootId, $fid]) {
		[$f, $locks, $w] = $groupSetup([$nn('a') => ['100', '100'], $nn('b') => ['100', '100'], $nn('e') => ['0', '0']]);
		$GLOBALS['groupSettings']->runs['u'] = [['t' => '100', 'root' => $rootId, 'folder' => $fid]];
		$r = $w->trashFolder('u', $P);
		check("a recorded run of $what with that time: not re-stamped", $r['code'] === 'ok' && [$dtOf($f, $nn('a')), $dtOf($f, $nn('b'))] === ['100', '100'], json_encode($r));
	}
	// a run that stops midway keeps its record (that is what makes the next run take its items along)
	[$f, $locks, $w] = $groupSetup([$nn('a') => ['0', '0'], $nn('b') => ['0', '0'], $nn('e') => ['0', '0']]);
	$writes = 0;
	$GLOBALS['onWrite'] = function () use ($f, &$writes) {
		if (++$writes === 2) {
			$f->writeLocked = true;
		}
	};
	$r = $w->trashFolder('u', $P);
	unset($GLOBALS['onWrite']);
	$f->writeLocked = false;
	$runs = $GLOBALS['groupSettings']->runs['u'] ?? [];
	$stamped = array_values(array_filter([$dtOf($f, $nn('a')), $dtOf($f, $nn('b')), $dtOf($f, $nn('e'))], fn ($x) => $x !== '0'));
	check('a run that stopped midway: its record stays (time, sync folder, notebook)', $r['code'] !== 'ok' && count($stamped) === 2
		&& count($runs) === 1 && $runs[0]['t'] === $stamped[0] && $runs[0]['folder'] === $P && $runs[0]['root'] === (string)$f->fid && $dtOf($f, $P) === '0', json_encode([$r, $runs, $stamped]));
	// a notebook of the group restored elsewhere meanwhile: not counted as restored (critic E2 L4)
	[$f, $locks, $w] = $groupSetup([]);
	foreach ([$nn('5') => '100', $nn('6') => '0'] as $fid => $diskDt) {
		$c = (string)JoplinFormat::newNotebook($fid, '', 'F', 1735700000000);
		$f->files[$fid . '.md'] = [$diskDt === '0' ? $c : str_replace("deleted_time: 0\n", "deleted_time: $diskDt\n", $c), time(), 'f'];
	}
	$fi = new FakeIndex($f);
	$fi->items = [$nn('5') => $row(2, '', 1, '100'), $nn('6') => $row(2, '', 1, '100')];
	$w = new NoteWriter($fi, new FakeSettings(), $locks, new NullLogger(), $GLOBALS['events']);
	$r = $w->untrashGroup('u', '100');
	check('group restore: a notebook restored elsewhere meanwhile is not counted', $r['code'] === 'ok' && ($r['folders'] ?? -1) === 1 && $dtOf($f, $nn('5')) === '0', json_encode($r));
	// restoring a notebook trashed in Joplin (Folder.batchDelete: notes, sub-notebooks and the notebook get times some
	// milliseconds apart): everything below it within 2 s of the notebook's time comes back; a note deleted on its own
	// 10 s before stays, and so does what is inside a sub-notebook that stays in the trash
	$winSetup = function (array $folders, array $notes) use ($info, $row) {
		global $log;
		$log = [];
		$f = new MemFolder();
		$f->files = ['info.json' => [$info, time(), 'e0']];
		$fi = new FakeIndex($f);
		foreach ($folders as $fid => [$parent, $dt]) {
			$c = (string)JoplinFormat::newNotebook($fid, $parent, 'F ' . $fid[0], 1735700000000);
			$f->files[$fid . '.md'] = [$dt === '0' ? $c : str_replace("deleted_time: 0\n", "deleted_time: $dt\n", $c), time(), 'f' . $fid[0]];
			$fi->items[$fid] = $row(2, $parent, $dt === '0' ? 0 : 1, $dt === '0' ? null : $dt);
		}
		foreach ($notes as $nid => [$parent, $dt]) {
			$c = (string)JoplinFormat::newNote($nid, $parent, 'N ' . $nid[0], 'x', 1735700000000);
			$f->files[$nid . '.md'] = [$dt === '0' ? $c : str_replace("deleted_time: 0\n", "deleted_time: $dt\n", $c), time(), 'n' . $nid[0]];
			$fi->items[$nid] = $row(1, $parent, $dt === '0' ? 0 : 1, $dt === '0' ? null : $dt);
		}
		$locks = new MemLocks();
		$GLOBALS['events'] = new FakeEvents();
		return [$f, new NoteWriter($fi, new FakeSettings(), $locks, new NullLogger(), $GLOBALS['events'])];
	};
	$B = $nn('4'); $S1 = $nn('5'); $S2 = $nn('6');
	$T = 1798262394364;
	[$f, $w] = $winSetup([$B => ['', (string)$T], $S1 => [$B, (string)($T - 21)], $S2 => [$B, (string)($T - 30000)]], [
		$nn('a') => [$B, (string)($T - 79)], $nn('b') => [$S1, (string)($T - 79)],   // Joplin's own notebook trash: 79 ms apart
		$nn('c') => [$B, (string)($T - 10000)],                                         // deleted on its own 10 s before
		$nn('d') => [$B, (string)($T - 2000)], $nn('e') => [$B, (string)($T + 2000)], // the edges of the window
		$nn('7') => [$B, (string)($T - 2001)],                                          // just outside
		$nn('8') => [$S2, (string)($T - 50)],                                           // in the window, but its sub-notebook stays
	]);
	$r = $w->untrashFolder('u', $B);
	$back = fn (string $id) => $dtOf($f, $id) === '0';
	check('restore a notebook trashed in Joplin: it, the sub-notebook and the notes within 2 s back', $r['code'] === 'ok'
		&& $back($B) && $back($S1) && $back($nn('a')) && $back($nn('b')) && $back($nn('d')) && $back($nn('e')), json_encode($r));
	check('… a note deleted 10 s (or 2.001 s) before stays in the trash', !$back($nn('c')) && !$back($nn('7')), json_encode($r));
	check('… a sub-notebook deleted on its own stays, and what is inside it too', !$back($S2) && !$back($nn('8')), json_encode($r));
	eq('… counted: 4 notes, 1 notebook below', [4, 1], [$r['notes'] ?? -1, $r['folders'] ?? -1]);

	echo "$n checks, $fail failed\n";
	exit($fail === 0 ? 0 : 1);
}
