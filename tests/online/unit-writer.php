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
namespace Psr\Log {
	interface LoggerInterface {}
}

namespace {
	use OCA\Note4All\Online\Index;
	use OCA\Note4All\Online\JoplinFormat;
	use OCA\Note4All\Online\NoteWriter;
	use OCA\Note4All\Service\OnlineSettings;
	use OCP\Files\NotFoundException;
	use OCP\Lock\LockedException;

	$lib = __DIR__ . '/../../app/note4all/lib';
	foreach (['Service/OnlineSettings.php', 'Online/SyncItem.php', 'Online/JoplinFormat.php', 'Online/Index.php', 'Online/NoteWriter.php'] as $f) {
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
			return $h;
		}
		public function putContent($data): void {
			logged('write ' . $this->name);
			if ($this->d->writeLocked) {
				throw new LockedException('locked');
			}
			$this->d->files[$this->name] = [(string)$data, time(), bin2hex(random_bytes(4))];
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
		public function get(string $name) {
			if ($name === 'locks' && $this->locks !== null) {
				return $this->locks;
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
			$this->files[$name] = [(string)$content, time(), 'new'];
			return new MemFile($this, $name);
		}
	}
	class FakeIndex extends Index {
		public function __construct(public ?MemFolder $folder) {}
		public function syncFolder(string $uid, bool &$missing = false): ?\OCP\Files\Folder { return $this->folder; }
		public function reset(): void {}
	}
	class FakeSettings extends OnlineSettings {
		public function __construct(public bool $on = true) {}
		public function editEnabled(): bool { return $this->on; }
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
		$w = new NoteWriter(new FakeIndex($f), new FakeSettings(), $locks, new NullLogger());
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
	check('then read, write, read back, unlock', array_slice($log, 2) === ['read ' . $id . '.md', 'write ' . $id . '.md', 'read ' . $id . '.md', 'un' . $key],
		implode(', ', $log));
	check('lock released', $locks->held === []);
	check('written as JoplinFormat::rewrite', ($f->files[$id . '.md'][0] ?? '') !== $note && str_starts_with($f->files[$id . '.md'][0], "Neu\n\nneu\n\nid: $id"));

	// Another save of the same note holds the own lock: busy, nothing read or written.
	[$f, $locks, $w] = setup($note, $info);
	$locks->held[substr($key, 5)] = 2;
	$log = [];
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('own lock held by another save: busy', $r['code'] === 'busy', json_encode($r));
	check('own lock held: nothing written', !preg_grep('/^(write|new) /', $log) && $f->files[$id . '.md'][0] === $note, implode(', ', $log));
	check('own lock held: the other save keeps its lock', isset($locks->held[substr($key, 5)]));
	// Another user's save of the same note id: not the same lock.
	[$f, $locks, $w] = setup($note, $info);
	$locks->held[substr($key, 5)] = 2;
	$r = $w->save('v', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('own lock is per user', $r['code'] === 'ok', json_encode($r));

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
			if ($name !== 'info.json' && ++$this->reads === 2) {
				$this->readBack[$name] = 'anders';
			}
			return $file;
		}
	};
	$f2->files = $f->files;
	$w2 = new NoteWriter(new FakeIndex($f2), new FakeSettings(), $locks, new NullLogger());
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
		$w4 = new NoteWriter(new FakeIndex($f3), new FakeSettings(), $locks, new NullLogger());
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
	// Every new name is taken (forced): nothing written, an error.
	[$f, $locks, $w] = setup($note, $info);
	$full = new class extends MemFolder {
		public function nodeExists(string $name): bool { return $name !== 'locks'; }
	};
	$full->files = $f->files;
	$w3 = new NoteWriter(new FakeIndex($full), new FakeSettings(), $locks, new NullLogger());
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
	$w = new NoteWriter(new FakeIndex($f), new FakeSettings(false), $locks, new NullLogger());
	$r = $w->save('u', $id, 'Neu', 'neu', $ver, 'Neu (Kopie)');
	check('switch off: refused disabled', $r['code'] === 'refused' && $r['reason'] === 'disabled', json_encode($r));
	check('switch off: nothing read', $log === [], implode(', ', $log));

	echo "$n checks, $fail failed\n";
	exit($fail === 0 ? 0 : 1);
}
