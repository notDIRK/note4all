<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

use OCA\Note4All\Service\OnlineSettings;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\StorageInvalidException;
use OCP\Files\StorageNotAvailableException;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Server-side index of a user's Joplin sync folder (`Joplin/` in the user's files, or the folder the user set),
 * READ ONLY on that folder, and only through Nextcloud's file API.
 *
 * Calls on the user's files: IRootFolder::getUserFolder(), Folder::nodeExists() / get() / getDirectoryListing(), Node
 * getters (getId, getName, getEtag, getSize, getMTime) and File::fopen('r'). Reading through the Node API goes through
 * Nextcloud's view: it sees shares, group folders and external storages like the Files app, takes the shared read lock
 * of the file while reading, applies storage wrappers (server-side encryption, access control) and emits the read
 * event that e.g. the audit log records. No write, delete, rename, touch, lock, scan or create call. If the folder
 * does not exist, nothing is created.
 *
 * The index (titles, parents, types, times, flags, sizes, MIME types, file signatures; no note bodies) is stored per
 * user in the app's own app data (IndexStore, never in the user's files) with the sync folder's etag. Nextcloud
 * propagates every change below the folder to its etag: an unchanged etag means an unchanged folder, the stored index
 * is used as it is. Otherwise the folder is listed once and only `<id>.md` files whose etag/size/mtime changed are
 * read again.
 *
 * Built in steps: one call of load() reads at most the step limit (OnlineSettings::step()) or for the time budget,
 * then stores what it has with the files still to read ("pending"). The first index of a large collection is thus
 * built over several requests and by the background job (BuildOnlineIndex), never in one long request; the page
 * shows the progress. Only one process works on a user's index at a time (IndexStore lock).
 */
class Index {
	private const VERSION = 3; // 3: marks (notebook icon, plugin data, todo due, links)
	private const FULL_READ = 262144; // files up to this size are read whole
	private const TEXT_MAX = 20000; // characters of a note's text kept for the full-text search
	private const HEAD = 4096;
	private const TAIL = 65536;
	private const INDEXED = [SyncItem::NOTE, SyncItem::FOLDER, SyncItem::RESOURCE, SyncItem::TAG, SyncItem::NOTE_TAG];
	public const NAME = '/^([0-9a-f]{32})\.md\z/';

	/** @var array<string, array> per request */
	private array $memo = [];
	/** @var array<string, array<string, string>> */
	private array $textMemo = [];
	/** @var array<string, ?string> text changes of the current step (null = remove) */
	private array $texts = [];
	/** @var array<string, float|int> measurements of the last load() */
	public array $stats = [];

