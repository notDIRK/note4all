<?php

// Unit tests of the image cleaning of shared links (0.5, D-c81, lib/Online/ImageMeta.php), no Nextcloud needed:
// - which files are cleaned (JPEG, PNG, WebP, GIF by their bytes, not by the declared type), withheld (image formats
//   that can carry location data but cannot be cleaned here: TIFF, HEIC/HEIF, AVIF, JPEG XL, JPEG 2000, unknown
//   image types) or passed on byte for byte (everything else: PDF, office files, text, archives, video, SVG, BMP);
// - the cleaned image has no GPS, camera, time, XMP, IPTC or comment data left, keeps its orientation (JPEG, PNG,
//   WebP) and its picture: the coded picture data are the same bytes, and with ImageMagick's `identify` (if present)
//   the decoded pixels are the same; with `exiftool` (if present) no location tag is left;
// - damaged or crafted files never come back with the data: null (the server then withholds the file), no error.
// Run: php tests/share/unit-image.php   (exit code 0 = all pass; prints only failures and the summary)
declare(strict_types=1);

use OCA\Note4All\Online\ImageMeta;

require_once __DIR__ . '/../../app/note4all/lib/Online/ImageMeta.php';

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
	$show = fn ($v) => is_string($v) && !mb_check_encoding($v, 'UTF-8') ? 'binary ' . strlen($v) . ' B ' . bin2hex(substr($v, 0, 24)) : substr(var_export($v, true), 0, 200);
	check($name, $want === $got, 'want ' . $show($want) . ', got ' . $show($got));
}

$dir = __DIR__ . '/fixtures/geo';
$needles = ['SecretCam', 'Geo42', 'xmpsecret', 'IptcSecretCity', 'ComSecret', 'PngTextSecret', 'GPS', 'ns.adobe.com/xap',
	'xmpmeta', '2026:12:24', 'Photoshop 3.0', 'XMP DataXMP'];
$leak = function (string $data) use ($needles): ?string {
	foreach ($needles as $x) {
		if (str_contains($data, $x)) {
			return $x;
		}
	}
	return null;
};
$tool = fn (string $t) => trim((string)shell_exec('command -v ' . escapeshellarg($t) . ' 2>/dev/null')) !== '';
$tmp = sys_get_temp_dir() . '/n4a-img-' . getmypid();
@mkdir($tmp);
$pixels = function (string $data, string $ext) use ($tmp): string {
	$f = "$tmp/p.$ext";
	file_put_contents($f, $data);
	// %# = ImageMagick's signature of the decoded pixels (not of the file); -auto-orient off: raw pixels
	return trim((string)shell_exec('identify -format "%#" ' . escapeshellarg($f . '[0]') . ' 2>/dev/null'));
};
$exif = function (string $data, string $ext) use ($tmp): string {
	$f = "$tmp/e.$ext";
	file_put_contents($f, $data);
	return (string)shell_exec('exiftool -a -G -s ' . escapeshellarg($f) . ' 2>/dev/null');
};
$haveIdentify = $tool('identify');
$haveExiftool = $tool('exiftool');

