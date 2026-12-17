<?php

// Unit tests of the online view's pure parts (no Nextcloud needed): sync item parser, HTML sanitizer, renderer.
// Run: php tests/online/unit.php   (exit code 0 = all pass)
declare(strict_types=1);

$lib = __DIR__ . '/../../app/note4all/lib';
require $lib . '/Vendor/Parsedown.php';
require $lib . '/Online/SyncItem.php';
require $lib . '/Online/Sanitizer.php';
require $lib . '/Online/Renderer.php';
require $lib . '/Service/OnlineSettings.php';

use OCA\Note4All\Online\Renderer;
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

echo "$n checks, $fail failed\n";
exit($fail === 0 ? 0 : 1);
