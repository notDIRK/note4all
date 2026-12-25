<?php

// Unit tests of "share by link" (0.3), pure parts, no Nextcloud needed (minimal stand-ins for the OCP types they name):
// token, expiry limit, password cookie, share scope (note / notebook with or without sub-notebooks / tag), link
// rewriting of the sanitizer, and the database schema (column and index lengths that fit SQLite, MySQL/MariaDB and
// PostgreSQL, values that fit the columns).
// Run: php tests/share/unit.php   (exit code 0 = all pass; prints only failures and the summary)
declare(strict_types=1);

namespace OCP\Security {
	interface ISecureRandom {
		public const CHAR_ALPHANUMERIC = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		public function generate(int $length, string $characters = ''): string;
	}
}
namespace OCP\DB {
	interface ISchemaWrapper {}
	class Types {
		public const BIGINT = 'bigint';
		public const INTEGER = 'integer';
		public const SMALLINT = 'smallint';
		public const STRING = 'string';
		public const TEXT = 'text';
		public const BOOLEAN = 'boolean';
	}
}
namespace OCP\Migration {
	interface IOutput {}
	abstract class SimpleMigrationStep {}
}

namespace {
	use OCA\Note4All\Migration\Version000300Date20261223000000;
	use OCA\Note4All\Migration\Version000500Date20261225000000;
	use OCA\Note4All\Online\Sanitizer;
	use OCA\Note4All\Online\ShareScope;
	use OCA\Note4All\Online\SyncItem;
	use OCA\Note4All\Service\Shares;

	$lib = __DIR__ . '/../../app/note4all/lib';
	foreach (['Online/SyncItem.php', 'Online/StackGuard.php', 'Online/HtmlNormalizer.php', 'Online/Sanitizer.php', 'Online/Marks.php',
		'Online/ShareScope.php', 'Service/Shares.php', 'Migration/Version000300Date20261223000000.php', 'Migration/Version000500Date20261225000000.php'] as $f) {
		require_once $lib . '/' . $f;
	}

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

	final class Rnd implements \OCP\Security\ISecureRandom {
		public function generate(int $length, string $characters = ''): string {
			$s = '';
			for ($i = 0; $i < $length; $i++) {
				$s .= $characters[random_int(0, strlen($characters) - 1)];
			}
			return $s;
		}
	}

	// ---- Token: 256 bit, URL-safe, only its hash is stored ----
	$t1 = Shares::newToken(new Rnd());
	$t2 = Shares::newToken(new Rnd());
	check('token: 43 characters of [A-Za-z0-9] (>= 256 bit)', (bool)preg_match('/^[A-Za-z0-9]{43}\z/', $t1), $t1);
	check('token: two tokens differ', $t1 !== $t2);
	check('token: 43 * log2(62) >= 256', 43 * log(62, 2) >= 256);
	eq('token: valid one accepted', true, Shares::validToken($t1));
	foreach (['' => 'empty', substr($t1, 1) => '42 chars', $t1 . 'a' => '44 chars', substr($t1, 1) . '-' => 'dash',
		substr($t1, 1) . '/' => 'slash', '../' . substr($t1, 3) => 'path', str_repeat('a', 32) => 'Joplin id'] as $bad => $why) {
		eq("token: refused ($why)", false, Shares::validToken((string)$bad));
	}
	eq('token hash: sha256 hex', hash('sha256', $t1), Shares::hashToken($t1));
	eq('token hash: 64 characters', 64, strlen(Shares::hashToken($t1)));

