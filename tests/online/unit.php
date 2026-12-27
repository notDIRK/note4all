<?php

// Unit tests of the online view's pure parts (no Nextcloud needed): sync item parser, HTML sanitizer, renderer.
// Run: php tests/online/unit.php   (exit code 0 = all pass)
declare(strict_types=1);

$lib = __DIR__ . '/../../app/note4all/lib';
require $lib . '/Vendor/Parsedown.php';
require $lib . '/Online/SyncItem.php';
require $lib . '/Online/StackGuard.php';
require $lib . '/Online/HtmlNormalizer.php';
require $lib . '/Online/Sanitizer.php';
require $lib . '/Online/SafeParsedown.php';
require $lib . '/Online/Renderer.php';
require $lib . '/Service/OnlineSettings.php';
require $lib . '/Online/Marks.php';
require $lib . '/Online/Search.php';
require $lib . '/Online/Links.php';
require $lib . '/Online/Index.php';

use OCA\Note4All\Online\Marks;
use OCA\Note4All\Online\Index;
use OCA\Note4All\Online\HtmlNormalizer;
use OCA\Note4All\Online\Renderer;
use OCA\Note4All\Online\Search;
use OCA\Note4All\Online\Links;
use OCA\Note4All\Online\Sanitizer;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Service\OnlineSettings;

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

$id = str_repeat('a', 32);
$pid = str_repeat('b', 32);

// ---- Parser: format as written by @joplin/lib BaseItem.serialize (title, blank, body, blank, props) ----
$note = "Mein Titel\n\nZeile 1\n\nZeile 3 nach Leerzeile\n\nid: $id\nparent_id: $pid\ncreated_time: 2025-01-01T00:00:00.000Z\n"
	. "updated_time: 2025-01-02T03:04:05.678Z\nis_conflict: 0\nsource_url: http://x/a\\nb\nis_todo: 1\ntodo_completed: 0\n"
	. "user_updated_time: 2025-01-03T00:00:00.000Z\nencryption_cipher_text: \nencryption_applied: 0\nmarkup_language: 1\ndeleted_time: 0\ntype_: 1";
$it = SyncItem::parse($note);
eq('parse note type', 1, $it['type'] ?? null);
eq('parse note title', 'Mein Titel', $it['title'] ?? null);
eq('parse note body keeps blank lines', "Zeile 1\n\nZeile 3 nach Leerzeile", $it['body'] ?? null);
eq('parse note id', $id, $it['id'] ?? null);
eq('parse note parent', $pid, $it['parent_id'] ?? null);
eq('parse note updated (user_updated_time wins)', 1735862400000, $it['updated'] ?? null);
eq('parse escaped newline in prop', "http://x/a\nb", $it['props']['source_url'] ?? null);
eq('parse todo', true, $it['todo'] ?? null);
eq('parse not encrypted', false, $it['encrypted'] ?? null);

$folder = "Ordner A\n\nid: $pid\ncreated_time: 2025-01-01T00:00:00.000Z\nupdated_time: 2025-01-01T00:00:00.000Z\nparent_id: \ndeleted_time: 0\ntype_: 2";
$f = SyncItem::parse($folder);
eq('parse folder type', 2, $f['type'] ?? null);
eq('parse folder title', 'Ordner A', $f['title'] ?? null);
eq('parse folder root parent', '', $f['parent_id'] ?? null);
eq('parse folder no body', '', $f['body'] ?? null);

// Note with empty body: serialize skips the empty body, so the file is title, blank, props.
$empty = "Leer\n\nid: $id\nparent_id: $pid\ntype_: 1";
eq('parse empty body', '', SyncItem::parse($empty)['body'] ?? null);
eq('parse empty body title', 'Leer', SyncItem::parse($empty)['title'] ?? null);

// Encrypted (serializeForSync: only kept keys + encryption_*; no title/body lines).
$enc = "id: $id\nparent_id: $pid\nupdated_time: 2025-01-02T00:00:00.000Z\ndeleted_time: 0\ntype_: 1\nencryption_applied: 1\nencryption_cipher_text: JED01abc";
$e = SyncItem::parse($enc);
eq('parse encrypted flag', true, $e['encrypted'] ?? null);
eq('parse encrypted title empty', '', $e['title'] ?? null);
eq('parse encrypted parent kept', $pid, $e['parent_id'] ?? null);

// Deleted (trash), conflict, resource, revision (not indexed), garbage.
eq('parse deleted', true, SyncItem::parse("T\n\nid: $id\ndeleted_time: 1735862400000\ntype_: 1")['deleted'] ?? null);
eq('parse conflict', true, SyncItem::parse("T\n\nid: $id\nis_conflict: 1\ntype_: 1")['conflict'] ?? null);
$res = SyncItem::parse("bild.png\n\nid: $id\nmime: image/png\nfile_extension: png\nsize: 123\nencryption_blob_encrypted: 0\ntype_: 4");
eq('parse resource mime', 'image/png', $res['props']['mime'] ?? null);
eq('parse resource type', 4, $res['type'] ?? null);
eq('parse garbage', null, SyncItem::parse("kein item\nohne props"));
eq('parse missing type', null, SyncItem::parse("T\n\nid: $id"));
eq('parse bad id', null, SyncItem::parse("T\n\nid: ../../etc\ntype_: 1"));
eq('parse CRLF tolerant', 'T', SyncItem::parse("T\r\n\r\nid: $id\r\ntype_: 2")['title'] ?? null);

