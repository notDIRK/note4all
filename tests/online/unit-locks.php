<?php

// Unit test of the online view's lock keys (no Nextcloud needed: minimal stand-ins for the OCP interfaces below).
// Every key IndexStore gives the locking provider must fit oc_file_locks.key, varchar(64) on PostgreSQL and MySQL
// (a longer key: HTTP 500 on PostgreSQL; cut off on MySQL, so the lock of one user hits another's or stays for the
// lock TTL). Covers the index lock, its take-over lock and the lock of "Show formatted" (claimFormatted).
// Run: php tests/online/unit-locks.php   (exit code 0 = all pass)
declare(strict_types=1);

namespace OCP\Files {
	class NotFoundException extends \Exception {}
	class NotPermittedException extends \Exception {}
	interface IAppData {}
}
namespace OCP\Files\AppData {
	interface IAppDataFactory {}
}
namespace OCP\Files\SimpleFS {
	interface ISimpleFolder {}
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
	use OCA\Note4All\Online\IndexStore;
	use OCA\Note4All\Service\OnlineSettings;
	use OCP\Files\NotFoundException;
	use OCP\Lock\LockedException;

	$lib = __DIR__ . '/../../app/note4all/lib';
	require $lib . '/Service/OnlineSettings.php';
	require $lib . '/Online/IndexStore.php';

	$fail = 0;
	$n = 0;
	function check(string $name, bool $ok, string $detail = ''): void {
		global $fail, $n;
		$n++;
		echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok || $detail === '' ? '' : ' — ' . $detail) . "\n";
		$fail += $ok ? 0 : 1;
	}

	/** In-memory app data folder (shared by all stores of a test: one Nextcloud). */
	class MemFile {
		public function __construct(private MemFolder $d, private string $name) {}
		public function getContent(): string { return $this->d->files[$this->name]; }
		public function putContent($data): void { $this->d->files[$this->name] = (string)$data; }
		public function delete(): void { unset($this->d->files[$this->name]); }
	}
	class MemFolder implements \OCP\Files\SimpleFS\ISimpleFolder {
		public array $files = [];
		public function getFile(string $name): MemFile {
			if (!array_key_exists($name, $this->files)) {
				throw new NotFoundException($name);
			}
			return new MemFile($this, $name);
		}
		public function newFile(string $name, $data = null): MemFile {
			$this->files[$name] = (string)$data;
			return new MemFile($this, $name);
		}
		public function delete(): void { $this->files = []; }
	}
	class MemAppData implements \OCP\Files\IAppData {
		public ?MemFolder $online = null;
		public function getFolder(string $name): MemFolder {
			if ($this->online === null) {
				throw new NotFoundException($name);
			}
			return $this->online;
		}
		public function newFolder(string $name): MemFolder { return $this->online = new MemFolder(); }
	}
	class MemAppDataFactory implements \OCP\Files\AppData\IAppDataFactory {
		public function __construct(public MemAppData $d) {}
		public function get(string $app): MemAppData { return $this->d; }
	}
	/** Records every key; exclusive locks per "process" (owner), so a second store sees the first one's lock. */
	class LockTable {
		public array $held = [];   // key => owner
		public array $keys = [];   // every key given to the provider
	}
	class RecordingLocks implements \OCP\Lock\ILockingProvider {
		public function __construct(private LockTable $t, private string $owner) {}
		public function acquireLock(string $path, int $type, ?string $readablePath = null): void {
			$this->t->keys[] = $path;
			if (isset($this->t->held[$path])) {
				throw new LockedException($path);
			}
			$this->t->held[$path] = $this->owner;
		}
		public function releaseLock(string $path, int $type): void {
			$this->t->keys[] = $path;
			unset($this->t->held[$path]);
		}
		public function isLocked(string $path, int $type): bool {
			$this->t->keys[] = $path;
			return isset($this->t->held[$path]);
		}
	}
	class FakeAppConfig implements \OCP\IAppConfig {
		public function getValueString(string $app, string $key, string $default = ''): string { return $default; }
	}
	class NullLogger implements \Psr\Log\LoggerInterface {
		public function warning($m, array $c = []): void {}
	}

	$appData = new MemAppData();
	$table = new LockTable();
	$settings = new OnlineSettings(new class implements \OCP\IConfig {}, new FakeAppConfig());
	$store = fn (string $owner) => new IndexStore(new MemAppDataFactory($appData), new RecordingLocks($table, $owner), $settings, new NullLogger());

	foreach (['alice', str_repeat('u', 64), 'Ünïcödé user@example.org'] as $uid) {
		$a = $store('a');
		$b = $store('b');
		// Index lock: claim, a second process is refused while the heartbeat is fresh, release.
		check("index lock taken ($uid)", $a->claim($uid));
		check("index lock refused to a second process ($uid)", !$b->claim($uid));
		// Take-over of a stale lock (heartbeat older than lockStale()): uses the take-over lock.
		$run = hash('sha256', $uid) . '.run';
		$appData->online->files[$run] = '1:' . str_repeat('0', 16);
		check("stale index lock taken over ($uid)", $b->claim($uid));
		$b->release($uid);
		// "Show formatted": one per user at a time.
		check("formatted lock taken ($uid)", $a->claimFormatted($uid));
		check("formatted lock refused to a second request ($uid)", !$b->claimFormatted($uid));
		$a->releaseFormatted();
		check("formatted lock free after release ($uid)", $b->claimFormatted($uid));
		$b->releaseFormatted();
	}
	check('no lock left held', $table->held === [], implode(', ', array_keys($table->held)));

	// The test reaches all three kinds of lock (it would pass vacuously otherwise).
	$kinds = array_unique(array_map(fn ($k) => preg_replace('/[0-9a-f]{16,}$/', '', $k), $table->keys));
	check('index, take-over and formatted locks all exercised (3 key kinds)', count($kinds) === 3, implode(', ', $kinds));
	foreach (array_unique($table->keys) as $k) {
		check('lock key at most 64 characters: ' . $k, strlen($k) <= 64, strlen($k) . ' characters');
	}
	// Different users never share a key (a cut-off key on MySQL would).
	check('lock keys differ per user', count(array_unique($table->keys)) === 3 * 3, implode(', ', array_unique($table->keys)));

	echo "$n checks, $fail failed\n";
	exit($fail === 0 ? 0 : 1);
}