	// ---- Expiry: required, at least 1 day, at most the admin's maximum, never over 90 days (server side) ----
	$now = 1_800_000_000;
	eq('expiry: 14 days', $now + 14 * 86400, Shares::expiry($now, 14, 90));
	eq('expiry: 90 days = hard limit', $now + 90 * 86400, Shares::expiry($now, 90, 90));
	eq('expiry: 91 days refused', null, Shares::expiry($now, 91, 90));
	eq('expiry: admin max 30, 31 refused', null, Shares::expiry($now, 31, 30));
	eq('expiry: admin max 365 is capped at 90', null, Shares::expiry($now, 120, 365));
	eq('expiry: admin max 365, 90 ok', $now + 90 * 86400, Shares::expiry($now, 90, 365));
	eq('expiry: 0 days refused (no "never")', null, Shares::expiry($now, 0, 90));
	eq('expiry: negative refused', null, Shares::expiry($now, -1, 90));
	eq('expiry: admin max 0 means 1', $now + 86400, Shares::expiry($now, 1, 0));
	eq('max days: clamp 365 -> 90', 90, Shares::maxDays(365));
	eq('max days: clamp 0 -> 1', 1, Shares::maxDays(0));
	eq('max days: 30 stays', 30, Shares::maxDays(30));
	// A smaller maximum set later by the admin applies to existing links: end = min(own end, last change + maximum).
	$d = 86400;
	eq('effective end: own end within the maximum stays', $now + 20 * $d, Shares::effectiveExpiry($now + 20 * $d, $now - 40 * $d, $now - 40 * $d, 90));
	eq('effective end: maximum lowered to 30, changed 40 days ago -> ended 10 days ago', $now - 10 * $d, Shares::effectiveExpiry($now + 20 * $d, $now - 40 * $d, $now - 40 * $d, 30));
	eq('effective end: counts from the last change', $now + 20 * $d, Shares::effectiveExpiry($now + 50 * $d, $now - 40 * $d, $now - 10 * $d, 30));
	eq('effective end: change older than creation counts from creation', $now - 10 * $d, Shares::effectiveExpiry($now + 50 * $d, $now - 40 * $d, 0, 30));
	eq('effective end: admin maximum over 90 is capped', $now + 50 * $d, Shares::effectiveExpiry($now + 90 * $d, $now - 40 * $d, $now - 40 * $d, 365));

	// ---- Password cookie: HMAC over share, token, password hash and its own end; bound to one share ----
	$key = str_repeat("k", 64);
	$th = Shares::hashToken($t1);
	$pw = '3|$argon2id$v=19$m=65536,t=4,p=1$abc$def';
	$c = Shares::cookieValue($key, 7, $th, $pw, $now + 3600);
	eq('cookie: valid', true, Shares::cookieValid($key, $c, 7, $th, $pw, $now));
	eq('cookie: other share id', false, Shares::cookieValid($key, $c, 8, $th, $pw, $now));
	eq('cookie: other token (new link)', false, Shares::cookieValid($key, $c, 7, Shares::hashToken($t2), $pw, $now));
	eq('cookie: password changed', false, Shares::cookieValid($key, $c, 7, $th, $pw . 'x', $now));
	eq('cookie: expired', false, Shares::cookieValid($key, $c, 7, $th, $pw, $now + 3601));
	eq('cookie: other key (instance secret)', false, Shares::cookieValid(str_repeat('j', 64), $c, 7, $th, $pw, $now));
	[$until, $mac] = explode('.', $c, 2) + ['0', ''];
	eq('cookie: end moved', false, Shares::cookieValid($key, ((int)$until + 99999) . '.' . $mac, 7, $th, $pw, $now));
	eq('cookie: empty', false, Shares::cookieValid($key, '', 7, $th, $pw, $now));
	eq('cookie: garbage', false, Shares::cookieValid($key, 'x.y', 7, $th, $pw, $now));
	eq('cookie: no password, no cookie value valid', false, Shares::cookieValid($key, $c, 7, $th, '', $now));

