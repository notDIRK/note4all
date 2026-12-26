<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Data of the network view (0.6 B36): notes as nodes, the links between them (`:/<id>` in a body, the index's row
 * 'l', as for the backlinks) as edges, and the notebook tree for the mind map. Pure functions of the index rows: no
 * file access, no note body (the rows hold none; only id, title, notebook, time, todo flags are copied out).
 *
 * What is shown is what the owner's lists show: a note that is not in the trash, no conflict, not encrypted (no title,
 * no known links: counted in 'encrypted' instead), not hidden by the user and not in a hidden notebook (or below one);
 * a notebook that is not in the trash and not hidden. An encrypted notebook is shown with an empty title and enc.
 * Notebook icons are left out (an image may be 100 KB, times 2000 notebooks); colour and emoji mark are kept.
 *
 * Bounded work and answer: at most MAX_NODES notes, MAX_EDGES edges and MAX_FOLDERS notebooks ('truncated' then);
 * a note's view walks at most two link steps and stops at MAX_NODES. No recursion (deep notebook or subpage chains),
 * the tree is a flat pre-order list with parent and depth (no JSON nesting limit). Loops in broken data (notebook
 * parents, subpages) are broken like the tree and the lists do (Marks::folderParents, Marks::effectiveParents).
 */
final class Graph {
	public const MAX_NODES = 2000;
	public const MAX_EDGES = 10000;
	public const MAX_FOLDERS = 2000;

	/** @var array<string, true> notes shown */
	private array $notes = [];
	/** @var array<string, true> encrypted notes that would be shown otherwise */
	private array $enc = [];
	/** @var array<string, string> notebooks shown => parent as the tree shows it ('' top level) */
	private array $parents = [];

	/**
	 * @param array<string, array> $items index rows by id
	 * @param array<string, mixed> $hiddenFolders hidden notebooks with those below them (Marks::hiddenFolders), as keys
	 * @param array<string, mixed> $hiddenNotes notes hidden by the user, as keys
	 */
	public function __construct(private array $items, array $hiddenFolders, array $hiddenNotes) {
		$parentOf = [];
		foreach ($items as $id => $r) {
			if (($r['t'] ?? 0) === SyncItem::FOLDER && !(($r['f'] ?? 0) & 1)) {
				$parentOf[(string)$id] = (string)($r['p'] ?? '');
			}
		}
		foreach (Marks::folderParents($parentOf) as $id => $p) {
			if (!isset($hiddenFolders[$id])) {
				$this->parents[(string)$id] = $p;
			}
		}
		foreach ($items as $id => $r) {
			$id = (string)$id;
			if (($r['t'] ?? 0) !== SyncItem::NOTE || (($r['f'] ?? 0) & 3) || isset($hiddenNotes[$id]) || isset($hiddenFolders[(string)($r['p'] ?? '')])) {
				continue;
			}
			if ($r['f'] & 4) {
				$this->enc[$id] = true;
			} else {
				$this->notes[$id] = true;
			}
		}
	}

	/** All shown notes and notebooks. */
	public function all(): array {
		return $this->scoped('all', null, array_keys($this->notes), array_keys($this->parents), count($this->enc));
	}

	/** A shown notebook with the notebooks below it and their notes; null if it is not a shown notebook. */
	public function folder(string $fid): ?array {
		if (!isset($this->parents[$fid])) {
			return null;
		}
		$children = [];
		foreach ($this->parents as $id => $p) {
			if ($p !== '') {
				$children[$p][] = (string)$id;
			}
		}
		$in = [];
		for ($stack = [$fid]; $stack !== [];) {
			$cur = array_pop($stack);
			$in[$cur] = true;
			foreach ($children[$cur] ?? [] as $c) {
				$stack[] = $c;
			}
		}
		$notes = [];
		$enc = 0;
		foreach ($this->items as $id => $r) {
			$id = (string)$id;
			if (isset($in[(string)($r['p'] ?? '')])) {
				if (isset($this->notes[$id])) {
					$notes[] = $id;
				} elseif (isset($this->enc[$id])) {
					$enc++;
				}
			}
		}
		return $this->scoped('folder', $fid, $notes, array_keys($in), $enc);
	}