// Head/tail parse for large files: title from the head, props from the tail (cut first line).
$big = "Großer Titel\n\n" . str_repeat("text\n", 100000) . "\nid: $id\nparent_id: $pid\nupdated_time: 2025-01-02T00:00:00.000Z\ntype_: 1";
$m = SyncItem::parseMeta(substr($big, 0, 4096), substr($big, -1000), false);
eq('meta title', 'Großer Titel', $m['title'] ?? null);
eq('meta parent', $pid, $m['parent_id'] ?? null);
// Tail without the separating blank line is not enough: null (caller then reads the whole file).
$encBig = "id: $id\nparent_id: $pid\nencryption_cipher_text: " . str_repeat('x', 200000) . "\nencryption_applied: 1\ntype_: 1";
// Third review: parse without splitting the whole file into lines (it took about 65 times the file's size).
$child = function (string $code): string {
	$p = proc_open([PHP_BINARY, '-d', 'memory_limit=96M', '-r', 'require ' . var_export(__DIR__ . '/../../app/note4all/lib/Online/SyncItem.php', true) . '; ' . $code],
		[1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
	$out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
	proc_close($p);
	return trim($out);
};
eq('parse: 8 MB of empty lines in the body within 96 MB', 'ok 8388608', $child('$s = "T\n\n" . str_repeat("\n", 8388608) . "\n\nid: " . str_repeat("a", 32) . "\ntype_: 1"; $i = OCA\Note4All\Online\SyncItem::parse($s); echo $i ? "ok " . strlen($i["body"]) : "null";'));
eq('parse: 16 MB without props within 96 MB', 'NULL', $child('$s = str_repeat("x\n", 8388608); var_export(OCA\Note4All\Online\SyncItem::parse($s) === null ? null : 1);'));
eq('parse: a million property lines is no item (Joplin writes fewer than 100)', 'NULL', $child('$s = "T\n\nb\n\n"; for ($i = 0; $i < 1000000; $i++) { $s .= "k$i: v\n"; } $s .= "id: " . str_repeat("a", 32) . "\ntype_: 1"; var_export(OCA\Note4All\Online\SyncItem::parse($s) === null ? null : 1);'));
eq('parse: CRLF file', ['T', "eins\nzwei"], (fn ($i) => [$i['title'] ?? null, $i['body'] ?? null])(SyncItem::parse("T\r\n\r\neins\r\nzwei\r\n\r\nid: " . str_repeat('a', 32) . "\r\ntype_: 1")));
eq('parse: title only', ['T', ''], (fn ($i) => [$i['title'] ?? null, $i['body'] ?? null])(SyncItem::parse("T\n\nid: " . str_repeat('a', 32) . "\ntype_: 1")));
eq('parse: props only', ['', ''], (fn ($i) => [$i['title'] ?? null, $i['body'] ?? null])(SyncItem::parse("id: " . str_repeat('a', 32) . "\ntype_: 1")));
eq('parse: trailing newline is no item (as Joplin: last line must be a property)', null, SyncItem::parse("T\n\nb\n\nid: " . str_repeat('a', 32) . "\ntype_: 1\n"));

eq('meta tail without separator', null, SyncItem::parseMeta(substr($encBig, 0, 4096), substr($encBig, -1000), false));
eq('meta complete encrypted', $pid, SyncItem::parseMeta($encBig, '', true)['parent_id'] ?? null);

// ---- Real files written by Joplin itself (joplin CLI 3.7.4, @joplin/lib 3.7.4, filesystem sync target; synthetic
// content, created for this test: tests/online/fixtures/joplin-cli-3.7.4/README) ----
$fx = __DIR__ . '/fixtures/joplin-cli-3.7.4';
$real = [];
foreach (glob($fx . '/plain/*.md') as $file) {
	$it = SyncItem::parse((string)file_get_contents($file));
	check('real file parses: ' . basename($file), $it !== null && $it['id'] . '.md' === basename($file));
	if ($it !== null) {
		$real[$it['title'] !== '' ? $it['title'] : 'type' . $it['type']] = $it;
	}
}
eq('real folder nested', $real['Echt Oben']['id'] ?? 'x', $real['Echt Unter']['parent_id'] ?? 'y');
eq('real top folder', '', $real['Echt Oben']['parent_id'] ?? 'y');
check('real md note body (attach puts the image first)', str_contains($real['Echte Notiz Markdown']['body'] ?? '', "# Überschrift\n\nText mit **fett** und Leerzeile\n\n- [ ] offen") && str_contains($real['Echte Notiz Markdown']['body'] ?? '', '](:/'), $real['Echte Notiz Markdown']['body'] ?? '');
eq('real md note in the sub folder (mkbook --parent switched to it)', $real['Echt Unter']['id'] ?? 'x', $real['Echte Notiz Markdown']['parent_id'] ?? 'y');
eq('real html note markup', 2, $real['Echte HTML-Notiz']['markup'] ?? null);
eq('real trashed note', true, $real['Echt geloescht']['deleted'] ?? null);
eq('real todo', true, $real['Echte Aufgabe']['todo'] ?? null);
eq('real resource mime', 'image/png', $real['red.png']['props']['mime'] ?? null);
eq('real tag', 5, $real['echt-tag']['type'] ?? null);
eq('real note-tag (no title line)', 6, $real['type6']['type'] ?? null);
eq('real note-tag links tag', $real['echt-tag']['id'] ?? 'x', $real['type6']['props']['tag_id'] ?? 'y');
$enc = 0;
foreach (glob($fx . '/e2ee/*.md') as $file) {
	$it = SyncItem::parse((string)file_get_contents($file));
	check('real e2ee file parses: ' . basename($file), $it !== null && $it['encrypted'] === true && $it['title'] === '' && $it['updated'] > 0);
	$enc++;
}
eq('real e2ee files present', 3, $enc);

// ---- Marks: Joplin's notebook icon and the Notebook Multitool plugin's notebook data (real files: fixtures marks/) ----
$byTitle = [];
foreach (glob($fx . '/marks/*.md') as $f) {
	$it = SyncItem::parse((string)file_get_contents($f));
	if ($it !== null && $it['title'] !== '') {
		$byTitle[$it['title']] = $it;
	}
}
check('marks fixtures: all notebooks and notes read', count(array_intersect(['Marken Oben', 'Marken Unter', 'Marken Drei', 'Marken FA', 'Marken Bild', 'Marken Böse', 'Seite Eltern', 'Seite Kind', 'Aufgabe offen', 'Aufgabe erledigt', 'Mit Anhang', 'Konfliktfassung'], array_keys($byTitle))) === 12, implode(',', array_keys($byTitle)));
$m = fn (string $t) => Marks::folder($byTitle[$t]['props']);
eq('Joplin icon: emoji', ['type' => 'emoji', 'emoji' => '📚'], $m('Marken Oben')['icon'] ?? null);
eq('Joplin icon: FontAwesome name', ['type' => 'fa', 'name' => 'fas fa-book'], $m('Marken FA')['icon'] ?? null);
eq('Joplin icon: PNG data URL kept as image', 'image', $m('Marken Bild')['icon']['type'] ?? null);
check('Joplin icon: PNG data URL is a PNG', str_starts_with($m('Marken Bild')['icon']['src'] ?? '', 'data:image/png;base64,iVBOR'));
eq('Joplin icon: SVG data URL dropped', null, $m('Marken Böse')['icon'] ?? null);
eq('Joplin icon: "ab" is no emoji, dropped', null, $m('Marken Drei')['icon'] ?? null);
eq('no icon field: none', null, $m('Marken Unter')['icon'] ?? null);
eq('plugin: colour, emoji, order, favourite', ['color' => 'blue', 'mark' => '🚀', 'order' => 1000, 'favorite' => true], array_intersect_key($m('Marken Oben'), ['color' => 1, 'mark' => 1, 'order' => 1, 'favorite' => 1]));
eq('plugin: colour + order, no emoji', ['color' => 'green', 'order' => 2000], array_intersect_key($m('Marken Unter'), ['color' => 1, 'mark' => 1, 'order' => 1, 'favorite' => 1]));
eq('plugin: unknown colour, invalid emoji and order ignored', [], array_intersect_key($m('Marken Drei'), ['color' => 1, 'mark' => 1, 'order' => 1, 'favorite' => 1]));
eq('plugin: newer format still read like the plugin (colour), bad emoji / favourite ignored', ['color' => 'red'], array_intersect_key($m('Marken Böse'), ['color' => 1, 'mark' => 1, 'order' => 1, 'favorite' => 1]));
eq('plugin: subpages (unknown child kept here, dropped against the notes later)', [$byTitle['Seite Kind']['id'] => $byTitle['Seite Eltern']['id']], array_intersect_key($m('Marken Oben')['subpages'] ?? [], [$byTitle['Seite Kind']['id'] => 1]));
eq('note: todo due time', 1798761600000, Marks::note($byTitle['Aufgabe offen'])['due'] ?? null);
eq('note: done todo', true, $byTitle['Aufgabe erledigt']['done']);
eq('note: conflict', true, $byTitle['Konfliktfassung']['conflict']);
$rs = array_values(array_filter(array_map(fn ($f) => SyncItem::parse((string)file_get_contents($f)), glob($fx . '/marks/*.md')), fn ($i) => $i && $i['type'] === SyncItem::RESOURCE));
eq('note: attachment link found', [$rs[0]['id'] ?? '?'], Marks::note($byTitle['Mit Anhang'])['links'] ?? null);
eq('note: no links', [], Marks::note($byTitle['Seite Eltern'])['links'] ?? null);
// isIcon exactly like the plugin's meta.ts
foreach (['📁', '❤️', '🗓️', '👍🏽', '👨‍👩‍👧', '🇩🇪', '✅'] as $ok) {
	check("isIcon accepts $ok", Marks::isIcon($ok));
}
foreach (['', "📁\u{FF9E}" /* extending letter: one grapheme, refused for the letter */, 'a', 'ab', '📁📁', '📁a', '1️⃣', '<', '📁<', ' 📁', '&', str_repeat('🇩', 9), '"', null, 5, ['📁']] as $bad) {
	check('isIcon refuses ' . var_export($bad, true), !Marks::isIcon($bad));
}
// Plugin data: deleted entry, broken JSON, wrong types
$ud = fn (array $m) => ['user_data' => json_encode([Marks::PLUGIN => ['m' => $m]])];
eq('plugin: deleted entry ignored', [], Marks::folder($ud(['v' => ['v' => 1, 'c' => 'red'], 't' => 1, 'd' => 1])));
eq('plugin: broken user_data ignored', [], Marks::folder(['user_data' => '{"io.github.notdirk.notebook-multitool":']));
eq('plugin: other plugin ignored', [], Marks::folder(['user_data' => json_encode(['other.plugin' => ['m' => ['v' => ['c' => 'red'], 't' => 1]]])]));
eq('plugin: colour by own property only', [], Marks::folder($ud(['v' => ['c' => 'constructor'], 't' => 1])));
eq('plugin: order must be finite number', [], Marks::folder($ud(['v' => ['o' => '5'], 't' => 1])));
eq('plugin: float order kept', ['order' => 1500.5], Marks::folder($ud(['v' => ['o' => 1500.5], 't' => 1])));
// Third review: user_data over 256 KB is not decoded (json_decode of MB of nested arrays costs memory per value).
eq('plugin: user_data of 256 KB decoded', ['color' => 'red'], Marks::folder(['user_data' => json_encode([Marks::PLUGIN => ['m' => ['v' => ['c' => 'red'], 't' => 1]], 'pad' => str_repeat('x', 262144 - 120)])]));
eq('plugin: user_data over 256 KB ignored', [], Marks::folder(['user_data' => json_encode([Marks::PLUGIN => ['m' => ['v' => ['c' => 'red'], 't' => 1]], 'pad' => str_repeat('x', 262144)])]));
// Joplin icon: data URL only as a real raster image, small; FontAwesome name only as class list
$ic = fn (array $i) => Marks::folder(['icon' => json_encode($i)])['icon'] ?? null;
$gif = 'data:image/gif;base64,' . base64_encode("GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;");
eq('icon: GIF data URL', 'image', $ic(['type' => 2, 'dataUrl' => $gif])['type'] ?? null);
eq('icon: PNG header but HTML type refused', null, $ic(['type' => 2, 'dataUrl' => 'data:text/html;base64,' . base64_encode("\x89PNG\r\n\x1a\n")]));
eq('icon: HTML content declared as PNG refused', null, $ic(['type' => 2, 'dataUrl' => 'data:image/png;base64,' . base64_encode('<script>alert(1)</script>')]));
eq('icon: not base64 refused', null, $ic(['type' => 2, 'dataUrl' => 'data:image/png,%89PNG']));
eq('icon: too large refused', null, $ic(['type' => 2, 'dataUrl' => 'data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\n" . str_repeat('x', 300000))]));
eq('icon: http URL refused', null, $ic(['type' => 2, 'dataUrl' => 'https://evil.example/x.png']));
eq('icon: FontAwesome with quote refused', null, $ic(['type' => 3, 'name' => 'fas fa-book" onclick="x']));
eq('icon: FontAwesome without fa- refused', null, $ic(['type' => 3, 'name' => 'javascript']));
eq('icon: FontAwesome brands', ['type' => 'fa', 'name' => 'fab fa-github'], $ic(['type' => 3, 'name' => 'fab fa-github']));
eq('icon: emoji with markup refused', null, $ic(['type' => 1, 'emoji' => '<img src=x>']));
eq('icon: unknown type refused', null, $ic(['type' => 9, 'emoji' => '📁']));
eq('icon: broken JSON refused', null, Marks::folder(['icon' => '{"type":1,'])['icon'] ?? null);
// Subpages: like the plugin's effectiveParents (unknown ids out, loop members to the top level)
[$a, $b, $c, $d, $x] = [str_repeat('1', 32), str_repeat('2', 32), str_repeat('3', 32), str_repeat('4', 32), str_repeat('9', 32)];
eq('subpages: valid chain kept, unknown and loop dropped', [$b => $a, $d => $b], Marks::effectiveParents([$b => $a, $d => $b, $x => $a, $a => $c, $c => $a, $b . 'x' => $a], [$a, $b, $c, $d]));
eq('subpages: self parent dropped', [], Marks::effectiveParents([$a => $a], [$a]));
// Folder order like the plugin's folderTree compare: ordered first (ascending), then title
$rows = [['id' => $a, 'title' => 'b'], ['id' => $b, 'title' => 'A', 'order' => 2000], ['id' => $c, 'title' => 'c', 'order' => 500], ['id' => $d, 'title' => 'a10'], ['id' => $x, 'title' => 'a9']];
usort($rows, [Marks::class, 'compare']);
eq('folder order: plugin order first, then natural title', ['c', 'A', 'a9', 'a10', 'b'], array_column($rows, 'title'));

// ---- Sanitizer ----
$links = function (string $rid): ?array {
	return match ($rid) {
		str_repeat('c', 32) => ['kind' => 'resource', 'mime' => 'image/png', 'title' => 'bild.png'],
		str_repeat('d', 32) => ['kind' => 'note'],
		str_repeat('e', 32) => ['kind' => 'resource', 'mime' => 'application/pdf', 'title' => 'doc.pdf'],
		default => null,
	};
};
$s = new Sanitizer(fn ($rid) => '/res/' . $rid, fn ($nid) => '/online/#note=' . $nid, $links);
$bad = [
	'<script>alert(1)</script>x' => 'script',
	'<img src=x onerror=alert(1)>' => 'onerror',
	'<a href="javascript:alert(1)">x</a>' => 'javascript:',
	'<a href="JaVaScRiPt&colon;alert(1)">x</a>' => 'avascript',
	'<a href=" &#106;avascript:alert(1)">x</a>' => 'avascript',
	'<svg><script>alert(1)</script></svg>' => 'svg',
	'<math><mi xlink:href="javascript:alert(1)">x</mi></math>' => 'javascript',
	'<iframe src="https://evil.example/"></iframe>' => 'iframe',
	'<object data="x.swf"></object>' => 'object',
	'<embed src="x">' => 'embed',
	'<form action="https://evil.example/"><button>b</button></form>' => 'form',
	'<style>body{background:url(https://evil.example/t.png)}</style>' => 'evil.example',
	'<div style="background:url(https://evil.example/t.png)">x</div>' => 'evil.example',
	'<img src="https://evil.example/track.png">' => 'src="https://evil',
	'<img srcset="https://evil.example/a.png 1x">' => 'srcset',
	'<link rel=stylesheet href="https://evil.example/x.css">' => 'link',
	'<meta http-equiv="refresh" content="0;url=https://evil.example/">' => 'refresh',
	'<base href="https://evil.example/">' => 'base',
	'<video src="https://evil.example/v.mp4"></video>' => 'evil',
	'<audio src="https://evil.example/a.mp3"></audio>' => 'evil',
	'<input type="image" src="https://evil.example/i.png">' => 'evil',
	'<table background="https://evil.example/bg.png"><tr><td>x</td></tr></table>' => 'evil',
	'<a href="data:text/html,<script>alert(1)</script>">x</a>' => 'data:',
	'<img src="data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=">' => 'svg',
	'<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>' => 'onerror',
	'<template><img src=x onerror=alert(1)></template>' => 'onerror',
	'<a href="https://ok.example/" target="_top" onclick="x()">x</a>' => 'onclick',
	'<!-- <img src=x onerror=alert(1)> -->' => 'onerror',
	'<p id="x" name="y" class="z">a</p>' => 'id=',
	'<details open ontoggle=alert(1)><summary>s</summary></details>' => 'ontoggle',
	'<img src=":/../../etc/passwd">' => 'passwd',
];
foreach ($bad as $html => $needle) {
	$out = $s->clean($html);
	check('sanitize removes ' . $needle . ' in ' . substr($html, 0, 40), stripos($out, $needle) === false, $out);
}
$out = $s->clean('<p onclick="x">Hallo <b>Welt</b></p>');
eq('sanitize keeps text and allowed tags', '<p>Hallo <b>Welt</b></p>', $out);
$out = $s->clean('<a href="https://ok.example/p?a=1&amp;b=2">x</a>');
check('external link opens in new tab, no referrer', str_contains($out, 'target="_blank"') && str_contains($out, 'rel="noopener noreferrer nofollow"') && str_contains($out, 'href="https://ok.example/p?a=1&amp;b=2"'), $out);
$out = $s->clean('<img src=":/' . str_repeat('c', 32) . '" alt="A" width="100">');
eq('resource image goes to the own endpoint', '<img src="/res/' . str_repeat('c', 32) . '" alt="A" width="100">', $out);
$out = $s->clean('<a href=":/' . str_repeat('d', 32) . '">n</a>');
check('note link to the online view (top)', str_contains($out, 'href="/online/#note=' . str_repeat('d', 32) . '"') && str_contains($out, 'target="_top"'), $out);
$out = $s->clean('<a href=":/' . str_repeat('e', 32) . '">pdf</a>');
check('resource link downloads via endpoint', str_contains($out, 'href="/res/' . str_repeat('e', 32) . '"'), $out);
$out = $s->clean('<img src="https://evil.example/t.png" alt="Logo">');
check('external image becomes a link, no load', !str_contains($out, '<img') && str_contains($out, 'https://evil.example/t.png'), $out);
$out = $s->clean('<img src="data:image/png;base64,iVBORw0KGgo=">');
check('data png image kept', str_contains($out, 'src="data:image/png;base64,iVBORw0KGgo="'), $out);
$out = $s->clean('<ul><li><input type="checkbox" checked onclick="x"> a</li></ul>');
check('checkbox kept disabled', str_contains($out, 'type="checkbox"') && str_contains($out, 'disabled') && str_contains($out, 'checked') && !str_contains($out, 'onclick'), $out);
$out = $s->clean('<table><tr><td colspan="2" rowspan="x">c</td></tr></table>');
check('table colspan kept, bad rowspan dropped', str_contains($out, 'colspan="2"') && !str_contains($out, 'rowspan'), $out);
$out = $s->clean('<custom-el><p>inner</p></custom-el>');
eq('unknown element unwrapped', '<p>inner</p>', $out);
$out = $s->clean('a &lt;script&gt; b');
eq('escaped text stays escaped', 'a &lt;script&gt; b', $out);
$out = $s->clean('<p>ü € 日本</p>');
eq('utf-8 kept', '<p>ü € 日本</p>', $out);


// ---- XSS corpus (tests/online/xss-corpus.txt): invariants of the output, for HTML notes and Markdown notes ----
// Output = what the browser gets inside <article>. Allowed: the element and attribute allowlist of the Sanitizer; links
// only http(s), mailto, #anchor, the online view's note link and the attachment endpoint, every new-tab link with
// noopener + noreferrer; images only from the attachment endpoint or inline raster data: URLs; no style, no event
// handler, no SVG/MathML, nothing that loads from outside; cleaning the output again changes nothing (fixed point,
// so no mutation XSS through a second parse).
$ALLOWED_ATTR = ['href', 'target', 'rel', 'src', 'alt', 'width', 'height', 'title', 'lang', 'dir', 'type', 'checked',
	'disabled', 'colspan', 'rowspan', 'start', 'open', 'class'];
$HREF = '#^(https?://[^\s"<>]+|mailto:[^\s"<>]+|\#[A-Za-z0-9_-]+|/online/\#note=[0-9a-f]{32}|/res/[0-9a-f]{32})\z#';
$SRC = '#^(/res/[0-9a-f]{32}|data:image/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/=]+)\z#';
function invariants(string $out, array $allowedAttr, string $href, string $src): array {
	$bad = [];
	if (preg_match('#<\s*/?\s*(script|style|svg|math|iframe|frame|object|embed|applet|link|meta|base|form|button|textarea|select|video|audio|source|track|picture|template|noscript|title|xmp|plaintext|listing|dialog|marquee|image|isindex)\b#i', $out, $m)) {
		$bad[] = 'element ' . $m[1];
	}
	// Every tag of the output (the Sanitizer writes them in one fixed form: <name attr="value" flag>).
	preg_match_all('#<([a-z0-9]+)((?:\s+[a-z-]+(?:="[^"]*")?)*)\s*/?>#', $out, $tags, PREG_SET_ORDER);
	$open = substr_count($out, '<') - substr_count($out, '</');
	if (count($tags) !== $open) {
		$bad[] = 'unparsed tag (' . count($tags) . ' of ' . $open . ')';
	}
	foreach ($tags as $t) {
		preg_match_all('#\s+([a-z-]+)(?:="([^"]*)")?#', $t[2], $attrs, PREG_SET_ORDER);
		$a = [];
		foreach ($attrs as $x) {
			$a[$x[1]] = html_entity_decode($x[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}
		foreach ($a as $k => $v) {
			if (!in_array($k, $allowedAttr, true)) {
				$bad[] = "attribute $k on {$t[1]}";
			}
			if (preg_match('#(java|vb)script:|data:text|data:image/svg|expression\(|\burl\(#i', preg_replace('/[\x00-\x20]/', '', $v))) {
				$bad[] = "active value in $k: $v";
			}
		}
		if (isset($a['href']) && !preg_match($href, $a['href'])) {
			$bad[] = 'href ' . $a['href'];
		}
		if (isset($a['src']) && ($t[1] !== 'img' || !preg_match($src, $a['src']))) {
			$bad[] = 'src ' . $a['src'];
		}
		if (($a['target'] ?? '') === '_blank' && !preg_match('#\bnoopener\b.*\bnoreferrer\b#', $a['rel'] ?? '')) {
			$bad[] = 'new tab without noopener noreferrer';
		}
		if (isset($a['target']) && !in_array($a['target'], ['_blank', '_top'], true)) {
			$bad[] = 'target ' . $a['target'];
		}
		if (isset($a['class']) && $a['class'] !== 'n4a-external') {
			$bad[] = 'class ' . $a['class'];
		}
		if ($t[1] === 'input' && (($a['type'] ?? '') !== 'checkbox' || !array_key_exists('disabled', $a))) {
			$bad[] = 'input not a disabled checkbox';
		}
	}
	return $bad;
}
// What a browser builds from the output, written back in the Sanitizer's form (all elements and attributes kept):
// equal to the output = the browser sees exactly the tree the Sanitizer wrote (no mutation through re-parsing).
function reparse(string $html): string {
	if (class_exists(\Dom\HTMLDocument::class)) {
		$doc = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html, LIBXML_NOERROR, 'UTF-8');
		$body = $doc->body;
	} else {
		$doc = new \DOMDocument();
		$prev = libxml_use_internal_errors(true);
		$doc->loadHTML('<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		$body = $doc->getElementsByTagName('body')->item(0);
	}
	$walk = function ($node) use (&$walk): string {
		$o = '';
		foreach ($node->childNodes as $c) {
			if ($c->nodeType === XML_TEXT_NODE) {
				$o .= Sanitizer::e((string)$c->textContent);
			} elseif ($c->nodeType === XML_ELEMENT_NODE) {
				$name = strtolower((string)$c->localName);
				$o .= '<' . $name;
				foreach ($c->attributes as $a) {
					$an = strtolower((string)$a->name);
					$av = (string)$a->value;
					$o .= ' ' . $an . ($av === '' || $av === $an ? '' : '="' . Sanitizer::e($av) . '"'); // libxml: disabled="disabled"
				}
				$o .= '>';
				if (!in_array($name, ['br', 'hr', 'img', 'col', 'input', 'wbr'], true)) {
					$o .= $walk($c) . '</' . $name . '>';
				}
			} else {
				$o .= '<!--other-->';
			}
		}
		return $o;
	};
	return $body === null ? '' : $walk($body);
}
$corpus = array_values(array_filter(array_map('rtrim', file(__DIR__ . '/xss-corpus.txt')), fn ($l) => $l !== '' && $l[0] !== '#'));
check('xss corpus has over 100 inputs', count($corpus) > 100, (string)count($corpus));
$renderer = new Renderer($s);
$cbad = 0;
foreach ($corpus as $k => $line) {
	$in = str_replace('\n', "\n", $line);
	foreach (['html' => $s->clean($in), 'md' => $renderer->body($in, 1)] as $kind => $out) {
		$bad = invariants($out, $ALLOWED_ATTR, $HREF, $SRC);
		$again = reparse($out);
		if ($again !== $out) {
			$bad[] = 'the browser parses something else: ' . $again;
		}
		if ($bad) {
			$cbad++;
		}
		check("xss corpus #$k ($kind) " . substr($line, 0, 50), !$bad, implode('; ', $bad) . ' | ' . substr($out, 0, 300));
	}
}
// The invariant checker itself must catch what it is there for (calibration).
foreach (['<script>x</script>', '<a href="javascript:x">a</a>', '<img src="https://evil.example/x.png">', '<p style="x">a</p>',
	'<a href="https://a.example/" target="_blank">a</a>', '<img src="data:image/svg+xml;base64,PHN2Zz4=">', '<p onclick="x">a</p>',
	'<a href="https://a.example/" target="_self" rel="noopener noreferrer">a</a>', '<input type="text">'] as $evil) {
	check('invariant checker catches ' . $evil, invariants($evil, $ALLOWED_ATTR, $HREF, $SRC) !== []);
}
check('invariant checker passes a clean output', invariants('<p>a <a href="https://a.example/" target="_blank" rel="noopener noreferrer nofollow">b</a> <img src="/res/' . str_repeat('c', 32) . '" alt="x"></p>', $ALLOWED_ATTR, $HREF, $SRC) === []);
// Specific expectations of the corpus.
$out = $s->clean('<a href="https://ok.example/" target="_self">x</a>');
eq('own target replaced by a new tab without opener', '<a href="https://ok.example/" target="_blank" rel="noopener noreferrer nofollow">x</a>', $out);
$out = $s->clean('<a href="//evil.example/">p</a>');
eq('protocol-relative link loses its target', 'p', $out);
$out = $s->clean('<img src="data:image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' onload=\'alert(1)\'/>">');
check('SVG data image dropped', !str_contains($out, '<img') && !str_contains($out, 'svg+xml'), $out);
$out = $s->clean('<a href="joplin://x-callback-url/openNote?id=00000000000000000000000000000000">j</a>');
eq('joplin: links in notes are not kept (only the page offers them)', 'j', $out);
$out = $s->clean('<a href="joplin://x-callback-url/openNote?id=' . str_repeat('d', 32) . '">j</a>');
eq('joplin: openNote of a known note goes to the note like :/id', '<a href="/online/#note=' . str_repeat('d', 32) . '" target="_top">j</a>', $out);
$out = $s->clean('<style>input[value^="a"]{background:url(https://evil.example/a)}</style><p>t</p>');
eq('CSS exfiltration rules dropped with their element', '<p>t</p>', $out);
$s2 = new Sanitizer(fn ($rid) => '/res/' . $rid, fn ($nid) => '/online/#note=' . $nid, $links, '[Bild: %s]');
$out = $s2->clean('<img src="https://evil.example/t.png" alt="Logo">');
check('external image label translatable', str_contains($out, '>[Bild: Logo]</a>'), $out);

// ---- Sync folder setting (OnlineSettings::normalize): only a clean path below the user's files ----
foreach (['Joplin' => 'Joplin', '/Joplin/' => 'Joplin', 'Documents/Joplin' => 'Documents/Joplin', ' Joplin ' => 'Joplin',
	'Notizen (alt)/Joplin' => 'Notizen (alt)/Joplin', 'Über/Ä' => 'Über/Ä'] as $in => $want) {
	eq("folder setting accepts '$in'", $want, OnlineSettings::normalize($in));
}
foreach (['', '/', '//', '..', '../x', 'x/..', 'a/../b', './a', 'a/./b', 'a//b', 'a\\b', "a\0b", "a\nb", 'a/ b', str_repeat('x', 251),
	"\xff\xfe"] as $in) {
	eq('folder setting refuses ' . json_encode($in, JSON_INVALID_UTF8_SUBSTITUTE), null, OnlineSettings::normalize($in));
}

// ---- 0.6 P1: navigation settings (OnlineSettings::normalizeNav): folder sort, section sizes, closed sections ----
eq('nav: defaults', ['sort' => 'custom', 'sizes' => [], 'closed' => []], OnlineSettings::normalizeNav([]));
eq('nav: sort and sizes clamped', ['sort' => 'za', 'sizes' => ['links' => 48, 'tags' => 2000], 'closed' => ['hidden']],
	OnlineSettings::normalizeNav(['sort' => 'za', 'sizes' => ['links' => 3, 'tags' => 99999], 'closed' => ['hidden', 'hidden']]));
foreach ([['sort' => 'x'], ['sizes' => ['nb' => 100]], ['sizes' => ['links' => '9']], ['closed' => ['zz']], ['closed' => 'tags'], ['foo' => 1], [1, 2]] as $bad) {
	eq('nav refused: ' . json_encode($bad), null, OnlineSettings::normalizeNav($bad));
}
eq('nav merge keeps stored', ['sort' => 'az', 'sizes' => ['tags' => 200], 'closed' => ['links']], OnlineSettings::normalizeNav(['sizes' => ['tags' => 200]], ['sort' => 'az', 'sizes' => ['tags' => 90], 'closed' => ['links']]));

// ---- Layout of the online view (OnlineSettings::normalizeLayout): only known keys, numbers clamped, booleans ----
eq('layout: partial input filled with defaults', ['w1' => 300, 'w2' => 340, 'c1' => true, 'c2' => false], OnlineSettings::normalizeLayout(['w1' => 300, 'c1' => true]));
eq('layout: widths clamped', ['w1' => 150, 'w2' => 900, 'c1' => false, 'c2' => false], OnlineSettings::normalizeLayout(['w1' => 3, 'w2' => 99999]));
eq('layout: float rounded', 261, OnlineSettings::normalizeLayout(['w1' => 260.6])['w1'] ?? null);
foreach ([null, 'x', [], [1, 2], ['w1' => '300'], ['w1' => NAN], ['w1' => INF], ['c1' => 1], ['c1' => 'true'], ['w3' => 1], ['w1' => 300, 'evil' => '<x>']] as $bad) {
	eq('layout refused: ' . json_encode($bad), null, OnlineSettings::normalizeLayout($bad));
}

// ---- Search: words in title, text or tag names; "#tag" = tag name prefix; all terms must match ----
eq('search parse: words and tags, lower case', ['words' => ['angebot', 'kunde'], 'tags' => ['wich'], 'links' => []], Search::parse('  Angebot #Wich   KUNDE '));
eq('search parse: lone # is no tag', ['words' => [], 'tags' => [], 'links' => []], Search::parse('# '));
// B2 (0.5): link:<word>, link:"several words" (notes that link to a note with that in its title), link:<note id>
eq('search parse: link: terms, quoted with spaces, lower case', ['words' => ['angebot'], 'tags' => [], 'links' => ['kickoff nordlicht', 'plan']],
	Search::parse('link:"Kickoff Nordlicht" Angebot LINK:Plan'));
eq('search parse: link: with an id', ['words' => [], 'tags' => [], 'links' => [str_repeat('a', 32)]], Search::parse('link:' . str_repeat('A', 32)));
eq('search parse: lone link: is a word', ['words' => ['link:'], 'tags' => [], 'links' => []], Search::parse('link:'));
eq('search parse: unclosed quote takes the rest', ['words' => [], 'tags' => [], 'links' => ['offen ende']], Search::parse('link:"offen  ende'));
check('search parse: link: counts towards the 10 terms', count(Search::parse(str_repeat('link:a ', 30))['links']) === 10);
check('search: only link: terms is a search (matches all, the caller filters)', Search::matches('x', '', [], Search::parse('link:x')));
// Links (B2): backlinks, notes without links, targets of link: — only visible notes as sources and targets
[$na, $nb, $nc, $nd, $ne, $res, $tr] = array_map(fn ($c) => str_repeat($c, 32), ['1', '2', '3', '4', '6', '7', '8']);
$items = [
	$na => ['t' => SyncItem::NOTE, 'n' => 'Kickoff Nordlicht', 'f' => 0, 'l' => []],
	$nb => ['t' => SyncItem::NOTE, 'n' => 'Besprechung', 'f' => 0, 'l' => [$na, $res]],
	$nc => ['t' => SyncItem::NOTE, 'n' => 'Wochenplan', 'f' => 0, 'l' => [$na, $nc, $tr]],
	$nd => ['t' => SyncItem::NOTE, 'n' => 'Geheim', 'f' => 0, 'l' => [$na]],
	$ne => ['t' => SyncItem::NOTE, 'n' => 'Allein', 'f' => 0, 'l' => [$ne, $res]],
	$res => ['t' => SyncItem::RESOURCE, 'n' => 'bild.png', 'f' => 0],
	$tr => ['t' => SyncItem::NOTE, 'n' => 'Im Papierkorb', 'f' => 1, 'l' => [$ne]],
];
$all = fn (string $id) => !($items[$id]['f'] & 1);
$noD = fn (string $id) => $id !== $nd && !($items[$id]['f'] & 1);
eq('links: backlinks of a note', [$nb, $nc, $nd], Links::backlinks($items, $na, $all));
eq('links: backlinks only from visible notes (the hidden or unshared one is left out)', [$nb, $nc], Links::backlinks($items, $na, $noD));
eq('links: a note does not link back to itself; attachments are no links', [], Links::backlinks($items, $ne, $all));
eq('links: backlinks of an attachment or a note in the trash: none', [[], []], [Links::backlinks($items, $res, $all), Links::backlinks($items, $tr, $all)]);
eq('links: backlinks of a note that may not be seen: none', [], Links::backlinks($items, $nd, $noD));
$l = Links::linked($items, $all);
ksort($l);
eq('links: linked notes (source or target); self links, attachments, the trash do not count', [$na => true, $nb => true, $nc => true, $nd => true], $l);
$l = Links::linked($items, fn (string $id) => !in_array($id, [$nb, $nc, $nd], true) && !($items[$id]['f'] & 1));
eq('links: a link from an invisible note does not make its target linked', [], $l);
eq('links: link: target by title part', [$na => true], Links::targets($items, 'nordlicht', $all));
eq('links: link: target by id', [$na => true], Links::targets($items, $na, $all));
eq('links: link: target never a note that may not be seen, nor the trash', [[], []], [Links::targets($items, 'geheim', $noD), Links::targets($items, 'papierkorb', $all)]);
$any = fn (string $id) => true;
eq('links: the trash never counts, whatever $visible says (as target)', [], Links::backlinks($items, $tr, $any));
check('links: the trash never counts, whatever $visible says (as source)', !in_array($tr, Links::backlinks($items, $ne, $any), true) && !isset(Links::linked($items, $any)[$tr]));
check('links: linksTo', Links::linksTo($items[$nb], [$na => true]) && !Links::linksTo($items[$na], [$nb => true]));
eq('search parse: at most 10 terms', 10, count(Search::parse(str_repeat('a ', 30) . '#b')['words']) + count(Search::parse(str_repeat('a ', 30) . '#b')['tags']));
$q = Search::parse('angebot #wich');
check('search: word in text + tag prefix', Search::matches('Titel', 'ein angebot schicken', ['wichtig', 'x'], $q));
check('search: tag prefix missing', !Search::matches('Titel', 'ein angebot', ['unwichtig'], $q));
check('search: word missing', !Search::matches('Titel', 'nichts', ['wichtig'], $q));
check('search: word in title, case-insensitive', Search::matches('Angebot an Kunde', '', ['wichtig'], $q));
check('search: word in a tag name', Search::matches('x', '', ['angebote', 'wichtig'], Search::parse('angebot')));
check('search: umlauts lower-cased', Search::matches('ÜBERSICHT', '', [], Search::parse('übersicht')));
check('search: empty query matches nothing', !Search::matches('x', 'x', ['x'], Search::parse('')));
check('search: word found in the text by the caller (Index::textHits)', Search::matches('Titel', '', ['wichtig'], $q, ['angebot' => true]));
check('search: other word found in the text does not count', !Search::matches('Titel', '', ['wichtig'], $q, ['kunde' => true]));
eq('search: tags shown as chips (prefix and word)', ['t1', 't3'], Search::matchingTags(['t1' => 'Wichtig', 't2' => 'privat', 't3' => 'angebote'], $q));

check('tag filter: all of', Search::tagFilter(['a', 'b', 'c'], ['a', 'b'], [], 'all'));
check('tag filter: all of, one missing', !Search::tagFilter(['a'], ['a', 'b'], [], 'all'));
check('tag filter: any of', Search::tagFilter(['b'], ['a', 'b'], [], 'any'));
check('tag filter: any of, none', !Search::tagFilter(['c'], ['a', 'b'], [], 'any'));
check('tag filter: excluded tag', !Search::tagFilter(['a', 'x'], ['a'], ['x'], 'all'));
check('tag filter: only exclusions', Search::tagFilter(['a'], [], ['x'], 'any') && !Search::tagFilter(['x'], [], ['x'], 'any'));
check('tag filter: empty filter passes', Search::tagFilter([], [], [], 'all'));
eq('tag ids list: only ids, unique, at most 20', [str_repeat('a', 32), str_repeat('b', 32)], Search::ids(str_repeat('a', 32) . ',x,<b>,' . str_repeat('b', 32) . ',' . str_repeat('a', 32)));
eq('tag ids list: invalid entry refuses', null, Search::ids(str_repeat('a', 32) . ',' . str_repeat('g', 32), true));

// ---- Hidden notebooks (user setting): ids only, unique; a hidden notebook hides its sub-notebooks ----
[$h1, $h2, $h3, $h4, $h5] = [str_repeat('1', 32), str_repeat('2', 32), str_repeat('3', 32), str_repeat('4', 32), str_repeat('5', 32)];
eq('hidden ids: valid, unique', [$h1, $h2], OnlineSettings::normalizeHidden([$h1, $h2, $h1]));
eq('hidden ids: refused if not a list of ids', null, OnlineSettings::normalizeHidden([$h1, '<b>']));
eq('hidden ids: refused if not a list', null, OnlineSettings::normalizeHidden('x'));
eq('hidden ids: empty list ok', [], OnlineSettings::normalizeHidden([]));
eq('hidden ids: at most 1000', null, OnlineSettings::normalizeHidden(array_map(fn ($i) => sprintf('%032x', $i), range(1, 1001))));
// B38 (0.6): hide/unhide as changes of the stored list (a page loaded earlier cannot undo another device's change)
eq('hidden change: adds, keeps the stored ones and their order', [$h1, $h2, $h3], OnlineSettings::changeHiddenList([$h1, $h2], [$h3, $h1], []));
eq('hidden change: removes only the given ids', [$h1, $h3], OnlineSettings::changeHiddenList([$h1, $h2, $h3], [], [$h2, $h4]));
eq('hidden change: add and remove together', [$h2, $h4], OnlineSettings::changeHiddenList([$h1, $h2], [$h4], [$h1]));
eq('hidden change: everything removed gives an empty list', [], OnlineSettings::changeHiddenList([$h1], [], [$h1]));
eq('hidden change: more than 1000 refused', null, OnlineSettings::changeHiddenList(array_map(fn ($i) => sprintf('%032x', $i), range(1, 1000)), [$h1], []));
eq('hidden change: 1000 after removing one is fine', 1000, count(OnlineSettings::changeHiddenList(array_map(fn ($i) => sprintf('%032x', $i), range(1, 1000)), [$h1], [sprintf('%032x', 1)]) ?? []));
// parents: h2 in h1, h3 in h2, h4 top, h5 in an unknown folder; loop h4<->? none
$parentsOf = [$h1 => '', $h2 => $h1, $h3 => $h2, $h4 => '', $h5 => str_repeat('9', 32)];
$hs = Marks::hiddenFolders($parentsOf, [$h2, str_repeat('e', 32)]);
ksort($hs);
eq('hidden: notebook and its sub-notebooks, unknown id ignored', [$h2 => true, $h3 => true], $hs);
// Second review: hiding works on the parents the tree shows (loop members at the top level, folderParents).
eq('hidden: in a parent loop only the hidden member (the tree shows both at the top)', [$h1 => true], Marks::hiddenFolders([$h1 => $h2, $h2 => $h1], [$h1]));
eq('hidden: notebook that is its own parent, with its sub-notebook', [$h1 => true, $h2 => true],
	(function () use ($h1, $h2) { $r = Marks::hiddenFolders([$h1 => $h1, $h2 => $h1], [$h1]); ksort($r); return $r; })());
eq('hidden: notebook under a loop member hidden with it, the other member not', [$h2 => true, $h3 => true],
	(function () use ($h1, $h2, $h3) { $r = Marks::hiddenFolders([$h3 => $h2, $h2 => $h1, $h1 => $h2], [$h2]); ksort($r); return $r; })());
$chain = [];
for ($i = 1; $i <= 20000; $i++) {
	$chain[sprintf('%032x', $i)] = $i === 1 ? '' : sprintf('%032x', $i - 1);
}
$t0 = hrtime(true);
$hs = Marks::hiddenFolders($chain, [sprintf('%032x', 1)]);
check('hidden: chain of 20 000 notebooks all hidden, linear (under 1 s)', count($hs) === 20000 && hrtime(true) - $t0 < 1e9,
	count($hs) . ' in ' . round((hrtime(true) - $t0) / 1e6) . ' ms');

// ---- HtmlNormalizer (fourth review): the HTML parser only gets canonical HTML written by the normalizer ----
$nK = (new ReflectionClassConstant(Sanitizer::class, 'KEEP'))->getValue();
$nD = (new ReflectionClassConstant(Sanitizer::class, 'DROP'))->getValue();
$norm = fn (string $h) => HtmlNormalizer::normalize($h, $nK, $nD);
foreach ([
	'ordinary markup unchanged' => ['<p>Hallo <b>fett</b> <a href="https://x.example/?a=1&amp;b=2" title="a &gt; b">l</a></p>', '<p>Hallo <b>fett</b> <a href="https://x.example/?a=1&amp;b=2" title="a &gt; b">l</a></p>'],
	'end tag in a comment does not close' => ['<b>x<!--</b>-->y', '<b>xy</b>'],
	'comments, doctype, PI, CDATA dropped' => ['<!doctype html>a<!-- c -->b<?x y?>c<![CDATA[d]]>e<!-->f<!--->g', 'abcefg'],
	'quote in an unquoted value stays in the value' => ['<br a=x"><div>y</div><br a=x">', '<br><div>y</div><br>'],
	'stray end tags dropped' => ['x</p></br></div></b>', 'x'],
	'a block closes the paragraph' => ['<p>a<div>b</div>', '<p>a</p><div>b</div>'],
	'formatting closed by the end of its block, not rebuilt' => ['<div><b>x</div>y', '<div><b>x</b></div>y'],
	'a paragraph closes open formatting' => ['<p><b>x<p>y', '<p><b>x</b></p><p>y</p>'],
	'list items' => ['<ul><li>a<li>b</ul>', '<ul><li>a</li><li>b</li></ul>'],
	'nested list keeps its item' => ['<ul><li>a<ul><li>b</ul></ul>', '<ul><li>a<ul><li>b</li></ul></li></ul>'],
	'definition list' => ['<dl><dt>a<dd>b<dt>c</dl>', '<dl><dt>a</dt><dd>b</dd><dt>c</dt></dl>'],
	'no link in a link' => ['<a href="#x">a<a href="#y">b</a>', '<a href="#x">a</a><a href="#y">b</a>'],
	'heading in a heading' => ['<h1>a<h2>b', '<h1>a</h1><h2>b</h2>'],
	'table parts added, content outside cells dropped' => ['<table><td>x</td>junk<b>y</b></table>', '<table><tbody><tr><td>x</td></tr></tbody></table>'],
	'table rows and cells closed' => ['<table><tr><th>a<td>b<tr><td>c</table>', '<table><tbody><tr><th>a</th><td>b</td></tr><tr><td>c</td></tr></tbody></table>'],
	'end tag does not leave a cell' => ['<div><table><tr><td>x</div>y</td></tr></table>z</div>', '<div><table><tbody><tr><td>xy</td></tr></tbody></table>z</div>'],
	'table in a paragraph closes it' => ['<p>a<table><tr><td>b</table>', '<p>a</p><table><tbody><tr><td>b</td></tr></tbody></table>'],
	'table parts outside a table ignored' => ['<td>a</td><tr>b', 'ab'],
	'raw text dropped' => ['a<script>alert("</p>")</script>b<style>p{}</style>c<textarea><b></textarea>d', 'abcd'],
	'raw text end needs the full name' => ['<SCRIPT>x</scripty>y</Script >z', 'z'],
	'plaintext drops the rest' => ['a<plaintext><b>x', 'a'],
	'dropped elements with their content' => ['<svg><a href="#x">x</a></svg>y<template><b>t</b></template>z', 'yz'],
	'head and its raw text' => ['<html><head><title>T</title><style>s</style></head><body><p>x</p>', '<p>x</p>'],
	'unknown elements unwrapped' => ['<font color=red><nobr>a</nobr></font>', 'a'],
	'only the attributes the sanitizer reads, first wins' => ['<a href=x onclick=y title="t" href=z>', '<a href="x" title="t"></a>'],
	'text decoded once and escaped' => ['a &amp; b &lt; c < d', 'a &amp; b &lt; c &lt; d'],
	'input ends inside a tag' => ['a<b title="x', 'a'],
	'depth 100' => [str_repeat('<div>', 100), str_repeat('<div>', 100) . str_repeat('</div>', 100)],
	'depth over 100: deeper start tags not written, their text kept' => [str_repeat('<div>', 101) . 'x', str_repeat('<div>', 100) . 'x' . str_repeat('</div>', 100)],
	'elements over the limit' => [str_repeat('<br>', HtmlNormalizer::MAX_ELEMENTS + 1), null],
] as $label => [$in, $want]) {
	eq('normalizer: ' . $label, $want, $norm($in));
}
// Differential fuzz: random HTML of tags the parser treats specially, comments, raw text, quotes, stray end tags.
// The normalizer's output, parsed with the HTML5 parser (\Dom\HTMLDocument, PHP 8.4+), has exactly the elements the
// normalizer wrote (no element added by the parser: no rebuilt formatting, no foster parenting, no implied end
// tags it did not write) and no deeper nesting; after the Sanitizer: no event attribute, no javascript: URL.
$pool = ['<b>', '</b>', '<i x=1>', '</i>', '<a href="javascript:alert(1)">', '<a href=#a>', '</a>', '<p>', '</p>', '<div>',
	'</div>', '<table>', '</table>', '<tr>', '</tr>', '<td>', '</td>', '<th>', '<tbody>', '</tbody>', '<thead>', '<caption>',
	'</caption>', '<colgroup>', '<col>', '</colgroup>', '<ul>', '</ul>', '<ol>', '<li>', '</li>', '<dl>', '<dt>', '<dd>',
	'<h1>', '</h1>', '<h2>', '<pre>', '<br>', '</br>', '<hr>', '<img src=x onerror=alert(1)>', '<img src="javascript:x">',
	'<!--', '-->', '<!--</b>-->', '<script>', '</script>', '<style>', '<textarea>', '<title>', '<svg>', '</svg>', '<math>',
	'<template>', '</template>', '<select>', '<option>', '<form>', '</form>', '<button>', '<plaintext>', '<xmp>', '<noscript>',
	'<iframe>', '<span onclick="x" title=\'t\'>', '</span>', '"', "'", '=', '<', '>', 'x', 'y z', '&amp;', '&lt;',
	'<details>', '<summary>', '<blockquote>', '</blockquote>', '<code>', '<em>', '<strong>', '<u>', '<s>', '<small>', '<big>',
	'<font>', '<nobr>', '</nobr>', '<center>', '<section>', '</p >', '<p/>', '<b/>', '<input type=checkbox checked>', '<a>',
	'<html>', '<body>', '<head>', '</head>', '<frameset>', '<image src=x>', '<listing>', "\n", ' ', '</ x>', '</>', '<?x>',
	'<!doctype html>', '<![CDATA[x]]>', '<br a=x">', '<b x=1>', '<a title="t" onmouseover=alert(1) href=#b>', '<object>',
	'<li value=1>', '<td colspan=2>', '</td></tr>', '<h3>', '</h3>', '<figure>', '<figcaption>', '<mark>', '<q>', '<cite>'];
$S = new Sanitizer(fn ($id) => '/r/' . $id, fn ($id) => '/n/' . $id, fn ($id) => null);
$hasDom = class_exists(\Dom\HTMLDocument::class);
mt_srand(20261217);
$bad = ['count' => [], 'xss' => [], 'limit' => []];
$worst = ['ms' => 0, 'mb' => 0];
for ($f = 0; $f < 4000; $f++) {
	$h = '';
	for ($tk = mt_rand(1, 80); $tk > 0; $tk--) {
		$h .= $pool[mt_rand(0, count($pool) - 1)];
	}
	if ($f % 50 === 0) {
		$h = str_repeat($h, 200); // longer inputs
	}
	$out = $norm($h);
	if ($out === null) {
		continue;
	}
	if ($hasDom) {
		$doc = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $out, LIBXML_NOERROR, 'UTF-8');
		$els = $doc->getElementsByTagName('*')->length - 4; // html, head, meta, body
		$wrote = preg_match_all('/<[a-z]/', $out);
		$depth = 0;
		for ($node = $doc->body, $stack = [[$doc->body, 0]]; $stack;) {
			[$node, $d] = array_pop($stack);
			$depth = max($depth, $d);
			foreach ($node->children as $c) {
				$stack[] = [$c, $d + 1];
			}
		}
		if ($els !== $wrote && count($bad['count']) < 3) {
			$bad['count'][] = "$els != $wrote: " . substr($h, 0, 300) . ' => ' . substr($out, 0, 300);
		}
		if ($depth > HtmlNormalizer::MAX_DEPTH && count($bad['limit']) < 3) {
			$bad['limit'][] = "depth $depth: " . substr($h, 0, 200);
		}
	}
	try {
		$clean = $S->clean($h);
	} catch (\OverflowException $e) {
		continue;
	}
	preg_match_all('/<[a-z][^>]*>/i', $clean, $tags);
	foreach ($tags[0] as $tg) {
		if (preg_match('/\son[a-z]+\s*=|javascript:/i', $tg) && count($bad['xss']) < 3) {
			$bad['xss'][] = $tg . ' in ' . substr($h, 0, 200);
		}
	}
}
eq('normalizer fuzz: the parser builds exactly the elements written' . ($hasDom ? '' : ' (skipped: no \Dom\HTMLDocument)'), [], $bad['count']);
eq('normalizer fuzz: depth within the limit', [], $bad['limit']);
eq('normalizer fuzz: no event attribute or javascript: URL after the sanitizer', [], $bad['xss']);

// ---- Renderer ----
$r = new Renderer($s);
$html = $r->body("# Titel\n\n- [ ] offen\n- [x] erledigt\n\n![bild](:/" . str_repeat('c', 32) . ")\n\n<script>alert(1)</script>\n\n| a | b |\n|---|---|\n| 1 | 2 |", 1);
check('md heading', str_contains($html, '<h1>Titel</h1>'), $html);
check('md task list', substr_count($html, 'type="checkbox"') === 2, $html);
check('md image to endpoint', str_contains($html, 'src="/res/' . str_repeat('c', 32) . '"'), $html);
check('md script removed', !str_contains($html, 'script') || str_contains($html, '&lt;script'), $html);
check('md table', str_contains($html, '<table>') && str_contains($html, '<td>2</td>'), $html);
$html = $r->body('<p>HTML-Notiz <img src=x onerror=alert(1)></p>', 2);
check('html note sanitized', str_contains($html, 'HTML-Notiz') && !str_contains($html, 'onerror'), $html);
$html = $r->body("Zeile1\nZeile2", 1);
check('md newline is a line break (Joplin default)', str_contains($html, '<br'), $html);
// A6 (0.5): escaped angle brackets around a link (OneNote import: `\<[url](url)\>`) show as "<" and ">" like in
// Joplin (CommonMark: any ASCII punctuation can be escaped), never as a visible backslash; an escaped "<" never opens a tag.
$rid = str_repeat('5', 32);
$html = $r->body('- ![T image 5cc979b5efe96f18.jpeg](:/' . $rid . ') \> From \<[https://example.com/x](https://example.com/x)\>', 1);
check('A6 md \< before a link: "<" shown, no backslash', str_contains($html, 'From &lt;<a href="https://example.com/x"') && !str_contains($html, '\\'), $html);
check('A6 md \> after a link: ">" shown', (bool)preg_match('#</a>&gt;</li>#', $html), $html);
$html = $r->body('\<b>nicht fett\</b> \& \~ \= \" \' \@', 1);
check('A6 md escaped "<" never opens a tag', !str_contains($html, '<b>') && str_contains($html, '&lt;b&gt;nicht fett&lt;/b&gt;'), $html);
check('A6 md other escaped punctuation without backslash', !str_contains($html, '\\'), $html);
$html = $r->body("`\\<code>` und\n\n    \\<eingerückt>", 1);
check('A6 md backslash stays in code', substr_count($html, '\\&lt;') === 2, $html);
$html = $r->body('C:\\Users\\x und \\a', 1);
check('A6 md backslash before a letter stays (CommonMark)', str_contains($html, 'C:\\Users\\x und \\a'), $html);

// B1 (0.5.1, Dirk 26.12.): a backslash at the end of a line is a hard line break (CommonMark, markdown-it as in Joplin);
// the editor writes Shift+Enter that way. The view showed it as a visible "\" before the break.
$html = $r->body("\\*\\*\\*\\*\\*\\*\\*\\*\\*\\\nDas ist ein Test", 1);
check('B1 md backslash at line end: a break, no backslash', $html === "<p>*********<br>\nDas ist ein Test</p>", $html);
$html = $r->body("eins\\\nzwei\\\ndrei", 1);
check('B1 md two hard breaks, one <br> each', substr_count($html, '<br>') === 2 && !str_contains($html, '\\'), $html);
$html = $r->body("- Punkt\\\n  weiter", 1);
check('B1 md hard break in a list item', str_contains($html, 'Punkt<br>') && !str_contains($html, '\\'), $html);
$html = $r->body("ende\\", 1);
check('B1 md backslash at the end of the paragraph stays (CommonMark)', str_contains($html, 'ende\\'), $html);
$html = $r->body("a\\\\\nb", 1);
check('B1 md escaped backslash before the line end: one "\" shown', str_contains($html, 'a\\<br>') && substr_count($html, '\\') === 1, $html);
$html = $r->body("```\ncode\\\nmehr\n```\n\n`x\\`", 1);
check('B1 md backslash at line end stays in code', substr_count($html, '\\') === 2 && !str_contains($html, '<br>'), $html);

// ---- U+FFFC (object replacement character, shown as "OBJ" where an import lost line breaks) is a line break ----
$obj = "\u{FFFC}";
$html = $r->body("Zeile1{$obj}Zeile2", 1);
check('md U+FFFC: a line break between the lines, the character gone', str_contains($html, 'Zeile1<br') && str_contains($html, 'Zeile2') && !str_contains($html, $obj), $html);
$html = $r->body("<p>Zeile1{$obj}Zeile2</p>", 2);
check('html U+FFFC: a line break, the character gone', (bool)preg_match('#Zeile1<br\s*/?>Zeile2#', $html) && !str_contains($html, $obj), $html);
$html = $r->body('<p title="a' . $obj . 'b">x</p>', 2);
check('html U+FFFC in an attribute: no markup injected, the character gone', !str_contains($html, $obj) && !str_contains($html, '<br>b') && str_contains($html, '>x<'), $html);
// H2 (critic 0.4): ">" inside an attribute value (the HTML5 serializer does not escape it there) must not end the tag
$html = $r->body('<p title="a&gt;b' . $obj . 'c">x' . $obj . 'y</p>', 2);
check('html U+FFFC after ">" in an attribute: a space in the value, not a <br>', (bool)preg_match('#title="a(&gt;|>)b c"#', $html)
	&& !str_contains($html, $obj) && (bool)preg_match('#>x<br\s*/?>y<#', $html), $html);
$html = $r->body("<p title='q\"&gt;" . $obj . "'>z</p>", 2);
check('html U+FFFC after a quote and ">" in an attribute: value kept whole', !str_contains($html, $obj) && !preg_match('#title="[^"]*<br#', $html) && str_contains($html, '>z<'), $html);
// the Sanitizer escapes ">" in values; objBreaks itself must not rely on it (a raw ">" in a quoted value)
$ob = new \ReflectionMethod(Renderer::class, 'objBreaks');
$ob->setAccessible(true);
eq('objBreaks: raw ">" in a double-quoted value', '<p title="a>b c">x<br>y</p>', $ob->invoke(null, '<p title="a>b' . $obj . 'c">x' . $obj . 'y</p>'));
eq('objBreaks: raw ">" in a single-quoted value', "<p title='a>b c'>x</p>", $ob->invoke(null, "<p title='a>b{$obj}c'>x</p>"));
$html = $r->body(str_repeat('x', Renderer::MAX_MARKDOWN + 1) . $obj . 'Ende', 1);
check('plain text (too large) U+FFFC: a newline, the character gone', !str_contains($html, $obj), substr($html, -60));
eq('search text: U+FFFC separates words like whitespace', 'zeile1 zeile2', Index::text("Zeile1{$obj}Zeile2"));

// ---- Layout: a partial update keeps the stored values (savePrefs sends only what changed) ----
$stored = ['w1' => 300, 'w2' => 500, 'c1' => true, 'c2' => false];
eq('layout merge: missing keys keep the stored values', ['w1' => 300, 'w2' => 640, 'c1' => true, 'c2' => false], OnlineSettings::normalizeLayout(['w2' => 640], $stored));
eq('layout merge: collapsing keeps the widths', ['w1' => 300, 'w2' => 500, 'c1' => true, 'c2' => true], OnlineSettings::normalizeLayout(['c2' => true], $stored));
eq('layout merge: bad input still refused', null, OnlineSettings::normalizeLayout(['w2' => '640'], $stored));
eq('layout merge: broken stored layout falls back to the defaults', ['w1' => 260, 'w2' => 640, 'c1' => false, 'c2' => false], OnlineSettings::normalizeLayout(['w2' => 640], ['w1' => 'x', 'evil' => 1]));

// ---- Background job run time: within PHP's max_execution_time (0 = no limit) ----
$jobSeconds = fn (int $m) => method_exists(OnlineSettings::class, 'jobSeconds') ? OnlineSettings::jobSeconds($m) : 'missing';
eq('job seconds: no limit', 300, $jobSeconds(0));
eq('job seconds: 3600 (Nextcloud .user.ini)', 300, $jobSeconds(3600));
eq('job seconds: 30 (web cron)', 15, $jobSeconds(30));
eq('job seconds: tiny limit', 1, $jobSeconds(1));

// ---- Notebook parents: loops in broken data (self parent, A <-> B) go to the top level ----
$folderParents = fn (array $p) => method_exists(Marks::class, 'folderParents') ? Marks::folderParents($p) : ['missing'];
[$ra, $rb, $rc, $rs, $rt, $ru] = [str_repeat('a1', 16), str_repeat('b2', 16), str_repeat('c3', 16), str_repeat('d4', 16), str_repeat('e5', 16), str_repeat('f6', 16)];
$fp = $folderParents([$ra => $rb, $rb => $ra, $rc => $ra, $rs => $rs, $rt => '', $ru => str_repeat('9', 32)]);
ksort($fp);
$want = [$ra => '', $rb => '', $rc => $ra, $rs => '', $rt => '', $ru => ''];
ksort($want);
eq('folder parents: loop members and self parent at the top, child of a loop member kept, unknown parent at the top', $want, $fp);
$chain = [];
for ($i = 0; $i < 3000; $i++) {
	$chain[sprintf('%032x', $i + 1)] = $i === 0 ? '' : sprintf('%032x', $i);
}
$t = hrtime(true);
$fp = $folderParents($chain);
check('folder parents: long chain kept, quick', $fp === $chain && (hrtime(true) - $t) / 1e9 < 2, sprintf('%.2f s', (hrtime(true) - $t) / 1e9));
$ring = [];
for ($i = 0; $i < 3000; $i++) {
	$ring[sprintf('%032x', $i + 1)] = sprintf('%032x', ($i + 1) % 3000 + 1);
}
$t = hrtime(true);
$fp = $folderParents($ring);
check('folder parents: long ring all at the top, quick', array_unique(array_values($fp)) === [''] && (hrtime(true) - $t) / 1e9 < 2, sprintf('%.2f s', (hrtime(true) - $t) / 1e9));

// ---- Renderer robustness: every case in a process of its own with the server's memory_limit (512M) ----
// Measured before the limits (PHP 8.5, Parsedown 1.7.4): 50 KB of '>' and 32 KB of '- - - …' end with a fatal error
// (memory), 6.7 MB task list 83 s / 312 MB, 1 MB table 79 s / 380 MB, 200 KB of nested <div> 7 s.
// Goal: each case well under 512M and within a few seconds; formatting kept where it is sane. Parsedown copies the
// open block for every line (quadratic): a 256 KB table takes 2 s with PHP 8.5 (test container), 4 s with PHP 8.1.
// Second review: stray end tags (`<b></q>`) and Parsedown's inline parsing (`___…x___…`) needed up to 75 s / 420 MB;
// now every case within 3 s and 150 MB on PHP 8.4+ (the supported runtime; PHP 8.1 locally is about twice as slow).
$MAX_MS = PHP_VERSION_ID >= 80400 ? 3000 : 6000;
$MAX_MB = 150;
$cases = [
	'quote-run-50k' => fn ($j) => !$j['plain'] && $j['blockquote'] <= 20,
	'quote-run-30' => fn ($j) => $j['blockquote'] === 20 && $j['has']['Tiefes Zitat'],
	'quote-20' => fn ($j) => $j['blockquote'] === 20 && $j['has']['Zwanzig'],
	'list-run-32k' => fn ($j) => !$j['plain'] && $j['ul'] + $j['ol'] + $j['blockquote'] <= 20,
	'olist-run-32k' => fn ($j) => !$j['plain'] && $j['ul'] + $j['ol'] + $j['blockquote'] <= 20,
	'mixed-run-32k' => fn ($j) => !$j['plain'] && $j['ul'] + $j['ol'] + $j['blockquote'] <= 20,
	'hr-stars' => fn ($j) => $j['hr'] === 1,
	'deep-indent-list' => fn ($j) => !$j['plain'] && $j['ul'] >= 40, // formatted; the Sanitizer flattens below depth 100
	'tasks-6.7m' => fn ($j) => $j['plain'] && $j['has']['<pre'],
	'table-1m' => fn ($j) => $j['plain'],
	'quotes-1m' => fn ($j) => $j['plain'],
	'big-plain-script' => fn ($j) => $j['plain'] && $j['script'] === 0 && $j['has']['&lt;script'],
	'brackets-250k' => fn ($j) => !$j['plain'] || $j['ms'] >= 1900, // formatted (about 1 s here); on a slower machine (CI runner: 2 s+) the 2 s brake gives plain text, as designed
	'table-250k' => fn ($j) => true, // 42 000 rows: over MAX_ELEMENTS, plain text since the second review
	'lt-250k' => fn ($j) => !$j['plain'] || $j['ms'] >= 1900, // formatted (about 1 s here); on a slower machine (CI runner: 2 s+) the 2 s brake gives plain text, as designed
	'html-nest-200k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'md-html-nest-200k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-b-200k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-flat-2m' => fn ($j) => !$j['plain'] && $j['has']['<b>'],
	'html-p-unclosed' => fn ($j) => !$j['plain'],
	'html-3m' => fn ($j) => $j['plain'] && $j['script'] === 0,	'html-stray-close' => fn ($j) => true, // limits only
	'html-stray-close-md' => fn ($j) => true, // limits only
	'html-span-stray' => fn ($j) => true, // limits only
	'html-b-stray' => fn ($j) => true, // limits only
	'html-b-stray-md' => fn ($j) => true, // limits only
	'html-b-stray-700k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-recon-20k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-recon-60k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'r4-fbomb' => fn ($j) => true, // limits only
	'r4-fbomb-2m' => fn ($j) => true, // limits only
	'r4-fbombq' => fn ($j) => true, // limits only
	'r4-qdepth' => fn ($j) => true, // limits only
	'r4-cdepth' => fn ($j) => true, // limits only
	'r4-cdepthrep' => fn ($j) => true, // limits only
	'r4-fbomb19t' => fn ($j) => true, // limits only
	'r4-endtags' => fn ($j) => true, // limits only
	'r4-unknownend' => fn ($j) => true, // limits only
	'r4-deeplist' => fn ($j) => true, // limits only
	'r4-tables' => fn ($j) => true, // limits only
	'r4-selects' => fn ($j) => true, // limits only
	'r4-templ' => fn ($j) => true, // limits only
	'r4-svg' => fn ($j) => true, // limits only
	'r4-foster' => fn ($j) => true, // limits only
	'r4-aaa' => fn ($j) => true, // limits only
	'r4-aaa2' => fn ($j) => true, // limits only
	'r4-nobr' => fn ($j) => true, // limits only
	'r4-attrs' => fn ($j) => true, // limits only
	'r4-strayp' => fn ($j) => true, // limits only
	'r4-straypx' => fn ($j) => true, // limits only
	'r4-straybr' => fn ($j) => true, // limits only
	'r4-aaadiv' => fn ($j) => true, // limits only
	'r4-aaanest' => fn ($j) => true, // limits only
	'r4-p-flood' => fn ($j) => true, // limits only
	'r4-br-flood' => fn ($j) => true, // limits only
	'r4-td-flood' => fn ($j) => true, // limits only
	'r4-li-flood' => fn ($j) => true, // limits only
	'r4-fbomb-md' => fn ($j) => true, // limits only
	'r4-qdepth-md' => fn ($j) => true, // limits only
	'html-recon-20-119k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-recon-5-50k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-recon-21' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'md-recon-raw' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-attrs-100k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-attrs-255k' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'md-attrs-raw' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-attrs-64-many' => fn ($j) => !$j['plain'], // 64 attributes per element, 192 000 in all: formatted
	'html-attrs-newline' => fn ($j) => true, // limits only: formatted since the fourth review (normalizer: flattened at depth 100, formatting closed, attributes dropped)
	'html-fmt-20-ok' => fn ($j) => !$j['plain'], // 20 nested formatting elements and normal markup: formatted
	'html-only-stray' => fn ($j) => true, // limits only
	'html-div-b-reopen' => fn ($j) => true, // limits only
	'html-p-b-reopen' => fn ($j) => true, // limits only
	'html-div-matchclose' => fn ($j) => true, // limits only
	'html-table' => fn ($j) => true, // limits only
	'html-li-ul' => fn ($j) => true, // limits only
	'html-299' => fn ($j) => true, // limits only
	'html-a-nest' => fn ($j) => true, // limits only
	'html-font' => fn ($j) => true, // limits only
	'html-flat-p' => fn ($j) => true, // limits only
	'md-indent-quote-list' => fn ($j) => true, // limits only
	'md-indent-olist' => fn ($j) => true, // limits only
	'md-20-runs' => fn ($j) => true, // limits only
	'md-20-list-runs' => fn ($j) => true, // limits only
	'md-list-indent-chain' => fn ($j) => true, // limits only
	'md-emph' => fn ($j) => true, // limits only
	'md-emph2' => fn ($j) => true, // limits only
	'md-under' => fn ($j) => true, // limits only
	'md-under-60k' => fn ($j) => true, // limits only
	'md-under-lines' => fn ($j) => true, // limits only
	'md-star-under' => fn ($j) => true, // limits only
	'md-strike' => fn ($j) => true, // limits only
	'md-links' => fn ($j) => true, // limits only
	'md-links2' => fn ($j) => true, // limits only
	'md-link-nest' => fn ($j) => true, // limits only
	'md-img' => fn ($j) => true, // limits only
	'md-code' => fn ($j) => true, // limits only
	'md-backtick-mix' => fn ($j) => true, // limits only
	'md-backtick-runs' => fn ($j) => true, // limits only
	'md-table-wide' => fn ($j) => true, // limits only
	'md-table-cells-emph' => fn ($j) => true, // limits only
	'md-setext' => fn ($j) => true, // limits only
	'md-fence' => fn ($j) => true, // limits only
	'md-fence-long' => fn ($j) => true, // limits only
	'md-indented-code' => fn ($j) => true, // limits only
	'md-autolink' => fn ($j) => true, // limits only
	'md-autolink-tag' => fn ($j) => true, // limits only
	'md-lt' => fn ($j) => true, // limits only
	'md-html-comment' => fn ($j) => true, // limits only
	'md-html-block' => fn ($j) => true, // limits only
	'md-refs' => fn ($j) => true, // limits only
	'md-ref-use' => fn ($j) => true, // limits only
	'md-entities' => fn ($j) => true, // limits only
	'md-escapes' => fn ($j) => true, // limits only
	'md-mixed-alt' => fn ($j) => true, // limits only
	'md-nbsp-markers' => fn ($j) => true, // limits only
	'md-quote-indent3' => fn ($j) => true, // limits only
	'md-list-tab' => fn ($j) => true, // limits only
	'md-quote-list-nospace' => fn ($j) => true, // limits only
	'md-quote-code' => fn ($j) => true, // limits only
	'xss-plain' => fn ($j) => $j['script'] === 0 && $j['img'] === 0,
	'xss-plain-html' => fn ($j) => $j['script'] === 0 && $j['img'] === 0,
	'xss-brake' => fn ($j) => $j['script'] === 0 && $j['img'] === 0,
];
$worst = ['ms' => 0, 'peak_mb' => 0];
foreach ($cases as $case => $want) {
	// Xdebug off (a no-op without it): time and formatting as on a production server; Xdebug's own case below.
	$cmd = escapeshellarg(PHP_BINARY) . ' -d memory_limit=512M -d max_execution_time=20 -d xdebug.mode=off ' . escapeshellarg(__DIR__ . '/render-case.php') . ' ' . escapeshellarg($case) . ' 2>&1';
	$t = hrtime(true);
	$raw = (string)shell_exec($cmd);
	$wall = (hrtime(true) - $t) / 1e6;
	$j = json_decode(trim($raw), true);
	if (!is_array($j)) {
		check("render robustness $case: no fatal error", false, substr(trim($raw), 0, 200) . sprintf(' (%.0f ms)', $wall));
		continue;
	}
	$worst['ms'] = max($worst['ms'], $j['ms']);
	$worst['peak_mb'] = max($worst['peak_mb'], $j['peak_mb']);
	check("render robustness $case: under {$MAX_MS} ms and {$MAX_MB} MB", $j['ms'] < $MAX_MS && $j['peak_mb'] < $MAX_MB, json_encode($j));
	check("render robustness $case: output as expected", $want($j), json_encode($j));
}
echo 'RENDER worst ' . json_encode($worst) . "\n";

// A server with Xdebug in develop mode (CI runner, development servers): Xdebug ends a call deeper than
// xdebug.max_nesting_level (default 256 in Ubuntu's package) with an \Error, Parsedown and the Sanitizer recurse once per
// nesting level. Rendered from 120 frames deep (a request inside Nextcloud), every case must still give an answer (plain
// text where too deep), never a fatal error.
$xd = escapeshellarg(PHP_BINARY) . ' -d xdebug.mode=develop -d xdebug.max_nesting_level=256';
if (trim((string)shell_exec($xd . ' -r ' . escapeshellarg('echo function_exists("xdebug_info") ? "y" : "n";'))) !== 'y') {
	echo "SKIP render robustness with Xdebug: Xdebug not installed\n";
} else {
	foreach (array_keys($cases) as $case) {
		$raw = (string)shell_exec($xd . ' -d memory_limit=512M -d max_execution_time=60 ' . escapeshellarg(__DIR__ . '/render-case.php') . ' ' . escapeshellarg($case) . ' 120 2>&1');
		$j = json_decode(trim($raw), true);
		check("render robustness with Xdebug, 120 frames deep, $case: no fatal error", is_array($j) && $j['script'] === 0 && $j['img'] === 0, substr(trim($raw), 0, 200));
	}
}

echo "$n checks, $fail failed\n";
exit($fail === 0 ? 0 : 1);