	// ---- Share scope from the index ----
	$id = fn (string $c) => md5('n4a-' . $c);
	$F = SyncItem::FOLDER;
	$N = SyncItem::NOTE;
	$R = SyncItem::RESOURCE;
	$T = SyncItem::TAG;
	$NT = SyncItem::NOTE_TAG;
	$top = $id('1'); $sub = $id('2'); $subsub = $id('3'); $other = $id('4'); $hiddenF = $id('5'); $encF = $id('6'); $trashF = $id('7');
	$items = [
		$top => ['t' => $F, 'p' => '', 'n' => 'Garten', 'u' => 1, 'f' => 0],
		$sub => ['t' => $F, 'p' => $top, 'n' => 'Hochbeete', 'u' => 1, 'f' => 0],
		$subsub => ['t' => $F, 'p' => $sub, 'n' => 'Tief', 'u' => 1, 'f' => 0],
		$hiddenF => ['t' => $F, 'p' => $top, 'n' => 'Versteckt', 'u' => 1, 'f' => 0],
		$encF => ['t' => $F, 'p' => $top, 'n' => '', 'u' => 1, 'f' => 4],
		$trashF => ['t' => $F, 'p' => $top, 'n' => 'Weg', 'u' => 1, 'f' => 1],
		$other => ['t' => $F, 'p' => '', 'n' => 'Andere', 'u' => 1, 'f' => 0],
		$id('a') => ['t' => $N, 'p' => $top, 'n' => 'Aussaat', 'u' => 5, 'f' => 0, 'l' => [$id('r'), $id('b'), $id('o')]],
		$id('b') => ['t' => $N, 'p' => $top, 'n' => 'Tomaten', 'u' => 4, 'f' => 0],
		$id('c') => ['t' => $N, 'p' => $top, 'n' => 'Verschluesselt', 'u' => 4, 'f' => 4],
		$id('d') => ['t' => $N, 'p' => $top, 'n' => 'Papierkorb', 'u' => 4, 'f' => 1],
		$id('e') => ['t' => $N, 'p' => $top, 'n' => 'Konflikt', 'u' => 4, 'f' => 2],
		$id('f') => ['t' => $N, 'p' => $top, 'n' => 'Ausgeblendet', 'u' => 4, 'f' => 0],
		$id('g') => ['t' => $N, 'p' => $sub, 'n' => 'Hochbeet bauen', 'u' => 3, 'f' => 0, 'l' => [$id('s')]],
		$id('h') => ['t' => $N, 'p' => $subsub, 'n' => 'Ganz unten', 'u' => 3, 'f' => 0],
		$id('i') => ['t' => $N, 'p' => $hiddenF, 'n' => 'Im versteckten', 'u' => 3, 'f' => 0],
		$id('j') => ['t' => $N, 'p' => $encF, 'n' => 'Im verschluesselten', 'u' => 3, 'f' => 0],
		$id('k') => ['t' => $N, 'p' => $trashF, 'n' => 'Im geloeschten', 'u' => 3, 'f' => 0],
		$id('o') => ['t' => $N, 'p' => $other, 'n' => 'Bodenproben', 'u' => 3, 'f' => 0, 'l' => [$id('u')]],
		$id('r') => ['t' => $R, 'p' => '', 'n' => 'beet.png', 'u' => 1, 'f' => 0, 'mime' => 'image/png'],
		$id('s') => ['t' => $R, 'p' => '', 'n' => 'plan.pdf', 'u' => 1, 'f' => 0, 'mime' => 'application/pdf'],
		$id('u') => ['t' => $R, 'p' => '', 'n' => 'fremd.png', 'u' => 1, 'f' => 0, 'mime' => 'image/png'],
		$id('t') => ['t' => $T, 'p' => '', 'n' => 'familie', 'u' => 1, 'f' => 0],
		$id('x') => ['t' => $T, 'p' => '', 'n' => 'versteckt', 'u' => 1, 'f' => 0],
		$id('y') => ['t' => $T, 'p' => '', 'n' => 'geheim', 'u' => 1, 'f' => 4],
		$id('z') => ['t' => $T, 'p' => '', 'n' => 'weg', 'u' => 1, 'f' => 1],
	];
	// note-tag links: familie on a, o, c (encrypted), e (conflict), f (hidden), i (hidden notebook); a deleted link on b
	foreach (['a', 'o', 'c', 'e', 'f', 'i'] as $k => $c) {
		$items['9' . str_repeat($c, 30) . $k] = ['t' => $NT, 'p' => '', 'n' => '', 'u' => 1, 'f' => 0, 'note' => $id($c), 'tag' => $id('t')];
	}
	$items['8' . str_repeat('b', 31)] = ['t' => $NT, 'p' => '', 'n' => '', 'u' => 1, 'f' => 1, 'note' => $id('b'), 'tag' => $id('t')];
	$hidden = ['folders' => [$hiddenF], 'notes' => [$id('f')], 'tags' => [$id('x')]];
	$keys = fn (?array $s, string $part) => $s === null ? null : array_keys($s[$part]);
	$sorted = function (?array $a): ?array {
		if ($a !== null) {
			sort($a);
		}
		return $a;
	};

