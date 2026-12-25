<?php

// Unit tests of the new write types of 0.5 stage C (create, move, tags, attachments, trash): the pure builders of
// JoplinFormat and the attachment checks of Upload (no Nextcloud needed). Golden: the files the Joplin terminal app
// 3.7.1 wrote on 25.12.2026 for a notebook, a tag, a note-tag link and a resource (property order and defaults).
// Run: php tests/online/unit-struct.php   (exit code 0 = all pass)
declare(strict_types=1);

$lib = __DIR__ . '/../../app/note4all/lib';
require $lib . '/Online/SyncItem.php';
require $lib . '/Online/JoplinFormat.php';
require $lib . '/Online/ImageMeta.php';
require $lib . '/Online/Upload.php';

use OCA\Note4All\Online\ImageMeta;
use OCA\Note4All\Online\JoplinFormat as J;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Online\Upload;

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
/** Property names of a file in their order. */
function keys(string $file): array {
	$out = [];
	foreach (explode("\n", $file) as $line) {
		if (preg_match('/^([a-z_]+): /', $line, $m) || preg_match('/^([a-z_]+):$/', $line, $m)) {
			$out[] = $m[1];
		}
	}
	return $out;
}

$id = str_repeat('a', 32);
$pid = str_repeat('b', 32);
$nid = str_repeat('c', 32);
$tid = str_repeat('d', 32);
$now = 1798208014105; // 2026-12-25T14:13:34.105Z
$iso = '2026-12-25T14:13:34.105Z';

// --- Folder (CLI 3.7.1: Top / Sub) ---
$f = J::newNotebook($id, $pid, 'Messe 2027', $now);
eq('folder: Joplin order', ['id', 'created_time', 'updated_time', 'user_created_time', 'user_updated_time', 'encryption_cipher_text',
	'encryption_applied', 'parent_id', 'is_shared', 'share_id', 'master_key_id', 'icon', 'user_data', 'deleted_time', 'type_'], keys((string)$f));
$p = SyncItem::parse((string)$f);
eq('folder: type', SyncItem::FOLDER, $p['type'] ?? null);
eq('folder: title', 'Messe 2027', $p['title'] ?? null);
eq('folder: parent', $pid, $p['parent_id'] ?? null);
eq('folder: times', [$iso, $iso, $iso, $iso], [$p['props']['created_time'], $p['props']['updated_time'], $p['props']['user_created_time'], $p['props']['user_updated_time']]);
eq('folder: starts with the title and a blank line', true, str_starts_with((string)$f, "Messe 2027\n\nid: $id\n"));
eq('folder: top level', '', SyncItem::parse((string)J::newNotebook($id, '', 'T', $now))['parent_id']);
eq('folder: refuses a title with a line break', null, J::newNotebook($id, '', "a\nb", $now));
eq('folder: refuses an empty title', null, J::newNotebook($id, '', '  ', $now));
eq('folder: refuses a bad parent', null, J::newNotebook($id, 'x', 'T', $now));
eq('folder: refuses a bad id', null, J::newNotebook('x', '', 'T', $now));

// --- Note ---
$note = J::newNote($nid, $id, 'Neue Notiz', "Text\n\nzweite Zeile", $now);
$p = SyncItem::parse((string)$note);
eq('note: type, title, body, parent', [SyncItem::NOTE, 'Neue Notiz', "Text\n\nzweite Zeile", $id], [$p['type'] ?? null, $p['title'] ?? null, $p['body'] ?? null, $p['parent_id'] ?? null]);
eq('note: order = creation time', (string)$now, $p['props']['order'] ?? null);
eq('note: not a conflict, not in the trash, Markdown', ['0', '0', '1'], [$p['props']['is_conflict'], $p['props']['deleted_time'], $p['props']['markup_language']]);
eq('note: source application', 'io.github.notdirk.note4all', $p['props']['source_application'] ?? null);
eq('note: Joplin field order', ['id', 'parent_id', 'created_time', 'updated_time', 'is_conflict', 'latitude', 'longitude', 'altitude', 'author',
	'source_url', 'is_todo', 'todo_due', 'todo_completed', 'source', 'source_application', 'application_data', 'order', 'user_created_time',
	'user_updated_time', 'encryption_cipher_text', 'encryption_applied', 'markup_language', 'is_shared', 'share_id', 'conflict_original_id',
	'master_key_id', 'user_data', 'deleted_time', 'is_locked', 'extracted_resource_ids', 'type_'], keys((string)$note));
