<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Location and photo data out of images on shared links (0.5): a link whose owner has not switched on "Share
 * location data" gets a cleaned copy of every image, made while it is sent; the file in the sync folder is never
 * changed. Pure PHP, no re-encoding: the picture's coded data are copied byte for byte, only metadata blocks are left
 * out (an allowlist per format: whatever is not known to be picture data is dropped).
 *
 * - JPEG: kept are the frame, tables, scans, restart intervals, JFIF (APP0 without thumbnail), the ICC profile
 *   (APP2 ICC_PROFILE) and Adobe's colour block (APP14); dropped are Exif (APP1, with GPS, camera, times, thumbnail),
 *   XMP (APP1), IPTC/Photoshop (APP13), MPF and FlashPix (APP2), all other APPn and comments, also between the scans of
 *   a progressive JPEG, and anything after the end of the picture (phone cameras put extra pictures with their own
 *   Exif there). Kept segments are checked against their own structure, so a damaged length cannot carry a dropped
 *   block along.
 * - PNG: critical chunks and the known picture chunks (colour, transparency, gamma, ICC, physical size, APNG frames)
 *   with a correct CRC; dropped: tEXt/zTXt/iTXt (XMP), eXIf, tIME and every unknown ancillary chunk; nothing after IEND.
 * - WebP: VP8/VP8L/VP8X/ALPH/ANIM/ANMF (frames rebuilt from their picture chunks)/ICCP; dropped: EXIF, XMP, unknown;
 *   VP8X flags and the RIFF size follow.
 * - GIF: image blocks, graphic control, plain text and the animation loop (NETSCAPE2.0/ANIMEXTS1.0); dropped:
 *   comments and every other application block (XMP).
 * - The orientation (Exif tag 0x0112, 2..8) is kept in a minimal Exif block of its own (JPEG APP1, PNG eXIf, WebP
 *   EXIF), so a phone photo is not shown on its side; nothing else of the Exif.
 *
 * Anything that does not parse cleanly gives null: the caller withholds the file then (fail closed, never the
 * original). Image formats that can carry location data but are not cleaned here (TIFF and camera raw files based on
 * it, HEIC/HEIF, AVIF, JPEG XL, JPEG 2000, unknown image types) are withheld (classify); so are videos (0.5: MP4, MOV,
 * 3GP and other ISO media files, also M4A audio, Matroska/WebM, AVI, anything declared video/*): phones write the place
 * into them. Everything else, PDFs above all (a signed PDF must stay byte for byte), is passed on unchanged.
 */
final class ImageMeta {
	public const CLEAN = 'clean';
	public const KEEP = 'keep';
	public const WITHHOLD = 'withhold';
	/**
	 * Larger images are not read into memory to be cleaned: withheld (unless the link shares location data). 20 MiB =
	 * the attachment limit of uploads; a public link request holds the image about twice (critic 0.5: memory).
	 */
	public const MAX_CLEAN = 20 * 1024 * 1024;
	/** Bytes classify() needs. */
	public const HEAD = 64;
	/** Version of strip(): part of the key of cached cleaned copies (ShareCache). Raise it with every change of strip(). */
	public const CLEANER = '1';

	/** Declared image types without location data that are passed on as they are (BMP has none, SVG/ICO are no photos). */
	private const PLAIN_IMAGE_TYPES = ['image/bmp', 'image/x-ms-bmp', 'image/svg+xml', 'image/x-icon', 'image/vnd.microsoft.icon'];
	private const PNG_KEEP = ['IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'sBIT', 'bKGD', 'pHYs', 'hIST',
		'sPLT', 'acTL', 'fcTL', 'fdAT', 'cICP', 'mDCV', 'cLLI', 'mDCv', 'cLLi'];

	/** What a shared link does with a file, from its first bytes (HEAD) and, only if they say nothing, its declared type. */
	public static function classify(string $head, string $mime): string {
		if (str_starts_with($head, "\xFF\xD8\xFF") || str_starts_with($head, "\x89PNG\r\n\x1A\n")
			|| (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP')
			|| str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
			return self::CLEAN;
		}
		if (in_array(substr($head, 0, 4), ["II\x2A\x00", "MM\x00\x2A", "II\x2B\x00", "MM\x00\x2B", 'IIRO', 'IIRS', "IIU\x00"], true)
			|| str_starts_with($head, 'FUJIFILMCCD-RAW') || str_starts_with($head, "\xFF\x0A")
			|| str_starts_with($head, "\x00\x00\x00\x0CJXL \x0D\x0A\x87\x0A") || str_starts_with($head, "\x00\x00\x00\x0CjP  \x0D\x0A\x87\x0A")
			|| str_starts_with($head, "\xFF\x4F\xFF\x51")) {
			return self::WITHHOLD;
		}
		if (strlen($head) >= 16 && substr($head, 4, 4) === 'ftyp') {
			// ISO base media: still images (HEIF/HEIC, AVIF, MIAF, Canon CR3) and videos alike (MP4, MOV, 3GP; also M4A
			// audio): QuickTime/MP4 metadata with the place, not cleaned here
			return self::WITHHOLD;
		}
		// Videos without ftyp (old QuickTime: an atom first), Matroska/WebM (EBML), AVI (0.5: they carry the place too)
		if ((strlen($head) >= 8 && in_array(substr($head, 4, 4), ['moov', 'mdat', 'wide', 'free', 'skip', 'pnot'], true))
			|| str_starts_with($head, "\x1A\x45\xDF\xA3") || (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'AVI ')) {
			return self::WITHHOLD;
		}
		if (str_starts_with($head, '%PDF-')) {
			return self::KEEP;
		}
		$mime = strtolower(trim(explode(';', $mime)[0]));
		if (str_starts_with($mime, 'video/')) {
			return self::WITHHOLD;
		}
		return str_starts_with($mime, 'image/') && !in_array($mime, self::PLAIN_IMAGE_TYPES, true) ? self::WITHHOLD : self::KEEP;
	}

	/** The image without location and photo data, or null if it is none of JPEG/PNG/WebP/GIF or does not parse cleanly. */
	public static function strip(string $data): ?string {
		try {
			if (str_starts_with($data, "\xFF\xD8\xFF")) {
				return self::jpeg($data);
			}
			if (str_starts_with($data, "\x89PNG\r\n\x1A\n")) {
				return self::png($data);
			}
			if (str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP') {
				return self::webp($data);
			}
			if (str_starts_with($data, 'GIF87a') || str_starts_with($data, 'GIF89a')) {
				return self::gif($data);
			}
		} catch (\ValueError|\TypeError $e) {
			return null;
		}
		return null;
	}

	// ---- JPEG ----

	private static function jpeg(string $d): ?string {
		$n = strlen($d);
		$out = "\xFF\xD8";
		$i = 2;
		$orientation = 0;
		$exifAt = null;
		$frame = false;
		while (true) {
			// fill bytes (0xFF) before a marker are allowed
			if ($i >= $n || $d[$i] !== "\xFF") {
				return null;
			}
			while ($i < $n && $d[$i] === "\xFF") {
				$i++;
			}
			if ($i >= $n) {
				return null;
			}
			$m = ord($d[$i]);
			$i++;
			if ($m === 0xD9) {   // EOI: the end; whatever follows is dropped
				return $frame ? $out . "\xFF\xD9" : null;
			}
			if ($m === 0xD8 || $m === 0x00 || ($m >= 0xD0 && $m <= 0xD7) || $m === 0x01) {
				return null;   // SOI again, stuffing or RST outside a scan, TEM: not a valid stream here
			}
			if ($i + 2 > $n) {
				return null;
			}
			$len = unpack('n', substr($d, $i, 2))[1];
			if ($len < 2 || $i + $len > $n) {
				return null;
			}
			$seg = substr($d, $i + 2, $len - 2);
			$i += $len;
			$whole = "\xFF" . chr($m) . pack('n', $len) . $seg;
			if ($m >= 0xE0 && $m <= 0xEF) {   // APPn
				if ($m === 0xE0 && str_starts_with($seg, "JFIF\0") && strlen($seg) >= 14) {
					// JFIF without its thumbnail
					$out .= "\xFF\xE0" . pack('n', 2 + 14) . substr($seg, 0, 12) . "\0\0";
				} elseif ($m === 0xE2 && str_starts_with($seg, "ICC_PROFILE\0") && strlen($seg) > 14) {
					$out .= $whole;
				} elseif ($m === 0xEE && str_starts_with($seg, 'Adobe') && strlen($seg) === 12) {
					$out .= $whole;
				} elseif ($m === 0xE1 && str_starts_with($seg, "Exif\0\0")) {
					$o = self::tiffOrientation(substr($seg, 6));
					if ($o > 1 && $orientation === 0) {
						$orientation = $o;
						$exifAt = strlen($out);
					}
				}
				continue;
			}
			if ($m === 0xFE) {   // COM
				continue;
			}
			if (!self::jpegSegmentValid($m, $seg)) {
				return null;
			}
			$out .= $whole;
			if (in_array($m, [0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF], true)) {
				$frame = true;
			}
			if ($m === 0xDA) {   // SOS: entropy-coded data up to the next marker that is not stuffing or RST
				if (!$frame) {
					return null;
				}
				$start = $i;
				while (true) {
					$p = strpos($d, "\xFF", $i);
					if ($p === false || $p + 1 >= $n) {
						return null;
					}
					$next = ord($d[$p + 1]);
					if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7) || $next === 0xFF) {
						$i = $p + ($next === 0xFF ? 1 : 2);
						continue;
					}
					$i = $p;
					break;
				}
				$out .= substr($d, $start, $i - $start);
			}
			if ($exifAt !== null && $orientation > 1) {
				$min = self::minimalTiff($orientation);
				$out = substr($out, 0, $exifAt) . "\xFF\xE1" . pack('n', 2 + 6 + strlen($min)) . "Exif\0\0" . $min . substr($out, $exifAt);
				$exifAt = null;
			}
		}
	}

	/** Segments kept in a JPEG must have exactly the structure of their kind (so no dropped block hides in one). */
	private static function jpegSegmentValid(int $m, string $s): bool {
		$l = strlen($s);
		switch (true) {
			case in_array($m, [0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF], true):   // SOFn
				return $l >= 6 && $l === 6 + 3 * ord($s[5]) && ord($s[5]) >= 1;
			case $m === 0xC4:   // DHT: tables of 1 + 16 counts + the values
				for ($p = 0; $p < $l;) {
					if ($p + 17 > $l || (ord($s[$p]) >> 4) > 1 || (ord($s[$p]) & 0x0F) > 3) {
						return false;
					}
					$sum = array_sum(array_values(unpack('C16', substr($s, $p + 1, 16))));
					$p += 17 + $sum;
				}
				return $l > 0 && $p === $l;
			case $m === 0xDB:   // DQT: tables of 1 + 64 (8 bit) or 128 (16 bit) bytes
				for ($p = 0; $p < $l;) {
					$pq = ord($s[$p]) >> 4;
					if ($pq > 1 || (ord($s[$p]) & 0x0F) > 3) {
						return false;
					}
					$p += 1 + ($pq ? 128 : 64);
				}
				return $l > 0 && $p === $l;
			case $m === 0xCC:   // DAC: pairs
				return $l > 0 && $l % 2 === 0;
			case $m === 0xDD:   // DRI
				return $l === 2;
			case $m === 0xDC:   // DNL
				return $l === 2;
			case $m === 0xDA:   // SOS
				return $l >= 4 && $l === 4 + 2 * ord($s[0]) && ord($s[0]) >= 1 && ord($s[0]) <= 4;
			default:
				return false;   // DHP, EXP, JPG extensions, unknown: not kept, and not dropped silently either
		}
	}

	// ---- PNG ----

	private static function png(string $d): ?string {
		$n = strlen($d);
		$out = substr($d, 0, 8);
		$i = 8;
		$orientation = 0;
		$exifDone = false;
		$first = true;
		while (true) {
			if ($i + 12 > $n) {
				return null;
			}
			$len = unpack('N', substr($d, $i, 4))[1];
			$type = substr($d, $i + 4, 4);
			if ($len > 0x7FFFFFFF || $i + 12 + $len > $n || !preg_match('/^[A-Za-z]{4}\z/', $type)) {
				return null;
			}
			$data = substr($d, $i + 8, $len);
			if (unpack('N', substr($d, $i + 8 + $len, 4))[1] !== crc32($type . $data)) {
				return null;
			}
			$whole = substr($d, $i, 12 + $len);
			$i += 12 + $len;
			if ($first && $type !== 'IHDR') {
				return null;
			}
			$first = false;
			if ($type === 'eXIf') {
				$o = self::tiffOrientation($data);
				$orientation = $orientation ?: $o;
				continue;
			}
			if (in_array($type, self::PNG_KEEP, true)) {
				if (!$exifDone && in_array($type, ['IDAT', 'IEND', 'fdAT'], true)) {
					// eXIf must come before the image data: written before the first IDAT (if a later one had it, too)
					$exifDone = true;
					$orientation = $orientation ?: self::laterPngOrientation($d, $i);
					if ($orientation > 1) {
						$min = self::minimalTiff($orientation);
						$out .= pack('N', strlen($min)) . 'eXIf' . $min . pack('N', crc32('eXIf' . $min));
					}
				}
				$out .= $whole;
				if ($type === 'IEND') {
					return $out;
				}
				continue;
			}
			if (ctype_upper($type[0])) {
				return null;   // an unknown critical chunk: the picture cannot be shown without it
			}
		}
	}

	/** Orientation of an eXIf chunk after the first IDAT (not allowed, but written by some tools). */
	private static function laterPngOrientation(string $d, int $i): int {
		$p = strpos($d, 'eXIf', $i);
		if ($p === false || $p < 4) {
			return 0;
		}
		$len = unpack('N', substr($d, $p - 4, 4))[1];
		return self::tiffOrientation(substr($d, $p + 4, min($len, 65536)));
	}

	// ---- WebP ----

	private static function webp(string $d): ?string {
		if (strlen($d) < 20) {
			return null;
		}
		// the RIFF size says where the file ends; anything after it is dropped
		$n = 8 + unpack('V', substr($d, 4, 4))[1];
		if ($n > strlen($d) || $n < 20) {
			return null;
		}
		$chunks = self::riffChunks($d, 12, $n);
		if ($chunks === null || $chunks === []) {
			return null;
		}
		$orientation = 0;
		$body = '';
		$vp8x = null;
		$picture = false;
		foreach ($chunks as [$t, $data]) {
			switch ($t) {
				case 'VP8X':
					if (strlen($data) !== 10 || $vp8x !== null || $body !== '') {
						return null;
					}
					$vp8x = $data;
					break;
				case 'EXIF':
					$orientation = $orientation ?: self::tiffOrientation(str_starts_with($data, "Exif\0\0") ? substr($data, 6) : $data);
					break;
				case 'VP8 ':
				case 'VP8L':
					$picture = true;
					$body .= self::riffChunk($t, $data);
					break;
				case 'ALPH':
				case 'ANIM':
				case 'ICCP':
					$body .= self::riffChunk($t, $data);
					break;
				case 'ANMF':
					if (strlen($data) < 16) {
						return null;
					}
					$sub = self::riffChunks($data, 16, strlen($data));
					if ($sub === null) {
						return null;
					}
					$frame = substr($data, 0, 16);
					foreach ($sub as [$st, $sd]) {
						if (in_array($st, ['ALPH', 'VP8 ', 'VP8L'], true)) {
							$frame .= self::riffChunk($st, $sd);
							$picture = $picture || $st !== 'ALPH';
						}
					}
					$body .= self::riffChunk('ANMF', $frame);
					break;
				default:
					break;   // XMP and unknown chunks are dropped
			}
		}
		if (!$picture) {
			return null;
		}
		if ($vp8x !== null) {
			$flags = ord($vp8x[0]) & ~0x0C;
			if ($orientation > 1) {
				$flags |= 0x08;
				$body .= self::riffChunk('EXIF', self::minimalTiff($orientation));
			}
			$body = self::riffChunk('VP8X', chr($flags) . substr($vp8x, 1)) . $body;
		}
		return 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
	}

	/** @return list<array{0: string, 1: string}>|null chunks of a RIFF body from $i to $end (sizes padded to even) */
	private static function riffChunks(string $d, int $i, int $end): ?array {
		$out = [];
		while ($i < $end) {
			if ($i + 8 > $end) {
				return null;
			}
			$t = substr($d, $i, 4);
			$len = unpack('V', substr($d, $i + 4, 4))[1];
			if (!preg_match('/^[A-Za-z0-9 ]{4}\z/', $t) || $i + 8 + $len > $end) {
				return null;
			}
			$out[] = [$t, substr($d, $i + 8, $len)];
			$i += 8 + $len + ($len % 2);
		}
		return $i <= $end + 1 ? $out : null;
	}

	private static function riffChunk(string $t, string $data): string {
		return $t . pack('V', strlen($data)) . $data . (strlen($data) % 2 ? "\0" : '');
	}

	// ---- GIF ----

	private static function gif(string $d): ?string {
		$n = strlen($d);
		if ($n < 13) {
			return null;
		}
		$i = 13;
		$flags = ord($d[10]);
		if ($flags & 0x80) {
			$i += 3 * (2 << ($flags & 7));
		}
		if ($i > $n) {
			return null;
		}
		$out = substr($d, 0, $i);
		$image = false;
		while (true) {
			if ($i >= $n) {
				return null;
			}
			$b = ord($d[$i]);
			if ($b === 0x3B) {
				return $image ? $out . "\x3B" : null;
			}
			if ($b === 0x2C) {   // image: descriptor, local colour table, LZW minimum code size, sub-blocks
				if ($i + 10 > $n) {
					return null;
				}
				$f = ord($d[$i + 9]);
				$j = $i + 10 + (($f & 0x80) ? 3 * (2 << ($f & 7)) : 0) + 1;
				$end = self::gifBlocks($d, $j);
				if ($end === null) {
					return null;
				}
				$out .= substr($d, $i, $end - $i);
				$i = $end;
				$image = true;
				continue;
			}
			if ($b !== 0x21 || $i + 2 > $n) {
				return null;
			}
			$label = ord($d[$i + 1]);
			$end = self::gifBlocks($d, $i + 2);
			if ($end === null) {
				return null;
			}
			$keep = $label === 0xF9 || $label === 0x01
				|| ($label === 0xFF && in_array(substr($d, $i + 2, 12), ["\x0BNETSCAPE2.0", "\x0BANIMEXTS1.0"], true));
			if ($keep) {
				$out .= substr($d, $i, $end - $i);
			}
			$i = $end;
		}
	}

	/** End (after the terminator) of the sub-blocks starting at $i, or null. */
	private static function gifBlocks(string $d, int $i): ?int {
		$n = strlen($d);
		while (true) {
			if ($i >= $n) {
				return null;
			}
			$len = ord($d[$i]);
			$i += 1 + $len;
			if ($len === 0) {
				return $i;
			}
		}
	}

	// ---- Exif orientation ----

	/** Orientation (tag 0x0112 in IFD0) of TIFF/Exif data, 0 if none or not 1..8. */
	private static function tiffOrientation(string $t): int {
		if (strlen($t) < 14) {
			return 0;
		}
		$be = str_starts_with($t, "MM\x00\x2A");
		if (!$be && !str_starts_with($t, "II\x2A\x00")) {
			return 0;
		}
		$u16 = fn (int $p) => $p + 2 <= strlen($t) ? unpack($be ? 'n' : 'v', substr($t, $p, 2))[1] : -1;
		$u32 = fn (int $p) => $p + 4 <= strlen($t) ? unpack($be ? 'N' : 'V', substr($t, $p, 4))[1] : -1;
		$ifd = $u32(4);
		$count = $u16($ifd);
		if ($ifd < 8 || $count < 0) {
			return 0;
		}
		for ($k = 0; $k < min($count, 512); $k++) {
			$e = $ifd + 2 + 12 * $k;
			if ($u16($e) === 0x0112 && $u16($e + 2) === 3 && $u32($e + 4) === 1) {
				$o = $u16($e + 8);
				return $o >= 1 && $o <= 8 ? $o : 0;
			}
		}
		return 0;
	}

	/** TIFF data with one IFD of one entry: the orientation. */
	private static function minimalTiff(int $o): string {
		return "MM\x00\x2A" . pack('N', 8) . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('n', $o) . "\0\0" . pack('N', 0);
	}


	// ---- Photo data for the image info line (0.5 C4): capture time and place, read only ----

	/**
	 * Capture time ('YYYY-MM-DD HH:MM', as the camera wrote it, no time zone) and place (decimal degrees, south and west
	 * negative) from the Exif block of a JPEG (APP1), PNG (eXIf) or WebP (EXIF); [] if there is none or it does not
	 * parse cleanly. Reads at most the first $data bytes it is given (the caller passes the file's beginning).
	 * @return array{time?: string, lat?: float, lon?: float}
	 */
	public static function info(string $data): array {
		try {
			$tiff = self::exifBlock($data);
			return $tiff === null ? [] : self::readTiff($tiff);
		} catch (\ValueError|\TypeError $e) {
			return [];
		}
	}

	/** The TIFF structure of the Exif block, or null. */
	private static function exifBlock(string $d): ?string {
		$n = strlen($d);
		if (str_starts_with($d, "\xFF\xD8")) {
			for ($i = 2; $i + 4 <= $n;) {
				if ($d[$i] !== "\xFF") {
					return null;
				}
				$m = ord($d[$i + 1]);
				if ($m === 0xFF) {
					$i++;
					continue;
				}
				if ($m === 0xDA || $m === 0xD9) {
					return null; // the picture data start: no Exif before them
				}
				$len = unpack('n', substr($d, $i + 2, 2))[1];
				if ($len < 2 || $i + 2 + $len > $n) {
					return null;
				}
				if ($m === 0xE1 && substr($d, $i + 4, 6) === "Exif\0\0") {
					return substr($d, $i + 10, $len - 8);
				}
				$i += 2 + $len;
			}
			return null;
		}
		if (str_starts_with($d, "\x89PNG\r\n\x1A\n")) {
			for ($i = 8; $i + 12 <= $n;) {
				$len = unpack('N', substr($d, $i, 4))[1];
				$type = substr($d, $i + 4, 4);
				if ($len > $n - $i - 12) {
					return null;
				}
				if ($type === 'eXIf') {
					return substr($d, $i + 8, $len);
				}
				if ($type === 'IDAT' || $type === 'IEND') {
					return null;
				}
				$i += 12 + $len;
			}
			return null;
		}
		if (str_starts_with($d, 'RIFF') && substr($d, 8, 4) === 'WEBP') {
			for ($i = 12; $i + 8 <= $n;) {
				$len = unpack('V', substr($d, $i + 4, 4))[1];
				if ($len > $n - $i - 8) {
					return null;
				}
				if (substr($d, $i, 4) === 'EXIF') {
					$b = substr($d, $i + 8, $len);
					return str_starts_with($b, "Exif\0\0") ? substr($b, 6) : $b;
				}
				$i += 8 + $len + ($len & 1);
			}
		}
		return null;
	}

	/** Capture time and place from a TIFF structure (IFD0 -> Exif IFD 0x9003, GPS IFD 0x8825). */
	private static function readTiff(string $t): array {
		$le = substr($t, 0, 2) === 'II';
		if (!$le && substr($t, 0, 2) !== 'MM') {
			return [];
		}
		$u16 = fn (int $o) => $o + 2 <= strlen($t) ? unpack($le ? 'v' : 'n', substr($t, $o, 2))[1] : null;
		$u32 = fn (int $o) => $o + 4 <= strlen($t) ? unpack($le ? 'V' : 'N', substr($t, $o, 4))[1] : null;
		if ($u16(2) !== 42) {
			return [];
		}
		// entries of one IFD: tag => [type, count, value offset field position]
		$ifd = function (?int $o) use ($t, $u16, $u32): array {
			$out = [];
			$cnt = $o === null ? null : $u16($o);
			if ($cnt === null || $cnt > 1000 || $o + 2 + 12 * $cnt > strlen($t)) {
				return [];
			}
			for ($k = 0; $k < $cnt; $k++) {
				$e = $o + 2 + 12 * $k;
				$out[$u16($e)] = [$u16($e + 2), $u32($e + 4), $e + 8];
			}
			return $out;
		};
		// the bytes of an entry's value (inline if at most 4 bytes)
		$val = function (array $en, int $size) use ($t, $u32): ?string {
			[, $count, $pos] = $en;
			$bytes = $count * $size;
			if ($count < 1 || $bytes > 4096) {
				return null;
			}
			$at = $bytes <= 4 ? $pos : $u32($pos);
			return $at === null || $at + $bytes > strlen($t) ? null : substr($t, $at, $bytes);
		};
		$ifd0 = $ifd($u32(4));
		$out = [];
		if (isset($ifd0[0x8769])) {
			$exif = $ifd($u32($ifd0[0x8769][2]));
			$s = isset($exif[0x9003]) && $exif[0x9003][0] === 2 ? $val($exif[0x9003], 1) : null;
			if ($s !== null && preg_match('/^(\d{4}):(\d\d):(\d\d) (\d\d):(\d\d)/', $s, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])
				&& (int)$m[4] < 24 && (int)$m[5] < 60) {
				$out['time'] = "$m[1]-$m[2]-$m[3] $m[4]:$m[5]";
			}
		}
		if (isset($ifd0[0x8825])) {
			$gps = $ifd($u32($ifd0[0x8825][2]));
			$deg = function (int $tag) use ($gps, $val, $le): ?float {
				if (!isset($gps[$tag]) || $gps[$tag][0] !== 5 || $gps[$tag][1] !== 3) {
					return null;
				}
				$b = $val($gps[$tag], 8);
				if ($b === null) {
					return null;
				}
				$r = array_values(unpack($le ? 'V6' : 'N6', $b));
				if ($r[1] === 0 || $r[3] === 0 || $r[5] === 0) {
					return null;
				}
				return $r[0] / $r[1] + $r[2] / $r[3] / 60 + $r[4] / $r[5] / 3600;
			};
			$ref = fn (int $tag) => isset($gps[$tag]) && $gps[$tag][0] === 2 ? substr((string)$val($gps[$tag], 1), 0, 1) : '';
			$lat = $deg(2);
			$lon = $deg(4);
			$la = $ref(1);
			$lo = $ref(3);
			if ($lat !== null && $lon !== null && in_array($la, ['N', 'S'], true) && in_array($lo, ['E', 'W'], true) && $lat <= 90 && $lon <= 180) {
				$out['lat'] = round($la === 'S' ? -$lat : $lat, 6);
				$out['lon'] = round($lo === 'W' ? -$lon : $lon, 6);
			}
		}
		return $out;
	}

	/** The link to a map service at a place (osm, google, apple; ncmaps: the caller adds its Nextcloud address), or null. */
	public static function mapUrl(string $service, float $lat, float $lon, string $ncMaps = ''): ?string {
		if (!is_finite($lat) || !is_finite($lon) || abs($lat) > 90 || abs($lon) > 180) {
			return null;
		}
		$a = sprintf('%.5f', $lat);
		$o = sprintf('%.5f', $lon);
		return match ($service) {
			'google' => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode("$a,$o"),
			'apple' => 'https://maps.apple.com/?ll=' . rawurlencode("$a,$o") . '&q=' . rawurlencode("$a,$o"),
			'ncmaps' => $ncMaps === '' ? null : $ncMaps . 'openGeoLink/' . rawurlencode("geo:$a,$o"),
			default => "https://www.openstreetmap.org/?mlat=$a&mlon=$o#map=17/$a/$o",
		};
	}
}
