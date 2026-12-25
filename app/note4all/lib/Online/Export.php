<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Export of notes (0.5 D1, D-c83; a test feature): the pure parts. Layout as Joplin's exporter "Markdown + Front
 * Matter" (@joplin/lib InteropService_Exporter_Md_frontmatter, measured with the terminal app 3.7.1 on 25.12.2026), so
 * that Joplin can read it back: one folder per notebook (sub-notebooks inside), one `<title>.md` per note, attachments
 * in `_resources/` at the top, links to attachments and to exported notes as relative paths. Front Matter: title,
 * updated, created (user times, "YYYY-MM-DD HH:MM:SSZ"), source, author, place (if set), due and `completed?` for
 * to-dos, tags. The "Nextcloud Notes" layout is the same without Front Matter (Notes reads plain .md files; folders
 * are its categories). Strings are written as YAML double-quoted scalars (JSON escapes, a subset of YAML 1.2).
 */
final class Export {
	private const RESERVED = '/^(con|prn|aux|nul|com[1-9]|lpt[1-9])(\..*)?\z/i';

	/** Joplin's time of a note as Front Matter writes it ('' if not set). */
	public static function time(string $iso): string {
		$ms = self::ms($iso);
		return $ms > 0 ? gmdate('Y-m-d H:i:s', intdiv($ms, 1000)) . 'Z' : '';
	}

	private static function ms(string $iso): int {
		if (preg_match('/^\d+\z/', $iso)) {
			return (int)$iso;
		}
		if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d):(\d\d)\.(\d{3})Z\z/', $iso, $m)) {
			return 0;
		}
		return gmmktime((int)$m[4], (int)$m[5], (int)$m[6], (int)$m[2], (int)$m[3], (int)$m[1]) * 1000 + (int)$m[7];
	}

	private static function str(string $s): string {
		return (string)json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	private static function num(string $v): string {
		return rtrim(rtrim(sprintf('%.8F', (float)$v), '0'), '.');
	}

	/** The Front Matter block of a note (props as SyncItem gives them), with a blank line after it. */
	public static function frontMatter(string $title, array $p, array $tags): string {
		$out = ['---', 'title: ' . self::str($title)];
		foreach (['updated' => 'user_updated_time', 'created' => 'user_created_time'] as $k => $f) {
			$t = self::time((string)($p[$f] ?? ''));
			if ($t === '') {
				$t = self::time((string)($p[str_replace('user_', '', $f)] ?? ''));
			}
			if ($t !== '') {
				$out[] = "$k: $t";
			}
		}
		if (($p['source_url'] ?? '') !== '') {
			$out[] = 'source: ' . self::str($p['source_url']);
		}
		if (($p['author'] ?? '') !== '') {
			$out[] = 'author: ' . self::str($p['author']);
		}
		if ((float)($p['latitude'] ?? 0) !== 0.0 || (float)($p['longitude'] ?? 0) !== 0.0) {
			$out[] = 'latitude: ' . self::num((string)$p['latitude']);
			$out[] = 'longitude: ' . self::num((string)$p['longitude']);
			$out[] = 'altitude: ' . self::num((string)($p['altitude'] ?? '0'));
		}
		if (($p['is_todo'] ?? '0') === '1') {
			if (($p['todo_due'] ?? '0') !== '0' && ($t = self::time((string)$p['todo_due'])) !== '') {
				$out[] = "due: $t";
			}
			$out[] = 'completed?: ' . (($p['todo_completed'] ?? '0') !== '0' ? 'yes' : 'no');
		}
		if ($tags !== []) {
			$out[] = 'tags:';
			foreach ($tags as $t) {
				$out[] = '  - ' . self::str($t);
			}
		}
		$out[] = '---';
		return implode("\n", $out) . "\n\n";
	}

	/** A file or folder name from a title: no path or control characters, not reserved, at most 100 characters. */
	public static function fileName(string $title, string $fallback): string {
		$s = (string)preg_replace('/[\/\\\\:*?"<>|\x00-\x1F\x7F]/u', '_', mb_check_encoding($title, 'UTF-8') ? $title : '');
		$s = trim($s, " .\t");
		if ($s === '') {
			return $fallback;
		}
		if (preg_match(self::RESERVED, $s)) {
			$s = '_' . $s;
		}
		return mb_substr($s, 0, 100);
	}

	/** A name not yet used in folder $dir (compared without case): "<base><ext>", else "<base>-1<ext>", … */
	public static function unique(array &$used, string $dir, string $base, string $ext): string {
		for ($i = 0; ; $i++) {
			$name = $base . ($i === 0 ? '' : '-' . $i) . $ext;
			$key = mb_strtolower($dir . $name);
			if (!isset($used[$key])) {
				$used[$key] = true;
				return $name;
			}
		}
	}

	/** Path $target (from the top of the export) as seen from folder $dir (from the top, ending in '/', or ''). */
	public static function relative(string $dir, string $target): string {
		$d = $dir === '' ? [] : explode('/', rtrim($dir, '/'));
		$t = explode('/', $target);
		while ($d !== [] && count($t) > 1 && $d[0] === $t[0]) {
			array_shift($d);
			array_shift($t);
		}
		return str_repeat('../', count($d)) . implode('/', $t);
	}

	/** Links `](:/id)` and `src=":/id"` to exported attachments and notes as relative, URL-encoded paths. */
	public static function links(string $body, string $dir, array $paths): string {
		$enc = fn (string $p) => implode('/', array_map('rawurlencode', explode('/', $p)));
		return (string)preg_replace_callback('/(\]\(|\bsrc=["\']):\/([0-9a-f]{32})/', function ($m) use ($paths, $dir, $enc) {
			return isset($paths[$m[2]]) ? $m[1] . $enc(self::relative($dir, $paths[$m[2]])) : $m[0];
		}, $body);
	}
}
