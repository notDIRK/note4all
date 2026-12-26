<?php

// Unit tests of the block diff of the page history (0.5, M5: the changes of an earlier version shown formatted):
// the note's Markdown split into its blocks (blank lines; a fenced code block, also with blank lines, stays one block),
// the longest common subsequence of the blocks (s = same, d = only then, a = only now) and its size limit.
// Run: php tests/online/unit-diff.php   (exit 0 = all pass)
declare(strict_types=1);

require __DIR__ . '/../../app/note4all/lib/Online/BlockDiff.php';

use OCA\Note4All\Online\BlockDiff;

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

eq('blocks: split at blank lines, lines of a block together', ['# Titel', "Zeile eins\nZeile zwei", '- a\n- b'],
	BlockDiff::blocks("# Titel\n\nZeile eins\nZeile zwei\n\n\n- a\\n- b\n"));
eq('blocks: a fenced code block with blank lines is one block', ['Vorher', "```\ncode\n\nmehr code\n```", 'Nachher'],
	BlockDiff::blocks("Vorher\n\n```\ncode\n\nmehr code\n```\n\nNachher"));
eq('blocks: ~~~ fences and an unclosed fence (to the end)', ["~~~js\na\n\nb\n~~~", "```\nx\n\ny"], BlockDiff::blocks("~~~js\na\n\nb\n~~~\n\n```\nx\n\ny"));
eq('blocks: Windows line ends, blank lines with spaces', ['a', 'b'], BlockDiff::blocks("a\r\n \r\nb\r\n"));
eq('blocks: empty text', [], BlockDiff::blocks("\n\n  \n"));
eq('diff: same', [['s', 'a'], ['s', 'b']], BlockDiff::diff(['a', 'b'], ['a', 'b']));
eq('diff: a block changed = removed then added, neighbours the same', [['s', 'a'], ['d', 'b'], ['a', 'B'], ['s', 'c']], BlockDiff::diff(['a', 'b', 'c'], ['a', 'B', 'c']));
eq('diff: added at the end, removed at the start', [['d', 'x'], ['s', 'a'], ['a', 'y']], BlockDiff::diff(['x', 'a'], ['a', 'y']));
eq('diff: from nothing', [['a', 'a']], BlockDiff::diff([], ['a']));
eq('diff: moved block', [['d', 'b'], ['s', 'a'], ['a', 'b']], BlockDiff::diff(['b', 'a'], ['a', 'b']));
$big = array_map(fn ($i) => "b$i", range(1, 700));
check('diff: too many changed blocks to compare = null', BlockDiff::diff($big, array_reverse($big), 100000) === null);
check('diff: a long common start and end cost nothing', BlockDiff::diff(array_merge($big, ['x'], $big), array_merge($big, ['y'], $big), 100) !== null);
eq('runs: long unchanged runs shortened to 1 block next to a change (none before the first, after the last)', [['gap', 4], ['s', 'e'], ['d', 'f'], ['a', 'F'], ['s', 'g'], ['gap', 2]],
	BlockDiff::shorten([['s', 'a'], ['s', 'b'], ['s', 'c'], ['s', 'd'], ['s', 'e'], ['d', 'f'], ['a', 'F'], ['s', 'g'], ['s', 'h'], ['s', 'i']], 1));
eq('runs: a gap of one block is shown instead', [['s', 'a'], ['s', 'b'], ['d', 'c']], BlockDiff::shorten([['s', 'a'], ['s', 'b'], ['d', 'c']], 1));
eq('runs: nothing changed = everything', [['s', 'a'], ['s', 'b']], BlockDiff::shorten([['s', 'a'], ['s', 'b']], 1));

echo "$n checks, $fail failed\n";
exit($fail === 0 ? 0 : 1);
