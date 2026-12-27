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
 * getters (getId, getName, getEtag, getSize, getMTime, getPath, getParent, isReadable, isShareable) and File::fopen('r'). Reading through the Node API goes through
 * Nextcloud's view: it sees shares, group folders and external storages like the Files app, takes the shared read lock
 * of the file while reading, applies storage wrappers (server-side encryption, access control) and emits the read
 * event that e.g. the audit log records. No write, delete, rename, touch, lock, scan or create call. If the folder
 * does not exist, nothing is created.
 *
 * The index (titles, parents, types, times, flags, sizes, MIME types, file signatures; no note bodies) is stored per
 * user in the app's own app data (IndexStore, never in the user's files) with the sync folder's etag. Nextcloud
 * propagates every change below the folder to its etag: an unchanged etag means an unchanged folder, the stored index
 * is used as it is. Otherwise the folder is listed once and only `<id>.md` files whose etag/size/mtime changed are
 * read again. A file rewritten within the same second with the same size keeps its etag and mtime (Nextcloud's scanner
 * reuses the etag of an unchanged storage mtime, seen on NC 33-35): a file read while its mtime is that recent is
 * stored with a mark (RECENT), so the next listing reads it once more. That listing comes with the next change of the
 * folder's etag, which Nextcloud gives a new value on every write through its file API (a write to an external storage
 * that Nextcloud has not scanned yet is not seen at all, as before).
 *
 * Built in steps: one call of load() reads at most the step limit (OnlineSettings::step()) or for the time budget,
 * then stores what it has with the files still to read ("pending"). The first index of a large collection is thus
 * built over several requests and by the background job (BuildOnlineIndex), never in one long request; the page
 * shows the progress. Only one process works on a user's index at a time (IndexStore lock).
 */
class Index {
	private const VERSION = 5; // 3: marks (notebook icon, plugin data, todo due, links); 4: text parts by keyed hash; 5: note favourite/pin (0.6)
	private const FULL_READ = 262144; // files up to this size are read whole
	private const MAX_WHOLE = 16777216; // larger files whose props are not in the tail are not read (memory)
	private const MAX_TRIES = 2; // steps that may die on one large file before it is skipped
	private const HEAD_TEXT = 81920; // first bytes of a large note: its title and the beginning of its text
	private const TEXT_MAX = 20000; // characters of a note's text kept for the full-text search
	private const LINK_CHUNK = 1048576; // the rest of a large note is read in chunks of this size for its links
	private const MAX_LINKS = 200; // as Marks::note
	private const TAIL = 65536;
	private const RECENT = 2; // seconds: a file whose mtime is this close to now may still change unseen (see above)
	private const INDEXED = [SyncItem::NOTE, SyncItem::FOLDER, SyncItem::RESOURCE, SyncItem::TAG, SyncItem::NOTE_TAG];
	public const NAME = '/^([0-9a-f]{32})\.md\z/';

	/** @var array<string, array> per request */
	private array $memo = [];
	/** @var array{0: string, 1: string, 2: int}|null large file a previous step was about to read: name, signature, tries */
	private ?array $reading = null;
	/** Unix time of the last heartbeat of the lock this process holds */
	private int $beatAt = 0;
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
	 * Whether the user may share the sync folder further (shared links, 0.3): false if it, or a folder above it in the
	 * user's files, lacks Nextcloud's share permission, e.g. a folder shared with the user without the right to share
	 * it again (also a group folder without it). True if there is no sync folder (then there is nothing to show).
	 * Only permission getters of the nodes.
	 */
	public function syncFolderShareable(string $uid): bool {
		$f = $this->syncFolder($uid);
		if ($f === null) {
			return true;
		}
		try {
			$home = $this->rootFolder->getUserFolder($uid)->getPath();
			for ($d = 0; $d < 100 && $f->getPath() !== $home; $d++) {
				if (!$f->isShareable()) {
					return false;
				}
				$f = $f->getParent();
			}
		} catch (NotFoundException|NotPermittedException|StorageNotAvailableException|StorageInvalidException $e) {
			return false;
		}
		return true;
	}

