<?php

// Unit tests of the network view's data (0.6 B36, lib/Online/Graph.php): which notes and notebooks it shows (never
// trash, conflicts, encrypted notes, hidden notes or notebooks), the edges, the tree for the mind map, cycles in the
// data and the limits. Pure functions on index rows, no Nextcloud needed.
// Run: php tests/online/unit-graph.php   (exit code 0 = all pass)
declare(strict_types=1);

$lib = __DIR__ . '/../../app/note4all/lib';
require $lib . '/Online/SyncItem.php';
require $lib . '/Online/Marks.php';
require $lib . '/Online/Graph.php';

use OCA\Note4All\Online\Graph;
use OCA\Note4All\Online\Marks;
use OCA\Note4All\Online\SyncItem;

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
	check($name, $want === $got, 'want ' . var_export($want, true) . ', got ' . var_export($got, true));
}
function id(string $s): string {
	return substr(hash('md5', $s), 0, 32);
}
function note(string $p, string $title, array $links = [], int $f = 0, int $u = 1000): array {
	return ['t' => SyncItem::NOTE, 'p' => $p, 'n' => $title, 'f' => $f, 'u' => $u, 'l' => $links, 'body' => 'SECRET BODY'];
}
function folder(string $p, string $title, int $f = 0, array $mk = []): array {
	return ['t' => SyncItem::FOLDER, 'p' => $p, 'n' => $title, 'f' => $f, 'u' => 0, 'mk' => $mk];
}
function ids(array $list): array {
	$out = array_map(fn ($x) => $x['id'], $list);
	sort($out);
	return $out;
}
function sorted(array $a): array {
	sort($a);
	return $a;
}

// --- A collection with everything the lists leave out ------------------------------------------------------------
[$fA, $fB, $fB1, $fH, $fH1, $fE, $fT] = [id('fA'), id('fB'), id('fB1'), id('fH'), id('fH1'), id('fE'), id('fT')];
[$a1, $a2, $a3, $b1, $b11, $h1, $h11, $enc, $trash, $conf, $hidNote, $e1, $res, $orph] =
	array_map('id', ['a1', 'a2', 'a3', 'b1', 'b11', 'h1', 'h11', 'enc', 'trash', 'conf', 'hidNote', 'e1', 'res', 'orph']);
$tiny = 'data:image/png;base64,' . base64_encode(str_repeat('x', 50));
$items = [
	$fA => folder('', 'Alpha', 0, ['color' => 'red', 'mark' => '📁', 'order' => 1, 'icon' => ['type' => 'image', 'src' => $tiny],
		'subpages' => [$a2 => $a1, $a3 => $a2]]),
	$fB => folder('', 'Beta', 0, ['color' => 'blue']),
	$fB1 => folder($fB, 'Beta sub'),
	$fH => folder('', 'Hidden'),
	$fH1 => folder($fH, 'Hidden sub'),
	$fE => folder('', '', 4),
	$fT => folder('', 'In trash', 1),
	$a1 => note($fA, 'A one', [$a2, $b1, $h1, $enc, $trash, $conf, $hidNote, $res, $a1, $a2], 0, 5000),
	$a2 => note($fA, 'A two', [$a1], 8 | 16, 4000),
	$a3 => note($fA, 'A three', [], 0, 3000),
	$b1 => note($fB, 'B one', [$b11], 0, 2000),
	$b11 => note($fB1, 'B sub one', [$a1], 0, 1000),
	$h1 => note($fH, 'H one', [$a1]),
	$h11 => note($fH1, 'H sub one', [$a1]),
	$enc => note($fA, '', [], 4),
	$trash => note($fA, 'Trashed', [$a1], 1),
	$conf => note($fA, 'Conflict', [$a1], 2),
	$hidNote => note($fB, 'Hidden note', [$a1]),
	$e1 => note($fE, 'In encrypted notebook', [], 0, 100),
	$res => ['t' => SyncItem::RESOURCE, 'p' => '', 'n' => 'file.png', 'f' => 0, 'u' => 0],
	$orph => note(id('gone'), 'Orphan', [], 0, 50),
];
$hiddenFolders = Marks::hiddenFolders(array_map(fn ($r) => $r['p'], array_filter($items, fn ($r) => $r['t'] === SyncItem::FOLDER && !($r['f'] & 1))), [$fH]);
$hiddenNotes = [$hidNote => 0];
$g = new Graph($items, $hiddenFolders, $hiddenNotes);