eq('note: empty body: title, blank line, props', true, str_starts_with((string)J::newNote($nid, $id, 'T', '', $now), "T\n\nid: "));
eq('note: needs a notebook', null, J::newNote($nid, '', 'T', '', $now));
eq('note: refuses CR in the text', null, J::newNote($nid, $id, 'T', "a\rb", $now));
// a text whose last part looks like properties still reads back as text (the separator is the last blank line)
$tricky = "intro\n\nid: " . str_repeat('9', 32) . "\ntype_: 2";
eq('note: text that looks like props reads back', $tricky, SyncItem::parse((string)J::newNote($nid, $id, 'T', $tricky, $now))['body'] ?? null);

// --- Tag and note-tag link (CLI 3.7.1) ---
$t = J::newTag($tid, 'Garten Planung', $now);
eq('tag: Joplin order', ['id', 'created_time', 'updated_time', 'user_created_time', 'user_updated_time', 'encryption_cipher_text',
	'encryption_applied', 'is_shared', 'parent_id', 'user_data', 'type_'], keys((string)$t));
eq('tag: type and title (as typed, trimmed)', [SyncItem::TAG, 'Garten Planung'], [SyncItem::parse((string)$t)['type'], SyncItem::parse((string)$t)['title']]);
eq('tag: trims', 'x', SyncItem::parse((string)J::newTag($tid, '  x ', $now))['title']);
eq('tag: refuses empty', null, J::newTag($tid, ' ', $now));
$lnk = J::newNoteTag($id, $nid, $tid, $now);
eq('note-tag: props only, no title line', true, str_starts_with((string)$lnk, "id: $id\nnote_id: $nid\ntag_id: $tid\n"));
eq('note-tag: Joplin order', ['id', 'note_id', 'tag_id', 'created_time', 'updated_time', 'user_created_time', 'user_updated_time',
	'encryption_cipher_text', 'encryption_applied', 'is_shared', 'type_'], keys((string)$lnk));
$p = SyncItem::parse((string)$lnk);
eq('note-tag: parses as a note-tag link', [SyncItem::NOTE_TAG, $nid, $tid], [$p['type'] ?? null, $p['props']['note_id'] ?? null, $p['props']['tag_id'] ?? null]);
eq('note-tag: refuses a bad note id', null, J::newNoteTag($id, 'x', $tid, $now));

// --- Resource (CLI 3.7.1) ---
$r = J::newResource($id, 'IMG 2041.jpg', 'image/jpeg', 'jpg', 3100000, $now);
eq('resource: Joplin order', ['id', 'mime', 'filename', 'created_time', 'updated_time', 'user_created_time', 'user_updated_time',
	'file_extension', 'encryption_cipher_text', 'encryption_applied', 'encryption_blob_encrypted', 'size', 'is_shared', 'share_id',
	'master_key_id', 'user_data', 'blob_updated_time', 'ocr_text', 'ocr_details', 'ocr_status', 'ocr_error', 'ocr_driver_id', 'is_locked', 'type_'], keys((string)$r));
$p = SyncItem::parse((string)$r);
eq('resource: type, title, mime, size, extension, blob time', [SyncItem::RESOURCE, 'IMG 2041.jpg', 'image/jpeg', '3100000', 'jpg', (string)$now],
	[$p['type'] ?? null, $p['title'] ?? null, $p['props']['mime'] ?? null, $p['props']['size'] ?? null, $p['props']['file_extension'] ?? null, $p['props']['blob_updated_time'] ?? null]);
eq('resource: not encrypted', ['0', '0'], [$p['props']['encryption_applied'], $p['props']['encryption_blob_encrypted']]);
eq('resource: refuses a bad extension', null, J::newResource($id, 'a', 'image/jpeg', 'j/p', 1, $now));
eq('resource: refuses a mime with a line break', null, J::newResource($id, 'a', "image/jpeg\nx", 'jpg', 1, $now));