	$s = ShareScope::compute($items, 'note', $id('a'), false, $hidden);
	eq('scope note: just the note', [$id('a')], $keys($s, 'notes'));
	eq('scope note: only the attachments it references (no note id as resource)', [$id('r')], $keys($s, 'resources'));
	eq('scope note: no notebooks', [], $keys($s, 'folders'));
	foreach (['c' => 'encrypted', 'd' => 'in the trash', 'e' => 'conflict', 'f' => 'hidden', 'i' => 'in a hidden notebook',
		'k' => 'in a deleted notebook', 'r' => 'a resource, not a note', 'q' => 'unknown'] as $c => $why) {
		eq("scope note: refused ($why)", null, ShareScope::compute($items, 'note', $id($c), false, $hidden));
	}
	$s = ShareScope::compute($items, 'folder', $top, false, $hidden);
	eq('scope notebook: its visible notes only', $sorted([$id('a'), $id('b')]), $sorted($keys($s, 'notes')));
	eq('scope notebook: the notebook itself', [$top], $keys($s, 'folders'));
	eq('scope notebook: counts the encrypted note left out', 1, $s['encrypted'] ?? null);
	eq('scope notebook: resources of its notes', [$id('r')], $keys($s, 'resources'));
	$s = ShareScope::compute($items, 'folder', $top, true, $hidden);
	eq('scope notebook + sub: notes below, not hidden/encrypted/deleted notebooks',
		$sorted([$id('a'), $id('b'), $id('g'), $id('h')]), $sorted($keys($s, 'notes')));
	eq('scope notebook + sub: notebooks', $sorted([$top, $sub, $subsub]), $sorted($keys($s, 'folders')));
	eq('scope notebook + sub: parents end at the shared notebook', '', $s['folders'][$top] ?? null);
	eq('scope notebook + sub: sub-notebook parent', $top, $s['folders'][$sub] ?? null);
	eq('scope notebook + sub: resources', $sorted([$id('r'), $id('s')]), $sorted($keys($s, 'resources')));
	$s = ShareScope::compute($items, 'folder', $sub, true, $hidden);
	eq('scope sub-notebook: nothing above it', $sorted([$sub, $subsub]), $sorted($keys($s, 'folders')));
	eq('scope sub-notebook: its root has no parent', '', $s['folders'][$sub] ?? null);
	foreach ([$hiddenF => 'hidden', $encF => 'encrypted', $trashF => 'deleted', $id('a') => 'a note', $id('q') => 'unknown'] as $f => $why) {
		eq("scope notebook: refused ($why)", null, ShareScope::compute($items, 'folder', (string)$f, true, $hidden));
	}
	// a notebook loop in broken data does not hang and does not reach outside
	$loop = $items;
	$loop[$top]['p'] = $subsub;
	$s = ShareScope::compute($loop, 'folder', $sub, true, $hidden);
	eq('scope notebook loop: terminates, root has no parent', '', $s['folders'][$sub] ?? null);
	$s = ShareScope::compute($items, 'tag', $id('t'), false, $hidden);
	eq('scope tag: tagged visible notes (also in other notebooks)', $sorted([$id('a'), $id('o')]), $sorted($keys($s, 'notes')));
	eq('scope tag: counts the encrypted note left out', 1, $s['encrypted'] ?? null);
	eq('scope tag: resources', $sorted([$id('r'), $id('u')]), $sorted($keys($s, 'resources')));
	eq('scope tag: no notebooks', [], $keys($s, 'folders'));
	foreach (['x' => 'hidden tag', 'y' => 'encrypted tag', 'z' => 'deleted tag', 'a' => 'a note'] as $c => $why) {
		eq("scope tag: refused ($why)", null, ShareScope::compute($items, 'tag', $id($c), false, $hidden));
	}
	eq('scope: unknown kind refused', null, ShareScope::compute($items, 'user', $id('a'), false, $hidden));
	// references: opaque, stable, not the Joplin id, different per token
	$ref = ShareScope::ref($th, $id('a'));
	check('ref: 16 hex characters', (bool)preg_match('/^[0-9a-f]{16}\z/', $ref), $ref);
	eq('ref: stable', $ref, ShareScope::ref($th, $id('a')));
	check('ref: not part of the Joplin id', !str_contains($id('a'), $ref));
	check('ref: other note differs', $ref !== ShareScope::ref($th, $id('b')));
	check('ref: other token differs (new link)', $ref !== ShareScope::ref(Shares::hashToken($t2), $id('a')));

