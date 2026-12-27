<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\BackgroundJob\BuildOnlineIndex;
use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Online\BlockDiff;
use OCA\Note4All\Online\Graph;
use OCA\Note4All\Online\ImageMeta;
use OCA\Note4All\Online\Index;
use OCA\Note4All\Online\IndexStore;
use OCA\Note4All\Online\Links;
use OCA\Note4All\Online\Marks;
use OCA\Note4All\Online\Renderer;
use OCA\Note4All\Online\Sanitizer;
use OCA\Note4All\Online\Search;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Online\Theme;
use OCA\Note4All\Online\TrashGroups;
use OCA\Note4All\Online\Versions;
use OCA\Note4All\Service\OnlineSettings;
use OCA\Note4All\Service\Origins;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Settings\IManager as ISettingsManager;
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
	/** The user guide (docs/guide.<lang>.md of the public repository); help popovers link to its sections. */
	private const GUIDE = 'https://github.com/notDIRK/note4all/blob/main/docs/guide.';
	/** Header colour, also the web app's theme colour (manifest, meta theme-color). */
	private const THEME = '#1a1a1a';
	private const PWA_ICONS = ['192.png', '512.png', 'maskable-512.png', 'apple-180.png'];
	private const LIST_LIMIT = 500;
	private const STEP_SECONDS = 1.5;
	private const INLINE_IMAGES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/bmp'];

	/**
	 * Look of the page: Nextcloud's light/dark colours (own variables, the page is not a Nextcloud template), accent
	 * as the approved mockup (.planning). Three columns with draggable separators; narrow screens show one level
	 * at a time (data-level) with a back button.
	 */
	private const PAGE_CSS = ':root{--due:var(--danger);--fresh:var(--note)}'
		// the network view (0.6 B36, online/graph.js): graph and mind map in column 3
		. '#graph{flex:1;display:flex;flex-direction:column;min-height:0;background:var(--bg);color:var(--fg)}#graph .sr{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}'
		. '#graph .gtool{display:flex;align-items:center;flex-wrap:wrap;gap:6px 10px;padding:6px 0 8px;border-bottom:1px solid var(--line);font-size:12.5px;color:var(--muted)}'
		. '#graph .seg{display:inline-flex;border:1px solid var(--line);border-radius:8px;padding:2px;background:var(--bg2)}'
		. '#graph .seg button{border:0;background:none;color:var(--muted);font:500 12.5px var(--fb);padding:4px 10px;border-radius:6px;cursor:pointer;min-height:30px;white-space:nowrap}'
		. '#graph .seg button[aria-pressed=true]{background:var(--bg);color:var(--fg);font-weight:700;box-shadow:0 1px 2px rgba(0,0,0,.15)}'
		. '#graph button:focus-visible{outline:2px solid var(--ring);outline-offset:1px}'
		. '#graph .hint{flex:1 1 0;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:right}'
		. '#graph .gbtns{display:inline-flex;gap:4px;margin-left:auto}'
		. '#graph .gib{display:inline-flex;align-items:center;justify-content:center;gap:5px;border:1px solid var(--line);background:var(--bg);color:var(--fg);border-radius:8px;min-width:32px;min-height:32px;padding:0 7px;cursor:pointer;font:600 14px var(--fb)}'
		. '#graph .gib .gt{font:500 12.5px var(--fb)}#graph .gib[aria-pressed=true]{background:var(--sel)}#graph .gib:hover{background:var(--hov)}'
		. '#graph .gstage{flex:1;position:relative;min-height:240px;overflow:hidden;background-image:radial-gradient(var(--line) 1px,transparent 1px);background-size:18px 18px}'
		. '#graph .gmsg{padding:20px;color:var(--muted)}'
		. '#graph-svg{position:absolute;inset:0;width:100%;height:100%;display:block;touch-action:none;cursor:grab;user-select:none}#graph-svg.panning{cursor:grabbing}'
		. '#graph-svg text{font:12.5px var(--fb);fill:var(--fg);paint-order:stroke;stroke:var(--bg);stroke-width:3px;stroke-linejoin:round}'
		. '.gn{cursor:pointer;outline:none}.gn circle{stroke:var(--bg);stroke-width:1.5}.gn.me circle{stroke:var(--fg);stroke-width:3}.gn.me text{font-weight:700}#graph-svg .gn text{pointer-events:none}'
		. '.gn:focus-visible circle{stroke:var(--ring);stroke-width:4}#graph-svg.hl .gn:not(.nb){opacity:.25}'
		. '#graph-svg.many .gn text{display:none}#graph-svg.many .gn.lbl text,#graph-svg.many .gn.me text,#graph-svg.many.zoomed .gn text,#graph-svg.many.hl .gn.nb text,#graph-svg .gn:focus text{display:inline}'
		. '.ge{stroke:var(--muted);stroke-opacity:.5;stroke-width:1.2}#graph-svg.hl .ge{stroke-opacity:.1}#graph-svg.hl .ge.hl{stroke:var(--fg);stroke-opacity:1;stroke-width:2}.arh{fill:var(--muted)}'
		. '.mn{cursor:pointer;outline:none}.mn .box{fill:var(--bg);stroke:var(--line);stroke-width:1.5}#graph-svg .mn text{font-size:13px;stroke-width:0}'
		. '.mn.root .box{fill:var(--fg);stroke:var(--fg)}#graph-svg .mn.root text{fill:var(--bg);font-weight:700}'
		. '.mn:focus-visible .box,.mn:focus-visible circle{stroke:var(--ring);stroke-width:3}.mn:focus-visible text{text-decoration:underline}.lk{fill:none;stroke-width:1.8}'
		. '#graph .glegend{display:flex;flex-wrap:wrap;align-items:center;gap:4px 14px;padding:7px 0 0;border-top:1px solid var(--line);font-size:12.5px;color:var(--muted)}'
		. '#graph .glegend .sp{flex:1}#graph .dot{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:5px;background:var(--c);flex:none}'
		. '#graph-listv{flex:1;overflow:auto;margin:0;padding:6px 0;list-style:none;position:absolute;inset:0;background:var(--bg)}'
		. '#graph-listv button{display:flex;align-items:center;gap:8px;width:100%;text-align:left;border:0;background:none;color:var(--fg);padding:8px 10px;font:inherit;cursor:pointer;border-radius:6px;min-height:40px}'
		. '#graph-listv button:hover{background:var(--hov)}#graph-listv button[aria-current=true]{font-weight:700}#graph-listv .t{overflow-wrap:anywhere}#graph-listv .m{color:var(--muted);font-size:12px;margin-left:auto;white-space:nowrap}'
		. '@media (max-width:760px){#graph .seg button,#graph .gib{min-height:44px;min-width:44px}#graph .hint,#graph .gib .gt,#graph .glegend .lgt,#graph .gtool .lbl{display:none}#graph .gbtns{margin-left:0}}'
		. '*{box-sizing:border-box}html,body{margin:0;height:100%}'
		. 'body{font:14px/1.45 var(--fb);color:var(--fg);background:var(--bg)}'
		. '#n4o{height:100vh;display:flex;flex-direction:column}'
		. 'header{background:var(--hdr);color:var(--hdrfg);display:flex;align-items:center;gap:14px;padding:8px 14px;flex:none;border-bottom:1px solid var(--hdrline)}'
		. 'header input{flex:0 1 380px;min-width:0;border:1px solid var(--hdrline);border-radius:6px;padding:6px 10px;font:inherit;background:var(--hdrin);color:var(--hdrfg)}'
		. 'header input::placeholder{color:var(--hdrmuted);opacity:1}header input:focus-visible{outline:2px solid var(--hdracc);outline-offset:1px}'
		. 'header .ro{margin-left:auto;font:12px var(--fm);color:var(--hdrmuted);border:1px solid #4a4a4a;border-radius:12px;padding:2px 10px;white-space:nowrap}'
		. 'main{flex:1;display:flex;min-height:0}.pane{overflow:auto;min-width:0;background:var(--bg)}'
		. '#p1{width:260px;background:var(--bg2);flex:none}#p2{width:340px;flex:none}#p3{flex:1;display:flex;flex-direction:column}'
		. '.split{width:6px;cursor:col-resize;background:var(--line);flex:none;touch-action:none}'
		. '.split:hover,.split.drag{background:var(--acc)}.split:focus-visible{outline:2px solid var(--ring);outline-offset:-1px}'
		. '.ptitle{display:flex;align-items:center;justify-content:space-between;gap:6px;padding:6px 10px;font:700 11px/1.6 var(--fh);text-transform:uppercase;letter-spacing:1px;color:var(--muted);border-bottom:1px solid var(--line);position:sticky;top:0;background:inherit;z-index:1}'
		. 'button{font:inherit;color:inherit}.ptitle button{border:0;background:none;cursor:pointer;color:var(--muted);font:600 13px var(--fh);letter-spacing:0;padding:2px 6px;text-transform:none}'
		. '.back,.showall,.hidden{display:none}#n4o.c1 #p1,#n4o.c1 #s1,#n4o.c2 #p2,#n4o.c2 #s2{display:none}#n4o.c1 .showall,#n4o.c2 .showall{display:inline}'
		. '#tree ul{list-style:none;margin:0;padding:0}.node{display:flex;align-items:center;gap:6px;padding:3px 8px 3px var(--ind,8px);margin:1px 4px;border-radius:4px}'
		. '.node:hover{background:var(--hov)}.node.sel{background:var(--sel);font-weight:600;box-shadow:inset 4px 0 0 var(--selbar)}'
		. '.node>button.go{all:unset;cursor:pointer;flex:1;min-width:0;display:flex;align-items:center;gap:6px}.node>button.go:focus-visible{outline:2px solid var(--ring)}'
		. '.name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
		. '.tw{all:unset;cursor:pointer;width:14px;color:var(--muted);font-size:10px;text-align:center;flex:none}.tw:focus-visible{outline:2px solid var(--ring)}'
		. '.dot{width:10px;height:10px;border-radius:50%;flex:none;background:var(--c)}.ico{width:16px;text-align:center;flex:none}.ico img{width:16px;height:16px;vertical-align:middle}'
		. '.cnt{margin-left:auto;color:var(--muted);font:12px var(--fm)}.ptitle .refresh{margin-left:auto;font-size:15px;min-width:28px;min-height:28px}.ptitle .refresh[aria-busy=true]{opacity:.5}.hcnt{margin-left:4px;color:var(--muted);font:11px var(--fm);white-space:nowrap}.fav{color:#8a6100;font-size:11px}.st{color:var(--link);font-weight:700;width:12px;text-align:center}'
		. '.sec{padding:10px 12px 4px;font:700 12px var(--fh);color:var(--muted)}'
		. '.row{display:flex;gap:10px;align-items:flex-start;padding:8px 12px 8px var(--ind,12px);border-bottom:1px solid var(--line)}.row:hover{background:var(--hov)}.row.sel{background:var(--sel);box-shadow:inset 4px 0 0 var(--selbar)}.row.fresh{box-shadow:inset 4px 0 0 var(--mag);background:var(--fresh)}.row.fresh.sel{background:var(--sel)}'
		. '.row>button.go{all:unset;cursor:pointer;flex:1;min-width:0;display:flex;gap:10px;align-items:flex-start}.row>button.go:focus-visible{outline:2px solid var(--ring)}'
		// B12: the path of the note's notebook below the entry, cut at the front (rtl box, the parts ltr inside)
		. '.row:has(>.npath){flex-wrap:wrap;row-gap:2px}.npath{flex:1 0 100%;min-width:0;padding-left:26px;box-sizing:border-box;direction:rtl;text-align:left;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;font-size:12px;color:var(--link)}'
		. '.npath .pin{direction:ltr;unicode-bidi:isolate}.npath button{all:unset;cursor:pointer;color:var(--link)}.npath button:hover{text-decoration:underline}.npath button:focus-visible{outline:2px solid var(--ring);outline-offset:1px}.npath .psep{color:var(--muted)}'
		. '.row .t{font-weight:500;overflow-wrap:anywhere}.m{font:12px/1.45 var(--fm);color:var(--muted)}.row.done .t{text-decoration:line-through;color:var(--muted)}'
		. '.chk{width:15px;height:15px;border:1.5px solid var(--field);border-radius:3px;flex:none;margin-top:2px;display:flex;align-items:center;justify-content:center;font-size:11px}'
		. '.chk.on{background:#1f7a3f;border-color:#1f7a3f;color:#fff}.due{color:var(--due)}.enc{color:#b45309}'
		. '.tags{display:flex;flex-wrap:wrap;gap:4px;margin-top:3px}'
		// B22 (mockup head A): one quiet line under the title: time, notebook path, tags
		. '.nmeta{display:flex;flex-wrap:wrap;align-items:center;gap:4px 14px;font-size:12.5px;color:var(--muted);margin:2px 0 8px}'
		. '.nmeta .mi{display:inline-flex;align-items:center;gap:4px;min-height:24px}.nmeta .mi>.ic{width:14px;height:14px}'
		. '.nmeta .crumb{border:0;background:none;color:inherit;font:inherit;padding:2px 3px;border-radius:4px;cursor:pointer}'
		. '.nmeta .crumb:hover{color:var(--fg);background:var(--hov)}.nmeta .crumb:focus-visible{outline:2px solid var(--ring);outline-offset:1px}'
		. '.nmeta .sep{opacity:.7}.nmeta .tags{margin-top:0}.edit .nmeta{margin:4px 0 6px}'
		// B17: the two choices of "restore a version"
		. '.opts .opt{display:flex;gap:10px;align-items:flex-start;border:1px solid var(--line);border-radius:10px;padding:10px 12px;margin-top:8px;cursor:pointer}'
		. '.opts .opt.on{border-color:var(--acc);box-shadow:inset 0 0 0 1px var(--acc)}.opts .opt input{margin-top:3px}'
		. '.opts .opt b{display:block;font:600 14px var(--fh)}.opts .opt small{color:var(--muted)}'
		. '#restore-dlg .info{display:flex;gap:8px;align-items:flex-start;color:var(--muted);font-size:13px;margin:12px 0 0}'
		. '.tag{all:unset;cursor:pointer;display:inline-flex;align-items:center;gap:4px;font-size:11px;padding:0 7px;border-radius:9px;background:var(--chip);line-height:18px}.tag::before{content:"";width:7px;height:7px;border-radius:50%;background:var(--c);flex:none}'
		. '.tag:focus-visible{outline:2px solid var(--ring)}.tag.exc{text-decoration:line-through;opacity:.8}.tag .x{font-size:10px;opacity:.7}'
		. '.conf,.new{font:700 10px/16px var(--fh);letter-spacing:.5px;text-transform:uppercase;color:var(--badgefg);background:var(--mag);border-radius:4px;padding:0 6px}.new{margin-left:4px}'
		. '.crumb{font-size:12px;color:var(--muted);padding:6px 12px;border-bottom:1px solid var(--line)}.crumb button{all:unset;color:var(--link);cursor:pointer}'
		. '#filter{display:flex;flex-wrap:wrap;gap:6px;align-items:center;padding:6px 12px;border-bottom:1px solid var(--line)}#filter:empty{display:none}'
		. '#filter select,#filter .clear{font-size:12px;border:1px solid var(--field);background:var(--bg);border-radius:6px;padding:1px 6px;cursor:pointer}'
		. '.empty{padding:16px;color:var(--muted)}.more{all:unset;cursor:pointer;display:block;padding:8px 12px;color:var(--muted)}'
		. '#reader{flex:1;display:flex;flex-direction:column;min-height:0}#reader .head{padding:14px 22px 0}#reader h2{margin:0 0 4px;font:700 22px/1.25 var(--fh);overflow-wrap:anywhere}'
		. '.btns{display:flex;gap:8px;margin:10px 0 12px}.btn{border:1px solid var(--field);background:var(--bg);border-radius:6px;padding:5px 11px;cursor:pointer;font:600 13px/1.4 var(--fh);text-decoration:none;color:var(--fg)}.btn:hover{background:var(--hov)}'
		. '.btn.pri{background:var(--acc);border-color:var(--acc);color:var(--on)}.btn.pri:hover{background:var(--acch);border-color:var(--acch)}#reader iframe{flex:1;border:0;border-top:1px solid var(--line);width:100%;background:var(--bg)}'
		. '#progress{padding:12px}#progress progress{width:100%}'
		. '.hide{all:unset;cursor:pointer;opacity:0;font-size:12px;padding:0 2px}.node:hover .hide,.node:focus-within .hide,.ghost .hide{opacity:1}.hide:focus-visible{outline:2px solid var(--ring);opacity:1}'
		. '.ghost{opacity:.55}.row.ghost{background:var(--bg2)}'
		. '.hline{all:unset;cursor:pointer;display:block;height:0;border-top:3px double var(--muted);margin:3px 8px 3px var(--ind,8px);position:relative;width:calc(100% - 16px - var(--ind,8px))}'
		. '.hline span{display:none;position:absolute;left:0;top:-9px;background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:0 6px;font-size:11px;color:var(--muted);white-space:nowrap}'
		. '.hline:hover span,.hline:focus-visible span{display:block}.hline:focus-visible{outline:2px solid var(--ring)}'
		. '.cmenu{position:fixed;z-index:10;min-width:200px;background:var(--bg);color:var(--fg);border:1px solid var(--line);border-radius:8px;box-shadow:0 4px 16px #0003;padding:4px 0}'
		. '.cmenu button{all:unset;display:block;box-sizing:border-box;width:100%;padding:6px 14px;cursor:pointer}.cmenu button:hover,.cmenu button:focus{background:var(--sel)}'
		. '.cmenu button[disabled]{color:var(--muted);cursor:default;background:none}.cmenu .sep{height:1px;background:var(--line);margin:4px 0}'
		. '@media (max-width:760px){main{display:block}.split{display:none}.pane{width:100%!important;height:100%}'
		. '#n4o[data-level="1"] #p2,#n4o[data-level="1"] #p3,#n4o[data-level="2"] #p1,#n4o[data-level="2"] #p3,#n4o[data-level="3"] #p1,#n4o[data-level="3"] #p2{display:none}'
		. '#n4o.c1 #p1,#n4o.c2 #p2{display:block}.collapse,.showall,header .ro{display:none!important}.back{display:inline}header{flex-wrap:wrap}header input{flex:1 1 100%}}'
		// Share by link (0.3): icons, marks, pill, dialog, toast, overview "Shared" (mockup, icons)
		. '.sprite{position:absolute;width:0;height:0;overflow:hidden}'
		. '.ic{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.5;stroke-linecap:round;stroke-linejoin:round;vertical-align:-3px;flex:none}'
		. '.shm{display:inline-flex;color:var(--link);flex:none}.t .shm{margin-left:4px;vertical-align:-2px}.shm.soon{color:#b34a00}.shm.off{color:var(--muted)}'
		. '.shbar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:8px 0 0}'
		. '.pill{display:inline-flex;gap:4px;align-items:center;font-size:11px;padding:1px 8px;border-radius:9px;background:var(--sel);color:var(--fg);border:1px solid var(--acc)}'
		. '.pill.soon{background:#fff1e7;color:#b34a00;border-color:#f8c9a6}.pill.off{background:var(--chip);color:var(--muted);border-color:var(--line)}'
		. '.btn.red{color:var(--danger);border-color:#f0c4c2}.btn:disabled{opacity:.5;cursor:default}.btn .ic{margin-right:3px}'
		. '.ov{position:fixed;inset:0;background:#0006;display:flex;align-items:center;justify-content:center;z-index:20}'
		. '.dlg{background:var(--bg);color:var(--fg);border-radius:10px;width:min(480px,94vw);box-shadow:0 10px 40px #0005;max-height:92vh;overflow:auto}'
		. '.dlg h2{margin:0;font:700 17px/1.3 var(--fh);padding:14px 18px;border-bottom:1px solid var(--line);overflow-wrap:anywhere}'
		. '.dlg .bd{padding:14px 18px;display:grid;gap:12px}.dlg .ft{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;padding:12px 18px;border-top:1px solid var(--line)}'
		. '.dlg .lbl{font:600 12px var(--fh);color:var(--muted);display:block;margin-bottom:3px}.dlg .sp{flex:1}'
		. '.dlg input[type=text],.dlg input[type=password],.dlg input[type=number]{font:inherit;color:inherit;background:var(--bg);border:1px solid var(--field);border-radius:6px;padding:5px 8px}'
		// B27: the diagnostics text (read only, monospace, scrolls)
		. '.dlg textarea.diagt{display:block;box-sizing:border-box;width:100%;min-height:12em;font:12px/1.4 ui-monospace,monospace;color:inherit;background:var(--bg);border:1px solid var(--field);border-radius:6px;padding:6px 8px;resize:vertical;white-space:pre;overflow:auto}'
		. '.link{display:flex;gap:6px}.link input{flex:1;min-width:0;font-family:var(--fm);font-size:12px}'
		. '.warn{background:var(--note);border:1px solid var(--mag);border-left-width:4px;color:var(--fg);border-radius:6px;padding:8px 10px;font-size:12px}'
		. '.info{background:var(--bg2);border:1px solid var(--line);border-radius:6px;padding:8px 10px;font-size:12px;color:var(--muted)}'
		. '.err{background:#fdecec;border:1px solid #f0c4c2;color:#a3221d;border-radius:6px;padding:8px 10px;font-size:12px}'
		. '.hint{font-size:11px;color:var(--muted)}.sw2{display:flex;align-items:center;gap:8px;font-size:13px;margin-top:10px}'
		. '.sw{all:unset;cursor:pointer;display:inline-flex;align-items:center;gap:8px}.sw::before{content:"";width:40px;height:22px;box-sizing:border-box;border-radius:11px;border:2px solid var(--swoff);flex:none;background:radial-gradient(circle at 9px 50%,var(--swoff) 6px,transparent 6.5px)}'
		. '.sw[aria-checked="true"]::before{border-color:var(--swon);background:radial-gradient(circle at 27px 50%,var(--on) 6px,transparent 6.5px) var(--acc)}.sw:focus-visible{outline:2px solid var(--ring);outline-offset:2px}'
		. '#toast{position:fixed;bottom:18px;left:50%;transform:translateX(-50%);background:var(--toast);color:var(--toastfg);padding:8px 14px;border-radius:6px;font-size:13px;z-index:30}'
		. '#n4o.shared #p2,#n4o.shared #s2{display:none}#shared{padding:14px 18px;overflow:auto}#shared .top{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:8px}'
		. '#shared h2{margin:0;font:700 17px var(--fh)}#shared .top label{margin-left:auto}'
		. 'table.sh{border-collapse:collapse;width:100%;font-size:13px}table.sh th{text-align:left;font-size:11px;text-transform:uppercase;color:var(--muted);font-weight:600;padding:6px 8px;border-bottom:1px solid var(--line)}'
		. 'table.sh td{padding:8px;border-bottom:1px solid var(--line);vertical-align:top}table.sh .act{display:flex;flex-wrap:wrap;gap:4px}tr.off td{opacity:.6}tr.off td:last-child{opacity:1}'
		. '.sts{font-size:11px;padding:1px 8px;border-radius:9px;background:var(--chip);color:var(--muted);white-space:nowrap}.sts.a{background:#e6f6ec;color:#1f7a3f}'
		. '@media (max-width:760px){#n4o.shared #p3{display:flex}table.sh thead{display:none}table.sh,table.sh tbody,table.sh tr,table.sh td{display:block;width:auto}'
		. 'table.sh tr{border:1px solid var(--line);border-radius:8px;margin-bottom:10px;padding:4px}table.sh td{border:0;padding:4px 8px}}'
		// Editing a note (0.4, mockup states a-g) and the home screen hint (PWA stage 1, state h)
		. '.btns{flex-wrap:wrap;align-items:center}.btns .btn{display:inline-flex;align-items:center;gap:2px}#edit-why{font-size:12px;color:var(--muted);flex-basis:100%}'
		. '.msg{margin:0 22px 10px;display:flex;gap:8px;align-items:flex-start;font-size:13px}.msg>div{flex:1;overflow-wrap:anywhere}.msg .ic{margin-top:1px}'
		. '.msg a{color:inherit;font-weight:600}.msg .lnk{all:unset;cursor:pointer;font-weight:600;text-decoration:underline}.msg .lnk:focus-visible,.msg .x:focus-visible{outline:2px solid var(--ring)}'
		. '.msg .x{all:unset;cursor:pointer;opacity:.7;padding:0 4px}.msg.err{display:flex}'
		. '.okb{background:#e6f6ec;border:1px solid #b6e0c4;color:#1f7a3f;border-radius:6px;padding:8px 10px}'
		. '.infob{background:var(--bg2);border:1px solid var(--line);border-radius:6px;padding:8px 10px;color:var(--fg)}'
		. '.edit{flex:1;display:flex;flex-direction:column;min-height:0;padding:0 22px 14px}'
		. '.edit .bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:8px 0}.edit .lbl{font:600 12px var(--fh);color:var(--muted);display:block;margin:0 0 3px}'
		. '.edit input.title{font:700 19px/1.3 var(--fh);color:var(--fg);background:var(--bg);border:1px solid var(--field);border-radius:6px;padding:6px 9px;width:100%;margin-bottom:10px}'
		. 'textarea.md{flex:1;min-height:200px;width:100%;resize:none;font:13.5px/1.55 var(--fm);color:var(--fg);background:var(--bg);border:1px solid var(--field);border-radius:6px;padding:10px 12px}'
		. 'textarea.md:focus,.edit input.title:focus{outline:2px solid var(--ring);outline-offset:-1px}'
		. '.unsaved{font-size:12px;color:#b34a00;display:inline-flex;align-items:center;gap:5px}.unsaved::before{content:"";width:8px;height:8px;border-radius:50%;background:#f76b15}.saved{font-size:12px;color:var(--muted)}'
		. '.edit .foot{font-size:12px;color:var(--muted);margin-top:6px;display:flex;flex-wrap:wrap;gap:6px 14px}'
		. '.edit .st{font-size:13px}.edit .ago{color:var(--muted)}#leave-dlg ul{margin:0;padding-left:18px;display:grid;gap:4px}#leave-dlg p{margin:0}'
		. '.edit .bar .sp{flex:1}.edit .st{flex:none;white-space:nowrap}.vh{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}'
		. '@media (max-width:760px){.edit .st{white-space:normal;flex:1 1 9em;min-width:0}.edit .bar .btn,.dlg .ft .btn,.sw,#edit-slot .lnk{min-height:44px}#edit-slot .lnk{display:inline-flex;align-items:center}.sw{padding:0 4px}}'
		. '.spin{width:12px;height:12px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;display:inline-block;margin-right:5px;vertical-align:-2px;animation:n4spin .8s linear infinite}@keyframes n4spin{to{transform:rotate(360deg)}}'
		. 'details.why{margin:8px 0 0;border:1px solid var(--line);border-radius:6px;background:var(--bg2);font-size:12.5px;flex:none;max-height:45vh;overflow:auto}'
		. 'details.why summary{cursor:pointer;padding:6px 10px;font-weight:600}details.why .in{padding:0 12px 8px}details.why dt{font-weight:700;margin-top:6px}details.why dd{margin:2px 0 0}details.why ul{margin:2px 0;padding-left:18px}'
		. '#pwa-hint{position:fixed;left:8px;right:8px;bottom:8px;z-index:15;display:flex;flex-wrap:wrap;align-items:flex-start;gap:4px 8px;background:var(--toast);color:var(--toastfg);border-radius:8px;padding:6px 6px 6px 12px;font-size:12.5px;line-height:1.4;box-shadow:0 4px 18px #0005}'
		. '#pwa-hint .t{flex:1;min-width:0;display:flex;flex-wrap:wrap;align-items:center;gap:0 10px;min-height:44px}#pwa-hint .lnk{all:unset;cursor:pointer;color:var(--toastacc);font-weight:600;text-decoration:underline;min-height:44px;display:inline-flex;align-items:center}#pwa-hint .lnk:focus-visible,#pwa-hint .x:focus-visible{outline:2px solid var(--toastacc)}'
		. '#pwa-hint .x{all:unset;cursor:pointer;width:44px;height:44px;display:inline-flex;align-items:center;justify-content:center;flex:none}#pwa-hint .how{flex-basis:100%;padding:0 6px 4px 0}#pwa-hint .how p{margin:0 0 4px}#pwa-hint ol{margin:0;padding-left:18px}'
		// 0.6: the one-time hint for admins about the Joplin web app, in the same style (bottom right, not over the whole width)
		. '#wa-hint{position:fixed;right:8px;bottom:8px;z-index:15;max-width:min(560px,calc(100% - 16px));display:flex;align-items:flex-start;gap:4px 8px;background:var(--toast);color:var(--toastfg);border-radius:8px;padding:6px 6px 6px 12px;font-size:12.5px;line-height:1.4;box-shadow:0 4px 18px #0005}'
		. '#wa-hint .t{flex:1;min-width:0;padding:6px 0}#wa-hint .lnk{color:var(--toastacc);font-weight:600}#wa-hint .lnk:focus-visible,#wa-hint .x:focus-visible{outline:2px solid var(--toastacc)}'
		. '#wa-hint .x{all:unset;cursor:pointer;width:44px;height:44px;display:inline-flex;align-items:center;justify-content:center;flex:none}'
		// 0.5: on a phone only "Edit" and "⋯" in the row of the note (the rest is in "⋯"), the keyboard overview
		. '.btns .narrow{display:none!important}@media (max-width:760px){.btns .wide{display:none!important}.btns .narrow{display:inline-flex!important}}'
		// B23: the way back to Nextcloud (first in the head); B24: the button "Appearance"; #hacts: the head's buttons on the right
		. 'header .ncback{display:inline-flex;align-items:center;gap:6px;min-height:34px;padding:0 10px 0 8px;border-radius:8px;color:var(--hdrmuted);font-size:13px;text-decoration:none;white-space:nowrap;flex:none}'
		. 'header .ncback:hover{background:var(--hdrin);color:var(--hdrfg)}header .ncback:focus-visible,header .hbtn:focus-visible{outline:2px solid var(--hdracc);outline-offset:1px}header .ncback .ic{width:18px;height:18px}'
		. 'header .vsep{width:1px;height:24px;background:var(--hdrline);flex:none}'
		. 'header .hacts{display:flex;align-items:center;gap:6px;flex:none}header .ro~.hacts{margin-left:0}'
		. 'header .hbtn{all:unset;cursor:pointer;box-sizing:border-box;min-width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;border-radius:8px;color:var(--hdrmuted)}header .hbtn:hover{background:var(--hdrin);color:var(--hdrfg)}header .hbtn .ic{width:20px;height:20px}'
		. '@media (max-width:760px){header .ncback span,header .vsep{display:none}header .ncback{min-width:40px;min-height:40px;justify-content:center;padding:0}header .hacts{margin-left:auto}}'
		// B11: "Quick note" in the head (accent, as in the mockup; on a phone only its icon), the mark of the default notebook
		. 'header .btn.quickb{display:inline-flex;align-items:center;gap:6px;height:34px;box-sizing:border-box;border-radius:8px;padding:0 12px;white-space:nowrap}header .quickb .ic{width:16px;height:16px;margin:0}'
		. 'header .quickb:focus-visible{outline:2px solid var(--hdracc);outline-offset:2px}header .quickb[aria-disabled=true]{opacity:.55;cursor:not-allowed}'
		. '@media (max-width:760px){header .quickb .ql{display:none}header input{order:1}header .ro~.hacts{margin-left:auto}header .btn.quickb{min-width:40px;height:40px;padding:0;justify-content:center}}'
		. '#tree .std{margin-left:auto;font:600 10px var(--fh);color:var(--fg);background:var(--bg2);border:1px solid var(--line);border-radius:4px;padding:0 5px;flex:none}#tree .std~.cnt{margin-left:6px}'
		. '.viewdlg .stdpick{grid-column:1/-1;margin:0}.viewdlg .stdpick .lbl{display:block;font:600 12px var(--fh);margin:0 0 3px}.viewdlg .stdpick select{width:100%;font:inherit;color:var(--fg);background:var(--bg);border:1px solid var(--field);border-radius:6px;padding:5px 8px}'
		. 'header .keysb{all:unset;cursor:pointer;color:var(--hdrfg);font-size:18px;line-height:1;padding:4px 8px;border-radius:6px;border:1px solid var(--hdrline)}header .keysb:focus-visible{outline:2px solid var(--hdracc);outline-offset:1px}'
		. '#keys-dlg{width:min(640px,96vw)}#keys-dlg .bd{grid-template-columns:1fr 1fr;align-items:start}#keys-dlg .bd>.hint{grid-column:1/-1}#keys-dlg h3{margin:0 0 6px;font:700 13px var(--fh)}'
		. '#keys-dlg dl{display:grid;grid-template-columns:auto 1fr;gap:4px 10px;margin:0;font-size:12.5px}#keys-dlg dt{white-space:nowrap}#keys-dlg dd{margin:0;color:var(--fg)}'
		. 'kbd{font:600 11.5px var(--fm);border:1px solid var(--field);border-bottom-width:2px;border-radius:4px;padding:0 5px;background:var(--bg2);color:var(--fg)}'
		. '.hpop .lnk{all:unset;cursor:pointer;display:block;margin-top:6px;color:var(--link);font-weight:600;text-decoration:underline}.hpop .lnk:focus-visible{outline:2px solid var(--ring)}'
		. '#vcmp .vleg{padding:6px 22px 0;margin:0}'
		. '@media (max-width:760px){header .keysb{display:none}#keys-dlg .bd{grid-template-columns:1fr}#vcmp .vleg{padding:6px 14px 0}.hpop .lnk{min-height:44px;display:flex;align-items:center}}'
		. '@media (prefers-color-scheme:dark){.okb{background:#123222;border-color:#245c3c;color:#8fd6a8}.unsaved{color:#ff9b5c}'
		. '.err{background:#3b1519;border-color:#6b2a2f;color:#ffb3ba}.fav{color:#e2b308}.enc{color:#f0a060}.shm.soon{color:#ff9b5c}}'
		. '@media (max-width:760px){#reader .head{padding:12px 14px 0}.edit{padding:0 14px 12px}.msg{margin:0 14px 10px}textarea.md,.edit input.title{font-size:16px}.btns .btn{padding:7px 12px}}'
		// Page history (0.5 B1, mockup vh1-vh4): list on the right, comparison or whole version in place of the note
		. '.rwrap{flex:1;display:flex;min-height:0}.rmain{flex:1;display:flex;flex-direction:column;min-width:0;min-height:0}'
		. '.hist{width:300px;flex:none;border-left:1px solid var(--line);display:flex;flex-direction:column;min-height:0;background:var(--bg)}'
		. '.hist h3{margin:0;font:700 14px var(--fh);padding:10px 14px;border-bottom:1px solid var(--line);display:flex;align-items:center;gap:6px}'
		. '.hist h3 .x{margin-left:auto;border:0;background:none;cursor:pointer;font-size:15px;color:var(--fg);padding:2px 6px}.hist .lst{overflow:auto;flex:1}'
		. '.hist .pad{padding:10px 14px;font-size:12px;color:var(--muted)}.ver{display:block;width:100%;text-align:left;border:0;border-bottom:1px solid var(--line);background:none;padding:8px 14px;cursor:pointer;color:var(--fg);font:inherit}'
		. '.ver:hover{background:var(--hov)}.ver.sel{background:var(--sel);box-shadow:inset 4px 0 0 var(--selbar)}.ver .m{font-size:12px;color:var(--muted)}.ver:focus-visible,.hist .x:focus-visible{outline:2px solid var(--ring);outline-offset:-2px}'
		. '#vcmp{flex:1;display:flex;flex-direction:column;min-height:0}#vcmp .vhead{padding:0 22px}#vcmp .vbody{flex:1;overflow:auto;padding:8px 22px 16px;border-top:1px solid var(--line)}'
		. '.seg{display:inline-flex;border:1px solid var(--field);border-radius:6px;overflow:hidden}.seg .btn{border:0;border-radius:0}.seg .btn[aria-pressed=true]{background:var(--acc);color:var(--on)}'
		. '.leg{display:flex;flex-wrap:wrap;gap:14px;font-size:12px;margin:0 0 8px}.leg .la{color:#0f4d24}.leg .ld{color:#7d1420}.vnote{font-size:12px;color:var(--muted);margin:8px 0 0}'
		. '.diff{font:12.5px/1.55 var(--fm);border:1px solid var(--line);border-radius:6px;overflow:auto;margin:0}.diff div{padding:0 10px;white-space:pre-wrap;overflow-wrap:anywhere;min-height:1.55em}'
		. '.diff .a{background:#e3f5e8;color:#0f4d24}.diff .d{background:#fde7e9;color:#7d1420;text-decoration:line-through}.diff .a::before{content:"+ " / "";font-weight:700}.diff .d::before{content:"− " / "";font-weight:700}'
		. '.diff .s::before{content:"  " / ""}.diff .gap{color:var(--muted);font-style:italic}'
		. '@media (prefers-color-scheme:dark){.diff .a{background:#123222;color:#8fd6a8}.diff .d{background:#3b1519;color:#ffb3ba}.leg .la{color:#8fd6a8}.leg .ld{color:#ffb3ba}}'
		. '@media (max-width:760px){.rwrap{flex-direction:column}.hist{width:auto;max-height:38vh;border-left:0;border-bottom:1px solid var(--line);order:-1}#vcmp .vhead{padding:0 14px}#vcmp .vbody{padding:8px 14px 12px}.ver{min-height:44px}}'
		// Writing beyond the text (0.5 stage C, mockup nw1-nw3, mv1-mv3, tg, mn, up1, up2, img, imgrm, del1-del3)
		. '.ptitle .newb{margin-left:auto;display:inline-flex;align-items:center;gap:3px;padding:3px 10px;color:var(--on);font:600 12.5px var(--fh);border-radius:6px}.ptitle .newb:focus-visible{outline:2px solid var(--fg);outline-offset:1px}'
		. '.cmenu button{display:flex;align-items:center;gap:8px}.cmenu .k{margin-left:auto;padding-left:14px;font-size:11.5px;color:var(--muted)}.cmenu button.red{color:var(--danger)}'
		. '.node.drop,.sec.drop{outline:2px dashed var(--ring);outline-offset:-2px;background:var(--sel)}.dragging{opacity:.5}'
		. '#droptip{position:fixed;z-index:40;background:var(--toast);color:var(--toastfg);font-size:12px;border-radius:6px;padding:3px 8px;pointer-events:none;white-space:nowrap}'
		. '.pick{border:1px solid var(--line);border-radius:6px;max-height:230px;overflow:auto;padding:4px 0}.pick label{display:flex;gap:7px;align-items:center;padding:4px 8px 4px var(--ind,8px);cursor:pointer}'
		. '.pick label:hover{background:var(--hov)}.pick label[hidden]{display:none}.pick .cur{font-size:11.5px;color:var(--muted);margin-left:auto}.pick label:has(input:disabled){color:var(--muted);cursor:default}'
		. '.dlg input.full{width:100%;font:inherit;color:inherit;background:var(--bg);border:1px solid var(--field);border-radius:6px;padding:5px 8px}.dlg p{margin:0}'
		. '.pop{position:fixed;z-index:25;background:var(--bg);color:var(--fg);border:1px solid var(--line);border-radius:8px;box-shadow:0 6px 24px #0003;padding:10px;width:300px}'
		. '.pop input{width:100%;font:inherit;color:inherit;background:var(--bg);border:1px solid var(--field);border-radius:6px;padding:5px 8px}.pop .lbl{font-size:12px;color:var(--muted);display:block;margin-bottom:3px}'
		. '.pop ul{list-style:none;margin:6px 0 0;padding:0;max-height:40vh;overflow:auto}.pop li{display:flex;gap:6px;align-items:center;justify-content:space-between;padding:6px 8px;border-radius:5px;cursor:pointer;font-size:13px}'
		. '.pop li:hover,.pop li.hl{background:var(--hov)}.pop .hint{margin-top:6px}'
		. '.tagx{display:inline-flex;align-items:center;background:var(--chip);border-radius:9px}.tagx .rm{all:unset;cursor:pointer;font-size:13px;padding:0 6px 0 1px;line-height:18px;opacity:.75}'
		. '.addtag{all:unset;cursor:pointer;font-size:11px;padding:0 8px;border:1px dashed var(--muted);border-radius:9px;line-height:16px;color:var(--muted)}.tagx .rm:focus-visible,.addtag:focus-visible{outline:2px solid var(--ring)}'
		. '.drop{border:2px dashed var(--field);border-radius:10px;padding:22px 14px;text-align:center;color:var(--muted);background:var(--bg2)}.drop.over{border-color:var(--acc);background:var(--sel)}.drop b{display:block;color:var(--fg);font-size:14px;margin-bottom:4px}'
		. 'textarea.md.over{outline:2px dashed var(--acc)}'
		. 'ul.files{list-style:none;margin:0;padding:0}.files li{display:grid;grid-template-columns:1fr auto;gap:2px 8px;padding:7px 0;border-bottom:1px solid var(--line);font-size:13px;overflow-wrap:anywhere}'
		. '.files .fm,.files .prog{grid-column:1/-1}.files .fm{font-size:12px;color:var(--muted)}.files .bad{color:#a3221d}.files .good{color:#1f7a3f}.fst{font-size:12px;white-space:nowrap}'
		. '.prog{height:6px;background:var(--chip);border-radius:3px;overflow:hidden;display:block}.prog i{display:block;height:100%;background:var(--acc);width:0}'
		. '.camrow{display:grid;grid-template-columns:1fr 1fr;gap:8px}.btn.big{min-height:48px;justify-content:center;display:inline-flex;align-items:center;gap:6px;font-size:14px}'
		. '.btn.redf{background:#c4302b;border-color:#c4302b;color:#fff}.btn.redf .ic{stroke:#fff}'
		. '#toast{display:flex;align-items:center;gap:12px;max-width:92vw}#toast[hidden]{display:none}#toast button{all:unset;cursor:pointer;color:var(--toastacc);font-weight:600}#toast button:focus-visible{outline:2px solid var(--toastacc)}'
		. 'fieldset.opts{border:0;margin:0;padding:0;display:grid;gap:6px}.opt{display:flex;gap:8px;align-items:center}.retry{margin-left:6px}.pad{padding:10px 12px}'
		. '@media (prefers-color-scheme:dark){.files .bad{color:#ff8a8a}.files .good{color:#8fd6a8}}'
		. '.crumb .fmore{display:inline-flex;align-items:center;padding:2px 6px;margin-left:4px;border-radius:6px;color:var(--muted);vertical-align:middle}.crumb .fmore:hover{color:var(--link)}.crumb .fmore:focus-visible{outline:2px solid var(--ring)}'
		. '@media (max-width:760px){.cmenu button,.pop li,.pick label,.opt{min-height:44px}.addtag,.tagx .rm{min-height:44px;display:inline-flex;align-items:center}.tagx .rm{padding:0 10px}.addtag{padding:0 12px}'
		. '.pop{left:10px!important;right:10px;width:auto}.ptitle .refresh{min-width:44px;min-height:44px}.btns .btn,.ptitle .newb,.retry{min-height:44px}.crumb .fmore{min-width:44px;min-height:44px;justify-content:center}.dlg .bd .btn{min-height:44px}#toast{bottom:10px;white-space:normal}#toast button{padding:10px 4px}}'
		// Help (0.5, E1): the (i) buttons and their popover
		. '.hlp{all:unset;box-sizing:border-box;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;flex:none;border-radius:50%;vertical-align:middle}'
		. '.hlp span{box-sizing:border-box;width:18px;height:18px;border-radius:50%;border:1.5px solid var(--muted);color:var(--muted);font:italic 700 11px/15px Georgia,serif;text-align:center}'
		. '.hlp:hover span{border-color:var(--fg);color:var(--fg)}.hlp[aria-expanded="true"] span{background:var(--acc);border-color:var(--swon);color:var(--on)}.hlp:focus-visible{outline:2px solid var(--ring)}'
		. '.hw{display:inline-flex;align-items:center;gap:2px}.hpop{position:fixed;z-index:50;width:min(320px,calc(100vw - 12px));max-height:calc(100vh - 12px);overflow:auto;white-space:normal;background:var(--bg);color:var(--fg);border:1px solid var(--field);border-top:3px solid var(--acc);border-radius:8px;box-shadow:0 8px 28px #0004;padding:10px 12px;font:13px/1.5 var(--fb);text-align:left;text-transform:none;letter-spacing:0;font-weight:400}'
		. '.hpop:focus-visible{outline:2px solid var(--ring);outline-offset:1px}.hpop .hh{display:flex;align-items:center;gap:8px;font:700 14px/1.3 var(--fh)}'
		. '.hpop .x{all:unset;cursor:pointer;margin-left:auto;padding:2px 6px;border-radius:4px;color:var(--fg)}.hpop .x:focus-visible,.hpop a:focus-visible{outline:2px solid var(--ring)}'
		. '.hpop p{margin:6px 0 8px}.hpop a{color:var(--link);font-weight:600}'
		. '.dlg .dh{display:flex;align-items:center;gap:6px;border-bottom:1px solid var(--line);padding-right:12px}.dlg .dh h2{flex:1;border:0}.pop .dh{display:flex;align-items:center;justify-content:space-between}'
		. '@media (max-width:760px){.hlp{width:44px;height:44px}.hpop{left:8px!important;right:8px;width:auto}.hpop .x,.hpop a{min-height:44px;display:inline-flex;align-items:center}}'
		// 0.6 P1 navigation (nav.js): sections + splitters, sort, pins, favourites, colour dot, selection, drag, pickers
		. '#p1{display:flex;flex-direction:column}#p1 .ptitle .hbtn{font-size:15px;padding:2px 5px}#p1 .ptitle{gap:2px}#p1 .ptitle>span{margin-right:auto}'
		. '#tree{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;overflow:hidden}'
		. '.navsec{display:flex;flex-direction:column;min-height:0;flex:none}.navsec[data-sec="nb"]{flex:1 1 auto;min-height:72px}'
		. '.navsec.sized:not(.closed){flex:0 0 var(--h)}.navsec:not(.sized)[data-sec="tags"]:not(.closed),.navsec:not(.sized)[data-sec="links"]:not(.closed),.navsec:not(.sized)[data-sec="hidden"]:not(.closed){max-height:30%}'
		. '.secbody{overflow:auto;min-height:0;flex:1 1 auto;overscroll-behavior:contain}.navsec[data-sec="views"] .secbody{flex:none;overflow:visible;padding-top:4px}'
		. '.sechead{display:flex;align-items:center;gap:2px;padding:2px 6px 2px 4px;border-top:1px solid var(--line)}'
		. '.sechd{all:unset;cursor:pointer;flex:1;display:flex;align-items:center;gap:6px;min-height:28px;padding:0 4px;font:700 11px/1.4 var(--fh);text-transform:uppercase;letter-spacing:1px;color:var(--muted);border-radius:4px}'
		. '.sechd .chev{width:14px;text-align:center;font-size:13px}.sechd .cnt{margin-left:6px;letter-spacing:0}.sechd:focus-visible,.sortb:focus-visible,.nsplit:focus-visible{outline:2px solid var(--ring);outline-offset:-2px}'
		. '.sortb{all:unset;cursor:pointer;padding:2px 6px;min-height:24px;display:inline-flex;align-items:center;font:600 12px var(--fh);color:var(--muted);border-radius:4px}.sortb:hover,.sechd:hover{background:var(--hov)}'
		. '.nsplit{flex:none;height:7px;margin:-3px 0;position:relative;z-index:2;cursor:row-resize;touch-action:none}.nsplit::after{content:"";position:absolute;left:8px;right:8px;top:3px;height:1px;background:var(--line)}.nsplit:hover::after,.nsplit:focus-visible::after{height:3px;top:2px;background:var(--ring)}'
		. '.trashul{flex:none;border-top:1px solid var(--line);padding:2px 0}'
		. '#tree .tw{width:24px;min-height:24px;font-size:15px;line-height:24px;margin-left:-6px;border-radius:4px}#tree .tw:hover{background:var(--hov)}'
		. '#tree ul.pinned{position:sticky;top:0;z-index:1;background:var(--bg);border-bottom:1px solid var(--line)}'
		. '.pin{font-size:11px;flex:none}.cdot{width:9px;height:9px;border-radius:50%;background:var(--c);flex:none;margin-left:auto}.cdot+.cnt{margin-left:4px}'
		. '.node.off{opacity:.62}.node.off .go{font-style:italic}.lempty{padding:2px 12px 6px 34px;font-size:12px}'
		. '.node.msel,.row.msel{background:var(--sel);box-shadow:inset 3px 0 0 var(--ring)}'
		. '#selbar{display:flex;align-items:center;gap:6px;padding:6px 8px;background:var(--toast);color:var(--toastfg);font:600 13px var(--fh)}#selbar .n{margin-right:auto}'
		. '#selbar .btn{min-height:30px;padding:2px 8px}'
		. '#tree .node.drop{padding:3px 8px 3px var(--ind,8px);border:0;border-radius:4px;text-align:left;color:inherit}' // not the upload area's .drop: no jump while dragging
		. '.node.forbid{opacity:.4;filter:grayscale(1);cursor:no-drop}.node.dropline{box-shadow:0 -3px 0 var(--ring)}.node.dropline[data-pos="after"]{box-shadow:0 3px 0 var(--ring)}'
		. '#dragbadge{position:fixed;left:-1000px;top:-1000px;display:inline-flex;align-items:center;gap:6px;padding:6px 10px;background:var(--bg);color:var(--fg);border:1px solid var(--line);border-radius:8px;font:600 13px var(--fb);box-shadow:0 4px 14px rgba(0,0,0,.25)}'
		. '#dragbadge .n{background:var(--mag);color:var(--on);border-radius:10px;padding:0 7px;font-size:12px}'
		. '#p2{position:relative}#p2.dropin{outline:2px dashed var(--ring);outline-offset:-4px;background:var(--sel)}'
		. '#listdrop{position:absolute;left:12px;right:12px;bottom:40%;display:flex;flex-direction:column;align-items:center;gap:4px;text-align:center;pointer-events:none;font-size:13px}'
		. '.landed{animation:n4land 1.2s ease-out}@keyframes n4land{0%{background:var(--sel);box-shadow:inset 0 0 0 2px var(--ring)}100%{background:transparent}}'
		. '@media (prefers-reduced-motion:reduce){.landed{animation:none}}'
		. '.pinwrap{position:sticky;top:0;z-index:1;background:var(--bg);border-bottom:1px solid var(--line)}'
		. '.npop{position:fixed;z-index:30;background:var(--bg);color:var(--fg);border:1px solid var(--line);border-radius:10px;box-shadow:0 8px 28px rgba(0,0,0,.25);padding:10px;width:300px;max-width:calc(100vw - 16px)}'
		. '.npop .ph{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}.npop .x{all:unset;cursor:pointer;padding:2px 8px;font-size:18px;border-radius:4px}'
		. '.emotabs{display:flex;gap:4px;flex-wrap:wrap;margin:8px 0}.emotabs button{all:unset;cursor:pointer;padding:2px 8px;border-radius:12px;font-size:12px;background:var(--chip)}.emotabs button[aria-selected="true"]{background:var(--fg);color:var(--bg)}'
		. '.emogrid{display:grid;grid-template-columns:repeat(8,1fr);gap:2px}.emo{all:unset;cursor:pointer;font-size:20px;text-align:center;padding:4px 0;border-radius:6px}.emo:hover,.emo:focus-visible,.npop .x:focus-visible,.emotabs button:focus-visible{background:var(--hov);outline:2px solid var(--ring)}'
		. '.npop .pf{display:flex;align-items:center;gap:8px;margin-top:8px}.npop .pf .hint{font-size:12px}'
		. '.swgrid{display:grid;grid-template-columns:repeat(5,32px);gap:8px}.csw{all:unset;cursor:pointer;width:28px;height:28px;border-radius:50%;background:var(--c);border:2px solid transparent}'
		. '.csw.on{box-shadow:0 0 0 2px var(--bg),0 0 0 4px var(--fg)}.csw:focus-visible{outline:2px solid var(--ring);outline-offset:2px}.csw.none{background:repeating-linear-gradient(45deg,var(--line) 0 3px,transparent 3px 7px);border-color:var(--line)}'
		. '.blist{margin:6px 0 0;padding-left:18px;font-size:13px}'
		. '@media (max-width:760px),(pointer:coarse){#tree{overflow:auto;display:block}.navsec,.navsec.sized:not(.closed){flex:none;max-height:none!important}.secbody{overflow:visible}.nsplit{display:none}#tree ul.pinned{position:static}#tree .tw{min-height:44px;width:32px}.sechd{min-height:44px}}';

	/**
	 * Icons of "share by link" (0.3): own line icons in the Fluent style of the approved mockup (own SVGs, no
	 * Microsoft graphics), used by the page script as <svg><use href="#i-…">. A constant: nothing from a user.
	 */
	private const ICONS = '<svg class="sprite" aria-hidden="true" focusable="false">'
		. '<symbol id="i-graph" viewBox="0 0 20 20"><circle cx="5" cy="5" r="2.1"/><circle cx="15" cy="6.5" r="2.1"/><circle cx="7.5" cy="15" r="2.1"/><circle cx="15" cy="15" r="1.7"/><path d="M7 5.3l6 .9M5.6 7l1.4 6M9.6 15h3.7M15 8.6v4.7"/></symbol>'
		. '<symbol id="i-people" viewBox="0 0 20 20"><circle cx="7.5" cy="7" r="2.75"/><path d="M2.75 16c.4-2.6 2.4-4.25 4.75-4.25s4.35 1.65 4.75 4.25"/><circle cx="14" cy="7.75" r="2.1"/><path d="M13.5 11.8c2 .1 3.4 1.4 3.75 3.7"/></symbol>'
		. '<symbol id="i-share" viewBox="0 0 20 20"><path d="M11 3.5h5.5V9"/><path d="M16.5 3.5 9.5 10.5"/><path d="M14.5 12v2.75a1.75 1.75 0 0 1-1.75 1.75h-7.5a1.75 1.75 0 0 1-1.75-1.75v-7.5A1.75 1.75 0 0 1 5.25 5.5H8"/></symbol>'
		. '<symbol id="i-link" viewBox="0 0 20 20"><path d="M8.5 11.5a3 3 0 0 0 4.25 0l2.5-2.5a3 3 0 0 0-4.25-4.25l-.9.9"/><path d="M11.5 8.5a3 3 0 0 0-4.25 0l-2.5 2.5a3 3 0 0 0 4.25 4.25l.9-.9"/></symbol>'
		. '<symbol id="i-clock" viewBox="0 0 20 20"><circle cx="10" cy="10" r="6.75"/><path d="M10 6.25V10l2.5 1.75"/></symbol>'
		. '<symbol id="i-book" viewBox="0 0 20 20"><path d="M5.75 3.5h8.5a1.25 1.25 0 0 1 1.25 1.25v10.5a1.25 1.25 0 0 1-1.25 1.25h-8.5A1.25 1.25 0 0 1 4.5 15.25V4.75A1.25 1.25 0 0 1 5.75 3.5z"/><path d="M7.5 3.5v13M10 7h3"/></symbol>'
		. '<symbol id="i-tag" viewBox="0 0 20 20"><path d="M3.5 4.75v4.4c0 .33.13.65.37.88l6.6 6.6a1.25 1.25 0 0 0 1.76 0l4.03-4.03a1.25 1.25 0 0 0 0-1.76l-6.6-6.6a1.25 1.25 0 0 0-.88-.37h-4.03A1.25 1.25 0 0 0 3.5 4.75z"/><circle cx="7" cy="7" r=".9"/></symbol>'
		. '<symbol id="i-note" viewBox="0 0 20 20"><path d="M5.75 3h5.5l4 4v8.25a1.75 1.75 0 0 1-1.75 1.75h-7.75A1.75 1.75 0 0 1 4 15.25v-10.5A1.75 1.75 0 0 1 5.75 3z"/><path d="M11 3v4.25h4.25M7 11h6M7 13.75h4"/></symbol>'
		. '<symbol id="i-copy" viewBox="0 0 20 20"><rect x="7" y="7" width="9.5" height="9.5" rx="1.75"/><path d="M13 7V5.25A1.75 1.75 0 0 0 11.25 3.5h-6A1.75 1.75 0 0 0 3.5 5.25v6A1.75 1.75 0 0 0 5.25 13H7"/></symbol>'
		. '<symbol id="i-pause" viewBox="0 0 20 20"><circle cx="10" cy="10" r="6.75"/><path d="M8.25 7.5v5M11.75 7.5v5"/></symbol>'
		. '<symbol id="i-refresh" viewBox="0 0 20 20"><path d="M15.5 9.5a5.5 5.5 0 1 1-1.6-3.9"/><path d="M14.5 3v3.25h-3.25"/></symbol>'
		. '<symbol id="i-edit" viewBox="0 0 20 20"><path d="M12.5 4.5l3 3L7 16H4v-3z"/><path d="M11 6l3 3"/></symbol>'
		. '<symbol id="i-lock" viewBox="0 0 20 20"><rect x="4.5" y="9" width="11" height="8" rx="1.5"/><path d="M7 9V6.5a3 3 0 0 1 6 0V9"/></symbol>'
		. '<symbol id="i-ok" viewBox="0 0 20 20"><circle cx="10" cy="10" r="7"/><path d="M6.8 10.2l2.2 2.2 4.2-4.6"/></symbol>'
		. '<symbol id="i-warn" viewBox="0 0 20 20"><path d="M10 3.5l7 12.5H3z"/><path d="M10 8.5v3.5M10 14.3v.1"/></symbol>'
		. '<symbol id="i-hist" viewBox="0 0 20 20"><path d="M3.5 10a6.5 6.5 0 1 0 2-4.7"/><path d="M3.5 3.5v3h3"/><path d="M10 6.5V10l2.5 1.5"/></symbol>'
		. '<symbol id="i-restore" viewBox="0 0 20 20"><path d="M4 9a6 6 0 1 1 1.8 4.3"/><path d="M4 4.5V9h4.5"/></symbol>'
		. '<symbol id="i-trash" viewBox="0 0 20 20"><path d="M4 5.75h12M8.25 5.75V4.5h3.5v1.25M5.5 5.75l.7 9.6a1.5 1.5 0 0 0 1.5 1.4h4.6a1.5 1.5 0 0 0 1.5-1.4l.7-9.6"/></symbol>'
		. '<symbol id="i-plus" viewBox="0 0 20 20"><path d="M10 4.5v11M4.5 10h11"/></symbol>'
		. '<symbol id="i-more" viewBox="0 0 20 20"><circle cx="5" cy="10" r=".9"/><circle cx="10" cy="10" r=".9"/><circle cx="15" cy="10" r=".9"/></symbol>'
		. '<symbol id="i-clip" viewBox="0 0 20 20"><path d="M14.5 9.5l-5.2 5.2a3.2 3.2 0 0 1-4.5-4.5l5.6-5.6a2.1 2.1 0 0 1 3 3l-5.4 5.4a1 1 0 0 1-1.5-1.5l4.9-4.9"/></symbol>'
		. '<symbol id="i-move" viewBox="0 0 20 20"><path d="M3.5 6.25V14.5a1.5 1.5 0 0 0 1.5 1.5h10a1.5 1.5 0 0 0 1.5-1.5V8a1.5 1.5 0 0 0-1.5-1.5H10L8.5 4.5H5A1.5 1.5 0 0 0 3.5 6v.25"/><path d="M7.5 11.25h5M10.75 9.25l2 2-2 2"/></symbol>'
		. '<symbol id="i-folder" viewBox="0 0 20 20"><path d="M3.5 6V14.5a1.5 1.5 0 0 0 1.5 1.5h10a1.5 1.5 0 0 0 1.5-1.5V8a1.5 1.5 0 0 0-1.5-1.5H10L8.5 4.5H5A1.5 1.5 0 0 0 3.5 6z"/></symbol>'
		. '<symbol id="i-file" viewBox="0 0 20 20"><path d="M5.75 3h5.5l4 4v8.25a1.75 1.75 0 0 1-1.75 1.75h-7.75A1.75 1.75 0 0 1 4 15.25v-10.5A1.75 1.75 0 0 1 5.75 3z"/><path d="M11 3v4.25h4.25"/></symbol>'
		. '<symbol id="i-img" viewBox="0 0 20 20"><rect x="3.5" y="4.5" width="13" height="11" rx="1.75"/><circle cx="7.5" cy="8.25" r="1.25"/><path d="M3.75 14l4-4 3 3 2-2 3.5 3.5"/></symbol>'
		. '<symbol id="i-cam" viewBox="0 0 20 20"><path d="M3.5 7.25A1.75 1.75 0 0 1 5.25 5.5h1.5l1.25-1.75h4l1.25 1.75h1.5a1.75 1.75 0 0 1 1.75 1.75v7a1.75 1.75 0 0 1-1.75 1.75h-9.5a1.75 1.75 0 0 1-1.75-1.75z"/><circle cx="10" cy="10.5" r="2.75"/></symbol>'
		. '<symbol id="i-export" viewBox="0 0 20 20"><path d="M10 3.5v9M6.75 9.25L10 12.5l3.25-3.25"/><path d="M4 13.5v1.25A1.75 1.75 0 0 0 5.75 16.5h8.5A1.75 1.75 0 0 0 16 14.75V13.5"/></symbol>'
		// B23/B24 (0.6): the app grid of Nextcloud (the way back), sun, moon, automatic (half filled)
		. '<symbol id="i-apps" viewBox="0 0 20 20"><rect x="3.5" y="3.5" width="5" height="5" rx="1"/><rect x="11.5" y="3.5" width="5" height="5" rx="1"/><rect x="3.5" y="11.5" width="5" height="5" rx="1"/><rect x="11.5" y="11.5" width="5" height="5" rx="1"/></symbol>'
		. '<symbol id="i-sun" viewBox="0 0 20 20"><circle cx="10" cy="10" r="3.25"/><path d="M10 2.5v1.5M10 16v1.5M4.7 4.7l1.06 1.06M14.24 14.24l1.06 1.06M2.5 10H4M16 10h1.5M4.7 15.3l1.06-1.06M14.24 5.76l1.06-1.06"/></symbol>'
		. '<symbol id="i-moon" viewBox="0 0 20 20"><path d="M16.5 12.1A6.75 6.75 0 0 1 7.9 3.5a6.75 6.75 0 1 0 8.6 8.6z"/></symbol>'
		. '<symbol id="i-bolt" viewBox="0 0 20 20"><path d="M11 2.75 4.5 11.25h5l-1 6 6.5-8.5h-5z"/></symbol>' // B11: quick note
		. '<symbol id="i-auto" viewBox="0 0 20 20"><circle cx="10" cy="10" r="6.75"/><path d="M10 3.25a6.75 6.75 0 0 1 0 13.5z" fill="currentColor"/></symbol>'
		. '</svg>';

	/** Notes in the list "recently edited" (C, 0.5). */
	private const RECENT = 50;
	private const NOTE_CSS = 'body{font:15px/1.55 var(--fb);color:var(--fg);background:var(--bg);margin:16px;overflow-wrap:anywhere}'
		. 'h1,h2,h3,h4{font-family:var(--fh);line-height:1.25}a{color:var(--link)}a:focus-visible{outline:2px solid var(--ring);outline-offset:1px}'
		. 'img{max-width:100%;height:auto}li>img:first-child,li>p:first-child>img:first-child{display:block;margin:4px 0}pre{background:var(--bg2);padding:8px;overflow:auto}code{background:var(--bg2);padding:0 2px}'
		. 'pre,code,kbd{font-family:var(--fm);font-size:.92em}'
		. 'table{border-collapse:collapse}td,th{border:1px solid var(--field);padding:3px 6px}blockquote{border-left:4px solid var(--line);margin:0;padding-left:12px;color:var(--muted)}'
		. 'mark{background:#ffe066;color:#1a1a1a}'
		. '.n4a-notice{border-left:4px solid var(--mag);background:var(--note);padding:8px 12px}'
		. '.n4a-bl{margin-top:28px;border-top:1px solid var(--line);padding-top:6px}.n4a-bl h3{font:700 13px var(--fh);color:var(--muted);margin:6px 0}.n4a-bl ul{margin:4px 0;padding-left:20px}.n4a-bl li{margin:3px 0}.n4a-bl .m{font:12px var(--fm);color:var(--muted)}'
		. '.n4a-imeta{display:block;font:12px/1.5 var(--fm);color:var(--muted);margin:2px 0 10px}.n4a-imeta a{margin-right:4px}.n4a-imeta small{font-size:inherit;margin-right:10px}'
		. '.n4a-imenu{display:inline-block;position:relative;vertical-align:top}.n4a-imenu summary{list-style:none;cursor:pointer;padding:0 8px;border:1px solid var(--line);border-radius:5px;color:var(--fg);min-width:24px;text-align:center}'
		. '.n4a-imenu summary::-webkit-details-marker{display:none}.n4a-imenu summary:focus-visible{outline:2px solid var(--ring)}'
		. '.n4a-imenu[open] a{position:absolute;left:0;top:calc(100% + 2px);z-index:1;white-space:nowrap;background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:6px 10px;box-shadow:0 4px 14px #0003}'
		// the page history's changes, formatted (0.5): added and removed blocks marked by colour, a bar and (removed) a line through
		. '.n4a-vh{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}'
		. '.n4a-dadd,.n4a-ddel{border-left:4px solid;border-radius:4px;padding:1px 12px;margin:8px 0}.n4a-dadd *,.n4a-ddel *{color:inherit}'
		. '.n4a-dadd{background:#e3f5e8;color:#0f4d24;border-color:#1f7a3f}.n4a-ddel{background:#fde7e9;color:#7d1420;border-color:#a3221d;border-left-style:dashed;text-decoration:line-through}'
		. '.n4a-dgap{font:italic 12px var(--fm);color:var(--muted);margin:10px 0}.n4a-dtitle{font-size:13px;color:var(--muted)}'
		. '@media (prefers-color-scheme:dark){.n4a-dadd{background:#123222;color:#8fd6a8;border-color:#8fd6a8}.n4a-ddel{background:#3b1519;color:#ffb3ba;border-color:#ffb3ba}}'
		. '@media print{body{margin:0;background:#fff;color:#000}a{color:#000}}';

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
		private IAppManager $appManager,
		private Versions $versions,
		private IAppConfig $appConfig,
		private ISettingsManager $settingsManager,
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
		$manifest = $this->origins->app('online/manifest.webmanifest');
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
			'allHidden' => $this->l->t('(%s notebooks hidden)', ['%s']), 'refreshed' => $this->l->t('Updated'), 'pullRefresh' => $this->l->t('Release to refresh'), 'allHidden1' => $this->l->t('(1 notebook hidden)'),
			'hiddenManage' => $this->l->t('show / manage'),
			'hiddenHere' => $this->l->t('%s hidden · show', ['%s']),
			'menu' => $this->l->t('Notebook menu'),
			'expand' => $this->l->t('Expand or collapse %s', ['%s']),
			'mOpen' => $this->l->t('Open'),
			'mShowIn' => $this->l->t('Show in notebook'),
			'mByTags' => $this->l->t('Filter by the tags of this note'),
			'mPrint' => $this->l->t('Print / save as PDF'),
			'readView' => $this->l->t('Reading view'),
			'editView' => $this->l->t('Open in the editor'),
			'mHideNote' => $this->l->t('Hide note'),
			'mUnhideNote' => $this->l->t('Show note again'),
			'mShare' => $this->l->t('Share …'),
			// Share by link (0.3): menus, dialog, marks, overview "Shared"
			'mManage' => $this->l->t('Manage share …'),
			'mShareEnc' => $this->l->t('Share – encrypted notes cannot be shared'),
			'mShareEncItem' => $this->l->t('Share – encrypted items cannot be shared'),
			'mShareHidden' => $this->l->t('Share – hidden items are not shared'),
			'mShareOff' => $this->l->t('Share – not allowed by the admin'),
			'mShareNoFolders' => $this->l->t('Share – sharing notebooks is not allowed by the admin'),
			'mShareNoTags' => $this->l->t('Share – sharing tags is not allowed by the admin'),
			'kNote' => $this->l->t('Note'),
			'kFolder' => $this->l->t('Notebook'),
			'kTag' => $this->l->t('Tag'),
			'shNew' => $this->l->t('Share: %1$s (%2$s)', ['%1$s', '%2$s']),
			'shEdit' => $this->l->t('Manage share: %1$s (%2$s)', ['%1$s', '%2$s']),
			'shSub' => $this->l->t('include sub-notebooks (%s)', ['%s']),
			'shPreview' => $this->l->t('%1$s notes will be visible. Not shared: %2$s encrypted, %3$s hidden, conflicts and trash.', ['%1$s', '%2$s', '%3$s']),
			'shNotLabel' => $this->l->t('Not shared:'),
			'shNot' => $this->l->t('tags and Multitool marks, hidden notes and notebooks, encrypted (E2EE) notes, conflicts and trash.'),
			'shTag' => $this->l->t('Tag shares are dynamic: every note you tag “%s” later becomes visible through this link as well.', ['%s']),
			'shExpires' => $this->l->t('Expires after'),
			'shDays' => $this->l->t('days'),
			'shDaysHint' => $this->l->t('Default set by the admin: %1$s days, at most %2$s. Can be changed later here or in the overview.', ['%1$s', '%2$s']),
			'shPw' => $this->l->t('Password'),
			'shPwReq' => $this->l->t('Password (required by the admin)'),
			'shPwKeep' => $this->l->t('unchanged (leave empty)'),
			'shPwRemove' => $this->l->t('remove password'),
			'shGen' => $this->l->t('Generate'),
			'shPwHint' => $this->l->t('Send the password through another channel than the link.'),
			'shName' => $this->l->t('show my display name to the recipient'),
			'shGeo' => $this->l->t("Share location data"),
			'shGeoOffL' => $this->l->t("Off (default):"),
			'shGeoOff' => $this->l->t("Photos are shown without place, time taken and camera data; videos are not shown. Note4ALL removes the data from a copy while sending; your originals stay unchanged."),
			'shGeoOnL' => $this->l->t("On:"),
			'shGeoOn' => $this->l->t("Anyone with the link can read from the photos and videos where and when they were taken – often that is your home address."),
			'shGeoScope' => $this->l->t('Applies to pictures and videos. While the switch is off, pictures are cleaned (JPEG, PNG, WebP, GIF); pictures that cannot be cleaned (HEIC, TIFF, AVIF, over 20 MB) and videos (MP4, MOV and others – phones write the place into them) are not shown. Only pictures are cleaned: PDFs, Office documents, ZIP archives and all other files go out exactly as stored, with everything embedded in them (author, comments, earlier edits, photos inside them with their place). Takes effect with “Save” or “Create link”.'),
			'shLink' => $this->l->t('Link'),
			'shCopy' => $this->l->t('Copy'),
			'shHits0' => $this->l->t('No views yet (no IP addresses stored)'),
			'shHits1' => $this->l->t('1 view, last %s (no IP addresses stored)', ['%s']),
			'shHits' => $this->l->t('%1$s views, last %2$s (no IP addresses stored)', ['%1$s', '%2$s']),
			'shActive' => $this->l->t('Link active'),
			'shInactive' => $this->l->t('Link deactivated'),
			'shRenew' => $this->l->t('New link'),
			'shActHint' => $this->l->t('Deactivated: the link shows “not valid” until you activate it again. New link: the old link stops working at once.'),
			'shRevoke' => $this->l->t('Revoke for good'),
			'shSure' => $this->l->t('Really revoke?'),
			'shCancel' => $this->l->t('Cancel'),
			'shCreate' => $this->l->t('Create link'),
			'shSave' => $this->l->t('Save'),
			'tCreated' => $this->l->t('Link created – copy it now'),
			'tCopyManual' => $this->l->t('Link selected – copy it with Ctrl+C'),
			'tSaved' => $this->l->t('Saved'),
			'tActive' => $this->l->t('Link active again'),
			'tInactive' => $this->l->t('Link deactivated – shows “not valid”'),
			'tRenewed' => $this->l->t('New link created – the old one is invalid at once'),
			'tRevoked' => $this->l->t('Share revoked – link invalid at once'),
			'errDays' => $this->l->t('Expiry: at least 1, at most %s days.', ['%s']),
			'errPassword' => $this->l->t('The admin requires a password.'),
			'errNotAllowed' => $this->l->t('Sharing is not allowed for you (admin settings).'),
			'errItem' => $this->l->t('This item cannot be shared (encrypted, hidden, in the trash or gone).'),
			'errLimit' => $this->l->t('Maximum number of active shares reached.'),
			'errRenew' => $this->l->t('This link cannot be copied any more (the server key has changed). Please choose “New link”.'),
			'errNotFound' => $this->l->t('This share does not exist any more.'),
			'pill' => $this->l->t('shared until %s', ['%s']),
			'pillPw' => $this->l->t('password'),
			'pillHit1' => $this->l->t('1 view'),
			'pillHits' => $this->l->t('%s views', ['%s']),
			'pillOff' => $this->l->t('deactivated'),
			'markShared' => $this->l->t('Shared until %s', ['%s']),
			'markOff' => $this->l->t('Shared, link deactivated'),
			'shManage' => $this->l->t('Manage share'),
			'shared' => $this->l->t('Shared'),
			'ovTitle' => $this->l->t('Shared (%s active)', ['%s']),
			'ovHint' => $this->l->t('Links stop working at once when revoked.'),
			'ovExpired' => $this->l->t('show expired (deleted after 30 days)'),
			'ovObject' => $this->l->t('Object'),
			'ovType' => $this->l->t('Type'),
			'ovStatus' => $this->l->t('Status'),
			'ovExpires' => $this->l->t('Expires'),
			'ovViews' => $this->l->t('Views'),
			'ovActions' => $this->l->t('Actions'),
			'stActive' => $this->l->t('active'),
			'stOff' => $this->l->t('deactivated'),
			'stExpired' => $this->l->t('expired'),
			'stGone' => $this->l->t('not available'),
			'stPw' => $this->l->t('password needed (admin setting)'),
			'stMax' => $this->l->t('expired (admin maximum)'),
			'stReshare' => $this->l->t('not valid: shared with you without the right to share it'),
			'shWhyReshare' => $this->l->t('Your sync folder lies in a folder shared with you without the right to share it again: your links show “not valid” and no new link can be made. Ask its owner for that right.'),
			'mShareReshare' => $this->l->t('Sharing not possible: the folder was shared with you without the right to share it'),
			'shWhyPw' => $this->l->t('The admin now requires a password: the link shows “not valid” until you set one.'),
			'shWhyMax' => $this->l->t('The admin lowered the maximum expiry: the link has expired. Set a new expiry to use it again.'),
			'ovSub' => $this->l->t('incl. sub-notebooks · %s notes', ['%s']),
			'ovTagHint' => $this->l->t('dynamic · currently %s notes', ['%s']),
			'ovDays' => $this->l->t('%s days', ['%s']),
			'ovTomorrow' => $this->l->t('tomorrow'),
			'ovToday' => $this->l->t('today'),
			'ovEdit' => $this->l->t('Edit'),
			'ovEditTitle' => $this->l->t('Expiry, password, display name'),
			'ovDeactivate' => $this->l->t('Deactivate'),
			'ovActivate' => $this->l->t('Activate'),
			'ovRevoke' => $this->l->t('Revoke'),
			'ovExplain' => $this->l->t('Deactivate = link answers “not valid” until activated again. Revoke = share deleted for good. New link = old link stops working at once. Expiry can be changed under “Edit”.'),
			'ovEmpty' => $this->l->t('No shares.'),
			'ovOff' => $this->l->t('Sharing by link is not allowed for you at the moment: your links answer “not valid” until the admin allows it again. You can still revoke them.'),
			'unavailable' => $this->l->t('(not available)'),
			'select' => $this->l->t('Select a note.'),
			'mFilter' => $this->l->t('Filter by this tag'),
			'mExclude' => $this->l->t('Exclude notes with this tag'),
			'mOnly' => $this->l->t('Only this tag'),
			'mHideTag' => $this->l->t('Hide tag'),
			'mUnhideTag' => $this->l->t('Show tag again'),
			'hiddenNotes' => $this->l->t('%s notes hidden · show', ['%s']),
			'hiddenTags' => $this->l->t('%s tags hidden · show', ['%s']),

			// Editing a note (0.4) and the home screen hint (PWA stage 1)
			'edit' => $this->l->t('Edit note'),
			'editTitle' => $this->l->t('Change title and text of this note (only this note is written)'),
			'eHead' => $this->l->t('Editing'),
			'eOpened' => $this->l->t('opened at %s', ['%s']),
			'eSave' => $this->l->t('Save'),
			'eSaving' => $this->l->t('Saving …'),
			'eCancel' => $this->l->t('Cancel'),
			'eTitle' => $this->l->t('Title'),
			'eAutoTitle' => $this->l->t('Title (taken from the first line)'),
			'eBody' => $this->l->t('Text of the note (Markdown)'),
			'eNoChanges' => $this->l->t('No changes'),
			'eUnsaved' => $this->l->t('Unsaved changes'),
			'eFoot1' => $this->l->t('Markdown · images stay as ![…](:/…)'),
			'eFoot2' => $this->l->t('Saving writes only this one note'),
			'eDiscard' => $this->l->t('Discard your changes?'),
			'eClose' => $this->l->t('Close'),
			'eSavedB' => $this->l->t('Saved'),
			'eSavedT' => $this->l->t('– shows up in Joplin after the next sync.'),
			'eConfB' => $this->l->t('The note was changed elsewhere in the meantime.'),
			'eConfCopy' => $this->l->t('Your version was saved as a copy:'),
			'eQuote' => $this->l->t('“%s”', ['%s']),
			'eNew' => $this->l->t('new'),
			'eConfT' => $this->l->t('Below you see the other, newer version. Nothing was overwritten – merge the two by hand if needed, then delete the copy.'),
			'eBusyB' => $this->l->t('Joplin is syncing right now – please try again in a moment.'),
			'eBusyT' => $this->l->t('Nothing was saved; your text is still here.'),
			'eRetry' => $this->l->t('Save again'),
			'eUnconfB' => $this->l->t('Saving not confirmed.'),
			'eUnconfT' => $this->l->t('The server wrote the note but could not read it back exactly as sent. Your text is still here. Please check the note in Joplin; the previous version is in the file versions of Nextcloud (if the app Versions is enabled).'),
			'eFailB' => $this->l->t('Not saved.'),
			'eFailT' => $this->l->t('The note could not be saved safely (%s). Your text is still here.', ['%s']),
			'eNet' => $this->l->t('no connection to the server'),
			'rEncrypted' => $this->l->t('Encrypted – editing works only in your Joplin apps, because only they have the key.'),
			'rE2ee' => $this->l->t('End-to-end encryption is on or set up for this sync target – editing works only in your Joplin apps, so that the server never writes plain text into it.'),
			'rHtml' => $this->l->t('HTML note – please edit it in Joplin.'),
			'rLocked' => $this->l->t('Locked note – unlock it in Joplin to edit it.'),
			'rTrash' => $this->l->t('In the trash – restore it in Joplin to edit it.'),
			'rReadonly' => $this->l->t('Read only: this folder is shared with you for reading only.'),
			'rToolarge' => $this->l->t('Too large to edit here (over 1 MB) – please edit it in Joplin.'),
			'rFormat' => $this->l->t('Unknown sync target format – editing is off so that nothing gets damaged.'),
			'rDisabled' => $this->l->t('Editing is switched off by the administrator.'),
			'rGone' => $this->l->t('This note no longer exists.'),
			'whySum' => $this->l->t('What happens when you edit'),
			'eAuto' => $this->l->t('Save automatically'),
			'eSavedS' => $this->l->t('Saved'),
			'eAgoS' => $this->l->t('%s s ago', ['%s']),
			'eAgoM' => $this->l->t('%s min ago', ['%s']),
			'eUnsavedS' => $this->l->t('Unsaved'),
			'eStoppedS' => $this->l->t('Paused – not saved'),
			'eStoppedB' => $this->l->t('Paused: the note was changed elsewhere in the meantime.'),
			'eStoppedT' => $this->l->t('Saving automatically has stopped for this note, nothing was overwritten.'),
			'eAsCopy' => $this->l->t('Save my version as a copy'),
			'eReload' => $this->l->t('Load the newer version'),
			'eReloadT' => $this->l->t('(your changes are then lost)'),
			'eDone' => $this->l->t('Done'),
			'eAutoFoot1' => $this->l->t('Saves after a 2 s pause in typing, when you switch notes and when you leave'),
			'eOffFoot1' => $this->l->t('Off: written only when you press “Save”'),
			'eOffFoot2' => $this->l->t('When you leave, Note4ALL asks'),
			'eLeaveT' => $this->l->t('Unsaved changes in “%s”', ['%s']),
			'eLeaveB' => $this->l->t('You have changes since %s that are not saved yet.', ['%s']),
			'eLeaveSave' => $this->l->t('writes the note, then you go on.'),
			'eLeaveDiscard' => $this->l->t('Discard'),
			'eLeaveDiscardT' => $this->l->t('your changes are lost, the note stays as last saved.'),
			'eLeaveCancel' => $this->l->t('back to the text.'),
			'eLeftCopy' => $this->l->t('The note was changed elsewhere – your version was saved as a copy: “%s”', ['%s']),
			'whyAuto1' => $this->l->t('On (default): after a short pause in typing the server writes this one note – only if it was not changed elsewhere since – and reads it back to check it. The choice applies to your account on all devices.'),
			'whyAuto2' => $this->l->t('Every intermediate state lands in your Joplin folder and reaches all your devices at the next sync – half sentences too. Without a connection nothing is saved; the display then says “Unsaved”.'),
			'whyAuto3' => $this->l->t('Changed elsewhere in the meantime: saving automatically stops, nothing is overwritten, and a copy is made only when you choose it. Off: as before, only “Save” writes, and Note4ALL asks when you leave.'),
			'eHeldS' => $this->l->t('Not saved – please confirm'),
			'eHeldB' => $this->l->t('Much text deleted – saving automatically waits.'),
			'eHeldT' => $this->l->t('So that a slip does not reach all your devices, an emptied note or one that lost more than half of its text is saved only when you confirm it.'),
			'eHeldSave' => $this->l->t('Save anyway'),
			'eLeaveCopyT' => $this->l->t('the note was changed elsewhere; your version becomes a new note, nothing is overwritten.'),
			'eAgoNow' => $this->l->t('just now'),
			'eAutoFoot2' => $this->l->t('Writes only this one note'),
			'eLimitT' => $this->l->t('Too many copies this hour (at most 30). Nothing was written; your text stays here. Copy it, or try again later.'),
			// Page history (0.5 B1) and links between notes (B2)
			'history' => $this->l->t('Page history'),
			'histClose' => $this->l->t('Close page history'),
			'histCurrent' => $this->l->t('current'),
			'histLoading' => $this->l->t('Loading …'),
			'histAbout' => $this->l->t('Versions from Nextcloud’s app Versions. Nextcloud thins out old versions over time (for example one per day after a day, one per week after 30 days) and deletes them when space runs short.'),
			'histOff' => $this->l->t('No earlier versions available: Nextcloud’s app Versions is off on this server. Ask your admin to switch it on. The Joplin desktop app has a note history of its own.'),
			'histNone' => $this->l->t('No earlier versions of this note yet. Nextcloud keeps one each time the note file is changed.'),
			'histCompare' => $this->l->t('Comparison: version of %s with now', ['%s']),
			'histShown' => $this->l->t('Version of %s shown', ['%s']),
			'histChanges' => $this->l->t('Changes'),
			'histWhole' => $this->l->t('Whole version'),
			'histShow' => $this->l->t('Display'),
			'histAdded' => $this->l->t('+ added since then'),
			'histRemoved' => $this->l->t('− removed since then'),
			'histMd' => $this->l->t('Markdown'),
			'histMdT' => $this->l->t('The changed lines of the Markdown text'),
			'histChangesOf' => $this->l->t('Changes since the version of %s', ['%s']),
			'histTitleSame' => $this->l->t('Title: unchanged.'),
			'histTitleWas' => $this->l->t('Title then: “%s”', ['%s']),
			'histDiff' => $this->l->t('Differences'),
			'histSame' => $this->l->t('The text is the same as now.'),
			'histGap' => $this->l->t('⋯ %s unchanged lines', ['%s']),
			'histBig' => $this->l->t('Too long to compare line by line – here is the whole version.'),
			'histTextOnly' => $this->l->t('The text is compared. Attachments are not part of the history.'),
			'histRestore' => $this->l->t('Restore as new version'),
			'histRestoreT' => $this->l->t('Restore the version of %s?', ['%s']),
			'histRestoreB' => $this->l->t('Title and text from then are saved as the new, current version. Notebook, tags and attachments stay as they are now. The current version is not lost: it stays in the page history.'),
			'histDoCopy' => $this->l->t('Create as a note'),
			'histDoRestore' => $this->l->t('Apply'),
			'histInto' => $this->l->t('Into this note'),
			'histIntoT' => $this->l->t('The note gets this title and text again. Notebook, tags and attachments stay as they are now.'),
			'histNew' => $this->l->t('As a new note'),
			'histNewT' => $this->l->t('A copy “%s” in the same notebook.', ['%s']),
			'histInfo' => $this->l->t('The current version stays in the page history and can be restored at any time. If the note was changed elsewhere in the meantime, Note4ALL creates a copy instead and overwrites nothing.'),
			'histRestored' => $this->l->t('Version restored. The previous one is in the page history.'),
			'histCopied' => $this->l->t('Created as a note of its own: “%s”', ['%s']),
			'histConflict' => $this->l->t('The note was changed elsewhere in the meantime – nothing was overwritten; the version from then is now the note “%s”.', ['%s']),
			'histHtml' => $this->l->t('This version is an HTML note; only Markdown versions can be restored here.'),
			'histNoEdit' => $this->l->t('Restoring works only while editing in the online view is switched on.'),
			'links' => $this->l->t('Links'),
			'linkedWith' => $this->l->t('Links to “%s”', ['%s']),
			'unlinked' => $this->l->t('Without links'),
			// 0.6 P1: the navigation (nav.js)
			'nvUp' => $this->l->t('Move up'),
			'nvDown' => $this->l->t('Move down'),
			'nvSortCustom' => $this->l->t('Custom order'),
			'nvSortAz' => $this->l->t('Name A–Z'),
			'nvSortZa' => $this->l->t('Name Z–A'),
			'nvSortSub' => $this->l->t('Sort sub-notebooks'),
			'nvSort' => $this->l->t('Sort notebooks'),
			'nvSplit' => $this->l->t('Height of the section %s', ['%s']),
			'nvExpandAll' => $this->l->t('Expand the whole list'),
			'nvCollapseAll' => $this->l->t('Collapse the whole list'),
			'nvExpandBelow' => $this->l->t('Expand all below'),
			'nvCollapseBelow' => $this->l->t('Collapse all below'),
			'nvIcon' => $this->l->t('Choose a symbol …'),
			'nvIconSearch' => $this->l->t('Search, e.g. house'),
			'nvIconNone' => $this->l->t('Remove symbol'),
			'nvIconHint' => $this->l->t('Stored as Joplin\'s notebook icon'),
			'nvIcFreq' => $this->l->t('Frequent'),
			'nvIcObj' => $this->l->t('Objects'),
			'nvIcNat' => $this->l->t('Nature'),
			'nvIcTrav' => $this->l->t('Travel'),
			'nvColor' => $this->l->t('Colour'),
			'nvColorNone' => $this->l->t('No colour'),
			'nvC_red' => $this->l->t('Red'),
			'nvC_orange' => $this->l->t('Orange'),
			'nvC_yellow' => $this->l->t('Yellow'),
			'nvC_green' => $this->l->t('Green'),
			'nvC_teal' => $this->l->t('Teal'),
			'nvC_blue' => $this->l->t('Blue'),
			'nvC_purple' => $this->l->t('Purple'),
			'nvC_pink' => $this->l->t('Pink'),
			'nvC_grey' => $this->l->t('Grey'),
			'nvFav' => $this->l->t('Add to favourites'),
			'nvUnfav' => $this->l->t('Remove from favourites'),
			'nvFavorite' => $this->l->t('Favourite'),
			'nvFavorites' => $this->l->t('Favourites'),
			'nvPin' => $this->l->t('Pin'),
			'nvUnpin' => $this->l->t('Unpin'),
			'nvPinned' => $this->l->t('Pinned'),
			'nvPinnedSec' => $this->l->t('Pinned'),
			'nvSelection' => $this->l->t('Selection'),
			'nvSelected' => $this->l->t('%s selected', ['%s']),
			'nvMove' => $this->l->t('Move …'),
			'nvSelClear' => $this->l->t('Clear the selection (Esc)'),
			'nvMoveTitle' => $this->l->t('Move %s items', ['%s']),
			'nvMovedN' => $this->l->t('%1$s items moved to “%2$s”', ['%1$s', '%2$s']),
			'nvMovedPart' => $this->l->t('%1$s of %2$s items moved to “%3$s”.', ['%1$s', '%2$s', '%3$s']),
			'nvTrashTitle' => $this->l->t('Move %s items to the trash?', ['%s']),
			'nvTrashBody' => $this->l->t('They can be restored from the trash; notebooks go with everything in them.'),
			'nvTrashedN' => $this->l->t('%s items moved to the trash', ['%s']),
			'nvTrashedPart' => $this->l->t('%1$s of %2$s items moved to the trash.', ['%1$s', '%2$s']),
			'nvRestoredN' => $this->l->t('%s items restored', ['%s']),
			'nvDragMixed' => $this->l->t('%s items', ['%s']),
			'nvDragFolders' => $this->l->t('%s notebooks', ['%s']),
			'nvDragNotes' => $this->l->t('%s notes', ['%s']),
			'nvDropBetween' => $this->l->t('Place next to “%s”', ['%s']),
			'nvDropList' => $this->l->t('Drop here = into “%s”', ['%s']),
			'nvDropListHint' => $this->l->t('Release to move · Esc cancels'),
			'nvOrdered' => $this->l->t('Order changed'),
			'nvRefresh' => $this->l->t('Refresh'),
			'nvSecOpen' => $this->l->t('Expand section'),
			'nvSecClose' => $this->l->t('Collapse section'),
			'nvSelectAll' => $this->l->t('Select all'),
			'nvLinks' => $this->l->t('References'),
			'nvLinksTo' => $this->l->t('Links to this note (%s)', ['%s']),
			'nvLinksNone' => $this->l->t('No note links to “%s”. To make a link: type [[ in the editor and choose a note.', ['%s']),
			'nvShareOff' => $this->l->t('Sharing by link is switched off by your admin'),
			'nvNoTags' => $this->l->t('No tags yet'),
			'nvHiddenSec' => $this->l->t('Hidden'),
			'unlinkedHint' => $this->l->t('Notes that link to no other note and that no other note links to (only notes you can see count).'),
			'eNoVersions' => $this->l->t('Without a safety net: Nextcloud keeps no earlier versions of your files (the app Versions is off). There is no version history, and an earlier state of this note cannot be brought back here. Ask your admin to switch Versions on.'),
			'whyGoal' => $this->l->t('Goal'),
			'whyGoalT' => $this->l->t('Change a note quickly in the browser, without a Joplin app and without anything being loaded beforehand.'),
			'whyHow' => $this->l->t('How it works'),
			'whyHowT' => $this->l->t('The server writes only the file of this one note into your Joplin folder in Nextcloud – and only if it is unchanged since you opened it (Nextcloud’s ETag and a checksum of the content). Then it reads it back and checks it. Your Joplin apps fetch the change at the next sync.'),
			'whyProt' => $this->l->t('Protects against'),
			'whyProt1' => $this->l->t('Overwriting: if the note was changed elsewhere in the meantime, nothing is overwritten – your version is saved as a new note in the same notebook (without tags).'),
			'whyProt2' => $this->l->t('Writing while Nextcloud has the file locked or an older Joplin app holds a sync lock: then nothing is written. From the check to the write Note4ALL holds the file lock itself, so no Joplin upload can slip in between.'),
			'whyProt3' => $this->l->t('A copy of your notes in the browser: nothing is stored on the device.'),
			'whyNot' => $this->l->t('Does not protect against'),
			'whyNot1' => $this->l->t('Changes past Nextcloud: Nextcloud’s file lock covers what goes through Nextcloud (Joplin apps, Files, WebDAV). A file changed directly on an external storage in the moment of saving is overwritten; the other version stays in the file versions of Nextcloud (if the app Versions is enabled).'),
			'whyNot2' => $this->l->t('While you type, the text is in the browser’s memory. Whoever uses your unlocked device can see it.'),
			'whyNot3' => $this->l->t('Unsaved text is lost when you close the window or the connection breaks (on purpose there is no draft store).'),
			'whyNot4' => $this->l->t('Two people change the same note: in the end there are two versions that you merge by hand. A Joplin app with its own unsynced change of the note creates a conflict note at its next sync (Joplin’s normal behaviour).'),
			'whyNo' => $this->l->t('Not possible'),
			'whyNoT' => $this->l->t('Encrypted notes and sync targets with end-to-end encryption, HTML notes, locked notes, notes in the trash, notes over 1 MB and notes in a folder you may only read. Shared links always stay read only.'),
			'pwaB' => $this->l->t('Tip: add to home screen'),
			'pwaT' => $this->l->t('Then you open your notes like an app. Nothing is stored on the phone; without internet it does not work.'),
			'pwaHow' => $this->l->t('How to'),
			'pwaAndroid' => $this->l->t('Android (Chrome): menu ⋮ → “Add to home screen” or “Install app”'),
			'pwaIos' => $this->l->t('iPhone (Safari): Share □↑ → “Add to Home Screen”'),
			'pwaHide' => $this->l->t('Don’t show again'),
			// 0.6: the admins' hint after the update, once (the Joplin web app is now off unless switched on)
			'waB' => $this->l->t('Note4ALL now opens this online view. The Joplin web app is off since this update.'),
			'waT' => $this->l->t('Your notes and the sync folder are unchanged. To offer the web app again:'),
			'waLink' => $this->l->t('Administration settings → Note4ALL'),
			'waHide' => $this->l->t('Close, don’t show again'),
			// Writing beyond the text (0.5 stage C): new notes and notebooks, move, tags, attachments, trash; stage B leftovers
			'recent' => $this->l->t('Recently edited'),
			'trash' => $this->l->t('Trash'),
			'retry' => $this->l->t('Try again'),
			'syncWait' => $this->l->t('Will be updated after the sync …'),
			'timeout' => $this->l->t('the server did not answer in time'),
			'entry1' => $this->l->t('1 note'),
			'sub1' => $this->l->t('1 sub-notebook'),
			'subs' => $this->l->t('%s sub-notebooks', ['%s']),
			'hiddenNote1' => $this->l->t('1 note hidden · show'),
			'ovSub1' => $this->l->t('incl. sub-notebooks · 1 note'),
			'ovTagHint1' => $this->l->t('dynamic · currently 1 note'),
			'wCycle' => $this->l->t('A notebook cannot go into itself or one of its sub-notebooks.'),
			'wName' => $this->l->t('The name is empty or too long (at most 200 characters).'),
			'wNotfolder' => $this->l->t('The target is not a notebook (any more).'),
			'wConflict' => $this->l->t('Changed elsewhere in the meantime: nothing was written. Please try again.'),
			'wQuota' => $this->l->t('Your Nextcloud storage is full: nothing was written. Delete files in Nextcloud or ask your administration for more storage.'),
			'pickHere' => $this->l->t('now here'),
			'pickTop' => $this->l->t('Top level (in no other notebook)'),
			'wNew' => $this->l->t('New'),
			'wNewNote' => $this->l->t('New note'),
			'wNewNb' => $this->l->t('New notebook …'),
			'wNewSub' => $this->l->t('New sub-notebook'),
			'wNewSubDots' => $this->l->t('New sub-notebook …'),
			'wIn' => $this->l->t('in %s', ['%s']),
			'wNotSaved' => $this->l->t('now · not saved yet'),
			'nbTitle' => $this->l->t('New notebook'),
			'nbName' => $this->l->t('Name'),
			'nbWhere' => $this->l->t('Where?'),
			'nbCreate' => $this->l->t('Create'),
			'nbInSub' => $this->l->t('Chosen: sub-notebook in “%s”.', ['%s']),
			'nbTop' => $this->l->t('Chosen: top level.'),
			'nbSync' => $this->l->t('Appears in your Joplin apps after the next sync.'),
			'nbCreated' => $this->l->t('Notebook “%s” created', ['%s']),
			'mvMenu' => $this->l->t('Move …'),
			'mvTitle' => $this->l->t('Move “%s”', ['%s']),
			'mvSearch' => $this->l->t('Search notebook'),
			'mvSearchPh' => $this->l->t('e.g. Garden'),
			'mvTarget' => $this->l->t('Target notebook'),
			'mvPick' => $this->l->t('Choose a notebook'),
			'mvTo' => $this->l->t('Move to “%s”', ['%s']),
			'mvDropTip' => $this->l->t('Move into “%s”', ['%s']),
			'mvHintNote' => $this->l->t('Only the notebook of the note changes; text, tags, attachments and links stay. Undo: in the message afterwards, or move it again.'),
			'mvHintNb' => $this->l->t('The notebook moves with everything in it. Undo: in the message afterwards, or move it again.'),
			'mvDone' => $this->l->t('“%1$s” moved to “%2$s”', ['%1$s', '%2$s']),
			'undo' => $this->l->t('Undo'),
			'tgAdd' => $this->l->t('＋ Tag'),
			'tgEdit' => $this->l->t('Edit tags'),
			'tgAddLabel' => $this->l->t('Add tag'),
			'tgList' => $this->l->t('Suggested tags'),
			'tgHint' => $this->l->t('Enter = add · × at a tag = remove it from this note (the tag stays for other notes).'),
			'tgCreate' => $this->l->t('Create new tag “%s”', ['%s']),
			'tgAdded' => $this->l->t('%s added', ['%s']),
			'tgRemove' => $this->l->t('Remove %s from this note', ['%s']),
			'wMore' => $this->l->t('More'),
			'upBtn' => $this->l->t('Attachment'),
			'upMenu' => $this->l->t('Insert attachment …'),
			'exMenu' => $this->l->t('Export …'),
			'test' => $this->l->t('Test'),
			'trMenu' => $this->l->t('Move to trash …'),
			'upTitle' => $this->l->t('Insert attachment into “%s”', ['%s']),
			'upDrop' => $this->l->t('Drag files here'),
			'upOr' => $this->l->t('or'),
			'upChoose' => $this->l->t('Choose files'),
			'upMany' => $this->l->t('– also several at once'),
			'upCam' => $this->l->t('Take photo'),
			'upPhotos' => $this->l->t('From photos'),
			'upFiles' => $this->l->t('Choose files (several at once)'),
			'upAllowed' => $this->l->t('Pictures, PDF, office, text and audio files, at most 20 MB per file. While editing it goes in at the cursor, else at the end of the note.'),
			'upKeep' => $this->l->t('Keep photo data (time taken, place)'),
			'upOnL' => $this->l->t('On:'),
			'upOn' => $this->l->t('Time taken, place and camera stay in the picture file and are shown below the picture. They reach all your Joplin devices with the sync, and anyone you send the file to can see the place. Shared links show the place only if you switch on “Share location data” there.'),
			'upOffL' => $this->l->t('Off:'),
			'upOff' => $this->l->t('Note4ALL removes these data before saving. The photo on your device stays as it is.'),
			'upRemember' => $this->l->t('Your choice is remembered for the next time.'),
			'upWait' => $this->l->t('waiting'),
			'upSending' => $this->l->t('%s is being uploaded', ['%s']),
			'upOk' => $this->l->t('✓ inserted'),
			'upBad' => $this->l->t('✕ not inserted'),
			'upTaken' => $this->l->t('Taken %s', ['%s']),
			'upPlace' => $this->l->t('with place'),
			'upNoMeta' => $this->l->t('photo data removed'),
			'upNoMetaFound' => $this->l->t('no photo data in the file'),
			'upTooBig' => $this->l->t('Too large: at most %s MB per file.', ['%s']),
			'upType' => $this->l->t('HTML and SVG files are not accepted because they can contain program code. Tip: save as PDF.'),
			'upClean' => $this->l->t('The photo data cannot be removed from this kind of file, e.g. HEIC or video: nothing was written. Switch on “Keep photo data” or convert the file.'),
			'upEmpty' => $this->l->t('The file is empty.'),
			'upStopped' => $this->l->t('Cancelled, not inserted.'),
			'upStop' => $this->l->t('Cancel the remaining files'),
			'upDone' => $this->l->t('Done'),
			'upEach' => $this->l->t('Each attachment is written and checked on its own. Cancelling stops only the files still waiting; the ones already inserted stay in the note.'),
			'upSaveFirst' => $this->l->t('Type a title or text first: the note is created with the first save, then you can add attachments.'),
			'mapTitle' => $this->l->t('Choose map service'),
			'mapWhich' => $this->l->t('Where should “open map” lead?'),
			'mapOsm' => $this->l->t('OpenStreetMap'),
			'mapGoogle' => $this->l->t('Google Maps'),
			'mapApple' => $this->l->t('Apple Maps'),
			'mapNc' => $this->l->t('Nextcloud Maps'),
			'mapHint' => $this->l->t('When you open the map, the coordinates of the photo go to the chosen service. A setting of your account.'),
			'mapSave' => $this->l->t('Save'),
			'mapSaved' => $this->l->t('Map service saved'),
			'ulTitle' => $this->l->t('Remove the attachment from the note?'),
			'ulBody' => $this->l->t('The link to the attachment is taken out of the text. Note4ALL does not delete the file itself: Joplin cleans up attachments no longer used later. Until then you can undo the step in the page history.'),
			'ulOk' => $this->l->t('Remove'),
			'ulDone' => $this->l->t('Removed from the note'),
			'ulNone' => $this->l->t('The note had no link to it (any more).'),
			'trOk' => $this->l->t('Move to trash'),
			'trNoteT' => $this->l->t('Move “%s” to the trash?', ['%s']),
			'trNoteB' => $this->l->t('The note disappears from all lists – after the next sync also in your Joplin apps. It is not deleted for good: in the trash you can restore it, here or in Joplin.'),
			'trFinal' => $this->l->t('Only Joplin deletes for good: when you empty the trash there, or automatically after the period set in Joplin (default 90 days).'),
			'trNbT' => $this->l->t('Move notebook “%s” to the trash?', ['%s']),
			'trNbB' => $this->l->t('The notebook goes to the trash with everything in it: %1$s and %2$s. After the next sync also in your Joplin apps.', ['%1$s', '%2$s']),
			'trNbFinal' => $this->l->t('Restoring works in the trash, here or in Joplin. Only Joplin deletes for good (empty the trash, or automatically after the period set in Joplin, default 90 days).'),
			'trNbOk' => $this->l->t('Move notebook to trash'),
			'trDone' => $this->l->t('“%s” moved to the trash', ['%s']),
			'trIn' => $this->l->t('In the trash (%s)', ['%s']),
			'trEmpty' => $this->l->t('The trash is empty.'),
			'trHint' => $this->l->t('Only Joplin deletes for good (empty the trash, or automatically after the period set in Joplin, default 90 days). Note4ALL never deletes for good.'),
			'trNbRow' => $this->l->t('%1$s (%2$s)', ['%1$s', '%2$s']),
			'trGone' => $this->l->t('%s (no longer there)', ['%s']),
			'trWhen' => $this->l->t('deleted %s', ['%s']),
			'trFrom' => $this->l->t('from %s', ['%s']),
			'trSince' => $this->l->t('In the trash since %s', ['%s']),
			'trBefore' => $this->l->t('before in %s', ['%s']),
			'trReadOnly' => $this->l->t('This note is in the trash and can only be read.'),
			'trNbInfo' => $this->l->t('This notebook is in the trash with its notes and sub-notebooks.'),
			'trRestore' => $this->l->t('Restore'),
			'trWhereT' => $this->l->t('Where should “%s” go?', ['%s']),
			'trTo' => $this->l->t('Restore to “%s”', ['%s']),
			'trWhereHint' => $this->l->t('The notebook of this note is gone or in the trash: choose where the note goes back to.'),
			'trRestored' => $this->l->t('“%s” restored', ['%s']),
			'trRestoredIn' => $this->l->t('“%1$s” restored in “%2$s”', ['%1$s', '%2$s']),
			'trRestoredTop' => $this->l->t('“%s” restored at the top level because its former notebook is gone', ['%s']),
			'exNone' => $this->l->t('Nothing to export.'),
			'exBusy' => $this->l->t('An export is already running for your account. Try again when its download has finished.'),
			'exServer' => $this->l->t('Too many exports are running on this server right now. Try again in a few minutes.'),
			'exSpace' => $this->l->t('The server has too little free temporary space for this export right now. Export less at once, or try again later.'),
			'exSkipped' => $this->l->t('%s encrypted or unreadable notes were left out.', ['%s']),
			'wTooMany' => $this->l->t('Too many items at once for the online view (at most %s): please do this in Joplin.', ['%s']),
			'nbActions' => $this->l->t('Notebook actions'),
			'undoKey' => $this->l->t('Undo: %s', ['%s']),
			'ctrlZ' => $this->l->t('Ctrl+Z'),
			'nbRename' => $this->l->t('Renaming works later in the notebook menu.'),
			// 0.5 E: rename a notebook; what went into the trash together (an interrupted notebook trash)
			'rnMenu' => $this->l->t('Rename …'),
			'rnTitle' => $this->l->t('Rename notebook “%s”', ['%s']),
			'rnOk' => $this->l->t('Rename'),
			'rnHint' => $this->l->t('Your Joplin apps show the new name after their next sync.'),
			'rnDone' => $this->l->t('“%1$s” renamed to “%2$s”', ['%1$s', '%2$s']),
			'tgRow' => $this->l->t('Went into the trash together: %s', ['%s']),
			'tgInfo' => $this->l->t('Moving a notebook to the trash stopped midway: these went in, their notebook did not. “Restore” puts all of them back where they were.'),
			'tgInfoSame' => $this->l->t('These went into the trash at the same moment, without their notebook – for example notes deleted together in Joplin, or the rest of a restore that stopped midway. “Restore” puts all of them back where they were; the list below restores single ones.'),
			'tgDone' => $this->l->t('Restored: %s', ['%s']),
			'tgLeft' => $this->l->t('Restored. %s notes stay in the trash because their notebook is gone: restore them one by one.', ['%s']),
			'stNoNb' => $this->l->t('Create a notebook first – the shared text was not saved.'),
			'stHint' => $this->l->t('Taken from a shared link or another app – not saved yet. Check the text before you save.'),
			'newNoNb' => $this->l->t('Create a notebook first: a new note needs one.'),
			'upKeptS' => $this->l->t('photo data kept'),
			'topLevel' => $this->l->t('Top level'),
			// 0.5 usability: pasted pictures, notes open in the editor, keyboard
			'shotName' => $this->l->t('Screenshot'),
			// 0.6 B24: light or dark
			'thAuto' => $this->l->t('Automatic (as the system)'),
			'thAutoNc' => $this->l->t('Automatic (as Nextcloud)'),
			'thLight' => $this->l->t('Light'),
			'thDark' => $this->l->t('Dark'),
			'thMenu' => $this->l->t('Appearance'),
			// 0.6 B27: the diagnostics log
			'diagCopy' => $this->l->t('Copy diagnostics'),
			'diagTitle' => $this->l->t('Diagnostics'),
			'diagAgain' => $this->l->t('Copy again'),
			'diagCopied' => $this->l->t('Copied to the clipboard: %s events.', ['%s']),
			'diagSelect' => $this->l->t('The browser did not allow copying. Select the text below and copy it (Ctrl+C).'),
			'diagWhat' => $this->l->t('Only for finding faults, for example for whoever helps you. It contains the app version, the browser, the last 500 events of this page: requests (kind, status, duration; ids replaced, no values), script errors (cleaned) and the kind of view changes. It contains no titles, note texts, search words, file names, ids and not your user name. It is kept only in the memory of this page and is gone when you close or reload it; Note4ALL sends it nowhere.'),
			// 0.6 B11: quick note and the default notebook for new notes
			'quick' => $this->l->t('Quick note'),
			'quickT' => $this->l->t('Quick note in the default notebook (%s)', ['%s']),
			'quickName' => $this->l->t('Quick notes'),
			'quickMade' => $this->l->t('New notebook “%s”: quick notes go there from now on.', ['%s']),
			'quickTaken' => $this->l->t('Quick notes go to “%s” from now on.', ['%s']),
			'stdNow' => $this->l->t('Quick notes go to “%s” from now on.', ['%s']),
			'stdBadge' => $this->l->t('Default'),
			'stdHint' => $this->l->t('Default notebook: quick notes go here'),
			'stdLabel' => $this->l->t('Default notebook for new notes'),
			'stdNone' => $this->l->t('None (“%s” is made when needed)', ['%s']),
			'stdHintSet' => $this->l->t('“Quick note” (Alt+N) writes into it. A setting of your account.'),
			'kCtrl' => $this->l->t('Ctrl'), 'kAlt' => $this->l->t('Alt'), 'kDel' => $this->l->t('Delete'),
			'keys' => [
				'title' => $this->l->t('Keyboard shortcuts'),
				'hint' => $this->l->t('Shortcuts of the page work when no text field has the focus.'),
				'gPage' => $this->l->t('Page'), 'gEdit' => $this->l->t('Editing'),
				'newNote' => $this->l->t('New note'), 'quick' => $this->l->t('Quick note in the default notebook'), 'search' => $this->l->t('Search'), 'overview' => $this->l->t('This overview'),
				'move' => $this->l->t('Previous or next notebook or note'), 'open' => $this->l->t('Open or close a notebook'),
				'rename' => $this->l->t('Rename the notebook'), 'trash' => $this->l->t('Move the note to the trash (asks first)'),
				'menu' => $this->l->t('Menu of the notebook or note'), 'undo' => $this->l->t('Undo a move or trash (while its message is shown)'),
				'save' => $this->l->t('Save'), 'titleNext' => $this->l->t('In the title: on to the text'), 'link' => $this->l->t('Link (web address or note)'),
				'noteLink' => $this->l->t('Link to another note'), 'check' => $this->l->t('At the start of a line: checklist item'),
				'heads' => $this->l->t('Heading 1 to 3'),
			],
		];
		$title = $this->l->t('Note4ALL Online');
		$back = $e($this->l->t('Back'));
		$collapse = $e($this->l->t('Collapse column'));
		$prefs = ['layout' => $this->settings->layout($user->getUID()), 'pwaHint' => $this->settings->pwaHint($user->getUID()),
			'autosave' => $this->settings->autosave($user->getUID()), 'keepMeta' => $this->settings->keepMeta($user->getUID()),
			'maps' => $this->settings->maps($user->getUID()), 'ncMaps' => $this->ncMaps($user),
			'editor' => $this->settings->editorMode($user->getUID()), 'view' => $this->settings->view($user->getUID()), 'openEdit' => $this->settings->openEdit($user->getUID()),
			'theme' => $this->settings->theme($user->getUID()), 'ncTheme' => $this->settings->ncTheme($user->getUID()),
			'nav' => $this->settings->nav($user->getUID()), 'ribbon' => $this->settings->ribbon($user->getUID()),
			'webAppHint' => $this->webAppHint($user)];
		if ($prefs['webAppHint']) {
			$prefs['webAppAdmin'] = $this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'note4all']) . '#n4a-webapp';
		}
		foreach (OnlineSettings::HIDDEN_PARAMS as $key => $kind) {
			$prefs[$key] = $this->settings->hidden($user->getUID(), $kind);
		}
		$text['wys'] = EditorAssetController::texts($this->l); // the formatted editor (0.5, W)
		// the network view (0.6 B36, online/graph.js)
		$text['graph'] = [
			'btn' => $this->l->t('Network view'),
			'menu' => $this->l->t('Show in network view'),
			'mindMenu' => $this->l->t('Show as mind map'),
			'net' => $this->l->t('Network'),
			'mind' => $this->l->t('Mind map'),
			'view' => $this->l->t('View'),
			'scope' => $this->l->t('Scope'),
			'sNote' => $this->l->t('This note'),
			'sFolder' => $this->l->t('Notebook “%s”', ['%s']),
			'sAll' => $this->l->t('All'),
			'depth' => $this->l->t('Depth'),
			'depthT' => $this->l->t('Link steps from this note'),
			'list' => $this->l->t('As list'),
			'zin' => $this->l->t('Zoom in'),
			'zout' => $this->l->t('Zoom out'),
			'fit' => $this->l->t('Fit to the view'),
			'close' => $this->l->t('Close network view'),
			'hintNet' => $this->l->t('Point at a note: its neighbours · click: open'),
			'hintMind' => $this->l->t('Notebook “%s” as a tree · click on a notebook: open or close it', ['%s']),
			'hintMindAll' => $this->l->t('All notebooks as a tree · click on a notebook: open or close it'),
			'legendNet' => $this->l->t('Arrow = link · size = number of links'),
			'legendMind' => $this->l->t('Box = notebook · dot = note'),
			'status' => $this->l->t('%1$s notes · %2$s links', ['%1$s', '%2$s']),
			'cut' => $this->l->t('Too many to show all: the most recently changed are shown (%1$s of %2$s).', ['%1$s', '%2$s']),
			'enc' => $this->l->t('Encrypted notes left out: %s', ['%s']),
			'loading' => $this->l->t('Loading the network …'),
			'building' => $this->l->t('Reading the notes (%1$s of %2$s) …', ['%1$s', '%2$s']),
			'none' => $this->l->t('No links to or from this note yet.'),
			'empty' => $this->l->t('No notes here.'),
			'netLabel' => $this->l->t('Network of notes: arrow keys move between notes, Enter opens one'),
			'mindLabel' => $this->l->t('Mind map: arrow keys move, right and left open or close a notebook, Enter opens a note'),
			'node' => $this->l->t('%1$s – %2$s, links: %3$s', ['%1$s', '%2$s', '%3$s']),
			'links' => $this->l->t('links: %s', ['%s']),
			'noFolder' => $this->l->t('no notebook'),
			'listT' => $this->l->t('Notes of the network'),
		];
		$text['help'] = $this->helpTexts($this->settings->testFeatures($user->getUID()));
		$editor = EditorAssetController::policy($this->origins);
		$fonts = $this->origins->app('font/');
		$css = Theme::modes(Theme::css($fonts) . self::PAGE_CSS);
		$html = '<!DOCTYPE html><html lang="' . $e(str_replace('_', '-', $this->l->getLanguageCode())) . '"' . $this->themeAttr($user->getUID()) . '><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $e($title) . '</title>'
			// Home screen web app (PWA stage 1): manifest and icons only, no service worker, nothing offline.
			. '<link rel="manifest" href="' . $e($manifest) . '"><meta name="theme-color" content="' . self::THEME . '">'
			. '<link rel="apple-touch-icon" href="' . $e($this->origins->app('online/icon/apple-180.png')) . '">'
			// the browser tab's icon (B29 0.5.1): the page is not a Nextcloud template, so it brings its own
			. '<link rel="icon" type="image/png" sizes="192x192" href="' . $e($this->origins->app('online/icon/192.png')) . '">'
			. '<style>' . $css . '</style></head><body>' . self::ICONS . '<div id="n4o" data-level="1" data-locale="' . $e(str_replace('_', '-', $this->l->getLocaleCode())) . '" data-base="' . $e($this->origins->app('online/')) . '"'
			. ' data-token="' . $e((string)\OCP\Util::callRegister()) . '"'
			. ' data-edit="' . ($this->settings->editEnabled() ? '1' : '0') . '"'
			. ' data-version="' . $e($this->appManager->getAppVersion('note4all')) . '"' // B27: in the diagnostics only
			. ' data-test="' . ($this->settings->testFeatures($user->getUID()) ? '1' : '0') . '"'
			. ' data-versions="' . ($this->appManager->isEnabledForUser('files_versions', $user) ? '1' : '0') . '"'
			. ' data-prefs="' . $e((string)json_encode($prefs)) . '"'
			. ' data-l10n="' . $e((string)json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '">'
			. '<header><a class="ncback" id="nc-back" href="' . $e($this->urlGenerator->linkToDefaultPageUrl()) . '" aria-label="' . $e($this->l->t('Back to Nextcloud')) . '" title="' . $e($this->l->t('Back to Nextcloud')) . '">'
			. '<svg class="ic" aria-hidden="true" focusable="false"><use href="#i-apps"/></svg><span>Nextcloud</span></a><span class="vsep" aria-hidden="true"></span>'
			. Theme::brand('Online') . '<input id="q" type="search" placeholder="' . $e($this->l->t('Search title, text, tags (#tag) and links (link:)'))
			. '" aria-label="' . $e($this->l->t('Search title, text, tags (#tag) and links (link:)')) . '" autocomplete="off">'
			. '<span class="ro">' . $e($this->l->t('No copy in the browser')) . '</span>'
			// the buttons on the right of the head (B24 "Appearance"; the page script adds its own here)
			. '<span class="hacts" id="hacts"><button type="button" class="hbtn" id="theme-btn" aria-haspopup="menu" aria-expanded="false" aria-label="' . $e($this->l->t('Appearance')) . '" title="' . $e($this->l->t('Appearance: automatic, light or dark')) . '">'
			. '<svg class="ic" aria-hidden="true" focusable="false"><use href="#i-' . ['auto' => 'auto', 'light' => 'sun', 'dark' => 'moon'][$this->settings->theme($user->getUID())] . '"/></svg></button></span></header><main>'
			. '<section class="pane" id="p1" aria-label="' . $e($this->l->t('Notebooks')) . '"><div class="ptitle"><span>' . $e($this->l->t('Notebooks'))
			// B40 (0.6): read notebooks, list and settings again without reloading the page (also: pull down on the phone)
			. '</span><button type="button" class="refresh" id="refresh-btn" title="' . $e($this->l->t('Refresh')) . '" aria-label="' . $e($this->l->t('Refresh')) . '">⟳</button>'
			. '<button type="button" class="collapse" data-col="1" title="' . $collapse . '" aria-label="' . $collapse . '">«</button></div>'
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
		$csp = "default-src 'none'; script-src " . $script . ' ' . $editor['script'] . ' ' . $editor['graph'] . "; style-src 'sha256-" . base64_encode(hash('sha256', $css, true)) . "' " . $editor['style'] . '; font-src ' . $fonts . '; '
			. 'connect-src ' . $this->origins->app('online/api/') . '; frame-src ' . $note . '; child-src ' . $note . '; '
			. 'manifest-src ' . $manifest . '; '
			// data: only for notebook icons: PNG/JPEG/GIF/WebP decoded, checked (type, size) and written as a new data URL by the server (Marks; the image is not re-encoded), never SVG;
			// online/icon/: the web app's own icons (Chrome checks the manifest icons and the apple-touch-icon against img-src)
			// online/res/: the note's own attachments shown in the formatted editor (0.5; images only, as in the note view)
			. 'img-src data: ' . $this->origins->app('online/icon/') . ' ' . $editor['img'] . "; form-action 'none'; frame-ancestors 'none'; base-uri 'none'";
		$r = new OnlineResponse($html, 'text/html; charset=utf-8', $csp);
		$r->addHeader('Cross-Origin-Opener-Policy', 'same-origin');
		return $r;
	}

	/** data-theme of the user's pages (B24): ' data-theme="dark"' etc., or '' (the system decides). */
	private function themeAttr(string $uid): string {
		$t = $this->settings->themeAttr($uid);
		return $t === '' ? '' : ' data-theme="' . $t . '"';
	}

	/** The user guide on GitHub in the user's language (German, Spanish, else English); the help popovers link to its sections. */
	public static function guideUrl(string $lang): string {
		$l = strtolower(substr($lang, 0, 2));
		return self::GUIDE . (in_array($l, ['de', 'es'], true) ? $l : 'en') . '.md';
	}

	/**
	 * Help popovers (0.5, E1): a short text per main function, shown by the (i) button next to it, and the section of
	 * the guide it links to (anchors of docs/guide.*.md, the same in every language). Plain text only: the page
	 * script puts it in with textContent.
	 */
	private function helpTexts(bool $test): array {
		$h = fn (string $title, string $body, string $anchor) => ['t' => $title, 'b' => $body, 'a' => $anchor];
		return [
			'url' => self::guideUrl($this->l->getLanguageCode()),
			'btn' => $this->l->t('Help: %s', ['%s']),
			'more' => $this->l->t('More in the guide'),
			'close' => $this->l->t('Close help'),
			'edit' => $h($this->l->t('Edit note'), $this->l->t('Changes the title and text of this note in the browser. “Formatted” shows the note as in Joplin, “Markdown” its source text. Parts the editor cannot keep unchanged stay exactly as written. Your Joplin apps get the change with the next sync.'), 'editor'),
			'auto' => $h($this->l->t('Save automatically'), $this->l->t('On: saves a few seconds after you stop typing, when you open another note and when you leave. Off: nothing is saved until you press “Save”. If the note was changed elsewhere in the meantime, nothing is overwritten.'), 'autosave'),
			'hist' => $h($this->l->t('Page history'), $this->l->t('Earlier versions of this note, kept by Nextcloud. Compare one with now or show it whole, and restore it – as the current version or as a note of its own. The current version stays in the history.'), 'history'),
			'linked' => $h($this->l->t('Links'), $this->l->t('Lists the notes that link to this note or that it links to. Only notes you can see. The search finds them as well: link:"title".') . ' ' . $this->l->t('The guide shows how to link notes, with the Zettelkasten method as an example.'), 'link-notes'),
			'move' => $h($this->l->t('Move to another notebook'), $this->l->t('Moves a note or notebook to another notebook – here, from the menu “…” or by dragging it onto a notebook. Right after, the message offers to undo it.'), 'move'),
			'trash' => $h($this->l->t('Trash'), $this->l->t('Nothing is deleted for good: restore it here or in Joplin. Only Joplin deletes for good, when you empty the trash there or after the period set in Joplin (default 90 days).'), 'trash'),
			'tags' => $h($this->l->t('Tags'), $this->l->t('Add or remove tags of this note; a name that does not exist yet becomes a new tag. Careful: a shared link to a tag also shows notes you give that tag later.'), 'tags-edit'),
			'attach' => $h($this->l->t('Attachments and photo data'), $this->l->t('Adds pictures and files to the note, on the phone also straight from the camera. Photo data (time taken, place, camera): with the switch on they stay in the picture, with it off Note4ALL removes them before saving.'), 'attachments-upload'),
			'maps' => $h($this->l->t('Map links'), $this->l->t('Photos with a place get a link “open map”. It opens the service chosen here; only then do the coordinates go to that service. Note4ALL itself sends nothing to it.'), 'map-links'),
			'share' => $h($this->l->t('Share by link'), $this->l->t('A read-only link for people without a Nextcloud account: to a note, a notebook or a tag. You choose how long it is valid and whether it needs a password. Revoked links stop working at once.'), 'share'),
			'menu' => $h($this->l->t('More'), $this->l->t('Move, tags, attachments, page history and trash of this note.') . ($test ? ' ' . $this->l->t('“Export” (test feature): the note as a ZIP download in Markdown; nothing changes in your notes.') : ''), 'more-menu'),
			'rename' => $h($this->l->t('Rename notebook'), $this->l->t('Gives the notebook a new name; its notes and sub-notebooks stay as they are. Right after, the message offers to undo it. Your Joplin apps show the new name after their next sync.'), 'rename'),
			// B16: the switch "Open notes straight in the editor" is gone (always on)
			'view' => $h($this->l->t('View'), $this->l->t('Line spacing, font size, font and width for reading and editing. Only the display changes, never the note. A setting of your account, the same on every device.'), 'view-settings'),
			'diag' => $h($this->l->t('Diagnostics'), $this->l->t('A record of the last 500 events of this page, for finding faults: requests without ids or values, script errors, the kind of view changes, version and browser. No titles, texts, search words or names. Only in the memory of this page; you decide whether to pass it on.'), 'diagnostics'),
			'keys' => $h($this->l->t('Keyboard shortcuts'), $this->l->t('Press ? to see all shortcuts, / or Ctrl+E to search, Ctrl+Alt+N for a new note. They work when no text field has the focus.'), 'shortcuts'),
		];
	}

	/** The page's script (files of the app: nav.js + online.js; the page's policy allows exactly this URL). */
	#[PublicPage]
	#[NoCSRFRequired]
	public function script(): Response {
		if ($this->origins->onNotes()) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		// 0.6 P1: the navigation (nav.js) in front of the page's script, one response (the policy allows exactly this URL)
		$js = (string)file_get_contents(__DIR__ . '/../../online/nav.js') . "\n" . (string)file_get_contents(__DIR__ . '/../../online/online.js');
		return new OnlineResponse($js, 'text/javascript; charset=utf-8', "default-src 'none'; frame-ancestors 'none'");
	}

	/**
	 * Web app manifest of the online view (PWA stage 1): "add to home screen" opens the online view in its own
	 * window. Public (browsers fetch the manifest and its icons without credentials) and the same for everyone: no
	 * user data. No service worker belongs to it (Chrome 108+ on Android, 112+ on desktop install from the menu without
	 * one; Safari on iOS never needs one), so nothing of the notes is kept for offline use. Not on the notes address.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function manifest(): Response {
		if ($this->origins->onNotes()) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$page = $this->origins->app('online/');
		$icon = fn (string $name, string $size, string $purpose) => ['src' => $this->origins->app('online/icon/' . $name . '.png'),
			'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose];
		$m = ['name' => 'Note4ALL Online', 'short_name' => 'Note4ALL', 'id' => $page, 'start_url' => $page, 'scope' => $page,
			'display' => 'standalone', 'background_color' => '#ffffff', 'theme_color' => self::THEME,
			'icons' => [$icon('192', '192x192', 'any'), $icon('512', '512x512', 'any'), $icon('maskable-512', '512x512', 'maskable')],
			// D2 (0.5): a home screen shortcut to a new note, and "Share -> Note4ALL" on Android; GET only: the page opens
			// a new note filled in, which is saved only when the user saves it (a share is no write request: no CSRF)
			'shortcuts' => [['name' => 'New note', 'short_name' => 'New note', 'url' => $page . '#new', 'icons' => [$icon('192', '192x192', 'any')]]],
			'share_target' => ['action' => $page, 'method' => 'GET', 'enctype' => 'application/x-www-form-urlencoded', 'params' => ['title' => 'st_title', 'text' => 'st_text', 'url' => 'st_url']]];
		return new OnlineResponse((string)json_encode($m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'application/manifest+json; charset=utf-8',
			"default-src 'none'; frame-ancestors 'none'; sandbox");
	}

	/**
	 * Icons of the web app manifest and the apple-touch-icon, made from the app logo (images/logo.svg, logo-fullbleed.svg
	 * for the maskable and the iOS icon; PNGs in img/pwa/). The route allows only these four names.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function icon(string $name): Response {
		if ($this->origins->onNotes() || !in_array($name, self::PWA_ICONS, true)) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$png = (string)@file_get_contents(__DIR__ . '/../../img/pwa/' . $name);
		return $png === '' ? OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found')
			: new OnlineResponse($png, 'image/png', "default-src 'none'; frame-ancestors 'none'; sandbox");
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
					+ array_intersect_key($r['mk'] ?? [], ['icon' => 1, 'color' => 1, 'mark' => 1, 'order' => 1, 'favorite' => 1, 'pinned' => 1]);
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
		// B2: notes without links to or from another visible note ("Ohne Verweise")
		$linked = Links::linked($idx['items'], fn (string $nid) => isset($visibleNotes[$nid]));
		$unlinked = count(array_diff_key($visibleNotes, $linked));
		$out = ['folders' => $list, 'hidden' => $hiddenList, 'tags' => $tagList, 'hiddenTags' => $hiddenTagList, 'all' => $all, 'conflicts' => $conflicts, 'orphans' => $orphans,
			'unlinked' => $unlinked,
			// B11: the default notebook for new notes while it is still usable (else none: the page makes one)
			'defaultFolder' => self::usable($idx['items'], $this->settings->defaultFolder($uid)) ? $this->settings->defaultFolder($uid) : '',
			// 0.6 P1 (B14): favourite notes (visible ones) and notebooks
			'favorites' => count(array_filter(array_keys($visibleNotes), fn ($nid) => !empty($idx['items'][$nid]['mk']['favorite'])))
				+ count(array_filter($list, fn ($f) => !empty($f['favorite']))),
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
	 * list does not narrow it down. Conflicts only in view=conflicts. note=<id>: the list entry of that one note only.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function notes(string $folder = '', string $view = '', string $q = '', string $inc = '', string $exc = '',
		string $mode = 'all', int $offset = 0, string $note = '', string $link = ''): Response {
		$t0 = hrtime(true);
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$include = Search::ids($inc, true);
		$exclude = Search::ids($exc, true);
		if (($folder !== '' && !preg_match(SyncItem::ID, $folder)) || ($note !== '' && !preg_match(SyncItem::ID, $note)) || $include === null || $exclude === null
			|| ($link !== '' && !preg_match(SyncItem::ID, $link))
			|| !in_array($view, ['', 'all', 'conflicts', 'orphans', 'unlinked', 'recent', 'favorites'], true) || !in_array($mode, ['all', 'any'], true)
			|| mb_strlen($q) > 200 || $offset < 0) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$uid = $user->getUID();
		$idx = $this->load($uid);
		$items = ($idx['built'] ?? false) ? $idx['items'] : [];
		$query = Search::parse($q);
		$searching = $query['words'] !== [] || $query['tags'] !== [] || $query['links'] !== [];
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
		// B2: links between notes count only among the notes this list could show (no conflict, not hidden)
		$visible = self::shownNote($items, $hidden, $hiddenNotes);
		$linkTargets = array_map(fn (string $term) => Links::targets($items, $term, $visible), $query['links']);
		$backlinks = $link !== '' ? array_flip(Links::backlinks($items, $link, $visible)) : [];
		$linked = $view === 'unlinked' ? Links::linked($items, $visible) : [];
		$hits = [];
		$hiddenHits = [];
		foreach ($items as $id => $r) {
			if ($r['t'] !== SyncItem::NOTE || ($r['f'] & 1)) {
				continue;
			}
			$conflict = (bool)($r['f'] & 2);
			$tags = $noteTags[$id] ?? [];
			if ($note !== '') {
				$ok = $id === $note; // one note by its id (opened by its link, A5): its list entry, wherever it is
			} elseif ($link !== '' && !$searching && !$filtering) {
				$ok = isset($backlinks[$id]); // B2: the notes that link to this one ("Verlinkt mit …")
			} elseif (isset($hidden[$r['p']]) && ($searching || $filtering || $view !== '')) {
				continue; // hidden notebooks: only when opened themselves
			} elseif ($searching || $filtering) {
				$ok = !$conflict && (!$filtering || Search::tagFilter($tags, $include, $exclude, $mode))
					&& (!$searching || Search::matches($r['n'], '', self::titles($tagTitles, $tags), $query, $textHits[$id] ?? []));
				foreach ($linkTargets as $targets) { // every link: term: the note links to one of its notes
					$ok = $ok && Links::linksTo($r, $targets);
				}
			} else {
				$ok = match (true) {
					$view === 'conflicts' => $conflict,
					$view === 'all' => !$conflict,
					$view === 'orphans' => !$conflict && !$this->isFolder($items, $r['p']),
					$view === 'unlinked' => !$conflict && !isset($linked[$id]),
					$view === 'favorites' => !$conflict && !empty($r['mk']['favorite']), // 0.6 P1 (B14)
					// C (0.5): changed in the last 14 days ("recently edited"), at most RECENT of them
					$view === 'recent' => !$conflict && $r['u'] >= (time() - 14 * 86400) * 1000,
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
					'tags' => array_values(array_filter($tags, fn ($t) => !isset($hiddenTags[$t])))]
					+ array_intersect_key($r['mk'] ?? [], ['favorite' => 1, 'pinned' => 1]);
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
		if ($view === 'recent' && !$searching && !$filtering) {
			$hits = array_slice($hits, 0, self::RECENT);
		}
		$total = count($hits);
		$page = array_slice($hits, $offset, self::LIST_LIMIT);
		usort($hiddenHits, fn ($a, $b) => $b['updated'] <=> $a['updated']);
		$out = ['notes' => $page, 'total' => $total, 'offset' => $offset, 'hidden' => array_slice($hiddenHits, 0, self::LIST_LIMIT),
			'hiddenTotal' => count($hiddenHits)];
		if ($searching) {
			$out['tags'] = Search::matchingTags($tagTitles, $query);
		}
		if ($idx !== null && !$idx['complete']) {
			$out['updating'] = true; // index being read (first time or changes): the page may ask again
		}
		return OnlineResponse::json($out, 'index;dur=' . ($this->index->stats['total_ms'] ?? 0)
			. ', text;dur=' . ($this->index->stats['text_ms'] ?? 0) . ', total;dur=' . round((hrtime(true) - $t0) / 1e6, 1));
	}

	/**
	 * Network view (0.6 B36), read only: notes as nodes, links between notes (`:/<id>` in a body, as for the backlinks)
	 * as edges, and the notebook tree for the mind map, from the index (Graph). Never a note body; only what the lists
	 * show (no trash, conflict, encrypted note, hidden note or notebook, nothing below a hidden notebook).
	 *
	 * Exactly one of: `note=<id>&depth=1|2` (the note and the notes up to 1 or 2 link steps away, either direction),
	 * `folder=<id>` (the notebook, the notebooks below it, their notes), `all=1` (everything). 400 for anything else,
	 * 404 if the note or notebook is not one the lists show (hidden, in the trash, encrypted note, unknown).
	 *
	 * Answer (JSON):
	 *   scope      'note' | 'folder' | 'all';  center: the note or notebook id, null for all;  depth: 1|2 (note), else 0
	 *   nodes      [{id, title ('' = untitled), folder (notebook id, '' if none shown), updated (ms), todo, done,
	 *               parent? (Multitool subpage: the parent note's id, a node of the same notebook)}]
	 *              note: walk order, the note first; folder/all: most recently changed first
	 *   edges      [[fromId, toId]]: fromId's text links to toId; both are nodes; each pair once, no self links
	 *   folders    [{id, title ('' if encrypted), parent ('' = top, or a notebook not in this list), enc,
	 *               color? (Multitool colour name), hex? (its colour), mark? (Multitool emoji)}]
	 *              folder/all: the notebooks of the tree; note: the notebooks of the nodes. No notebook icons.
	 *   tree       folder/all: pre-order list for the mind map [{type: 'folder'|'note', id, parent ('' = top), depth
	 *              (0 = top)}]: notebooks in the Multitool order then by title, in each first its sub-notebooks, then
	 *              its notes by title, a subpage below its parent note; all: notes without notebook last at the top.
	 *              Titles and colours: look up the id in nodes / folders. note: [] (no tree).
	 *   encrypted  encrypted notes left out (in the scope; note: the neighbours seen)
	 *   truncated  true if a limit cut the answer (notebooks are cut whole branches from the top down, their notes
	 *              with them; then notes, keeping the most recently changed; then edges)
	 *   total      {nodes: notes in the scope before the cut (note: those the walk reached before it stopped),
	 *               edges: links among the kept nodes, folders: notebooks before the cut}
	 *   limits     {nodes: 2000, edges: 10000, folders: 2000}
	 *   updating?  true while the index is being read (the page may ask again)
	 * While the first index is built: {building: {done, total}} only; without a sync folder: {missing: true} only.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function graph(string $note = '', string $folder = '', string $all = '', string $depth = '1'): Response {
		$t0 = hrtime(true);
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$given = ($note !== '' ? 1 : 0) + ($folder !== '' ? 1 : 0) + ($all !== '' ? 1 : 0);
		if ($given !== 1 || ($note !== '' && !preg_match(SyncItem::ID, $note)) || ($folder !== '' && !preg_match(SyncItem::ID, $folder))
			|| ($all !== '' && $all !== '1') || !in_array($depth, ['1', '2'], true)) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$uid = $user->getUID();
		$idx = $this->load($uid);
		if ($idx === null) {
			return OnlineResponse::json(['missing' => true]);
		}
		if (!$idx['built']) {
			return OnlineResponse::json(['building' => ['done' => $idx['total'] - count($idx['pending']), 'total' => $idx['total']]]);
		}
		$items = $idx['items'];
		$graph = new Graph($items, $this->hiddenFolders($uid, $items), array_flip($this->settings->hidden($uid, 'notes')));
		$out = match (true) {
			$note !== '' => $graph->note($note, (int)$depth),
			$folder !== '' => $graph->folder($folder),
			default => $graph->all(),
		};
		if ($out === null) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if (!$idx['complete']) {
			$out['updating'] = true;
		}
		return OnlineResponse::json($out, 'index;dur=' . ($this->index->stats['total_ms'] ?? 0)
			. ', total;dur=' . round((hrtime(true) - $t0) / 1e6, 1));
	}

	/** One note as a document of its own, rendered and sanitized, for the page's sandboxed iframe. */
	#[PublicPage]
	#[NoCSRFRequired]
	public function note(string $id, string $formatted = '', string $version = '', string $trash = '', string $diff = ''): Response {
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
		// A note written a moment ago (a new note, a save) while another request is updating the index: that request
		// has the new file; wait for it instead of answering "not found" (at most about 2 s, only while busy).
		for ($k = 0; $idx !== null && !isset($idx['items'][$id]) && !$idx['complete'] && $k < 12; $k++) {
			usleep(150000);
			$idx = $this->index->reload($uid, self::STEP_SECONDS);
		}
		$row = $idx['items'][$id] ?? null;
		// C5: a note in Joplin's trash only when asked for (the trash view), read only
		if ($row === null || $row['t'] !== SyncItem::NOTE || (($row['f'] & 1) && $trash !== '1') || ($trash === '1' && $version !== '')) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$inTrash = (bool)($row['f'] & 1);
		$old = null; // B1: an earlier version of the note ("Whole version"), rendered like the note
		if ($version !== '') {
			$old = ($row['f'] & 4) ? ['code' => 'refused'] : $this->versions->read($uid, $id, $version);
			if ($old['code'] !== 'ok') {
				return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
			}
		}
		if ($old !== null) {
			$raw = null;
			$large = false;
			$item = $old['item'];
		}
		if ($old === null && ($row['f'] & 4)) {
			$body = '<p class="n4a-notice">' . Sanitizer::e($this->l->t('This note is end-to-end encrypted (Joplin E2EE). The online view cannot decrypt it; the key stays in your Joplin apps.')) . ' '
				// 0.6: the Joplin web app can decrypt it in the browser, if the admin offers it
				. Sanitizer::e($this->origins->webApp() ? $this->l->t('In the browser, the Joplin web app (its own entry in the Nextcloud menu) opens it with your master password.')
					: $this->l->t('The Joplin web app, which could open it in the browser, is switched off on this Nextcloud; your admin can switch it on.')) . '</p>';
		} else {
			if ($old === null) {
				$raw = $this->index->readNote($uid, $id, self::MAX_NOTE + 1);
				$large = $raw !== null && strlen($raw) > self::MAX_NOTE;
				if ($large) { // cut: props from the file's end, the beginning of the text from what was read
					$tail = $this->index->readNoteTail($uid, $id, 65536);
					$item = $tail === null ? null : SyncItem::parseLarge($raw, $tail);
				} else {
					$item = $raw === null ? null : SyncItem::parse($raw);
				}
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
			$showDiff = $old !== null && $diff === '1';
			// "Show formatted": only for this request, only up to Renderer::MAX_FORMATTED, one at a time per user.
			$askFormatted = !$showDiff && $formatted === '1' && !$large && $size <= Renderer::MAX_FORMATTED;
			$claimed = $askFormatted && $this->store->claimFormatted($uid);
			try {
				$body = $showDiff ? $this->diffBody($uid, $id, $item, $renderer) : $renderer->body($item['body'], $item['markup'], $claimed);
			} finally {
				if ($claimed) {
					$this->store->releaseFormatted();
				}
			}
			if ($showDiff) {
				// the changes only: no notices of the whole version below
			} elseif ($askFormatted && !$claimed) {
				$body = '<p class="n4a-notice n4a-busy">' . Sanitizer::e($this->l->t('Another note is being formatted right now; this one is shown as plain text. Try again in a moment.')) . '</p>' . $body;
			} elseif ($renderer->plain && ($renderer->why === 'complex' || $askFormatted)) {
				$body = '<p class="n4a-notice n4a-complex">' . Sanitizer::e($this->l->t('This note is too complex to be formatted here; it is shown as plain text.')) . '</p>' . $body;
			} elseif ($renderer->plain) {
				$button = !$large && $size <= Renderer::MAX_FORMATTED
					// a link, not a script: the note document runs none (CSP script-src 'none'); GET, nothing stored
					? ' <a class="n4a-fmt" href="?' . Sanitizer::e($old !== null ? 'version=' . rawurlencode($version) . '&formatted=1' : 'formatted=1') . '">' . Sanitizer::e($this->l->t('Show formatted')) . '</a>' : '';
				$body = '<p class="n4a-notice">' . Sanitizer::e($this->l->t('This note is too large to be formatted automatically; it is shown as plain text.')) . $button . '</p>' . $body;
			}
			if (!$showDiff && ($large || strlen($item['body']) > Renderer::MAX_PLAIN)) {
				$body = '<p class="n4a-notice">' . Sanitizer::e($this->l->t('This note is very large; only its beginning is shown.')) . '</p>' . $body;
			}
		}
		if ($old === null && !($row['f'] & 4)) {
			// C4: capture time and place under photos, and "remove from the note" (top page, by its address)
			$body = $this->imageInfo($uid, $id, $idx['items'], $body, $this->settings->editEnabled() && !$inTrash && ($row['m'] ?? 1) === 1);
		}
		if ($old === null && !$inTrash) {
			$body .= $this->backlinks($uid, $idx['items'], $id);
		}
		$fonts = $this->origins->app('font/');
		$css = Theme::modes(Theme::css($fonts) . self::NOTE_CSS);
		$html = '<!DOCTYPE html><html lang="' . Sanitizer::e(str_replace('_', '-', $this->l->getLanguageCode())) . '"' . $this->themeAttr($uid) . '><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">'
			. '<style>' . $css . '</style></head><body><article>' . $body . '</article></body></html>';
		$res = $this->origins->app('online/res/');
		$csp = "default-src 'none'; img-src " . $res . " data:; style-src 'sha256-" . base64_encode(hash('sha256', $css, true)) . "'; font-src " . $fonts . '; '
			. "script-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'; "
			// allow-modals only so that the page can print the note (no script can run in it to open a dialog)
			. 'sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation allow-modals';
		$r = new OnlineResponse($html, 'text/html; charset=utf-8', $csp);
		$r->addHeader('Server-Timing', 'index;dur=' . ($this->index->stats['total_ms'] ?? 0) . ', total;dur=' . round((hrtime(true) - $t0) / 1e6, 1));
		return $r;
	}

	/**
	 * The page history's changes of an earlier version against the current note, formatted (0.5): both texts split
	 * into their blocks (BlockDiff), each block rendered and sanitized like the note itself, added and removed ones
	 * marked (and said to screen readers), long unchanged runs shortened. Too much to compare: a notice.
	 */
	private function diffBody(string $uid, string $id, array $old, Renderer $renderer): string {
		$e = [Sanitizer::class, 'e'];
		$cur = $this->versions->read($uid, $id, 'current');
		if ($cur['code'] !== 'ok') {
			return '<p class="n4a-notice">' . $e($this->l->t('The current version cannot be read right now; try again in a moment.')) . '</p>';
		}
		$now = $cur['item'];
		$d = strlen($old['body']) + strlen($now['body']) <= Renderer::MAX_FORMATTED
			? BlockDiff::diff(BlockDiff::blocks($old['body']), BlockDiff::blocks($now['body'])) : null;
		if ($d === null) {
			return '<p class="n4a-notice">' . $e($this->l->t('Too many changes to show them formatted: “Whole version” shows the earlier version, “Markdown” the changed lines.')) . '</p>';
		}
		$out = $old['title'] !== $now['title'] ? '<p class="n4a-dtitle">' . $e($this->l->t('Title then: “%s”', [$old['title'] !== '' ? $old['title'] : $this->l->t('(untitled)')])) . '</p>' : '';
		$same = true;
		$added = $e($this->l->t('Added since:'));
		$removed = $e($this->l->t('Removed since:'));
		foreach (BlockDiff::shorten($d, 1) as [$op, $v]) {
			if ($op === 'gap') {
				$out .= '<p class="n4a-dgap">' . $e($v === 1 ? $this->l->t('⋯ 1 unchanged part') : $this->l->t('⋯ %s unchanged parts', [(string)$v])) . '</p>';
				continue;
			}
			$html = $renderer->body((string)$v, (int)$old['markup']);
			if ($op === 's') {
				$out .= '<div class="n4a-dsame">' . $html . '</div>';
				continue;
			}
			$same = false;
			$out .= '<div class="' . ($op === 'a' ? 'n4a-dadd' : 'n4a-ddel') . '"><span class="n4a-vh">' . ($op === 'a' ? $added : $removed) . ' </span>' . $html . '</div>';
		}
		return ($same ? '<p class="n4a-notice">' . $e($this->l->t('The text is the same as now.')) . '</p>' : '') . $out;
	}

	/**
	 * B1 (0.5): the earlier versions Nextcloud keeps of a note's file (app files_versions), newest first; READ
	 * ONLY. 200 {versions: [{rev, time, size, current, label}]}, 200 {available: false} when Nextcloud keeps none
	 * (the app is off), 403 {reason: encrypted} (Joplin E2EE: no key on the server), 404, 503 {error}.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function versions(string $id): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$uid = $user->getUID();
		$row = $this->noteRow($uid, $id);
		if ($row === null) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if ($row['f'] & 4) {
			return self::status(['reason' => 'encrypted'], Http::STATUS_FORBIDDEN);
		}
		$r = $this->versions->list($uid, $id);
		return match ($r['code']) {
			'ok' => OnlineResponse::json(['available' => true, 'versions' => $r['versions']]),
			'refused' => OnlineResponse::json(['available' => false, 'versions' => []]),
			'notfound' => OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found'),
			default => self::status(['error' => true], Http::STATUS_SERVICE_UNAVAILABLE),
		};
	}

	/**
	 * B1: one version's title and text (for the comparison in the page) and the current ones with their version token
	 * (a restore is a conditional write against it). 200 {title, body, time, markup, current: {title, body, ver}},
	 * 403 {reason} (encrypted, toolarge, format), 404, 423 {busy}, 503 {error}.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function version(string $id, string $rev, string $tz = ''): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$uid = $user->getUID();
		$row = $this->noteRow($uid, $id);
		if ($row === null) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		if ($row['f'] & 4) {
			return self::status(['reason' => 'encrypted'], Http::STATUS_FORBIDDEN);
		}
		$v = $this->versions->read($uid, $id, $rev);
		$c = $v['code'] === 'ok' ? $this->versions->read($uid, $id, 'current') : $v;
		if ($v['code'] !== 'ok' || $c['code'] !== 'ok') {
			$r = $v['code'] !== 'ok' ? $v : $c;
			return match ($r['code']) {
				'refused' => self::status(['reason' => $r['reason'] ?? ''], Http::STATUS_FORBIDDEN),
				'notfound' => OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found'),
				'busy' => self::status(['busy' => true], Http::STATUS_LOCKED),
				default => self::status(['error' => true], Http::STATUS_SERVICE_UNAVAILABLE),
			};
		}
		return OnlineResponse::json(['title' => $v['item']['title'], 'body' => $v['item']['body'], 'time' => $v['time'], 'markup' => $v['item']['markup'],
			'currentVersion' => $v['current'], 'copyTitle' => Versions::copyTitle($this->l, $v['item']['title'], $v['time'], $tz),
			'current' => ['title' => $c['item']['title'], 'body' => $c['item']['body'], 'markup' => $c['item']['markup'],
				'ver' => \OCA\Note4All\Online\JoplinFormat::version($c['etag'], $c['bytes'])]]);
	}

	/** The index row of a note of this user that is not in the trash, or null (also for a malformed id). */
	private function noteRow(string $uid, string $id): ?array {
		if (!preg_match(SyncItem::ID, $id)) {
			return null;
		}
		$idx = $this->load($uid);
		$row = $idx['items'][$id] ?? null;
		return is_array($row) && $row['t'] === SyncItem::NOTE && !($row['f'] & 1) ? $row : null;
	}

	private static function status(array $data, int $status): Response {
		$r = OnlineResponse::json($data);
		$r->setStatus($status);
		return $r;
	}

	/**
	 * B2 (0.5): "Linked from (n)" below the note: the notes that link to it, among those the owner's lists show
	 * (no conflict, not in the trash, not hidden), with their notebook; a link opens the note in the online view.
	 */
	private function backlinks(string $uid, array $items, string $id): string {
		$hidden = $this->hiddenFolders($uid, $items);
		$from = Links::backlinks($items, $id, self::shownNote($items, $hidden, array_flip($this->settings->hidden($uid, 'notes'))));
		if ($from === []) {
			return '';
		}
		$entries = [];
		foreach ($from as $nid) {
			$entries[] = ['href' => $this->origins->app('online/') . '#note=' . $nid,
				'title' => ($items[$nid]['f'] & 4) ? $this->l->t('(encrypted)') : ($items[$nid]['n'] !== '' ? $items[$nid]['n'] : $this->l->t('(untitled)')),
				'path' => Links::path($items, $nid, fn (string $fid) => !($items[$fid]['f'] & 1), $this->l->t('(encrypted)'))];
		}
		usort($entries, fn ($a, $b) => strnatcasecmp($a['title'], $b['title']));
		$title = ($items[$id]['f'] & 4) ? '' : (string)$items[$id]['n'];
		$hint = $title === '' ? $this->l->t('Only notes you can see.')
			: $this->l->t('Only notes you can see. Search: %s', ['link:"' . str_replace('"', '', $title) . '"']);
		return Links::section($entries, $this->l->t('Linked from (%s)', [(string)count($from)]), $hint, '_top');
	}

	/**
	 * Whether a note is one the owner's lists show (B2): a note, not in the trash, no conflict, not hidden by the user,
	 * not in a hidden notebook.
	 * @param array<string, true> $hiddenFolders
	 * @param array<string, int> $hiddenNotes
	 * @return \Closure(string): bool
	 */
	private static function shownNote(array $items, array $hiddenFolders, array $hiddenNotes): \Closure {
		return fn (string $nid): bool => ($items[$nid]['t'] ?? 0) === SyncItem::NOTE && !($items[$nid]['f'] & 3)
			&& !isset($hiddenNotes[$nid]) && !isset($hiddenFolders[$items[$nid]['p']]);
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
	 * hiddenTags: whole lists of ids, as before 0.6; or B38: hide / unhide = {hidden?, hiddenNotes?, hiddenTags?: ids}
	 * added to / removed from the stored lists on the server, under a lock of the user, so that a page loaded earlier
	 * on another device cannot undo what was hidden or shown there). Logged-in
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
		$pwa = array_key_exists('pwaHint', $params) ? $params['pwaHint'] : null;
		$wa = array_key_exists('webAppHint', $params) ? $params['webAppHint'] : null; // 0.6: only false (closed)
		$auto = array_key_exists('autosave', $params) ? $params['autosave'] : null;
		$keep = array_key_exists('keepMeta', $params) ? $params['keepMeta'] : null;
		$maps = array_key_exists('maps', $params) ? $params['maps'] : null;
		$editor = array_key_exists('editor', $params) ? $params['editor'] : null; // 0.5: 'wysiwyg' | 'markdown'
		$view = array_key_exists('view', $params) ? $params['view'] : null;       // 0.5: view settings (display only)
		$openEdit = array_key_exists('openEdit', $params) ? $params['openEdit'] : null; // 0.5: notes open in the editor
		$changes = self::hiddenChanges($params, $lists); // B38 (0.6): hide / unhide; false = not valid
		if ($changes === false) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$theme = array_key_exists('theme', $params) ? $params['theme'] : null;          // 0.6 B24: 'auto' | 'light' | 'dark'
		// 0.6 B11: the default notebook for new notes; '' or null = none
		$std = array_key_exists('defaultFolder', $params) ? ($params['defaultFolder'] ?? '') : null;
		if ($std !== null && (!is_string($std) || ($std !== '' && !$this->usableFolder($uid, $std)))) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		$ribbon = array_key_exists('ribbon', $params) ? $params['ribbon'] : null;       // 0.6 B31: the editor's ribbon
		$nav = array_key_exists('nav', $params) ? $params['nav'] : null; // 0.6 P1: sort, section sizes, closed sections
		if (($layout === [] && $lists === [] && $changes === [] && $pwa === null && $wa === null && $auto === null && $keep === null && $maps === null && $editor === null && $view === null && $openEdit === null && $theme === null && $std === null && $nav === null && $ribbon === null)
			|| ($nav !== null && OnlineSettings::normalizeNav($nav) === null)
			|| ($pwa !== null && !is_bool($pwa)) || ($wa !== null && $wa !== false) || ($auto !== null && !is_bool($auto)) || ($keep !== null && !is_bool($keep)) || ($openEdit !== null && !is_bool($openEdit))
			|| ($maps !== null && !in_array($maps, OnlineSettings::MAPS, true))
			|| ($editor !== null && !in_array($editor, OnlineSettings::EDITOR_MODES, true))
			|| ($theme !== null && !in_array($theme, OnlineSettings::THEMES, true))
			|| ($ribbon !== null && !in_array($ribbon, OnlineSettings::RIBBON_MODES, true))
			|| ($view !== null && OnlineSettings::normalizeView($view) === null)
			|| ($layout !== [] && OnlineSettings::normalizeLayout($layout) === null)) {
			return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
		}
		foreach ($lists as $v) {
			if (OnlineSettings::normalizeHidden($v) === null) {
				return OnlineResponse::text(Http::STATUS_BAD_REQUEST, 'Bad request');
			}
		}
		if ($lists !== [] || $changes !== []) {
			$done = $this->settings->changeHidden($uid, $lists, $changes);
			if ($done !== true) { // nothing else stored either
				return OnlineResponse::text($done === 'busy' ? Http::STATUS_SERVICE_UNAVAILABLE : Http::STATUS_BAD_REQUEST, $done === 'busy' ? 'Busy, please try again' : 'Bad request');
			}
		}
		if ($layout !== []) {
			$this->settings->setLayout($uid, $layout);
		}
		if ($pwa !== null) {
			$this->settings->setPwaHint($uid, $pwa);
		}
		if ($wa === false) {
			$this->settings->closeWebAppHint($uid);
		}
		if ($auto !== null) {
			$this->settings->setAutosave($uid, $auto);
		}
		if ($keep !== null) {
			$this->settings->setKeepMeta($uid, $keep);
		}
		if ($maps !== null) {
			$this->settings->setMaps($uid, $maps);
		}
		if ($editor !== null) {
			$this->settings->setEditorMode($uid, $editor);
		}
		if ($view !== null) {
			$this->settings->setView($uid, $view);
		}
		if ($openEdit !== null) {
			$this->settings->setOpenEdit($uid, $openEdit);
		}
		if ($theme !== null) {
			$this->settings->setTheme($uid, $theme);
		}
		if ($ribbon !== null) {
			$this->settings->setRibbon($uid, $ribbon);
		}
		if ($nav !== null) {
			$this->settings->setNav($uid, $nav);
		}
		if ($std !== null) {
			$this->settings->setDefaultFolder($uid, $std);
		}
		return OnlineResponse::json($this->settings->all($uid));
	}

	/**
	 * B37 (0.6): the stored settings of the page (as savePrefs answers them), so that an open page takes over what
	 * another device changed when it is shown again. Logged-in users only, X-Note4ALL header; reads nothing else.
	 */
	#[PublicPage] // login checked here (apiUser), so that the notes address answers 404
	#[NoCSRFRequired]
	public function prefs(): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		return OnlineResponse::json($this->settings->all($user->getUID()));
	}


	/**
	 * The hide / unhide changes of a savePrefs request (B38): [list key => ['add' => ids, 'remove' => ids]]; [] if
	 * none; false if not valid: not an object of list keys with id lists, a list also sent whole, or one id both
	 * hidden and shown.
	 * @param array<string, mixed> $lists the whole lists of the request
	 * @return array<string, array{add: list<string>, remove: list<string>}>|false
	 */
	private static function hiddenChanges(array $params, array $lists): array|false {
		$out = [];
		foreach (['hide' => 'add', 'unhide' => 'remove'] as $param => $op) {
			if (!array_key_exists($param, $params)) {
				continue;
			}
			$in = $params[$param];
			if (!is_array($in) || $in === [] || array_is_list($in) || array_diff_key($in, OnlineSettings::HIDDEN_PARAMS) !== []) {
				return false;
			}
			foreach ($in as $key => $v) {
				$ids = OnlineSettings::normalizeHidden($v);
				if ($ids === null || array_key_exists($key, $lists)) {
					return false;
				}
				$out[$key] ??= ['add' => [], 'remove' => []];
				$out[$key][$op] = $ids;
			}
		}
		foreach ($out as $c) {
			if (array_intersect($c['add'], $c['remove']) !== []) {
				return false;
			}
		}
		return $out;
	}


	/**
	 * C4 (0.5; mockup img): below each attachment picture of the note (the sanitized HTML's img elements of
	 * online/res/<id>), a line with its capture time and a place link to the user's map service (from the picture's
	 * Exif, read from its first 256 KiB; the text names that service, which gets the coordinates), a link to choose the
	 * service and, if the note can be edited, "Remove from the note". Both links open the online view's page at the
	 * top (#maps, #unlink=<note>/<attachment>), where the page asks; the note document itself runs no script.
	 * At most 30 pictures per note are read.
	 */
	private function imageInfo(string $uid, string $noteId, array $items, string $html, bool $editable): string {
		if (!preg_match_all('#<img\b[^>]*\bsrc="[^"]*/online/res/([0-9a-f]{32})"[^>]*>#', $html, $m, PREG_OFFSET_CAPTURE)) {
			return $html;
		}
		$page = $this->origins->app('online/');
		$service = $this->settings->maps($uid);
		$names = ['osm' => 'OpenStreetMap', 'google' => 'Google Maps', 'apple' => 'Apple Maps', 'ncmaps' => 'Nextcloud Maps'];
		$infos = [];
		$out = '';
		$at = 0;
		foreach ($m[0] as $k => [$tag, $pos]) {
			$rid = $m[1][$k][0];
			if (!isset($infos[$rid])) {
				$infos[$rid] = count($infos) < 30 && ($items[$rid]['t'] ?? 0) === SyncItem::RESOURCE ? $this->photoData($uid, $rid) : [];
			}
			$info = $infos[$rid];
			$parts = [];
			if (isset($info['time'])) {
				$parts[] = '<span>' . Sanitizer::e($this->l->t('Taken %s', [$this->photoTime($info['time'])])) . '</span>';
			}
			if (isset($info['lat'], $info['lon'])) {
				$s = $service === 'ncmaps' && !$this->appManager->isEnabledForUser('maps') ? 'osm' : $service;
				// Nextcloud Maps: its page on this server (only asked for when the app is there: else no such route)
				$url = ImageMeta::mapUrl($s, $info['lat'], $info['lon'], $s === 'ncmaps' ? rtrim($this->urlGenerator->linkToRouteAbsolute('maps.page.index'), '/') . '/' : '');
				if ($url !== null) {
					$place = sprintf('%.5f° %s, %.5f° %s', abs($info['lat']), $info['lat'] < 0 ? 'S' : 'N', abs($info['lon']), $info['lon'] < 0 ? 'W' : 'E');
					// the provider is named in the visible text, with where the coordinates go (not only in a title)
					$parts[] = '<a href="' . Sanitizer::e($url) . '" target="_blank" rel="noopener noreferrer">'
						. Sanitizer::e($this->l->t('Place: %1$s – open on %2$s ↗', [$place, $names[$s]])) . '</a> <small>'
						. Sanitizer::e($this->l->t('(the coordinates go to %s)', [$names[$s]])) . '</small>';
					$parts[] = '<a href="' . Sanitizer::e($page . '#maps') . '" target="_top">' . Sanitizer::e($this->l->t('Choose map service')) . '</a>';
				}
			}
			if ($editable) { // in a small menu "⋯" (no script: a details element), not as a link under every picture
				$label = Sanitizer::e($this->l->t('More for this picture'));
				$parts[] = '<details class="n4a-imenu"><summary title="' . $label . '" aria-label="' . $label . '">⋯</summary><a href="'
					. Sanitizer::e($page . '#unlink=' . $noteId . '/' . $rid) . '" target="_top">' . Sanitizer::e($this->l->t('Remove from the note')) . '</a></details>';
			}
			if ($parts === []) {
				continue;
			}
			// after the picture, or after the link around it (no link inside a link)
			$end = $pos + strlen($tag);
			$before = substr($html, 0, $pos);
			if (substr_count($before, '<a ') + substr_count($before, '<a>') > substr_count($before, '</a>')) {
				$close = strpos($html, '</a>', $end);
				$end = $close === false ? $end : $close + 4;
			}
			if ($end < $at) {
				continue;
			}
			$out .= substr($html, $at, $end - $at) . '<span class="n4a-imeta">' . implode(' ', $parts) . '</span>';
			$at = $end;
		}
		return $out . substr($html, $at);
	}

	/** Capture time and place of an attachment picture (its first 256 KiB), [] if none or unreadable. */
	private function photoData(string $uid, string $rid): array {
		$open = $this->index->openResource($uid, $rid);
		if ($open === null) {
			return [];
		}
		$head = stream_get_contents($open[0], 262144);
		fclose($open[0]);
		return is_string($head) ? ImageMeta::info($head) : [];
	}

	/** 'YYYY-MM-DD HH:MM' (camera time, no time zone) in the user's language. */
	private function photoTime(string $t): string {
		[$d, $hm] = explode(' ', $t);
		[$y, $mo, $da] = explode('-', $d);
		return str_starts_with($this->l->getLanguageCode(), 'de') ? "$da.$mo.$y, $hm" : "$y-$mo-$da $hm";
	}

	/**
	 * C5 (0.5): what is in Joplin's trash, read only: notebooks whose parent is not in the trash (with how many notes
	 * and notebooks below them are in it), and notes whose notebook is not (a note inside a trashed notebook comes back
	 * with it). 'deleted' = when it went into the trash (deleted_time), newest first; 'updated' = the time of the change.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function trash(): Response {
		$user = $this->apiUser();
		if ($user instanceof Response) {
			return $user;
		}
		$idx = $this->load($user->getUID());
		$items = ($idx['built'] ?? false) ? $idx['items'] : [];
		$deleted = fn (string $fid) => isset($items[$fid]) && $items[$fid]['t'] === SyncItem::FOLDER && ($items[$fid]['f'] & 1);
		$exists = fn (string $fid) => isset($items[$fid]) && $items[$fid]['t'] === SyncItem::FOLDER;
		$title = fn (string $id) => ($items[$id]['f'] & 4) ? $this->l->t('(encrypted)') : ($items[$id]['n'] !== '' ? $items[$id]['n'] : $this->l->t('(untitled)'));
		// when it went into the trash (Joplin's deleted_time, ms); rows of indexes before 0.5 E: the time of the change
		$deletedAt = fn (array $r) => isset($r['dt']) && preg_match('/^[1-9][0-9]{0,15}\z/', (string)$r['dt']) ? (int)$r['dt'] : (int)$r['u'];
		$byParent = [];
		foreach ($items as $id => $r) {
			if (($r['t'] === SyncItem::FOLDER || $r['t'] === SyncItem::NOTE) && ($r['f'] & 1)) {
				$byParent[$r['p']][] = (string)$id;
			}
		}
		$notes = $folders = [];
		// 0.5 E: what went into the trash together without its notebook (an interrupted notebook trash or restore): one entry
		$groupOf = [];
		foreach (TrashGroups::byTime($items) as $t => $ids) {
			foreach ($ids as $gid) {
				$groupOf[$gid] = (string)$t;
			}
		}
		$groups = [];
		foreach ($items as $id => $r) {
			$id = (string)$id;
			if (!($r['f'] & 1) || $deleted($r['p'])) {
				continue;
			}
			if ($r['t'] === SyncItem::NOTE && !($r['f'] & 2)) {
				$notes[] = ['id' => $id, 'title' => $title($id), 'updated' => $r['u'], 'deleted' => $deletedAt($r), 'folder' => $r['p'], 'enc' => (bool)($r['f'] & 4),
					'folderTitle' => $exists($r['p']) ? $title($r['p']) : '', 'folderGone' => !$exists($r['p'])];
			} elseif ($r['t'] === SyncItem::FOLDER) {
				$n = $f = 0;
				$seen = [$id => true];
				for ($queue = [$id]; $queue !== [] && count($seen) < 100000;) {
					foreach ($byParent[array_shift($queue)] ?? [] as $c) {
						if (isset($seen[$c])) {
							continue;
						}
						$seen[$c] = true;
						if ($items[$c]['t'] === SyncItem::FOLDER) {
							$f++;
							$queue[] = $c;
						} else {
							$n++;
						}
					}
				}
				$folders[] = ['id' => $id, 'title' => $title($id), 'updated' => $r['u'], 'deleted' => $deletedAt($r), 'parent' => $r['p'], 'notes' => $n, 'folders' => $f,
					'parentTitle' => $exists($r['p']) ? $title($r['p']) : ''];
			}
		}
		if ($groupOf !== []) {
			foreach (array_merge($notes, $folders) as $e) {
				$t = $groupOf[$e['id']] ?? null;
				if ($t === null) {
					continue;
				}
				$isF = isset($e['parent']);
				$g = $groups[$t] ?? ['time' => $t, 'updated' => 0, 'deleted' => (int)$t, 'notes' => 0, 'folders' => 0, 'items' => [], 'parents' => []];
				$g['updated'] = max($g['updated'], $e['updated']);
				$g['notes'] += $isF ? $e['notes'] : 1;
				$g['folders'] += $isF ? 1 + $e['folders'] : 0;
				$g['items'][] = ['id' => $e['id'], 'kind' => $isF ? 'folder' : 'note', 'title' => $e['title']];
				$g['parents'][] = (string)($isF ? $e['parent'] : $e['folder']);
				$groups[$t] = $g;
			}
			$notes = array_values(array_filter($notes, fn ($e) => !isset($groupOf[$e['id']])));
			$folders = array_values(array_filter($folders, fn ($e) => !isset($groupOf[$e['id']])));
			foreach ($groups as $t => $g) {
				// the notebook they came from: the lowest one above all of them that is not in the trash ('' = none)
				$chains = array_map(function (string $p) use ($items, $exists) {
					$up = [];
					for ($k = 0; $p !== '' && $exists($p) && $k < 100; $k++, $p = (string)$items[$p]['p']) {
						$up[] = $p;
					}
					return array_reverse($up);
				}, $g['parents']);
				$common = $chains[0];
				foreach ($chains as $c) {
					$i = 0;
					while ($i < count($common) && $i < count($c) && $common[$i] === $c[$i]) {
						$i++;
					}
					$common = array_slice($common, 0, $i);
				}
				$at = (string)(end($common) ?: '');
				unset($g['parents']);
				$groups[$t] = $g + ['folder' => $at, 'folderTitle' => $at !== '' && !($items[$at]['f'] & 1) ? $title($at) : ''];
			}
			// critic 0.5 E3 M1: "a notebook trash that stopped midway" only for a recorded run of the online view (in this
			// sync folder); items Joplin deleted together (one time) are just "went into the trash at the same time"
			$runs = [];
			foreach ($this->settings->trashRuns($user->getUID()) as $run) {
				if ($run['root'] === (string)($idx['folder'] ?? '')) {
					$runs[$run['t']] = true;
				}
			}
			foreach ($groups as $t => $g) {
				$groups[$t]['run'] = isset($runs[(string)$t]);
			}
		}
		$by = fn ($a, $b) => $b['deleted'] <=> $a['deleted'];
		usort($notes, $by);
		usort($folders, $by);
		$groups = array_values($groups);
		usort($groups, $by);
		return OnlineResponse::json(['notes' => array_slice($notes, 0, 500), 'folders' => array_slice($folders, 0, 500),
			'groups' => array_slice($groups, 0, 100), 'total' => count($notes) + count($folders) + count($groups)]);
	}

	/** Whether the app Nextcloud Maps is there for this user (a choice for the place link under photos, C4). */
	private function ncMaps(IUser $user): bool {
		return $this->appManager->isEnabledForUser('maps', $user);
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

	/**
	 * B11: $id may be the default notebook: a notebook of the user's own sync folder (their index, never another
	 * user's), not in the trash, not encrypted. False also while the index is not read yet.
	 */
	private function usableFolder(string $uid, string $id): bool {
		if (!preg_match('/^[0-9a-f]{32}\z/', $id)) {
			return false;
		}
		$idx = $this->load($uid);
		return $idx !== null && $idx['built'] && self::usable($idx['items'], $id);
	}

	private static function usable(array $items, string $id): bool {
		return isset($items[$id]) && $items[$id]['t'] === SyncItem::FOLDER && !($items[$id]['f'] & 5);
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
			return $this->toLogin();
		}
		return OnlineResponse::text(Http::STATUS_UNAUTHORIZED, 'Not logged in');
	}

	/**
	 * B39 (0.6): not logged in, the page sends to Nextcloud's login and back to the place in its address (#folder=,
	 * #view=, #note=, #new): the server never sees that part, and a plain redirect loses it after the login form. A
	 * tiny page whose only script (allowed by its hash, nothing else) adds that part (only these forms) to
	 * redirect_url; without script a link to the login. No user data in it.
	 */
	private function toLogin(): Response {
		$back = $this->urlGenerator->linkToRoute('note4all.online.page');
		$login = $this->urlGenerator->linkToRoute('core.login.showLoginForm') . '?redirect_url=';
		$js = '(function(){var d=document.documentElement.dataset,h=location.hash;'
			. 'if(!/^#((note|folder)=[0-9a-f]{32}|view=[a-z]{1,12}|new)$/.test(h))h="";'
			. 'location.replace(d.login+encodeURIComponent(d.back+h));})();';
		$e = fn (string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$html = '<!DOCTYPE html><html lang="' . $e(str_replace('_', '-', $this->l->getLanguageCode())) . '" data-login="' . $e($login) . '" data-back="' . $e($back) . '"><head><meta charset="utf-8">'
			. '<meta name="referrer" content="no-referrer"><title>Note4ALL</title></head><body>'
			. '<p><a href="' . $e($login . rawurlencode($back)) . '">' . $e($this->l->t('Log in')) . '</a></p>'
			. '<script>' . $js . '</script></body></html>';
		$csp = "default-src 'none'; script-src 'sha256-" . base64_encode(hash('sha256', $js, true)) . "'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'";
		return new OnlineResponse($html, 'text/html; charset=utf-8', $csp);
	}

	/**
	 * 0.6: show the hint how to switch the Joplin web app on: after an update from before 0.6 (Migration\WebAppNotice),
	 * while it is still off, to whoever may open the Note4ALL admin settings, until that account closes it.
	 */
	private function webAppHint(IUser $user): bool {
		return $this->appConfig->getValueString(Origins::APP, Origins::WEBAPP_NOTICE, '') === 'pending'
			&& !$this->origins->webApp() && !$this->settings->webAppHintClosed($user->getUID())
			&& $this->settingsManager->getAllowedAdminSettings('note4all', $user) !== [];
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