	/**
	 * A shown note and the shown notes up to $depth (1 or 2) link steps away, either direction; null if it is not a
	 * shown note. Nodes in walk order (the note first, then the nearer ones).
	 */
	public function note(string $nid, int $depth): ?array {
		if (!isset($this->notes[$nid]) || $depth < 1 || $depth > 2) {
			return null;
		}
		$seen = [$nid => true];
		$encSeen = [];
		$ring = [$nid];
		$truncated = false;
		for ($d = 0; $d < $depth && !$truncated && $ring !== []; $d++) {
			// The ring's neighbours: the notes its notes link to, and the shown notes that link to one of them (one pass
			// over all links per step, no reverse index kept: memory only for the result).
			$inRing = array_flip($ring);
			$found = [];
			foreach ($ring as $cur) {
				foreach ($this->items[$cur]['l'] ?? [] as $o) {
					$found[(string)$o] = true;
				}
			}
			foreach ($this->notes as $id => $_) {
				if (!isset($found[$id]) && !isset($seen[$id])) {
					foreach ($this->items[$id]['l'] ?? [] as $to) {
						if (isset($inRing[(string)$to])) {
							$found[(string)$id] = true;
							break;
						}
					}
				}
			}
			$next = [];
			foreach ($found as $o => $_) {
				$o = (string)$o;
				if (isset($seen[$o])) {
					continue;
				}
				if (isset($this->enc[$o])) {
					$encSeen[$o] = true;
					continue;
				}
				if (!isset($this->notes[$o])) {
					continue;
				}
				if (count($seen) >= self::MAX_NODES) {
					$truncated = true;
					break;
				}
				$seen[$o] = true;
				$next[] = $o;
			}
			$ring = $next;
		}
		$out = $this->scoped('note', $nid, array_keys($seen), [], count($encSeen), false, false);
		$out['depth'] = $depth;
		$out['truncated'] = $out['truncated'] || $truncated;
		return $out;
	}

	/**
	 * The answer for a set of notes (and notebooks for the tree): nodes, edges among them, notebooks, tree.
	 * @param list<string> $noteIds
	 * @param list<string> $folderIds notebooks of the tree
	 * @param bool $tree false (note view): no tree, the notebooks are those of the nodes
	 */
	private function scoped(string $scope, ?string $center, array $noteIds, array $folderIds, int $enc, bool $sort = true, bool $tree = true): array {
		$totalNodes = count($noteIds);
		$totalFolders = count($folderIds);
		$truncated = false;
		if ($tree && count($folderIds) > self::MAX_FOLDERS) {
			// whole branches from the top down; the notes of notebooks cut off go too (no node points at a notebook
			// that is not in the answer)
			$folderIds = array_slice($this->nearestFirst($folderIds), 0, self::MAX_FOLDERS);
			$truncated = true;
			$keptF = array_flip($folderIds);
			$noteIds = array_values(array_filter($noteIds, function (string $id) use ($keptF): bool {
				$p = (string)($this->items[$id]['p'] ?? '');
				return !isset($this->parents[$p]) || isset($keptF[$p]);
			}));
		}
		if ($sort) { // most recently changed first: those are kept at the limit
			usort($noteIds, fn ($a, $b) => ($this->items[$b]['u'] ?? 0) <=> ($this->items[$a]['u'] ?? 0) ?: strcmp($a, $b));
		}
		if (count($noteIds) > self::MAX_NODES) {
			$noteIds = array_slice($noteIds, 0, self::MAX_NODES);
			$truncated = true;
		}
		$kept = array_flip($noteIds);
		// Edges: each link once, among the kept notes, none to itself
		$edges = [];
		$totalEdges = 0;
		foreach ($noteIds as $id) {
			$done = [];
			foreach ($this->items[$id]['l'] ?? [] as $to) {
				$to = (string)$to;
				if ($to === $id || !isset($kept[$to]) || isset($done[$to])) {
					continue;
				}
				$done[$to] = true;
				$totalEdges++;
				if (count($edges) < self::MAX_EDGES) {
					$edges[] = [$id, $to];
				} else {
					$truncated = true;
				}
			}
		}
		// Notebooks: those of the tree, or (note view) those of the nodes
		if (!$tree) {
			$fs = [];
			foreach ($noteIds as $id) {
				$p = (string)($this->items[$id]['p'] ?? '');
				if (isset($this->parents[$p])) {
					$fs[$p] = true;
				}
			}
			$folderIds = array_keys($fs);
		}
		$folderSet = array_flip($folderIds);
		$folders = [];
		foreach ($folderIds as $fid) {
			$r = $this->items[$fid];
			$mk = $r['mk'] ?? [];
			$p = $this->parents[$fid];
			$f = ['id' => $fid, 'title' => ($r['f'] & 4) ? '' : (string)$r['n'], 'parent' => isset($folderSet[$p]) ? $p : '', 'enc' => (bool)($r['f'] & 4)];
			if (isset($mk['color']) && isset(Marks::COLORS[$mk['color']])) {
				$f['color'] = $mk['color'];
				$f['hex'] = Marks::COLORS[$mk['color']];
			}
			if (isset($mk['mark']) && is_string($mk['mark'])) {
				$f['mark'] = $mk['mark'];
			}
			$folders[] = $f;
		}
		// Subpages of the Multitool plugin, per notebook among the kept notes
		$byFolder = [];
		foreach ($noteIds as $id) {
			$byFolder[(string)($this->items[$id]['p'] ?? '')][] = $id;
		}
		$noteParent = [];
		foreach ($byFolder as $fid => $ids) {
			$sp = $this->items[$fid]['mk']['subpages'] ?? null;
			if (isset($this->parents[$fid]) && is_array($sp) && $sp !== []) {
				$noteParent += Marks::effectiveParents($sp, $ids);
			}
		}
		$nodes = [];
		foreach ($noteIds as $id) {
			$r = $this->items[$id];
			$p = (string)($r['p'] ?? '');
			$node = ['id' => $id, 'title' => (string)$r['n'], 'folder' => isset($this->parents[$p]) ? $p : '',
				'updated' => (int)($r['u'] ?? 0), 'todo' => (bool)($r['f'] & 8), 'done' => (bool)($r['f'] & 16)];
			if (isset($noteParent[$id])) {
				$node['parent'] = $noteParent[$id];
			}
			$nodes[] = $node;
		}
		return [
			'scope' => $scope, 'center' => $center, 'depth' => 0,
			'nodes' => $nodes, 'edges' => $edges, 'folders' => $folders,
			'tree' => $tree ? $this->tree($scope === 'folder' ? $center : null, $folders, $nodes) : [],
			'encrypted' => $enc, 'truncated' => $truncated,
			'total' => ['nodes' => $totalNodes, 'edges' => $totalEdges, 'folders' => $tree ? $totalFolders : count($folders)],
			'limits' => ['nodes' => self::MAX_NODES, 'edges' => self::MAX_EDGES, 'folders' => self::MAX_FOLDERS],
		];
	}

