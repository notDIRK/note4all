<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * 0.5 E: items of Joplin's trash that went in together (one deleted_time) and are not inside a notebook of the trash:
 * the rest of a notebook trash or restore that stopped midway (or notes Joplin trashed together). The trash list shows
 * them as one entry, NoteWriter::untrashGroup() restores them as one. Pure: works on index rows only.
 */
class TrashGroups {
	/**
	 * The items of the trash that are not inside a notebook of the trash, by the time they went in (index rows with
	 * 'dt'), only times shared by two or more of them (one alone is an entry of its own in the trash).
	 * @return array<string, list<string>>
	 */
	public static function byTime(array $items): array {
		$by = [];
		foreach ($items as $id => $r) {
			if (($r['t'] !== SyncItem::NOTE && $r['t'] !== SyncItem::FOLDER) || !($r['f'] & 1) || ($r['f'] & 6) || !isset($r['dt'])
				|| !preg_match('/^[1-9][0-9]{0,15}\z/', $r['dt'])) {
				continue;
			}
			$p = $items[$r['p']] ?? null;
			if (is_array($p) && $p['t'] === SyncItem::FOLDER && ($p['f'] & 1)) {
				continue; // inside a notebook of the trash: it comes back with that one
			}
			if ($r['t'] === SyncItem::NOTE && (!is_array($p) || $p['t'] !== SyncItem::FOLDER)) {
				continue; // its notebook is gone: an entry of its own, restored into a notebook the user picks (critic E2 M1)
			}
			$by[$r['dt']][] = (string)$id;
		}
		return array_filter($by, fn ($ids) => count($ids) >= 2);
	}
}