$all = $g->all();
eq('all: scope', 'all', $all['scope']);
eq('all: notes shown', sorted([$a1, $a2, $a3, $b1, $b11, $e1, $orph]), ids($all['nodes']));
eq('all: notebooks shown (no hidden, none in the trash)', sorted([$fA, $fB, $fB1, $fE]), ids($all['folders']));
eq('all: encrypted notes counted, not shown', 1, $all['encrypted']);
$json = json_encode($all);
check('all: no body in the answer', !str_contains($json, 'SECRET') && !str_contains($json, 'body'));
foreach (['H one', 'H sub one', 'Hidden', 'Trashed', 'Conflict', 'Hidden note', 'In trash', 'file.png'] as $t) {
	check("all: \"$t\" not in the answer", !str_contains($json, '"' . $t . '"'));
}
check('all: no notebook image (size), no icon at all', !str_contains($json, 'data:image') && !str_contains($json, '"icon"'));
$edges = $all['edges'];
eq('all: edges among shown notes only, no self link, unique', sorted([
	"$a1>$a2", "$a1>$b1", "$a2>$a1", "$b1>$b11", "$b11>$a1"]), sorted(array_map(fn ($e) => $e[0] . '>' . $e[1], $edges)));
$byId = array_column($all['nodes'], null, 'id');
eq('node a1: title', 'A one', $byId[$a1]['title']);
eq('node a1: notebook', $fA, $byId[$a1]['folder']);
eq('node a2: todo done', [true, true], [$byId[$a2]['todo'], $byId[$a2]['done']]);
eq('node a2: subpage parent', $a1, $byId[$a2]['parent'] ?? null);
eq('node a3: subpage parent', $a2, $byId[$a3]['parent'] ?? null);
check('node a1: no parent', !isset($byId[$a1]['parent']));
eq('node orphan: no notebook', '', $byId[$orph]['folder']);
eq('node keys', ['id', 'title', 'folder', 'updated', 'todo', 'done'], array_keys($byId[$a1]));
$fById = array_column($all['folders'], null, 'id');
eq('folder Alpha: colour name, hex, mark', ['red', Marks::COLORS['red'], '📁'], [$fById[$fA]['color'], $fById[$fA]['hex'], $fById[$fA]['mark']]);
eq('folder encrypted: no title, enc', ['', true], [$fById[$fE]['title'], $fById[$fE]['enc']]);
eq('folder Beta sub: parent', $fB, $fById[$fB1]['parent']);
check('all: not truncated', $all['truncated'] === false);
eq('all: totals', ['nodes' => 7, 'edges' => 5, 'folders' => 4], $all['total']);

// Tree for the mind map: pre-order, notebooks by the plugin's order then title, sub-notebooks before notes, subpages below their note
$tree = array_map(fn ($e) => [$e['type'], $e['id'], $e['parent'], $e['depth']], $all['tree']);
eq('all: tree', [
	['folder', $fA, '', 0],
	['note', $a1, $fA, 1],
	['note', $a2, $a1, 2],
	['note', $a3, $a2, 3],
	['folder', $fE, '', 0],
	['note', $e1, $fE, 1],
	['folder', $fB, '', 0],
	['folder', $fB1, $fB, 1],
	['note', $b11, $fB1, 2],
	['note', $b1, $fB, 1],
	['note', $orph, '', 0],
], $tree);

// --- One notebook --------------------------------------------------------------------------------------------------
$fb = $g->folder($fB);
eq('folder: notes of it and below it', sorted([$b1, $b11]), ids($fb['nodes']));
eq('folder: notebooks', sorted([$fB, $fB1]), ids($fb['folders']));
eq('folder: edges inside', ["$b1>$b11"], array_map(fn ($e) => $e[0] . '>' . $e[1], $fb['edges']));
eq('folder: tree root is the notebook', ['folder', $fB, '', 0], array_map(fn ($e) => $e, array_values($fb['tree'][0])));
eq('folder: center', $fB, $fb['center']);
eq('folder hidden: null', null, $g->folder($fH));
eq('folder below a hidden one: null', null, $g->folder($fH1));
eq('folder in the trash: null', null, $g->folder($fT));
eq('folder unknown: null', null, $g->folder(id('nope')));
eq('folder: a note id is no notebook', null, $g->folder($a1));
$fe = $g->folder($fE);
eq('folder encrypted: its plain notes', [$e1], ids($fe['nodes']));

