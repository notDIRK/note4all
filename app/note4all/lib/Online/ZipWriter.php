<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * A ZIP file written into a stream (0.5 D1 export): text entries deflated, attachments stored as they are (pictures
 * and PDFs gain little, but deflating keeps the ZIP readable everywhere) with a data descriptor, so that an attachment is copied in parts and never held
 * whole. UTF-8 names (flag 11). No ZIP64: the export refuses more than MAX bytes. Names are relative paths without
 * "..", "." or an empty part, and without a leading slash or backslash.
 */
final class ZipWriter {
	/** Largest ZIP (bytes); below 4 GiB, the limit of ZIP without ZIP64. */
	public const MAX = 2147483647;
	private array $central = [];
	private int $offset = 0;

	/** @param resource $out */
	public function __construct(private $out, private int $max = self::MAX) {
		$this->max = min($max, self::MAX);
	}

	public function addString(string $name, string $data): void {
		$this->checkName($name);
		$crc = (int)hexdec(hash('crc32b', $data));
		$deflated = (string)gzdeflate($data, 6);
		$this->entry($name, 8, $crc, strlen($deflated), strlen($data), 0);
		$this->write($deflated);
	}

	/** @param resource $in read to its end, in parts; deflated as a stream (a data descriptor after it: valid for deflated
	 * entries in every reader, unlike a stored one, e.g. Java's ZipInputStream; critic 0.5 L5) */
	public function addStream(string $name, $in): void {
		$this->checkName($name);
		$start = $this->offset;
		$this->entry($name, 8, 0, 0, 0, 8);
		$ctx = hash_init('crc32b');
		$z = deflate_init(ZLIB_ENCODING_RAW, ['level' => 6]);
		$size = 0;
		$csize = 0;
		while (!feof($in)) {
			$part = fread($in, 1048576);
			if ($part === false || $part === '') {
				break;
			}
			hash_update($ctx, $part);
			$size += strlen($part);
			$c = (string)deflate_add($z, $part, ZLIB_NO_FLUSH);
			$csize += strlen($c);
			$this->write($c);
		}
		$c = (string)deflate_add($z, '', ZLIB_FINISH);
		$csize += strlen($c);
		$this->write($c);
		$crc = (int)hexdec(hash_final($ctx));
		$this->write(pack('VVVV', 0x08074b50, $crc, $csize, $size));
		$this->central[count($this->central) - 1] = [$name, 8, $crc, $csize, $size, 8, $start];
	}

	/** Writes the central directory; returns the size of the whole ZIP. */
	public function finish(): int {
		$cdStart = $this->offset;
		foreach ($this->central as [$name, $method, $crc, $csize, $size, $flags, $at]) {
			$this->write(pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, $flags | 0x0800, $method, 0, 0x21, $crc, $csize, $size, strlen($name), 0, 0, 0, 0, 0, $at) . $name);
		}
		$n = count($this->central);
		$this->write(pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, $this->offset - $cdStart, $cdStart, 0));
		return $this->offset;
	}

	public function size(): int {
		return $this->offset;
	}

	private function entry(string $name, int $method, int $crc, int $csize, int $size, int $flags): void {
		$this->central[] = [$name, $method, $crc, $csize, $size, $flags, $this->offset];
		// time 00:00, date 1980-01-01 (0x21): the export carries the note times in its Front Matter
		$this->write(pack('VvvvvvVVVvv', 0x04034b50, 20, $flags | 0x0800, $method, 0, 0x21, $crc, $csize, $size, strlen($name), 0) . $name);
	}

	private function write(string $s): void {
		if ($this->offset + strlen($s) > $this->max) {
			throw new \LengthException('export too large');
		}
		fwrite($this->out, $s);
		$this->offset += strlen($s);
	}

	private function checkName(string $name): void {
		if ($name === '' || strlen($name) > 65535 || str_starts_with($name, '/') || str_contains($name, '\\') || !mb_check_encoding($name, 'UTF-8')
			|| preg_match('/[\x00-\x1F]/', $name)) {
			throw new \InvalidArgumentException('bad name');
		}
		foreach (explode('/', $name) as $part) {
			if ($part === '' || $part === '.' || $part === '..') {
				throw new \InvalidArgumentException('bad name');
			}
		}
	}
}
