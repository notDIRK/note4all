<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * The changes of an earlier version of a note, block by block (0.5, page history: shown formatted, not as Markdown
 * lines). Pure functions, no file access:
 * - blocks(): the Markdown split at blank lines; a fenced code block (``` or ~~~, also with blank lines inside, an
 *   unclosed one to the end) stays one block.
 * - diff(): longest common subsequence of two block lists, [['s'|'d'|'a', block], …] (s same, d only in the earlier
 *   version = removed since, a only now = added since); common start and end first; null over $max cells.
 * - shorten(): unchanged runs next to a change keep $ctx blocks, the rest becomes ['gap', n].
 */
final class BlockDiff {
	/** @return list<string> */
	public static function blocks(string $md): array {
		$out = [];
		$cur = [];
		$fence = null;
		foreach (preg_split('/\r\n|\r|\n/', $md) as $line) {
			if ($fence !== null) {
				$cur[] = $line;
				if (preg_match('/^ {0,3}(`{3,}|~{3,})\s*$/', $line, $m) && $m[1][0] === $fence[0] && strlen($m[1]) >= strlen($fence)) {
					$fence = null;
				}
				continue;
			}
			if (trim($line) === '') {
				if ($cur !== []) {
					$out[] = implode("\n", $cur);
					$cur = [];
				}
				continue;
			}
			if (preg_match('/^ {0,3}(`{3,}|~{3,})/', $line, $m)) {
				$fence = $m[1];
			}
			$cur[] = $line;
		}
		if ($cur !== []) {
			$out[] = rtrim(implode("\n", $cur), "\n");
		}
		return $out;
	}

	/**
	 * @param list<string> $a the earlier version's blocks
	 * @param list<string> $b the current ones
	 * @return list<array{0: string, 1: string}>|null
	 */
	public static function diff(array $a, array $b, int $max = 250000): ?array {
		$i = 0;
		$ea = count($a);
		$eb = count($b);
		while ($i < $ea && $i < $eb && $a[$i] === $b[$i]) {
			$i++;
		}
		while ($ea > $i && $eb > $i && $a[$ea - 1] === $b[$eb - 1]) {
			$ea--;
			$eb--;
		}
		$x = array_slice($a, $i, $ea - $i);
		$y = array_slice($b, $i, $eb - $i);
		$n = count($x);
		$m = count($y);
		if ($n * $m > $max) {
			return null;
		}
		$w = $m + 1;
		$t = array_fill(0, ($n + 1) * $w, 0);
		for ($p = $n - 1; $p >= 0; $p--) {
			for ($q = $m - 1; $q >= 0; $q--) {
				$t[$p * $w + $q] = $x[$p] === $y[$q] ? $t[($p + 1) * $w + $q + 1] + 1 : max($t[($p + 1) * $w + $q], $t[$p * $w + $q + 1]);
			}
		}
		$out = [];
		for ($k = 0; $k < $i; $k++) {
			$out[] = ['s', $a[$k]];
		}
		$p = $q = 0;
		while ($p < $n || $q < $m) {
			if ($p < $n && $q < $m && $x[$p] === $y[$q]) {
				$out[] = ['s', $x[$p]];
				$p++;
				$q++;
			} elseif ($p < $n && ($q >= $m || $t[($p + 1) * $w + $q] >= $t[$p * $w + $q + 1])) {
				$out[] = ['d', $x[$p++]]; // removed first, then what came in its place
			} else {
				$out[] = ['a', $y[$q++]];
			}
		}
		for ($k = $ea; $k < count($a); $k++) {
			$out[] = ['s', $a[$k]];
		}
		return $out;
	}

	/**
	 * @param list<array{0: string, 1: string}> $d
	 * @return list<array{0: string, 1: string|int}>
	 */
	public static function shorten(array $d, int $ctx = 1): array {
		$changed = false;
		foreach ($d as $x) {
			$changed = $changed || $x[0] !== 's';
		}
		if (!$changed) {
			return $d;
		}
		$out = [];
		for ($k = 0, $len = count($d); $k < $len;) {
			if ($d[$k][0] !== 's') {
				$out[] = $d[$k++];
				continue;
			}
			$e = $k;
			while ($e < $len && $d[$e][0] === 's') {
				$e++;
			}
			$head = $k === 0 ? 0 : $ctx;
			$tail = $e === $len ? 0 : $ctx;
			$run = array_slice($d, $k, $e - $k);
			if (count($run) > $head + $tail + 1) {
				array_push($out, ...array_slice($run, 0, $head));
				$out[] = ['gap', count($run) - $head - $tail];
				array_push($out, ...array_slice($run, count($run) - $tail));
			} else {
				array_push($out, ...$run);
			}
			$k = $e;
		}
		return $out;
	}
}