	/**
	 * The notebooks ordered by their depth in the tree (top first), stable. Depths memoised: linear also for long chains
	 * (the parents have no loops, Marks::folderParents).
	 * @param list<string> $ids
	 * @return list<string>
	 */
	private function nearestFirst(array $ids): array {
		$depth = [];
		foreach ($ids as $id) {
			$path = [];
			for ($cur = $id; $cur !== '' && !isset($depth[$cur]); $cur = $this->parents[$cur] ?? '') {
				$path[] = $cur;
			}
			$d = $cur === '' ? -1 : $depth[$cur];
			foreach (array_reverse($path) as $q) {
				$depth[$q] = ++$d;
			}
		}
		$pos = array_flip($ids);
		usort($ids, fn ($a, $b) => $depth[$a] <=> $depth[$b] ?: $pos[$a] <=> $pos[$b]);
		return $ids;
	}

	/**
	 * Pre-order list for the mind map: notebooks (the plugin's order, then title), in each first the sub-notebooks,
	 * then the notes (title), subpages below their note. Notes without a shown notebook last at the top level (all).
	 * @return list<array{type: string, id: string, parent: string, depth: int}>
	 */
	private function tree(?string $root, array $folders, array $nodes): array {
		$kids = []; // parent id ('' = top) => list of [type, id]
		$cmp = [];
		foreach ($folders as $f) {
			$cmp[$f['id']] = ['id' => $f['id'], 'title' => $f['title']]
				+ (isset($this->items[$f['id']]['mk']['order']) ? ['order' => $this->items[$f['id']]['mk']['order']] : []);
		}
		$fsorted = array_values($cmp);
		usort($fsorted, [Marks::class, 'compare']);
		$parentOf = array_column($folders, 'parent', 'id');
		foreach ($fsorted as $f) {
			$p = $parentOf[$f['id']] ?? '';
			$kids[$f['id'] === $root ? "\0" : $p][] = ['folder', $f['id']];
		}
		$nsorted = $nodes;
		usort($nsorted, fn ($a, $b) => strnatcasecmp($a['title'], $b['title']) ?: strcmp($a['id'], $b['id']));
		$orphans = [];
		foreach ($nsorted as $n) {
			if (isset($n['parent'])) {
				$kids[$n['parent']][] = ['note', $n['id']];
			} elseif ($n['folder'] !== '' && isset($cmp[$n['folder']])) {
				$kids[$n['folder']][] = ['note', $n['id']];
			} else {
				$orphans[] = ['note', $n['id']];
			}
		}
		$top = $root !== null ? ($kids["\0"] ?? []) : [...($kids[''] ?? []), ...$orphans];
		$out = [];
		$stack = [];
		foreach (array_reverse($top) as $e) {
			$stack[] = [$e[0], $e[1], '', 0];
		}
		$seen = [];
		while ($stack !== []) {
			[$type, $id, $parent, $depth] = array_pop($stack);
			if (isset($seen[$id])) {
				continue;
			}
			$seen[$id] = true;
			$out[] = ['type' => $type, 'id' => $id, 'parent' => $parent, 'depth' => $depth];
			foreach (array_reverse($kids[$id] ?? []) as $e) {
				$stack[] = [$e[0], $e[1], $id, $depth + 1];
			}
		}
		return $out;
	}
}