	// ---- Sanitizer: link to a note that is not shared: plain placeholder, without its title or id ----
	$shared = [$id('b') => true];
	$S = new Sanitizer(fn ($rid) => '/s/T/r/' . $rid, fn ($nid) => '/s/T/n/' . $nid,
		fn ($x) => isset($shared[$x]) ? ['kind' => 'note'] : null, '[Image: %s]', '(note not shared)');
	$out = $S->clean('<p>Siehe <a href=":/' . $id('b') . '">Tomaten</a> und <a href=":/' . $id('o') . '">Bodenproben <b>geheim</b></a>.</p>');
	check('sanitizer: shared note linked', str_contains($out, 'href="/s/T/n/' . $id('b') . '"'), $out);
	check('sanitizer: unshared link text gone', !str_contains($out, 'Bodenproben') && !str_contains($out, 'geheim'), $out);
	check('sanitizer: unshared id gone', !str_contains($out, $id('o')), $out);
	check('sanitizer: placeholder shown', str_contains($out, '(note not shared)'), $out);
	// Joplin's own note and notebook links (joplin://x-callback-url/openNote|openFolder?id=…) are treated like :/id:
	// a shared note is linked to its page, anything else is the placeholder (the link text may be the other title).
	$out = $S->clean('<a href="joplin://x-callback-url/openNote?id=' . $id('b') . '">Tomaten</a>');
	eq('sanitizer: joplin openNote of a shared note -> its page', '<a href="/s/T/n/' . $id('b') . '" target="_top">Tomaten</a>', $out);
	foreach (['openNote?id=' . $id('o') => 'openNote, not shared', 'openFolder?id=' . $other => 'openFolder, not shared',
		'openFolder?id=' . $top => 'openFolder (notebooks have no page)', 'openNote?id=' . $id('o') . '&x=1' => 'openNote with more parameters',
		'openTag?id=' . $id('t') => 'openTag'] as $q => $why) {
		$out = $S->clean('<p><a href="joplin://x-callback-url/' . $q . '">Bodenproben <b>geheim</b></a></p>');
		eq("sanitizer: joplin link ($why) -> placeholder only", '<p><span class="n4a-unshared">(note not shared)</span></p>', $out);
	}
	$out = $S->clean('<a href="JOPLIN://x-callback-url/openNote?id=' . $id('o') . '">Bodenproben</a>');
	eq('sanitizer: joplin link, scheme in capitals -> placeholder', '<span class="n4a-unshared">(note not shared)</span>', $out);
	$plain = new Sanitizer(fn ($rid) => '/r/' . $rid, fn ($nid) => '/n/' . $nid, fn ($x) => null);
	check('sanitizer: without placeholder the online view keeps the text', str_contains($plain->clean('<a href=":/' . $id('o') . '">Bodenproben</a>'), 'Bodenproben'));

