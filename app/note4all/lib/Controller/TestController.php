<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Online\Export;
use OCA\Note4All\Online\Index;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Online\ZipWriter;
use OCA\Note4All\Service\TestGate;
use OCP\AppFramework\Http;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

/**
 * Test features of the online view, routes below /online/api/test/. Every method passes TestGate first
 * (tests/online/check-testgate.py). ping only shows that the gate is open (for the checks); export (0.5 D1) is the first
 * test feature: read only (through Index, like the online view), the result is only downloaded.
 */
class TestController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private TestGate $gate,
		private Index $index,
		private IL10N $l,
		private ILockingProvider $locks,
		private IAppConfig $appConfig,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage] // the gate answers 404 without login (not Nextcloud's login redirect)
	#[NoCSRFRequired] // GET, changes nothing
	public function ping(): Response {
		$user = $this->gate->user();
		if ($user instanceof Response) {
			return $user;
		}
		return OnlineResponse::json(['ok' => true]);
	}


	/** Most notes in one export. */
	private const MAX_NOTES = 5000;
	/** Largest export (bytes; built in PHP's temporary stream, i.e. on the server's temp disk). */
	private const MAX_ZIP = 1073741824;
	/** Largest note read for the export (bytes). */
	private const MAX_NOTE = 16777216;
	/** Exports at once on the whole server (all users; each up to MAX_ZIP on the temp disk; critic 0.5 E3 L3). */
	private const PARALLEL = 2;
	/** Free bytes the temp disk keeps after an export at least (app config export_temp_reserve; default 256 MiB). */
	public const RESERVE_KEY = 'export_temp_reserve';
	private const RESERVE = 268435456;

	/**
	 * D1 (0.5; mockup ex): notes as Markdown files, read only. scope note (id), folder (id, sub=1 with the
	 * notebooks below), selection (ids, comma separated) or all; format zip (folders = notebooks, `_resources/`),
	 * ncnotes (the same without Front Matter, for Nextcloud Notes) or md (one note without attachments); fm=0 leaves the
	 * Front Matter out. Encrypted notes (no key on the server) are left out and counted (header X-Note4ALL-Skipped),
	 * so are notes in the trash and conflicts. 400 bad input, 404 nothing to export, 413 too large.
	 */
	#[PublicPage] // the gate answers 404 without login
	#[NoCSRFRequired] // GET, changes nothing; the gate needs the X-Note4ALL header and the same origin
	public function export(string $scope = '', string $id = '', string $ids = '', string $sub = '1', string $format = 'zip', string $fm = '1'): Response {
		$user = $this->gate->user();
		if ($user instanceof Response) {
			return $user;
		}
		$sel = $ids === '' ? [] : explode(',', $ids);
		if (!in_array($scope, ['note', 'folder', 'selection', 'all'], true) || !in_array($format, ['zip', 'ncnotes', 'md'], true)
			|| ($id !== '' && !preg_match(SyncItem::ID, $id)) || count($sel) > self::MAX_NOTES
			|| array_filter($sel, fn ($x) => !preg_match(SyncItem::ID, $x)) !== [] || ($format === 'md' && $scope !== 'note')) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$uid = $user->getUID();
		// 0.5 E: one export per user at a time (each is built on the server's temp disk, up to MAX_ZIP): a second one
		// while it runs gets 429 {reason: running}. The lock is held until the request ends (download included):
		// Nextcloud releases every lock of the request at shutdown (base.php: releaseAll). No own release: one after
		// releaseAll could free the lock a new export of this user has just taken (critic 0.5 E2 L3). A request killed
		// hard (SIGKILL) leaves it until Nextcloud's lock TTL (filelocking.ttl, default 1 h).
		$key = 'n4a-export/' . substr(hash('sha256', $uid), 0, 40);
		try {
			$this->locks->acquireLock($key, ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL export');
		} catch (LockedException $e) {
			$r = OnlineResponse::json(['reason' => 'running']);
			$r->setStatus(Http::STATUS_TOO_MANY_REQUESTS);
			return $r;
		}
		// and at most PARALLEL exports on the whole server: one of PARALLEL slot locks, else 429 {reason: server}
		// (held until the request ends, as the user's lock above)
		$slot = false;
		for ($i = 0; $i < self::PARALLEL && !$slot; $i++) {
			try {
				$slotKey = 'n4a-export-slot/' . $i;
				$this->locks->acquireLock($slotKey, ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL export');
				$slot = true;
			} catch (LockedException $e) {
			}
		}
		if (!$slot) {
			$r = OnlineResponse::json(['reason' => 'server']);
			$r->setStatus(Http::STATUS_TOO_MANY_REQUESTS);
			return $r;
		}
		$idx = $this->index->load($uid);
		$items = ($idx['built'] ?? false) ? $idx['items'] : [];
		$isFolder = fn (string $f) => ($items[$f]['t'] ?? 0) === SyncItem::FOLDER && !($items[$f]['f'] & 1);
		$isNote = fn (string $n) => ($items[$n]['t'] ?? 0) === SyncItem::NOTE && !($items[$n]['f'] & 3);
		// the notebooks and notes to export, and where the folder paths start ($base: none above it)
		$base = '';
		$notes = [];
		if ($scope === 'note' || $scope === 'selection') {
			$notes = array_values(array_filter($scope === 'note' ? [$id] : $sel, $isNote));
		} else {
			if ($scope === 'folder' && !$isFolder($id)) {
				return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
			}
			$folders = $scope === 'all' ? null : [$id => true];
			if ($scope === 'folder') {
				$base = (string)$items[$id]['p'];
				for ($changed = $sub === '1'; $changed;) {
					$changed = false;
					foreach ($items as $fid => $r) {
						if ($r['t'] === SyncItem::FOLDER && !($r['f'] & 1) && isset($folders[$r['p']]) && !isset($folders[$fid])) {
							$folders[(string)$fid] = $changed = true;
						}
					}
				}
			}
			foreach ($items as $nid => $r) {
				if ($isNote((string)$nid) && ($folders === null || isset($folders[$r['p']]))) {
					$notes[] = (string)$nid;
				}
			}
		}
		if ($notes === []) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if (count($notes) > self::MAX_NOTES) {
			return OnlineResponse::text(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, 'Too many notes');
		}
		$tags = [];
		foreach ($items as $r) {
			if ($r['t'] === SyncItem::NOTE_TAG && isset($items[$r['tag'] ?? '']) && !($items[$r['tag']]['f'] & 5)) {
				$tags[$r['note'] ?? ''][] = $items[$r['tag']]['n'];
			}
		}
		$untitled = $this->l->t('(untitled)');
		// folder paths: notebook titles from $base down, unique per folder
		$used = [];
		$dirs = [];
		$dirOf = function (string $fid) use (&$dirOf, &$dirs, &$used, $items, $base, $isFolder, $untitled): string {
			if ($fid === '' || $fid === $base || !$isFolder($fid) || isset($dirs[$fid]) && $dirs[$fid] === false) {
				return '';
			}
			if (isset($dirs[$fid])) {
				return $dirs[$fid];
			}
			$dirs[$fid] = false; // a loop in broken data ends here
			$parent = $dirOf((string)$items[$fid]['p']);
			$name = Export::unique($used, $parent, Export::fileName(($items[$fid]['f'] & 4) ? $untitled : $items[$fid]['n'], $untitled), '');
			return $dirs[$fid] = $parent . $name . '/';
		};
		$skipped = 0;
		$plan = []; // note id => [dir, file name, item]
		$paths = []; // id => path from the top (notes and attachments)
		$resources = [];
		foreach ($notes as $nid) {
			if ($items[$nid]['f'] & 4) {
				$skipped++;
				continue;
			}
			$raw = $this->index->readNote($uid, $nid, self::MAX_NOTE + 1);
			$item = $raw === null || strlen($raw) > self::MAX_NOTE ? null : SyncItem::parse($raw);
			unset($raw);
			if ($item === null || $item['id'] !== $nid || $item['encrypted']) {
				$skipped++;
				continue;
			}
			preg_match_all('/:\/([0-9a-f]{32})/', $item['body'], $m);
			$item['body'] = null; // read again when written: the export never holds all the texts (critic 0.5 M3)
			$dir = $format === 'md' ? '' : $dirOf((string)$items[$nid]['p']);
			$file = Export::unique($used, $dir, Export::fileName($item['title'], $untitled), $item['markup'] === 1 ? '.md' : '.html');
			$plan[$nid] = [$dir, $file, $item];
			$paths[$nid] = $dir . $file;
			foreach (array_unique($m[1]) as $rid) {
				$r = $items[$rid] ?? null;
				if (($r['t'] ?? 0) === SyncItem::RESOURCE && !($r['f'] & 5) && empty($r['be']) && !isset($resources[$rid])) {
					$resources[$rid] = true;
				}
			}
		}
		if ($plan === []) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$withFm = $fm === '1' && $format !== 'ncnotes';
		$text = function (string $nid) use ($plan, &$paths, $tags, $withFm, $uid): ?string { // $paths by reference: the attachments are added below
			[$dir, , $item] = $plan[$nid];
			$raw = $this->index->readNote($uid, $nid, self::MAX_NOTE + 1);
			$again = $raw === null || strlen($raw) > self::MAX_NOTE ? null : SyncItem::parse($raw);
			unset($raw);
			if ($again === null || $again['id'] !== $nid || $again['encrypted']) {
				return null; // changed meanwhile beyond reading: left out (counted)
			}
			$body = $item['markup'] === 1 ? Export::links($again['body'], $dir, $paths) : $again['body'];
			return ($withFm && $item['markup'] === 1 ? Export::frontMatter($item['title'], $item['props'], $tags[$nid] ?? []) : '') . $body;
		};
		if ($format === 'md') {
			if ($resources !== []) {
				return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Attachments: export as ZIP');
			}
			$nid = array_key_first($plan);
			$md = $text($nid);
			if ($md === null) {
				return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
			}
			$r = new OnlineResponse($md, $plan[$nid][2]['markup'] === 1 ? 'text/markdown; charset=utf-8' : 'application/octet-stream', "default-src 'none'; frame-ancestors 'none'; sandbox");
			$r->addHeader('Content-Disposition', 'attachment; filename*=UTF-8\'\'' . rawurlencode($plan[$nid][1]));
			$r->addHeader('X-Note4ALL-Skipped', (string)$skipped);
			return $r;
		}
		foreach (array_keys($resources) as $rid) {
			$title = Export::fileName((string)$items[$rid]['n'], $rid);
			$dot = strrpos($title, '.');
			$ext = $dot === false ? self::ext((string)($items[$rid]['mime'] ?? '')) : substr($title, $dot);
			$stem = $dot === false ? $title : substr($title, 0, $dot);
			$paths[$rid] = '_resources/' . Export::unique($used, '_resources/', $stem, $ext);
		}
		// the temp disk keeps its reserve: what the export holds at most (the sizes of its notes and attachments, at most
		// MAX_ZIP) must fit into the free space above it, else 507 {reason: space} before anything is written
		$need = 0;
		foreach (array_keys($plan) as $nid) {
			$need += (int)($items[$nid]['s'] ?? 0);
		}
		foreach (array_keys($resources) as $rid) {
			$need += $this->index->resourceSize($uid, $rid) ?? 0; // the data, not its item file (critic 0.5 E3b M1)
		}
		$free = @disk_free_space(sys_get_temp_dir());
		$reserve = max(0, (int)$this->appConfig->getValueString('note4all', self::RESERVE_KEY, (string)self::RESERVE));
		if ($free !== false && $free < min($need, self::MAX_ZIP) + $reserve) {
			$r = OnlineResponse::json(['reason' => 'space', 'need' => $need]);
			$r->setStatus(Http::STATUS_INSUFFICIENT_STORAGE);
			return $r;
		}
		$out = fopen('php://temp', 'w+b');
		if ($out === false) {
			return OnlineResponse::text(Http::STATUS_INTERNAL_SERVER_ERROR, 'Error');
		}
		try {
			$zip = new ZipWriter($out, self::MAX_ZIP);
			foreach (array_keys($plan) as $nid) {
				$md = $text($nid);
				if ($md === null) {
					$skipped++;
					continue;
				}
				$zip->addString(($format === 'ncnotes' ? 'Notes/' : '') . $plan[$nid][0] . $plan[$nid][1], $md);
			}
			foreach (array_keys($resources) as $rid) {
				$open = $this->index->openResource($uid, $rid);
				if ($open === null) {
					$skipped++;
					continue;
				}
				try {
					$zip->addStream(($format === 'ncnotes' ? 'Notes/' : '') . $paths[$rid], $open[0]);
				} finally {
					fclose($open[0]);
				}
			}
			$size = $zip->finish();
		} catch (\LengthException $e) {
			fclose($out);
			return OnlineResponse::text(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, 'Too large');
		}
		rewind($out);
		$r = new OnlineResponse(null, 'application/zip', "default-src 'none'; frame-ancestors 'none'; sandbox");
		$r->addHeader('Content-Disposition', 'attachment; filename="Note4ALL-' . ($format === 'ncnotes' ? 'Notes-' : '') . gmdate('Y-m-d') . '.zip"');
		$r->addHeader('X-Note4ALL-Skipped', (string)$skipped);
		return $r->withStream($out, $size);
	}

	/** A file extension for an attachment without one in its name. */
	private static function ext(string $mime): string {
		return match ($mime) {
			'image/jpeg' => '.jpg', 'image/png' => '.png', 'image/gif' => '.gif', 'image/webp' => '.webp', 'application/pdf' => '.pdf',
			'text/plain' => '.txt', 'text/markdown' => '.md', default => '',
		};
	}
}