// --- Changing properties: move and trash keep every other byte ---
$src = (string)J::newNote($nid, $id, 'Titel', "Text mit\n\nLeerzeile\n", 1735700000000);
$moved = J::setProps($src, SyncItem::NOTE, ['parent_id' => $pid], $now);
$p = SyncItem::parse((string)$moved);
eq('move: new parent', $pid, $p['parent_id'] ?? null);
eq('move: updated_time now', $iso, $p['props']['updated_time'] ?? null);
eq('move: user_updated_time unchanged (as Joplin)', SyncItem::parse($src)['props']['user_updated_time'], $p['props']['user_updated_time'] ?? null);
eq('move: title and text byte for byte', substr($src, 0, strpos($src, "\nid: ")), substr((string)$moved, 0, strpos((string)$moved, "\nid: ")));
$diff = array_values(array_diff(explode("\n", (string)$moved), explode("\n", $src)));
eq('move: only parent_id and updated_time lines differ', 2, count($diff));
$later = J::setProps($src, SyncItem::NOTE, ['parent_id' => $pid], 1000); // server clock behind the file
eq('move: updated_time always later than before', J::isoTime(1735700000001), SyncItem::parse((string)$later)['props']['updated_time'] ?? null);
$tr = J::setProps($src, SyncItem::NOTE, ['deleted_time' => J::NOW], $now);
$p = SyncItem::parse((string)$tr);
eq('trash: deleted_time = the new updated_time in ms', [(string)$now, $iso], [$p['props']['deleted_time'] ?? null, $p['props']['updated_time'] ?? null]);
eq('trash: SyncItem sees it deleted', true, $p['deleted'] ?? null);
$back = J::setProps((string)$tr, SyncItem::NOTE, ['deleted_time' => '0'], $now + 5);
eq('restore: not deleted', false, SyncItem::parse((string)$back)['deleted'] ?? null);
// items Joplin wrote before 2.15 have no deleted_time line (Joplin never rewrites an untouched item): trash adds it
// before type_ (Joplin reads the properties by name); only deleted_time may be added, nothing else
$oldf = (string)preg_replace('/^deleted_time: 0\n/m', '', $src);
check('old format: fixture without deleted_time', !str_contains($oldf, 'deleted_time') && SyncItem::parse($oldf) !== null);
$tr2 = J::setProps($oldf, SyncItem::NOTE, ['deleted_time' => J::NOW], $now);
$p2 = $tr2 === null ? null : SyncItem::parse($tr2);
eq('old format: trash adds deleted_time', [(string)$now, true], [$p2['props']['deleted_time'] ?? null, $p2['deleted'] ?? null]);
check('old format: added right before type_, title and text unchanged', $tr2 !== null && str_contains($tr2, "deleted_time: $now\ntype_: 1")
	&& $p2['title'] === 'Titel' && $p2['body'] === "Text mit\n\nLeerzeile\n");
eq('old format: restore of an item without deleted_time', true, J::setProps($oldf, SyncItem::NOTE, ['deleted_time' => '0'], $now) !== null);
eq('old format: another missing property is not added', null, J::setProps((string)preg_replace('/^parent_id: .*\n/m', '', $src), SyncItem::NOTE, ['parent_id' => $pid], $now));
// a CR in the text (pasted, web clipper) does not stop moving or trashing; the text stays byte for byte
$crlf = (string)J::newNote($nid, $id, 'Titel', 'x', 1735700000000);
$crlf = str_replace("Titel\n\nx\n", "Titel\n\nZeile 1\r\nZeile 2\r\n\r\nEnde\r\n", $crlf);
$mv = J::setProps($crlf, SyncItem::NOTE, ['parent_id' => $pid], $now);
check('CR in the text: the bytes before the properties unchanged', $mv !== null && substr($mv, 0, (int)strpos($mv, "\nid: ")) === substr($crlf, 0, (int)strpos($crlf, "\nid: ")));
eq('CR in the text: move works, text unchanged', [SyncItem::parse($crlf)['body'], $pid],
	[$mv === null ? null : SyncItem::parse($mv)['body'], $mv === null ? null : SyncItem::parse($mv)['props']['parent_id']]);
