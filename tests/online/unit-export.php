<?php

// Unit tests of the export (0.5 D1, test feature): Front Matter as Joplin's "Markdown + Front Matter" exporter writes it
// (golden: Joplin terminal app 3.7.1, 25.12.2026: `title`, `updated`/`created` as "YYYY-MM-DD HH:MM:SSZ", `tags` list,
// `completed?: no` for a to-do), file names, link rewriting, and the ZIP writer (read back with PHP's ZipArchive if
// present, else by its own central directory). Run: php tests/online/unit-export.php   (exit 0 = all pass)
declare(strict_types=1);

$lib = __DIR__ . '/../../app/note4all/lib';
require $lib . '/Online/SyncItem.php';
require $lib . '/Online/Export.php';
require $lib . '/Online/ZipWriter.php';

use OCA\Note4All\Online\Export;
use OCA\Note4All\Online\ZipWriter;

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

$props = ['user_updated_time' => '2026-12-25T14:34:46.120Z', 'user_created_time' => '2026-12-25T14:34:45.900Z', 'is_todo' => '0',
	'source_url' => '', 'author' => '', 'latitude' => '0.00000000', 'longitude' => '0.00000000', 'altitude' => '0.0000', 'todo_due' => '0', 'todo_completed' => '0'];
eq('front matter: as Joplin 3.7.1', "---\ntitle: \"Mit Bild\"\nupdated: 2026-12-25 14:34:46Z\ncreated: 2026-12-25 14:34:45Z\ntags:\n  - \"Gross Tag\"\n---\n\n",
	Export::frontMatter('Mit Bild', $props, ['Gross Tag']));
eq('front matter: to-do not done, no tags', "---\ntitle: \"Aufgabe X\"\nupdated: 2026-12-25 14:34:46Z\ncreated: 2026-12-25 14:34:45Z\ncompleted?: no\n---\n\n",
	Export::frontMatter('Aufgabe X', ['is_todo' => '1'] + $props, []));
$fm = Export::frontMatter("Quote \" and: colon #x", ['is_todo' => '1', 'todo_completed' => '1798208014105', 'todo_due' => '1798208014105', 'source_url' => 'https://example.org/a?b=1',
	'author' => 'A. Autor', 'latitude' => '51.96000000', 'longitude' => '-7.63000000', 'altitude' => '12.0000'] + $props, ['a', 'b']);
check('front matter: title quoted and escaped', str_contains($fm, "title: \"Quote \\\" and: colon #x\"\n"), $fm);
check('front matter: source, author, place, due, completed', str_contains($fm, "source: \"https://example.org/a?b=1\"\n") && str_contains($fm, "author: \"A. Autor\"\n")
	&& str_contains($fm, "latitude: 51.96\n") && str_contains($fm, "longitude: -7.63\n") && str_contains($fm, "altitude: 12\n")
	&& str_contains($fm, "due: 2026-12-25 14:13:34Z\n") && str_contains($fm, "completed?: yes\n"), $fm);
eq('file name: unsafe characters replaced', 'a_b_c_ d', Export::fileName('a/b\\c: d', 'x'));
eq('file name: empty title', 'Untitled', Export::fileName('  ', 'Untitled'));
eq('file name: dots only', 'Untitled', Export::fileName('..', 'Untitled'));
eq('file name: reserved Windows name', '_CON', Export::fileName('CON', 'x'));
check('file name: long names cut to 100 characters', mb_strlen(Export::fileName(str_repeat('ä', 300), 'x')) === 100);
$names = [];
eq('unique name: first', 'Notiz.md', Export::unique($names, '', 'Notiz', '.md'));
eq('unique name: second (case-insensitive)', 'notiz-1.md', Export::unique($names, '', 'notiz', '.md'));
eq('unique name: other folder', 'Notiz.md', Export::unique($names, 'Buch/', 'Notiz', '.md'));
$rid = str_repeat('a', 32);
$nid = str_repeat('b', 32);
$body = "![Foto](:/$rid) und [Notiz](:/$nid \"t\") <img src=\":/$rid\" width=\"9\"> [fremd](:/" . str_repeat('c', 32) . ")";
eq('links: resources and exported notes relative, others as they are',
	"![Foto](../_resources/geo%20x.jpg) und [Notiz](Unter/Z%20w.md \"t\") <img src=\"../_resources/geo%20x.jpg\" width=\"9\"> [fremd](:/" . str_repeat('c', 32) . ")",
	Export::links($body, 'Buch/', [$rid => '_resources/geo x.jpg', $nid => 'Buch/Unter/Z w.md']));
eq('relative path: same folder', 'x.md', Export::relative('A/', 'A/x.md'));
eq('relative path: up and down', '../../B/x.md', Export::relative('A/C/', 'B/x.md'));

// ZIP writer
$h = fopen('php://temp', 'w+b');
$z = new ZipWriter($h);
$z->addString('Buch/Notiz ä.md', "---\ntitle: x\n---\n\nText " . str_repeat('lang ', 200));
$src = fopen('php://memory', 'w+b');
fwrite($src, str_repeat("\x00\xFF", 50000));
rewind($src);
$z->addStream('_resources/bild.jpg', $src);
fclose($src);
$size = $z->finish();
rewind($h);
$zip = stream_get_contents($h);
eq('zip: size reported', strlen($zip), $size);
check('zip: starts with a local header, ends with the end record', str_starts_with($zip, "PK\x03\x04") && substr($zip, -22, 4) === "PK\x05\x06");
if (class_exists('ZipArchive')) {
	$f = tempnam(sys_get_temp_dir(), 'n4az');
	file_put_contents($f, $zip);
	$za = new ZipArchive();
	check('zip: ZipArchive opens it (strict check)', $za->open($f, ZipArchive::CHECKCONS) === true);
	eq('zip: entry 1 (UTF-8 name, deflated)', "---\ntitle: x\n---\n\nText " . str_repeat('lang ', 200), $za->getFromName('Buch/Notiz ä.md'));
	eq('zip: entry 2 (streamed)', str_repeat("\x00\xFF", 50000), $za->getFromName('_resources/bild.jpg'));
	eq('zip: two entries', 2, $za->numFiles);
	$za->close();
	unlink($f);
} else {
	echo "(ZipArchive missing: only the structure is checked)\n";
}
check('zip: refuses a path with ..', (function () {
	$z = new ZipWriter(fopen('php://memory', 'w+b'));
	try {
		$z->addString('../x', 'a');
		return false;
	} catch (\InvalidArgumentException $e) {
		return true;
	}
})());

echo "$n checks, $fail failed\n";
exit($fail === 0 ? 0 : 1);