// --- One note, depth 1 and 2 ---------------------------------------------------------------------------------------
$n1 = $g->note($b1, 1);
eq('note depth 1: itself, links out and in', sorted([$b1, $b11, $a1]), ids($n1['nodes']));
eq('note depth 1: center first', $b1, $n1['nodes'][0]['id']);
eq('note depth 1: edges among them', sorted(["$a1>$b1", "$b1>$b11", "$b11>$a1"]), sorted(array_map(fn ($e) => $e[0] . '>' . $e[1], $n1['edges'])));
eq('note: no tree', [], $n1['tree']);
eq('note: notebooks of its nodes', sorted([$fA, $fB, $fB1]), ids($n1['folders']));
$n2 = $g->note($b1, 2);
eq('note depth 2: second ring too', sorted([$b1, $b11, $a1, $a2]), ids($n2['nodes']));
eq('note: depth in answer', 2, $n2['depth']);
$n0 = $g->note($a3, 1);
eq('note without links: itself only', [$a3], ids($n0['nodes']));
eq('note without links: no edges', [], $n0['edges']);
foreach (['hidden note' => $hidNote, 'note in hidden notebook' => $h1, 'note below hidden notebook' => $h11, 'encrypted' => $enc,
	'trash' => $trash, 'conflict' => $conf, 'resource' => $res, 'unknown' => id('x'), 'notebook id' => $fA] as $what => $nid) {
	eq("note center $what: null", null, $g->note($nid, 1));
}
$na = $g->note($a1, 1);
check('note a1: hidden/encrypted/trash neighbours not shown', !array_intersect(ids($na['nodes']), [$h1, $h11, $enc, $trash, $conf, $hidNote, $res]));
eq('note a1: encrypted neighbour counted', 1, $na['encrypted']);
check('note a1: no body', !str_contains(json_encode($na), 'SECRET'));

// --- Cycles ---------------------------------------------------------------------------------------------------------
[$c1, $c2, $c3, $l1, $l2, $s1, $s2] = array_map('id', ['c1', 'c2', 'c3', 'l1', 'l2', 's1', 's2']);
$cy = [
	$l1 => folder($l2, 'Loop one', 0, ['subpages' => [$s1 => $s2, $s2 => $s1]]),
	$l2 => folder($l1, 'Loop two'),
	$c1 => note($l1, 'C1', [$c2]), $c2 => note($l1, 'C2', [$c3]), $c3 => note($l2, 'C3', [$c1]),
	$s1 => note($l1, 'S1'), $s2 => note($l1, 'S2'),
];
$gc = new Graph($cy, [], []);
$ca = $gc->all();
eq('cycle: every note once', sorted([$c1, $c2, $c3, $s1, $s2]), ids($ca['nodes']));
eq('cycle: tree has every notebook and note once', 7, count($ca['tree']));
eq('cycle: tree ids unique', 7, count(array_unique(array_column($ca['tree'], 'id'))));
eq('cycle: notebook loop at the top level', ['', ''], [array_column($ca['folders'], null, 'id')[$l1]['parent'], array_column($ca['folders'], null, 'id')[$l2]['parent']]);
check('cycle: subpage loop broken (no parent)', !isset(array_column($ca['nodes'], null, 'id')[$s1]['parent']) && !isset(array_column($ca['nodes'], null, 'id')[$s2]['parent']));
eq('cycle: link ring depth 2 from C1', sorted([$c1, $c2, $c3]), ids($gc->note($c1, 2)['nodes']));
eq('cycle: a loop member is a top notebook of its own (as in the tree)', [$l1], ids($gc->folder($l1)['folders']));

// Deep chains: no recursion, no JSON depth problem
$deep = [];
$prev = '';
for ($i = 0; $i < 700; $i++) {
	$fid = id("deep$i");
	$deep[$fid] = folder($prev, "D$i");
	$prev = $fid;
}
$chain = [];
$nprev = null;
for ($i = 0; $i < 700; $i++) {
	$nid = id("chain$i");
	$deep[$nid] = note($prev, "N$i");
	if ($nprev !== null) {
		$chain[$nid] = $nprev;
	}
	$nprev = $nid;
}
$deep[$prev]['mk'] = ['subpages' => $chain];
$gd = (new Graph($deep, [], []))->all();
eq('deep: 1400 tree entries', 1400, count($gd['tree']));
eq('deep: last depth', 1399, end($gd['tree'])['depth']);
check('deep: JSON encodes', json_encode($gd) !== false);