eq('CR in a property line: refused', null, J::setProps(str_replace("\ntype_: 1", "\r\ntype_: 1", $src), SyncItem::NOTE, ['parent_id' => $pid], $now));
eq('setProps: wrong type', null, J::setProps($src, SyncItem::FOLDER, ['parent_id' => $pid], $now));
eq('setProps: unknown property', null, J::setProps($src, SyncItem::NOTE, ['nope' => '1'], $now));
eq('setProps: value with a line break', null, J::setProps($src, SyncItem::NOTE, ['parent_id' => "a\nb"], $now));
eq('setProps: not updated_time itself', null, J::setProps($src, SyncItem::NOTE, ['updated_time' => 'x'], $now));
$enc = "id: $nid\nparent_id: $id\nupdated_time: 2025-01-01T00:00:00.000Z\nencryption_cipher_text: abc\nencryption_applied: 1\ntype_: 1";
eq('setProps: refuses an encrypted item', null, J::setProps($enc, SyncItem::NOTE, ['parent_id' => $pid], $now));
eq('setProps: refuses CR', null, J::setProps(str_replace("\n", "\r\n", $src), SyncItem::NOTE, ['parent_id' => $pid], $now));
$fo = (string)J::newNotebook($id, '', 'Buch', 1735700000000);
eq('folder move: parent changes', $pid, SyncItem::parse((string)J::setProps($fo, SyncItem::FOLDER, ['parent_id' => $pid], $now))['parent_id'] ?? null);
eq('folder trash', true, SyncItem::parse((string)J::setProps($fo, SyncItem::FOLDER, ['deleted_time' => J::NOW], $now))['deleted'] ?? null);

// --- Renaming a notebook (0.5 E): the title line and the two times, as Joplin's own rename (Folder.save with
// autoTimestamp: updated_time and user_updated_time now); every other byte as it was (icon, user_data of plugins) ---
$fm = str_replace("icon: \nuser_data: \n", "icon: {\"emoji\":\"📁\"}\nuser_data: {\"io.github.notdirk.notebook-multitool\":{\"color\":\"red\"}}\n", $fo);
check('rename fixture: icon and plugin data', $fm !== $fo);
$rn = J::renameFolder($fm, 'Messe 2028 · Ä', $now);
$p = $rn === null ? null : SyncItem::parse($rn);
eq('rename: new title, still a folder of the same id', ['Messe 2028 · Ä', SyncItem::FOLDER, $id], [$p['title'] ?? null, $p['type'] ?? null, $p['id'] ?? null]);
eq('rename: updated_time and user_updated_time now (as Joplin)', [$iso, $iso], [$p['props']['updated_time'] ?? null, $p['props']['user_updated_time'] ?? null]);
eq('rename: starts with the new title and a blank line', true, str_starts_with((string)$rn, "Messe 2028 · Ä\n\nid: $id\n"));
$diff = array_values(array_diff(explode("\n", (string)$rn), explode("\n", $fm)));
eq('rename: only the title and the two time lines differ', ['Messe 2028 · Ä', 'updated_time: ' . $iso, 'user_updated_time: ' . $iso], $diff);
eq('rename: icon and plugin data kept', [SyncItem::parse($fm)['props']['icon'], SyncItem::parse($fm)['props']['user_data']], [$p['props']['icon'] ?? null, $p['props']['user_data'] ?? null]);
eq('rename: server clock behind the file: still later', J::isoTime(1735700000001), SyncItem::parse((string)J::renameFolder($fm, 'X', 1000))['props']['updated_time'] ?? null);
eq('rename: a note is not a notebook', null, J::renameFolder($src, 'X', $now));
eq('rename: a name with a line break', null, J::renameFolder($fm, "a\nb", $now));
eq('rename: an empty name', null, J::renameFolder($fm, '  ', $now));
eq('rename: a name too long', null, J::renameFolder($fm, str_repeat('x', 201), $now));
eq('rename: an encrypted notebook', null, J::renameFolder(str_replace(['encryption_cipher_text: ', 'encryption_applied: 0'], ['encryption_cipher_text: JED01x', 'encryption_applied: 1'], $fm), 'X', $now));
eq('rename: CR in the file refused', null, J::renameFolder(str_replace("\n", "\r\n", $fm), 'X', $now));
eq('rename: the name trimmed', 'Neu', SyncItem::parse((string)J::renameFolder($fm, '  Neu ', $now))['title'] ?? null);
eq('rename: the same name is valid (NoteWriter skips it)', 'Buch', SyncItem::parse((string)J::renameFolder($fm, 'Buch', $now))['title'] ?? null);

