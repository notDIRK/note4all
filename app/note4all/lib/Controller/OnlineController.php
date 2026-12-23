<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\BackgroundJob\BuildOnlineIndex;
use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Online\Index;
use OCA\Note4All\Online\IndexStore;
use OCA\Note4All\Online\Marks;
use OCA\Note4All\Online\Renderer;
use OCA\Note4All\Online\Sanitizer;
use OCA\Note4All\Online\Search;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Service\OnlineSettings;
use OCA\Note4All\Service\Origins;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\BackgroundJob\IJobList;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Online view: the user's Joplin notes, read on the server from the user's sync folder (`Joplin/` or the folder set
 * in Personal settings > Note4ALL) and shown in the browser like a web mail client, without a copy in the browser.
 * READ ONLY: no route of this controller changes anything in the user's files (Index reads through Nextcloud's file
 * API and has no write call; the index lives in the app's app data).
 *
 * Runs only on the Nextcloud address with the Nextcloud login (never on the notes address: no Nextcloud session may
 * exist there). No Joplin code runs here; the page is this app's own script. Defence against note content (any HTML):
 * 1. Sanitizer (allowlist, fresh escaped output); 2. the note document's CSP: no script at all, images only from the
 * attachment endpoint and inline data:, nothing external; 3. the note is shown in an iframe sandbox without
 * allow-scripts (also as CSP `sandbox` on the document itself, so it holds when the document is opened directly).
 *
 * Everything is answered with `Cache-Control: no-store`; the page has no service worker, no IndexedDB, no storage.
 * The JSON endpoints want the header `X-Note4ALL: 1` (not sendable cross-site without a CORS preflight) and refuse
 * a `Sec-Fetch-Site` other than same-origin; documents and attachments refuse cross-site requests the same way.
 * Public on purpose (#[PublicPage]): the login is checked here, so that the notes address never redirects to the
 * Nextcloud login; Nextcloud's two-factor middleware still applies (it also runs for public pages; tested).
 *
 * The first index of a large collection is built in steps: each request reads for a short time budget, the rest is
 * done by the background job BuildOnlineIndex and by the page's next requests; the page shows the progress.
 */
class OnlineController extends Controller {
	private const MAX_NOTE = 8 * 1024 * 1024;
	private const LIST_LIMIT = 500;
	private const STEP_SECONDS = 1.5;
	private const INLINE_IMAGES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/bmp'];

	/**
	 * Look of the page: Nextcloud's light/dark colours (own variables, the page is not a Nextcloud template), accent
	 * as the approved mockup (.planning, D-bbf). Three columns with draggable separators; narrow screens show one level
	 * at a time (data-level) with a back button.
	 */
	private const PAGE_CSS = ':root{--acc:#00a3ad;--bg:#fff;--bg2:#f7f8f9;--fg:#1d1f23;--muted:#6b6f76;--line:#e3e5e8;--hov:#eceef0;--sel:#e6f7f8;--hdr:#1a1a1a;--chip:#eef0f3;--due:#e5484d}'
		. '@media (prefers-color-scheme:dark){:root{--bg:#171717;--bg2:#1f1f1f;--fg:#ebebeb;--muted:#a4a4a4;--line:#3a3a3a;--hov:#2a2a2a;--sel:#0e3b3e;--hdr:#0d0d0d;--chip:#333;--due:#ff6b70}}'
		. '*{box-sizing:border-box}html,body{margin:0;height:100%}'
		. 'body{font:14px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--fg);background:var(--bg)}'
		. '#n4o{height:100vh;display:flex;flex-direction:column}'
		. 'header{background:var(--hdr);color:#fff;display:flex;align-items:center;gap:14px;padding:8px 14px;flex:none}'
		. 'header h1{font-size:15px;margin:0;font-weight:700;white-space:nowrap}header h1 b{color:#00f2ff}'
		. 'header input{flex:0 1 380px;min-width:0;border:0;border-radius:6px;padding:6px 10px;font:inherit}'
		. 'header .ro{margin-left:auto;font-size:12px;opacity:.85;border:1px solid #555;border-radius:12px;padding:2px 10px;white-space:nowrap}'
		. 'main{flex:1;display:flex;min-height:0}.pane{overflow:auto;min-width:0;background:var(--bg)}'
		. '#p1{width:260px;background:var(--bg2);flex:none}#p2{width:340px;flex:none}#p3{flex:1;display:flex;flex-direction:column}'
		. '.split{width:6px;cursor:col-resize;background:var(--line);flex:none;touch-action:none}'
		. '.split:hover,.split.drag{background:var(--acc)}.split:focus-visible{outline:2px solid var(--acc);outline-offset:-1px}'
		. '.ptitle{display:flex;align-items:center;justify-content:space-between;gap:6px;padding:6px 10px;font-size:12px;text-transform:uppercase;letter-spacing:.5px;color:var(--muted);border-bottom:1px solid var(--line);position:sticky;top:0;background:inherit;z-index:1}'
		. 'button{font:inherit;color:inherit}.ptitle button{border:0;background:none;cursor:pointer;color:var(--muted);font-size:13px;padding:2px 6px;text-transform:none}'
		. '.back,.showall,.hidden{display:none}#n4o.c1 #p1,#n4o.c1 #s1,#n4o.c2 #p2,#n4o.c2 #s2{display:none}#n4o.c1 .showall,#n4o.c2 .showall{display:inline}'
		. '#tree ul{list-style:none;margin:0;padding:0}.node{display:flex;align-items:center;gap:6px;padding:3px 8px 3px var(--ind,8px);margin:1px 4px;border-radius:4px}'
		. '.node:hover{background:var(--hov)}.node.sel{background:var(--sel);font-weight:600}'
		. '.node>button.go{all:unset;cursor:pointer;flex:1;min-width:0;display:flex;align-items:center;gap:6px}.node>button.go:focus-visible{outline:2px solid var(--acc)}'
		. '.name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
		. '.tw{all:unset;cursor:pointer;width:14px;color:var(--muted);font-size:10px;text-align:center;flex:none}.tw:focus-visible{outline:2px solid var(--acc)}'
		. '.dot{width:10px;height:10px;border-radius:50%;flex:none;background:var(--c)}.ico{width:16px;text-align:center;flex:none}.ico img{width:16px;height:16px;vertical-align:middle}'
		. '.cnt{margin-left:auto;color:var(--muted);font-size:12px}.fav{color:#e2b308;font-size:11px}.st{color:var(--acc);font-weight:700;width:12px;text-align:center}'
		. '.sec{padding:10px 12px 4px;font-size:12px;color:var(--muted);font-weight:600}'
		. '.row{display:flex;gap:10px;align-items:flex-start;padding:8px 12px 8px var(--ind,12px);border-bottom:1px solid var(--line)}.row:hover{background:var(--hov)}.row.sel{background:var(--sel)}'
		. '.row>button.go{all:unset;cursor:pointer;flex:1;min-width:0;display:flex;gap:10px;align-items:flex-start}.row>button.go:focus-visible{outline:2px solid var(--acc)}'
		. '.row .t{font-weight:500;overflow-wrap:anywhere}.m{font-size:12px;color:var(--muted)}.row.done .t{text-decoration:line-through;color:var(--muted)}'
		. '.chk{width:15px;height:15px;border:1.5px solid #9aa0a6;border-radius:3px;flex:none;margin-top:2px;display:flex;align-items:center;justify-content:center;font-size:11px}'
		. '.chk.on{background:#30a46c;border-color:#30a46c;color:#fff}.due{color:var(--due)}.enc{color:#b45309}'
		. '.tags{display:flex;flex-wrap:wrap;gap:4px;margin-top:3px}'
		. '.tag{all:unset;cursor:pointer;display:inline-flex;align-items:center;gap:4px;font-size:11px;padding:0 7px;border-radius:9px;background:var(--chip);line-height:18px}.tag::before{content:"";width:7px;height:7px;border-radius:50%;background:var(--c);flex:none}'
		. '.tag:focus-visible{outline:2px solid var(--acc)}.tag.exc{text-decoration:line-through;opacity:.8}.tag .x{font-size:10px;opacity:.7}'
		. '.conf{font-size:11px;color:#fff;background:#f76b15;border-radius:9px;padding:0 6px}'
		. '.crumb{font-size:12px;color:var(--muted);padding:6px 12px;border-bottom:1px solid var(--line)}.crumb button{all:unset;color:var(--acc);cursor:pointer}'
		. '#filter{display:flex;flex-wrap:wrap;gap:6px;align-items:center;padding:6px 12px;border-bottom:1px solid var(--line)}#filter:empty{display:none}'
		. '#filter select,#filter .clear{font-size:12px;border:1px solid var(--line);background:var(--bg);border-radius:6px;padding:1px 6px;cursor:pointer}'
		. '.empty{padding:16px;color:var(--muted)}.more{all:unset;cursor:pointer;display:block;padding:8px 12px;color:var(--muted)}'
		. '#reader{flex:1;display:flex;flex-direction:column;min-height:0}#reader .head{padding:14px 22px 0}#reader h2{margin:0 0 4px;font-size:21px;overflow-wrap:anywhere}'
		. '.btns{display:flex;gap:8px;margin:10px 0 12px}.btn{border:1px solid var(--line);background:var(--bg);border-radius:6px;padding:5px 10px;cursor:pointer;font-size:13px;text-decoration:none;color:var(--fg)}'
		. '.btn.pri{background:var(--acc);border-color:var(--acc);color:#fff}#reader iframe{flex:1;border:0;border-top:1px solid var(--line);width:100%;background:var(--bg)}'
		. '#progress{padding:12px}#progress progress{width:100%}'
		. '.hide{all:unset;cursor:pointer;opacity:0;font-size:12px;padding:0 2px}.node:hover .hide,.node:focus-within .hide,.ghost .hide{opacity:1}.hide:focus-visible{outline:2px solid var(--acc);opacity:1}'
		. '.ghost{opacity:.55}.row.ghost{background:var(--bg2)}'
		. '.hline{all:unset;cursor:pointer;display:block;height:0;border-top:3px double var(--muted);margin:3px 8px 3px var(--ind,8px);position:relative;width:calc(100% - 16px - var(--ind,8px))}'
		. '.hline span{display:none;position:absolute;left:0;top:-9px;background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:0 6px;font-size:11px;color:var(--muted);white-space:nowrap}'
		. '.hline:hover span,.hline:focus-visible span{display:block}.hline:focus-visible{outline:2px solid var(--acc)}'
		. '.cmenu{position:fixed;z-index:10;min-width:200px;background:var(--bg);color:var(--fg);border:1px solid var(--line);border-radius:8px;box-shadow:0 4px 16px #0003;padding:4px 0}'
		. '.cmenu button{all:unset;display:block;box-sizing:border-box;width:100%;padding:6px 14px;cursor:pointer}.cmenu button:hover,.cmenu button:focus{background:var(--sel)}'
		. '.cmenu button[disabled]{color:var(--muted);cursor:default;background:none}.cmenu .sep{height:1px;background:var(--line);margin:4px 0}'
		. '@media (max-width:760px){main{display:block}.split{display:none}.pane{width:100%!important;height:100%}'
		. '#n4o[data-level="1"] #p2,#n4o[data-level="1"] #p3,#n4o[data-level="2"] #p1,#n4o[data-level="2"] #p3,#n4o[data-level="3"] #p1,#n4o[data-level="3"] #p2{display:none}'
		. '#n4o.c1 #p1,#n4o.c2 #p2{display:block}.collapse,.showall,header .ro{display:none!important}.back{display:inline}header{flex-wrap:wrap}header input{flex:1 1 100%}}';

	private const NOTE_CSS = 'body{font:15px/1.55 system-ui,sans-serif;color:#222;margin:16px;overflow-wrap:anywhere}'
		. 'img{max-width:100%;height:auto}pre{background:#f6f8fa;padding:8px;overflow:auto}code{background:#f6f8fa;padding:0 2px}'
		. 'table{border-collapse:collapse}td,th{border:1px solid #ccc;padding:3px 6px}blockquote{border-left:4px solid #ddd;margin:0;padding-left:12px;color:#555}'
		. '.n4a-notice{border-left:4px solid #b45309;background:#fff7ed;padding:8px 12px}'
		. '@media (prefers-color-scheme:dark){body{background:#171717;color:#ebebeb}pre,code{background:#262626}a{color:#5cc8ff}.n4a-notice{background:#3a2a17}}'
		. '@media print{body{margin:0}}';

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private IndexStore $store,
		private IURLGenerator $urlGenerator,
		private Origins $origins,
		private Index $index,
		private OnlineSettings $settings,
		private IJobList $jobs,
		private IL10N $l,
	) {
		parent::__construct($appName, $request);
	}

	/** The online view's page. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function page(): Response {
		$user = $this->user(true);
		if ($user instanceof Response) {
			return $user;
		}
		$script = $this->origins->app('online/app.js');
		$e = [Sanitizer::class, 'e'];
		$folder = $this->settings->folder($user->getUID());
		// Texts with placeholders keep them (%s, %1$s): the page script fills them in.
		$text = [
			'all' => $this->l->t('All notes'),
			'notebooks' => $this->l->t('Notebooks'),
			'tags' => $this->l->t('Tags'),
			'orphans' => $this->l->t('Without notebook'),
			'conflicts' => $this->l->t('Conflicts'),
			'untitled' => $this->l->t('(untitled)'),
			'encrypted' => $this->l->t('(encrypted)'),
			'noNotes' => $this->l->t('No notes.'),
			'more' => $this->l->t('Load %s more', ['%s']),
			'changed' => $this->l->t('Changed %s', ['%s']),
			'missing' => $this->l->t('There is no folder %s in your files. The sync folder can be changed in Personal settings > Note4ALL.', [$folder]),
			'building' => $this->l->t('Reading your notes for the first time: %1$s of %2$s files.', ['%1$s', '%2$s']),
			'updating' => $this->l->t('Updating: %1$s of %2$s changed files.', ['%1$s', '%2$s']),
			'unreadable' => $this->l->t('%s files of the sync folder could not be read (not Joplin items, or too large).', ['%s']),
			'noText' => $this->l->t('%s notes are not in the full-text search (too much text).', ['%s']),
			'error' => $this->l->t('Error: %s', ['%s']),
			'open' => $this->l->t('Open in Joplin'),
			'openTitle' => $this->l->t('Opens this note in the Joplin app on this device (the note must have been synced there).'),
			'note' => $this->l->t('Note'),
			'notes' => $this->l->t('Notes (%s)', ['%s']),
			'entries' => $this->l->t('%s notes', ['%s']),
			'due' => $this->l->t('due %s', ['%s']),
			'conflict' => $this->l->t('Conflict'),
			'attachments' => $this->l->t('Has attachments'),
			'copy' => $this->l->t('Copy link'),
			'copied' => $this->l->t('Link copied'),
			'filterAll' => $this->l->t('all of them'),
			'filterAny' => $this->l->t('any of them'),
			'clear' => $this->l->t('Clear filter'),
			'not' => $this->l->t('not %s', ['%s']),
			'remove' => $this->l->t('Remove %s from the filter', ['%s']),
			'toggleTag' => $this->l->t('Click: include or exclude this tag'),
			'addTag' => $this->l->t('Filter by tag %s', ['%s']),
			'tagPath' => $this->l->t('Tag %s · across all notebooks', ['%s']),
			'filterPath' => $this->l->t('Tag filter · across all notebooks'),
			'searchPath' => $this->l->t('Search “%s” · across all notebooks', ['%s']),
			'matchTags' => $this->l->t('Matching tags'),
			'inNotebook' => $this->l->t('Notebook %s', ['%s']),
			'hide' => $this->l->t('Hide'),
			'hideTitle' => $this->l->t('Hide this notebook and its sub-notebooks (only in this view, Joplin is not changed)'),
			'unhide' => $this->l->t('Show again'),
			'unhideSub' => $this->l->t('Show hidden sub-notebooks'),
			'unhideAll' => $this->l->t('Show all'),
			'hiddenCount' => $this->l->t('%s notebooks hidden', ['%s']),
			'hiddenManage' => $this->l->t('show / manage'),
			'hiddenHere' => $this->l->t('%s hidden · show', ['%s']),
			'menu' => $this->l->t('Notebook menu'),
			'expand' => $this->l->t('Expand or collapse %s', ['%s']),
			'mOpen' => $this->l->t('Open'),
			'mShowIn' => $this->l->t('Show in notebook'),
			'mByTags' => $this->l->t('Filter by the tags of this note'),
			'mPrint' => $this->l->t('Print / save as PDF'),
			'mHideNote' => $this->l->t('Hide note'),
			'mUnhideNote' => $this->l->t('Show note again'),
			'mMove' => $this->l->t('Move … (soon)'),
			'mShare' => $this->l->t('Share … (soon)'),
			'mFilter' => $this->l->t('Filter by this tag'),
			'mExclude' => $this->l->t('Exclude notes with this tag'),
			'mOnly' => $this->l->t('Only this tag'),
			'mHideTag' => $this->l->t('Hide tag'),
			'mUnhideTag' => $this->l->t('Show tag again'),
			'hiddenNotes' => $this->l->t('%s notes hidden · show', ['%s']),
			'hiddenTags' => $this->l->t('%s tags hidden · show', ['%s']),
		];
		$title = $this->l->t('Note4ALL Online');
		$back = $e($this->l->t('Back'));
		$collapse = $e($this->l->t('Collapse column'));
		$prefs = ['layout' => $this->settings->layout($user->getUID())];
		foreach (OnlineSettings::HIDDEN_PARAMS as $key => $kind) {
			$prefs[$key] = $this->settings->hidden($user->getUID(), $kind);
		}
		$html = '<!DOCTYPE html><html lang="' . $e(str_replace('_', '-', $this->l->getLanguageCode())) . '"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $e($title) . '</title>'
			. '<style>' . self::PAGE_CSS . '</style></head><body><div id="n4o" data-level="1" data-base="' . $e($this->origins->app('online/')) . '"'
			. ' data-token="' . $e((string)\OCP\Util::callRegister()) . '"'
			. ' data-prefs="' . $e((string)json_encode($prefs)) . '"'
			. ' data-l10n="' . $e((string)json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '">'
			. '<header><h1>Note4<b>ALL</b> Online</h1><input id="q" type="search" placeholder="' . $e($this->l->t('Search title, text and tags (#tag)'))
			. '" aria-label="' . $e($this->l->t('Search title, text and tags (#tag)')) . '" autocomplete="off">'
			. '<span class="ro">' . $e($this->l->t('Read only · no copy in the browser')) . '</span></header><main>'
			. '<section class="pane" id="p1" aria-label="' . $e($this->l->t('Notebooks')) . '"><div class="ptitle"><span>' . $e($this->l->t('Notebooks'))
			. '</span><button type="button" class="collapse" data-col="1" title="' . $collapse . '" aria-label="' . $collapse . '">«</button></div>'
			. '<nav id="tree" aria-label="' . $e($this->l->t('Notebooks')) . '"><div class="empty">' . $e($this->l->t('Loading …')) . '</div></nav></section>'
			. '<div class="split" id="s1" tabindex="0" role="separator" aria-orientation="vertical" aria-label="' . $e($this->l->t('Width of column %s', ['1'])) . '"></div>'
			. '<section class="pane" id="p2" aria-label="' . $e($this->l->t('Content')) . '"><div class="ptitle"><span><button type="button" class="back" data-to="1">‹ ' . $back . '</button> '
			. $e($this->l->t('Content')) . '</span><button type="button" class="collapse" data-col="2" title="' . $collapse . '" aria-label="' . $collapse . '">«</button></div>'
			. '<div class="crumb" id="crumb"></div><div id="filter"></div><div id="list" aria-label="' . $e($this->l->t('Notes')) . '"></div></section>'
			. '<div class="split" id="s2" tabindex="0" role="separator" aria-orientation="vertical" aria-label="' . $e($this->l->t('Width of column %s', ['2'])) . '"></div>'
			. '<section class="pane" id="p3" aria-label="' . $e($this->l->t('Note')) . '"><div class="ptitle"><span><button type="button" class="back" data-to="2">‹ ' . $back . '</button> '
			. $e($this->l->t('Note')) . '</span><button type="button" class="showall">» ' . $e($this->l->t('Show all columns')) . '</button></div>'
			. '<main id="reader"><div class="empty">' . $e($this->l->t('Select a note.')) . '</div></main></section></main></div>'
			. '<script src="' . $e($script) . '"></script></body></html>';
		$note = $this->origins->app('online/note/');
		$csp = "default-src 'none'; script-src " . $script . "; style-src 'sha256-" . base64_encode(hash('sha256', self::PAGE_CSS, true)) . "'; "
			. 'connect-src ' . $this->origins->app('online/api/') . '; frame-src ' . $note . '; child-src ' . $note . '; '
			// data: only for notebook icons: PNG/JPEG/GIF/WebP decoded, checked (type, size) and written as a new data URL by the server (Marks; the image is not re-encoded), never SVG
			. "img-src data:; form-action 'none'; frame-ancestors 'none'; base-uri 'none'";
		$r = new OnlineResponse($html, 'text/html; charset=utf-8', $csp);
		$r->addHeader('Cross-Origin-Opener-Policy', 'same-origin');
		return $r;
	}

	/** The page's script (a file of the app; the page's policy allows exactly this URL). */
	#[PublicPage]
	#[NoCSRFRequired]
	public function script(): Response {
		if ($this->origins->onNotes()) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$js = (string)file_get_contents(__DIR__ . '/../../online/online.js');
		return new OnlineResponse($js, 'text/javascript; charset=utf-8', "default-src 'none'; frame-ancestors 'none'");
	}

	/**
	 * Notebooks (nested) with note counts, and the counts of the virtual lists. While the first index is built:
	 * `building` with the progress (and the background job queued); the page asks again.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function tree(): Response {
		$t0 = hrtime(true);
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$idx = $this->load($user->getUID());
		if ($idx === null) {
			return OnlineResponse::json(['folders' => [], 'missing' => true]);
		}
		$progress = ['done' => $idx['total'] - count($idx['pending']), 'total' => $idx['total']];
		if (!$idx['built']) {
			return OnlineResponse::json(['folders' => [], 'building' => $progress, 'index' => $this->index->stats],
				'index;dur=' . ($this->index->stats['total_ms'] ?? 0));
		}
		$folders = [];
		$counts = [];
		$all = $conflicts = $orphans = $encrypted = 0;
		$uid = $user->getUID();
		$hidden = $this->hiddenFolders($uid, $idx['items']);
		$hiddenRoots = array_flip($this->settings->hidden($uid));
		$hiddenNotes = array_flip($this->settings->hidden($uid, 'notes'));
		$hiddenTags = array_flip($this->settings->hidden($uid, 'tags'));
		foreach ($idx['items'] as $id => $r) {
			if ($r['t'] === SyncItem::FOLDER && !($r['f'] & 1)) {
				$folders[$id] = ['id' => $id, 'parent' => $r['p'], 'title' => $r['n'], 'enc' => (bool)($r['f'] & 4)]
					+ array_intersect_key($r['mk'] ?? [], ['icon' => 1, 'color' => 1, 'mark' => 1, 'order' => 1, 'favorite' => 1]);
			}
		}
		$visibleNotes = [];
		foreach ($idx['items'] as $nid => $r) {
			if ($r['t'] !== SyncItem::NOTE || ($r['f'] & 1)) {
				continue;
			}
			if (isset($hiddenNotes[$nid])) { // hidden note: counted nowhere
				continue;
			}
			if (isset($hidden[$r['p']])) { // in a hidden notebook: counted only there
				$counts[$r['p']] = ($counts[$r['p']] ?? 0) + (($r['f'] & 2) ? 0 : 1);
				continue;
			}
			if ($r['f'] & 2) {
				$conflicts++;
				continue;
			}
			$all++;
			$visibleNotes[$nid] = true;
			if ($r['f'] & 4) {
				$encrypted++;
			}
			if (isset($folders[$r['p']])) {
				$counts[$r['p']] = ($counts[$r['p']] ?? 0) + 1;
			} else {
				$orphans++;
			}
		}
		// Unknown parents and parent loops in broken data (own parent, A <-> B): those notebooks at the top level.
		$parents = Marks::folderParents(array_map(fn ($f) => $f['parent'], $folders));
		foreach ($folders as $id => &$f) {
			$f['count'] = $counts[$id] ?? 0;
			$f['total'] = $f['count'];
			$f['parent'] = $parents[(string)$id] ?? '';
		}
		unset($f);
		// Notes in the notebook and all notebooks below it (no loops left; the depth limit stays as a guard).
		foreach ($counts as $id => $c) {
			for ($p = $folders[$id]['parent'] ?? '', $depth = 0; $p !== '' && $depth < 100; $p = $folders[$p]['parent'], $depth++) {
				if (isset($hidden[$id]) && !isset($hidden[$p])) {
					break; // notes of a hidden notebook do not count in the visible ones above it
				}
				$folders[$p]['total'] += $c;
			}
		}
		$list = [];
		$hiddenList = [];
		foreach ($folders as $id => $f) {
			if (isset($hidden[$id])) {
				$hiddenList[] = $f + ['root' => isset($hiddenRoots[$id])];
			} else {
				$list[] = $f;
			}
		}
		usort($list, [Marks::class, 'compare']); // the Multitool plugin's order first, then by title
		usort($hiddenList, [Marks::class, 'compare']);
		$stats = $this->index->stats;
		$total = round((hrtime(true) - $t0) / 1e6, 1);
		$tags = [];
		foreach ($this->noteTags($idx['items']) as $nid => $ids) {
			if (!isset($visibleNotes[$nid])) { // conflicts and notes of hidden notebooks do not count
				continue;
			}
			foreach ($ids as $tid) {
				$tags[$tid] = ($tags[$tid] ?? 0) + 1;
			}
		}
		$tagList = [];
		$hiddenTagList = [];
		foreach ($tags as $tid => $c) {
			$r = $idx['items'][$tid];
			$t = ['id' => $tid, 'title' => $r['n'], 'enc' => (bool)($r['f'] & 4), 'count' => $c];
			if (isset($hiddenTags[$tid])) {
				$hiddenTagList[] = $t;
			} else {
				$tagList[] = $t;
			}
		}
		usort($tagList, fn ($a, $b) => strnatcasecmp($a['title'], $b['title']));
		usort($hiddenTagList, fn ($a, $b) => strnatcasecmp($a['title'], $b['title']));
		$out = ['folders' => $list, 'hidden' => $hiddenList, 'tags' => $tagList, 'hiddenTags' => $hiddenTagList, 'all' => $all, 'conflicts' => $conflicts, 'orphans' => $orphans,
			'encrypted' => $encrypted, 'items' => count($idx['items']), 'index' => $stats,
			'unreadable' => count($idx['bad'] ?? []), 'noText' => count($idx['noText'] ?? [])];
		if (!$idx['complete']) {
			$out['updating'] = $progress;
		}
		return OnlineResponse::json($out, 'index;dur=' . ($stats['total_ms'] ?? 0) . ', total;dur=' . $total);
	}

	/**
	 * Notes of a notebook or of a virtual list (all, conflicts, without notebook), or of all notebooks when searching
	 * (q: words in title, text or tag names, `#prefix` for tag names) or filtering by tags (inc: tag ids, all of them
	 * or with mode=any any of them; exc: none of these). Search and tag filter combine; with either, a notebook or
	 * list does not narrow it down. Conflicts only in view=conflicts.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function notes(string $folder = '', string $view = '', string $q = '', string $inc = '', string $exc = '',
		string $mode = 'all', int $offset = 0): Response {
		$t0 = hrtime(true);
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$include = Search::ids($inc, true);
		$exclude = Search::ids($exc, true);
		if (($folder !== '' && !preg_match(SyncItem::ID, $folder)) || $include === null || $exclude === null
			|| !in_array($view, ['', 'all', 'conflicts', 'orphans'], true) || !in_array($mode, ['all', 'any'], true)
			|| mb_strlen($q) > 200 || $offset < 0) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$uid = $user->getUID();
		$idx = $this->load($uid);
		$items = ($idx['built'] ?? false) ? $idx['items'] : [];
		$query = Search::parse($q);
		$searching = $query['words'] !== [] || $query['tags'] !== [];
		$filtering = $include !== [] || $exclude !== [];
		$textHits = $this->index->textHits($uid, $query['words']); // words found in each note's text
		$noteTags = $this->noteTags($items);
		$hidden = $this->hiddenFolders($uid, $items);
		$hiddenNotes = array_flip($this->settings->hidden($uid, 'notes'));
		$hiddenTags = array_flip($this->settings->hidden($uid, 'tags'));
		$tagTitles = [];
		foreach ($items as $id => $r) {
			if ($r['t'] === SyncItem::TAG && !($r['f'] & 1) && !($r['f'] & 4) && !isset($hiddenTags[$id])) {
				$tagTitles[$id] = $r['n'];
			}
		}
		$hits = [];
		$hiddenHits = [];
		foreach ($items as $id => $r) {
			if ($r['t'] !== SyncItem::NOTE || ($r['f'] & 1)) {
				continue;
			}
			$conflict = (bool)($r['f'] & 2);
			$tags = $noteTags[$id] ?? [];
			if (isset($hidden[$r['p']]) && ($searching || $filtering || $view !== '')) {
				continue; // hidden notebooks: only when opened themselves
			}
			if ($searching || $filtering) {
				$ok = !$conflict && (!$filtering || Search::tagFilter($tags, $include, $exclude, $mode))
					&& (!$searching || Search::matches($r['n'], '', self::titles($tagTitles, $tags), $query, $textHits[$id] ?? []));
			} else {
				$ok = match (true) {
					$view === 'conflicts' => $conflict,
					$view === 'all' => !$conflict,
					$view === 'orphans' => !$conflict && !$this->isFolder($items, $r['p']),
					default => !$conflict && $r['p'] === $folder,
				};
			}
			if ($ok) {
				$att = false;
				foreach ($r['l'] ?? [] as $lid) {
					if (($items[$lid]['t'] ?? 0) === SyncItem::RESOURCE && !($items[$lid]['f'] & 1)) {
						$att = true;
						break;
					}
				}
				$hit = ['id' => $id, 'title' => $r['n'], 'updated' => $r['u'], 'folder' => $r['p'],
					'todo' => (bool)($r['f'] & 8), 'done' => (bool)($r['f'] & 16), 'enc' => (bool)($r['f'] & 4),
					'due' => $r['due'] ?? 0, 'conflict' => $conflict, 'attachments' => $att,
					'tags' => array_values(array_filter($tags, fn ($t) => !isset($hiddenTags[$t])))];
				if (isset($hiddenNotes[$id])) {
					$hiddenHits[] = $hit; // hidden by the user: listed apart, to show them again
				} else {
					$hits[] = $hit;
				}
			}
		}
		if ($folder !== '' && !$searching && !$filtering && $view === '') {
			// Subpages of the Multitool plugin: parent note per note, only notes of this notebook, loops broken.
			$parents = Marks::effectiveParents($items[$folder]['mk']['subpages'] ?? [], array_column($hits, 'id'));
			foreach ($hits as &$h) {
				if (isset($parents[$h['id']])) {
					$h['parent'] = $parents[$h['id']];
				}
			}
			unset($h);
		}
		usort($hits, fn ($a, $b) => $b['updated'] <=> $a['updated']);
		$total = count($hits);
		$page = array_slice($hits, $offset, self::LIST_LIMIT);
		usort($hiddenHits, fn ($a, $b) => $b['updated'] <=> $a['updated']);
		$out = ['notes' => $page, 'total' => $total, 'offset' => $offset, 'hidden' => array_slice($hiddenHits, 0, self::LIST_LIMIT),
			'hiddenTotal' => count($hiddenHits)];
		if ($searching) {
			$out['tags'] = Search::matchingTags($tagTitles, $query);
		}
		return OnlineResponse::json($out, 'index;dur=' . ($this->index->stats['total_ms'] ?? 0)
			. ', text;dur=' . ($this->index->stats['text_ms'] ?? 0) . ', total;dur=' . round((hrtime(true) - $t0) / 1e6, 1));
	}

	/** One note as a document of its own, rendered and sanitized, for the page's sandboxed iframe. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function note(string $id, string $formatted = ''): Response {
		$t0 = hrtime(true);
		$user = $this->docUser();
		if ($user instanceof Response) {
			return $user;
		}
		if (!preg_match(SyncItem::ID, $id)) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$uid = $user->getUID();
		$idx = $this->load($uid);
		$row = $idx['items'][$id] ?? null;
		if ($row === null || $row['t'] !== SyncItem::NOTE || ($row['f'] & 1)) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if ($row['f'] & 4) {
			$body = '<p class="n4a-notice">' . Sanitizer::e($this->l->t('This note is end-to-end encrypted (Joplin E2EE). The online view cannot decrypt it; the key stays in your Joplin apps.')) . '</p>';
		} else {
			$raw = $this->index->readNote($uid, $id, self::MAX_NOTE + 1);
			$large = $raw !== null && strlen($raw) > self::MAX_NOTE;
			if ($large) { // cut: props from the file's end, the beginning of the text from what was read
				$tail = $this->index->readNoteTail($uid, $id, 65536);
				$item = $tail === null ? null : SyncItem::parseLarge($raw, $tail);
			} else {
				$item = $raw === null ? null : SyncItem::parse($raw);
			}
			if ($item === null || $item['id'] !== $id) {
				return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
			}
			$items = $idx['items'];
			$sanitizer = new Sanitizer(
				fn (string $rid) => $this->origins->app('online/res/' . $rid),
				fn (string $nid) => $this->origins->app('online/') . '#note=' . $nid,
				function (string $rid) use ($items): ?array {
					$r = $items[$rid] ?? null;
					return match ($r['t'] ?? null) {
						SyncItem::NOTE => ($r['f'] & 1) ? null : ['kind' => 'note'],
						SyncItem::RESOURCE => ['kind' => 'resource', 'mime' => $r['mime'] ?? ''],
						default => null,
					};
				},
				'[' . $this->l->t('Image: %s', ['%s']) . ']',
			);
			$renderer = new Renderer($sanitizer);
			$size = strlen($item['body']);
			// "Show formatted" (D-bc4): only for this request, only up to Renderer::MAX_FORMATTED, one at a time per user.
			$askFormatted = $formatted === '1' && !$large && $size <= Renderer::MAX_FORMATTED;
			$claimed = $askFormatted && $this->store->claimFormatted($uid);
			try {
				$body = $renderer->body($item['body'], $item['markup'], $claimed);
			} finally {
				if ($claimed) {
					$this->store->releaseFormatted();
				}
			}
			if ($askFormatted && !$claimed) {
				$body = '<p class="n4a-notice n4a-busy">' . Sanitizer::e($this->l->t('Another note is being formatted right now; this one is shown as plain text. Try again in a moment.')) . '</p>' . $body;
			} elseif ($renderer->plain && ($renderer->why === 'complex' || $askFormatted)) {
				$body = '<p class="n4a-notice n4a-complex">' . Sanitizer::e($this->l->t('This note is too complex to be formatted here; it is shown as plain text.')) . '</p>' . $body;
			} elseif ($renderer->plain) {
				$button = !$large && $size <= Renderer::MAX_FORMATTED
					// a link, not a script: the note document runs none (CSP script-src 'none'); GET, nothing stored
					? ' <a class="n4a-fmt" href="?formatted=1">' . Sanitizer::e($this->l->t('Show formatted')) . '</a>' : '';
				$body = '<p class="n4a-notice">' . Sanitizer::e($this->l->t('This note is too large to be formatted automatically; it is shown as plain text.')) . $button . '</p>' . $body;
			}
			if ($large || strlen($item['body']) > Renderer::MAX_PLAIN) {
				$body = '<p class="n4a-notice">' . Sanitizer::e($this->l->t('This note is very large; only its beginning is shown.')) . '</p>' . $body;
			}
		}
		$html = '<!DOCTYPE html><html lang="' . Sanitizer::e(str_replace('_', '-', $this->l->getLanguageCode())) . '"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">'
			. '<style>' . self::NOTE_CSS . '</style></head><body><article>' . $body . '</article></body></html>';
		$res = $this->origins->app('online/res/');
		$csp = "default-src 'none'; img-src " . $res . " data:; style-src 'sha256-" . base64_encode(hash('sha256', self::NOTE_CSS, true)) . "'; "
			. "script-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'; "
			// allow-modals only so that the page can print the note (no script can run in it to open a dialog)
			. 'sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation allow-modals';
		$r = new OnlineResponse($html, 'text/html; charset=utf-8', $csp);
		$r->addHeader('Server-Timing', 'index;dur=' . ($this->index->stats['total_ms'] ?? 0) . ', total;dur=' . round((hrtime(true) - $t0) / 1e6, 1));
		return $r;
	}

	/** An attachment's data, streamed (images inline, everything else as a download), only when asked for. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function resource(string $id): Response {
		$user = $this->docUser();
		if ($user instanceof Response) {
			return $user;
		}
		if (!preg_match(SyncItem::ID, $id)) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$uid = $user->getUID();
		$idx = $this->load($uid);
		$row = $idx['items'][$id] ?? null;
		if ($row === null || $row['t'] !== SyncItem::RESOURCE || ($row['f'] & 1)) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if (($row['f'] & 4) || !empty($row['be'])) {
			return OnlineResponse::text(Http::STATUS_FORBIDDEN, 'Encrypted attachment');
		}
		$open = $this->index->openResource($uid, $id);
		if ($open === null) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$mime = strtolower((string)($row['mime'] ?? ''));
		$inline = in_array($mime, self::INLINE_IMAGES, true);
		$r = new OnlineResponse(null, $inline ? $mime : 'application/octet-stream', "default-src 'none'; frame-ancestors 'none'; sandbox");
		$name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $row['n'] !== '' ? $row['n'] : $id) ?: $id;
		$r->addHeader('Content-Disposition', ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
		return $r->withStream($open[0], $open[1]);
	}

	/** The index, one step further; queues the background job while it is incomplete. */
	private function load(string $uid): ?array {
		$idx = $this->index->load($uid, self::STEP_SECONDS);
		if ($idx !== null && !$idx['complete']) {
			$this->jobs->add(BuildOnlineIndex::class, ['uid' => $uid]);
		}
		return $idx;
	}

	/**
	 * Titles of the given tag ids that are in $tagTitles (id => title), without building a set per note.
	 * @param array<string, string> $tagTitles
	 * @param list<string> $ids
	 * @return list<string>
	 */
	private static function titles(array $tagTitles, array $ids): array {
		$out = [];
		foreach ($ids as $id) {
			if (isset($tagTitles[$id])) {
				$out[] = $tagTitles[$id];
			}
		}
		return $out;
	}

	/**
	 * Tag ids per note: note-tag links whose note and tag exist and are not deleted (a tag in the trash or a deleted
	 * link does not count).
	 * @return array<string, list<string>>
	 */
	private function noteTags(array $items): array {
		$out = [];
		foreach ($items as $r) {
			if ($r['t'] !== SyncItem::NOTE_TAG || ($r['f'] & 1)) {
				continue;
			}
			$note = $r['note'] ?? '';
			$tag = $r['tag'] ?? '';
			if (($items[$tag]['t'] ?? 0) === SyncItem::TAG && !($items[$tag]['f'] & 1)
				&& ($items[$note]['t'] ?? 0) === SyncItem::NOTE && !($items[$note]['f'] & 1)) {
				$out[$note][$tag] = true; // a set: many links of one note stay linear
			}
		}
		return array_map(fn ($set) => array_map('strval', array_keys($set)), $out);
	}

	/**
	 * Stores the page's settings as Nextcloud user settings (nothing is kept in the browser, nothing in Joplin's data):
	 * column widths and collapsed columns (w1, w2, c1, c2) and what is hidden (hidden: notebooks, hiddenNotes,
	 * hiddenTags: lists of ids). Logged-in
	 * users only, with Nextcloud's CSRF token (header requesttoken) and the X-Note4ALL header; JSON body with some of
	 * these keys. Changes no file. Answers the stored settings.
	 */
	#[PublicPage] // login checked here (apiUser), so that the notes address answers 404; the CSRF check stays
	public function savePrefs(): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$uid = $user->getUID();
		// Nextcloud parses the JSON body into the request parameters; only the settings' own keys are taken.
		$params = $this->request->getParams();
		$layout = array_intersect_key($params, OnlineSettings::LAYOUT_DEFAULT);
		$lists = array_intersect_key($params, OnlineSettings::HIDDEN_PARAMS);
		if (($layout === [] && $lists === []) || ($layout !== [] && OnlineSettings::normalizeLayout($layout) === null)) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		foreach ($lists as $v) {
			if (OnlineSettings::normalizeHidden($v) === null) {
				return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
			}
		}
		if ($layout !== []) {
			$this->settings->setLayout($uid, $layout);
		}
		foreach ($lists as $key => $v) {
			$this->settings->setHidden($uid, $v, OnlineSettings::HIDDEN_PARAMS[$key]);
		}
		$out = ['layout' => $this->settings->layout($uid)];
		foreach (OnlineSettings::HIDDEN_PARAMS as $key => $kind) {
			$out[$key] = $this->settings->hidden($uid, $kind);
		}
		return OnlineResponse::json($out);
	}

	/** Notebooks hidden by the user (with their sub-notebooks), as a set of ids. */
	private function hiddenFolders(string $uid, array $items): array {
		$hidden = $this->settings->hidden($uid);
		if ($hidden === []) {
			return [];
		}
		$parentOf = [];
		foreach ($items as $id => $r) {
			if ($r['t'] === SyncItem::FOLDER && !($r['f'] & 1)) {
				$parentOf[$id] = $r['p'];
			}
		}
		return Marks::hiddenFolders($parentOf, $hidden);
	}

	private function isFolder(array $items, string $id): bool {
		return isset($items[$id]) && $items[$id]['t'] === SyncItem::FOLDER && !($items[$id]['f'] & 1);
	}

	/**
	 * The logged-in Nextcloud user, or the refusal. Never on the notes address (404 there: the online view must not
	 * lead to a Nextcloud login on it). Without login: the page goes to the login, everything else gets 401.
	 */
	private function user(bool $page): IUser|Response {
		if ($this->origins->onNotes()) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$user = $this->userSession->getUser();
		if ($user !== null) {
			return $user;
		}
		if ($page) {
			return new RedirectResponse($this->urlGenerator->linkToRoute('core.login.showLoginForm',
				['redirect_url' => $this->urlGenerator->linkToRoute('note4all.online.page')]));
		}
		return OnlineResponse::text(Http::STATUS_UNAUTHORIZED, 'Not logged in');
	}

	private function crossSite(): bool {
		// 'none' (typed or bookmarked URL) and 'same-origin' are fine; another site, also a sibling subdomain, is not.
		return in_array($this->request->getHeader('Sec-Fetch-Site'), ['cross-site', 'same-site'], true);
	}

	/** For the JSON endpoints: own header (no cross-site request can send it without a preflight), same origin, login. */
	private function apiUser(): IUser|Response {
		if ($this->request->getHeader('X-Note4ALL') !== '1') {
			return OnlineResponse::text(Http::STATUS_PRECONDITION_FAILED, 'Header missing');
		}
		if ($this->crossSite()) {
			return OnlineResponse::text(Http::STATUS_FORBIDDEN, 'Cross-site request');
		}
		return $this->user(false);
	}

	/** For the note document and attachments (loaded by the iframe / img, no custom header possible): same origin, login. */
	private function docUser(): IUser|Response {
		if ($this->crossSite()) {
			return OnlineResponse::text(Http::STATUS_FORBIDDEN, 'Cross-site request');
		}
		return $this->user(false);
	}
}
