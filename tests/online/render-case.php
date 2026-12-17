<?php

// One robustness case of the note renderer in a process of its own (tests/online/unit.php runs it with PHP's
// memory_limit of the server, 512M): a fatal error (memory, time) only ends this process, the caller sees it.
// Prints JSON: ms, peak_mb, plain (shown as plain text instead of formatted), out (length), and a few counts.
// Run: php -d memory_limit=512M tests/online/render-case.php <case>
declare(strict_types=1);

$lib = __DIR__ . '/../../app/note4all/lib';
require $lib . '/Vendor/Parsedown.php';
require $lib . '/Online/Sanitizer.php';
require $lib . '/Online/Renderer.php';

use OCA\Note4All\Online\Renderer;
use OCA\Note4All\Online\Sanitizer;

$case = $argv[1] ?? '';
$deepList = function (int $n): string {
	$s = '';
	for ($i = 0; strlen($s) < $n; $i++) {
		$s .= str_repeat('  ', $i) . "- x\n";
	}
	return $s;
};
[$src, $markup] = match ($case) {
	// Nesting: a run of block markers at the start of a line nests one level per marker in Parsedown.
	'quote-run-50k' => [str_repeat('>', 50000), 1],
	'quote-run-30' => [str_repeat('> ', 30) . 'Tiefes Zitat', 1],
	'quote-20' => [str_repeat('>', 20) . ' Zwanzig', 1],
	'list-run-32k' => [str_repeat('- ', 16000) . 'x', 1],
	'olist-run-32k' => [str_repeat('1. ', 11000) . 'x', 1],
	'mixed-run-32k' => [str_repeat('> - ', 8000) . 'x', 1],
	'hr-stars' => ["a\n\n" . str_repeat('* ', 40) . "\n\nb", 1],
	'deep-indent-list' => [$deepList(250000), 1],
	// Size: Parsedown 1.7.4 is quadratic in several constructs; large notes are shown as plain text.
	'tasks-6.7m' => [str_repeat("- [ ] eine Aufgabe mit etwas Text dazu\n", 172000), 1],
	'table-1m' => ["|a|b|\n|-|-|\n" . str_repeat("|1|2|\n", 170000), 1],
	'quotes-1m' => [str_repeat("> x\n", 262144), 1],
	'big-plain-script' => [str_repeat("Text <script>alert(1)</script> & mehr\n", 30000), 1],
	// Below the limit, worst cases measured: still quick.
	'brackets-250k' => [str_repeat('[', 250000), 1],
	'table-250k' => ["|a|b|\n|-|-|\n" . str_repeat("|1|2|\n", 42000), 1],
	'lt-250k' => [str_repeat('<', 250000), 1],
	// HTML: deep nesting is quadratic in the HTML parser; normal large HTML (web clips) stays formatted.
	'html-nest-200k' => [str_repeat('<div>', 40000), 2],
	'md-html-nest-200k' => [str_repeat('<div>', 40000), 1],
	'html-b-200k' => [str_repeat('<b>', 66000), 2],
	'html-flat-2m' => [str_repeat('<div class="x"><p>Text <b>fett</b> <a href="https://a.example/">l</a></p></div>', 26000), 2],
	'html-p-unclosed' => [str_repeat('<p>Absatz <li>Punkt ', 3000), 2],
	'html-3m' => [str_repeat('<p>Text</p>', 300000), 2],
	default => [null, 0],
};
if ($src === null) {
	fwrite(STDERR, "unknown case $case\n");
	exit(2);
}
$s = new Sanitizer(fn (string $r) => '/res/' . $r, fn (string $n) => '/online/#note=' . $n, fn (string $i) => null);
$r = new Renderer($s);
$t = hrtime(true);
$out = $r->body($src, $markup);
echo json_encode([
	'case' => $case,
	'in' => strlen($src),
	'ms' => round((hrtime(true) - $t) / 1e6),
	'peak_mb' => round(memory_get_peak_usage() / 1048576),
	'plain' => $r->plain,
	'out' => strlen($out),
	'blockquote' => substr_count($out, '<blockquote>'),
	'ul' => substr_count($out, '<ul>'),
	'ol' => substr_count($out, '<ol>'),
	'hr' => substr_count($out, '<hr'),
	'script' => substr_count($out, '<script'),
	'has' => [
		'Tiefes Zitat' => str_contains($out, 'Tiefes Zitat'),
		'Zwanzig' => str_contains($out, 'Zwanzig'),
		'&lt;script' => str_contains($out, '&lt;script&gt;'),
		'<pre' => str_contains($out, '<pre'),
		'<b>' => str_contains($out, '<b>fett</b>'),
	],
]) . "\n";