// --- Limits ---------------------------------------------------------------------------------------------------------
$big = [id('bigf') => folder('', 'Big')];
for ($i = 0; $i < 2500; $i++) {
	$big[id("big$i")] = note(id('bigf'), "Big $i", [], 0, $i);
}
$gb = (new Graph($big, [], []))->all();
eq('limit: 2000 nodes', 2000, count($gb['nodes']));
check('limit: truncated', $gb['truncated'] === true);
eq('limit: total nodes before the cut', 2500, $gb['total']['nodes']);
eq('limit: the most recently changed kept', id('big2499'), $gb['nodes'][0]['id']);
eq('limit: tree has only kept notes', 2001, count($gb['tree']));
eq('limits in answer', ['nodes' => 2000, 'edges' => 10000, 'folders' => 2000], $gb['limits']);

$dense = [id('df') => folder('', 'Dense')];
$dn = array_map(fn ($i) => id("dn$i"), range(0, 199));
foreach ($dn as $i => $nid) {
	$dense[$nid] = note(id('df'), "Dn $i", array_values(array_filter(array_slice(array_merge($dn, $dn), $i + 1, 60), fn ($x) => $x !== $nid)));
}
$gx = (new Graph($dense, [], []))->all();
eq('limit: 10000 edges', 10000, count($gx['edges']));
check('limit: edges truncated', $gx['truncated'] === true);
eq('limit: total edges', 12000, $gx['total']['edges']);
$gx1 = (new Graph($dense, [], []))->note($dn[0], 2);
check('limit: note view within limits', count($gx1['nodes']) <= 2000 && count($gx1['edges']) <= 10000);

$manyF = [];
for ($i = 0; $i < 2100; $i++) {
	$manyF[id("mf$i")] = folder('', "F $i");
}
$gm = (new Graph($manyF, [], []))->all();
eq('limit: 2000 notebooks', 2000, count($gm['folders']));
check('limit: notebooks truncated', $gm['truncated'] === true);

// Hub note: depth 2 from a note linked by 3000 notes stops at the limit
$hub = [id('hf') => folder('', 'Hub'), id('hub') => note(id('hf'), 'Hub')];
for ($i = 0; $i < 3000; $i++) {
	$hub[id("sp$i")] = note(id('hf'), "Spoke $i", [id('hub')]);
}
$gh = (new Graph($hub, [], []))->note(id('hub'), 1);
eq('limit hub: 2000 nodes', 2000, count($gh['nodes']));
check('limit hub: truncated', $gh['truncated'] === true);
eq('limit hub: center first', id('hub'), $gh['nodes'][0]['id']);

// Hub at depth 2: the walk stops at the limit too
$gh2 = (new Graph($hub, [], []))->note(id('sp0'), 2);
eq('limit hub depth 2: 2000 nodes', 2000, count($gh2['nodes']));
check('limit hub depth 2: truncated', $gh2['truncated'] === true);

// Notebook cut: notes of cut notebooks go too, every node's notebook is in the answer
$cut = [];
for ($i = 0; $i < 2100; $i++) {
	$cut[id("cf$i")] = folder($i ? id('cf0') : '', sprintf('CF %04d', $i));
	$cut[id("cn$i")] = note(id("cf$i"), "CN $i", [], 0, $i);
}
$cut[id('free')] = note('', 'Free note');
$gcut = (new Graph($cut, [], []))->all();
$fset = array_flip(ids($gcut['folders']));
check('notebook cut: truncated', $gcut['truncated'] === true);
check('notebook cut: every node folder shown or empty', array_reduce($gcut['nodes'], fn ($ok, $x) => $ok && ($x['folder'] === '' || isset($fset[$x['folder']])), true));
eq('notebook cut: 2000 notebooks; nodes at their limit (2001 left after the notebook cut)', [2000, 2000], [count($gcut['folders']), count($gcut['nodes'])]);
eq('notebook cut: top notebook kept', true, isset($fset[id('cf0')]));
$treeIds = array_flip(array_column($gcut['tree'], 'id'));
check('notebook cut: every node in the tree', array_reduce($gcut['nodes'], fn ($ok, $x) => $ok && isset($treeIds[$x['id']]), true));

