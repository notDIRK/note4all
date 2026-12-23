<?php

// One robustness case of the note renderer (cases of both reviews; the second reviewer's probes plus own ones) in a process of its own (tests/online/unit.php runs it with PHP's
// memory_limit of the server, 512M): a fatal error (memory, time) only ends this process, the caller sees it.
// Prints JSON: ms, peak_mb, plain (shown as plain text instead of formatted), out (length), and a few counts.
// Run: php -d memory_limit=512M tests/online/render-case.php <case> [stack depth]
// The optional stack depth renders from that many nested calls (as a request does from inside Nextcloud): with Xdebug's
// max_nesting_level the frames already used count.
declare(strict_types=1);

$lib = __DIR__ . '/../../app/note4all/lib';
require $lib . '/Vendor/Parsedown.php';
require $lib . '/Online/StackGuard.php';
require $lib . '/Online/HtmlNormalizer.php';
require $lib . '/Online/Sanitizer.php';
require $lib . '/Online/SafeParsedown.php';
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
$K = 262144 - 64; // just under the Markdown limit
$H = 2097152 - 64; // just under the HTML limit
$rep = fn (string $s, int $n): string => str_repeat($s, intdiv($n, strlen($s)));
$deepAt = function (int $n, string $ind, string $m): string {
	$s = '';
	for ($i = 0; ; $i++) {
		$l = str_repeat($ind, $i) . $m . "x\n";
		if (strlen($s) + strlen($l) > $n) {
			return $s;
		}
		$s .= $l;
	}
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
	// Second review (stray end tags, quadratic inline parsing in Parsedown 1.7.4): just under the limits.
	'html-stray-close' => [$rep('<div></x>', $H), 2],
	'html-stray-close-md' => [$rep('<div></x>', $K), 1],
	'html-span-stray' => [$rep('<span></i>', $H), 2],
	'html-b-stray' => [$rep('<b></q>', $H), 2],
	'html-b-stray-md' => [$rep('<b></q>', $K), 1],
	'html-b-stray-700k' => [$rep('<b></q>', 700000), 2], // 100 000 elements: under MAX_ELEMENTS, only the depth stack stops it
	// Third review: reconstruction of active formatting elements, attributes (lexbor quadratic per element).
	'html-recon-20k' => ['<div>' . implode('', array_map(fn ($i) => "<b x$i>", range(1, 280))) . '</div>' . str_repeat('<div>x</div>', 1200), 2],
	'html-recon-60k' => ['<div>' . implode('', array_map(fn ($i) => "<b x$i>", range(1, 280))) . '</div>' . str_repeat('<div>x</div>', 5000), 2],
	// Fourth review: the pre-scan tokenized differently from the parser (end tags in comments, quotes, stray </p>).
	'r4-fbomb' => ['<div>' . implode('', array_map(fn ($i) => "<b x=$i><!--</b>-->", range(1, 400))) . '</div>' . str_repeat('<div>x</div>', 10000), 2],
	'r4-fbomb-2m' => ['<div>' . implode('', array_map(fn ($i) => "<b x=$i><!--</b>-->", range(1, 400))) . '</div>' . $rep('<div>x</div>', $H - 10000), 2],
	'r4-fbombq' => ['<div>' . implode('', array_map(fn ($i) => "<br a=x\"><b x=$i><br a=x\">", range(1, 400))) . '</div>' . $rep('<div>x</div>', $H - 20000), 2],
	'r4-qdepth' => [$rep('<br a=x">' . str_repeat('<div>', 60) . '<br a=x">', $H), 2],
	'r4-cdepth' => [str_repeat('<div>', 100000) . '<!--' . str_repeat('</div>', 100000) . '-->', 2],
	'r4-cdepthrep' => [$rep(str_repeat('<div>', 250) . '<!--' . str_repeat('</div>', 250) . '-->', $H), 2],
	'r4-fbomb19t' => ['<table>' . implode('', array_map(fn ($i) => "<b x=$i>", range(1, 19))) . $rep('<tr><td>x</td></tr>', $H - 200) . '</table>', 2],
	'r4-endtags' => ['<div>' . $rep('</foo>', $H), 2],
	'r4-unknownend' => [$rep('<span>x</q>', $H), 2],
	'r4-deeplist' => [$rep('<ul><li>', $H), 2],
	'r4-tables' => [$rep('<table><tr><td>', $H), 2],
	'r4-selects' => [$rep('<select><option>', $H), 2],
	'r4-templ' => [$rep('<template>', $H), 2],
	'r4-svg' => ['<svg>' . $rep('<g>', $H), 2],
	'r4-foster' => ['<table>' . $rep('<b x=1>x', $H) . '</table>', 2],
	'r4-aaa' => [str_repeat('<a x=1>', 19) . $rep('<p>x</a>', $H), 2],
	'r4-aaa2' => [str_repeat('<b x=1><i x=1><u x=1><s x=1><em x=1>', 3) . $rep('<div>x</b></div>', $H), 2],
	'r4-nobr' => [$rep('<nobr>x', $H), 2],
	'r4-attrs' => [$rep('<span ' . implode(' ', array_map(fn ($i) => "a$i", range(1, 64))) . '>', $H), 2],
	'r4-strayp' => [$rep('</p>', $H), 2],
	'r4-straypx' => [$rep('x</p>', $H), 2],
	'r4-straybr' => [$rep('</br>', $H), 2],
	'r4-aaadiv' => [implode('', array_map(fn ($i) => "<b x=$i><div>x</b>", range(1, 100000))), 2],
	'r4-aaanest' => [$rep('<a x=1>' . str_repeat('<div>', 250) . '</a>', $H), 2],
	'r4-p-flood' => [$rep('<p>', $H), 2],
	'r4-br-flood' => [$rep('<br>', $H), 2],
	'r4-td-flood' => ['<table>' . $rep('<td>', $H), 2],
	'r4-li-flood' => ['<ul>' . $rep('<li>', $H), 2],
	'r4-fbomb-md' => ['<div>' . implode('', array_map(fn ($i) => "<b x=$i><!--</b>-->", range(1, 400))) . "</div>\n\n" . $rep("<div>x</div>\n", $K - 12000), 1],
	'r4-qdepth-md' => [$rep('<br a=x">' . str_repeat('<div>', 60) . '<br a=x">', $K), 1],
	'html-recon-20-119k' => ['<div>' . str_repeat('<b>', 20) . '</div>' . str_repeat('<div>x</div>', 119000), 2],
	'html-recon-5-50k' => ['<div>' . str_repeat('<i>', 5) . '</div>' . str_repeat('<div>x</div>', 50000), 2],
	'html-recon-21' => ['<div>' . implode('', array_map(fn ($i) => "<i y$i>", range(1, 21))) . '</div>' . str_repeat('<div>x</div>', 100000), 2],
	'md-recon-raw' => ['<div>' . implode('', array_map(fn ($i) => "<b x$i>", range(1, 280))) . "</div>\n\n" . str_repeat("<div>x</div>\n", 15000), 1],
	'html-attrs-100k' => ['<div ' . implode(' ', array_map(fn ($i) => "a$i", range(1, 100000))) . '>x</div>', 2],
	'html-attrs-255k' => ['<div ' . implode(' ', array_map(fn ($i) => "a$i", range(1, 255000))) . '>x</div>', 2],
	'md-attrs-raw' => ['<div ' . implode(' ', array_map(fn ($i) => "a$i", range(1, 25000))) . '>x</div>', 1],
	'html-attrs-64-many' => [str_repeat('<span ' . implode(' ', array_map(fn ($i) => "a$i", range(1, 64))) . ">x</span>\n", 3000), 2],
	'html-attrs-newline' => ['<div' . implode('', array_map(fn ($i) => "\na$i", range(1, 100000))) . '>x</div>', 2],
	'html-fmt-20-ok' => [str_repeat('<b>', 20) . 'tief' . str_repeat('</b>', 20) . str_repeat('<p><b>fett</b> <i>kursiv</i> <a href="https://example.org">l</a></p>', 3000), 2],
	'html-only-stray' => [$rep('</x>', $H), 2],
	'html-div-b-reopen' => [$rep('<div><b></div>', $H), 2],
	'html-p-b-reopen' => [$rep('<p><b></p>', $H), 2],
	'html-div-matchclose' => [$rep('<div><span></span>', $H), 2],
	'html-table' => [$rep('<table><tr><td>', $H), 2],
	'html-li-ul' => [$rep('<ul><li>', $H), 2],
	'html-299' => [str_repeat(str_repeat('<div>', 299) . str_repeat('</div>', 299), intdiv($H, 299 * 11)), 2],
	'html-a-nest' => [$rep('<a href="#">', $H), 2],
	'html-font' => [$rep('<font>', $H), 2],
	'html-flat-p' => [$rep('<p>x', $H), 2],
	'md-indent-quote-list' => [$deepAt($K, '  ', '- > '), 1],
	'md-indent-olist' => [$deepAt($K, '   ', '1. '), 1],
	'md-20-runs' => [$rep(str_repeat('> ', 20) . "x\n", $K), 1],
	'md-20-list-runs' => [$rep(str_repeat('- ', 20) . "x\n", $K), 1],
	'md-list-indent-chain' => [(function (int $K): string { $s = ''; for ($ind = 0; ; $ind += 40) { $l = str_repeat(' ', $ind) . str_repeat('- ', 20) . "x\n"; if (strlen($s) + strlen($l) > $K) { return $s; } $s .= $l; } })($K), 1],
	'md-emph' => [$rep('*a **b ', $K), 1],
	'md-emph2' => [str_repeat('**', intdiv($K, 4)) . 'x' . str_repeat('**', intdiv($K, 4)), 1],
	'md-under' => [str_repeat('_', intdiv($K, 2)) . 'x' . str_repeat('_', intdiv($K, 2)), 1],
	'md-under-60k' => [str_repeat('_', 30000) . 'x' . str_repeat('_', 30000), 1],
	'md-under-lines' => [$rep(str_repeat('_', 3000) . 'x' . str_repeat('_', 3000) . "\n\n", $K), 1],
	'md-star-under' => [str_repeat('*_', 32000) . 'x' . str_repeat('_*', 32000), 1],
	'md-strike' => [str_repeat('~~', 32000) . 'x' . str_repeat('~~', 32000), 1],
	'md-links' => [str_repeat('[', intdiv($K, 2) - 2) . 'x' . str_repeat('](u)', intdiv($K, 8)), 1],
	'md-links2' => [$rep('[a](', $K), 1],
	'md-link-nest' => [str_repeat('[[', intdiv($K, 4)) . 'x' . str_repeat(']]', intdiv($K, 4)), 1],
	'md-img' => [$rep('![', $K), 1],
	'md-code' => [$rep('`', $K), 1],
	'md-backtick-mix' => [$rep('`a``', $K), 1],
	'md-backtick-runs' => [$rep('``` a ', $K), 1],
	'md-table-wide' => ['|' . str_repeat('a|', 20000) . "\n|" . str_repeat('-|', 20000) . "\n" . $rep('|' . str_repeat('1|', 20000) . "\n", $K - 80000), 1],
	'md-table-cells-emph' => ["|a|b|\n|-|-|\n" . $rep('|' . str_repeat('*', 200) . 'x|' . str_repeat('_', 200) . "|\n", $K), 1],
	'md-setext' => [$rep("a\n=\n", $K), 1],
	'md-fence' => [$rep("```\n", $K), 1],
	'md-fence-long' => ["```\n" . $rep("code line\n", $K - 10), 1],
	'md-indented-code' => [$rep("    code line\n", $K), 1],
	'md-autolink' => [$rep('http://a.b/', $K), 1],
	'md-autolink-tag' => [$rep('<http://a.b/', $K), 1],
	'md-lt' => [$rep('<a ', $K), 1],
	'md-html-comment' => [$rep('<!-- ', $K), 1],
	'md-html-block' => ["<div>\n" . $rep("text <b>x</b>\n", $K - 10), 1],
	'md-refs' => [$rep("[a]: http://x\n", $K), 1],
	'md-ref-use' => [$rep('[a][b] ', $K), 1],
	'md-entities' => [$rep('&amp', $K), 1],
	'md-escapes' => [$rep('\\*', $K), 1],
	'md-mixed-alt' => [$rep(str_repeat('> 1. ', 10) . "x\n", $K), 1],
	'md-nbsp-markers' => [str_repeat(">\u{a0}", 20000) . 'x', 1],
	'md-quote-indent3' => [str_repeat('>   ', 30000) . 'x', 1],
	'md-list-tab' => [str_repeat("-\t", 30000) . 'x', 1],
	'md-quote-list-nospace' => [str_repeat('>-', 30000) . 'x', 1],
	'md-quote-code' => [str_repeat('>    > ', 15000) . 'x', 1],
	'xss-plain' => [str_repeat('x', $K + 10) . '</pre><script>alert(1)</script><img src=x onerror=alert(1)>' . "\xff\xfe" . '"\'&', 1],
	'xss-plain-html' => [str_repeat('<div>', 400) . '</pre><script>alert(1)</script><img src=x onerror=alert(1)>', 2],
	'xss-brake' => [str_repeat('_', 60000) . 'x' . str_repeat('_', 60000) . "\n\n<script>alert(1)</script><img src=x onerror=alert(1)>", 1],
	default => [null, 0],
};
if ($src === null) {
	fwrite(STDERR, "unknown case $case\n");
	exit(2);
}
$s = new Sanitizer(fn (string $r) => '/res/' . $r, fn (string $n) => '/online/#note=' . $n, fn (string $i) => null);
$r = new Renderer($s);
$deep = function (int $d) use (&$deep, $r, $src, $markup): string {
	return $d > 1 ? $deep($d - 1) : $r->body($src, $markup);
};
$t = hrtime(true);
$out = $deep(max(1, (int)($argv[2] ?? 1)));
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
	'img' => substr_count($out, '<img'),
	'has' => [
		'Tiefes Zitat' => str_contains($out, 'Tiefes Zitat'),
		'Zwanzig' => str_contains($out, 'Zwanzig'),
		'&lt;script' => str_contains($out, '&lt;script&gt;'),
		'<pre' => str_contains($out, '<pre'),
		'<b>' => str_contains($out, '<b>fett</b>'),
	],
]) . "\n";
