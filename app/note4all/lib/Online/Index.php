<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

/**
 * Server-side index of a user's Joplin sync folder (`Joplin/` in the user's files), READ ONLY on that folder.
 *
 * Calls on the sync folder (and nothing else of the user's files): IRootFolder::getUserFolder(), Folder::get() /
 * nodeExists() to find `Joplin`, Node getters (getId, getEtag, getStorage, getInternalPath), ICache::get() and
 * ICache::getFolderContentsById() (file cache rows, no file access) and IStorage::fopen($path, 'r') (reading). No
 * write, delete, rename, touch, lock, scan or create call. Reading goes through the storage, not the Nextcloud View,
 * so not even a shared read lock is taken. If `Joplin/` does not exist, nothing is created.
 *
 * This class has no write call at all; the index is stored by IndexStore, which has no access to users' files.
 *
 * Incremental: the index is stored per user in the app's own app data (appdata_<instance>/note4all/online/, never in
 * the user's files) with the sync folder's etag. Nextcloud propagates every change below the folder to its etag, so
 * an unchanged etag means an unchanged folder: the stored index is used as it is (one cache lookup). Otherwise the
 * folder's file cache rows are listed once (one query) and only `<id>.md` files whose etag/size/mtime changed are
 * read again. Large files are read by their first and last bytes only (title and props, not the body).
 */
class Index {
	public const FOLDER = 'Joplin';
	private const VERSION = 1;
	private const FULL_READ = 262144; // files up to this size are read whole
	private const HEAD = 4096;
	private const TAIL = 65536;
	private const INDEXED = [SyncItem::NOTE, SyncItem::FOLDER, SyncItem::RESOURCE, SyncItem::TAG, SyncItem::NOTE_TAG];

	/** @var array<string, array> per request */
	private array $memo = [];
	/** @var array<string, float|int> measurements of the last load() */
	public array $stats = [];

	public function __construct(
		private IRootFolder $rootFolder,
		private IndexStore $store,
		private LoggerInterface $logger,
	) {
	}

	/** The user's sync folder, or null if there is none (never created here). */
	public function syncFolder(string $uid): ?Folder {
		$home = $this->rootFolder->getUserFolder($uid);
		if (!$home->nodeExists(self::FOLDER)) {
			return null;
		}
		$f = $home->get(self::FOLDER);
		return $f instanceof Folder ? $f : null;
	}

	/**
	 * The index of the user's sync folder, brought up to date.
	 * @return array{etag: string, items: array<string, array>, files: array<string, array{0: string, 1: int, 2: int}>}|null
	 */
	public function load(string $uid): ?array {
		if (isset($this->memo[$uid])) {
			return $this->memo[$uid];
		}
		$t0 = hrtime(true);
		$folder = $this->syncFolder($uid);
		if ($folder === null) {
			return null;
		}
		$etag = $folder->getEtag();
		$stored = $this->store->read($uid, self::VERSION);
		$this->stats = ['read_ms' => self::ms($t0), 'listed' => 0, 'parsed' => 0, 'removed' => 0, 'full' => 0];
		if ($stored !== null && $stored['etag'] === $etag && $stored['folder'] === $folder->getId()) {
			$this->stats['total_ms'] = self::ms($t0);
			return $this->memo[$uid] = $stored;
		}
		$index = $stored !== null && $stored['folder'] === $folder->getId() ? $stored
			: ['v' => self::VERSION, 'folder' => $folder->getId(), 'etag' => '', 'items' => [], 'files' => []];
		$storage = $folder->getStorage();
		$base = $folder->getInternalPath();
		$t1 = hrtime(true);
		$rows = $storage->getCache()->getFolderContentsById($folder->getId());
		$this->stats['list_ms'] = self::ms($t1);
		$seen = [];
		$t2 = hrtime(true);
		foreach ($rows as $row) {
			$name = $row->getName();
			if (!preg_match('/^([0-9a-f]{32})\.md\z/', $name, $m) || $row->getMimeType() === 'httpd/unix-directory') {
				continue;
			}
			$this->stats['listed']++;
			$seen[$name] = true;
			$sig = [(string)$row->getEtag(), (int)$row->getSize(), (int)$row->getMTime()];
			if (($index['files'][$name] ?? null) === $sig) {
				continue;
			}
			$item = $this->readItem($storage, $base . '/' . $name, $sig[1]);
			$this->stats['parsed']++;
			$index['files'][$name] = $sig;
			unset($index['items'][$m[1]]);
			if ($item !== null && $item['id'] === $m[1] && in_array($item['type'], self::INDEXED, true)) {
				$index['items'][$m[1]] = self::row($item, $sig[1]);
			}
		}
		foreach (array_keys($index['files']) as $name) {
			if (!isset($seen[$name])) {
				unset($index['files'][$name], $index['items'][substr($name, 0, 32)]);
				$this->stats['removed']++;
			}
		}
		$this->stats['parse_ms'] = self::ms($t2);
		$index['etag'] = $etag;
		$t3 = hrtime(true);
		$this->store->write($uid, $index);
		$this->stats['write_ms'] = self::ms($t3);
		$this->stats['total_ms'] = self::ms($t0);
		$this->stats['peak_mb'] = round(memory_get_peak_usage() / 1048576, 1);
		return $this->memo[$uid] = $index;
	}