// ---- classify: by the bytes; the declared type only for files whose bytes say nothing ----
$head = fn (string $f) => substr((string)file_get_contents("$dir/$f"), 0, 64);
eq('classify: JPEG', ImageMeta::CLEAN, ImageMeta::classify($head('geo.jpg'), 'image/jpeg'));
eq('classify: PNG', ImageMeta::CLEAN, ImageMeta::classify($head('geo.png'), 'image/png'));
eq('classify: WebP', ImageMeta::CLEAN, ImageMeta::classify($head('geo.webp'), 'image/webp'));
eq('classify: GIF', ImageMeta::CLEAN, ImageMeta::classify($head('geo.gif'), 'image/gif'));
eq('classify: JPEG declared as something else is still cleaned', ImageMeta::CLEAN, ImageMeta::classify($head('geo.jpg'), 'application/octet-stream'));
eq('classify: JPEG declared as PDF is still cleaned', ImageMeta::CLEAN, ImageMeta::classify($head('geo.jpg'), 'application/pdf'));
eq('classify: TIFF (II) withheld', ImageMeta::WITHHOLD, ImageMeta::classify($head('geo.tif'), 'image/tiff'));
eq('classify: TIFF (MM) withheld', ImageMeta::WITHHOLD, ImageMeta::classify("MM\x00\x2A\x00\x00\x00\x08" . str_repeat("\0", 24), ''));
eq('classify: BigTIFF withheld', ImageMeta::WITHHOLD, ImageMeta::classify("II\x2B\x00\x08\x00\x00\x00" . str_repeat("\0", 24), ''));
$ftyp = fn (string $major, string ...$compat) => pack('N', 16 + 4 * count($compat)) . 'ftyp' . $major . "\0\0\0\0" . implode('', $compat) . str_repeat("\0", 16);
foreach (['heic', 'heix', 'mif1', 'msf1', 'avif', 'avis', 'heim', 'heis', 'hevc', 'crx '] as $b) {
	eq("classify: ISO media brand '$b' (HEIF/AVIF/raw) withheld", ImageMeta::WITHHOLD, ImageMeta::classify($ftyp($b), 'application/octet-stream'));
}
eq('classify: HEIF as a compatible brand withheld', ImageMeta::WITHHOLD, ImageMeta::classify($ftyp('isom', 'mif1', 'heic'), ''));
// Videos (0.5): phones write the place into them (QuickTime ©xyz, MP4 udta/meta); not cleaned here, so withheld.
eq('classify: MP4 video withheld', ImageMeta::WITHHOLD, ImageMeta::classify($ftyp('isom', 'iso2', 'mp41'), 'video/mp4'));
eq('classify: QuickTime (ftyp qt) withheld', ImageMeta::WITHHOLD, ImageMeta::classify($ftyp('qt  ', 'qt  '), 'video/quicktime'));
eq('classify: 3GP withheld', ImageMeta::WITHHOLD, ImageMeta::classify($ftyp('3gp4', '3gp4', 'isom'), ''));
eq('classify: MP4 declared as octet-stream withheld (by the bytes)', ImageMeta::WITHHOLD, ImageMeta::classify($ftyp('mp42', 'mp42', 'isom'), 'application/octet-stream'));
eq('classify: M4A (MP4 container) withheld', ImageMeta::WITHHOLD, ImageMeta::classify($ftyp('M4A ', 'M4A ', 'mp42'), 'audio/mp4'));
foreach (['moov', 'mdat', 'wide', 'free', 'skip'] as $atom) {
	eq("classify: old QuickTime without ftyp ('$atom' first) withheld", ImageMeta::WITHHOLD, ImageMeta::classify(pack('N', 8) . $atom . str_repeat("\0", 24), ''));
}
eq('classify: Matroska/WebM withheld', ImageMeta::WITHHOLD, ImageMeta::classify("\x1A\x45\xDF\xA3" . str_repeat("\0", 28), 'video/webm'));
eq('classify: AVI withheld', ImageMeta::WITHHOLD, ImageMeta::classify('RIFF' . pack('V', 1000) . 'AVI LIST' . str_repeat("\0", 20), 'video/x-msvideo'));
eq('classify: unknown bytes declared as a video withheld', ImageMeta::WITHHOLD, ImageMeta::classify(str_repeat('x', 40), 'Video/MP2T'));
eq('classify: WAV (RIFF, no video) passed on', ImageMeta::KEEP, ImageMeta::classify('RIFF' . pack('V', 1000) . 'WAVEfmt ' . str_repeat("\0", 20), 'audio/wav'));
eq('classify: MP3 passed on', ImageMeta::KEEP, ImageMeta::classify('ID3' . str_repeat("\0", 29), 'audio/mpeg'));
eq('classify: JPEG XL codestream withheld', ImageMeta::WITHHOLD, ImageMeta::classify("\xFF\x0A" . str_repeat("\0", 30), ''));
eq('classify: JPEG XL container withheld', ImageMeta::WITHHOLD, ImageMeta::classify("\x00\x00\x00\x0CJXL \x0D\x0A\x87\x0A" . str_repeat("\0", 20), ''));
eq('classify: JPEG 2000 withheld', ImageMeta::WITHHOLD, ImageMeta::classify("\x00\x00\x00\x0CjP  \x0D\x0A\x87\x0A" . str_repeat("\0", 20), ''));
eq('classify: unknown bytes declared as an image withheld', ImageMeta::WITHHOLD, ImageMeta::classify(str_repeat('x', 40), 'image/x-canon-cr2'));
eq('classify: unknown bytes declared image/heic withheld', ImageMeta::WITHHOLD, ImageMeta::classify(str_repeat('x', 40), 'IMAGE/HEIC'));
eq('classify: PDF passed on', ImageMeta::KEEP, ImageMeta::classify("%PDF-1.7\n%\xE2\xE3\xCF\xD3\n", 'application/pdf'));
eq('classify: PDF declared as image passed on (bytes decide)', ImageMeta::KEEP, ImageMeta::classify("%PDF-1.7\n%\xE2\xE3\xCF\xD3\n", 'image/png'));
eq('classify: ZIP / office file passed on', ImageMeta::KEEP, ImageMeta::classify("PK\x03\x04" . str_repeat("\0", 30), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
eq('classify: text passed on', ImageMeta::KEEP, ImageMeta::classify('hello', 'text/plain'));
eq('classify: empty file passed on', ImageMeta::KEEP, ImageMeta::classify('', ''));
eq('classify: SVG passed on (text, served as a download)', ImageMeta::KEEP, ImageMeta::classify('<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml'));
eq('classify: BMP passed on (no metadata)', ImageMeta::KEEP, ImageMeta::classify('BM' . str_repeat("\0", 40), 'image/bmp'));
eq('classify: icon passed on', ImageMeta::KEEP, ImageMeta::classify("\0\0\1\0" . str_repeat("\0", 30), 'image/x-icon'));

// ---- strip: every fixture ----
$cases = [
	'geo.jpg' => ['jpg', 'image/jpeg'], 'geo-prog.jpg' => ['jpg', 'image/jpeg'], 'geo.png' => ['png', 'image/png'],
	'geo.webp' => ['webp', 'image/webp'], 'geo-lossless.webp' => ['webp', 'image/webp'], 'geo.gif' => ['gif', 'image/gif'],
];
foreach ($cases as $f => [$ext, $mime]) {
	$orig = (string)file_get_contents("$dir/$f");
	check("$f: fixture carries the data (calibration)", $leak($orig) !== null);
	$out = ImageMeta::strip($orig);
	check("$f: cleaned", is_string($out));
	if (!is_string($out)) {
		continue;
	}
	$l = $leak($out);
	check("$f: no location/photo data left", $l === null, (string)$l);
	check("$f: smaller", strlen($out) < strlen($orig), strlen($out) . ' vs ' . strlen($orig));
	$a = @getimagesizefromstring($orig);
	$b = @getimagesizefromstring($out);
	check("$f: still the same image type and size", is_array($b) && $a[0] === $b[0] && $a[1] === $b[1] && $a[2] === $b[2] && $b['mime'] === $mime,
		var_export($b, true));
	eq("$f: cleaning again changes nothing", $out, ImageMeta::strip($out));
	if ($haveIdentify) {
		$p0 = $pixels($orig, $ext);
		check("$f: same pixels (identify %#)", $p0 !== '' && $p0 === $pixels($out, $ext), $p0);
	}
	if ($haveExiftool) {
		$t = $exif($out, $ext);
		check("$f: exiftool finds no GPS, camera, time, XMP, IPTC", !preg_match('/GPS|SecretCam|Geo42|\[XMP|\[IPTC|DateTimeOriginal|Comment/i', $t), $t);
		if ($ext !== 'gif') {
			check("$f: exiftool still reads the orientation", (bool)preg_match('/Orientation\s*:\s*Rotate 90 CW/', $t), $t);
		}
	}
}

// JPEG: the coded picture (from the first SOS to EOI) is the same bytes; nothing after EOI; ICC profile kept;
// orientation in a minimal Exif block only (PHP's own reader).
$orig = (string)file_get_contents("$dir/geo.jpg");
$out = (string)ImageMeta::strip($orig);
$scan = function (string $d): string {
	$i = strpos($d, "\xFF\xDA");
	$e = strpos($d, "\xFF\xD9", (int)$i);
	return $i === false || $e === false ? '' : substr($d, $i, $e + 2 - $i);
};
check('geo.jpg: coded picture unchanged', $scan($orig) !== '' && $scan($orig) === $scan($out));
check('geo.jpg: ends with EOI (the extra picture after it is gone)', str_ends_with($out, "\xFF\xD9") && substr_count($out, "\xFF\xD8\xFF") === 1);
check('geo.jpg: ICC profile kept', str_contains($out, "ICC_PROFILE\0") && str_contains($orig, "ICC_PROFILE\0"));
check('geo.jpg: JFIF kept', substr($out, 2, 2) !== '' && str_contains(substr($out, 0, 40), "JFIF\0") === str_contains(substr($orig, 0, 40), "JFIF\0"));
if (function_exists('exif_read_data')) {
	$f = "$tmp/x.jpg";
	file_put_contents($f, $out);
	$e = @exif_read_data($f, null, true) ?: [];
	eq('geo.jpg: PHP exif: orientation 6', 6, $e['IFD0']['Orientation'] ?? null);
	check('geo.jpg: PHP exif: no GPS section', !isset($e['GPS']) && !isset($e['IFD0']['GPSInfo']) && !isset($e['IFD0']['Exif_IFD_Pointer']), implode(',', array_keys($e)));
	check('geo.jpg: PHP exif: no Make/Model', !isset($e['IFD0']['Make']) && !isset($e['IFD0']['Model']));
}
// orientation 1 (or none): no Exif block at all
$mk = fn (string $tiff) => "\xFF\xD8" . "\xFF\xE1" . pack('n', 2 + 6 + strlen($tiff)) . "Exif\0\0" . $tiff;
// the cleaned picture without its (minimal) Exif block: a JPEG without any Exif
$a1 = strpos($out, "\xFF\xE1");
$jpegTail = substr($out, 2, $a1 - 2) . substr($out, $a1 + 2 + unpack('n', substr($out, $a1 + 2, 2))[1]);
check('calibration: JPEG without Exif', !str_contains($jpegTail, "Exif\0\0"));
$tiffOrient = function (int $o, bool $be = true): string {
	return $be ? "MM\x00\x2A\x00\x00\x00\x08" . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('n', $o) . "\0\0" . "\0\0\0\0"
		: "II\x2A\x00\x08\x00\x00\x00" . pack('v', 1) . pack('vvV', 0x0112, 3, 1) . pack('v', $o) . "\0\0" . "\0\0\0\0";
};
$o1 = ImageMeta::strip($mk($tiffOrient(1)) . substr($jpegTail, 0));
check('orientation 1: no Exif block left', is_string($o1) && !str_contains($o1, "Exif\0\0"));
$o8 = ImageMeta::strip($mk($tiffOrient(8, false)) . $jpegTail);
check('orientation 8 (little endian Exif): kept', is_string($o8) && str_contains($o8, "Exif\0\0") && str_contains($o8, pack('n', 8)));
$o9 = ImageMeta::strip($mk($tiffOrient(9)) . $jpegTail);
check('orientation 9 (invalid): dropped', is_string($o9) && !str_contains($o9, "Exif\0\0"));

// Progressive JPEG: an APP/COM block between two scans is removed as well (allowed by the standard)
$prog = (string)file_get_contents("$dir/geo-prog.jpg");
$sos = [];
for ($i = strpos($prog, "\xFF\xDA"); $i !== false; $i = strpos($prog, "\xFF\xDA", $i + 2)) {
	$sos[] = $i;
}
check('geo-prog.jpg: has several scans (calibration)', count($sos) >= 2, (string)count($sos));
if (count($sos) >= 2) {
	$inj = substr($prog, 0, $sos[1]) . "\xFF\xE1" . pack('n', 2 + 14) . "Exif\0\0GPSInner" . "\xFF\xFE" . pack('n', 2 + 9) . 'ComInner!' . substr($prog, $sos[1]);
	$o = ImageMeta::strip($inj);
	check('progressive: blocks between scans removed', is_string($o) && !str_contains($o, 'GPSInner') && !str_contains($o, 'ComInner'));
}

// PNG: chunks after IDAT and after IEND, unknown ancillary chunks; chunk data and CRC checked
$png = (string)file_get_contents("$dir/geo.png");
$chunk = fn (string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
$iend = strrpos($png, 'IEND') - 4;
$late = substr($png, 0, $iend) . $chunk('tEXt', "GPS\0late") . $chunk('zzZz', 'GPS private chunk') . substr($png, $iend) . 'GPS after IEND';
$o = ImageMeta::strip($late);
check('png: text after IDAT, unknown chunk and data after IEND removed', is_string($o) && !str_contains($o, 'GPS') && str_ends_with($o, "IEND\xAE\x42\x60\x82"));
$bad = substr($png, 0, 33) . $chunk('ZZZZ', 'critical unknown') . substr($png, 33);
eq('png: unknown critical chunk: not cleaned (withheld)', null, ImageMeta::strip($bad));
$crc = $png;
$crc[30] = chr(ord($crc[30]) ^ 1);   // inside IHDR: CRC no longer matches
eq('png: wrong CRC: not cleaned', null, ImageMeta::strip($crc));

// WebP: VP8X flags for EXIF/XMP follow what is left; RIFF size right
foreach (['geo.webp', 'geo-lossless.webp'] as $f) {
	$o = (string)ImageMeta::strip((string)file_get_contents("$dir/$f"));
	eq("$f: RIFF size", strlen($o) - 8, unpack('V', substr($o, 4, 4))[1]);
	$vp8x = strpos($o, 'VP8X');
	check("$f: VP8X: XMP flag off", $vp8x !== false && (ord($o[$vp8x + 8]) & 0x04) === 0);
	check("$f: VP8X: EXIF flag matches the minimal Exif", $vp8x !== false && ((ord($o[$vp8x + 8]) & 0x08) !== 0) === str_contains($o, 'EXIF'));
}

// GIF: comment and foreign application blocks removed, animation loop block kept
$gif = (string)file_get_contents("$dir/geo.gif");
$gctSize = (ord($gif[10]) & 0x80) ? 3 * (2 << (ord($gif[10]) & 7)) : 0;
$pos = 13 + $gctSize;
$loop = "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";
$com = "\x21\xFE\x08GPS-note\x00";
$g2 = substr($gif, 0, $pos) . $loop . $com . substr($gif, $pos);
$o = ImageMeta::strip($g2);
check('gif: comment removed, NETSCAPE loop kept', is_string($o) && !str_contains($o, 'GPS') && str_contains($o, $loop));

// ---- damaged and crafted files: null or clean, never an error, never the data ----
foreach (['geo.jpg', 'geo.png', 'geo.webp', 'geo.gif'] as $f) {
	$orig = (string)file_get_contents("$dir/$f");
	foreach ([1, 2, 7, 20, 100, (int)(strlen($orig) / 2)] as $cut) {
		$o = ImageMeta::strip(substr($orig, 0, $cut));
		check("$f: cut at $cut: null or clean", $o === null || $leak($o) === null);
	}
	mt_srand(20261225 + strlen($f));
	$bad = 0;
	$errs = 0;
	for ($k = 0; $k < 400; $k++) {
		$m = $orig;
		for ($j = 0, $flips = mt_rand(1, 4); $j < $flips; $j++) {
			$p = mt_rand(0, strlen($m) - 1);
			$m[$p] = chr(mt_rand(0, 255));
		}
		try {
			$o = ImageMeta::strip($m);
		} catch (\Throwable $e) {
			$errs++;
			continue;
		}
		// a flipped byte may break a needle in the input; the output may only contain what the input had outside
		// metadata, so check against needles that are still whole in the input
		if ($o !== null && $leak($o) !== null && str_contains($m, (string)$leak($o))) {
			$bad++;
		}
	}
	eq("$f: 400 damaged copies: no error", 0, $errs);
	eq("$f: 400 damaged copies: no data left in any output", 0, $bad);
}
// a kept segment whose length is made longer to carry a dropped block along: refused by its own structure
$clean = (string)ImageMeta::strip((string)file_get_contents("$dir/geo.jpg"));
$app1 = "\xFF\xE1" . pack('n', 2 + 14) . "Exif\0\0GPSSwal!";
foreach (["\xFF\xC0" => 'SOF0', "\xFF\xDB" => 'DQT', "\xFF\xC4" => 'DHT'] as $mk2 => $nm) {
	$p = strpos($clean, $mk2);
	$len = unpack('n', substr($clean, $p + 2, 2))[1];
	$sw = substr($clean, 0, $p + 2) . pack('n', $len + strlen($app1)) . substr($clean, $p + 4, $len - 2) . $app1 . substr($clean, $p + 2 + $len);
	$o = ImageMeta::strip($sw);
	check("$nm made longer over an Exif block: null", $o === null, $o === null ? '' : 'cleaned: ' . (str_contains($o, 'GPSSwal') ? 'with the block' : 'without'));
}
eq('not an image: null', null, ImageMeta::strip("%PDF-1.7\n"));
eq('JPEG with a segment longer than the file: null', null, ImageMeta::strip("\xFF\xD8\xFF\xE1\xFF\xFFExif"));
eq('JPEG without EOI: null', null, ImageMeta::strip(substr((string)ImageMeta::strip((string)file_get_contents("$dir/geo.jpg")), 0, -2)));
eq('JPEG with an unknown marker: null', null, ImageMeta::strip("\xFF\xD8\xFF\x02\x00\x04ab" . substr((string)file_get_contents("$dir/geo.jpg"), 2)));

array_map('unlink', glob("$tmp/*") ?: []);
@rmdir($tmp);
echo "image unit: $n checks, $fail failed" . ($haveIdentify ? '' : ' (no identify: pixel checks skipped)') . ($haveExiftool ? '' : ' (no exiftool: tag checks skipped)') . "\n";
exit($fail ? 1 : 0);