// --- Links in the text: append and remove ---
eq('link: image', '![IMG 2041.jpg](:/' . $id . ')', J::resourceLink($id, 'IMG 2041.jpg', true));
eq('link: file, brackets and line breaks out of the name', '[a b c.pdf](:/' . $id . ')', J::resourceLink($id, "a]b\nc.pdf", false));
eq('append: to an empty text', '![x](:/' . $id . ')', J::appendLink('', '![x](:/' . $id . ')'));
eq('append: after text, one blank line', "Text\n\n![x](:/$id)", J::appendLink("Text\n", "![x](:/$id)"));
$body = "a ![Foto](:/$id) b\n[Datei](:/$id \"t\")\n<img src=\":/$id\" width=\"200\"/>\n![other](:/$pid)\n";
[$out, $count] = J::removeLinks($body, $id);
eq('unlink: count', 3, $count);
eq('unlink: other links and text stay', "a  b\n\n\n![other](:/$pid)\n", $out);
eq('unlink: nothing to remove', [$body, 0], J::removeLinks($body, $nid));

// --- Upload checks ---
eq('upload: JPEG is an image', ['image/jpeg', 'jpg', true], array_values(array_intersect_key(Upload::kind("\xFF\xD8\xFF\xE0" . str_repeat("\0", 60), 'Foto.JPG'), ['mime' => 1, 'ext' => 1, 'image' => 1])));
eq('upload: PDF', 'application/pdf', Upload::kind("%PDF-1.7\n" . str_repeat('x', 60), 'a.pdf')['mime']);
eq('upload: HTML refused', 'html', Upload::kind("<!DOCTYPE html><html><body>x</body></html>", 'a.txt')['refuse'] ?? null);
eq('upload: HTML by name refused', 'html', Upload::kind('just text', 'formular.html')['refuse'] ?? null);
eq('upload: HTML after a BOM and spaces refused', 'html', Upload::kind("\xEF\xBB\xBF  \n<html lang=de>", 'x.dat')['refuse'] ?? null);
eq('upload: SVG refused', 'svg', Upload::kind('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>', 'logo.png')['refuse'] ?? null);
eq('upload: SVG by name refused', 'svg', Upload::kind('x', 'a.SVGZ')['refuse'] ?? null);
eq('upload: XHTML refused', 'html', Upload::kind('<html xmlns="http://www.w3.org/1999/xhtml">', 'a.xhtml')['refuse'] ?? null);
eq('upload: plain text ok', 'text/plain', Upload::kind("Hallo Welt\n", 'notiz.txt')['mime']);
eq('upload: docx by name (a ZIP)', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', Upload::kind("PK\x03\x04" . str_repeat("\0", 60), 'Brief.docx')['mime']);
eq('upload: unknown binary', 'application/octet-stream', Upload::kind("\x00\x01\x02\x03" . str_repeat("\0", 60), 'x.bin')['mime']);
eq('upload: a declared image name with other bytes is not an image', false, Upload::kind("%PDF-1.4 ", 'bild.jpg')['image']);
eq('upload: extension from the bytes, not the name', 'pdf', Upload::kind("%PDF-1.4 ", 'bild.jpg')['ext']);
eq('upload: name cleaned', 'a b.pdf', Upload::name("a\x00b.pdf"));
eq('upload: name without markup brackets', 'x y .pdf', Upload::name("x<y>.pdf"));
eq('upload: name without path', 'x.pdf', Upload::name('C:\\Users\\me\\x.pdf'));
eq('upload: empty name', 'file', Upload::name("\x00"));
eq('upload: long name cut, extension kept', true, strlen(Upload::name(str_repeat('a', 400) . '.pdf')) <= 200 && str_ends_with(Upload::name(str_repeat('a', 400) . '.pdf'), '.pdf'));

// --- Photo data: capture time and place from Exif (JPEG APP1), as the image info line shows it ---
function exifJpeg(bool $gps): string {
	// little-endian TIFF: IFD0 with ExifIFD (0x8769) and GPS IFD (0x8825) pointers
	$le = fn (int $v, int $n) => substr(pack('V', $v), 0, $n);
	$entries0 = [[0x8769, 4, 1, 0], [0x8825, 4, 1, 0]];
	if (!$gps) {
		array_pop($entries0);
	}
	$ifd0 = 8;
	$ifd0Size = 2 + 12 * count($entries0) + 4;
	$exifIfd = $ifd0 + $ifd0Size;
	$exifSize = 2 + 12 + 4;
	$dateOff = $exifIfd + $exifSize;
	$date = "2026:12:23 15:42:07\0";
	$gpsIfd = $dateOff + strlen($date);
	$gpsSize = 2 + 12 * 4 + 4;
	$latOff = $gpsIfd + $gpsSize;
	$lonOff = $latOff + 24;
	$entries0[0][3] = $exifIfd;
	if ($gps) {
		$entries0[1][3] = $gpsIfd;
	}
	$t = "II*\0" . $le(8, 4);
	$t .= $le(count($entries0), 2);
	foreach ($entries0 as [$tag, $type, $cnt, $val]) {
		$t .= $le($tag, 2) . $le($type, 2) . $le($cnt, 4) . $le($val, 4);
	}
	$t .= $le(0, 4);
	$t .= $le(1, 2) . $le(0x9003, 2) . $le(2, 2) . $le(strlen($date), 4) . $le($dateOff, 4) . $le(0, 4);
	$t .= $date;
	if ($gps) {
		$t .= $le(4, 2);
		$t .= $le(1, 2) . $le(2, 2) . $le(2, 4) . "N\0\0\0";
		$t .= $le(2, 2) . $le(5, 2) . $le(3, 4) . $le($latOff, 4);
		$t .= $le(3, 2) . $le(2, 2) . $le(2, 4) . "W\0\0\0";
		$t .= $le(4, 2) . $le(5, 2) . $le(3, 4) . $le($lonOff, 4);
		$t .= $le(0, 4);
		$t .= $le(51, 4) . $le(1, 4) . $le(57, 4) . $le(1, 4) . $le(3600, 4) . $le(100, 4); // 51° 57' 36.00"
		$t .= $le(7, 4) . $le(1, 4) . $le(37, 4) . $le(1, 4) . $le(4800, 4) . $le(100, 4);  // 7° 37' 48.00"
	}
	$app1 = "Exif\0\0" . $t;
	return "\xFF\xD8\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . "\xFF\xDA\x00\x02\xFF\xD9";
}
$info = ImageMeta::info(exifJpeg(true));
eq('exif: capture time', '2026-12-23 15:42', $info['time'] ?? null);
check('exif: latitude', abs(($info['lat'] ?? 0) - 51.96) < 0.0001, var_export($info, true));
check('exif: longitude west is negative', abs(($info['lon'] ?? 0) + 7.63) < 0.0001, var_export($info, true));
$info = ImageMeta::info(exifJpeg(false));
eq('exif: time without place', ['time' => '2026-12-23 15:42'], $info);
eq('exif: none in a cleaned image', [], ImageMeta::info((string)ImageMeta::strip(exifJpeg(true))));
eq('exif: none in a PNG without eXIf', [], ImageMeta::info("\x89PNG\r\n\x1A\n"));
eq('exif: broken offsets give nothing, no error', [], ImageMeta::info(substr(exifJpeg(true), 0, 40)));
foreach (['jpg', 'png', 'webp'] as $e) {
	$d = (string)file_get_contents(__DIR__ . '/../share/fixtures/geo/geo.' . $e);
	$i = ImageMeta::info($d);
	eq("exif fixture $e (exiftool: 2026:12:24 18:00, 52 30 58.32 N, 13 22 39.72 E): time", '2026-12-24 18:00', $i['time'] ?? null);
	check("exif fixture $e: place", abs(($i['lat'] ?? 0) - 52.5162) < 0.0001 && abs(($i['lon'] ?? 0) - 13.3777) < 0.0001, var_export($i, true));
	eq("exif fixture $e: none after cleaning", [], ImageMeta::info((string)ImageMeta::strip($d)));
}
eq('exif: map link OSM', 'https://www.openstreetmap.org/?mlat=51.96000&mlon=-7.63000#map=17/51.96000/-7.63000', ImageMeta::mapUrl('osm', 51.96, -7.63));
eq('exif: map link Google', 'https://www.google.com/maps/search/?api=1&query=51.96000%2C-7.63000', ImageMeta::mapUrl('google', 51.96, -7.63));
eq('exif: map link Apple', 'https://maps.apple.com/?ll=51.96000%2C-7.63000&q=51.96000%2C-7.63000', ImageMeta::mapUrl('apple', 51.96, -7.63));
eq('exif: out of range: no link', null, ImageMeta::mapUrl('osm', 91.0, 0.0));

echo "$n checks, $fail failed\n";
exit($fail === 0 ? 0 : 1);