	/**
	 * Raw content of one note file (whole, up to $max bytes), or null.
	 */
	public function readNote(string $uid, string $id, int $max): ?string {
		$folder = $this->syncFolder($uid);
		if ($folder === null || !preg_match(SyncItem::ID, $id)) {
			return null;
		}
		$h = $folder->getStorage()->fopen($folder->getInternalPath() . '/' . $id . '.md', 'r');
		if ($h === false) {
			return null;
		}
		$s = stream_get_contents($h, $max);
		fclose($h);
		return $s === false ? null : $s;
	}

	/**
	 * Read stream and size of an attachment's data (`.resource/<id>`), or null.
	 * @return array{0: resource, 1: int}|null
	 */
	public function openResource(string $uid, string $id): ?array {
		$folder = $this->syncFolder($uid);
		if ($folder === null || !preg_match(SyncItem::ID, $id)) {
			return null;
		}
		$storage = $folder->getStorage();
		$path = $folder->getInternalPath() . '/.resource/' . $id;
		$entry = $storage->getCache()->get($path);
		if ($entry === false || $entry->getMimeType() === 'httpd/unix-directory') {
			return null;
		}
		$h = $storage->fopen($path, 'r');
		return $h === false ? null : [$h, (int)$entry->getSize()];
	}

	/** Compact row of the index: what lists, tree and links need, no body. */
	private static function row(array $item, int $size): array {
		$r = [
			't' => $item['type'],
			'p' => $item['parent_id'],
			'n' => mb_substr($item['title'], 0, 300),
			'u' => $item['updated'],
			's' => $size,
			'f' => ($item['deleted'] ? 1 : 0) | ($item['conflict'] ? 2 : 0) | ($item['encrypted'] ? 4 : 0)
				| ($item['todo'] ? 8 : 0) | ($item['done'] ? 16 : 0),
		];
		if ($item['type'] === SyncItem::NOTE) {
			$r['m'] = $item['markup'];
		} elseif ($item['type'] === SyncItem::RESOURCE) {
			$r['mime'] = (string)($item['props']['mime'] ?? '');
			$r['be'] = ($item['props']['encryption_blob_encrypted'] ?? '0') === '1';
		} elseif ($item['type'] === SyncItem::NOTE_TAG) {
			$r['note'] = (string)($item['props']['note_id'] ?? '');
			$r['tag'] = (string)($item['props']['tag_id'] ?? '');
		}
		return $r;
	}

	/** One item from the storage: small files whole, large ones by head and tail. */
	private function readItem(object $storage, string $path, int $size): ?array {
		$h = $storage->fopen($path, 'r');
		if ($h === false) {
			return null;
		}
		try {
			if ($size <= self::FULL_READ) {
				$this->stats['full']++;
				return SyncItem::parse((string)stream_get_contents($h));
			}
			$head = (string)fread($h, self::HEAD);
			$meta = null;
			if (fseek($h, -self::TAIL, SEEK_END) === 0) {
				$meta = SyncItem::parseMeta($head, (string)stream_get_contents($h), false);
			}
			if ($meta === null) { // props longer than the tail (e.g. a large encrypted note), or no seeking: whole file
				fclose($h);
				$h = $storage->fopen($path, 'r');
				$this->stats['full']++;
				return $h === false ? null : SyncItem::parse((string)stream_get_contents($h));
			}
			return $meta;
		} catch (\Throwable $e) {
			$this->logger->info('Note4ALL online: unreadable sync item ' . basename($path), ['exception' => $e]);
			return null;
		} finally {
			if (is_resource($h)) {
				fclose($h);
			}
		}
	}

	private static function ms(int $t): float {
		return round((hrtime(true) - $t) / 1e6, 1);
	}
}
