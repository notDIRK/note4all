<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * What an uploaded attachment is (0.5 C4, D-c7c), from its first bytes, not from what the browser says: pure
 * functions, no file access (NoteWriter writes the attachment).
 *
 * - The type (MIME, Joplin's file_extension) comes from the bytes (magic numbers); the file name only tells apart
 *   formats with the same bytes (a ZIP: docx/xlsx/odt/…; plain text: md/csv/json/…). A name never makes a file an
 *   image or a PDF.
 * - HTML and SVG (also XHTML, and text that a browser would sniff as HTML: the WHATWG "HTML" patterns) are refused,
 *   by name and by bytes: they can carry program code (mockup up2: tip "save as PDF"). The online view serves
 *   attachments with `Content-Disposition: attachment` and a sandbox CSP anyway; Joplin apps open them too, though.
 */
final class Upload {
	/** Largest attachment (bytes): 20 MiB (mockup point 9), = ImageMeta::MAX_CLEAN. */
	public const MAX = 20 * 1024 * 1024;
	/** Bytes kind() looks at. */
	public const HEAD = 1024;

	private const REFUSE_EXT = ['html' => 'html', 'htm' => 'html', 'xhtml' => 'html', 'xht' => 'html', 'shtml' => 'html', 'mht' => 'html',
		'mhtml' => 'html', 'hta' => 'html', 'svg' => 'svg', 'svgz' => 'svg'];
	/** Formats inside a ZIP container, by extension. */
	private const ZIP_EXT = ['docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
		'odp' => 'application/vnd.oasis.opendocument.presentation', 'odg' => 'application/vnd.oasis.opendocument.graphics',
		'epub' => 'application/epub+zip', 'zip' => 'application/zip'];
	/** Formats in an OLE compound file (old Office, Outlook), by extension. */
	private const OLE_EXT = ['doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel', 'ppt' => 'application/vnd.ms-powerpoint',
		'msg' => 'application/vnd.ms-outlook'];
	/** Plain text formats, by extension. */
	private const TEXT_EXT = ['txt' => 'text/plain', 'md' => 'text/markdown', 'markdown' => 'text/markdown', 'csv' => 'text/csv',
		'tsv' => 'text/tab-separated-values', 'json' => 'application/json', 'log' => 'text/plain', 'ics' => 'text/calendar',
		'vcf' => 'text/vcard', 'eml' => 'message/rfc822', 'gpx' => 'application/gpx+xml', 'kml' => 'application/vnd.google-earth.kml+xml'];
	/** Start of text a browser sniffs as HTML (WHATWG MIME sniffing, "identifying a resource with an unknown MIME type"). */
	private const HTML_START = ['<!doctype html', '<html', '<head', '<script', '<iframe', '<h1', '<div', '<font', '<table', '<a', '<style',
		'<title', '<b', '<body', '<br', '<p', '<!--', '<object', '<embed', '<meta', '<link', '<base', '<form', '<img', '<svg', '<math'];

	/** A file name without path, control characters and brackets of markup; at most 200 bytes, the extension kept. */
	public static function name(string $s): string {
		if (!mb_check_encoding($s, 'UTF-8')) {
			$s = mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
		}
		$s = str_replace('\\', '/', $s);
		$s = substr($s, (int)strrpos('/' . $s, '/'));
		$s = (string)preg_replace('/[\x00-\x1F\x7F<>]+/u', ' ', $s);
		$s = trim((string)preg_replace('/ {2,}/', ' ', $s), " .\t");
		if ($s === '') {
			return 'file';
		}
		if (strlen($s) > 200) {
			$dot = strrpos($s, '.');
			$ext = $dot !== false && strlen($s) - $dot <= 17 ? substr($s, $dot) : '';
			$s = mb_strcut($s, 0, 200 - strlen($ext), 'UTF-8') . $ext;
		}
		return $s;
	}

	/** The lower case extension of a name, if it is a short one of letters and digits, else ''. */
	public static function ext(string $name): string {
		$dot = strrpos($name, '.');
		$e = $dot === false ? '' : strtolower(substr($name, $dot + 1));
		return preg_match('/^[a-z0-9]{1,16}\z/', $e) ? $e : '';
	}

	/**
	 * What the file is: ['mime', 'ext' (Joplin's file_extension), 'image' (shown as a picture: `![]()`)], or
	 * ['refuse' => 'html'|'svg'].
	 * @return array{mime?: string, ext?: string, image?: bool, refuse?: string}
	 */
	public static function kind(string $head, string $name): array {
		$ext = self::ext($name);
		if (isset(self::REFUSE_EXT[$ext])) {
			return ['refuse' => self::REFUSE_EXT[$ext]];
		}
		$h = substr($head, 0, self::HEAD);
		$img = fn (string $mime, string $e) => ['mime' => $mime, 'ext' => $e, 'image' => true];
		$file = fn (string $mime, string $e) => ['mime' => $mime, 'ext' => $e, 'image' => false];
		$ftyp = strlen($h) >= 12 && substr($h, 4, 4) === 'ftyp' ? substr($h, 8, 4) : '';
		return match (true) {
			str_starts_with($h, "\xFF\xD8\xFF") => $img('image/jpeg', 'jpg'),
			str_starts_with($h, "\x89PNG\r\n\x1A\n") => $img('image/png', 'png'),
			str_starts_with($h, 'GIF87a') || str_starts_with($h, 'GIF89a') => $img('image/gif', 'gif'),
			str_starts_with($h, 'RIFF') && substr($h, 8, 4) === 'WEBP' => $img('image/webp', 'webp'),
			str_starts_with($h, 'BM') && strlen($h) >= 26 && substr($h, 6, 4) === "\0\0\0\0" => $img('image/bmp', 'bmp'),
			in_array(substr($h, 0, 4), ["II\x2A\x00", "MM\x00\x2A"], true) => $img('image/tiff', 'tif'),
			in_array($ftyp, ['heic', 'heix', 'hevc', 'heim', 'heis', 'mif1', 'msf1'], true) => $img('image/heic', 'heic'),
			in_array($ftyp, ['avif', 'avis'], true) => $img('image/avif', 'avif'),
			str_starts_with($h, '%PDF-') => $file('application/pdf', 'pdf'),
			$ftyp === 'qt  ' => $file('video/quicktime', 'mov'),
			in_array($ftyp, ['M4A ', 'M4B '], true) => $file('audio/mp4', 'm4a'),
			$ftyp !== '' => $file('video/mp4', $ext === 'm4v' ? 'm4v' : 'mp4'),
			str_starts_with($h, "\x1A\x45\xDF\xA3") => $file($ext === 'mkv' ? 'video/x-matroska' : 'video/webm', $ext === 'mkv' ? 'mkv' : 'webm'),
			str_starts_with($h, 'RIFF') && substr($h, 8, 4) === 'WAVE' => $file('audio/wav', 'wav'),
			str_starts_with($h, 'RIFF') && substr($h, 8, 4) === 'AVI ' => $file('video/x-msvideo', 'avi'),
			str_starts_with($h, 'OggS') => $file('audio/ogg', $ext === 'opus' ? 'opus' : 'ogg'),
			str_starts_with($h, 'fLaC') => $file('audio/flac', 'flac'),
			str_starts_with($h, 'ID3') || (strlen($h) > 1 && $h[0] === "\xFF" && (ord($h[1]) & 0xE0) === 0xE0) => $file('audio/mpeg', 'mp3'),
			str_starts_with($h, "PK\x03\x04") => $file(self::ZIP_EXT[$ext] ?? 'application/zip', isset(self::ZIP_EXT[$ext]) ? $ext : 'zip'),
			str_starts_with($h, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") => $file(self::OLE_EXT[$ext] ?? 'application/octet-stream', isset(self::OLE_EXT[$ext]) ? $ext : 'bin'),
			str_starts_with($h, "7z\xBC\xAF\x27\x1C") => $file('application/x-7z-compressed', '7z'),
			str_starts_with($h, "\x1F\x8B") => $file('application/gzip', $ext === 'tgz' ? 'tgz' : 'gz'),
			str_starts_with($h, '{\\rtf') => $file('application/rtf', 'rtf'),
			default => self::text($h, $ext),
		};
	}

	/** Extensions the operating system runs when opened: such a binary file is stored as .bin (the name stays). */
	private const RUNS = ['exe', 'com', 'bat', 'cmd', 'scr', 'pif', 'cpl', 'msi', 'msp', 'dll', 'lnk', 'url', 'reg', 'hta', 'jar', 'js', 'jse',
		'vbs', 'vbe', 'wsf', 'wsh', 'ps1', 'psm1', 'sh', 'command', 'app', 'desktop', 'appimage', 'run', 'deb', 'rpm', 'pkg', 'dmg', 'xml', 'html', 'svg'];

	/** Text (no NUL byte, valid UTF-8 apart from a cut last character) unless it starts like HTML/SVG; else binary. */
	private static function text(string $h, string $ext): array {
		if (str_contains($h, "\0")) {
			// Joplin opens an attachment by its file_extension: never one that runs a program or script (critic 0.5 L2)
			return ['mime' => 'application/octet-stream', 'ext' => $ext !== '' && !in_array($ext, self::RUNS, true) ? $ext : 'bin', 'image' => false];
		}
		$t = strtolower(ltrim(str_starts_with($h, "\xEF\xBB\xBF") ? substr($h, 3) : $h, " \t\r\n\x0C"));
		if (str_starts_with($t, '<?xml')) {
			if (preg_match('/<svg[\s>\/]/', $t)) {
				return ['refuse' => 'svg'];
			}
			if (preg_match('/<(!doctype\s+html|html)[\s>]/', $t)) {
				return ['refuse' => 'html'];
			}
		}
		foreach (self::HTML_START as $p) {
			if (str_starts_with($t, $p)) {
				$next = substr($t, strlen($p), 1);
				if ($p === '<!--' || $next === '' || $next === '>' || $next === ' ' || $next === "\t" || $next === "\n" || $next === "\r" || $next === '/' || $next === "\x0C") {
					return ['refuse' => $p === '<svg' ? 'svg' : 'html'];
				}
			}
		}
		$mime = self::TEXT_EXT[$ext] ?? 'text/plain';
		return ['mime' => $mime, 'ext' => isset(self::TEXT_EXT[$ext]) ? $ext : 'txt', 'image' => false];
	}
}