	// ---- Schema: fits SQLite, MySQL/MariaDB (utf8mb4 index key <= 3072 bytes, varchar <= 4000 in Nextcloud), PostgreSQL ----
	final class Col {
		public function __construct(public string $name, public string $type, public array $o) {}
	}
	final class Tbl {
		public array $cols = [];
		public array $idx = [];
		public array $pk = [];
		public function __construct(public string $name) {}
		public function addColumn(string $n, string $t, array $o = []): Col { return $this->cols[$n] = new Col($n, $t, $o); }
		public function setPrimaryKey(array $c, $name = false): void { $this->pk = $c; }
		public function addUniqueIndex(array $c, ?string $n = null): void { $this->idx[$n] = ['cols' => $c, 'unique' => true]; }
		public function addIndex(array $c, ?string $n = null): void { $this->idx[$n] = ['cols' => $c, 'unique' => false]; }
		public function hasColumn(string $n): bool { return isset($this->cols[$n]); }
	}
	final class Schema implements \OCP\DB\ISchemaWrapper {
		public array $tables = [];
		public function hasTable(string $n): bool { return isset($this->tables[$n]); }
		public function createTable(string $n): Tbl { return $this->tables[$n] = new Tbl($n); }
		public function getTable(string $n): Tbl { return $this->tables[$n]; }
	}
	final class Out implements \OCP\Migration\IOutput {}
	$schema = new Schema();
	(new Version000300Date20261223000000())->changeSchema(new Out(), fn () => $schema, []);
	// 0.5: "share location data" per link (D-c81), a column added to the table of 0.3; existing links: off
	$tbl0 = $schema->tables['note4all_shares'] ?? null;
	check('0.3 table has no geo column yet (calibration)', $tbl0 !== null && !isset($tbl0->cols['geo']));
	$r5 = (new Version000500Date20261225000000())->changeSchema(new Out(), fn () => $schema, []);
	check('0.5 migration changes the schema', $r5 !== null);
	$geo = $schema->tables['note4all_shares']->cols['geo'] ?? null;
	check('geo: column added', $geo !== null);
	eq('geo: smallint', 'smallint', $geo?->type);
	eq('geo: not null', true, $geo?->o['notnull'] ?? null);
	eq('geo: default 0 = existing links do not share location data', 0, $geo?->o['default'] ?? null);
	eq('0.5 migration a second time: nothing to do', null, (new Version000500Date20261225000000())->changeSchema(new Out(), fn () => $schema, []));
	$tbl = $schema->tables['note4all_shares'] ?? null;
	check('schema: table note4all_shares', $tbl !== null);
	if ($tbl !== null) {
		check('schema: table name <= 27 characters (Nextcloud, without prefix)', strlen($tbl->name) <= 27);
		foreach ($tbl->cols as $c) {
			check("schema: column name {$c->name} <= 30", strlen($c->name) <= 30);
			check("schema: {$c->name} not a NOT NULL boolean (Nextcloud refuses)", !($c->type === 'boolean' && ($c->o['notnull'] ?? true)));
			if ($c->type === 'string') {
				$len = $c->o['length'] ?? 255;
				check("schema: varchar {$c->name} <= 4000", $len <= 4000);
			}
		}
		foreach ($tbl->idx as $name => $ix) {
			check("schema: index name $name <= 30", strlen((string)$name) <= 30);
			$bytes = 0;
			foreach ($ix['cols'] as $cn) {
				$col = $tbl->cols[$cn] ?? null;
				check("schema: index $name on existing column $cn", $col !== null);
				check("schema: index $name not on text column $cn (MySQL needs a key length)", $col === null || $col->type !== 'text');
				$bytes += $col !== null && $col->type === 'string' ? 4 * ($col->o['length'] ?? 255) : 8;
			}
			check("schema: index $name key <= 767 bytes (utf8mb4, also old MySQL row formats)", $bytes <= 767, "$bytes bytes");
		}
		eq('schema: primary key id', ['id'], $tbl->pk);
		$u = array_values(array_filter($tbl->idx, fn ($i) => $i['unique']));
		eq('schema: unique index on token_hash only', [['cols' => ['token_hash'], 'unique' => true]], $u);
		check('schema: index on uid', in_array(['cols' => ['uid'], 'unique' => false], $tbl->idx, true));
		$need = ['id', 'uid', 'kind', 'item_id', 'with_sub', 'token_hash', 'token_enc', 'pw_hash', 'active', 'show_name', 'created',
			'changed', 'expires', 'last_access', 'hits', 'fail_count', 'locked_until', 'geo'];
		eq('schema: columns', $sorted($need), $sorted(array_keys($tbl->cols)));
		// values that go into the columns fit them
		$len = fn (string $c) => $tbl->cols[$c]->o['length'] ?? 255;
		check('fits: uid (Nextcloud user ids: 64)', $len('uid') >= 64);
		check('fits: token hash', $len('token_hash') >= strlen(Shares::hashToken($t1)));
		check('fits: item id (Joplin id)', $len('item_id') >= 32);
		foreach (Shares::KINDS as $k) {
			check("fits: kind $k", $len('kind') >= strlen($k));
		}
		// Nextcloud's IHasher: "3|" + PHP's argon2id hash, or "2|" + bcrypt/argon2i; argon2id with high cost settings
		$big = '3|' . password_hash(str_repeat('p', 200), defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT,
			defined('PASSWORD_ARGON2ID') ? ['memory_cost' => 1 << 20, 'time_cost' => 100, 'threads' => 64] : []);
		check('fits: password hash (' . strlen($big) . ')', $len('pw_hash') >= strlen($big) + 40);
		eq('token_enc: text (ICrypto output: hex + iv + hmac, longer than a token)', 'text', $tbl->cols['token_enc']->type);
	}
	echo "share unit: $n checks, $fail failed\n";
	exit($fail ? 1 : 0);
}