	public function __construct(
		private IRootFolder $rootFolder,
		private IndexStore $store,
		private OnlineSettings $settings,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * The user's sync folder, or null if there is none (never created here). $missing is true only if it certainly
	 * does not exist; not if it cannot be read right now (no permission, external storage offline).
	 */
	public function syncFolder(string $uid, bool &$missing = false): ?Folder {
		$missing = false;
		try {
			$home = $this->rootFolder->getUserFolder($uid);
			$name = $this->settings->folder($uid);
			$f = $home->get($name);
		} catch (NotFoundException $e) {
			$missing = isset($home); // the folder, not the user's home
			return null;
		} catch (NotPermittedException|StorageNotAvailableException|StorageInvalidException $e) {
			return null;
		}
		return $f instanceof Folder && $f->isReadable() ? $f : null;
	}

	/**
	 * The index of the user's sync folder, brought up to date as far as one step allows.
	 * 'complete' is false while files are still to be read ('pending' of 'total'); 'built' is true once the index
	 * was complete at least once (then the items are those of the last complete state plus what was read since).
	 * @param float $budget seconds of reading in this call
	 * @return array{etag: string, items: array<string, array>, files: array<string, array{0: string, 1: int, 2: int}>, pending: list<array>, total: int, built: bool, complete: bool}|null
	 */
	public function load(string $uid, float $budget = 1.5): ?array {
		if (isset($this->memo[$uid])) {
			return $this->memo[$uid];
		}
		$t0 = hrtime(true);
		$this->stats = ['listed' => 0, 'parsed' => 0, 'removed' => 0, 'full' => 0, 'locked' => 0];
		$missing = false;
		$folder = $this->syncFolder($uid, $missing);
		if ($folder === null) {
			// The sync folder does not exist (moved, deleted): its index and note texts do not stay in the app data.
			// Not when it only cannot be read right now (the index is kept for when it is back).
			if ($missing && $this->store->claim($uid)) {
				try {
					$this->store->delete($uid);
				} finally {
					$this->store->release($uid);
				}
			}
			return null;
		}
		try {
			$etag = $folder->getEtag();
			$fid = $folder->getId();
		} catch (StorageNotAvailableException|StorageInvalidException $e) {
			return null;
		}
		if (!is_string($etag) || $etag === '') {
			return null; // storage not available (an offline local external storage answers without an etag)
		}
		$stored = $this->store->read($uid, self::VERSION);
		if ($stored !== null && $stored['folder'] === $fid && $stored['pending'] === [] && $stored['etag'] === $etag) {
			$this->stats['total_ms'] = self::ms($t0);
			return $this->memo[$uid] = $stored + ['complete' => true];
		}
		if (!$this->store->claim($uid)) {
			// Another process (the background job, another tab) is working on it: show what is stored.
			$this->stats['busy'] = 1;
			$index = $stored !== null && $stored['folder'] === $fid ? $stored : self::fresh($fid);
			return $this->memo[$uid] = $index + ['complete' => false];
		}
		try {
			$stored = $this->store->read($uid, self::VERSION); // may have changed while waiting for the lock
			$index = $stored !== null && $stored['folder'] === $fid ? $stored : self::fresh($fid);
			$this->texts = [];
			if ($index['pending'] === [] && $index['etag'] !== $etag) {
				$this->listChanges($folder, $index, $etag);
			}
			$this->readPending($folder, $index, $t0, $budget);
			if ($index['pending'] === []) {
				$index['etag'] = $index['next'];
				$index['built'] = true;
			}
			$t3 = hrtime(true);
			$this->store->write($uid, $index);
			if ($this->texts !== []) {
				$texts = $this->store->readText($uid, self::VERSION, $fid);
				foreach ($this->texts as $id => $text) {
					if ($text === null || $text === '') {
						unset($texts[$id]);
					} else {
						$texts[$id] = $text;
					}
				}
				$this->store->writeText($uid, self::VERSION, $fid, $texts);
				$this->textMemo[$uid] = $texts;
			}
			$this->stats['write_ms'] = self::ms($t3);
		} finally {
			$this->store->release($uid);
		}
		$this->stats['total_ms'] = self::ms($t0);
		$this->stats['peak_mb'] = round(memory_get_peak_usage() / 1048576, 1);
		return $this->memo[$uid] = $index + ['complete' => $index['pending'] === []];
	}

	/** Forget the per-request result (the background job loads repeatedly). */
	public function reset(): void {
		$this->memo = [];
		$this->textMemo = [];
	}

	/**
	 * Note texts for the full-text search (id => lower-case text), of the index load() returned for this user.
	 * Read from the app data only (no user file).
	 */
	public function texts(string $uid): array {
		if (!isset($this->textMemo[$uid])) {
			$t = hrtime(true);
			$this->textMemo[$uid] = $this->store->readText($uid, self::VERSION, (int)($this->memo[$uid]['folder'] ?? 0));
			$this->stats['text_ms'] = self::ms($t);
		}
		return $this->textMemo[$uid];
	}

	/** Searchable text of a note body: lower case, whitespace collapsed, capped. */
	public static function text(string $body): string {
		$t = preg_replace('/\s+/u', ' ', mb_strtolower(mb_substr($body, 0, self::TEXT_MAX)));
		return trim((string)$t);
	}

	/** Lists the folder once: files to read go to 'pending', files that are gone leave the index. */
	private function listChanges(Folder $folder, array &$index, string $etag): void {
		$t1 = hrtime(true);
		$seen = [];
		$pending = [];
		foreach ($folder->getDirectoryListing() as $node) {
			$name = $node->getName();
			if (!($node instanceof File) || !preg_match(self::NAME, $name)) {
				continue;
			}
			$this->stats['listed']++;
			$seen[$name] = true;
			$sig = [(string)$node->getEtag(), (int)$node->getSize(), (int)$node->getMTime()];
			if (($index['files'][$name] ?? null) !== $sig) {
				$pending[] = [$name, $sig];
			}
		}
		foreach (array_keys($index['files']) as $name) {
			if (!isset($seen[$name])) {
				unset($index['files'][$name], $index['items'][substr($name, 0, 32)]);
				$this->texts[substr($name, 0, 32)] = null;
				$this->stats['removed']++;
			}
		}
		$index['pending'] = $pending;
		$index['total'] = count($pending);
		$index['next'] = $etag;
		$this->stats['list_ms'] = self::ms($t1);
	}

	/** Reads pending files until the step limit or the time budget is reached. */
	private function readPending(Folder $folder, array &$index, int $t0, float $budget): void {
		$t2 = hrtime(true);
		$limit = $this->settings->step();
		$done = 0;
		while ($index['pending'] !== []) {
			if (($limit > 0 && $done >= $limit) || (hrtime(true) - $t0) / 1e9 > $budget) {
				break;
			}
			[$name, $sig] = array_shift($index['pending']);
			$done++;
			$id = substr($name, 0, 32);
			try {
				$node = $folder->get($name);
				$item = $node instanceof File ? $this->readItem($node, $sig[1]) : null;
			} catch (NotFoundException $e) {
				unset($index['files'][$name], $index['items'][$id]);
				$this->texts[$id] = null;
				continue;
			} catch (LockedException $e) {
				// Being written right now (a Joplin client syncs): read it again with the next listing.
				$this->stats['locked']++;
				$index['next'] = '';
				continue;
			}
			$this->stats['parsed']++;
			$index['files'][$name] = $sig;
			unset($index['items'][$id]);
			$this->texts[$id] = null;
			if ($item !== null && $item['id'] === $id && in_array($item['type'], self::INDEXED, true)) {
				$index['items'][$id] = self::row($item, $sig[1]);
				if ($item['type'] === SyncItem::NOTE && !$item['encrypted']) {
					$this->texts[$id] = self::text($item['body']);
				}
			}
		}
		$this->stats['parse_ms'] = self::ms($t2);
	}

	/**
	 * Raw content of one note file (whole, up to $max bytes), or null.
	 */
	public function readNote(string $uid, string $id, int $max): ?string {
		$file = $this->syncFile($uid, $id . '.md', $id);
		if ($file === null) {
			return null;
		}
		$h = $file->fopen('r');
		if ($h === false) {
			return null;
		}
		$s = stream_get_contents($h, $max);
		fclose($h);
		return $s === false ? null : $s;
	}

	/** The last $bytes bytes of a note file (all of it if it is smaller), or null (also if the stream cannot seek). */
	public function readNoteTail(string $uid, string $id, int $bytes): ?string {
		$file = $this->syncFile($uid, $id . '.md', $id);
		$h = $file?->fopen('r');
		if (!is_resource($h)) {
			return null;
		}
		try {
			$size = (int)$file->getSize();
			if ($size > $bytes && fseek($h, -$bytes, SEEK_END) !== 0) {
				return null;
			}
			$s = stream_get_contents($h, $bytes);
			return $s === false ? null : $s;
		} finally {
			fclose($h);
		}
	}

	/**
	 * Read stream and size of an attachment's data (`.resource/<id>`), or null.
	 * @return array{0: resource, 1: int}|null
	 */
	public function openResource(string $uid, string $id): ?array {
		$file = $this->syncFile($uid, '.resource/' . $id, $id);
		if ($file === null) {
			return null;
		}
		$h = $file->fopen('r');
		return $h === false ? null : [$h, (int)$file->getSize()];
	}

	/** A file of the sync folder by a checked id, or null. */
	private function syncFile(string $uid, string $path, string $id): ?File {
		if (!preg_match(SyncItem::ID, $id)) {
			return null;
		}
		$folder = $this->syncFolder($uid);
		try {
			$node = $folder?->get($path);
		} catch (NotFoundException|NotPermittedException|LockedException $e) {
			return null;
		}
		return $node instanceof File && $node->isReadable() ? $node : null;
	}

	private static function fresh(int $fid): array {
		return ['v' => self::VERSION, 'folder' => $fid, 'etag' => '', 'next' => '', 'items' => [], 'files' => [],
			'pending' => [], 'total' => 0, 'built' => false];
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
			$marks = Marks::note($item);
			if ($marks['due']) {
				$r['due'] = $marks['due'];
			}
			if ($marks['links']) {
				$r['l'] = $marks['links']; // large notes (read by head and tail): none
			}
		} elseif ($item['type'] === SyncItem::FOLDER) {
			$marks = Marks::folder($item['props']);
			if ($marks) {
				$r['mk'] = $marks;
			}
		} elseif ($item['type'] === SyncItem::RESOURCE) {
			$r['mime'] = (string)($item['props']['mime'] ?? '');
			$r['be'] = ($item['props']['encryption_blob_encrypted'] ?? '0') === '1';
		} elseif ($item['type'] === SyncItem::NOTE_TAG) {
			$r['note'] = (string)($item['props']['note_id'] ?? '');
			$r['tag'] = (string)($item['props']['tag_id'] ?? '');
		}
		return $r;
	}

	/** One item through the file API: small files whole, large ones by head and tail. */
	private function readItem(File $file, int $size): ?array {
		$h = $file->fopen('r');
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
				$h = $file->fopen('r');
				$this->stats['full']++;
				return $h === false ? null : SyncItem::parse((string)stream_get_contents($h));
			}
			return $meta;
		} catch (LockedException $e) {
			throw $e;
		} catch (\Throwable $e) {
			$this->logger->info('Note4ALL online: unreadable sync item ' . $file->getName(), ['exception' => $e]);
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