	/**
	 * The index of the user's sync folder, brought up to date as far as one step allows.
	 * 'complete' is false while files are still to be read ('pending' of 'total'); 'built' is true once the index
	 * was complete at least once (then the items are those of the last complete state plus what was read since).
	 * @param float $budget seconds of reading in this call
	 * @return array{etag: string, items: array<string, array>, files: array<string, array{0: string, 1: int, 2: int, 3?: string}>, pending: list<array>, total: int, built: bool, complete: bool}|null
	 */
	/** load() again, past the result kept for this request (another request may have finished updating meanwhile). */
	public function reload(string $uid, float $budget = 1.5): ?array {
		unset($this->memo[$uid]);
		return $this->load($uid, $budget);
	}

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
			$this->beatAt = time();
			$this->skipCrashed($uid);
			if ($index['pending'] === [] && $index['etag'] !== $etag) {
				$this->listChanges($folder, $index, $etag);
			}
			$this->readPending($uid, $folder, $index, $t0, $budget);
			if ($index['pending'] === []) {
				$index['etag'] = $index['next'];
				$index['built'] = true;
			}
			$t3 = hrtime(true);
			// Note texts first, then the index: if the step ends in between, the index still lists those files as
			// to be read, and the next step writes their texts again.
			$byPart = [];
			foreach ($this->texts as $id => $text) {
				$byPart[$this->store->textPart((string)$id)][(string)$id] = $text;
			}
			$this->texts = [];
			ksort($byPart);
			foreach ($byPart as $part => $changes) {
				$texts = $this->store->readTextPart($uid, self::VERSION, $fid, (string)$part);
				$max = $this->settings->textPartMax(); // beyond: not searchable, counted
				$bytes = 0;
				foreach ($texts as $t) {
					$bytes += strlen($t);
				}
				foreach ($changes as $id => $text) {
					$bytes -= strlen($texts[$id] ?? '');
					unset($texts[$id], $index['noText'][$id]);
					if ($text === null || $text === '') {
						continue;
					}
					if ($bytes + strlen($text) > $max) {
						$index['noText'][$id] = true; // the part is full: this note is not in the full-text search
						continue;
					}
					$texts[$id] = $text;
					$bytes += strlen($text);
				}
				$this->store->writeTextPart($uid, self::VERSION, $fid, (string)$part, $texts);
				unset($texts);
				$this->keepAlive($uid);
			}
			$this->store->write($uid, $index);
			$this->stats['write_ms'] = self::ms($t3);
		} finally {
			$this->store->release($uid);
		}
		$this->stats['total_ms'] = self::ms($t0);
		$this->stats['peak_mb'] = round(memory_get_peak_usage() / 1048576, 1);
		return $this->memo[$uid] = $index + ['complete' => $index['pending'] === []];
	}

	/**
	 * The items of the stored index of this sync folder as it was last saved (no file read, no update, no lock; for the
	 * conflict copy of NoteWriter: the notebook of a note whose file is gone), [] if there is none.
	 * @return array<string, array>
	 */
	public function storedItems(string $uid, int $folderId): array {
		$idx = $this->memo[$uid] ?? $this->store->read($uid, self::VERSION);
		return is_array($idx) && ($idx['folder'] ?? null) === $folderId && is_array($idx['items'] ?? null) ? $idx['items'] : [];
	}

	/** Forget the per-request result (the background job loads repeatedly). */
	public function reset(): void {
		$this->memo = [];
	}

	/**
	 * Full-text search in the note texts of the index load() returned for this user: per note whose text contains at
	 * least one of the words, those words (id => [word => true]). Reads the texts part by part from the app data (no
	 * user file), so memory stays at one part.
	 * @param list<string> $words lower case
	 * @return array<string, array<string, true>>
	 */
	public function textHits(string $uid, array $words): array {
		$t = hrtime(true);
		$folder = (int)($this->memo[$uid]['folder'] ?? 0);
		$out = [];
		if ($words !== []) {
			foreach (IndexStore::textParts() as $part) {
				foreach ($this->store->readTextPart($uid, self::VERSION, $folder, $part) as $id => $text) {
					foreach ($words as $w) {
						if (str_contains($text, $w)) {
							$out[(string)$id][$w] = true;
						}
					}
				}
			}
		}
		$this->stats['text_ms'] = self::ms($t);
		return $out;
	}

	/** The marker of a large file a step was about to read (IndexStore::setReading); kept until that file is reached. */
	private function skipCrashed(string $uid): void {
		$this->reading = $this->store->reading($uid);
	}

	/** Renews the lock's heartbeat every 30 s of a long step. */
	private function keepAlive(string $uid): void {
		if (time() - $this->beatAt >= 30) {
			$this->store->beat($uid);
			$this->beatAt = time();
		}
	}

	/** Searchable text of a note body: lower case, whitespace collapsed, capped. */
	public static function text(string $body): string {
		// U+FFFC stands where an import lost a line break (Renderer::OBJ): it separates words like whitespace
		$t = preg_replace('/[\s\x{FFFC}]+/u', ' ', mb_strtolower(mb_substr($body, 0, self::TEXT_MAX)));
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
			$row = $index['items'][substr($name, 0, 32)] ?? null;
			// a large note indexed before 0.5 (links of its head only): read again once, for all of its links (B2)
			$old = $sig[1] > self::FULL_READ && is_array($row) && $row['t'] === SyncItem::NOTE && !($row['f'] & 4) && !isset($row['lf']);
			if (($index['files'][$name] ?? null) !== $sig || $old) {
				$pending[] = [$name, $sig];
			}
		}
		foreach (array_keys($index['files']) as $name) {
			if (!isset($seen[$name])) {
				unset($index['files'][$name], $index['items'][substr($name, 0, 32)], $index['bad'][$name]);
				$this->texts[substr($name, 0, 32)] = null;
				$this->stats['removed']++;
			}
		}
		// By text part, then name: consecutive files share text parts, so a step writes few of them.
		$key = fn ($p) => $this->store->textPart(substr($p[0], 0, 32)) . $p[0];
		usort($pending, fn ($a, $b) => strcmp($key($a), $key($b)));
		$index['pending'] = $pending;
		$index['total'] = count($pending);
		$index['next'] = $etag;
		$this->stats['list_ms'] = self::ms($t1);
	}

	/** Reads pending files until the step limit or the time budget is reached. */
	private function readPending(string $uid, Folder $folder, array &$index, int $t0, float $budget): void {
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
			$this->keepAlive($uid);
			$sigKey = implode('/', $sig);
			$tries = $this->reading !== null && $this->reading[0] === $name && $this->reading[1] === $sigKey ? $this->reading[2] : 0;
			if ($tries >= self::MAX_TRIES) {
				// Steps died on this file (same signature) MAX_TRIES times: unreadable until it changes.
				$this->logger->warning('Note4ALL online: sync item ' . $name . ' skipped, ' . $tries . ' steps died while reading it');
				$index['files'][$name] = $sig;
				$index['bad'][$name] = true;
				unset($index['items'][$id]);
				$this->texts[$id] = null;
				$this->store->setReading($uid, null);
				$this->reading = null;
				continue;
			}
			$large = $sig[1] > self::FULL_READ;
			if ($large) {
				$this->store->setReading($uid, [$name, $sigKey, $tries + 1]); // counted if this step dies on it
			}
			try {
				$node = $folder->get($name);
				$item = $node instanceof File ? $this->readItem($node, $sig[1]) : null;
			} catch (NotFoundException $e) {
				unset($index['files'][$name], $index['items'][$id], $index['bad'][$name]);
				$this->texts[$id] = null;
				continue;
			} catch (LockedException $e) {
				// Being written right now (a Joplin client syncs): read it again with the next listing.
				$this->stats['locked']++;
				$index['next'] = '';
				continue;
			} finally {
				if ($large) {
					// This file is read: its crash record goes. A record of another file (a step died on that one)
					// is put back until that file is reached (other large files come first in this step).
					if ($this->reading !== null && $this->reading[0] === $name) {
						$this->reading = null;
					}
					$this->store->setReading($uid, $this->reading);
				}
			}
			$this->stats['parsed']++;
			// B30: still in the second of its last write: a further write in it may keep etag, size and mtime, so
			// this signature with a mark that no listing matches (the file is read again then)
			$index['files'][$name] = abs(time() - $sig[2]) <= self::RECENT ? [...$sig, 'recent'] : $sig; // not a far future mtime (clock skew): read once, as any file
			unset($index['items'][$id], $index['bad'][$name]);
			$this->texts[$id] = null;
			if ($item === null || $item['id'] !== $id) {
				$index['bad'][$name] = true; // not a sync item (or not readable): counted, shown on the page
			} elseif (in_array($item['type'], self::INDEXED, true)) {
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
		return $h === false ? null : [$h, (int)$file->getSize(), (int)$file->getId(), (string)$file->getEtag()];
	}

	/** The size of an attachment's data (`.resource/<id>`), without opening it; null if it is not there. */
	public function resourceSize(string $uid, string $id): ?int {
		$file = $this->syncFile($uid, '.resource/' . $id, $id);
		return $file === null ? null : (int)$file->getSize();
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
		if ($item['deleted'] && ($item['type'] === SyncItem::NOTE || $item['type'] === SyncItem::FOLDER)) {
			// when it went into the trash (Joplin: one time for a notebook and what is in it): an interrupted notebook
			// trash is shown and restored as one (0.5 E); rows of indexes before 0.5 E have none
			$r['dt'] = (string)($item['props']['deleted_time'] ?? '');
		}
		if ($item['type'] === SyncItem::NOTE) {
			$r['m'] = $item['markup'];
			$flags = Marks::noteFlags($item['props']);
			if ($flags) {
				$r['mk'] = $flags; // 0.6 P1: favourite, pin
			}
			$marks = Marks::note($item);
			if ($marks['due']) {
				$r['due'] = $marks['due'];
			}
			$links = $item['links'] ?? $marks['links']; // large notes: readItem found them in the whole file
			if ($links) {
				$r['l'] = $links;
			}
			if ($size > self::FULL_READ) {
				$r['lf'] = 1; // a large note whose links were read from the whole file (indexes before 0.5: the head only)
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
			// Title and the beginning of the text from the head (for the full-text search), props from the tail.
			$head = (string)stream_get_contents($h, self::HEAD_TEXT);
			// B2 (0.5): the links of the whole note (backlinks), not only of its head: the rest read in chunks, up to
			// MAX_WHOLE bytes (a link split by a chunk border is found by the overlap); nothing of it is kept but ids.
			$links = [];
			$seen = 0;
			$prev = $head;
			while (!feof($h) && $seen < self::MAX_WHOLE && count($links) < self::MAX_LINKS) {
				$chunk = fread($h, self::LINK_CHUNK);
				if ($chunk === false || $chunk === '') {
					break;
				}
				$seen += strlen($chunk);
				// a match that ends at the very end of a chunk may go on in the next one: taken only at the file's end
				// (else it is found again with the next chunk, through the overlap)
				$buf = substr($prev, -40) . $chunk;
				$last = feof($h) || $seen >= self::MAX_WHOLE;
				preg_match_all('/:\/([0-9a-f]{32})(?![0-9a-f])/', $buf, $mm, PREG_OFFSET_CAPTURE);
				foreach ($mm[1] as [$lid, $at]) {
					if ($last || $at + 32 < strlen($buf)) {
						$links[$lid] = true;
					}
				}
				$prev = $chunk;
			}
			$meta = null;
			if (fseek($h, -self::TAIL, SEEK_END) === 0) {
				$meta = SyncItem::parseLarge(mb_strcut($head, 0, self::HEAD_TEXT, 'UTF-8'), (string)stream_get_contents($h));
				if ($meta !== null && $meta['type'] === SyncItem::NOTE && !$meta['encrypted']) {
					// the head's links first (in order), then the rest's; the props block holds no `:/<id>` of the body
					$first = Marks::note($meta)['links'];
					$meta['links'] = array_slice(array_values(array_unique(array_merge($first, array_map('strval', array_keys($links))))), 0, self::MAX_LINKS);
				}
			}
			if ($meta === null) { // props longer than the tail (e.g. a large encrypted note), or no seeking: whole file
				if ($size > self::MAX_WHOLE) {
					return null; // unreadable: stays in the index with its signature, read again when it changes
				}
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
