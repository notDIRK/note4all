<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * What a shared link shows, computed from the owner's online view index on every request (live, no copy):
 * - note: that note;
 * - folder: the notes of that notebook, with $withSub also of the notebooks below it (never above it);
 * - tag: all notes with that tag, wherever they are (dynamic: notes tagged later are included).
 * Never included: notes in the trash, conflicts, end-to-end encrypted notes (counted in 'encrypted', never decrypted),
 * notes and notebooks the owner hid in the online view (F4), notes in deleted, encrypted or hidden notebooks.
 * Attachments: only those linked from a shared note (the index's link list of each note).
 * A target that is missing, deleted, encrypted, hidden or of the wrong type gives null (the link shows "not valid").
 * Pure function of the index rows (Index::row); no file access.
 */
final class ShareScope {
	private const MAX_DEPTH = 100;

	/**
	 * @param array<string, array> $items index rows by id
	 * @param array{folders?: list<string>, notes?: list<string>, tags?: list<string>} $hidden what the owner hid
	 * @return array{notes: array<string, string>, folders: array<string, string>, resources: array<string, true>, encrypted: int}|null
	 *         notes: id => notebook id; folders (notebook shares): id => parent id within the share ('' for the shared one)
	 */
	public static function compute(array $items, string $kind, string $itemId, bool $withSub, array $hidden): ?array {
		$target = $items[$itemId] ?? null;
		if ($target === null || !preg_match(SyncItem::ID, $itemId)) {
			return null;
		}
		$hiddenNotes = array_flip($hidden['notes'] ?? []);
		$parentOf = [];
		foreach ($items as $id => $r) {
			if ($r['t'] === SyncItem::FOLDER) {
				$parentOf[(string)$id] = (string)$r['p'];
			}
		}
		$hiddenFolders = $hidden['folders'] ?? [] ? Marks::hiddenFolders($parentOf, $hidden['folders']) : [];
		// A notebook is usable if it, and every notebook above it, is not deleted, not encrypted and not hidden.
		$usable = [];
		$folderOk = function (string $id) use (&$usable, $items, $parentOf, $hiddenFolders): bool {
			if (isset($usable[$id])) {
				return $usable[$id];
			}
			$ok = true;
			$seen = [];
			for ($p = $id, $d = 0; $p !== '' && isset($parentOf[$p]) && $d < self::MAX_DEPTH && !isset($seen[$p]); $p = $parentOf[$p], $d++) {
				$seen[$p] = true;
				if (($items[$p]['f'] & 5) || isset($hiddenFolders[$p])) {
					$ok = false;
					break;
				}
			}
			return $usable[$id] = $ok;
		};
		$encrypted = 0;
		// A note that may be shown: not deleted, no conflict, not hidden, in a usable notebook (or none); encrypted: counted.
		$noteOk = function (string $id) use ($items, $hiddenNotes, $folderOk, &$encrypted): bool {
			$r = $items[$id] ?? null;
			if ($r === null || $r['t'] !== SyncItem::NOTE || ($r['f'] & 3) || isset($hiddenNotes[$id])) {
				return false;
			}
			$p = (string)$r['p'];
			if (isset($items[$p]) && ($items[$p]['t'] !== SyncItem::FOLDER || !$folderOk($p))) {
				return false;
			}
			if ($r['f'] & 4) {
				$encrypted++;
				return false;
			}
			return true;
		};
		$notes = [];
		$folders = [];
		switch ($kind) {
			case 'note':
				if (!$noteOk($itemId)) {
					return null;
				}
				$notes[$itemId] = (string)$target['p'];
				break;
			case 'folder':
				if ($target['t'] !== SyncItem::FOLDER || !$folderOk($itemId)) {
					return null;
				}
				$folders[$itemId] = '';
				if ($withSub) {
					$children = [];
					foreach ($parentOf as $id => $p) {
						$children[$p][] = (string)$id;
					}
					$queue = [$itemId];
					while ($queue !== []) {
						$f = array_shift($queue);
						foreach ($children[$f] ?? [] as $c) {
							if (!isset($folders[$c]) && $folderOk($c)) {
								$folders[$c] = $f;
								$queue[] = $c;
							}
						}
					}
				}
				foreach ($items as $id => $r) {
					if ($r['t'] === SyncItem::NOTE && isset($folders[(string)$r['p']]) && $noteOk((string)$id)) {
						$notes[(string)$id] = (string)$r['p'];
					}
				}
				break;
			case 'tag':
				if ($target['t'] !== SyncItem::TAG || ($target['f'] & 5) || in_array($itemId, $hidden['tags'] ?? [], true)) {
					return null;
				}
				$tagged = [];
				foreach ($items as $r) {
					if ($r['t'] === SyncItem::NOTE_TAG && !($r['f'] & 1) && ($r['tag'] ?? '') === $itemId) {
						$tagged[(string)($r['note'] ?? '')] = true;
					}
				}
				foreach (array_keys($tagged) as $id) {
					if ($noteOk((string)$id)) {
						$notes[(string)$id] = (string)$items[$id]['p'];
					}
				}
				break;
			default:
				return null;
		}
		$resources = [];
		foreach (array_keys($notes) as $id) {
			foreach ($items[$id]['l'] ?? [] as $lid) {
				$r = $items[$lid] ?? null;
				if ($r !== null && $r['t'] === SyncItem::RESOURCE && !($r['f'] & 1)) {
					$resources[(string)$lid] = true;
				}
			}
		}
		return ['notes' => $notes, 'folders' => $folders, 'resources' => $resources, 'encrypted' => $encrypted];
	}

	/**
	 * Reference of a note or attachment in the link's URLs instead of its Joplin id: opaque, stable while the link's
	 * token stays (a new link gives new references), 64 bit.
	 */
	public static function ref(string $tokenHash, string $id): string {
		return substr(hash_hmac('sha256', $id, $tokenHash), 0, 16);
	}
}