// Only notes without notebook: still a tree
$free = (new Graph([id('f1') => note('', 'F1'), id('f2') => note(id('nofolder'), 'F2')], [], []))->all();
eq('no notebooks: tree of the free notes', [['note', id('f1'), '', 0], ['note', id('f2'), '', 0]],
	array_map(fn ($e) => [$e['type'], $e['id'], $e['parent'], $e['depth']], $free['tree']));
$empty = (new Graph([], [], []))->all();
eq('empty collection', [[], [], [], [], false], [$empty['nodes'], $empty['edges'], $empty['folders'], $empty['tree'], $empty['truncated']]);
eq('empty notebook in the tree', [['folder', id('ef'), '', 0]], array_map(fn ($e) => [$e['type'], $e['id'], $e['parent'], $e['depth']],
	(new Graph([id('ef') => folder('', 'Empty')], [], []))->all()['tree']));

// Notebook chain deeper than the notebook limit: cut from the top down, quick
$chainF = [];
$prev = '';
for ($i = 0; $i < 12000; $i++) {
	$fid = id("ch$i");
	$chainF[$fid] = folder($prev, "Ch $i");
	$prev = $fid;
}
$t0 = hrtime(true);
$gch = (new Graph($chainF, [], []))->all();
$chMs = (hrtime(true) - $t0) / 1e6;
eq('chain 12000: 2000 notebooks, top first', [2000, id('ch0')], [count($gch['folders']), $gch['tree'][0]['id']]);
eq('chain 12000: depth of the last', 1999, end($gch['tree'])['depth']);
check('chain 12000: under 1 s', $chMs < 1000, sprintf('%.0f ms', $chMs));

// Memory: 20000 notes with 200 links each, the note view keeps no reverse index
$mem = [id('memf') => folder('', 'Mem')];
$mids = array_map(fn ($i) => id("m$i"), range(0, 19999));
foreach ($mids as $i => $mid) {
	$mem[$mid] = ['t' => SyncItem::NOTE, 'p' => id('memf'), 'n' => "M $i", 'f' => 0, 'u' => $i,
		'l' => array_map(fn ($k) => $mids[($i * 31 + $k * 97) % 20000], range(0, 199))];
}
$gmem = new Graph($mem, [], []);
$base = memory_get_usage();
if (function_exists('memory_reset_peak_usage')) {
	memory_reset_peak_usage(); // PHP 8.2+ (the containers); older: the peak so far, an upper bound
}
$t0 = hrtime(true);
$r = $gmem->note($mids[0], 2);
$memMs = (hrtime(true) - $t0) / 1e6;
$peak = (memory_get_peak_usage() - $base) / 1048576;
echo sprintf("Graph 20000 notes x 200 links: note depth 2 %.0f ms, +%.1f MB peak\n", $memMs, $peak);
check('memory: note view under 64 MB extra', $peak < 64, sprintf('%.1f MB', $peak));
check('memory: within limits', count($r['nodes']) <= 2000 && count($r['edges']) <= 10000);

// Time with ~1300 notes (all, and depth 2)
$t = [];
for ($f = 0; $f < 30; $f++) {
	$t[id("tf$f")] = folder($f % 3 ? id('tf' . ($f - 1)) : '', "TF $f", 0, ['color' => 'green']);
}
for ($i = 0; $i < 1300; $i++) {
	$t[id("tn$i")] = note(id('tf' . ($i % 30)), "Note $i", [id('tn' . (($i * 7) % 1300)), id('tn' . (($i * 13 + 1) % 1300)), id('tn' . (($i + 1) % 1300))], 0, $i);
}
$t0 = hrtime(true);
$ga = (new Graph($t, [], []))->all();
$ms = (hrtime(true) - $t0) / 1e6;
$t0 = hrtime(true);
(new Graph($t, [], []))->note(id('tn5'), 2);
$ms2 = (hrtime(true) - $t0) / 1e6;
echo sprintf("Graph 1300 notes: all %.1f ms (%d nodes, %d edges), note depth 2 %.1f ms\n", $ms, count($ga['nodes']), count($ga['edges']), $ms2);
check('time: all under 500 ms', $ms < 500);

echo "unit-graph.php: $n checks, $fail failed\n";
exit($fail ? 1 : 0);
