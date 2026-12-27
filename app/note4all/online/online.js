// Note4ALL online view: notebooks | content | note, like a file explorer. Reads; edits one note at a time on request
// (0.4: title and Markdown text, written by the server into that note's file only); keeps nothing in the browser (no
// storage, no cache, no service worker: every request is fetched with cache 'no-store', the server answers no-store). Column widths,
// collapsed columns and hidden notebooks are Nextcloud user settings (POST api/prefs with Nextcloud's CSRF token).
// All values from the server go into the page through DOM APIs (textContent, attributes), never as HTML; the note
// itself is a separate, sandboxed document.
'use strict';
(() => {
	const NAVF = globalThis.N4NAV; // the navigation of 0.6 P1 (nav.js, served in front of this file)
	delete globalThis.N4NAV;
	let NAV = null;
	const root = document.getElementById('n4o');
	const base = root.dataset.base; // absolute URL of …/apps/note4all/online/
	const L = JSON.parse(root.dataset.l10n); // texts, translated by the server
	const token = root.dataset.token;
	const prefs = JSON.parse(root.dataset.prefs);
	const fmt = (s, ...a) => s.replace(/%(?:(\d)\$)?s/g, (m, i) => String(a[i ? i - 1 : 0] ?? ''));
	const ID = /^[0-9a-f]{32}$/;
	const $ = id => document.getElementById(id);
	const el = (tag, props = {}, ...kids) => {
		const e = document.createElement(tag);
		for (const [k, v] of Object.entries(props)) {
			if (v === undefined || v === null || v === false) continue;
			if (k === 'text') e.textContent = v;
			else if (k === 'cls') e.className = v;
			else if (k === 'on') e.addEventListener('click', v);
			else if (k === 'vars') for (const [n, x] of Object.entries(v)) e.style.setProperty(n, x); // CSSOM, allowed by the CSP
			else e.setAttribute(k, v);
		}
		for (const c of kids) if (c !== null && c !== undefined && c !== false) e.append(c);
		return e;
	};
	// ---- Diagnostics log (B27 0.6): the last 500 events of this page, only in its memory (gone when the page is
	// closed or reloaded), copied by the user ("Appearance › Copy diagnostics"). What goes in: requests (method, the
	// path with every id replaced, the names of query parameters without their values, status, duration, the server's
	// building/updating/missing), script errors (message cleaned, file:line), the kind of a view or note change,
	// the app version and the browser. Never: titles, texts, search words, file names, ids, the user name. ----
	const DIAG_MAX = 500;
	const diagLog = [];
	const diagT0 = performance.now();
	const DIAG_WORDS = new Set(['api', 'tree', 'notes', 'note', 'res', 'versions', 'source', 'restore', 'create', 'folder', 'move', 'rename', 'tags',
		'attach', 'unlink', 'trash', 'untrash', 'test', 'ping', 'export', 'shares', 'preview', 'renew', 'copy', 'revoke', 'prefs', 'icon',
		'app.js', 'editor.js', 'editor.css']);
	/** A request's or script's address as "api/note/:id?name": below the online view only, ids and unknown parts replaced, no values. */
	const diagPath = url => {
		let u;
		try { u = new URL(String(url || ''), location.href); } catch { return ':x'; }
		const b = new URL(base, location.href);
		if (u.origin !== b.origin || !u.pathname.startsWith(b.pathname)) return u.protocol === 'blob:' || u.protocol === 'data:' ? ':' + u.protocol.slice(0, -1) : ':other';
		const segs = u.pathname.slice(b.pathname.length).split('/').filter(Boolean)
			.map(x => (/^[0-9a-f]{32}$/i.test(x) ? ':id' : /^\d+$/.test(x) ? ':n' : DIAG_WORDS.has(x) ? x : ':x'));
		const keys = [...new Set(u.searchParams.keys())].filter(k => /^[a-z_]{1,20}$/i.test(k)).sort();
		return (segs.join('/') || '.') + (keys.length ? '?' + keys.join('&') : '');
	};
	/** A script error's message without what could be a user's text: addresses, ids, quoted parts, long numbers; short. */
	const diagClean = m => String(m ?? '').replace(/\s+/g, ' ')
		.replace(/\b[a-z][a-z0-9+.-]*:\/\/\S+/gi, x => diagPath(x))
		.replace(/[0-9a-f]{32}/gi, ':id')
		.replace(/“[^”]*”?|„[^“”]*[“”]?|"[^"]*"?|«[^»]*»?|‘[^’]*’?|‚[^‘’]*[‘’]?|`[^`]*`?|'[^']*'?/g, '"…"')
		.replace(/\d{5,}/g, '#').slice(0, 160);
	// Titles of the notes this page has shown (as its lists hold them): only for removing them from the copied text.
	const diagNames = new Set();
	const diagName = t => { if (typeof t !== 'string' || t.length < 3) return; diagNames.delete(t); diagNames.add(t); if (diagNames.size > 5000) diagNames.delete(diagNames.values().next().value); };
	const diag = (k, s) => {
		const e = { t: performance.now() - diagT0, k, s };
		diagLog.push(e);
		if (diagLog.length > DIAG_MAX) diagLog.splice(0, diagLog.length - DIAG_MAX);
		return e;
	};
	const diagProg = x => (x && typeof x === 'object' && Number.isFinite(x.done) && Number.isFinite(x.total) ? ' ' + x.done + '/' + x.total : '');
	window.addEventListener('error', e => { diag('error', (e.error?.name ? e.error.name + ': ' : '') + diagClean(e.message) + ' @ ' + diagPath(e.filename) + ':' + (e.lineno || 0) + ':' + (e.colno || 0)); });
	window.addEventListener('unhandledrejection', e => {
		const r = e.reason;
		if (r?.name === 'Superseded') return;
		diag('error', 'unhandled ' + (r?.name || typeof r) + ': ' + diagClean(r?.message ?? '') + (r?.stack ? ' @ ' + diagClean(/(?:@|at )\S*?([\w.-]+\.js):(\d+)/.exec(r.stack)?.slice(1).join(':') || '') : ''));
	});
	// Every request of the page has a time limit (B25 "frozen columns"): an answer that does not come (a server busy
	// reading a sync, a lost connection) is said in its column with "Wiederholen" instead of leaving the column as it
	// was. o.ms: another limit (longer only for a download); o.col: the column of the request: a newer request of the
	// same column aborts the older one (its answer would not be shown anyway) and frees the browser's connection.
	const LIMIT = 20000;
	const netFetch = window.fetch.bind(window);
	const cols = new Map();
	const superseded = e => e?.name === 'Superseded';
	const fetch = (url, o = {}) => {
		const { ms = LIMIT, col, ...opt } = o;
		const c = new AbortController();
		if (col) {
			const e = new Error('superseded'); e.name = 'Superseded';
			cols.get(col)?.abort(e);
			cols.set(col, c);
		}
		const why = e => (c.signal.aborted && c.signal.reason instanceof Error ? c.signal.reason : e);
		const t = setTimeout(() => c.abort(new Error(L.timeout)), ms); // runs on while the body is read
		const done = () => { clearTimeout(t); if (cols.get(col) === c) cols.delete(col); };
		const t1 = performance.now(), what = String(opt.method || 'GET').toUpperCase() + ' ' + diagPath(url);
		const failed = e => { const x = why(e); diag('api', what + ' ' + (superseded(x) ? 'superseded' : x?.message === L.timeout ? 'timeout' : x?.name === 'AbortError' ? 'aborted' : 'network error') + ' ' + Math.round(performance.now() - t1) + 'ms'); return x; };
		return netFetch(url, { ...opt, signal: c.signal }).then(r => {
			const d = diag('api', what + ' ' + r.status + ' ' + Math.round(performance.now() - t1) + 'ms');
			for (const k of ['json', 'text', 'blob', 'arrayBuffer']) { const f = r[k].bind(r); r[k] = () => f().catch(e => { throw failed(e); }).finally(done); }
			const j = r.json;
			r.json = () => j().then(v => { // the server's state of the index, as flags (never the data)
				if (v && typeof v === 'object') d.s += (v.building ? ' building' + diagProg(v.building) : '') + (v.updating ? ' updating' + diagProg(v.updating) : '') + (v.missing ? ' missing' : '');
				return v;
			});
			return r;
		}, e => { done(); throw failed(e); });
	};
	const api = async (path, params = {}, o = {}) => {
		const u = new URL(base + 'api/' + path);
		for (const [k, v] of Object.entries(params)) if (v !== '' && v !== undefined) u.searchParams.set(k, v);
		const r = await fetch(u, { headers: { 'X-Note4ALL': '1' }, cache: 'no-store', credentials: 'same-origin', col: o.col });
		if (!r.ok) throw new Error(path + ': HTTP ' + r.status);
		return r.json();
	};
	// B37: settings this page saves (count, in flight): what the server reads back meanwhile may be older than them
	const prefSaves = { n: 0, busy: 0 };
	const save = async body => {
		prefSaves.n++;
		prefSaves.busy++;
		try {
			const r = await fetch(base + 'api/prefs', {
				method: 'POST', cache: 'no-store', credentials: 'same-origin', body: JSON.stringify(body),
				headers: { 'X-Note4ALL': '1', requesttoken: token, 'Content-Type': 'application/json' },
			});
			if (!r.ok) throw new Error('prefs: HTTP ' + r.status);
			return r.json();
		} finally { prefSaves.busy--; }
	};
	const lang = document.documentElement.lang || undefined;
	// dates, times and numbers in the user's Nextcloud locale ("Gebietsschema", e.g. English with de_DE: 24 hours; B3
	// 0.5.1), words in the language; a locale the browser does not know falls back to the language
	const loc = (() => { const l = root.dataset.locale || ''; try { return l && Intl.DateTimeFormat.supportedLocalesOf([l]).length ? l : lang; } catch { return lang; } })();
	const date = ms => ms ? new Date(ms).toLocaleString(loc, { dateStyle: 'medium', timeStyle: 'short' }) : '';
	const day = ms => ms ? new Date(ms).toLocaleDateString(loc, { dateStyle: 'medium' }) : '';
	// Link that opens a note in the installed Joplin app (Joplin's x-callback URL; the note must be synced there).
	const joplinUrl = id => ID.test(id) ? 'joplin://x-callback-url/openNote?id=' + id : null;
	const COLORS = { red: '#e5484d', orange: '#f76b15', yellow: '#e2b308', green: '#30a46c', teal: '#12a594', blue: '#3e63dd', purple: '#8e4ec6', pink: '#d6409f', grey: '#8b8d98' };
	// Joplin has no tag colours: a fixed colour from the name, the same on every device.
	const PALETTE = ['#e5484d', '#f76b15', '#e2b308', '#30a46c', '#12a594', '#0090ff', '#3e63dd', '#8e4ec6', '#d6409f', '#ad7f58'];
	const tagColor = name => { let h = 0; for (const ch of name.toLowerCase()) h = (h * 31 + ch.codePointAt(0)) >>> 0; return PALETTE[h % PALETTE.length]; };

	// ---- State ----
	let T = { folders: [], hidden: [], tags: [] }; // last tree
	const F = new Map(); // id -> folder (visible and hidden)
	const kids = new Map(); // parent -> visible child folders (sorted)
	const hiddenKids = new Map(); // parent -> hidden root folders
	const tagsById = new Map();
	const open = new Set(); // expanded notebooks
	let view = { kind: 'view', view: 'all' }; // {kind:'folder', id} | {kind:'view', view}
	let filter = { inc: [], exc: [], mode: 'all' };
	let query = '';
	let selected = null; // note id
	let listNext = null; // offset of the list's next page, null when it is complete
	let listToken = 0;
	let showHidden = false;
	// Hidden by the user (Nextcloud user settings): notebooks (with sub-notebooks), notes, tags.
	let hiddenIds = prefs.hidden || [];
	let hiddenNoteIds = prefs.hiddenNotes || [];
	let hiddenTagIds = prefs.hiddenTags || [];
	let showHiddenNotes = false;
	let showHiddenTags = false;
	let layout = { ...prefs.layout };
	const level = n => { root.dataset.level = String(n); placeToHash(n); };
	// B39 (0.6): the address names where the page is, so that a reload (and the way through the login page) stays
	// there: #folder=<id> or #view=<view> for a list, #note=<id> for a note (written by openNote), nothing for a search
	// or filter, and on the phone for the column of notebooks. Written only after the address of
	// the page's start was read (fromHash), never over a link of a note (#maps, #unlink=) or the shortcut #new.
	let hashRead = false;
	const VIEWS = ['all', 'recent', 'favorites', 'trash', 'orphans', 'conflicts', 'unlinked'];
	function placeToHash(n) {
		if (n >= 3 || !hashRead) return;
		if (selected && !NARROW() && document.querySelector('#reader iframe, #reader .edit')) return; // computer: the note stays in column 3, so its address too
		const h = location.hash;
		if (h === '#new' || h === '#maps' || h.startsWith('#unlink=')) return;
		const plain = sharedOpen || query || filter.inc.length || filter.exc.length;
		const want = (n === 1 && NARROW()) || plain ? '' : view.kind === 'folder' && ID.test(view.id || '') ? '#folder=' + view.id
			: view.kind === 'view' && VIEWS.includes(view.view) ? '#view=' + view.view : '';
		if (want !== h) history.replaceState(null, '', want || location.pathname + location.search);
	}
	// Share by link (0.3): the owner's links and the admin's settings (GET api/shares), the overview "Shared" open?
	let SH = { allowed: false, blocked: '', settings: {}, shares: [] };
	let sharedOpen = false;
	// Editing (0.4): allowed by the admin? The note being edited: {n, title, body, ver, saving} (only in memory).
	const EDIT = root.dataset.edit === '1';
	let ed = null;
	const fresh = new Set(); // ids of conflict copies saved from this page: marked "new" in the list (mockup d)

	// ---- Layout: widths, collapsed columns (Nextcloud user setting) ----
	const p1 = $('p1'), p2 = $('p2');
	function applyLayout() {
		p1.style.width = layout.w1 + 'px';
		p2.style.width = layout.w2 + 'px';
		root.classList.toggle('c1', !!layout.c1);
		root.classList.toggle('c2', !!layout.c2);
		for (const [s, w, min, max] of [[$('s1'), layout.w1, 150, 800], [$('s2'), layout.w2, 200, 900]]) {
			s.setAttribute('aria-valuenow', String(w)); s.setAttribute('aria-valuemin', String(min)); s.setAttribute('aria-valuemax', String(max));
		}
	}
	let saveTimer = null;
	const saveLayout = () => { clearTimeout(saveTimer); saveTimer = setTimeout(() => save(layout).catch(fail), 400); };
	for (const [sid, key, min, max] of [['s1', 'w1', 150, 800], ['s2', 'w2', 200, 900]]) {
		const s = $(sid);
		const set = w => { layout[key] = Math.round(Math.max(min, Math.min(max, w))); applyLayout(); };
		s.addEventListener('pointerdown', e => {
			e.preventDefault();
			s.setPointerCapture(e.pointerId);
			s.classList.add('drag');
			const x0 = e.clientX, w0 = layout[key];
			const move = ev => set(w0 + ev.clientX - x0);
			const up = () => { s.classList.remove('drag'); s.removeEventListener('pointermove', move); s.removeEventListener('pointerup', up); saveLayout(); };
			s.addEventListener('pointermove', move);
			s.addEventListener('pointerup', up);
		});
		s.addEventListener('keydown', e => {
			const step = e.shiftKey ? 60 : 20;
			const to = { ArrowLeft: layout[key] - step, ArrowRight: layout[key] + step, Home: min, End: max }[e.key];
			if (to === undefined) return;
			e.preventDefault();
			set(to);
			saveLayout();
		});
	}
	document.querySelectorAll('.collapse').forEach(b => b.addEventListener('click', () => {
		layout['c' + b.dataset.col] = true; applyLayout(); saveLayout();
	}));
	document.querySelector('.showall').addEventListener('click', () => { layout.c1 = false; layout.c2 = false; applyLayout(); saveLayout(); });
	document.querySelectorAll('.back').forEach(b => b.addEventListener('click', () => {
		if (b.closest('#p3') && ed) { // leaving the note while editing (phone): save or ask, then back to the view
			leaveThen(was => { openNote(was.n, null, 'read'); level(Number(b.dataset.to)); });
			return;
		}
		level(Number(b.dataset.to));
	}));
	applyLayout();

	// ---- Marks ----
	function folderMark(f) {
		if (f.enc) return el('span', { cls: 'ico', text: '🔒' });
		if (f.icon?.type === 'emoji') return el('span', { cls: 'ico', text: f.icon.emoji }); // Joplin's icon (set here too, 0.6)
		if (f.mark) return el('span', { cls: 'ico', text: f.mark }); // the Multitool's emoji
		if (f.icon?.type === 'image' && /^data:image\/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/=]+$/.test(f.icon.src)) {
			return el('span', { cls: 'ico' }, el('img', { src: f.icon.src, alt: '' }));
		}
		return el('span', { cls: 'ico', text: '📁' }); // the colour: a dot next to the count (0.6, NAV.colorDot) // also FontAwesome icons: the font is not shipped
	}
	const folderTitle = f => f.enc ? L.encrypted : (f.title || L.untitled);
	function tagChip(id, opts = {}) {
		const t = tagsById.get(id);
		if (!t || (t.hidden && !opts.force)) return null;
		const name = t.enc ? L.encrypted : t.title;
		const b = el('button', { type: 'button', cls: 'tag' + (opts.exc ? ' exc' : ''), 'data-tag': id, vars: { '--c': tagColor(name) },
			title: opts.title || fmt(L.addTag, '#' + name), text: (opts.exc ? fmt(L.not, '#' + name) : '#' + name) });
		b.addEventListener('click', e => { e.stopPropagation(); (opts.on || (() => addTag(id)))(); });
		b.addEventListener('contextmenu', e => { if (e.shiftKey) return; e.preventDefault(); e.stopPropagation(); tagMenu(id, e); });
		return b;
	}

	// ---- Column 1: tree ----
	function progress(nav, text, p) {
		nav.textContent = '';
		const bar = el('progress', { max: String(Math.max(p.total, 1)), value: String(p.done) });
		nav.append(el('div', { id: 'progress', role: 'status' }, el('div', { text: fmt(text, p.done, p.total) }), bar));
	}

	// The tree is asked again while the server reads (first index, changes of a sync): one timer at a time, however
	// many callers load the tree meanwhile (B25: no loops that multiply).
	let treeTimer = null, syncing = false;
	const pollTree = ms => { clearTimeout(treeTimer); treeTimer = setTimeout(() => { treeTimer = null; loadTree().catch(fail); }, ms); };
	// While the server says building/updating, columns 2 and 3 say that they are updated after the sync; when it is
	// done, the list is drawn again (new notes, titles, counts).
	function syncMarks() {
		for (const [box, id] of [[$('list'), 'list-sync'], [$('rmain') || $('reader'), 'note-sync']]) {
			const had = $(id);
			if (!syncing || !box) { had?.remove(); continue; }
			if (!had) box.prepend(el('div', { cls: 'empty sync', id, role: 'status', text: L.syncWait }));
		}
	}
	function setSync(on) {
		const was = syncing;
		syncing = on;
		syncMarks();
		// also while a note is edited (0.6: notes open in the editor): the list is column 2, the editor stays as it is
		if (!(was && !on && listToken && !sharedOpen && !(ed && !ID.test(ed.n.id || '')))) return; // a new note not saved yet keeps its row
		// the marked row (e.g. "Im Notizbuch zeigen") and the focus in the list stay where they were
		const box = $('list');
		const hl = box?.querySelector('.row.sel[data-note]')?.dataset.note || null;
		const foc = document.activeElement?.closest?.('#list .row[data-note]')?.dataset.note || null;
		const v0 = view;
		showList().then(() => {
			if (view !== v0) return; // the user went on meanwhile
			const row = id => (id ? box.querySelector(`.row[data-note="${id}"]:not(.ghost)`) : null);
			if (hl && hl !== selected && row(hl)) { box.querySelectorAll('.row.sel').forEach(b => b.classList.remove('sel')); row(hl).classList.add('sel'); }
			if (foc && (!document.activeElement || document.activeElement === document.body)) row(foc)?.querySelector('button.go')?.focus({ preventScroll: true });
		}).catch(fail);
	}
	async function loadTree() {
		const t = await api('tree', {}, { col: 'tree' });
		const nav = $('tree');
		if (t.missing) { nav.textContent = ''; nav.append(el('div', { cls: 'empty', text: L.missing })); return; }
		if (t.building) { // first index: the server reads on, the page asks again
			progress(nav, L.building, t.building);
			setSync(true);
			pollTree(1000);
			return;
		}
		T = t;
		NAV?.clearLinks();
		F.clear(); kids.clear(); hiddenKids.clear(); tagsById.clear();
		for (const f of t.folders) F.set(f.id, f);
		for (const f of t.hidden || []) F.set(f.id, { ...f, isHidden: true });
		for (const f of t.folders) { if (!kids.has(f.parent)) kids.set(f.parent, []); kids.get(f.parent).push(f); }
		for (const f of t.hidden || []) if (f.root) { if (!hiddenKids.has(f.parent)) hiddenKids.set(f.parent, []); hiddenKids.get(f.parent).push(f); }
		for (const g of t.tags || []) tagsById.set(g.id, g);
		for (const g of t.hiddenTags || []) tagsById.set(g.id, { ...g, hidden: true });
		renderTree();
		// Files the index could not read, notes over the full-text limit: said, not hidden.
		if (t.unreadable) nav.append(el('div', { cls: 'empty', id: 'unreadable', text: fmt(L.unreadable, t.unreadable) }));
		if (t.noText) nav.append(el('div', { cls: 'empty', id: 'no-text', text: fmt(L.noText, t.noText) }));
		if (t.updating) { // changes since the last visit are still being read
			nav.append(el('div', { cls: 'empty', role: 'status', text: fmt(L.updating, t.updating.done, t.updating.total) }));
			pollTree(2000);
		}
		const first = !listToken;
		setSync(!!t.updating);
		if (first) showList();
		fromHash();
		startup();
	}

	function node(label, opts) {
		const go = el('button', { type: 'button', cls: 'go', 'data-folder': opts.folder, 'data-view': opts.view, 'data-tag': opts.tag }, ...label);
		go.addEventListener('click', opts.go);
		if (opts.rename) { // F2 and a double click rename a notebook (0.5 m6)
			go.addEventListener('dblclick', e => { e.preventDefault(); opts.rename(); });
			go.addEventListener('keydown', e => { if (e.key === 'F2' && !e.ctrlKey && !e.altKey && !e.metaKey) { e.preventDefault(); opts.rename(); } });
		}
		const row = el('div', { cls: 'node' + (opts.sel ? ' sel' : ''), vars: { '--ind': (8 + (opts.depth || 0) * 14) + 'px' } }, opts.twisty || el('span', { cls: 'tw' }), go);
		if (opts.menu) {
			row.addEventListener('contextmenu', e => { if (e.shiftKey) return; e.preventDefault(); opts.menu(e); });
			go.addEventListener('keydown', e => { if (e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) { e.preventDefault(); opts.menu(e); } });
		}
		return row;
	}

	function hiddenLine(parent, depth) {
		const list = hiddenKids.get(parent) || [];
		if (!list.length) return null;
		const b = el('button', { type: 'button', cls: 'hline', 'aria-label': fmt(L.hiddenHere, list.length), title: fmt(L.hiddenHere, list.length), vars: { '--ind': (8 + depth * 14) + 'px' } },
			el('span', { text: fmt(L.hiddenHere, list.length) }));
		b.addEventListener('click', () => unhideFolders(list.map(f => f.id)));
		return el('li', {}, b);
	}

	const isSel = (k, v) => !sharedOpen && !query && !filter.inc.length && !filter.exc.length && view.kind === k && (view.id === v || view.view === v);
	/** The notebooks below pid (0.6: NAV.order = pins first, then the chosen sort); top level: pinned ones in a sticky group. */
	function branch(pid, depth) {
		const list = el('ul');
		const pinned = depth === 0 ? el('ul', { cls: 'pinned', 'aria-label': L.nvPinned }) : null;
		for (const f of NAV.order(kids.get(pid) || [])) {
			const has = (kids.get(f.id) || []).length > 0 || (hiddenKids.get(f.id) || []).length > 0;
			const op = open.has(f.id);
			const tw = el('button', { type: 'button', cls: 'tw', text: has ? (op ? '▾' : '▸') : '', 'aria-expanded': has ? String(op) : null,
				'aria-label': has ? fmt(L.expand, folderTitle(f)) : null, tabindex: has ? null : '-1' });
			if (has) tw.addEventListener('click', () => { op ? open.delete(f.id) : open.add(f.id); renderTree(); });
			const li = el('li', {}, node([folderMark(f), el('span', { cls: 'name', text: folderTitle(f) }), NAV.pinMark(f), f.favorite ? el('span', { cls: 'fav', text: '★', title: L.nvFavorite, 'aria-label': L.nvFavorite }) : null,
				f.id === stdId() ? el('span', { cls: 'std', title: L.stdHint, text: L.stdBadge }) : null, // B11: the default notebook
				shareMark(shareFor('folder', f.id)), NAV.colorDot(f), el('span', { cls: 'cnt', text: String(f.total) })], {
				folder: f.id, depth, twisty: tw, sel: isSel('folder', f.id), go: () => goFolder(f.id), menu: e => folderMenu(f, e),
				rename: EDIT && !f.enc ? () => renameDialog(f) : null,
			}));
			const hide = el('button', { type: 'button', cls: 'hide', title: L.hideTitle, 'aria-label': L.hideTitle + ': ' + folderTitle(f), text: '🙈' });
			hide.addEventListener('click', () => hideFolders([f.id]));
			li.firstChild.append(hide);
			dragSource(li.firstChild, { kind: 'folder', id: f.id, title: folderTitle(f) });
			if (has && op && depth < 50) li.append(branch(f.id, depth + 1));
			(pinned && f.pinned ? pinned : list).append(li);
		}
		const line = hiddenLine(pid, depth);
		if (line) list.append(line);
		if (!pinned?.childNodes.length) return list;
		const frag = document.createDocumentFragment();
		frag.append(pinned, list);
		return frag;
	}
	/** B10 (0.6): open a notebook in place while dragging (no new drawing: the dragged row stays). */
	function growBranch(id) {
		const go = $('tree').querySelector(`.navsec[data-sec="nb"] button.go[data-folder="${id}"]`);
		const li = go?.closest('li');
		if (!li || open.has(id)) return;
		open.add(id);
		const depth = (parseInt(getComputedStyle(li.firstChild).getPropertyValue('--ind'), 10) - 8) / 14 || 0;
		li.append(branch(id, Math.round(depth) + 1));
		const tw = li.firstChild.querySelector('.tw');
		if (tw) { tw.textContent = '▾'; tw.setAttribute('aria-expanded', 'true'); }
	}

	function renderTree() {
		const nav = $('tree');
		NAV.keepScroll();
		nav.textContent = '';
		const views = el('ul');
		// B32 (0.6): "Shared" always there; greyed while the admin has sharing off and no link exists
		const shareOff = !(SH.allowed || SH.shares.length);
		const shn = node([icon('people'), el('span', { cls: 'name', text: L.shared }), el('span', { cls: 'cnt', text: String(activeShares()) })], { view: 'shared', sel: sharedOpen, go: showShared });
		if (shareOff) { shn.classList.add('off'); shn.title = L.nvShareOff; }
		// B37 (0.6): the count leaves the hidden notebooks out, and says so ("887 (2 notebooks hidden)")
		const nHidden = (T.hidden || []).filter(f => f.root).length;
		views.append(el('li', {}, node([el('span', { cls: 'ico', text: '🗂️' }), el('span', { cls: 'name', text: L.all }), el('span', { cls: 'cnt', text: String(T.all) }),
			nHidden ? el('span', { cls: 'hcnt', id: 'all-hidden', text: nHidden === 1 ? L.allHidden1 : fmt(L.allHidden, nHidden) }) : null],
			{ view: 'all', sel: isSel('view', 'all'), go: () => goView('all') })));
		views.append(el('li', {}, node([icon('clock'), el('span', { cls: 'name', text: L.recent })], { view: 'recent', sel: isSel('view', 'recent'), go: () => goView('recent') })));
		views.append(el('li', {}, node([el('span', { cls: 'ico', text: '☆', 'aria-hidden': 'true' }), el('span', { cls: 'name', text: L.nvFavorites }), el('span', { cls: 'cnt', text: String(T.favorites || 0) })],
			{ view: 'favorites', sel: isSel('view', 'favorites'), go: () => goView('favorites') })));
		views.append(el('li', {}, shn));
		nav.append(el('div', { cls: 'navsec', 'data-sec': 'views' }, el('div', { cls: 'secbody' }, views)));
		// B21: notebooks | links | tags | hidden, each a section of its own (header collapses it, splitters between)
		const nb = el('ul');
		const sortB = el('button', { type: 'button', cls: 'sortb', id: 'nb-sort', 'aria-haspopup': 'menu', 'aria-expanded': 'false', title: L.nvSort, 'aria-label': L.nvSort + ': ' + NAV.sortLabel() },
			el('span', { text: NAV.sortLabel() }), el('span', { 'aria-hidden': 'true', text: ' ⌄' }));
		sortB.addEventListener('click', () => NAV.sortMenu(sortB));
		const addB = EDIT ? el('button', { type: 'button', cls: 'sortb', id: 'nb-add', title: L.wNewNb, 'aria-label': L.wNewNb, text: '+' }) : null;
		addB?.addEventListener('click', () => newFolderDialog(''));
		const nbBody = [el('div', { cls: 'sec nbsec', text: L.notebooks, hidden: 'hidden' }), branch('', 0), nb];
		if (T.orphans) nb.append(el('li', {}, node([el('span', { cls: 'ico', text: '📄' }), el('span', { cls: 'name', text: L.orphans }), el('span', { cls: 'cnt', text: String(T.orphans) })], { view: 'orphans', sel: isSel('view', 'orphans'), go: () => goView('orphans') })));
		if (T.conflicts) nb.append(el('li', {}, node([el('span', { cls: 'conf', text: '!' }), el('span', { cls: 'name', text: L.conflicts }), el('span', { cls: 'cnt', text: String(T.conflicts) })], { view: 'conflicts', sel: isSel('view', 'conflicts'), go: () => goView('conflicts') })));
		nav.append(NAV.section('nb', L.notebooks, nbBody, { extra: [sortB, addB] }));
		// B2 (0.5, mockup bl) + B30 (0.6): the notes linking to the open note, and the notes without any link
		if (typeof T.unlinked === 'number') {
			const ll = el('ul', {}, el('li', { id: 'linked-with' }));
			ll.append(el('li', { title: L.unlinkedHint }, node([el('span', { cls: 'ico', text: '◌', 'aria-hidden': 'true' }), el('span', { cls: 'name', text: L.unlinked }), el('span', { cls: 'cnt', text: String(T.unlinked) })],
				{ view: 'unlinked', sel: isSel('view', 'unlinked'), go: () => goView('unlinked') })));
			nav.append(NAV.section('links', L.nvLinks, ll));
		}
		const tl = el('ul');
		for (const g of T.tags || []) {
			const name = g.enc ? L.encrypted : g.title;
			const state = filter.inc.includes(g.id) ? '✓' : filter.exc.includes(g.id) ? '−' : '';
			tl.append(el('li', {}, node([el('span', { cls: 'st', text: state, 'aria-hidden': 'true' }), el('span', { cls: 'dot', vars: { '--c': tagColor(name) }, 'aria-hidden': 'true' }),
				el('span', { cls: 'name', text: '#' + name }), shareMark(shareFor('tag', g.id)), el('span', { cls: 'cnt', text: String(g.count) })],
			{ tag: g.id, sel: !!state, go: () => addTag(g.id), menu: e => tagMenu(g.id, e) })));
		}
		if (!(T.tags || []).length) tl.append(el('li', { cls: 'empty', text: L.nvNoTags }));
		const htags = T.hiddenTags || [];
		if (htags.length) {
			const m = el('button', { type: 'button', cls: 'more', id: 'hidden-tags-toggle', 'aria-expanded': String(showHiddenTags), text: fmt(L.hiddenTags, htags.length) });
			m.addEventListener('click', () => { showHiddenTags = !showHiddenTags; renderTree(); });
			const li = el('li', { id: 'hidden-tags' }, m);
			if (showHiddenTags) {
				const hl = el('ul');
				for (const g of htags) {
					const name = g.enc ? L.encrypted : g.title;
					const un = el('button', { type: 'button', cls: 'hide', title: L.mUnhideTag, 'aria-label': L.mUnhideTag + ': #' + name, text: '👁' });
					un.addEventListener('click', () => changeHidden('unhide', 'hiddenTags', [g.id]));
					const n = node([el('span', { cls: 'dot', vars: { '--c': tagColor(name) }, 'aria-hidden': 'true' }), el('span', { cls: 'name', text: '#' + name }), el('span', { cls: 'cnt', text: String(g.count) })],
						{ tag: g.id, go: () => addTag(g.id), menu: e => tagMenu(g.id, e) });
					n.classList.add('ghost');
					n.append(un);
					hl.append(el('li', {}, n));
				}
				li.append(hl);
			}
			tl.append(li);
		}
		nav.append(NAV.section('tags', L.tags, tl, { count: (T.tags || []).length }));
		const roots = (T.hidden || []).filter(f => f.root);
		if (roots.length) {
			const m = el('button', { type: 'button', cls: 'more', 'aria-expanded': String(showHidden), text: fmt(L.hiddenCount, roots.length) + ' · ' + L.hiddenManage });
			m.addEventListener('click', () => { showHidden = !showHidden; renderTree(); });
			const li = el('li', { id: 'hidden-list' }, m);
			if (showHidden) {
				const hl = el('ul');
				for (const f of roots) {
					const un = el('button', { type: 'button', cls: 'hide', title: L.unhide, 'aria-label': L.unhide + ': ' + folderTitle(f), text: '👁' });
					un.addEventListener('click', () => unhideFolders([f.id]));
					const n = node([folderMark(f), el('span', { cls: 'name', text: folderTitle(f) }), el('span', { cls: 'cnt', text: String(f.total) })],
						{ folder: f.id, go: () => goFolder(f.id), menu: e => folderMenu(f, e) });
					n.classList.add('ghost');
					n.append(un);
					hl.append(el('li', {}, n));
				}
				li.append(hl);
			}
			nav.append(NAV.section('hidden', L.nvHiddenSec, el('ul', {}, li), { count: roots.length }));
		}
		nav.append(el('ul', { cls: 'trashul' }, el('li', { cls: 'trashli' }, node([icon('trash'), el('span', { cls: 'name', text: L.trash })], { view: 'trash', sel: isSel('view', 'trash'), go: () => goView('trash') }))));
		NAV.splitters(nav);
		NAV.restoreScroll();
		updateLinked();
		NAV.paint();
	}
	// B30 (0.6): "Links to this note (n)": the notes that link to the note open in column 3 (or the one the list shows)
	function updateLinked() {
		const li = $('linked-with');
		if (!li) return;
		NAV.linked(li, view.kind === 'link' ? { id: view.id, title: view.title } : current);
	}
	function goLinked(n) {
		leaveShared(); view = { kind: 'link', id: n.id, title: n.title || '' }; query = ''; $('q').value = ''; renderTree(); showList(); level(2);
	}

	/** Hides (op 'hide') or shows again ('unhide') some notebooks (key 'hidden'), notes ('hiddenNotes') or tags
	 * ('hiddenTags'): only this change goes to the server, which applies it to the stored list (B38 0.6: sending the
	 * page's whole list undid what another device, or another tab, had hidden or shown since this page was loaded).
	 * The page then takes the server's lists. */
	async function changeHidden(op, key, ids) {
		ids = [...new Set(ids)];
		if (!ids.length) return;
		const r = await save({ [op]: { [key]: ids } }).catch(fail);
		if (!r) return;
		takeHidden(r);
		await loadTree().catch(fail);
		showList();
	}
	function takeHidden(r) { hiddenIds = r.hidden || []; hiddenNoteIds = r.hiddenNotes || []; hiddenTagIds = r.hiddenTags || []; }
	const hideFolders = ids => changeHidden('hide', 'hidden', ids);
	const unhideFolders = ids => changeHidden('unhide', 'hidden', ids);

	// ---- Navigation ----
	/** note: a note of this notebook to select in its list ("Im Notizbuch zeigen", B13 0.5.1): marked, in view, focused. */
	function goFolder(id, note = null) {
		leaveShared();
		view = { kind: 'folder', id };
		query = ''; $('q').value = '';
		// open the notebooks above it (a parent loop in broken data ends: each notebook once, at most 100 levels)
		for (let p = F.get(id)?.parent, seen = new Set([id]); p && !seen.has(p) && seen.size < 100; p = F.get(p)?.parent) { seen.add(p); open.add(p); }
		renderTree();
		const shown = showList();
		level(2);
		if (note && ID.test(note)) shown.then(() => revealNote(id, note)).catch(fail);
	}
	// the note's row in the list of notebook `folder`: further pages loaded while it is not there yet (at most 20)
	async function revealNote(folder, note) {
		const box = $('list');
		let row = null;
		for (let i = 0; i < 20; i++) {
			if (view.kind !== 'folder' || view.id !== folder) return; // the user went on meanwhile
			row = box.querySelector(`.row[data-note="${note}"]:not(.ghost)`);
			if (row || listNext === null) break;
			await list(listNext);
		}
		if (!row) return;
		box.querySelectorAll('.row.sel').forEach(b => b.classList.remove('sel'));
		row.classList.add('sel');
		row.scrollIntoView({ block: 'nearest' });
		row.querySelector('button.go')?.focus({ preventScroll: true });
	}
	function goView(v) { leaveShared(); view = { kind: 'view', view: v }; query = ''; $('q').value = ''; renderTree(); showList(); level(2); }
	function addTag(id) {
		leaveShared();
		if (!filter.inc.includes(id)) filter.inc.push(id);
		filter.exc = filter.exc.filter(x => x !== id);
		renderTree(); showList(); level(2);
	}
	function setFilter(f) { leaveShared(); filter = f; renderTree(); showList(); }

	// ---- Column 2: path, filter, sub-notebooks, notes ----
	function crumb() {
		const c = $('crumb');
		c.textContent = '';
		const filtering = filter.inc.length || filter.exc.length;
		if (query) c.append(fmt(L.searchPath, query));
		else if (filtering) c.append(filter.inc.length === 1 && !filter.exc.length ? fmt(L.tagPath, '#' + (tagsById.get(filter.inc[0])?.title ?? '')) : L.filterPath);
		else if (view.kind === 'folder') {
			const path = [];
			for (let id = view.id, n = 0; id && F.has(id) && n < 60; id = F.get(id).parent, n++) path.unshift(F.get(id));
			path.forEach((f, i) => {
				if (i) c.append(' › ');
				c.append(el('button', { type: 'button', text: folderTitle(f), on: () => goFolder(f.id) }));
			});
			if (path.length) {
				// the notebook's menu also without a right click (iOS fires no contextmenu on a long press; keyboard)
				const f = path[path.length - 1];
				const b = el('button', { type: 'button', cls: 'fmore', id: 'nb-more', title: L.nbActions, 'aria-label': L.nbActions, 'aria-haspopup': 'menu', 'aria-expanded': 'false' }, icon('more'));
				b.addEventListener('click', () => folderMenu(f, {}, b));
				b.addEventListener('keydown', e => { if (e.key === 'ArrowDown') { e.preventDefault(); folderMenu(f, {}, b); } });
				c.append(b); // no text node: the path reads as before
			}
		} else if (view.kind === 'link') c.append(L.links + ' › ' + fmt(L.linkedWith, view.title || L.untitled));
		else if (view.view === 'unlinked') c.append(L.links + ' › ' + L.unlinked);
		else c.append({ all: L.all, orphans: L.orphans, conflicts: L.conflicts, recent: L.recent, trash: L.trash, favorites: L.nvFavorites }[view.view] || '');
	}

	function filterBar() {
		const bar = $('filter');
		bar.textContent = '';
		if (!filter.inc.length && !filter.exc.length) return;
		const chip = (id, exc) => {
			const c = tagChip(id, { exc, force: true, title: L.toggleTag, on: () => setFilter(exc
				? { ...filter, exc: filter.exc.filter(x => x !== id), inc: [...filter.inc, id] }
				: { ...filter, inc: filter.inc.filter(x => x !== id), exc: [...filter.exc, id] }) });
			if (!c) return null;
			const name = tagsById.get(id).title;
			const x = el('span', { cls: 'x', role: 'button', tabindex: '0', 'aria-label': fmt(L.remove, '#' + name), text: '✕' });
			const rm = e => { e.stopPropagation(); setFilter({ ...filter, inc: filter.inc.filter(v => v !== id), exc: filter.exc.filter(v => v !== id) }); };
			x.addEventListener('click', rm);
			x.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') rm(e); });
			c.append(x);
			return c;
		};
		for (const id of filter.inc) bar.append(chip(id, false) || '');
		for (const id of filter.exc) bar.append(chip(id, true) || '');
		const sel = el('select', { 'aria-label': L.filterAll + ' / ' + L.filterAny },
			el('option', { value: 'all', text: L.filterAll, selected: filter.mode === 'all' ? 'selected' : null }),
			el('option', { value: 'any', text: L.filterAny, selected: filter.mode === 'any' ? 'selected' : null }));
		sel.addEventListener('change', () => setFilter({ ...filter, mode: sel.value }));
		if (filter.inc.length > 1) bar.append(sel);
		bar.append(el('button', { type: 'button', cls: 'clear', text: L.clear, on: () => setFilter({ inc: [], exc: [], mode: 'all' }) }));
	}

	function showList(retries = 0) {
		crumb(); filterBar();
		// B27: the kind of the view only (never its notebook, tag, note or search word)
		diag('view', (query ? 'search' : view.kind === 'view' && /^[a-z]{1,12}$/.test(view.view) ? view.view : /^[a-z]{1,12}$/.test(view.kind) ? view.kind : 'other')
			+ (filter.inc.length || filter.exc.length ? ' tag-filter' : '') + (retries ? ' retry' : ''));
		const trash = view.kind === 'view' && view.view === 'trash' && !query && !filter.inc.length && !filter.exc.length;
		return (trash ? trashList() : list(0, retries)).catch(listFail);
	}
	// A list that could not be loaded (network, server): said, with "Wiederholen"
	function listFail(e) {
		if (superseded(e)) return; // a newer list was asked for
		const box = $('list');
		box.textContent = '';
		const again = el('button', { type: 'button', cls: 'btn retry', text: L.retry, on: () => showList() });
		box.append(el('div', { cls: 'empty', role: 'alert' }, fmt(L.error, e.message), ' ', again));
	}

	// retries: after saving a note the index may still be read by another request (the note itself, the background
	// job); while the server says "updating", ask again a few times so that the saved note or its copy shows up.
	async function list(offset, retries = 0) {
		const my = ++listToken;
		const box = $('list');
		const filtering = filter.inc.length || filter.exc.length;
		const params = query || filtering
			? { q: query, inc: filter.inc.join(','), exc: filter.exc.join(','), mode: filter.mode, offset }
			: view.kind === 'folder' ? { folder: view.id, offset } : view.kind === 'link' ? { link: view.id, offset } : { view: view.view, offset };
		const r = await api('notes', params, { col: 'list' });
		if (my !== listToken) return; // a newer list was asked for
		if (r.updating && !syncing) { syncing = true; pollTree(2000); } // the tree says when the index is read
		// a list entry that has the focus keeps it when the list is drawn again (e.g. refreshed after a save)
		const had = box.contains(document.activeElement) ? document.activeElement.getAttribute('data-id') : null;
		if (!offset) {
			box.textContent = '';
			if (r.tags?.length) {
				box.append(el('div', { cls: 'sec', text: L.matchTags }), el('div', { cls: 'tags', id: 'match-tags' }, ...r.tags.map(id => tagChip(id)).filter(Boolean)));
			}
			if (view.kind === 'folder' && !query && !filtering) {
				const sub = kids.get(view.id) || [];
				if (sub.length) {
					box.append(el('div', { cls: 'sec', text: L.notebooks }));
					for (const f of sub) {
						const go = el('button', { type: 'button', cls: 'go', 'data-sub': f.id }, folderMark(f),
							el('div', {}, el('div', { cls: 't' }, folderTitle(f), shareMark(shareFor('folder', f.id))), el('div', { cls: 'm', text: nNotes(f.total) })));
						go.addEventListener('click', () => goFolder(f.id));
						const row = el('div', { cls: 'row sub' }, go);
						row.addEventListener('contextmenu', e => { if (e.shiftKey) return; e.preventDefault(); folderMenu(f, e); });
						box.append(row);
					}
				}
			}
			const favs = view.kind === 'view' && view.view === 'favorites' && !query && !filtering ? T.folders.filter(f => f.favorite) : [];
			if (favs.length) { // B14 (0.6): the favourite notebooks first
				box.append(el('div', { cls: 'sec', text: L.notebooks }));
				for (const f of favs) {
					const go = el('button', { type: 'button', cls: 'go', 'data-sub': f.id }, folderMark(f),
						el('div', {}, el('div', { cls: 't' }, folderTitle(f)), el('div', { cls: 'm', text: folderPath(f.id) })));
					go.addEventListener('click', () => goFolder(f.id));
					const row = el('div', { cls: 'row sub' }, go);
					row.addEventListener('contextmenu', e => { if (e.shiftKey) return; e.preventDefault(); folderMenu(f, e); });
					box.append(row);
				}
			}
			box.append(el('div', { cls: 'sec', id: 'notes-count', text: fmt(L.notes, r.total) }));
			if (!r.total) box.append(el('div', { cls: 'empty', text: L.noNotes }));
			if (r.updating && retries > 0) setTimeout(() => { if (my === listToken) list(0, retries - 1).catch(listFail); }, 1000);
			syncMarks();
		}
		box.querySelector('.more')?.remove();
		listNext = r.offset + r.notes.length < r.total ? r.offset + r.notes.length : null;
		const showFolder = !!(query || filtering || view.kind === 'view' || view.kind === 'link');
		// Subpages (Multitool): children right below their parent, indented (at most 20 steps). Parent loops in broken
		// data (own parent, A <-> B; the server breaks them too): their members at the top level. Every note once.
		const parent = new Map(r.notes.map(n => [n.id, n.parent || '']));
		for (const [id, p] of parent) if (!parent.has(p)) parent.set(id, '');
		const state = new Map(); // 1 = on the current path, 2 = done
		for (const start of parent.keys()) {
			const path = [];
			let c = start;
			while (c && !state.has(c)) { state.set(c, 1); path.push(c); c = parent.get(c); }
			if (c && state.get(c) === 1) for (let i = path.indexOf(c); i < path.length; i++) parent.set(path[i], ''); // a loop
			for (const q of path) state.set(q, 2);
		}
		// B15 (0.6): pinned notes on top (first page; not in search results), in a group that stays visible
		const pf = NAV.pinnedFirst(r.notes, !!(query || filtering) || !!offset);
		if (pf.pinned.length) {
			const wrap = el('div', { cls: 'pinwrap' }, el('div', { cls: 'sec pinsec', text: L.nvPinnedSec }));
			for (const n of pf.pinned) wrap.append(noteRow(n, 0, showFolder));
			$('notes-count')?.before(wrap);
		}
		const byParent = new Map();
		for (const n of pf.rest) { const p = parent.get(n.id); if (!byParent.has(p)) byParent.set(p, []); byParent.get(p).push(n); }
		const stack = [...(byParent.get('') || [])].reverse().map(n => [n, 0]);
		while (stack.length) {
			const [n, depth] = stack.pop();
			box.append(noteRow(n, Math.min(depth, 20), showFolder));
			for (const k of [...(byParent.get(n.id) || [])].reverse()) stack.push([k, depth + 1]);
		}
		if (had && ID.test(had) && (!document.activeElement || document.activeElement === document.body)) box.querySelector(`button.go[data-id="${had}"]`)?.focus();
		if (r.offset + r.notes.length < r.total) {
			box.append(el('button', { type: 'button', cls: 'more', text: fmt(L.more, r.total - r.offset - r.notes.length), on: () => list(r.offset + r.notes.length).catch(listFail) }));
		}
		NAV.paint();
		if (!offset && r.hiddenTotal) { // hidden by the user: a line at the end, greyed out when shown
			const box2 = el('div', { id: 'hidden-notes' });
			const t = el('button', { type: 'button', cls: 'more', 'aria-expanded': String(showHiddenNotes), text: r.hiddenTotal === 1 ? L.hiddenNote1 : fmt(L.hiddenNotes, r.hiddenTotal) });
			t.addEventListener('click', () => { showHiddenNotes = !showHiddenNotes; showList(); });
			box2.append(t);
			if (showHiddenNotes) {
				for (const n of r.hidden) {
					const row = noteRow(n, 0, showFolder);
					row.classList.add('ghost');
					const un = el('button', { type: 'button', cls: 'hide', title: L.mUnhideNote, 'aria-label': L.mUnhideNote + ': ' + (n.title || L.untitled), text: '👁' });
					un.addEventListener('click', () => changeHidden('unhide', 'hiddenNotes', [n.id]));
					row.append(un);
					box2.append(row);
				}
			}
			box.append(box2);
		}
	}

	const listNotes = new Map(); // id -> the note of a list row (0.6: multi-select)
	function noteRow(n, depth, showFolder) {
		listNotes.set(n.id, n);
		const title = n.enc ? '🔒 ' + L.encrypted : (n.title || L.untitled);
		diagName(n.title);
		const overdue = n.todo && !n.done && n.due;
		const f = F.get(n.folder);
		const meta = el('div', { cls: 'm' }, date(n.updated),
			overdue ? ' · ' : null, overdue ? el('span', { cls: 'due', text: fmt(L.due, day(n.due)) }) : null);
		const go = el('button', { type: 'button', cls: 'go', 'data-id': n.id },
			n.todo ? el('span', { cls: 'chk' + (n.done ? ' on' : ''), role: 'img', 'aria-label': n.done ? '☑' : '☐', text: n.done ? '✓' : '' }) : el('span', { cls: 'ico', text: '📄' }),
			el('div', {}, el('div', { cls: 't' + (n.enc ? ' enc' : '') }, NAV.pinMark(n), title, n.favorite ? el('span', { cls: 'fav', text: ' ★', title: L.nvFavorite, 'aria-label': L.nvFavorite }) : null, shareMark(shareFor('note', n.id)),
				n.attachments ? el('span', { title: L.attachments, 'aria-label': L.attachments, text: ' 📎' }) : null,
				n.conflict ? el('span', { cls: 'conf', text: L.conflict }) : null,
				fresh.has(n.id) ? el('span', { cls: 'new', text: L.eNew }) : null), meta));
		go.addEventListener('click', () => openNote(n, null, 'user'));
		const tags = n.tags?.length ? el('div', { cls: 'tags' }, ...n.tags.map(id => tagChip(id)).filter(Boolean)) : null;
		const row = el('div', { cls: 'row' + (n.done ? ' done' : '') + (n.id === selected ? ' sel' : '') + (fresh.has(n.id) ? ' fresh' : ''), 'data-note': n.id, vars: { '--ind': (12 + depth * 18) + 'px' } }, go);
		if (tags) go.lastChild.append(tags);
		if (showFolder && f) row.append(pathEl(n.folder)); // beside the button: its parts are buttons of their own
		row.addEventListener('contextmenu', e => { if (e.shiftKey) return; e.preventDefault(); noteMenu(n, e); });
		go.addEventListener('keydown', e => {
			if (e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) { e.preventDefault(); noteMenu(n, e); }
			else if (e.key === 'Delete' && EDIT && !e.ctrlKey && !e.altKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); trashNoteDialog(n); } // asks first (0.5 m3)
		});
		dragSource(row, { kind: 'note', id: n.id, title: n.enc ? L.encrypted : (n.title || L.untitled), folder: n.folder });
		return row;
	}

	/**
	 * The path of a notebook (B12 0.6, mockup scene 12): "Notebook › Sub-notebook › …", every part a button that opens
	 * its notebook; one line, a long path cut at the front ("…" at the start, the last parts stay visible), the whole
	 * path as the tooltip.
	 */
	function pathEl(id) {
		const parts = [];
		for (let x = id, k = 0; x && F.has(x) && k < 60; x = F.get(x).parent, k++) parts.unshift(F.get(x));
		const inner = el('span', { cls: 'pin' });
		parts.forEach((f, i) => {
			if (i) inner.append(el('span', { cls: 'psep', 'aria-hidden': 'true', text: ' › ' }));
			inner.append(el('button', { type: 'button', text: folderTitle(f), on: e => { e.stopPropagation(); goFolder(f.id); } }));
		});
		const full = parts.map(folderTitle).join(' › ');
		return el('div', { cls: 'npath', title: full, role: 'group', 'aria-label': fmt(L.inNotebook, full) }, inner);
	}

	// ---- Column 3: the note ----
	let current = null;
	let readFor = null; // the note shown in the reading view on purpose (B16): it does not open in the editor
	let histBack = false; // the page history was opened from the editor: closing it goes back there
	/** how: 'user' = the user opened it (list, address, link): with "open in the editor" on, the editor comes at once. */
	function openNote(n, msg = null, how = '') {
		if (!ID.test(n.id || '')) { if (n.isNew && !ed) newGone(); return; } // a new note closed before it was saved
		closePop(false);
		closeGraphView(); graphSeq++; // a network view still loading does not open over this note
		if (ed) { // another note (list, link, hash) while editing: autosave writes first, else ask if changed
			leaveThen(() => openNote(n, msg, how), was => history.replaceState(null, '', '#note=' + was.n.id));
			return;
		}
		leaveShared();
		diag('note', 'open' + (/^[a-z]{1,12}$/.test(how) ? ' (' + how + ')' : '') + (n.enc ? ' encrypted' : '') + (n.id === selected ? ' again' : ''));
		const other = n.id !== selected; // another note than the one shown (the history's way back is for that one only)
		selected = n.id;
		current = n;
		document.querySelectorAll('#list .row.sel').forEach(b => b.classList.remove('sel'));
		document.querySelector(`#list .row[data-note="${n.id}"]`)?.classList.add('sel');
		const reader = $('reader');
		reader.textContent = '';
		// B16: where editing is possible the note opens in the editor at once; the reading view stays when the
		// user chose it ("⋯ › Leseansicht", the page history) or when the editor cannot open (the reason is shown)
		if (how === 'user' || other) histBack = false;
		if (how === 'read') readFor = n.id; else if (readFor !== n.id || how === 'user') readFor = null;
		// column 3 in a wrapper from the start: the page history opens beside it without moving the note's frame
		// (a moved iframe loads again)
		const rmain = el('div', { cls: 'rmain', id: 'rmain' });
		reader.append(el('div', { cls: 'rwrap', id: 'rwrap' }, rmain));
		rmain.append(
			el('div', { cls: 'head' },
				el('h2', { text: (n.todo ? (n.done ? '☑ ' : '☐ ') : '') + (n.enc ? '🔒 ' + L.encrypted : (n.title || L.untitled)) }),
				noteMeta(n),
				el('div', { cls: 'shbar', id: 'share-bar' }),
				el('div', { cls: 'btns' }, ...noteButtons(n, true),
					n.enc && EDIT ? el('span', { id: 'edit-why', text: L.rEncrypted }) : null)),
			msg ?? '',
			// No allow-scripts: nothing in the note can run. allow-same-origin only so that the note's images load
			// with the login (the document's own CSP forbids scripts as well); allow-modals only for printing.
			el('iframe', { title: L.note, referrerpolicy: 'no-referrer', sandbox: 'allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation allow-modals', src: base + 'note/' + n.id }),
		);
		watchFrame(rmain.querySelector('iframe'), () => openNote(n));
		syncMarks();
		shareBar();
		updateLinked();
		applyView();
		if (location.hash !== '#note=' + n.id) history.replaceState(null, '', '#note=' + n.id);
		level(3);
		if (EDIT && !n.enc && !msg && readFor !== n.id) startEdit(n, how === 'user');
	}
	/** The note's buttons, in the reading view and in the editor (B16; there "Ansicht" is in the editor's own row). On a
	 * phone only "⋯" stays in the row (0.5 M4): the others are in the menu "⋯". */
	function noteButtons(n, view) {
		return [
			el('a', { cls: 'btn pri open wide', id: 'open-joplin', href: joplinUrl(n.id), title: L.openTitle, text: L.open }),
			n.enc ? null : el('button', { type: 'button', cls: 'btn wide', id: 'copy-link', text: L.copy, on: copyLink }),
			n.enc ? null : wide(helpPair(el('button', { type: 'button', cls: 'btn', id: 'history-btn', 'aria-expanded': 'false', 'aria-controls': 'hist', on: () => ($('hist') ? closeHistory(n) : openHistory(n)) },
				icon('hist'), el('span', { text: L.history })), 'hist')),
			n.enc || !view ? null : wide(helpPair(viewButton(), 'view')),
			n.enc ? null : el('button', { type: 'button', cls: 'btn wide', id: 'graph-btn', on: () => openGraph(n) }, icon('graph'), el('span', { text: G.btn })),
			...headButtons(n),
		];
	}
	/** B22 (mockup head A): one quiet line under the title: the time of the last change relative ("vor 5 Min.", the
	 * full date as tooltip), the notebook's path (each part opens it in the list), the tags as chips. */
	const RTF = (() => { try { return new Intl.RelativeTimeFormat(loc, { numeric: 'auto', style: 'short' }); } catch { return null; } })();
	function relTime(ms) {
		const s = Math.round((ms - Date.now()) / 1000), a = Math.abs(s);
		if (!RTF || a >= 30 * 86400) return day(ms);
		const [v, u] = a < 60 ? [s, 'second'] : a < 3600 ? [Math.round(s / 60), 'minute'] : a < 86400 ? [Math.round(s / 3600), 'hour'] : [Math.round(s / 86400), 'day'];
		return u === 'second' ? RTF.format(0, 'second') : RTF.format(v, u);
	}
	function noteMeta(n) {
		const m = el('div', { cls: 'nmeta', id: 'note-meta' });
		if (n.updated) m.append(el('span', { cls: 'mi', id: 'note-when', title: fmt(L.changed, date(n.updated)) }, icon('clock'), el('span', { text: relTime(n.updated) })));
		if (n.todo && n.due) m.append(el('span', { cls: 'mi' + (n.done ? '' : ' due'), text: fmt(L.due, day(n.due)) }));
		const chain = [];
		for (let f = F.get(n.folder), k = 0; f && k < 100; f = F.get(f.parent), k++) chain.unshift(f);
		if (chain.length) {
			const nav = el('span', { cls: 'mi path', id: 'note-nb', role: 'group', 'aria-label': fmt(L.inNotebook, chain.map(folderTitle).join(' › ')) }, icon('folder'));
			chain.forEach((f, i) => {
				if (i) nav.append(el('span', { cls: 'sep', 'aria-hidden': 'true', text: '›' }));
				const b = el('button', { type: 'button', cls: 'crumb', 'data-folder': f.id, text: folderTitle(f) });
				b.addEventListener('click', () => goFolder(f.id, n.id));
				nav.append(b);
			});
			m.append(nav);
		}
		if (n.tags?.length || (EDIT && !n.enc)) m.append(el('span', { cls: 'mi tg' }, icon('tag'), noteTags(n)));
		return m;
	}
	// A note's document that does not come within the time limit (B25): its request stopped, the error in column 3
	// with "Wiederholen". A document that is there but still loads its pictures is left alone.
	function watchFrame(frame, again) {
		if (!frame) return;
		const doc = () => { try { return frame.contentDocument; } catch { return null; } };
		const t = setTimeout(() => {
			if (!frame.isConnected) return;
			const d = doc();
			if (!d || (d.URL !== 'about:blank' && d.readyState !== 'loading')) return;
			frame.src = 'about:blank';
			frame.replaceWith(el('div', { cls: 'empty', role: 'alert', id: 'note-fail' }, fmt(L.error, L.timeout), ' ',
				el('button', { type: 'button', cls: 'btn retry', text: L.retry, on: again })));
		}, LIMIT);
		frame.addEventListener('load', () => { const d = doc(); if (!d || d.URL !== 'about:blank') clearTimeout(t); });
	}
	// ---- Page history (0.5 B1; mockup vh1-vh4): Nextcloud's earlier versions of the note's file ----
	// The list on the right; an earlier version in place of the note: its changes against now (line diff, + and −
	// marked by sign and colour) or the whole version (rendered by the server like a note). Restoring asks first and
	// writes the old text as a new current version (the server's conditional write; the current one stays in the
	// history), or as a note of its own.
	const kb = b => b < 1024 ? b + ' B' : (b / 1024).toLocaleString(loc, { maximumFractionDigits: 1 }) + ' KB';
	const getJson = async url => {
		try {
			const r = await fetch(url, { headers: { 'X-Note4ALL': '1' }, cache: 'no-store', credentials: 'same-origin' });
			return { status: r.status, j: await r.json().catch(() => ({})) };
		} catch { return { status: 0, j: {} }; }
	};
	async function openHistory(n) {
		if (ed) { // B16: the history shows versions in place of the note: the reading view first (the editor saves or asks)
			const was = ed;
			if (!(await leaveEdit())) return;
			if (ed === was) closeEditor();
			histBack = true;
			openNote(current && current.id === n.id ? current : n, null, 'read');
		}
		if (selected !== n.id || ed) return;
		const reader = $('reader');
		if (!$('rmain')) return;
		$('hist')?.remove();
		const lst = el('div', { cls: 'lst' }, el('div', { cls: 'pad', role: 'status', text: L.histLoading }));
		const close = el('button', { type: 'button', cls: 'x', id: 'hist-close', 'aria-label': L.histClose, title: L.histClose, text: '✕' });
		close.addEventListener('click', () => closeHistory(n));
		const live = el('div', { cls: 'vh', id: 'hist-live', role: 'status' }); // exists before its text: read out
		const aside = el('aside', { cls: 'hist', id: 'hist', 'aria-labelledby': 'hist-h' }, el('h3', { id: 'hist-h' }, icon('hist'), el('span', { text: L.history }), close), lst, live);
		const wrap = $('rwrap');
		wrap.append(aside);
		if (!wrap.dataset.esc) { // Escape anywhere in the note column closes the page history (not while a dialog is open)
			wrap.dataset.esc = '1';
			wrap.addEventListener('keydown', e => { if (e.key === 'Escape' && !dlgEl && $('hist') && current) { e.preventDefault(); closeHistory(current); } });
		}
		$('history-btn')?.setAttribute('aria-expanded', 'true');
		const { status, j } = await getJson(base + 'api/note/' + n.id + '/versions');
		if (selected !== n.id || !aside.isConnected) return;
		lst.textContent = '';
		if (status === 200 && j.available === false) {
			lst.append(el('div', { cls: 'pad', id: 'hist-off', text: L.histOff }));
			close.setAttribute('aria-describedby', 'hist-off'); close.focus(); return;
		}
		if (status !== 200 || !Array.isArray(j.versions)) {
			lst.append(el('div', { cls: 'pad', role: 'alert', text: status === 403 ? L.rEncrypted : fmt(L.error, status ? 'HTTP ' + status : L.eNet) }));
			close.focus();
			return;
		}
		// equal times (several saves in one minute) told apart: with seconds, and if those are equal too, a number
		const at = verTimes(j.versions);
		j.versions.forEach((v, k) => { v.when = at[k]; });
		for (const v of j.versions) {
			const b = el('button', { type: 'button', cls: 'ver' + (v.current ? ' sel' : ''), 'aria-pressed': String(!!v.current), 'data-rev': v.rev },
				el('b', { text: v.when }), el('div', { cls: 'm', text: [v.current ? L.histCurrent : '', agoText(v.time * 1000), v.label || '', kb(v.size)].filter(Boolean).join(' · ') }));
			b.addEventListener('click', () => showVersion(n, v, b));
			lst.append(b);
		}
		if (j.versions.length <= 1) lst.append(el('div', { cls: 'pad', text: L.histNone }));
		lst.append(el('div', { cls: 'pad', text: L.histAbout }));
		(lst.querySelector('.ver:not(.sel)') || lst.querySelector('.ver') || close).focus();
	}
	const dateS = ms => new Date(ms).toLocaleString(loc, { dateStyle: 'medium', timeStyle: 'medium' });
	/** The versions' times as shown: minutes; seconds where two share a minute; "#n" where they share a second too. */
	function verTimes(vs) {
		const count = f => { const c = new Map(); for (const v of vs) { const k = f(v); c.set(k, (c.get(k) || 0) + 1); } return c; };
		const byMin = count(v => date(v.time * 1000)), bySec = count(v => dateS(v.time * 1000));
		const seen = new Map();
		return vs.map(v => {
			const m = date(v.time * 1000), sec = dateS(v.time * 1000);
			if (byMin.get(m) < 2) return m;
			if (bySec.get(sec) < 2) return sec;
			const k = (seen.get(sec) || 0) + 1; seen.set(sec, k);
			return sec + ' · #' + k;
		});
	}
	const rtf = (() => { try { return new Intl.RelativeTimeFormat(lang, { numeric: 'auto' }); } catch { return null; } })();
	/** "vor 2 Minuten" for the last day, else nothing (the date says it). */
	function agoText(ms) {
		const s = Math.round((ms - Date.now()) / 1000);
		if (!rtf || s > 60 || s < -86400) return '';
		return Math.abs(s) < 60 ? rtf.format(Math.round(s), 'second') : Math.abs(s) < 3600 ? rtf.format(Math.round(s / 60), 'minute') : rtf.format(Math.round(s / 3600), 'hour');
	}
	const TZ = (() => { try { return Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch { return ''; } })();
	function closeHistory(n) {
		if (dlgEl) return;
		if (histBack) { histBack = false; readFor = null; }
		openNote(n);
		$('history-btn')?.focus();
	}
	async function showVersion(n, v, btn) {
		const main = $('rmain');
		if (!main) return;
		for (const b of document.querySelectorAll('#hist .ver')) { const on = b === btn; b.classList.toggle('sel', on); b.setAttribute('aria-pressed', String(on)); }
		const frame = main.querySelector(':scope > iframe');
		$('vcmp')?.remove();
		// while an earlier version is shown, "Edit" (of the current note) is out of the way (critic)
		const eb = $('edit-note')?.closest('.hw') || $('edit-note'); // the button together with its (i)
		if (eb) eb.style.display = v.current ? '' : 'none'; // (not `hidden`: .btn sets display)
		if (v.current) { if (frame) frame.hidden = false; return; }
		if (frame) frame.hidden = true;
		const box = el('div', { id: 'vcmp' }, el('div', { cls: 'vbody', role: 'status', text: L.histLoading }));
		main.append(box);
		const { status, j } = await getJson(base + 'api/note/' + n.id + '/versions/' + encodeURIComponent(v.rev) + (TZ ? '?tz=' + encodeURIComponent(TZ) : ''));
		if (!box.isConnected || btn.getAttribute('aria-pressed') !== 'true') return;
		box.textContent = '';
		if (status !== 200 || typeof j.body !== 'string' || typeof j.current?.body !== 'string') {
			box.append(el('div', { cls: 'vbody', role: 'alert', text: status === 403 ? (REASON[j.reason] || fmt(L.error, 'HTTP 403')) : fmt(L.error, status ? 'HTTP ' + status : L.eNet) }));
			return;
		}
		const when = v.when || date(v.time * 1000);
		const live = $('hist-live');
		if (live) live.textContent = fmt(L.histShown, when);
		if (matchMedia('(max-width: 760px)').matches) box.scrollIntoView({ block: 'start' });
		const canRestore = EDIT && !n.enc && j.markup === 1;
		const bRestore = canRestore ? el('button', { type: 'button', cls: 'btn pri', id: 'hist-restore' }, icon('restore'), el('span', { text: L.histRestore })) : null;
		bRestore?.addEventListener('click', () => restoreDialog(n, v, j, bRestore));
		const bChanges = el('button', { type: 'button', cls: 'btn', id: 'hist-changes', 'aria-pressed': 'true', text: L.histChanges });
		const bWhole = el('button', { type: 'button', cls: 'btn', id: 'hist-whole', 'aria-pressed': 'false', text: L.histWhole });
		const bMd = el('button', { type: 'button', cls: 'btn', id: 'hist-md', 'aria-pressed': 'false', title: L.histMdT, text: L.histMd });
		const body = el('div', { cls: 'vbody' });
		const why = !canRestore ? el('span', { id: 'hist-why', cls: 'vnote', text: !EDIT ? L.histNoEdit : j.markup !== 1 ? L.histHtml : '' }) : null;
		box.append(el('div', { cls: 'vhead' }, el('div', { cls: 'm', text: fmt(L.histCompare, when) }),
			el('div', { cls: 'btns' }, bRestore, el('span', { cls: 'seg', role: 'group', 'aria-label': L.histShow }, bChanges, bWhole, bMd), why)), body);
		// mode: 'changes' (formatted, the server marks added and removed parts), 'whole' (the version as a note), 'md' (lines)
		const show = mode => {
			for (const [b, m] of [[bChanges, 'changes'], [bWhole, 'whole'], [bMd, 'md']]) b.setAttribute('aria-pressed', String(mode === m));
			body.textContent = '';
			body.hidden = false;
			box.querySelector(':scope > iframe')?.remove();
			box.querySelector(':scope > .leg')?.remove();
			if (mode !== 'md') {
				body.hidden = true;
				if (mode === 'changes') box.append(el('div', { cls: 'leg vleg' }, el('span', { cls: 'la', text: L.histAdded }), el('span', { cls: 'ld', text: L.histRemoved })));
				box.append(el('iframe', { title: fmt(mode === 'changes' ? L.histChangesOf : L.histCompare, when), referrerpolicy: 'no-referrer', id: mode === 'changes' ? 'hist-fdiff' : null,
					sandbox: 'allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-modals',
					src: base + 'note/' + n.id + '?version=' + encodeURIComponent(v.rev) + (mode === 'changes' ? '&diff=1' : '') }));
				applyView(); // the account's view settings, as for the note
				return;
			}
			const d = lineDiff(j.body.split('\n'), j.current.body.split('\n'));
			if (d === null) { body.append(el('p', { cls: 'vnote', text: L.histBig })); show('whole'); return; }
			body.append(el('div', { cls: 'leg' }, el('span', { cls: 'la', text: L.histAdded }), el('span', { cls: 'ld', text: L.histRemoved })),
				el('p', { cls: 'vnote', style: null, text: j.title === j.current.title ? L.histTitleSame : fmt(L.histTitleWas, j.title || L.untitled) }));
			if (!d.some(x => x[0] !== 's')) body.append(el('p', { text: L.histSame }));
			else body.append(diffView(d));
			body.append(el('p', { cls: 'vnote', text: L.histTextOnly }));
		};
		bChanges.addEventListener('click', () => show('changes'));
		bWhole.addEventListener('click', () => show('whole'));
		bMd.addEventListener('click', () => show('md'));
		show('changes');
	}
	/**
	 * Line diff of the text then (a) and now (b): [['s'|'d'|'a', line], …] (s same, d only then = removed since,
	 * a only now = added since). Common start and end first; the rest by the longest common subsequence, at most
	 * 2 000 000 cells (else null: too long to compare).
	 */
	function lineDiff(a, b) {
		let i = 0, ea = a.length, eb = b.length;
		while (i < ea && i < eb && a[i] === b[i]) i++;
		while (ea > i && eb > i && a[ea - 1] === b[eb - 1]) { ea--; eb--; }
		const x = a.slice(i, ea), y = b.slice(i, eb), n = x.length, m = y.length;
		if (n * m > 2000000) return null;
		const w = m + 1, t = new Uint32Array((n + 1) * w);
		for (let p = n - 1; p >= 0; p--) for (let q = m - 1; q >= 0; q--) t[p * w + q] = x[p] === y[q] ? t[(p + 1) * w + q + 1] + 1 : Math.max(t[(p + 1) * w + q], t[p * w + q + 1]);
		const out = a.slice(0, i).map(l => ['s', l]);
		let p = 0, q = 0;
		while (p < n || q < m) {
			if (p < n && q < m && x[p] === y[q]) { out.push(['s', x[p]]); p++; q++; }
			else if (q < m && (p >= n || t[p * w + q + 1] >= t[(p + 1) * w + q])) out.push(['a', y[q++]]);
			else out.push(['d', x[p++]]);
		}
		for (const l of a.slice(ea)) out.push(['s', l]);
		return out;
	}
	// Long unchanged runs shortened to 3 lines before and after (a line "⋯ n unchanged lines").
	function diffView(d) {
		const box = el('div', { cls: 'diff', id: 'hist-diff', role: 'region', 'aria-label': L.histDiff });
		const sr = { a: L.histAdded.replace(/^\S+\s*/, ''), d: L.histRemoved.replace(/^\S+\s*/, '') };
		for (let k = 0; k < d.length;) {
			if (d[k][0] !== 's') { box.append(el('div', { cls: d[k][0], title: sr[d[k][0]] }, el('span', { cls: 'vh', text: sr[d[k][0]] + ': ' }), d[k][1])); k++; continue; }
			let e = k;
			while (e < d.length && d[e][0] === 's') e++;
			const run = d.slice(k, e), head = k === 0 ? 0 : 3, tail = e === d.length ? 0 : 3;
			if (run.length > head + tail + 2) {
				for (const r of run.slice(0, head)) box.append(el('div', { cls: 's', text: r[1] }));
				box.append(el('div', { cls: 'gap', text: fmt(L.histGap, run.length - head - tail) }));
				for (const r of run.slice(run.length - tail)) box.append(el('div', { cls: 's', text: r[1] }));
			} else for (const r of run) box.append(el('div', { cls: 's', text: r[1] }));
			k = e;
		}
		return box;
	}
	/** Mockup vh4: restore asks first; Escape / Cancel = nothing; focus stays in the dialog and goes back after. */
	function restoreDialog(n, v, j, opener) {
		closeDialog();
		const when = v.when || date(v.time * 1000);
		// B17 (mockup): two choices, "In diese Notiz übernehmen" first and chosen (the server's conditional write: the
		// version is written as the newest one, the current one stays in the history; changed elsewhere meanwhile: a copy
		// instead), or "Als neue Notiz" (a copy in the same notebook)
		const opt = (v, label, hint) => {
			const r = el('input', { type: 'radio', name: 'hist-how', id: 'hist-' + v, value: v, 'aria-describedby': 'hist-' + v + '-d' });
			return el('label', { cls: 'opt', for: 'hist-' + v }, r, el('span', {}, el('b', { text: label }), el('small', { id: 'hist-' + v + '-d', text: hint })));
		};
		const oInto = opt('into', L.histInto, L.histIntoT), oNew = opt('asnote', L.histNew, fmt(L.histNewT, j.copyTitle || ''));
		const rInto = oInto.querySelector('input'), cb = oNew.querySelector('input');
		rInto.checked = true;
		const err = el('div', { cls: 'err', id: 'hist-err', role: 'alert', hidden: 'hidden' });
		const okText = el('span', { text: L.histDoRestore });
		const bOk = el('button', { type: 'button', cls: 'btn pri', id: 'hist-do' }, icon('restore'), okText);
		const sync = () => { okText.textContent = cb.checked ? L.histDoCopy : L.histDoRestore; oInto.classList.toggle('on', rInto.checked); oNew.classList.toggle('on', cb.checked); };
		rInto.addEventListener('change', sync); cb.addEventListener('change', sync);
		const bCancel = el('button', { type: 'button', cls: 'btn', id: 'hist-cancel', text: L.eCancel });
		const box = el('div', { cls: 'dlg', id: 'restore-dlg', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'hist-dt', 'aria-describedby': 'hist-db' },
			el('h2', { id: 'hist-dt', text: fmt(L.histRestoreT, when) }),
			el('div', { cls: 'bd' },
				el('div', { cls: 'opts', role: 'radiogroup', 'aria-labelledby': 'hist-dt' }, oInto, oNew),
				el('p', { cls: 'info', id: 'hist-db' }, icon('hist'), el('span', { text: L.histInfo })), err),
			el('div', { cls: 'ft' }, el('span', { cls: 'sp' }), bCancel, bOk));
		sync();
		const ov = el('div', { cls: 'ov' }, box);
		dlgEl = ov;
		const done = () => { closeDialog(); if (opener.isConnected) opener.focus(); };
		const trap = e => {
			if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (!bOk.disabled) done(); return; }
			if (e.key !== 'Tab') return;
			const fs = [cb.checked ? cb : rInto, bCancel, bOk], k = fs.indexOf(document.activeElement);
			e.preventDefault(); fs[(k + (e.shiftKey ? fs.length - 1 : 1)) % fs.length].focus();
		};
		box.addEventListener('keydown', trap);
		ov.addEventListener('click', e => { if (e.target === ov && !bOk.disabled) done(); });
		bCancel.addEventListener('click', done);
		bOk.addEventListener('click', async () => {
			bOk.disabled = true; bCancel.disabled = true; cb.disabled = true; rInto.disabled = true;
			const copy = cb.checked;
			let r;
			try {
				const res = await fetch(base + 'api/note/' + n.id + '/restore', {
					method: 'POST', cache: 'no-store', credentials: 'same-origin', body: JSON.stringify(copy ? { rev: v.rev, copy, tz: TZ } : { rev: v.rev, ver: j.current.ver, copy, tz: TZ }),
					headers: { 'X-Note4ALL': '1', requesttoken: token, 'Content-Type': 'application/json' },
				});
				r = { status: res.status, j: await res.json().catch(() => ({})) };
			} catch { r = { status: 0, j: {} }; }
			const copyId = ID.test(r.j.copyId || '') ? r.j.copyId : null;
			const back = () => { if (histBack) { histBack = false; readFor = null; } }; // B16: into the editor again, as before the history
			if (r.status === 200 && r.j.ok === true) {
				back();
				closeDialog(); toast(L.histRestored); showList(3); openNote(n); $('history-btn')?.focus(); return;
			}
			if ((r.status === 200 && r.j.copied === true || r.status === 409 && r.j.conflict === true) && copyId) {
				fresh.add(copyId); loadTree().catch(() => {}); showList(3);
				closeDialog(); toast(fmt(r.status === 409 ? L.histConflict : L.histCopied, String(r.j.copyTitle || '')), { label: L.mOpen, run: () => { location.hash = '#note=' + copyId; } });
				if (r.status === 409) { back(); openNote(n); $('history-btn')?.focus(); } else if (opener.isConnected) opener.focus();
				return;
			}
			bOk.disabled = false; bCancel.disabled = false; cb.disabled = false; rInto.disabled = false;
			err.textContent = r.status === 423 ? L.eBusyB : r.status === 429 ? L.eLimitT : r.status === 403 ? (REASON[r.j.reason] || (r.j.reason === 'off' ? L.histOff : fmt(L.error, 'HTTP 403')))
				: r.status === 404 ? L.rGone : fmt(L.error, r.status ? 'HTTP ' + r.status : L.eNet);
			err.hidden = false;
			bOk.focus();
		});
		document.body.append(ov);
		bOk.focus();
	}
	function copyLink() {
		const u = location.origin + location.pathname + '#note=' + selected;
		navigator.clipboard?.writeText(u).then(() => { const b = $('copy-link'); if (b) b.textContent = L.copied; }, () => {});
	}
	/** changed: the address changed while the page is open (a link in a note, the address bar). */
	function fromHash(changed = false) {
		const first = !hashRead;
		hashRead = true;
		const fm = /^#folder=([0-9a-f]{32})$/.exec(location.hash), vm = /^#view=([a-z]+)$/.exec(location.hash);
		// an address typed or a link while editing: save or ask first, as the back button does
		const go = f => { if (changed && ed) leaveEdit().then(ok => { if (ok) { if (ed) closeEditor(); f(); } }); else f(); };
		if (fm) { if ((first || view.kind !== 'folder' || view.id !== fm[1]) && F.has(fm[1])) go(() => goFolder(fm[1])); return; }
		if (vm) { if (VIEWS.includes(vm[1]) && (first || view.kind !== 'view' || view.view !== vm[1])) go(() => goView(vm[1])); return; }
		const m = /^#note=([0-9a-f]{32})$/.exec(location.hash);
		if (!m || (m[1] === selected && !graphView)) return; // the network view open: its note again
		const id = m[1];
		// A5: the note's list entry first (title, notebook, encrypted …); without it (not in the index yet) only the id
		api('notes', { note: id }, { col: 'note' }).catch(e => (superseded(e) ? null : {})).then(r => {
			if (!r || location.hash !== '#note=' + id || (selected === id && !graphView)) return; // !r: a newer lookup answers
			const n = (r.notes || []).concat(r.hidden || []).find(x => x.id === id) || { id, title: '', updated: 0 };
			openNote(n, null, 'user');
			if (changed) listFor(n);
			else if (first && F.has(n.folder) && view.kind === 'view' && view.view === 'all') { // B39: a reload shows the note's notebook
				view = { kind: 'folder', id: n.folder };
				for (let p = F.get(n.folder)?.parent, seen = new Set([n.folder]); p && !seen.has(p) && seen.size < 100; p = F.get(p)?.parent) { seen.add(p); open.add(p); }
				renderTree(); showList();
			}
		});
	}
	// A note opened by its address (0.5 m7): column 2 is drawn again (new notes, titles, counts); if the note is not
	// in it (another search, another notebook), it shows the note's notebook with the note selected.
	function listFor(n) {
		if (sharedOpen || !ID.test(n.id || '')) return;
		if (document.querySelector(`#list .row[data-note="${n.id}"]`) || !F.has(n.folder)) { showList(); return; }
		view = { kind: 'folder', id: n.folder }; query = ''; $('q').value = ''; filter = { inc: [], exc: [], mode: 'all' };
		for (let p = F.get(n.folder)?.parent, seen = new Set([n.folder]); p && !seen.has(p) && seen.size < 100; p = F.get(p)?.parent) { seen.add(p); open.add(p); }
		renderTree(); showList();
	}
	function fail(e) {
		if (superseded(e)) return; // a newer tree was asked for
		const t = $('tree');
		t.textContent = '';
		const again = el('button', { type: 'button', cls: 'btn retry', text: L.retry, on: () => { t.textContent = ''; loadTree().catch(fail); } });
		t.append(el('div', { cls: 'empty', role: 'alert' }, fmt(L.error, e.message), ' ', again));
	}

	// ---- Context menus (own menu only on notebooks, notes and tags; read-only actions) ----
	let menuEl = null, menuBtn = null;
	function closeMenu() { menuEl?.remove(); menuEl = null; menuBtn?.setAttribute('aria-expanded', 'false'); menuBtn = null; }
	/** items: {label, run, disabled, hint (grey, right), cls ('red'), icon} | '-' | null; opener: the button it belongs to. */
	function menu(e, items, opener) {
		closeMenu();
		const back = opener || document.activeElement;
		const m = el('div', { cls: 'cmenu', role: 'menu', 'aria-label': opener?.getAttribute('aria-label') || opener?.textContent || null });
		let sep = false;
		for (const it of items) {
			if (!it) continue;
			if (it === '-') { sep = m.childNodes.length > 0; continue; }
			if (sep) { m.append(el('div', { cls: 'sep', role: 'separator' })); sep = false; }
			const b = el('button', { type: 'button', role: it.checked === undefined ? 'menuitem' : 'menuitemradio', 'aria-checked': it.checked === undefined ? null : String(!!it.checked), cls: it.cls, disabled: it.disabled ? 'disabled' : null },
				it.icon ? icon(it.icon) : null, it.hint ? el('span', { text: it.label }) : it.label, it.hint ? el('span', { cls: 'k', text: it.hint }) : null);
			b.addEventListener('click', () => { closeMenu(); back?.focus?.(); it.run(); });
			m.append(b);
		}
		m.addEventListener('keydown', ev => {
			const bs = [...m.querySelectorAll('button:not([disabled])')];
			const i = bs.indexOf(document.activeElement);
			if (ev.key === 'ArrowDown') { ev.preventDefault(); bs[(i + 1) % bs.length]?.focus(); }
			else if (ev.key === 'ArrowUp') { ev.preventDefault(); bs[(i - 1 + bs.length) % bs.length]?.focus(); }
			else if (ev.key === 'Home') { ev.preventDefault(); bs[0]?.focus(); }
			else if (ev.key === 'End') { ev.preventDefault(); bs[bs.length - 1]?.focus(); }
			else if (ev.key === 'Escape' || ev.key === 'Tab') { ev.preventDefault(); closeMenu(); back?.focus?.(); }
		});
		document.body.append(m);
		// Position: at the pointer, or below the focused element (keyboard); always inside the window.
		let x = e.clientX, y = e.clientY;
		if (opener) { const r = opener.getBoundingClientRect(); x = r.left; y = r.bottom + 2; opener.setAttribute('aria-expanded', 'true'); }
		else if (!x && !y) { const r = (e.target.closest?.('.node,.row,.tag') || e.target).getBoundingClientRect(); x = r.left + 16; y = r.bottom; }
		const w = m.offsetWidth, h = m.offsetHeight;
		m.style.left = Math.max(4, Math.min(x, innerWidth - w - 4)) + 'px';
		m.style.top = Math.max(4, Math.min(y, innerHeight - h - 4)) + 'px';
		menuEl = m;
		menuBtn = opener || null;
		m.querySelector('button:not([disabled])')?.focus();
	}
	document.addEventListener('pointerdown', e => { if (menuEl && !menuEl.contains(e.target)) closeMenu(); });
	window.addEventListener('blur', closeMenu);
	window.addEventListener('resize', closeMenu);

	function folderMenu(f, e, opener) {
		const below = (T.hidden || []).filter(h => h.root && isBelow(h.id, f.id));
		menu(e, [
			EDIT && !f.enc ? { label: L.rnMenu, hint: 'F2', run: () => renameDialog(f) } : null,
			EDIT && !f.enc ? '-' : null,
			f.isHidden ? { label: L.unhide, run: () => unhideFolders([f.id]) } : { label: L.hide, run: () => hideFolders([f.id]) },
			{ label: L.unhideSub, disabled: !below.length, run: () => unhideFolders(below.map(h => h.id)) },
			{ label: L.unhideAll, disabled: !hiddenIds.length, run: () => unhideFolders(hiddenIds) },
			'-',
			shareItem('folder', f.id, folderTitle(f), { enc: f.enc, hidden: f.isHidden }),
			f.enc || f.isHidden ? null : { label: G.mindMenu, run: () => openGraph(null, { folder: f.id, mode: 'mind' }) },
			EDIT ? '-' : null,
			EDIT ? { label: L.wNewSubDots, run: () => newFolderDialog(f.id) } : null,
			EDIT ? { label: L.mvMenu, run: () => moveDialog('folder', f.id, folderTitle(f), f.parent || '') } : null,
			EDIT ? { label: L.trMenu, cls: 'red', run: () => trashFolderDialog(f) } : null,
			'-', ...NAV.folderItems(f),
		], opener);
	}
	function isBelow(id, ancestor) {
		for (let p = F.get(id)?.parent, n = 0; p && n < 100; p = F.get(p)?.parent, n++) if (p === ancestor) return true;
		return false;
	}
	function noteMenu(n, e) {
		menu(e, [
			{ label: L.mOpen, run: () => openNote(n, null, 'user') },
			{ label: L.open, run: () => { location.href = joplinUrl(n.id); } },
			n.enc ? null : { label: L.copy, run: () => { selected = n.id; copyLink(); } },
			'-',
			{ label: L.mShowIn, disabled: !F.has(n.folder), run: () => { goFolder(n.folder, n.id); } },
			{ label: L.mByTags, disabled: !n.tags?.length, run: () => setFilter({ inc: [...n.tags], exc: [], mode: 'all' }) },
			'-',
			{ label: L.mPrint, run: () => printNote(n) },
			hiddenNoteIds.includes(n.id)
				? { label: L.mUnhideNote, run: () => changeHidden('unhide', 'hiddenNotes', [n.id]) }
				: { label: L.mHideNote, run: () => changeHidden('hide', 'hiddenNotes', [n.id]) },
			EDIT ? { label: L.mvMenu, run: () => moveDialog('note', n.id, n.enc ? L.encrypted : (n.title || L.untitled), n.folder) } : null,
			shareItem('note', n.id, n.title || L.untitled, { enc: n.enc, note: true, hidden: hiddenNoteIds.includes(n.id) }),
			'-', ...NAV.noteItems(n),
			EDIT ? '-' : null,
			EDIT ? { label: L.trMenu, cls: 'red', run: () => trashNoteDialog(n) } : null,
		]);
	}
	function tagMenu(id, e) {
		menu(e, [
			{ label: L.mFilter, run: () => addTag(id) },
			{ label: L.mExclude, run: () => setFilter({ ...filter, inc: filter.inc.filter(x => x !== id), exc: [...new Set([...filter.exc, id])] }) },
			{ label: L.mOnly, run: () => setFilter({ inc: [id], exc: [], mode: 'all' }) },
			'-',
			{ label: L.clear, disabled: !filter.inc.length && !filter.exc.length, run: () => setFilter({ inc: [], exc: [], mode: 'all' }) },
			hiddenTagIds.includes(id)
				? { label: L.mUnhideTag, run: () => changeHidden('unhide', 'hiddenTags', [id]) }
				: { label: L.mHideTag, run: () => changeHidden('hide', 'hiddenTags', [id]) },
			shareItem('tag', id, tagsById.get(id)?.title || '', { enc: tagsById.get(id)?.enc, hidden: hiddenTagIds.includes(id) }),
		]);
	}
	function printNote(n) {
		readFor = n.id; // B16: printing is from the reading view; it stays (the editor does not replace the frame)
		if (selected !== n.id) openNote(n, null, 'read');
		const fr = document.querySelector('#reader iframe');
		const go = () => { try { fr.contentWindow.print(); } catch (err) { fail(err); } };
		if (fr.contentDocument?.readyState === 'complete' && fr.contentDocument.querySelector('article')) go();
		else fr.addEventListener('load', go, { once: true });
	}

	// ---- Share by link (0.3): marks, menu items, dialog, overview "Shared" ----
	// Only the owner's API (api/shares); every text from the server goes in through textContent/attributes.
	const SVG = 'http://www.w3.org/2000/svg';
	function icon(name, cls = '') {
		const s = document.createElementNS(SVG, 'svg');
		s.setAttribute('class', 'ic' + (cls ? ' ' + cls : ''));
		s.setAttribute('aria-hidden', 'true');
		const u = document.createElementNS(SVG, 'use');
		u.setAttribute('href', '#i-' + name);
		s.append(u);
		return s;
	}
	const shareApi = async (sub = '', body) => {
		const opt = { cache: 'no-store', credentials: 'same-origin', headers: { 'X-Note4ALL': '1' } };
		if (body !== undefined) {
			opt.method = 'POST'; opt.body = JSON.stringify(body);
			Object.assign(opt.headers, { requesttoken: token, 'Content-Type': 'application/json' });
		}
		const r = await fetch(base + 'api/shares' + sub, opt);
		const j = await r.json().catch(() => null);
		if (!r.ok) { const e = new Error(j?.error || 'HTTP ' + r.status); e.code = j?.error || ''; throw e; }
		return j;
	};
	const now = () => Date.now() / 1000;
	const isExpired = s => s.expired || s.expires <= now();
	const soon = s => s.expires - now() < 2 * 86400;
	const activeShares = () => SH.shares.filter(s => s.active && !isExpired(s)).length;
	async function loadShares() {
		const r = await shareApi('');
		SH = { allowed: !!r.allowed, blocked: r.blocked || '', settings: r.settings || {}, shares: Array.isArray(r.shares) ? r.shares : [] };
	}
	// The link of an item that has not expired (an active one first).
	function shareFor(kind, id) {
		const l = SH.shares.filter(s => s.kind === kind && s.item === id && !isExpired(s));
		return l.find(s => s.active) || l[0] || null;
	}
	function shareMark(s) {
		if (!s) return null;
		const t = s.reason === 'reshare' ? L.stReshare : s.reason === 'password' ? L.stPw : s.active ? fmt(L.markShared, day(s.expires * 1000)) : L.markOff;
		return el('span', { cls: 'shm' + (!s.active || s.reason ? ' off' : soon(s) ? ' soon' : ''), role: 'img', title: t, 'aria-label': t, 'data-share': String(s.id) }, icon('people'));
	}
	// Marks in the tree, the list and the note's head after a change (no new request for the notes).
	function refreshMarks() {
		if (F.size || T.all !== undefined) renderTree();
		for (const r of document.querySelectorAll('#list .row[data-note]')) {
			const t = r.querySelector('.t');
			if (!t) continue;
			t.querySelector('.shm')?.remove();
			const m = shareMark(shareFor('note', r.dataset.note));
			if (m) t.firstChild ? t.firstChild.after(m) : t.append(m);
		}
		for (const b of document.querySelectorAll('#list .row.sub button[data-sub]')) {
			const t = b.querySelector('.t');
			t?.querySelector('.shm')?.remove();
			const m = shareMark(shareFor('folder', b.dataset.sub));
			if (t && m) t.append(m);
		}
		shareBar();
		if (sharedOpen) renderShared();
	}
	function shareBar() {
		const bar = $('share-bar');
		if (!bar || !current) return;
		bar.textContent = '';
		const s = shareFor('note', current.id);
		if (!s) return;
		const parts = [fmt(L.pill, day(s.expires * 1000))];
		if (s.password) parts.push(L.pillPw);
		parts.push(s.hits === 1 ? L.pillHit1 : fmt(L.pillHits, s.hits));
		if (!s.active) parts.push(L.pillOff);
		if (s.reason === 'password') parts.push(L.stPw);
		if (s.reason === 'reshare') parts.push(L.stReshare);
		bar.append(el('span', { cls: 'pill' + (!s.active || s.reason ? ' off' : soon(s) ? ' soon' : ''), id: 'share-pill' }, icon('people'), el('span', { text: parts.join(' · ') })),
			el('button', { type: 'button', cls: 'btn', id: 'share-manage', on: () => shareDialog({ kind: 'note', item: current.id, name: current.title || L.untitled, share: s }) },
				icon('share'), L.shManage));
	}
	function shareItem(kind, id, name, o) {
		const s = shareFor(kind, id);
		if (s) return { label: L.mManage, run: () => shareDialog({ kind, item: id, name, share: s }) };
		const why = o.enc ? (o.note ? L.mShareEnc : L.mShareEncItem) : o.hidden ? L.mShareHidden : !SH.allowed ? L.mShareOff : SH.blocked === 'reshare' ? L.mShareReshare
			: kind === 'folder' && !SH.settings.folders ? L.mShareNoFolders : kind === 'tag' && !SH.settings.tags ? L.mShareNoTags : null;
		return why ? { label: why, disabled: true } : { label: L.mShare, run: () => shareDialog({ kind, item: id, name }) };
	}
	let toastTimer = null, toastUndo = null, toastWait = 0;
	const MAC = /Mac|iPhone|iPad/.test(navigator.platform || '');
	const hideToast = () => { clearTimeout(toastTimer); toastUndo = null; const t = $('toast'); if (t) t.hidden = true; };
	const toastLater = () => { clearTimeout(toastTimer); toastTimer = setTimeout(hideToast, toastWait); };
	/** act: {label, run, undo} = a button in the message ("Rückgängig", "Öffnen"); then it stays 10 s, and longer while
	 * the pointer or the focus is on it. undo: Ctrl+Z (⌘Z) runs it while the message is shown (named in the message). */
	function toast(text, act) {
		let t = $('toast');
		if (!t) {
			t = el('div', { id: 'toast', role: 'status' });
			const stay = () => clearTimeout(toastTimer);
			const go = () => { if (!t.hidden && !t.matches(':hover') && !t.contains(document.activeElement)) toastLater(); };
			t.addEventListener('mouseenter', stay);
			t.addEventListener('focusin', stay);
			t.addEventListener('mouseleave', go);
			t.addEventListener('focusout', () => setTimeout(go, 0));
			document.body.append(t);
		}
		t.textContent = '';
		toastUndo = null;
		t.append(el('span', { text: act?.undo ? text + ' · ' + fmt(L.undoKey, MAC ? '⌘Z' : L.ctrlZ) : text }));
		if (act) {
			const run = () => { hideToast(); act.run(); };
			const b = el('button', { type: 'button', text: act.label });
			b.addEventListener('click', run);
			t.append(b);
			if (act.undo) toastUndo = run;
		}
		t.hidden = false;
		toastWait = act ? 10000 : 2500;
		toastLater();
	}
	document.addEventListener('keydown', e => {
		if (!toastUndo || e.key.toLowerCase() !== 'z' || !(MAC ? e.metaKey : e.ctrlKey) || e.shiftKey || e.altKey || dlgEl || menuEl) return;
		const a = document.activeElement;
		if (a && (a.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName))) return; // the field's own undo
		if (a?.closest?.('#reader .edit')) return; // in the editor (its buttons too) Ctrl+Z is about the text, never a move or trash
		e.preventDefault();
		toastUndo();
	});
	const errText = e => ({ days: fmt(L.errDays, SH.settings.maxDays ?? 90), password: L.errPassword, 'not-allowed': L.errNotAllowed, reshare: L.shWhyReshare, item: L.errItem,
		limit: L.errLimit, renew: L.errRenew, 'not-found': L.errNotFound })[e.code] || fmt(L.error, e.message);
	const kindName = k => ({ note: L.kNote, folder: L.kFolder, tag: L.kTag })[k];
	async function writeClip(text, field) {
		try { await navigator.clipboard.writeText(text); toast(L.copied); } catch { field?.focus(); field?.select(); toast(L.tCopyManual); }
	}
	// Copies a link (owner only, POST): the URL, or an error with code 'renew' when it cannot be decrypted any more.
	const linkOf = async s => (await shareApi('/' + s.id + '/copy', {})).url;
	async function afterChange() { await loadShares().catch(() => {}); refreshMarks(); }
	function makePassword() {
		const a = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789', b = new Uint32Array(18);
		crypto.getRandomValues(b);
		return [...b].map(x => a[x % a.length]).join('');
	}
	// Two clicks for revoking: the first asks, the second (within 4 s) revokes.
	function confirmButton(b, label, run) {
		let armed = false, t = null;
		b.addEventListener('click', () => {
			if (!armed) {
				armed = true; b.lastChild.textContent = L.shSure;
				t = setTimeout(() => { armed = false; b.lastChild.textContent = label; }, 4000);
				return;
			}
			clearTimeout(t); run();
		});
	}

	let dlgEl = null;
	function closeDialog() { dlgEl?.remove(); dlgEl = null; document.removeEventListener('keydown', dlgKey); }
	function dlgKey(e) { if (e.key === 'Escape') { e.preventDefault(); closeDialog(); } }
	async function shareDialog(o) {
		closeDialog();
		closeMenu();
		if (o.share) { await loadShares().catch(() => {}); o.share = SH.shares.find(s => s.id === o.share.id) || o.share; }
		const st = SH.settings, max = st.maxDays || 90;
		let s = o.share || null;
		const err = el('div', { cls: 'err', id: 'sh-err', role: 'alert', hidden: 'hidden' });
		const showErr = e => { err.textContent = errText(e); err.hidden = false; };
		const title = el('h2', { id: 'sh-title' });
		const bd = el('div', { cls: 'bd' });
		const ft = el('div', { cls: 'ft' });
		const box = el('div', { cls: 'dlg', id: 'share-dlg', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'sh-title' }, el('div', { cls: 'dh' }, title, helpButton('share')), bd, ft);
		const ov = el('div', { cls: 'ov' }, box);
		ov.addEventListener('click', e => { if (e.target === ov) closeDialog(); });
		// sub-notebooks and the preview's counts (notebook); fixed once the link exists
		let sub = null, preview = null;
		const subCount = o.kind === 'folder' ? (kids.get(o.item) || []).length : 0;
		const loadPreview = async () => {
			if (!preview) return;
			try {
				const p = await shareApi('/preview?' + new URLSearchParams({ kind: o.kind, item: o.item, sub: sub?.checked ? '1' : '0' }));
				preview.textContent = fmt(L.shPreview, p.notes, p.encrypted, p.hidden);
			} catch (e) { preview.textContent = errText(e); }
		};
		if (o.kind === 'folder') {
			sub = el('input', { type: 'checkbox', id: 'sh-sub' });
			sub.addEventListener('change', loadPreview);
			preview = el('div', { cls: 'info', id: 'sh-preview', role: 'status' });
			bd.append(el('div', {}, el('div', {}, sub, ' ', el('label', { for: 'sh-sub', text: fmt(L.shSub, subCount) })), preview));
		}
		bd.append(el('div', { cls: 'info', id: 'sh-not' }, el('b', { text: L.shNotLabel }), ' ', L.shNot));
		if (o.kind === 'tag') bd.append(el('div', { cls: 'warn', id: 'sh-tag', text: fmt(L.shTag, o.name) }));
		// expiry
		const daysIn = el('input', { type: 'number', id: 'sh-days', min: '1', max: String(max), step: '1', 'aria-label': L.shExpires });
		const until = el('b', { id: 'sh-until' });
		const upd = () => { const d = parseInt(daysIn.value, 10); until.textContent = d > 0 ? day(Date.now() + d * 86400e3) : ''; };
		let daysDirty = false;
		daysIn.addEventListener('input', () => { daysDirty = true; upd(); });
		bd.append(el('div', {}, el('label', { cls: 'lbl', for: 'sh-days', text: L.shExpires }), daysIn, ' ', L.shDays, ' → ', until,
			el('div', { cls: 'hint', text: fmt(L.shDaysHint, st.defaultDays ?? 14, max) })));
		// password
		const pw = el('input', { type: 'password', id: 'sh-pw', autocomplete: 'new-password', maxlength: '1024' });
		const gen = el('button', { type: 'button', cls: 'btn', id: 'sh-gen', text: L.shGen, on: () => { pw.type = 'text'; pw.value = makePassword(); } });
		const pwBox = el('div', {}, el('label', { cls: 'lbl', for: 'sh-pw', text: st.passwordRequired ? L.shPwReq : L.shPw }), pw, ' ', gen);
		let pwRemove = null;
		bd.append(pwBox);
		// display name
		const name = el('input', { type: 'checkbox', id: 'sh-name' });
		bd.append(el('div', {}, el('label', {}, name, ' ', L.shName)));
		// location and photo data of pictures (0.5): off by default
		const geo = el('button', { type: 'button', cls: 'sw', id: 'sh-geo', role: 'switch', 'aria-checked': 'false', 'aria-describedby': 'sh-geo-h', text: L.shGeo });
		geo.addEventListener('click', () => geo.setAttribute('aria-checked', String(geo.getAttribute('aria-checked') !== 'true')));
		bd.append(el('div', { cls: 'geo' }, geo, el('div', { cls: 'hint', id: 'sh-geo-h' }, el('b', { text: L.shGeoOffL }), ' ', L.shGeoOff,
			el('br'), el('b', { text: L.shGeoOnL }), ' ', L.shGeoOn, el('br'), L.shGeoScope)));
		// link, counter, active, new link (once it exists)
		const link = el('input', { type: 'text', readonly: 'readonly', id: 'sh-link', 'aria-label': L.shLink });
		const copy = el('button', { type: 'button', cls: 'btn pri', id: 'sh-copy', on: () => writeClip(link.value, link) }, icon('copy'), L.shCopy);
		const hits = el('div', { cls: 'hint', id: 'sh-hits' });
		const act = el('button', { type: 'button', cls: 'sw', id: 'sh-active', role: 'switch' });
		const renew = el('button', { type: 'button', cls: 'btn', id: 'sh-renew' }, icon('refresh'), L.shRenew);
		const linkBox = el('div', { id: 'sh-linkbox' }, el('label', { cls: 'lbl', for: 'sh-link', text: L.shLink }), el('div', { cls: 'link' }, link, copy), hits,
			el('div', { cls: 'sw2' }, act, el('span', { cls: 'sp' }), renew), el('div', { cls: 'hint', text: L.shActHint }));
		bd.append(linkBox, err);
		const revoke = el('button', { type: 'button', cls: 'btn red', id: 'sh-revoke' }, icon('trash'), el('span', { text: L.shRevoke }));
		const ok = el('button', { type: 'button', cls: 'btn pri', id: 'sh-ok' });
		ft.append(revoke, el('span', { cls: 'sp' }), el('button', { type: 'button', cls: 'btn', id: 'sh-cancel', text: L.shCancel, on: closeDialog }), ok);
		const reason = el('div', { cls: 'warn', id: 'sh-reason', role: 'status', hidden: true });
		bd.prepend(reason);
		const setAct = on => { act.setAttribute('aria-checked', String(on)); act.textContent = on ? L.shActive : L.shInactive; };
		// fills the dialog for a new or an existing link
		const fill = async url => {
			title.textContent = fmt(s ? L.shEdit : L.shNew, o.name, kindName(o.kind));
			ok.textContent = s ? L.shSave : L.shCreate;
			linkBox.hidden = !s; revoke.hidden = !s;
			if (sub && s) { sub.checked = s.withSub; sub.disabled = true; }
			daysIn.value = String(s ? Math.max(1, Math.ceil((s.expires - now()) / 86400)) : (st.defaultDays ?? 14));
			daysDirty = false; upd();
			name.checked = s ? s.showName : true;
			geo.setAttribute('aria-checked', String(!!s?.geo));
			pw.value = ''; pw.type = 'password';
			pw.placeholder = s?.password ? L.shPwKeep : '';
			pwRemove?.parentNode?.remove(); pwRemove = null;
			if (s?.password && !st.passwordRequired) {
				pwRemove = el('input', { type: 'checkbox', id: 'sh-pw-remove' });
				pwBox.append(el('div', {}, el('label', {}, pwRemove, ' ', L.shPwRemove)));
			}
			reason.hidden = !s?.reason;
			reason.textContent = s?.reason === 'reshare' ? L.shWhyReshare : s?.reason === 'password' ? L.shWhyPw : s?.reason === 'max-days' ? L.shWhyMax : '';
			if (!s) return;
			setAct(s.active);
			hits.textContent = !s.hits ? L.shHits0 : s.hits === 1 ? fmt(L.shHits1, date(s.lastAccess * 1000)) : fmt(L.shHits, s.hits, date(s.lastAccess * 1000));
			if (url) link.value = url;
			else { link.value = ''; try { link.value = await linkOf(s); } catch (e) { showErr(e); } }
		};
		act.addEventListener('click', async () => {
			err.hidden = true;
			try {
				const on = act.getAttribute('aria-checked') !== 'true';
				s = (await shareApi('/' + s.id, { active: on })).share;
				setAct(s.active); toast(s.active ? L.tActive : L.tInactive); afterChange();
			} catch (e) { showErr(e); }
		});
		renew.addEventListener('click', async () => {
			err.hidden = true;
			try { const r = await shareApi('/' + s.id + '/renew', {}); s = r.share; link.value = r.url; toast(L.tRenewed); afterChange(); } catch (e) { showErr(e); }
		});
		confirmButton(revoke, L.shRevoke, async () => {
			try { await shareApi('/' + s.id + '/revoke', {}); closeDialog(); toast(L.tRevoked); afterChange(); } catch (e) { showErr(e); }
		});
		ok.addEventListener('click', async () => {
			err.hidden = true;
			const days = parseInt(daysIn.value, 10);
			try {
				if (!s) {
					const body = { kind: o.kind, item: o.item, sub: !!sub?.checked, days: Number.isFinite(days) ? days : 0, showName: name.checked, geo: geo.getAttribute('aria-checked') === 'true' };
					if (pw.value !== '') body.password = pw.value;
					const r = await shareApi('', body);
					s = r.share;
					await fill(r.url);
					toast(L.tCreated);
					afterChange();
					return;
				}
				const body = {};
				if (daysDirty) body.days = Number.isFinite(days) ? days : 0;
				if (pw.value !== '') body.password = pw.value;
				else if (pwRemove?.checked) body.password = '';
				if (name.checked !== s.showName) body.showName = name.checked;
				if ((geo.getAttribute('aria-checked') === 'true') !== !!s.geo) body.geo = geo.getAttribute('aria-checked') === 'true';
				if (Object.keys(body).length) s = (await shareApi('/' + s.id, body)).share;
				closeDialog(); toast(L.tSaved); afterChange();
			} catch (e) { showErr(e); }
		});
		document.body.append(ov);
		dlgEl = ov;
		document.addEventListener('keydown', dlgKey);
		await fill();
		loadPreview();
		(s ? daysIn : (sub || daysIn)).focus();
	}

	// The overview "Shared": a table of the owner's links in place of columns 2 and 3.
	let showExpired = false;
	function leaveShared() {
		if (!sharedOpen) return;
		sharedOpen = false;
		root.classList.remove('shared');
		document.querySelector('#p3 .back').dataset.to = '2';
		const r = $('reader');
		r.textContent = '';
		r.append(el('div', { cls: 'empty', text: L.select }));
		current = null;
	}
	async function showShared() {
		if (ed) { const was = ed; if (!(await leaveEdit())) return; if (ed === was) closeEditor(); }
		sharedOpen = true;
		current = null;
		root.classList.add('shared');
		document.querySelector('#p3 .back').dataset.to = '1';
		await loadShares().catch(fail);
		renderTree();
		renderShared();
		level(3);
	}
	function renderShared() {
		const r = $('reader');
		r.textContent = '';
		const cb = el('input', { type: 'checkbox', id: 'sh-expired', checked: showExpired ? 'checked' : null });
		cb.addEventListener('change', () => { showExpired = cb.checked; renderShared(); });
		const box = el('div', { id: 'shared' }, el('div', { cls: 'top' }, el('h2', { text: fmt(L.ovTitle, activeShares()) }), el('span', { cls: 'hint', text: L.ovHint }),
			el('label', { cls: 'hint' }, cb, ' ', L.ovExpired)));
		if (!SH.allowed) box.append(el('div', { cls: 'warn', id: 'sh-off', text: L.ovOff }));
		else if (SH.blocked === 'reshare') box.append(el('div', { cls: 'warn', id: 'sh-reshare', text: L.shWhyReshare }));
		const list = SH.shares.filter(s => showExpired || !isExpired(s));
		if (!list.length) box.append(el('div', { cls: 'empty', text: L.ovEmpty }));
		else {
			const tb = el('tbody');
			for (const s of list) tb.append(shareRow(s));
			box.append(el('table', { cls: 'sh' }, el('thead', {}, el('tr', {}, ...[L.ovObject, L.ovType, L.ovStatus, L.ovExpires, L.ovViews].map(t => el('th', { text: t })),
				el('th', {}, el('span', { cls: 'sprite', text: L.ovActions })))), tb));
		}
		box.append(el('p', { cls: 'hint', text: L.ovExplain }));
		r.append(box);
	}
	function shareRow(s) {
		const exp = isExpired(s);
		const name = s.available ? s.title : L.unavailable;
		const hint = s.kind === 'note' ? s.folder : s.kind === 'tag' ? (s.count === 1 ? L.ovTagHint1 : fmt(L.ovTagHint, s.count)) : s.withSub ? (s.count === 1 ? L.ovSub1 : fmt(L.ovSub, s.count)) : nNotes(s.count);
		// A stricter admin setting (password now required, lower maximum expiry) tells the owner why the link stopped.
		const [stCls, stText] = exp ? ['', s.reason === 'max-days' ? L.stMax : L.stExpired] : s.reason === 'reshare' ? ['', L.stReshare] : s.reason === 'password' ? ['', L.stPw]
			: !s.available ? ['', L.stGone] : !s.active ? ['', L.stOff] : ['a', L.stActive];
		const left = Math.ceil((s.expires - now()) / 86400);
		const leftText = exp ? L.stExpired : left <= 0 ? L.ovToday : left === 1 ? L.ovTomorrow : fmt(L.ovDays, left);
		const btn = (ic, text, run, extra = {}) => el('button', { type: 'button', cls: 'btn', ...extra, on: run }, icon(ic), el('span', { text }));
		const run = f => async () => { try { await f(); } catch (e) { toast(errText(e)); } };
		const nm = s.kind === 'tag' ? s.title : name;
		const act = el('div', { cls: 'act' },
			btn('clock', L.ovEdit, () => shareDialog({ kind: s.kind, item: s.item, name: nm || L.unavailable, share: s }), { title: L.ovEditTitle }),
			btn('link', L.shCopy, run(async () => writeClip(await linkOf(s)))),
			btn('pause', s.active ? L.ovDeactivate : L.ovActivate, run(async () => {
				const r = await shareApi('/' + s.id, { active: !s.active });
				toast(r.share.active ? L.tActive : L.tInactive); await afterChange();
			})),
			btn('refresh', L.shRenew, run(async () => { await shareApi('/' + s.id + '/renew', {}); toast(L.tRenewed); await afterChange(); })));
		const rv = el('button', { type: 'button', cls: 'btn red' }, icon('trash'), el('span', { text: L.ovRevoke }));
		confirmButton(rv, L.ovRevoke, run(async () => { await shareApi('/' + s.id + '/revoke', {}); toast(L.tRevoked); await afterChange(); }));
		act.append(rv);
		return el('tr', { 'data-share': String(s.id), cls: exp || s.reason || !s.active || !s.available ? 'off' : null },
			el('td', {}, icon(s.kind === 'note' ? 'note' : s.kind === 'tag' ? 'tag' : 'book'), ' ', el('b', { text: nm || L.unavailable }), hint ? el('div', { cls: 'hint', text: hint }) : null),
			el('td', { text: kindName(s.kind) }),
			el('td', {}, el('span', { cls: 'sts ' + stCls, text: stText })),
			el('td', {}, day(s.expires * 1000), el('div', { cls: 'hint', text: leftText })),
			el('td', { text: String(s.hits) }),
			el('td', {}, act));
	}

	// ---- Editing a note (0.4; mockup states a-g) ----
	// Only here, in the owner's online view: shared pages (/s/...) are the server's own documents without this script.
	// Nothing is loaded before "Edit"; the text lives only in this page's memory (no draft store, no storage). The
	// server writes only that note's file and only if it is unchanged since it was opened; else it saves the text as
	// a new note (conflict copy). Server values go into the page as text or input values, never as HTML.
	const REASON = { encrypted: L.rEncrypted, e2ee: L.rE2ee, html: L.rHtml, locked: L.rLocked, trash: L.rTrash, readonly: L.rReadonly,
		toolarge: L.rToolarge, format: L.rFormat, disabled: L.rDisabled };
	// Saving (0.4 + autosave 0.5, A1; mockup 0.5 states as1-as4). The editing widget and the saving are apart:
	// an editor (markdownEditor below; a WYSIWYG editor later) only gives getContent() -> {title, body} and calls
	// changed(); the saver decides when to write, keeps the version for the next write and stops on a conflict.
	// - Autosave on (default, a setting of the account): written 2 s after the last change, at most every 5 s (never
	//   per key), when leaving the note and when the page is hidden; a change elsewhere stops it (no series of copies):
	//   the server answers "stale" and writes nothing (copy: false).
	// - Autosave off: as 0.4, "Speichern" writes (a change elsewhere: the own text as a copy); leaving asks
	//   Speichern / Verwerfen / Abbrechen.
	const AUTO_PAUSE = 2000, AUTO_GAP = 5000, BUSY_RETRY = 3000;
	let autosave = prefs.autosave !== false;
	function postNote(id, c, ver, copy, keepalive) {
		return fetch(base + 'api/note/' + id, {
			method: 'POST', cache: 'no-store', credentials: 'same-origin', keepalive: !!keepalive,
			body: JSON.stringify({ title: c.title, body: c.body, ver, copy }),
			headers: { 'X-Note4ALL': '1', requesttoken: token, 'Content-Type': 'application/json' },
		}).then(async r => ({ status: r.status, j: await r.json().catch(() => ({})) }), () => ({ status: 0, j: {} }));
	}
	/**
	 * o: {id, ver, base: {title, body}, getContent, onState(state, info)}. States: clean, dirty, saving, saved,
	 * stopped (changed elsewhere, autosave paused), error (info: the server's answer). write(copy) answers
	 * {status, j} of the server (status 200: saved) or {status: 200, j: {ok: true}} when there was nothing to write.
	 */
	function makeSaver(o) {
		let ver = o.ver, saved = o.base, timer = null, inflight = null, last = 0, gone = false;
		const s = { state: 'clean', savedAt: 0, stopped: false, held: false };
		// Autosave does not write an emptied note or one that lost more than half of a longer text on its own (a
		// slip like Ctrl+A, Delete would reach every Joplin device at the next sync): it waits for a confirmation.
		const shrunk = c => saved.body.trim() !== '' && (c.body.trim() === '' || (saved.body.length >= 200 && c.body.length < saved.body.length / 2));
		const set = (st, info) => { s.state = st; if (!gone) o.onState(st, info); };
		s.dirty = () => { const c = o.getContent(); return c.title !== saved.title || c.body !== saved.body; };
		s.busy = () => !!inflight;
		const schedule = wait => {
			clearTimeout(timer);
			timer = setTimeout(() => { if (autosave && !s.stopped) s.write(false).catch(() => {}); },
				wait ?? Math.max(AUTO_PAUSE, AUTO_GAP - (Date.now() - last)));
		};
		s.changed = () => {
			if (s.stopped) return set('stopped');
			if (!s.dirty()) { clearTimeout(timer); s.held = false; return set(s.savedAt ? 'saved' : 'clean'); }
			if (s.held && shrunk(o.getContent())) return set('held');
			s.held = false;
			set('dirty');
			if (autosave) schedule();
		};
		s.autosaveChanged = () => { if (autosave && s.dirty() && !s.stopped) schedule(); if (!autosave) clearTimeout(timer); };
		/** copy: a change elsewhere makes a copy (Save) or stops (autosave); force: an explicit save (no shrink guard). */
		s.write = async (copy, keepalive, force) => {
			clearTimeout(timer);
			while (inflight) await inflight; // one write at a time, each with the version of the one before
			if (!s.dirty() && !s.stopped) return { status: 200, j: { ok: true } };
			const c = o.getContent();
			if (!copy && !force && shrunk(c)) { s.held = true; set('held'); return { status: 0, held: true, j: {} }; }
			s.held = false;
			set('saving');
			inflight = (o.post || postNote)(o.id, c, ver, copy, keepalive); // o.post: a new note's first save creates it (stage C)
			const r = await inflight;
			inflight = null;
			last = Date.now();
			if (gone) return r;
			if (r.status === 200 && r.j.ok === true && typeof r.j.ver === 'string') {
				ver = r.j.ver; saved = c; s.savedAt = Date.now();
				if (s.dirty()) { set('dirty'); if (autosave && !s.stopped) schedule(); } else set('saved');
			} else if (r.status === 409 && r.j.stale === true) {
				s.stopped = true; set('stopped');            // nothing written; the page asks what to do
			} else if (r.status === 423 && autosave && !copy) {
				set('dirty', r); schedule(BUSY_RETRY);        // Joplin is syncing: silently again in a moment
			} else if (r.status !== 409) {
				set('error', r);
			}
			return r;
		};
		s.dispose = () => { gone = true; clearTimeout(timer); };
		s.setVer = v => { ver = v; }; // the note was changed on purpose elsewhere on this page (moved: stage C)
		s.ver = () => ver;
		/** Changed elsewhere (seen by another write of this page): stop as a stale save would, nothing is written. */
		s.stale = () => { clearTimeout(timer); s.stopped = true; set('stopped'); };
		/** Runs fn (another write of this note: a move) after the write on its way; writes wait until it is answered. */
		s.exclusive = async fn => {
			while (inflight) await inflight;
			const p = Promise.resolve().then(fn);
			inflight = p;
			try { return await p; } finally { if (inflight === p) inflight = null; }
		};
		return s;
	}

	// ---- The editor of the text (0.5, W): formatted (editor.js, Milkdown + safe mode) or Markdown (textarea) ----
	// editor.js and editor.css are loaded only when a note is edited (the page's policy allows exactly these URLs).
	// The formatted editor writes back every block the user did not touch byte for byte; a note it cannot show
	// without a change opens in the Markdown mode with a notice. Either way the saver gets the note's Markdown.
	const W = L.wys || {};
	let editorLoad = null, cssLoad = null;
	/** editor.css: the formatted editor and the view settings panel (also in the read view). */
	function loadCss() {
		if (!cssLoad) {
			cssLoad = new Promise((ok, no) => {
				const css = el('link', { rel: 'stylesheet', href: base + 'editor.css' });
				css.addEventListener('load', ok); css.addEventListener('error', () => { css.remove(); cssLoad = null; no(new Error('editor.css')); });
				document.head.append(css);
			});
		}
		return cssLoad;
	}
	function loadEditor() {
		if (window.Note4ALLEditor) return loadCss().then(() => window.Note4ALLEditor);
		if (!editorLoad) {
			editorLoad = Promise.all([loadCss(), new Promise((ok, no) => {
				const js = el('script', { src: base + 'editor.js' });
				js.addEventListener('load', () => (window.Note4ALLEditor ? ok() : no(new Error('editor.js'))));
				js.addEventListener('error', () => { js.remove(); no(new Error('editor.js')); });
				document.head.append(js);
			})]).then(() => window.Note4ALLEditor);
			editorLoad.catch(() => { editorLoad = null; });
		}
		return editorLoad;
	}
	// ---- The network view (0.6 B36): graph.js, loaded only when the view is opened (the page's policy allows this URL) ----
	const G = L.graph || {};
	let graphLoad = null, graphView = null, graphSeq = 0;
	function loadGraph() {
		if (window.Note4ALLGraph) return Promise.resolve(window.Note4ALLGraph);
		if (!graphLoad) {
			graphLoad = new Promise((ok, no) => {
				const js = el('script', { src: base + 'graph.js' });
				js.addEventListener('load', () => (window.Note4ALLGraph ? ok(window.Note4ALLGraph) : no(new Error('graph.js'))));
				js.addEventListener('error', () => { js.remove(); no(new Error('graph.js')); });
				document.head.append(js);
			});
			graphLoad.catch(() => { graphLoad = null; });
		}
		return graphLoad;
	}
	function closeGraphView() { graphView?.dispose(); graphView = null; }
	/** In column 3 instead of the note: the graph around note n (or of notebook o.folder), or the mind map (o.mode). Reads only. */
	async function openGraph(n, o = {}) {
		const my = ++graphSeq, from = document.activeElement;
		if (ed) { const ok = await leaveEdit(); if (!ok || my !== graphSeq) return; if (ed) closeEditor(); }
		closePop(false);
		closeGraphView();
		if (!n) { // a notebook's mind map: no note open meanwhile
			selected = null; current = null;
			document.querySelectorAll('#list .row.sel').forEach(b => b.classList.remove('sel'));
			if (/^#note=/.test(location.hash)) history.replaceState(null, '', location.pathname + location.search);
		}
		const back = n ? n : null, opener = n ? 'graph-btn' : null;
		const reader = $('reader');
		reader.textContent = '';
		reader.append(el('div', { cls: 'empty', role: 'status', text: G.loading }));
		level(3);
		let lib;
		try { lib = await loadGraph(); } catch (e) {
			reader.textContent = '';
			reader.append(el('div', { cls: 'empty', role: 'alert', text: fmt(L.error, e.message) }));
			return;
		}
		if (my !== graphSeq || (n ? selected !== n.id : selected !== null)) return; // another note or view meanwhile
		reader.textContent = '';
		graphView = lib.mount({
			host: reader, L: G, untitled: L.untitled, encrypted: L.encrypted, error: m => fmt(L.error, m), fmt, loc,
			api, note: n && !n.enc ? { id: n.id, title: n.title, folder: n.folder } : null, folder: o.folder || '', mode: o.mode || 'net',
			folderOf: id => F.get(id), colors: COLORS,
			open: id => {
				if (!ID.test(id)) return;
				if (current && id === current.id) { openNote(current); return; }
				location.hash = '#note=' + id;
			},
			close: () => {
				closeGraphView();
				if (back && selected === back.id) { openNote(back); $(opener)?.focus(); }
				else {
					const r = $('reader'); r.textContent = ''; r.append(el('div', { cls: 'empty', text: L.select || '' })); level(2);
					if (from?.isConnected) from.focus(); else document.querySelector('#tree [aria-current], #tree button.go')?.focus();
				}
			},
		});
		(reader.querySelector('#graph [aria-pressed="true"]') || reader.querySelector('#graph button'))?.focus();
	}
	const resUrl = id => base + 'res/' + id;
	// The link dialog's note search (0.5 M1): titles from the index (as the search of column 2), not encrypted ones.
	const findNotes = async q => {
		const r = await api('notes', { q, offset: 0 });
		return (r.notes || []).filter(n => !n.enc && ID.test(n.id || '')).slice(0, 8).map(n => ({ id: n.id, title: n.title || L.untitled, path: F.has(n.folder) ? folderPath(n.folder) : '' }));
	};
	const noteTitle = async id => {
		const r = await api('notes', { note: id }).catch(() => ({}));
		const n = (r.notes || []).concat(r.hidden || []).find(x => x.id === id);
		return n && !n.enc ? (n.title || L.untitled) : null;
	};
	/** An address of a note in this online view (…/online/#note=<id>), else null. */
	const noteIdOfUrl = s => {
		try { const u = new URL(String(s).trim()), m = /^#note=([0-9a-f]{32})$/.exec(u.hash); return m && u.origin === location.origin && u.pathname === new URL(base).pathname ? m[1] : null; } catch { return null; }
	};
	// Pasted pictures get a name of their own (local time), not all "image.png" (0.5 m5): "Screenshot 2026-12-26 01-31.png".
	const pastedNames = files => {
		const d = new Date(), p = x => String(x).padStart(2, '0');
		const stamp = `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}-${p(d.getMinutes())}`;
		let k = 0;
		return files.map(f => {
			if (!/^image\/(png|jpeg|gif|webp|bmp)$/.test(f.type) || !/^(image\.(png|jpe?g|gif|webp|bmp)|)$/i.test(f.name || '')) return f;
			const ext = { 'image/jpeg': 'jpg', 'image/gif': 'gif', 'image/webp': 'webp', 'image/bmp': 'bmp' }[f.type] || 'png';
			k++;
			return new File([f], `${L.shotName || 'Screenshot'} ${stamp}${k > 1 ? ' (' + k + ')' : ''}.${ext}`, { type: f.type, lastModified: f.lastModified });
		});
	};
	// The title a new note takes from its first line (B2 0.5.1, as OneNote): the first line with text, without Markdown
	// marks (heading, quote, list, task box, emphasis, links: their text, pictures: left out, escapes), at most 120 characters.
	const firstLineTitle = md => {
		for (const line of String(md).split('\n')) {
			let t = line.replace(/^\s{0,3}((#{1,6}|>)\s*)+/, '').replace(/^\s*([-*+]|\d{1,9}[.)])\s+(\[[ xX]\]\s+)?/, '')
				.replace(/!\[[^\]]*\]\([^)]*\)/g, '').replace(/\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/<[^>]*>/g, '')
				.replace(/\*\*|__|~~|`/g, '').replace(/(^|\s)[*_]+(?=\S)|(?<=\S)[*_]+(?=\s|$)/g, '$1')
				.replace(/\\([!-\/:-@[-`{-~])/g, '$1').replace(/\s+/g, ' ').trim();
			if (/^([-*_=])\1{2,}$/.test(t.replace(/ /g, ''))) t = ''; // a rule or a heading underline
			if (t) return t.length > 120 ? t.slice(0, 120).replace(/\s+\S*$/, '') + '…' : t;
		}
		return '';
	};
	/** hooks (stage C): {attach() (toolbar button), files([File]) (pasted or dropped)}: the page uploads, then insert(results).
	 * j.auto: a new note: while its title is empty or not typed by hand, it follows the first line (B2). */
	function noteEditor(j, onChange0, hooks) {
		const title = el('input', { type: 'text', cls: 'title', id: 'edit-title', autocomplete: 'off', spellcheck: 'true' });
		title.value = j.title;
		const body = el('textarea', { cls: 'md', id: 'edit-body', 'aria-label': L.eBody, spellcheck: 'true' });
		body.value = j.body;
		let auto = j.auto === true && !j.title;
		const text = () => (mode === 'wys' && wys ? wys.getBody() : body.value);
		const follow = () => { if (auto && !gone) { const t = firstLineTitle(text()); if (t !== title.value) title.value = t; } };
		const onChange = () => { follow(); onChange0(); };
		if (auto) title.placeholder = L.eAutoTitle || '';
		title.addEventListener('input', () => { auto = j.auto === true && title.value === ''; onChange0(); }); // typed by hand: kept; emptied: follows again
		body.addEventListener('input', onChange);
		// Enter or ↓ in the title: on to the text (0.5 M2), at its start
		title.addEventListener('keydown', e => {
			if ((e.key !== 'Enter' && e.key !== 'ArrowDown') || e.shiftKey || e.altKey || e.ctrlKey || e.metaKey || e.isComposing) return;
			e.preventDefault();
			if (mode === 'wys' && wys) wys.focus(); else { body.focus(); body.setSelectionRange(0, 0); body.scrollTop = 0; }
		});
		// the Markdown field: a pasted address of a note in the online view becomes Joplin's note link [title](:/id) (0.5 M1)
		body.addEventListener('paste', e => {
			if (e.clipboardData?.files?.length) return;
			const id = noteIdOfUrl(e.clipboardData?.getData('text/plain') || '');
			if (!id) return;
			e.preventDefault();
			const s0 = body.selectionStart, e0 = body.selectionEnd, sel = body.value.slice(s0, e0);
			// as typed (execCommand), so that Ctrl+Z takes it back; setRangeText only where the browser has no insertText
			const put = t => {
				const md = '[' + (t || id).replace(/([\[\]\\])/g, '\\$1') + '](:/' + id + ')';
				body.focus(); body.setSelectionRange(s0, e0);
				if (!document.execCommand('insertText', false, md)) { body.setRangeText(md, s0, e0, 'end'); body.dispatchEvent(new Event('input', { bubbles: true })); }
			};
			if (sel) put(sel); else noteTitle(id).then(put, () => put(''));
		});
		const host = el('div', { cls: 'n4a-wys', id: 'edit-wys', hidden: 'hidden' });
		const note = el('div', { cls: 'wysnote', id: 'edit-wys-note', role: 'status' });
		const bWys = el('button', { type: 'button', id: 'edit-mode-wys', 'aria-pressed': 'false', title: W.modeWysT, text: W.modeWys });
		const bMd = el('button', { type: 'button', id: 'edit-mode-md', 'aria-pressed': 'false', title: W.modeMdT, text: W.modeMd });
		const modes = el('div', { cls: 'n4a-mode', role: 'group', 'aria-label': W.modeGroup }, bWys, bMd);
		// B35: a note dragged from the list into the formatted text: its link [title](:/id) where it is dropped (a mark
		// shows the place). Before ProseMirror's own handling (capture), so the drop never inserts the dragged text as
		// such. The Markdown field takes the link as the browser's own text drop (dragSource gives it as text/plain).
		const noteDrag = e => { const d = dragNote(); return d && [...(e.dataTransfer?.types || [])].includes(DRAG_T) && wys && mode === 'wys' ? d : null; };
		host.addEventListener('dragover', e => { if (!noteDrag(e)) return; e.preventDefault(); e.stopPropagation(); e.dataTransfer.dropEffect = 'copy'; wys.mark(e.clientX, e.clientY); }, true);
		host.addEventListener('dragleave', e => { if (dragNote() && !host.contains(e.relatedTarget)) wys?.mark(null); }, true);
		host.addEventListener('drop', e => {
			const d = noteDrag(e);
			if (!d) return;
			e.preventDefault(); e.stopPropagation();
			wys.linkAt(e.clientX, e.clientY, d.id, d.title);
		}, true);
		let mode = 'md', wys = null, gone = false;
		const quick = el('span', { cls: 'qslot', id: 'edit-quick' }); // B31: the ribbon's quick access, in the note's row
		const show = m => {
			mode = m;
			host.hidden = m !== 'wys'; body.hidden = m === 'wys';
			bWys.setAttribute('aria-pressed', String(m === 'wys')); bMd.setAttribute('aria-pressed', String(m === 'md'));
			quick.hidden = m !== 'wys'; // undo/redo of the formatted editor (the Markdown field: the browser's own Ctrl+Z)
		};
		const say = t => { note.textContent = t || ''; };
		/** Into the formatted editor with the current text; false: stays Markdown (with the reason). */
		const toWys = async () => {
			const text = body.value;
			body.readOnly = true;
			if (!wys) say(W.loading);
			let ok = false;
			try {
				const N = await loadEditor();
				if (gone) return false;
				if (!wys) {
					const r = ribbonPref();
					wys = await N.mount(host, { body: text, L: W, resUrl, onChange, findNotes, noteTitle, ...(hooks ? { onAttach: hooks.attach, onFiles: hooks.files } : {}),
						tabs: hooks?.tabs?.({ markdown: () => bMd.click() }), layout: r.layout, collapsed: r.collapsed, onLayout: saveRibbon });
					if (wys.quick) quick.append(wys.quick);
				}
				const info = wys.info ?? wys.open(text);
				wys.info = null;
				if (info.markdownOnly) say(info.why === 'toolarge' ? W.tooLarge : W.mdOnly);
				else { say(info.raw ? W.protNote : ''); show('wys'); ok = true; }
			} catch { say(W.loadFail); }
			body.readOnly = false;
			return ok;
		};
		const toMd = () => { if (wys && mode === 'wys') body.value = wys.getBody(); say(''); show('md'); };
		bWys.addEventListener('click', async () => { if (mode === 'wys') return; if (await toWys()) { save({ editor: 'wysiwyg' }).catch(() => {}); prefs.editor = 'wysiwyg'; wys.focus(); } });
		bMd.addEventListener('click', () => { if (mode === 'md') return; toMd(); save({ editor: 'markdown' }).catch(() => {}); prefs.editor = 'markdown'; body.focus(); });
		show('md');
		const ready = prefs.editor === 'markdown' ? Promise.resolve(false) : toWys().then(ok => { if (ok && hooks?.focus !== false && document.activeElement === document.body) wys.focus(); return ok; });
		return {
			titleEl: title,
			quick,
			parts: [el('label', { cls: 'lbl', for: 'edit-title', text: L.eTitle }), title,
				el('div', { cls: 'modes' }, modes, helpPair(viewButton(), 'view')), note, host, body],
			getContent: () => { follow(); return { title: title.value, body: text() }; },
			focus: () => (mode === 'wys' && wys ? wys.focus() : body.focus()),
			mode: () => mode,
			ready,
			/** Uploaded attachments (Attach results) at the cursor of the editor shown. */
			insert: res => {
				const ok = res.filter(r => r.ok);
				if (mode === 'wys' && wys) wys.insertResources(ok.map(r => ({ id: r.j.id, name: r.j.name || r.file?.name || '', image: r.j.image === true })));
				else Attach.insert(body, ok.map(r => r.j.markdown));
			},
			area: () => (mode === 'wys' && wys ? wys.el : body),
			dispose: () => { gone = true; wys?.destroy(); wys = null; },
		};
	}

	// ---- View settings of the account (0.5, W): line spacing, font size, font, width. Display only. ----
	const VIEW = { lh: ['s', 'm', 'l', 'xl'], fs: ['s', 'm', 'l', 'xl'], ff: ['sans', 'serif', 'mono'], w: ['narrow', 'normal', 'wide', 'full'] };
	const VIEW_CSS = { lh: { s: '1.3', m: '', l: '1.85', xl: '2.2' }, fs: { s: '13px', m: '', l: '17px', xl: '20px' },
		ff: { sans: '', serif: 'Georgia,"Times New Roman",serif', mono: 'ui-monospace,SFMono-Regular,Menlo,monospace' }, w: { narrow: '38em', normal: '52em', wide: '72em', full: '' } };
	let vset = { lh: 'm', fs: 'm', ff: 'sans', w: 'full', ...(prefs.view || {}) };
	/** The note document (same origin, no script of its own): styles set through the CSSOM, allowed by its policy. */
	function viewNote(fr) {
		const d = fr?.contentDocument, b = d?.body;
		if (!b || d.URL === 'about:blank') return; // not the empty start document of a frame that is still loading
		themeOf(d);
		b.style.lineHeight = VIEW_CSS.lh[vset.lh] || ''; b.style.fontSize = VIEW_CSS.fs[vset.fs] || ''; b.style.fontFamily = VIEW_CSS.ff[vset.ff] || '';
		const w = VIEW_CSS.w[vset.w] || '';
		b.style.maxWidth = w; b.style.marginLeft = w ? 'auto' : ''; b.style.marginRight = w ? 'auto' : '';
	}
	const viewFrames = new WeakSet();
	/** Every note frame of the page (the note, a version of the page history, a note in the trash) and the editor. A
	 * frame seen for the first time is styled when its document has loaded (touching a frame that has not loaded yet
	 * kept it at about:blank in Chromium); call it right after a frame is created. */
	function applyView() {
		for (const fr of document.querySelectorAll('#reader iframe')) {
			if (!viewFrames.has(fr)) { viewFrames.add(fr); fr.addEventListener('load', () => viewNote(fr)); }
			else viewNote(fr);
		}
		const e = document.querySelector('#reader .edit');
		if (e) e.className = 'edit n4a-view ' + Object.entries(vset).map(([k, v]) => k + '-' + v).join(' ');
	}
	/** Stores all four settings, one request after the other, each with the settings current when it is sent: quick
	 * changes cannot undo each other, also when a request is slow (parallel requests can arrive in any order). */
	let viewSaving = Promise.resolve();
	// Only the setting changed (B38 0.6): the server keeps the others, also ones another device changed meanwhile.
	function saveView(k, v) { viewSaving = viewSaving.then(() => save({ view: { [k]: v } })).catch(() => {}); }
	/** B31: the ribbon's layout for the account: 'simple' (default) | 'classic', each also collapsed ('…-collapsed'). */
	function ribbonPref() {
		const v = String(prefs.ribbon || 'simple');
		return { layout: v.startsWith('classic') ? 'classic' : 'simple', collapsed: v.endsWith('-collapsed') };
	}
	let ribbonSaving = Promise.resolve();
	function saveRibbon(layout, collapsed) {
		prefs.ribbon = layout + (collapsed ? '-collapsed' : '');
		prefSaves.n++; // its save may wait for the one before
		ribbonSaving = ribbonSaving.then(() => save({ ribbon: prefs.ribbon })).catch(() => {}); // one after the other: the last choice stays
	}
	/** B31: the items of the ribbon's tabs "Ansicht" and "Notiz" (the note's actions; the same as in "⋯"). */
	function ribbonTabs(g, x) {
		const n = g(), N = () => g() || n; // the note as it is now (renamed or moved while editing)
		const sh = shareItem('note', n.id, n.title || L.untitled, { note: true, enc: n.enc });
		return {
			view: [
				{ cmd: 'read', icon: 'read', label: L.readView, run: () => toRead(N()) },
				{ cmd: 'markdown', icon: 'markdown', label: W.modeMd, title: W.modeMdT, run: () => x.markdown() },
				{ cmd: 'viewset', icon: 'viewset', label: W.view, title: W.viewT, run: b => viewPanel(b) },
			],
			note: [
				{ cmd: 'history', icon: 'history', label: L.history, run: () => { if (!$('hist')) openHistory(N()); } },
				{ cmd: 'share', icon: 'share', label: sh.disabled ? L.mShare : sh.label, title: sh.label, disabled: !!sh.disabled, run: () => sh.run?.() },
				{ cmd: 'move', icon: 'move', label: L.mvMenu, run: () => moveDialog('note', n.id, N().title || L.untitled, N().folder, { back: $('more-btn') }) },
				{ cmd: 'tags', icon: 'tags', label: L.tgEdit, run: () => tagPopover(N()) },
				{ cmd: 'joplin', icon: 'joplin', label: L.open, title: L.openTitle, run: () => { location.href = joplinUrl(n.id); } },
				{ cmd: 'copylink', icon: 'copylink', label: L.copy, run: copyLink },
				{ cmd: 'print', icon: 'print', label: L.mPrint, run: () => toRead(N()).then(ok => { if (ok && current) printNote(current); }) },
				{ cmd: 'trash', icon: 'trash', label: L.trMenu, run: () => trashNoteDialog(N()) },
			],
		};
	}
	function viewButton() {
		const b = el('button', { type: 'button', cls: 'btn', id: 'view-btn', 'aria-expanded': 'false', 'aria-haspopup': 'dialog', title: W.viewT }, el('span', { text: 'Aa', 'aria-hidden': 'true' }), el('span', { text: ' ' + W.view }));
		b.addEventListener('click', () => viewPanel(b));
		return b;
	}
	/** B11: the default notebook for new notes (a setting of the account): none, or a notebook that is not encrypted. */
	function stdChooser() {
		const s = el('select', { id: 'view-default' });
		s.append(el('option', { value: '', text: fmt(L.stdNone, L.quickName) }));
		const walk = (pid, d) => {
			for (const f of kids.get(pid) || []) {
				if (!f.enc) s.append(el('option', { value: f.id, text: '\u00a0\u00a0'.repeat(d) + folderTitle(f) }));
				if (d < 50) walk(f.id, d + 1);
			}
		};
		walk('', 0);
		s.value = stdId();
		s.addEventListener('change', () => setDefaultFolder(s.value).catch(() => { s.value = stdId(); }));
		return el('div', { cls: 'stdpick' }, el('label', { cls: 'lbl', for: 'view-default', text: L.stdLabel }), s, el('div', { cls: 'hint', text: L.stdHintSet }));
	}
	function viewPanel(b) {
		if ($('view-dlg')) { $('view-dlg').remove(); b.setAttribute('aria-expanded', 'false'); return; }
		loadCss().catch(() => {});
		const close = el('button', { type: 'button', cls: 'btn', id: 'view-close', text: W.close });
		const box = el('div', { cls: 'viewdlg', id: 'view-dlg', role: 'dialog', 'aria-label': W.viewT },
			...Object.entries(VIEW).map(([k, vals]) => el('fieldset', {}, el('legend', { text: W[k] }),
				...vals.map(v => { const r = el('input', { type: 'radio', name: 'view-' + k, id: 'view-' + k + '-' + v, value: v });
					r.checked = vset[k] === v;
					r.addEventListener('change', () => { vset = { ...vset, [k]: v }; applyView(); saveView(k, v); });
					return el('label', { for: 'view-' + k + '-' + v }, r, ' ' + W[k + '_' + v]); }))),
			EDIT ? stdChooser() : null,
			el('p', { cls: 'hint', text: W.viewHint }), close);
		const outside = e => { if (!box.contains(e.target) && !b.contains(e.target)) { box.remove(); b.setAttribute('aria-expanded', 'false'); off(); } };
		const off = () => document.removeEventListener('pointerdown', outside, true);
		const end = () => { box.remove(); b.setAttribute('aria-expanded', 'false'); off(); b.focus(); };
		document.addEventListener('pointerdown', outside, true); // a click or tap outside closes it
		close.addEventListener('click', end);
		box.addEventListener('keydown', e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); end(); } });
		b.setAttribute('aria-expanded', 'true');
		(b.parentElement?.classList.contains('hw') ? b.parentElement : b).insertAdjacentElement('afterend', box); // after the button and its (i): placed as before
		// Below its button and always inside the window, scrolling within if the window is low (0.5: it was centred on
		// the row and its top under the head). 0.6: also in the editor's row, where notes now open (B16) and the panel
		// is taller (default notebook, B11): placed there below itself it reached out of the window.
		{
			const r = b.getBoundingClientRect(), head = document.querySelector('header')?.getBoundingClientRect().bottom || 0;
			const top = Math.max(head + 4, Math.min(r.bottom + 4, innerHeight - 168));
			Object.assign(box.style, { position: 'fixed', top: top + 'px', marginTop: '0', maxHeight: Math.max(160, innerHeight - top - 8) + 'px', overflow: 'auto' });
			if (!NARROW()) box.style.left = Math.max(8, Math.min(r.left, innerWidth - box.offsetWidth - 8)) + 'px';
		}
		box.querySelector('input:checked')?.focus();
	}

	const isDirty = () => !!ed && (ed.saver.dirty() || ed.saver.busy());
	window.addEventListener('beforeunload', e => {
		if (!isDirty()) return;
		if (autosave && !ed.saver.stopped) ed.saver.write(false, true).catch(() => {}); // sent even if the tab closes
		e.preventDefault(); e.returnValue = '';                                      // and the browser's own question
	});
	document.addEventListener('visibilitychange', () => {
		if (document.visibilityState === 'hidden' && ed && autosave && !ed.saver.stopped && ed.saver.dirty()) ed.saver.write(false, true).catch(() => {});
		if (document.visibilityState === 'visible') refreshPrefs();
	});
	// B40 (0.6): refresh without reloading the page (Safari on the iPhone has no pull-to-refresh here: the page itself
	// does not scroll, its columns do): the button above the notebooks, and on a touch screen pulling down at the top
	// of a column (only when that column is scrolled to its top and the move is mostly downwards; scrolling stays native).
	let refreshing = false;
	async function refreshAll() {
		if (refreshing) return;
		refreshing = true;
		const b = $('refresh-btn');
		b?.setAttribute('aria-busy', 'true');
		try {
			await refreshPrefs(true);
			await loadTree();
			showList();
			toast(L.refreshed);
		} catch (e) { fail(e); } finally { refreshing = false; b?.removeAttribute('aria-busy'); }
	}
	$('refresh-btn')?.addEventListener('click', () => refreshAll());
	for (const pane of [$('p1'), $('p2')]) {
		let y0 = null, x0 = 0, pulled = false;
		pane.addEventListener('touchstart', e => { y0 = pane.scrollTop <= 0 && e.touches.length === 1 ? e.touches[0].clientY : null; x0 = e.touches[0]?.clientX || 0; pulled = false; }, { passive: true });
		pane.addEventListener('touchmove', e => {
			if (y0 === null) return;
			const dy = e.touches[0].clientY - y0, dx = Math.abs(e.touches[0].clientX - x0);
			if (pane.scrollTop > 0 || dy < 0 || dx > dy || e.touches.length > 1) { y0 = null; if (pulled) { pulled = false; $('toast')?.remove(); } return; }
			if (!pulled && dy > 90) { pulled = true; toast(L.pullRefresh); }
		}, { passive: true });
		pane.addEventListener('touchend', () => { if (y0 !== null && pulled) refreshAll(); y0 = null; pulled = false; }, { passive: true });
		pane.addEventListener('touchcancel', () => { if (pulled) $('toast')?.remove(); y0 = null; pulled = false; }, { passive: true });
	}
	/** B37 (0.6): back in the tab (another device or tab may have changed the account's settings meanwhile): the page
	 * takes over what is hidden (tree and list again if that changed) and the view settings, without a reload. The
	 * column widths stay as they are on this device until the next load. At most one request at a time. */
	let prefsLoading = false;
	async function refreshPrefs(tree = false) {
		if (prefsLoading) return;
		prefsLoading = true;
		try {
			const n0 = prefSaves.n;
			const r = await api('prefs');
			// a setting this page saved since (or is saving) is newer than this answer: those stay as they are
			const mine = prefSaves.n !== n0 || prefSaves.busy > 0;
			const same = (a, b) => JSON.stringify([...(a || [])].sort()) === JSON.stringify([...(b || [])].sort());
			const navChanged = !mine && !!NAV?.takePrefs(r.nav); // sort, collapsed sections
			if (!same(r.hidden, hiddenIds) || !same(r.hiddenNotes, hiddenNoteIds) || !same(r.hiddenTags, hiddenTagIds)) {
				takeHidden(r);
				if (!tree) { await loadTree(); showList(); } // refreshAll reads the tree itself
			} else if (navChanged && !tree) renderTree();
			if (!mine && typeof r.theme === 'string' && (r.theme === 'auto' ? prefs.theme === 'light' || prefs.theme === 'dark' : r.theme !== prefs.theme)) showTheme(r.theme);
			if (!mine && typeof r.ribbon === 'string') prefs.ribbon = r.ribbon; // the next editor opens with it (an open one keeps its own)
			if (r.view && JSON.stringify(r.view) !== JSON.stringify(vset)) { vset = { ...vset, ...r.view }; applyView(); }
			for (const k of ['openEdit', 'keepMeta', 'maps', 'editor', 'pwaHint']) if (k in r) prefs[k] = r[k];
			if (typeof r.autosave === 'boolean' && !ed) autosave = r.autosave;
		} catch { /* offline or logged out: the page stays as it is */ } finally { prefsLoading = false; }
	}
	/**
	 * Leaving the editor, then go(was) (B25): one leave at a time, the last click wins and is never lost silently: may
	 * not leave -> no(was); a failure -> said (the editor and its text stay, nothing is written or discarded).
	 */
	let leaving = false, leaveTo = null;
	function leaveThen(go, no) {
		leaveTo = go;
		if (leaving) return;
		leaving = true;
		const was = ed;
		leaveEdit().then(ok => ({ ok }), e => ({ e })).then(({ ok, e }) => {
			const next = leaveTo;
			leaving = false; leaveTo = null;
			if (e) { toast(fmt(L.error, e?.message || L.eNet)); return; }
			if (!ok) { no?.(was); return; }
			if (ed === was) closeEditor();
			next(was);
		});
	}
	/** Leaving the editor (other note, back, overview, "Abbrechen"): true = may leave (saved, discarded or unchanged). */
	async function leaveEdit() {
		if (!ed) return true;
		const cur = ed;
		if (autosave && !cur.saver.stopped && (cur.saver.dirty() || cur.saver.busy())) {
			const r = await cur.saver.write(false);
			if (ed !== cur) return true;
			if (r.status === 200 && !cur.saver.dirty()) return true;
		}
		if (!cur.saver.dirty()) return true;
		const from = document.activeElement; // what the user went to (a list entry, a notebook, "Close" …)
		const choice = await leaveDialog(cur);
		if (choice === 'discard') { refocus(from); return true; }
		if (choice !== 'save') { cur.focus(); return false; }
		const r = await cur.saver.write(true);
		if (r.status === 200 || (r.status === 409 && r.j.conflict === true && ID.test(r.j.copyId || ''))) {
			if (r.status === 409) { fresh.add(r.j.copyId); loadTree().catch(() => {}); toast(fmt(L.eLeftCopy, String(r.j.copyTitle || ''))); }
			refocus(from);
			return true;
		}
		showSaveResult(cur, r);
		return false;
	}
	// After leaving the editor through the dialog the focus is not lost on the page: back on what the user went to
	// if it is still there (a list entry, a notebook), else on "Edit" of the note shown now, else its title.
	function refocus(from) {
		setTimeout(() => {
			if (document.activeElement && document.activeElement !== document.body) return;
			const t = from?.isConnected && !from.closest('.edit') ? from : $('edit-note') || document.querySelector('#reader h2');
			if (t) { if (t.tagName === 'H2') t.setAttribute('tabindex', '-1'); t.focus(); }
		}, 0);
	}
	/** Mockup as3: Speichern / Verwerfen / Abbrechen; Escape = Abbrechen; focus stays in the dialog. */
	function leaveDialog(cur) {
		return new Promise(done => {
			const title = el('h2', { id: 'leave-t', text: fmt(L.eLeaveT, cur.n.title || L.untitled) });
			const asCopy = cur.saver.stopped; // changed elsewhere: "Speichern" makes a copy, say so
			const saveText = asCopy ? L.eAsCopy : L.eSave;
			const list = el('ul', {}, el('li', {}, bold(saveText + ':'), ' ', asCopy ? L.eLeaveCopyT : L.eLeaveSave), el('li', {}, bold(L.eLeaveDiscard + ':'), ' ', L.eLeaveDiscardT),
				el('li', {}, bold(L.eCancel + ':'), ' ', L.eLeaveCancel));
			const bSave = el('button', { type: 'button', cls: 'btn pri', id: 'leave-save', text: saveText });
			const bDiscard = el('button', { type: 'button', cls: 'btn red', id: 'leave-discard', text: L.eLeaveDiscard });
			const bCancel = el('button', { type: 'button', cls: 'btn', id: 'leave-cancel', text: L.eCancel });
			const box = el('div', { cls: 'dlg', id: 'leave-dlg', role: 'alertdialog', 'aria-modal': 'true', 'aria-labelledby': 'leave-t', 'aria-describedby': 'leave-d' },
				title, el('div', { cls: 'bd', id: 'leave-d' }, el('p', { text: fmt(L.eLeaveB, time(cur.saver.savedAt || cur.opened)) }), list),
				el('div', { cls: 'ft' }, bDiscard, el('span', { cls: 'sp' }), bCancel, bSave));
			const ov = el('div', { cls: 'ov' }, box);
			const end = v => { ov.remove(); document.removeEventListener('keydown', key, true); done(v); };
			const key = e => {
				if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); end('cancel'); }
				else if (e.key === 'Tab') { // keep the focus in the dialog
					const bs = [bDiscard, bCancel, bSave], i = bs.indexOf(document.activeElement);
					e.preventDefault(); bs[(i + (e.shiftKey ? bs.length - 1 : 1)) % bs.length].focus();
				}
			};
			bSave.addEventListener('click', () => end('save'));
			bDiscard.addEventListener('click', () => end('discard'));
			bCancel.addEventListener('click', () => end('cancel'));
			ov.addEventListener('click', e => { if (e.target === ov) end('cancel'); });
			document.addEventListener('keydown', key, true);
			document.body.append(ov);
			bSave.focus();
		});
	}
	function closeEditor() { ed?.saver.dispose(); ed?.dispose?.(); clearInterval(ed?.tick); const after = ed?.onClose; ed = null; after?.(); }

	// Why this note opens in the reading view (B16): one line under its buttons; for a passing reason (busy, network)
	// with "Erneut versuchen".
	function editWhy(n, text, off) {
		const row = document.querySelector('#rmain .btns');
		if (!row) return;
		let w = $('edit-why');
		if (!w) { w = el('span', { id: 'edit-why', role: 'status' }); row.append(w); }
		w.textContent = '';
		w.append(icon('lock'), el('span', { text }));
		if (!off) {
			const again = el('button', { type: 'button', cls: 'lnk', id: 'edit-retry', text: L.retry });
			again.addEventListener('click', () => { w.remove(); startEdit(n, true); });
			w.append(' ', again);
		}
	}
	function message(kind, ico, ...parts) {
		const close = kind === 'okb' ? el('button', { type: 'button', cls: 'x', 'aria-label': L.eClose, title: L.eClose, text: '✕' }) : null;
		const m = el('div', { id: 'edit-msg', cls: 'msg ' + kind, role: kind === 'okb' ? 'status' : 'alert' }, icon(ico), el('div', {}, ...parts), close);
		close?.addEventListener('click', () => m.remove());
		return m;
	}
	const bold = t => el('b', { text: t });

	let editing = null; // the note whose text is being fetched for the editor
	async function startEdit(n, user = false) {
		if (ed || editing === n || selected !== n.id) return;
		editing = n;
		diag('edit', 'start');
		let r = null, j = {}, late = false;
		try {
			r = await fetch(base + 'api/note/' + n.id + '/source', { headers: { 'X-Note4ALL': '1' }, cache: 'no-store', credentials: 'same-origin' });
			j = await r.json().catch(() => ({}));
		} catch (e) { r = null; late = e?.message === L.timeout; } // the page's fetch stops it at the time limit (B25)
		if (editing === n) editing = null;
		// another note, the reading view, the page history or a dialog meanwhile: the editor does not replace them
		if (selected !== n.id || current !== n || ed || readFor === n.id || $('hist') || dlgEl) return;
		if (r?.status === 200 && j.editable === true && typeof j.body === 'string' && typeof j.title === 'string' && typeof j.ver === 'string') return renderEdit(n, j, user);
		if (r?.status === 403) return editWhy(n, REASON[j.reason] || fmt(L.error, 'HTTP 403'), true);
		if (r?.status === 404) return editWhy(n, L.rGone, true);
		if (r?.status === 423) return editWhy(n, L.eBusyB, false);
		editWhy(n, fmt(L.error, r ? 'HTTP ' + r.status : late ? L.timeout : L.eNet), false);
	}

	function renderEdit(n, j, user = false) {
		if (!n.title) n = { ...n, title: j.title }; // a note opened by its link (#note=...) knows only its id
		const reader = $('reader');
		const fid = reader.contains(document.activeElement) ? document.activeElement.id : ''; // e.g. "Seitenverlauf": on it again
		reader.textContent = '';
		const opened = Date.now();
		let headEl = noteMeta(n); // B22: the head line under the title field
		const headText = () => { const m = noteMeta(cur.n); headEl.replaceWith(m); headEl = m; }; // the path again after a move while editing
		const status = el('span', { id: 'edit-dirty', cls: 'saved' });
		// Screen readers: a quiet live region. With autosave every pause in typing would say "Unsaved", "Saving …",
		// "Saved": only "Saved" is said, at most every 30 s (a pause, a conflict and errors come as alerts).
		const live = el('span', { id: 'edit-live', cls: 'vh', role: 'status' });
		let spoken = 0, spokenText = '';
		const say = t => { if (t === spokenText && autosave) return; spokenText = t; live.textContent = t; spoken = Date.now(); };
		const agoEl = el('span', { id: 'edit-ago', cls: 'ago' }); // not a live region: it changes every few seconds
		const sw = el('button', { type: 'button', cls: 'sw', id: 'edit-auto', role: 'switch', 'aria-checked': String(autosave), text: L.eAuto });
		const actions = el('span', { cls: 'acts' });
		const foot = el('div', { cls: 'foot' });
		const cur = { n, opened, saving: false, headText };
		headText();
		// B16: on a phone (no fine pointer) the editor gets no focus by itself, so that no keyboard pops up
		const focusIt = user && FINE;
		const editor = noteEditor(j, () => cur.saver?.changed(), { attach: () => editorUpload(cur, null), files: fs => editorUpload(cur, fs), focus: focusIt,
			tabs: x => ribbonTabs(() => cur.n, x) });
		cur.dispose = editor.dispose;
		cur.editor = editor;
		const keys = e => { // Ctrl+S anywhere in the editor (fields, switch, buttons)
			if (!((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's')) return;
			e.preventDefault();
			if (cur.saver.stopped) $('edit-ascopy')?.focus();
			else if (autosave) cur.saver.write(false, false, true);
			else saveEdit();
		};
		cur.focus = editor.focus;
		const ago = () => {
			if (cur.saver.state !== 'saved' || !autosave) { agoEl.textContent = ''; return; }
			const s = Math.max(0, Math.round((Date.now() - cur.saver.savedAt) / 1000));
			agoEl.textContent = ' · ' + (s < 5 ? L.eAgoNow : s < 60 ? fmt(L.eAgoS, String(s)) : fmt(L.eAgoM, String(Math.round(s / 60))));
		};
		let shown = '';
		const linksOf = b => [...new Set(String(b).match(/:\/[0-9a-f]{32}/g) || [])].sort().join();
		let links = linksOf(j.body), treeT = null;
		const show = (st, info) => {
			if (st === 'saved') { // a link added or removed: the tree's counts again (once, after the save)
				const l = linksOf(editor.getContent().body);
				if (l !== links) { links = l; clearTimeout(treeT); treeT = setTimeout(() => loadTree().catch(() => {}), 600); }
			}
			const text = st === 'saving' ? L.eSaving : st === 'saved' ? (autosave ? L.eSavedS : L.eNoChanges) : st === 'clean' ? L.eNoChanges
				: st === 'stopped' ? L.eStoppedS : st === 'held' ? L.eHeldS : autosave ? L.eUnsavedS : L.eUnsaved;
			if (!autosave) { if (st !== 'saving') say(text); }
			else if (st === 'saved' && Date.now() - spoken > 30000) say(text);
			if (text + st !== shown) { // the live region changes only with the state (a screen reader hears each state once)
				shown = text + st;
				status.textContent = '';
				status.className = st === 'saved' || st === 'clean' ? 'saved' : st === 'saving' ? 'saving' : 'unsaved';
				if (st === 'saving') status.append(el('span', { cls: 'spin', 'aria-hidden': 'true' }));
				else if (st === 'saved' && autosave) status.append(icon('ok'));
				status.append(text);
			}
			ago();
			const s = $('edit-save'), c = $('edit-cancel');
			if (s) {
				s.disabled = st === 'saving'; if (c) c.disabled = st === 'saving';
				s.textContent = '';
				if (st === 'saving') s.append(el('span', { cls: 'spin', 'aria-hidden': 'true' }), el('span', { text: L.eSaving }));
				else s.append(el('span', { text: L.eSave }));
			}
			if (st === 'stopped') { if (!$('edit-ascopy')) stoppedMessage(cur); }
			else if (st === 'held') { if (!$('edit-held')) heldMessage(cur); }
			else if (st === 'dirty' && $('edit-held')) editMessage(null);
			else if (st === 'error' && autosave && info) showSaveResult(cur, info);
			else if (st === 'saved' && autosave && ($('edit-held') || $('edit-msg')?.classList.contains('err'))) editMessage(null);
		};
		cur.saver = makeSaver({ id: n.id, ver: j.ver, base: j.base || { title: j.title, body: j.body }, getContent: editor.getContent, onState: show, post: j.post });
		const bar = () => {
			actions.textContent = '';
			foot.textContent = '';
			// B16: no "Fertig" and no "Abbrechen": the note stays in the editor; leaving saves (autosave) or asks
			if (autosave) foot.append(el('span', { text: L.eAutoFoot1 }), el('span', { text: L.eAutoFoot2 }));
			else {
				const save = el('button', { type: 'button', cls: 'btn pri', id: 'edit-save' }, el('span', { text: L.eSave }));
				save.addEventListener('click', saveEdit);
				actions.append(save);
				foot.append(el('span', { text: L.eOffFoot1 }), el('span', { text: L.eOffFoot2 }));
			}
			show(cur.saver.state);
		};
		sw.addEventListener('click', () => {
			autosave = !autosave;
			sw.setAttribute('aria-checked', String(autosave));
			save({ autosave }).catch(() => {}); // a setting of the account (all devices)
			bar();
			cur.saver.autosaveChanged();
		});
		ed = cur;
		pwaGone(); // the home screen message never covers the editor
		cur.tick = setInterval(() => { if (ed === cur) ago(); }, 5000);
		let editBox;
		const parts = [...editor.parts];
		parts.splice(parts.indexOf(editor.titleEl) + 1, 0, headEl); // B22: title, then its head line
		reader.append(
			// B31 (mockup): quick access (undo, redo) and the save state left; page history and "⋯" right (the other
			// actions of the note: the ribbon's tab "Notiz" and "⋯")
			el('div', { cls: 'head' }, el('div', { cls: 'btns erow' }, editor.quick, el('span', { cls: 'est' }, status, agoEl), el('span', { cls: 'sp' }),
				n.enc ? null : wide(el('button', { type: 'button', cls: 'btn ib', id: 'history-btn', title: L.history, 'aria-label': L.history, 'aria-expanded': 'false', 'aria-controls': 'hist',
					on: () => ($('hist') ? closeHistory(cur.n) : openHistory(cur.n)) }, icon('hist'))),
				...headButtons(n, true))),
			el('div', { id: 'edit-slot' }),
			editBox = el('div', { cls: 'edit' },
				el('div', { cls: 'bar' }, sw, helpButton('auto'), live, el('span', { cls: 'sp' }), actions),
				...parts,
				foot,
				root.dataset.versions === '0' ? el('div', { cls: 'warn', id: 'edit-noversions', role: 'note', text: L.eNoVersions }) : null,
				whyBox()));
		editBox.addEventListener('keydown', keys);
		bar();
		applyView();
		if (focusIt) editor.focus();
		else if (fid && $(fid) && reader.contains($(fid))) $(fid).focus();
		else if (fid === 'graph-btn') $('more-btn')?.focus(); // back from the network view: its entry in the editor is in "⋯"
		editorAttach(cur); // stage C: files dropped or pasted into the text field
	}

	function whyBox() {
		const list = (...items) => el('ul', {}, ...items.map(t => el('li', { text: t })));
		return el('details', { cls: 'why' }, el('summary', { text: L.whySum }), el('div', { cls: 'in' }, el('dl', {},
			el('dt', { text: L.whyGoal }), el('dd', { text: L.whyGoalT }),
			el('dt', { text: L.whyHow }), el('dd', { text: L.whyHowT }),
			el('dt', { text: L.eAuto }), el('dd', {}, list(L.whyAuto1, L.whyAuto2, L.whyAuto3)),
			el('dt', { text: L.whyProt }), el('dd', {}, list(L.whyProt1, L.whyProt2, L.whyProt3)),
			el('dt', { text: L.whyNot }), el('dd', {}, list(L.whyNot1, L.whyNot2, L.whyNot3, L.whyNot4)),
			el('dt', { text: L.whyNo }), el('dd', { text: L.whyNoT }))));
	}

	function editMessage(m) {
		const slot = $('edit-slot');
		if (!slot) return;
		slot.textContent = '';
		if (m) slot.append(m);
	}
	// Mockup as4: changed elsewhere while autosaving: stopped, nothing overwritten; save the own version as a copy or load the newer one.
	function stoppedMessage(cur) {
		const asCopy = el('button', { type: 'button', cls: 'lnk', id: 'edit-ascopy', text: L.eAsCopy });
		const reload = el('button', { type: 'button', cls: 'lnk', id: 'edit-reload', text: L.eReload });
		asCopy.addEventListener('click', () => saveEdit());
		reload.addEventListener('click', () => { if (ed !== cur) return; closeEditor(); openNote({ ...cur.n, updated: Date.now() }); });
		editMessage(message('warn', 'warn', bold(L.eStoppedB), ' ', L.eStoppedT, ' ', asCopy, ' · ', reload, ' ', L.eReloadT));
	}
	// Autosave held back a big deletion: one explicit click writes it (or type on, or leave with the question).
	function heldMessage(cur) {
		const go = el('button', { type: 'button', cls: 'lnk', id: 'edit-held-save', text: L.eHeldSave });
		go.addEventListener('click', () => { if (ed === cur) cur.saver.write(false, false, true); });
		const m = message('warn', 'warn', bold(L.eHeldB), ' ', L.eHeldT, ' ', go);
		editMessage(el('div', { id: 'edit-held' }, m));
	}
	function showSaveResult(cur, r) {
		const j = r.j || {};
		if (r.status === 423) {
			const retry = el('button', { type: 'button', cls: 'lnk', text: L.eRetry });
			retry.addEventListener('click', () => (autosave ? cur.saver.write(false) : saveEdit()));
			editMessage(message('infob', 'refresh', bold(L.eBusyB), ' ', L.eBusyT, ' ', retry));
		} else if (r.status === 429 && j.copyLimit === true) {
			editMessage(message('err', 'warn', bold(L.eFailB), ' ', L.eLimitT));
		} else if (r.status === 500 && j.reason === 'unconfirmed') {
			editMessage(message('err', 'warn', bold(L.eUnconfB), ' ', L.eUnconfT));
		} else if (r.status === 403 && REASON[j.reason]) {
			editMessage(message('err', 'lock', bold(L.eFailB), ' ', REASON[j.reason]));
		} else {
			editMessage(message('err', 'warn', bold(L.eFailB), ' ', fmt(L.eFailT, r.status ? 'HTTP ' + r.status : L.eNet)));
		}
	}

	/** "Speichern" (autosave off) and "Meine Fassung als Kopie speichern" (stopped): written, or the own text as a copy. */
	async function saveEdit() {
		if (!ed || ed.saving || !$('edit-body')) return;
		const cur = ed;
		cur.saving = true;
		const r = await cur.saver.write(true);
		cur.saving = false;
		if (ed !== cur) return;
		const c = $('edit-title')?.value ?? cur.n.title;
		if (r.status === 200 && r.j.ok === true) { // written, read back and checked by the server (the saver has its new version)
			// B16: the note stays in the editor; the message above it
			cur.n = { ...cur.n, title: c.replace(/[\r\n]+/g, ' '), updated: Date.now() };
			editMessage(message('okb', 'ok', bold(L.eSavedB), ' ', L.eSavedT));
			showList(5);
			return;
		}
		if (r.status === 409 && r.j.conflict === true && !r.j.stale) { // nothing overwritten: the text is a new note; show the newer version
			closeEditor();
			if (ID.test(r.j.copyId || '')) fresh.add(r.j.copyId);
			const copy = ID.test(r.j.copyId || '') ? el('a', { href: '#note=' + r.j.copyId, text: fmt(L.eQuote, String(r.j.copyTitle || '')) }) : null;
			openNote({ ...cur.n, updated: Date.now() }, message('warn', 'warn', bold(L.eConfB), ' ', L.eConfCopy, ' ', copy, '.', el('br'), L.eConfT), 'read');
			showList(5);
			loadTree().catch(() => {}); // the copy is one more note: counts in the tree (A5)
			return;
		}
		showSaveResult(cur, r);
	}
	const time = ms => new Date(ms).toLocaleTimeString(loc, { hour: '2-digit', minute: '2-digit' });

	// ---- Writing beyond the text (0.5 stage C; mockup nw1-nw3, mv1-mv3, tg, mn, up1, up2, img, imgrm, del1-del3) ----
	// New notes and notebooks, moving, tags, attachments, the trash. Every write button and menu entry only when the
	// admin allows editing (data-edit, the switch "Bearbeiten erlauben" covers all of them); the server checks each
	// write again (same protection as edit#save). Server values go in as text, never as HTML.
	const TEST = root.dataset.test === '1';
	const FINE = matchMedia('(pointer: fine)').matches; // dragging only with a mouse (not on phones)
	const PHONE = () => matchMedia('(max-width: 760px), (pointer: coarse)').matches;
	const nNotes = k => k === 1 ? L.entry1 : fmt(L.entries, k);
	const nSubs = k => k === 1 ? L.sub1 : fmt(L.subs, k);
	// 423 = Joplin, Nextcloud or another write of the tree is busy, nothing was written: asked again a few times.
	async function postJson(path, data, keepalive) {
		for (let k = 0; ; k++) {
			const r = await fetch(base + 'api/' + path, {
				method: 'POST', cache: 'no-store', credentials: 'same-origin', keepalive: !!keepalive, body: JSON.stringify(data ?? {}),
				headers: { 'X-Note4ALL': '1', requesttoken: token, 'Content-Type': 'application/json' },
			}).then(async x => ({ status: x.status, j: await x.json().catch(() => ({})) }), () => ({ status: 0, j: {} }));
			if (r.status !== 423 || k >= 3 || keepalive) return r;
			await new Promise(w => setTimeout(w, 1500));
		}
	}
	function writeError(r) {
		const j = r.j || {};
		if (r.status === 403) return ({ ...REASON, cycle: L.wCycle, name: L.wName, notfolder: L.wNotfolder, conflict: L.wConflict })[j.reason] || fmt(L.error, 'HTTP 403');
		if (r.status === 423) return L.eBusyB + ' ' + L.eBusyT;
		if (r.status === 404) return L.rGone;
		if (r.status === 507) return L.wQuota;
		if (r.status === 413 && j.reason === 'toomany') return fmt(L.wTooMany, String(j.max || ''));
		return fmt(L.error, r.status ? 'HTTP ' + r.status : L.eNet);
	}
	const folderPath = id => {
		const p = [];
		for (let x = id, k = 0; x && F.has(x) && k < 60; x = F.get(x).parent, k++) p.unshift(folderTitle(F.get(x)));
		return p.join(' › ');
	};
	const subCount = id => { let c = 0; const st = [...(kids.get(id) || [])]; while (st.length && c < 100000) { c++; st.push(...(kids.get(st.pop().id) || [])); } return c; };
	const firstFolder = () => (kids.get('') || [])[0]?.id || '';
	const selFolder = () => view.kind === 'folder' && F.has(view.id) ? view.id : '';
	/** The notebook of a new note: the one shown, else the open note's, else the first one. */
	const newFolder = () => selFolder() || (current && F.has(current.folder) ? current.folder : '') || firstFolder();

	/** A modal dialog like the share dialog: focus stays inside, Escape = cancel (busy(): not now), focus back after. */
	function modal({ id, title, body, foot, focus, role = 'dialog', busy, onClose, back, help }) {
		closeDialog(); closeMenu(); closePop(false); hideToast();
		const opener = back || document.activeElement;
		const h2 = el('h2', { id: id + '-t', text: title });
		const box = el('div', { cls: 'dlg', id, role, 'aria-modal': 'true', 'aria-labelledby': id + '-t', 'aria-describedby': id + '-b' },
			help ? el('div', { cls: 'dh' }, h2, helpButton(help)) : h2, el('div', { cls: 'bd', id: id + '-b' }, ...body), el('div', { cls: 'ft' }, ...foot));
		const ov = el('div', { cls: 'ov' }, box);
		let closed = false;
		const key = e => {
			if (!box.isConnected) return;
			if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (!busy?.()) close(); return; }
			if (e.key !== 'Tab') return;
			const fs = [...box.querySelectorAll('button,input,select,textarea,a[href],[tabindex="0"]')].filter(x => !x.disabled && x.getClientRects().length);
			if (!fs.length) return;
			const k = fs.indexOf(document.activeElement);
			e.preventDefault();
			fs[k < 0 ? (e.shiftKey ? fs.length - 1 : 0) : (k + (e.shiftKey ? fs.length - 1 : 1)) % fs.length].focus();
		};
		const close = (refocus = true) => {
			if (closed) return;
			closed = true;
			ov.remove();
			if (dlgEl === ov) dlgEl = null;
			document.removeEventListener('keydown', key, true);
			onClose?.();
			const to = typeof refocus === 'object' ? refocus : refocus ? opener : null;
			if (to?.isConnected) to.focus();
		};
		ov.addEventListener('click', e => { if (e.target === ov && !busy?.()) close(); });
		document.addEventListener('keydown', key, true);
		document.body.append(ov);
		dlgEl = ov;
		(focus || box.querySelector('input:not([type=file]):not([disabled]),button:not([disabled])'))?.focus();
		return { box, close };
	}
	const cancelButton = () => el('button', { type: 'button', cls: 'btn', text: L.eCancel });

	/** Notebook picker (mockup PICK): radios in tree order; current: "jetzt hier" and disabled; top: "Oberste Ebene". */
	function picker(o) {
		const box = el('div', { cls: 'pick', role: 'radiogroup', 'aria-label': o.label });
		const rows = [];
		const add = (id, title, depth, mark, path) => {
			const cur = id === o.current, off = cur || !!o.disabled?.(id);
			const inp = el('input', { type: 'radio', name: 'pk', value: id, disabled: off ? 'disabled' : null, checked: id === o.selected && !off ? 'checked' : null });
			inp.addEventListener('change', () => o.change?.());
			const lab = el('label', { vars: { '--ind': (8 + depth * 20) + 'px' } }, inp, mark, el('span', { cls: 'name', text: title }), cur ? el('span', { cls: 'cur', text: L.pickHere }) : null);
			lab.dataset.s = path.toLowerCase();
			rows.push(lab);
			box.append(lab);
		};
		if (o.top) add('', L.pickTop, 0, icon('folder'), '');
		const walk = (pid, d) => { for (const f of kids.get(pid) || []) { add(f.id, folderTitle(f), d, folderMark(f), folderPath(f.id)); if (d < 50) walk(f.id, d + 1); } };
		walk('', 0);
		return {
			el: box,
			value: () => box.querySelector('input:checked')?.value ?? null,
			search: q => { const s = q.toLowerCase(); for (const r of rows) r.hidden = !!s && !(r.dataset.s && r.dataset.s.includes(s)); },
			first: () => rows.find(r => !r.hidden && !r.firstChild.disabled)?.firstChild,
		};
	}

	// ---- C1: "+ Neu" (mockup nw1-nw3) ----
	function newButton() {
		if (!EDIT) return;
		const t = document.querySelector('#p2 .ptitle');
		const b = el('button', { type: 'button', cls: 'btn pri newb', id: 'new-btn', 'aria-haspopup': 'menu', 'aria-expanded': 'false' }, icon('plus'), el('span', { text: L.wNew }));
		b.addEventListener('click', () => {
			const sel = selFolder(), f = newFolder();
			menu({}, [
				{ label: L.wNewNote, icon: 'file', hint: f ? fmt(L.wIn, folderTitle(F.get(f))) : null, disabled: !f, run: () => newNote(f) },
				{ label: L.wNewNb, icon: 'folder', run: () => newFolderDialog('') },
				{ label: L.wNewSub, icon: 'folder', hint: sel ? fmt(L.wIn, folderTitle(F.get(sel))) : null, disabled: !sel, run: () => newFolderDialog(sel) },
			], b);
		});
		t.insertBefore(b, t.querySelector('.collapse'));
	}
	function newFolderDialog(parent, msg) {
		const name = el('input', { type: 'text', id: 'nb-name', cls: 'full', maxlength: '200', autocomplete: 'off' });
		const where = el('div', { cls: 'hint', id: 'nb-where' });
		const ok = el('button', { type: 'button', cls: 'btn pri', id: 'nb-ok', text: L.nbCreate });
		const err = el('div', { cls: 'err', role: 'alert', hidden: 'hidden' });
		const pk = picker({ label: L.nbWhere, top: true, selected: parent && F.has(parent) ? parent : '', change: () => upd() });
		const upd = () => {
			const v = pk.value();
			where.textContent = (v ? fmt(L.nbInSub, folderPath(v)) : L.nbTop) + ' ' + L.nbSync;
			ok.disabled = !name.value.trim() || v === null;
		};
		const cancel = cancelButton();
		let busy = false;
		const d = modal({ id: 'nb-dlg', title: parent ? L.wNewSub : L.nbTitle, focus: name, busy: () => busy,
			body: [msg ? el('div', { cls: 'infob', id: 'nb-msg', role: 'alert', text: msg }) : null, el('div', {}, el('label', { cls: 'lbl', for: 'nb-name', text: L.nbName }), name, el('div', { cls: 'hint', id: 'nb-rename', text: L.nbRename })),
				el('div', {}, el('span', { cls: 'lbl', text: L.nbWhere }), pk.el, where), err].filter(Boolean),
			foot: [cancel, ok] });
		cancel.addEventListener('click', () => d.close());
		name.addEventListener('input', upd);
		name.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); ok.click(); } });
		ok.addEventListener('click', async () => {
			if (ok.disabled || busy) return;
			busy = true; ok.disabled = true; err.hidden = true;
			const to = pk.value() || '';
			const r = await postJson('create/folder', { parent: to, title: name.value.trim() });
			busy = false;
			if (r.status === 200 && ID.test(r.j.id || '')) {
				d.close(false);
				toast(fmt(L.nbCreated, String(r.j.title || name.value.trim())));
				if (to) open.add(to);
				await loadTree().catch(fail);
				goFolder(r.j.id);
				document.querySelector(`#tree button.go[data-folder="${r.j.id}"]`)?.focus();
				return;
			}
			err.textContent = writeError(r); err.hidden = false; upd(); name.focus();
		});
		upd();
	}
	// ---- 0.5 E: rename a notebook; "Rückgängig" in the message renames it back (only if nobody renamed it meanwhile) ----
	function renameDialog(f) {
		const name = el('input', { type: 'text', id: 'rn-name', cls: 'full', maxlength: '200', autocomplete: 'off', value: f.title || '' });
		const ok = el('button', { type: 'button', cls: 'btn pri', id: 'rn-ok', text: L.rnOk });
		const err = el('div', { cls: 'err', role: 'alert', hidden: 'hidden' });
		const cancel = cancelButton();
		let busy = false;
		const upd = () => { ok.disabled = !name.value.trim() || name.value.trim() === (f.title || ''); };
		const d = modal({ id: 'rn-dlg', title: fmt(L.rnTitle, folderTitle(f)), help: 'rename', focus: name, busy: () => busy,
			body: [el('div', {}, el('label', { cls: 'lbl', for: 'rn-name', text: L.nbName }), name, el('div', { cls: 'hint', text: L.rnHint })), err], foot: [cancel, ok] });
		cancel.addEventListener('click', () => d.close());
		name.addEventListener('input', upd);
		name.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); ok.click(); } });
		ok.addEventListener('click', async () => {
			if (ok.disabled || busy) return;
			busy = true; ok.disabled = true; err.hidden = true;
			const r = await renameFolder(f.id, f.title || '', name.value.trim(), () => d.close(false));
			busy = false;
			if (r.status === 200 && r.j.ok === true) return;
			err.textContent = writeError(r); err.hidden = false; upd(); name.focus();
		});
		name.select();
		upd();
	}
	/** Writes the new name if the notebook still has `from`; on success the message with "Rückgängig". */
	async function renameFolder(id, from, to, done) {
		const r = await postJson('folder/' + id + '/rename', { title: to, from });
		if (r.status !== 200 || r.j.ok !== true) return r;
		done?.();
		const now = typeof r.j.title === 'string' ? r.j.title : to;
		// undo only to a name the server takes back (not empty, at most 200 characters, one line; critic E2 L5)
		const back = from.trim() !== '' && [...from.trim()].length <= 200 && !/[\x00-\x1f\x7f]/.test(from);
		toast(fmt(L.rnDone, from || L.untitled, now), back ? { label: L.undo, undo: true, run: () => renameFolder(id, now, from).then(b => { if (b.status !== 200) toast(writeError(b)); }) } : null);
		await loadTree().catch(fail);
		showList(3);
		return r;
	}
	/**
	 * New note (mockup nw3): the editor at once, cursor in the title; the file is made only by the first save
	 * (api/create/note through the saver's post hook), later saves are the normal edit#save with the returned id and
	 * version. Nothing typed: nothing created. pre: {title, body} of a share target: written only by "Speichern".
	 */
	let newSeq = 0;
	async function newNote(folder, pre = null, opts = {}) {
		if (!EDIT || !F.has(folder)) return;
		if (ed) { const was = ed; if (!(await leaveEdit())) return; if (ed === was) closeEditor(); }
		leaveShared(); closePop(false); $('hist')?.remove();
		const seq = ++newSeq;
		let made = null;
		selected = null; current = null;
		// the address no longer names the note shown before: else the tree, drawn again while the new note is written
		// (after a save, a tag, a slow answer), opened that note from the address and the new note's editor went away
		if (/^#note=/.test(location.hash)) history.replaceState(null, '', location.pathname + location.search);
		document.querySelectorAll('#list .row.sel').forEach(b => b.classList.remove('sel'));
		$('new-row')?.remove();
		const row = el('div', { cls: 'row sel fresh', id: 'new-row' }, el('span', { cls: 'ico', text: '📄' }),
			el('div', {}, el('div', { cls: 't', text: pre?.title || L.untitled }), el('div', { cls: 'm', text: L.wNotSaved })));
		if ($('notes-count')) $('notes-count').after(row); else $('list').prepend(row);
		const post = (id, c, ver, copy, keepalive) => {
			if (made) return postNote(made, c, ver, copy, keepalive);
			return postJson('create/note', { folder, title: c.title, body: c.body }, keepalive).then(r => {
				if (r.status !== 200 || !ID.test(r.j.id || '') || typeof r.j.ver !== 'string') return r;
				made = r.j.id;
				if (ed?.n.isNew === seq) ed.n.id = made; // the editor's note has its id now (Fertig, Abbrechen open it)
				fresh.add(made); selected = made;
				$('new-row')?.remove();
				history.replaceState(null, '', '#note=' + made);
				loadTree().catch(() => {}); showList(5);
				return { status: 200, j: { ok: true, ver: r.j.ver } };
			});
		};
		const was = autosave;
		if (pre) autosave = false; // a shared page is saved only when the user says so, never on its own
		renderEdit({ id: null, isNew: seq, folder, title: '', tags: [] }, { title: pre?.title || '', body: pre?.body || '', ver: '', editable: true, post, base: { title: '', body: '' }, auto: !pre?.title });
		if (ed?.n.isNew === seq) {
			if (pre) { ed.onClose = () => { autosave = was; }; ed.saver.changed(); $('edit-title')?.before(el('div', { cls: 'msg infob', id: 'st-hint', role: 'note', text: L.stHint })); }
			if (opts.text) { // a quick note (B11): the cursor in the text (the title follows its first line), also once the formatted editor is there
				const cur = ed, idle = () => { const a = document.activeElement; return !a || a === document.body || a.id === 'edit-body'; };
				cur.editor.focus();
				cur.editor.ready?.then(() => { if (ed === cur && idle()) cur.editor.focus(); });
			} else $('edit-title')?.focus();
		}
		level(3);
	}
	function newGone() { // a new note left before anything was written
		$('new-row')?.remove();
		const r = $('reader');
		r.textContent = '';
		r.append(el('div', { cls: 'empty', text: L.select }));
		level(2);
		$('new-btn')?.focus();
	}
	// Home screen shortcut "#new" and the share target (?st_title, st_text, st_url): once, after the first tree.
	let started = false;
	async function startup() {
		if (started) return;
		started = true;
		const u = new URL(location.href);
		const st = ['st_title', 'st_text', 'st_url'].map(k => (u.searchParams.get(k) || '').slice(0, 100000));
		const isNew = location.hash === '#new';
		if (!st.some(Boolean) && !isNew) return;
		history.replaceState(null, '', u.pathname); // the shared text does not stay in the address
		if (!EDIT) { toast(L.rDisabled); return; }
		// the notebook last used: the one of the note changed last, else the first one
		const r = await api('notes', { view: 'recent' }).catch(() => ({}));
		const last = (r.notes || []).map(x => x.folder).find(id => F.has(id));
		const f = last || firstFolder();
		if (!f) { newFolderDialog('', isNew ? L.newNoNb : L.stNoNb); return; } // never drop the shared text silently
		if (isNew) { newNote(f); return; }
		const text = st[2] && !st[1].includes(st[2]) ? [st[1], st[2]].filter(Boolean).join('\n\n') : st[1];
		newNote(f, { title: st[0].replace(/[\r\n]+/g, ' ').trim(), body: text });
	}

	// ---- C2: move (mockup mv1-mv3): drag on the computer, "Mehr → Verschieben …" everywhere ----
	function canMove(d, to) {
		if (d.kind === 'note') return !!to && F.has(to) && to !== d.folder;
		if (to && !F.has(to)) return false;
		return d.id !== to && !(to && isBelow(to, d.id)) && (F.get(d.id)?.parent || '') !== to; // no cycle, a real change
	}
	/** Writes the move; on success the message with "Rückgängig" (moves back to `from`). Answers the server's {status, j}. */
	async function move(kind, item, to, title) {
		// The note open in the editor: the move waits for a save on its way and no save starts before the move is
		// answered. The moved file's version becomes the saver's only if the server moved the version the editor has
		// (prev); else the note was changed elsewhere before: the saver stops (its next save would overwrite that change).
		const mine = kind === 'note' && ed?.n.id === item ? ed : null;
		const send = () => postJson(kind + '/' + item + '/move', kind === 'note' ? { folder: to } : { parent: to }).then(r => {
			if (mine && r.status === 200 && r.j.ok === true && typeof r.j.ver === 'string') {
				if (r.j.prev === mine.saver.ver()) mine.saver.setVer(r.j.ver); else mine.saver.stale();
			}
			return r;
		});
		const r = await (mine ? mine.saver.exclusive(send) : send());
		if (r.status !== 200 || r.j.ok !== true) return r;
		const from = typeof r.j.from === 'string' && (r.j.from === '' ? kind === 'folder' : ID.test(r.j.from)) ? r.j.from : null;
		const where = to ? folderTitle(F.get(to) || { title: '' }) : L.topLevel;
		toast(fmt(L.mvDone, title, where), from === null ? null : { label: L.undo, undo: true, run: () => move(kind, item, from, title).then(b => { if (b.status !== 200) toast(writeError(b)); }) });
		if (mine) { mine.n.folder = to; if (ed === mine) mine.headText(); } // moved while open in the editor: the head names the notebook
		if (kind === 'note' && current?.id === item) {
			current = { ...current, folder: to };
			const nb = $('note-nb');
			if (nb && F.has(to)) nb.textContent = fmt(L.inNotebook, folderTitle(F.get(to)));
		}
		if (to) open.add(to);
		await loadTree().catch(fail);
		showList(3);
		return r;
	}
	function moveDialog(kind, item, title, cur, o = {}) {
		const q = el('input', { type: 'search', id: 'mv-q', cls: 'full', placeholder: L.mvSearchPh, autocomplete: 'off' });
		const ok = el('button', { type: 'button', cls: 'btn pri', id: 'mv-ok', disabled: 'disabled', text: L.mvPick });
		const err = el('div', { cls: 'err', role: 'alert', hidden: 'hidden' });
		const pk = picker({ label: L.mvTarget, current: cur, top: kind === 'folder', change: () => upd(),
			disabled: kind === 'folder' ? id => !!id && (id === item || isBelow(id, item)) : null });
		const upd = () => {
			const v = pk.value();
			ok.disabled = v === null;
			ok.textContent = v === null ? L.mvPick : fmt(o.okText || L.mvTo, v ? folderTitle(F.get(v)) : L.pickTop);
		};
		const cancel = cancelButton();
		let busy = false;
		const d = modal({ id: 'mv-dlg', title: o.title || fmt(L.mvTitle, title), focus: q, busy: () => busy, back: o.back, help: 'move',
			body: [el('div', {}, el('label', { cls: 'lbl', for: 'mv-q', text: L.mvSearch }), q), pk.el,
				el('div', { cls: 'hint', text: o.hint ?? (kind === 'note' ? L.mvHintNote : L.mvHintNb) }), err],
			foot: [cancel, ok] });
		cancel.addEventListener('click', () => d.close());
		q.addEventListener('input', () => pk.search(q.value.trim()));
		q.addEventListener('keydown', e => {
			if (e.key === 'ArrowDown' || (e.key === 'Enter' && pk.value() === null)) { e.preventDefault(); const f = pk.first(); if (f) { f.checked = true; f.focus(); upd(); } }
			else if (e.key === 'Enter') { e.preventDefault(); ok.click(); }
		});
		pk.el.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); ok.click(); } });
		ok.addEventListener('click', async () => {
			const v = pk.value();
			if (v === null || busy) return;
			busy = true; ok.disabled = true; err.hidden = true;
			const r = await (o.run ? o.run(v) : move(kind, item, v, title));
			busy = false;
			if (r.status === 200) { d.close(); return; }
			err.textContent = writeError(r); err.hidden = false; upd();
		});
	}
	// Drag and drop (pointer: fine only): a note row or a notebook onto a notebook of the tree; a notebook onto the
	// heading "Notizbücher" = top level. Targets that would make no change or a cycle do not accept the drop.
	// 0.6 (B5/B8/B10): drag and drop is NAV's (nav.js): several items, badge, forbidden targets, line "between", the note
	// list as a target, hover opens a notebook, autoscroll, undo
	function dragSource(elm, item) { NAV.dragSource(elm, item); }
	function treeDrop() { NAV.treeDrop(); }
	// B35: a single note dragged from the list into the text of the note being edited (NAV gives it as text/plain too)
	const DRAG_T = 'application/x-note4all';
	const dragNote = () => NAV?.dragNote() || null;

	// ---- C3: tags at the note (mockup tg): "＋ Tag" with a combobox, × removes a tag from this note ----
	function noteTags(n) { const box = el('div', { cls: 'tags', id: 'note-tags' }); fillTags(box, n); return box; }
	function fillTags(box, n) {
		const had = box.contains(document.activeElement);
		box.textContent = '';
		const can = EDIT && !n.enc;
		for (const id of n.tags || []) {
			const c = tagChip(id);
			if (!c) continue;
			if (!can) { box.append(c); continue; }
			const label = fmt(L.tgRemove, '#' + (tagsById.get(id)?.title || ''));
			const rm = el('button', { type: 'button', cls: 'rm', 'aria-label': label, title: label, text: '×' });
			rm.addEventListener('click', e => { e.stopPropagation(); tagChange(n, { remove: id }); });
			box.append(el('span', { cls: 'tagx' }, c, rm));
		}
		if (can) box.append(el('button', { type: 'button', cls: 'addtag', id: 'tag-add', 'aria-haspopup': 'dialog', text: L.tgAdd, on: () => tagPopover(n) }));
		if (had && !box.contains(document.activeElement)) $('tag-add')?.focus();
	}
	let tagTimer = null;
	async function tagChange(n, body) {
		const r = await postJson('note/' + n.id + '/tags', body);
		if (r.status !== 200 || r.j.ok !== true) { toast(writeError(r)); return null; }
		let id = body.remove || body.add;
		if (body.create) {
			id = ID.test(r.j.tag?.id || '') ? r.j.tag.id : null;
			if (!id) return null;
			if (!tagsById.has(id)) tagsById.set(id, { id, title: String(r.j.tag.title || body.create), count: 0 });
		}
		const had = (n.tags || []).includes(id);
		n.tags = body.remove ? (n.tags || []).filter(x => x !== id) : had ? n.tags : [...(n.tags || []), id];
		const g = tagsById.get(id);
		if (g && had === !!body.remove) g.count = Math.max(0, (g.count || 0) + (body.remove ? -1 : 1));
		const box = $('note-tags');
		if (box && current?.id === n.id) fillTags(box, n);
		clearTimeout(tagTimer); // tree counts and list chips: once after a series of changes
		tagTimer = setTimeout(() => { loadTree().catch(() => {}); if (!ed) showList(); }, 900);
		return id;
	}
	let popEl = null;
	function closePop(refocus = true) {
		if (!popEl) return;
		const o = popEl;
		popEl = null;
		o.el.remove();
		document.removeEventListener('pointerdown', o.away, true);
		if (refocus) ($('tag-add') || o.opener)?.focus?.();
	}
	function tagPopover(n) {
		if (!EDIT || n.enc) return;
		closePop(false); closeMenu();
		const opener = $('tag-add') || document.activeElement;
		const q = el('input', { id: 'tg-q', role: 'combobox', 'aria-expanded': 'false', 'aria-controls': 'tg-l', 'aria-autocomplete': 'list', autocomplete: 'off', maxlength: '200' });
		const lst = el('ul', { id: 'tg-l', role: 'listbox', 'aria-label': L.tgList });
		const live = el('div', { cls: 'vh', role: 'status', id: 'tg-live' });
		const pop = el('div', { cls: 'pop', id: 'tag-pop', role: 'dialog', 'aria-label': L.tgEdit },
			el('div', { cls: 'dh' }, el('label', { cls: 'lbl', for: 'tg-q', text: L.tgAddLabel }), helpButton('tags')), q, lst, el('div', { cls: 'hint', text: L.tgHint }), live);
		let opts = [], act = 0;
		const add = async (body, title) => {
			const id = await tagChange(n, body);
			if (!id || !pop.isConnected) return;
			live.textContent = fmt(L.tgAdded, '#' + title);
			q.value = ''; act = 0; render(); q.focus();
		};
		const render = () => {
			const s = q.value.trim(), low = s.toLowerCase();
			const all = [...tagsById.values()].filter(g => !g.enc && typeof g.title === 'string');
			const free = all.filter(g => !(n.tags || []).includes(g.id));
			const starts = g => g.title.toLowerCase().startsWith(low) ? 1 : 0;
			const hits = free.filter(g => !low || g.title.toLowerCase().includes(low))
				.sort((a, b) => starts(b) - starts(a) || (b.count || 0) - (a.count || 0) || a.title.localeCompare(b.title)).slice(0, 8);
			opts = hits.map(g => ({ label: '#' + g.title, count: g.count || 0, run: () => add({ add: g.id }, g.title) }));
			if (s && !all.some(g => g.title.toLowerCase() === low)) opts.push({ create: s, run: () => add({ create: s }, s) });
			act = Math.max(0, Math.min(act, opts.length - 1));
			lst.textContent = '';
			opts.forEach((o, i) => {
				const li = el('li', { role: 'option', id: 'tg-o' + i, cls: i === act ? 'hl' : null, 'aria-selected': String(i === act) },
					o.create ? icon('plus') : el('span', { cls: 'tag', vars: { '--c': tagColor(o.label.slice(1)) }, text: o.label }),
					o.create ? el('span', { text: fmt(L.tgCreate, o.create) }) : el('span', { cls: 'm', text: nNotes(o.count) }));
				li.addEventListener('pointerdown', e => e.preventDefault()); // the field keeps the focus
				li.addEventListener('click', () => o.run());
				lst.append(li);
			});
			if (opts.length) q.setAttribute('aria-activedescendant', 'tg-o' + act); else q.removeAttribute('aria-activedescendant');
			q.setAttribute('aria-expanded', String(opts.length > 0));
			lst.querySelector('.hl')?.scrollIntoView({ block: 'nearest' });
		};
		q.addEventListener('input', () => { act = 0; render(); });
		q.addEventListener('keydown', e => {
			if (e.key === 'ArrowDown') { e.preventDefault(); act = Math.min(act + 1, opts.length - 1); render(); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); act = Math.max(act - 1, 0); render(); }
			else if (e.key === 'Enter') { e.preventDefault(); opts[act]?.run(); }
			else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closePop(); }
			else if (e.key === 'Tab') closePop(false);
		});
		document.body.append(pop);
		const r = opener.getBoundingClientRect?.() || { left: 20, bottom: 80 };
		pop.style.left = Math.max(8, Math.min(r.left, innerWidth - pop.offsetWidth - 8)) + 'px';
		pop.style.top = Math.max(8, Math.min(r.bottom + 4, innerHeight - 260)) + 'px';
		const away = e => { if (!pop.contains(e.target) && e.target !== opener) closePop(false); };
		document.addEventListener('pointerdown', away, true);
		popEl = { el: pop, away, opener };
		render();
		q.focus();
	}

	// ---- The note's head: "Anhang" and "Mehr" (mockup mn) ----
	const NARROW = () => matchMedia('(max-width: 760px)').matches; // the phone layout of the page's CSS
	const wide = x => { x?.classList.add('wide'); return x; };
	function headButtons(n, inEditor = false) {
		const out = [];
		if (EDIT && !n.enc && !inEditor) { // in the editor: the ribbon's tab "Einfügen" and "⋯"
			const a = el('button', { type: 'button', cls: 'btn wide', id: 'attach-btn' }, icon('clip'), el('span', { text: L.upBtn }));
			a.addEventListener('click', () => uploadDialog(n));
			out.push(a);
		}
		// "⋯": with editing (or the test features) always, else only on a phone (it holds the buttons left out there)
		const m = inEditor ? el('button', { type: 'button', cls: 'btn ib', id: 'more-btn', 'aria-haspopup': 'menu', 'aria-expanded': 'false', title: L.wMore, 'aria-label': L.wMore }, icon('more'))
			: el('button', { type: 'button', cls: 'btn', id: 'more-btn', 'aria-haspopup': 'menu', 'aria-expanded': 'false' }, icon('more'), el('span', { text: L.wMore }));
		m.addEventListener('click', () => moreMenu(n, m));
		m.addEventListener('keydown', e => { if (e.key === 'ArrowDown') { e.preventDefault(); moreMenu(n, m); } });
		const pair = helpPair(m, 'menu');
		if (!(EDIT || (TEST && !n.enc))) pair.classList.add('narrow');
		out.push(pair);
		return out;
	}
	function moreMenu(n, b) {
		const title = n.enc ? L.encrypted : (n.title || L.untitled);
		const ph = NARROW();
		menu({}, [
			ph || ed ? { label: L.open, icon: 'link', run: () => { location.href = joplinUrl(n.id); } } : null, // B31: in the editor not in the row
			(ph || ed) && !n.enc ? { label: L.copy, icon: 'copy', run: copyLink } : null,
			ph && !n.enc ? { label: W.view, run: () => viewPanel($('more-btn')) } : null,
			ph || ed ? '-' : null,
			// B16: the reading view on request (and back), printing from it
			EDIT && !n.enc && ed ? { label: L.readView, icon: 'note', run: () => toRead(n) } : null,
			EDIT && !n.enc && !ed && readFor === n.id ? { label: L.editView, icon: 'edit', run: () => { histBack = false; readFor = null; openNote(current?.id === n.id ? current : n, null, 'user'); } } : null,
			{ label: L.mPrint, icon: 'file', run: () => (ed ? toRead(n).then(ok => { if (ok && current) printNote(current); }) : printNote(n)) },
			'-',
			EDIT ? { label: L.mvMenu, icon: 'move', run: () => moveDialog('note', n.id, title, n.folder, { back: $('more-btn') }) } : null,
			EDIT && !n.enc ? { label: L.tgEdit, icon: 'tag', run: () => tagPopover(n) } : null,
			EDIT && !n.enc ? { label: L.upMenu, icon: 'clip', run: () => uploadDialog(n) } : null,
			!n.enc ? { label: L.history, icon: 'hist', run: () => { if (!$('hist')) openHistory(n); } } : null,
			!n.enc ? { label: G.menu, icon: 'graph', run: () => openGraph(n) } : null,
			TEST && !n.enc ? { label: L.exMenu, icon: 'export', hint: L.test, run: () => exportNote(n) } : null,
			'-',
			EDIT ? { label: L.trMenu, icon: 'trash', cls: 'red', run: () => trashNoteDialog(n) } : null,
		], b);
	}
	/** B16: from the editor to the reading view of the note (autosave writes first, else the question when changed). */
	async function toRead(n) {
		const was = ed;
		if (was) {
			if (!(await leaveEdit())) return false;
			const t = was.editor.getContent().title.replace(/[\r\n]+/g, ' ');
			if (ed === was) closeEditor();
			n = { ...(current?.id === n.id ? current : n), ...(t ? { title: t } : {}), ...(was.saver.savedAt > 0 ? { updated: was.saver.savedAt } : {}) };
		}
		openNote(n, null, 'read');
		$('more-btn')?.focus(); // the menu's button again (the old one went with the editor)
		return true;
	}
	async function exportNote(n) { // test feature: the note as a ZIP download (nothing changes in the sync folder)
		try {
			const r = await fetch(base + 'api/test/export?' + new URLSearchParams({ scope: 'note', id: n.id, format: 'zip', fm: '1' }), { ms: 300000, headers: { 'X-Note4ALL': '1' }, cache: 'no-store', credentials: 'same-origin' });
			if (!r.ok) { const why = r.status === 429 || r.status === 507 ? (await r.json().catch(() => ({}))).reason : ''; toast(r.status === 404 ? L.exNone : why === 'server' ? L.exServer : why === 'space' ? L.exSpace : r.status === 429 ? L.exBusy : fmt(L.error, 'HTTP ' + r.status)); return; }
			const name = /filename="?([^";]+)"?/.exec(r.headers.get('Content-Disposition') || '')?.[1] || 'note.zip';
			const url = URL.createObjectURL(await r.blob());
			const a = el('a', { href: url, download: name });
			document.body.append(a); a.click(); a.remove();
			setTimeout(() => URL.revokeObjectURL(url), 30000);
			const skipped = Number(r.headers.get('X-Note4ALL-Skipped') || 0);
			if (skipped) toast(fmt(L.exSkipped, String(skipped)));
		} catch (e) { toast(fmt(L.error, e.message)); }
	}

	// ---- C4: attachments (mockup up1, up2, img, imgrm) ----
	/**
	 * API for editors (the Markdown field here and a WYSIWYG editor): attachments of one note.
	 *   Attach.files(noteId, files, {append, keep, stopped(), onStart(i, file), onProgress(i, fraction), onDone(i, result)})
	 *     -> Promise<[result]>, result = {file, ok, status, j, error}. One request per file, one after the other.
	 *     append true: the server adds the link at the end of the note (read mode; j.ver = the note's new version);
	 *     false (an editor is open): only the attachment is written; the editor inserts j.markdown ("![name](:/id)")
	 *     at the cursor and its normal save writes the text. keep: keep photo data (default: the user's setting
	 *     prefs.keepMeta). error: a sentence for the user (too large, type with the PDF tip, photo data, quota …).
	 *   Attach.pick(noteId, {camera, images, append, keep}) -> Promise<[result]>: the user chooses files (camera: take a
	 *     photo, phones), then as files(); [] when nothing was chosen.
	 *   Attach.insert(textarea, [markdown]) puts the links at the cursor (own lines) and fires "input".
	 *   Attach.dialog(note, files, {append, back, done(results)}) shows the progress list (up2) while uploading.
	 */
	function sendFile(noteId, file, keep, append, onProgress) {
		return new Promise(done => {
			const x = new XMLHttpRequest(); // fetch has no upload progress
			const url = base + 'api/note/' + noteId + '/attach?' + new URLSearchParams({ name: file.name || 'file', keep: keep ? '1' : '0', append: append ? '1' : '0' });
			const t1 = performance.now(), log = st => diag('api', 'POST ' + diagPath(url) + ' ' + st + ' ' + Math.round(performance.now() - t1) + 'ms');
			x.open('POST', url);
			x.setRequestHeader('X-Note4ALL', '1');
			x.setRequestHeader('requesttoken', token);
			x.setRequestHeader('Content-Type', 'application/octet-stream');
			x.upload.onprogress = e => { if (e.lengthComputable) onProgress?.(e.loaded / e.total); };
			x.onload = () => { log(x.status); let j = {}; try { j = JSON.parse(x.responseText); } catch { /* not JSON */ } done({ status: x.status, j: j && typeof j === 'object' ? j : {} }); };
			x.onerror = x.onabort = e => { log(e?.type === 'abort' ? 'aborted' : 'network error'); done({ status: 0, j: {} }); };
			x.send(file);
		});
	}
	function attachError(r) {
		const j = r.j || {};
		if (r.status === 413) return fmt(L.upTooBig, String(Math.round((Number(j.max) || 20971520) / 1048576)));
		if (r.status === 415) return L.upType;
		if (r.status === 422) return L.upClean;
		if (r.status === 400) return L.upEmpty;
		return writeError(r);
	}
	const Attach = {
		async files(noteId, list, o = {}) {
			const keep = o.keep ?? prefs.keepMeta !== false;
			const fl = [...list], out = [];
			for (let i = 0; i < fl.length; i++) {
				if (o.stopped?.()) { out.push({ file: fl[i], ok: false, status: -1, j: {}, error: L.upStopped }); o.onDone?.(i, out[i]); continue; }
				o.onStart?.(i, fl[i]);
				const r = ID.test(noteId || '') ? await sendFile(noteId, fl[i], keep, !!o.append, f => o.onProgress?.(i, f)) : { status: 404, j: {} };
				const ok = r.status === 200 && ID.test(r.j.id || '') && typeof r.j.markdown === 'string';
				out.push({ file: fl[i], ok, status: r.status, j: r.j, error: ok ? '' : attachError(r) });
				o.onDone?.(i, out[i]);
			}
			return out;
		},
		pick(noteId, o = {}) {
			return new Promise(resolve => {
				const inp = el('input', { type: 'file', hidden: 'hidden', accept: o.camera || o.images ? 'image/*' : null, capture: o.camera ? 'environment' : null, multiple: o.camera ? null : 'multiple' });
				document.body.append(inp);
				let done = false;
				const end = files => { if (done) return; done = true; inp.remove(); resolve(files.length ? Attach.files(noteId, files, o) : []); };
				inp.addEventListener('change', () => end([...inp.files]));
				inp.addEventListener('cancel', () => end([]));
				inp.click();
			});
		},
		insert(ta, mds) {
			if (!mds.length) return;
			const s = ta.selectionStart ?? ta.value.length, e = ta.selectionEnd ?? s;
			const before = ta.value.slice(0, s), after = ta.value.slice(e);
			const text = (before && !before.endsWith('\n') ? '\n' : '') + mds.join('\n') + (after.startsWith('\n') ? '' : '\n');
			ta.setRangeText(text, s, e, 'end');
			ta.dispatchEvent(new Event('input', { bubbles: true }));
			ta.focus();
		},
		dialog: (n, files, o) => uploadProgress(n, files, o),
	};
	const mb = b => b < 1048576 ? kb(b) : (b / 1048576).toLocaleString(loc, { maximumFractionDigits: 1 }) + ' MB';
	function metaLine(j, keep) {
		if (!j.image) return '';
		const t = j.meta?.time ? (d => isNaN(d) ? String(j.meta.time) : date(d))(Date.parse(String(j.meta.time).replace(' ', 'T'))) : '';
		const parts = [t ? fmt(L.upTaken, t) : '', typeof j.meta?.lat === 'number' ? L.upPlace : ''].filter(Boolean);
		return parts.length ? parts.join(' · ') + ' (' + L.upKeptS + ')' : keep ? L.upNoMetaFound : L.upNoMeta;
	}
	/** Mockup up1: drop zone and file choice (computer) or camera / photos / file (phone), the photo-data switch. */
	/** o.insert(results) (the editor's toolbar): the files are not linked by the server; the editor inserts them at its cursor. */
	function uploadDialog(n, o = {}) {
		if (!EDIT || n.enc || !ID.test(n.id || '')) return;
		const keepSw = el('button', { type: 'button', cls: 'sw', id: 'up-keep', role: 'switch', 'aria-checked': String(prefs.keepMeta !== false), 'aria-describedby': 'up-keep-h', text: L.upKeep });
		keepSw.addEventListener('click', () => {
			const on = keepSw.getAttribute('aria-checked') !== 'true';
			keepSw.setAttribute('aria-checked', String(on));
			prefs.keepMeta = on;
			save({ keepMeta: on }).catch(() => {}); // remembered for the next time (a setting of the account)
		});
		const back = o.back || $('attach-btn') || $('more-btn');
		const go = files => {
			if (!files.length) return;
			const keep = keepSw.getAttribute('aria-checked') === 'true';
			uploadProgress(n, files, o.insert ? { append: false, keep, back, done: o.insert } : { append: true, keep, back });
		};
		const input = (id, o) => { const i = el('input', { type: 'file', id, hidden: 'hidden', ...o }); i.addEventListener('change', () => go([...i.files])); return i; };
		let pickers;
		if (PHONE()) {
			const cam = input('up-cam-in', { accept: 'image/*', capture: 'environment' }), ph = input('up-photos-in', { accept: 'image/*', multiple: 'multiple' }), fi = input('up-file-in', { multiple: 'multiple' });
			const b = (id, ic, text, inp, cls = '') => el('button', { type: 'button', cls: 'btn big ' + cls, id, on: () => inp.click() }, icon(ic), el('span', { text }));
			pickers = [el('div', { cls: 'camrow' }, b('up-cam', 'cam', L.upCam, cam, 'pri'), b('up-photos', 'img', L.upPhotos, ph)), b('up-file', 'file', L.upFiles, fi), cam, ph, fi];
		} else {
			const fi = input('up-file-in', { multiple: 'multiple' });
			const choose = el('button', { type: 'button', cls: 'btn pri', id: 'up-choose', on: () => fi.click() }, icon('file'), el('span', { text: L.upChoose }));
			const drop = el('div', { cls: 'drop' }, el('b', { text: L.upDrop }), L.upOr + ' ', choose, ' ' + L.upMany, fi);
			drop.addEventListener('dragover', e => { e.preventDefault(); drop.classList.add('over'); });
			drop.addEventListener('dragleave', () => drop.classList.remove('over'));
			drop.addEventListener('drop', e => { e.preventDefault(); drop.classList.remove('over'); go([...(e.dataTransfer?.files || [])]); });
			pickers = [drop];
		}
		const cancel = cancelButton();
		const d = modal({ id: 'up-dlg', title: fmt(L.upTitle, n.title || L.untitled), back, help: 'attach',
			body: [...pickers, el('div', { cls: 'hint', text: L.upAllowed }),
				el('div', { cls: 'geo' }, keepSw, el('div', { cls: 'hint', id: 'up-keep-h' }, el('b', { text: L.upOnL }), ' ', L.upOn, el('br'), el('b', { text: L.upOffL }), ' ', L.upOff, el('br'), L.upRemember))],
			foot: [cancel] });
		cancel.addEventListener('click', () => d.close());
	}
	/** Mockup up2: one line per file (waiting, %, inserted with the photo data, not inserted with the reason). */
	function uploadProgress(n, files, o) {
		let stop = false, running = true;
		const rows = files.map(f => {
			const st = el('span', { cls: 'fst', text: L.upWait });
			return { st, li: el('li', {}, el('span', {}, icon(/^image\//.test(f.type) ? 'img' : 'file'), ' ' + (f.name || 'file') + ' · ' + mb(f.size)), st) };
		});
		const live = el('div', { cls: 'vh', role: 'status' });
		const stopB = el('button', { type: 'button', cls: 'btn', id: 'up-stop', text: L.upStop });
		const doneB = el('button', { type: 'button', cls: 'btn pri', id: 'up-done', text: L.upDone, disabled: 'disabled' });
		let wrote = false;
		const d = modal({ id: 'up-dlg', title: fmt(L.upTitle, n.title || L.untitled), back: o.back, focus: stopB,
			busy: () => { if (running) { stop = true; stopB.disabled = true; } return running; }, // Escape while sending = stop the rest
			onClose: () => {
				if (o.append && wrote && current?.id === n.id && !ed) { openNote(current); $('attach-btn')?.focus(); showList(3); }
			},
			body: [el('ul', { cls: 'files' }, ...rows.map(x => x.li)), el('div', { cls: 'hint', text: L.upEach }), live],
			foot: [stopB, doneB] });
		stopB.addEventListener('click', () => { stop = true; stopB.disabled = true; });
		doneB.addEventListener('click', () => d.close());
		return Attach.files(n.id, files, {
			append: o.append, keep: o.keep, stopped: () => stop,
			onStart: i => {
				const x = rows[i];
				x.st.textContent = '0 %';
				x.bar = el('span', { cls: 'prog', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': '0', 'aria-label': fmt(L.upSending, files[i].name || '') }, el('i'));
				x.li.append(x.bar);
			},
			onProgress: (i, f) => {
				const x = rows[i], p = Math.round(f * 100);
				x.st.textContent = p + ' %';
				if (x.bar) { x.bar.setAttribute('aria-valuenow', String(p)); x.bar.firstChild.style.width = p + '%'; }
			},
			onDone: (i, r) => {
				const x = rows[i];
				x.bar?.remove();
				x.st.className = 'fst ' + (r.ok ? 'good' : 'bad');
				x.st.textContent = r.ok ? L.upOk : L.upBad;
				const m = r.ok ? metaLine(r.j, o.keep) : r.error;
				if (m) x.li.append(el('span', { cls: 'fm' + (r.ok ? '' : ' bad'), text: m }));
				if (r.ok) wrote = true;
				live.textContent = (files[i].name || '') + ': ' + (r.ok ? L.upOk : L.upBad + ' – ' + r.error);
			},
		}).then(res => {
			running = false;
			stopB.disabled = true; doneB.disabled = false;
			o.done?.(res);
			if (!o.append && res.every(r => r.ok)) d.close(); // in the editor: all inserted, back to the text
			else if (doneB.isConnected) doneB.focus();
			return res;
		});
	}
	/** The formatted editor (W): its toolbar button (files null: the dialog with the photo-data switch) and files pasted
	 * or dropped into it (the remembered photo-data setting): uploaded without a link (append=0), inserted at the cursor. */
	function editorUpload(cur, files) {
		if (!EDIT || ed !== cur) return;
		if (!ID.test(cur.n.id || '') && cur.saver.busy()) { cur.saver.exclusive(() => null).then(() => editorUpload(cur, files)); return; } // its first save (create) on its way
		if (!ID.test(cur.n.id || '')) { toast(L.upSaveFirst); return; }
		const back = cur.editor.area();
		const insert = res => { if (ed === cur) cur.editor.insert(res); };
		if (files) { if (files.length) uploadProgress(cur.n, pastedNames(files), { append: false, keep: prefs.keepMeta !== false, back, done: insert }); }
		else uploadDialog(cur.n, { insert, back });
	}
	// Files dropped into the editor's text field or pasted (a screenshot with Ctrl+V): uploaded, links at the cursor.
	function editorAttach(cur) {
		const ta = $('edit-body');
		if (!ta || !EDIT || ta.dataset.attach) return;
		ta.dataset.attach = '1';
		const up = files => {
			if (!files.length) return;
			if (!ID.test(cur.n.id || '')) { toast(L.upSaveFirst); return; }
			const s = ta.selectionStart, e = ta.selectionEnd;
			uploadProgress(cur.n, files, { append: false, keep: prefs.keepMeta !== false, back: ta, done: res => {
				if (ed !== cur || !ta.isConnected) return;
				ta.setSelectionRange(s, e);
				Attach.insert(ta, res.filter(r => r.ok).map(r => r.j.markdown));
			} });
		};
		const hasFiles = dt => [...(dt?.types || [])].includes('Files');
		ta.addEventListener('paste', e => { const fs = [...(e.clipboardData?.files || [])]; if (!fs.length) return; e.preventDefault(); up(pastedNames(fs)); });
		ta.addEventListener('dragover', e => { if (hasFiles(e.dataTransfer)) { e.preventDefault(); ta.classList.add('over'); } });
		ta.addEventListener('dragleave', () => ta.classList.remove('over'));
		ta.addEventListener('drop', e => {
			ta.classList.remove('over');
			const fs = [...(e.dataTransfer?.files || [])];
			if (!fs.length) return;
			e.preventDefault();
			up(fs);
		});
	}
	// Links in the note (they navigate this page, target=_top): #maps = choose the map service, #unlink=<note>/<res>.
	function writeHash() {
		const h = location.hash;
		const m = /^#unlink=([0-9a-f]{32})\/([0-9a-f]{32})$/.exec(h);
		if (h !== '#maps' && !m) return false;
		history.replaceState(null, '', selected ? '#note=' + selected : location.pathname + location.search);
		if (h === '#maps') mapsDialog();
		else if (EDIT && m[1] === selected && !ed && current) unlinkDialog(current, m[2]);
		return true;
	}
	function mapsDialog() {
		const svc = [['osm', L.mapOsm], ['google', L.mapGoogle], ['apple', L.mapApple]].concat(prefs.ncMaps ? [['ncmaps', L.mapNc]] : []);
		const cur = svc.some(s => s[0] === prefs.maps) ? prefs.maps : 'osm';
		const radios = svc.map(([v, t]) => el('label', { cls: 'opt' }, el('input', { type: 'radio', name: 'maps', value: v, checked: v === cur ? 'checked' : null }), el('span', { text: t })));
		const ok = el('button', { type: 'button', cls: 'btn pri', id: 'maps-ok', text: L.mapSave });
		const err = el('div', { cls: 'err', role: 'alert', hidden: 'hidden' });
		const cancel = cancelButton();
		const back = document.querySelector('#reader iframe') ? $('more-btn') || $('edit-note') : null;
		const d = modal({ id: 'maps-dlg', title: L.mapTitle, back, help: 'maps',
			body: [el('fieldset', { cls: 'opts' }, el('legend', { cls: 'lbl', text: L.mapWhich }), ...radios), el('div', { cls: 'hint', text: L.mapHint }), err],
			foot: [cancel, ok], focus: radios.find(r => r.firstChild.checked)?.firstChild });
		cancel.addEventListener('click', () => d.close());
		ok.addEventListener('click', async () => {
			const v = d.box.querySelector('input[name=maps]:checked')?.value;
			if (!v || v === cur) { d.close(); return; }
			ok.disabled = true;
			try {
				const r = await save({ maps: v });
				prefs.maps = r?.maps || v;
				d.close();
				toast(L.mapSaved);
				if (current && !ed && location.hash === '#note=' + current.id) openNote(current); // the place links point to the new service
			} catch (e) { err.textContent = fmt(L.error, e.message); err.hidden = false; ok.disabled = false; }
		});
	}
	function unlinkDialog(n, res) {
		const ok = el('button', { type: 'button', cls: 'btn redf', id: 'unlink-ok', text: L.ulOk });
		const err = el('div', { cls: 'err', role: 'alert', hidden: 'hidden' });
		const cancel = cancelButton();
		let busy = false;
		const d = modal({ id: 'unlink-dlg', role: 'alertdialog', title: L.ulTitle, body: [el('p', { text: L.ulBody }), err], foot: [cancel, ok], focus: cancel, busy: () => busy, back: $('more-btn') });
		cancel.addEventListener('click', () => d.close());
		ok.addEventListener('click', async () => {
			busy = true; ok.disabled = true;
			const r = await postJson('note/' + n.id + '/unlink', { resource: res });
			busy = false;
			if (r.status === 200 && r.j.ok === true) {
				d.close(false);
				toast(r.j.removed === 0 ? L.ulNone : L.ulDone);
				// shown again only if the user is still on this note (a link clicked meanwhile wins)
				if (current?.id === n.id && !ed && location.hash === '#note=' + n.id) { openNote(current); $('more-btn')?.focus(); }
				return;
			}
			err.textContent = writeError(r); err.hidden = false; ok.disabled = false;
		});
	}

	// ---- C5: the trash (mockup del1-del3). Only Joplin deletes for good. ----
	/**
	 * Before the note open in the editor goes (trash of it or of its notebook): leave the editor as on any other way
	 * out (autosave writes, else Save / Discard / Cancel), then show the note. false: the user stays in the editor.
	 */
	/** A write that changes the file of the note open in the editor (0.6: its marks): it waits for a save on its way and
	 * no save starts meanwhile; the new version becomes the saver's if the server changed the version the editor has
	 * (prev), else the saver stops (changed elsewhere before: its next save would overwrite that change). */
	function aroundEditor(id, send) {
		const mine = ed?.n.id === id ? ed : null;
		if (!mine) return send();
		return mine.saver.exclusive(() => send().then(r => {
			if (r.status === 200 && r.j?.ok === true && typeof r.j.ver === 'string' && r.j.ver) { if (r.j.prev === mine.saver.ver()) mine.saver.setVer(r.j.ver); else mine.saver.stale(); }
			return r;
		}));
	}
	async function leaveEditorFor(hit) {
		if (!ed || !hit(ed.n)) return true;
		const was = ed;
		if (!(await leaveEdit())) return false;
		if (ed === was) { closeEditor(); if (ID.test(was.n.id || '')) openNote({ ...was.n, updated: Date.now() }, null, 'read'); else newGone(); }
		return true;
	}
	async function trashNoteDialog(n) {
		if (!(await leaveEditorFor(e => e.id === n.id))) return;
		const title = n.enc ? L.encrypted : (n.title || L.untitled);
		const ok = el('button', { type: 'button', cls: 'btn redf', id: 'del-ok' }, icon('trash'), el('span', { text: L.trOk }));
		const err = el('div', { cls: 'err', role: 'alert', hidden: 'hidden' });
		const cancel = cancelButton();
		let busy = false;
		// the default button (Enter) is "Move to trash": nothing is lost, the message right after offers to undo it
		const d = modal({ id: 'del-dlg', role: 'alertdialog', title: fmt(L.trNoteT, title), focus: ok, busy: () => busy, help: 'trash',
			body: [el('p', { text: L.trNoteB }), el('div', { cls: 'infob', text: L.trFinal }), err], foot: [cancel, ok] });
		cancel.addEventListener('click', () => d.close());
		ok.addEventListener('click', async () => {
			busy = true; ok.disabled = true;
			const r = await postJson('note/' + n.id + '/trash', {});
			busy = false;
			if (r.status !== 200 || r.j.ok !== true) { err.textContent = writeError(r); err.hidden = false; ok.disabled = false; return; }
			d.close(false);
			// the focus goes on with the note that is now in its place in the list (as OneNote selects the next page)
			const at = [...document.querySelectorAll('#list .row[data-note]')].findIndex(x => x.dataset.note === n.id);
			afterTrash(fmt(L.trDone, title), { kind: 'note', id: n.id, title }, current?.id === n.id, at);
		});
	}
	async function trashFolderDialog(f) {
		if (!(await leaveEditorFor(e => !!e.folder && (e.folder === f.id || isBelow(e.folder, f.id))))) return;
		const title = folderTitle(f), subs = subCount(f.id);
		const ok = el('button', { type: 'button', cls: 'btn redf', id: 'del-ok' }, icon('trash'), el('span', { text: L.trNbOk }));
		const err = el('div', { cls: 'err', role: 'alert', hidden: 'hidden' });
		const cancel = cancelButton();
		let busy = false;
		const d = modal({ id: 'del-dlg', role: 'alertdialog', title: fmt(L.trNbT, title), focus: cancel, busy: () => busy, help: 'trash',
			body: [el('p', { text: fmt(L.trNbB, nNotes(f.total || 0), nSubs(subs)) }), el('div', { cls: 'infob', text: L.trNbFinal }), err], foot: [cancel, ok] });
		cancel.addEventListener('click', () => d.close());
		ok.addEventListener('click', async () => {
			busy = true; ok.disabled = true;
			const r = await postJson('folder/' + f.id + '/trash', {});
			busy = false;
			if (r.status !== 200 || r.j.ok !== true) { err.textContent = writeError(r); err.hidden = false; ok.disabled = false; return; }
			d.close(false);
			const inside = id => id === f.id || isBelow(id, f.id);
			if (view.kind === 'folder' && inside(view.id)) view = { kind: 'view', view: 'all' };
			afterTrash(fmt(L.trDone, title), { kind: 'folder', id: f.id, title }, !!current && F.has(current.folder) && inside(current.folder));
		});
	}
	async function afterTrash(text, it, closeNote, at = -1) {
		toast(text, EDIT ? { label: L.undo, undo: true, run: () => untrash(it) } : null);
		if (closeNote) { closePop(false); if (ed) closeEditor(); selected = null; current = null; newGone(); history.replaceState(null, '', location.pathname + location.search); }
		await loadTree().catch(fail);
		const lost = () => !document.activeElement || document.activeElement === document.body;
		const refocus = () => {
			if (!lost()) return;
			const rows = [...$('list').querySelectorAll('.row[data-note] button.go')];
			((at >= 0 && rows.length ? rows[Math.min(at, rows.length - 1)] : null) || $('list').querySelector('button.go') || $('tree').querySelector('button.go'))?.focus();
		};
		if (at >= 0) document.activeElement?.blur(); // the dialog gave it back to "+ Neu" or the removed row: on to the list
		await showList(3);
		refocus();
		setTimeout(refocus, 800); // the list may be drawn once more (the index was busy)
	}
	const getTrash = async () => {
		try {
			const r = await fetch(base + 'api/trash', { headers: { 'X-Note4ALL': '1' }, cache: 'no-store', credentials: 'same-origin', col: 'list' });
			if (!r.ok) throw new Error('trash: HTTP ' + r.status);
			return await r.json();
		} catch (e) { throw e instanceof Error ? e : new Error(L.eNet); }
	};
	let trashed = [];
	async function trashList() {
		const my = ++listToken;
		const box = $('list');
		const j = await getTrash();
		if (my !== listToken) return;
		trashed = [...(j.folders || []).map(f => ({ ...f, kind: 'folder' })), ...(j.notes || []).map(x => ({ ...x, kind: 'note' }))]
			.filter(x => ID.test(x.id || ''))
			.concat((j.groups || []).filter(g => /^[1-9][0-9]{0,15}$/.test(g.time || '')).map(g => ({ ...g, kind: 'group', id: 'g' + g.time, title: '' })))
			.sort((a, b) => (b.deleted || b.updated || 0) - (a.deleted || a.updated || 0));
		box.textContent = '';
		box.append(el('div', { cls: 'sec', id: 'notes-count', text: fmt(L.trIn, trashed.length) }));
		if (!trashed.length) box.append(el('div', { cls: 'empty', text: L.trEmpty }));
		for (const it of trashed) {
			const go = el('button', { type: 'button', cls: 'go', 'data-id': it.id }, el('span', { cls: 'ico', text: it.kind === 'note' ? '📄' : it.kind === 'group' ? '🗂' : '📁' }),
				el('div', {}, el('div', { cls: 't', text: trashTitle(it) }), el('div', { cls: 'm', text: trashMeta(it) })));
			go.addEventListener('click', () => openTrashed(it));
			box.append(el('div', { cls: 'row' + (selected === it.id ? ' sel' : ''), 'data-trash': it.id }, go));
		}
		box.append(el('div', { cls: 'm pad', id: 'trash-hint', text: L.trHint }));
	}
	const trashTitle = it => it.kind === 'group' ? fmt(L.tgRow, [nNotes(it.notes || 0), it.folders ? nSubs(it.folders) : ''].filter(Boolean).join(', '))
		: it.kind === 'folder' ? fmt(L.trNbRow, it.title || L.untitled, nNotes(it.notes || 0) + ', ' + nSubs(it.folders || 0)) : (it.title || L.untitled);
	const trashFrom = it => it.kind === 'group' ? (it.folderTitle || '') : it.kind === 'note' ? (it.folderTitle ? (it.folderGone ? fmt(L.trGone, it.folderTitle) : it.folderTitle) : '') : (it.parentTitle || '');
	const trashMeta = it => [fmt(L.trWhen, date(it.deleted || it.updated)), trashFrom(it) ? fmt(L.trFrom, trashFrom(it)) : ''].filter(Boolean).join(' · ');
	function openTrashed(it) {
		if (ed) { leaveThen(() => openTrashed(it)); return; }
		closePop(false);
		selected = it.id; current = null;
		document.querySelectorAll('#list .row.sel').forEach(b => b.classList.remove('sel'));
		document.querySelector(`#list .row[data-trash="${it.id}"]`)?.classList.add('sel');
		const reader = $('reader');
		reader.textContent = '';
		const restore = EDIT ? el('button', { type: 'button', cls: 'btn pri', id: 'untrash' }, icon('restore'), el('span', { text: L.trRestore })) : null;
		restore?.addEventListener('click', () => untrash(it, restore));
		const from = trashFrom(it);
		reader.append(el('div', { cls: 'head' }, el('h2', { text: trashTitle(it) }), el('div', { cls: 'm', text: [fmt(L.trSince, date(it.deleted || it.updated)), from ? fmt(L.trBefore, from) : ''].filter(Boolean).join(' · ') })),
			el('div', { cls: 'msg infob', role: 'note' }, icon('trash'), el('div', {}, it.kind === 'note' ? L.trReadOnly : it.kind === 'group' ? (it.run ? L.tgInfo : L.tgInfoSame) : L.trNbInfo, ' ', restore)),
			it.kind === 'group' ? el('ul', { id: 'tg-items' }, ...(it.items || []).filter(x => ID.test(x.id || '')).map(x => {
				// one of them alone (e.g. notes Joplin deleted together, of which only one should come back; critic E2 M2)
				const one = EDIT ? el('button', { type: 'button', cls: 'btn', 'data-restore': x.id, text: L.trRestore }) : null;
				one?.addEventListener('click', () => untrash({ kind: x.kind, id: x.id, title: x.title }, one));
				return el('li', {}, el('span', { text: (x.kind === 'folder' ? '📁 ' : '📄 ') + (x.title || L.untitled) }), one ? ' ' : '', one);
			})) : '',
			it.kind === 'note' ? el('iframe', { title: L.note, referrerpolicy: 'no-referrer', sandbox: 'allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-modals', src: base + 'note/' + it.id + '?trash=1' }) : '');
		applyView();
		level(3);
	}
	/** Restores from the trash; a note whose notebook is gone asks where to (409 parent). */
	async function untrash(it, btn, folder) {
		if (it.kind === 'group') return untrashGroup(it, btn);
		if (btn) btn.disabled = true;
		const at = location.hash;
		const r = await postJson(it.kind + '/' + it.id + '/untrash', folder ? { folder } : {});
		if (btn?.isConnected) btn.disabled = false;
		if (r.status === 409 && r.j.reason === 'parent' && it.kind === 'note' && !folder) {
			moveDialog('note', it.id, it.title || L.untitled, null, { title: fmt(L.trWhereT, it.title || L.untitled), okText: L.trTo, hint: L.trWhereHint, back: btn,
				run: to => untrash(it, null, to) });
			return r;
		}
		if (r.status !== 200 || r.j.ok !== true) { if (!folder) toast(writeError(r)); return r; }
		const to = it.kind === 'note' ? r.j.folder : null;
		toast(it.kind === 'folder' && r.j.top ? fmt(L.trRestoredTop, it.title || L.untitled) : to && F.has(to) ? fmt(L.trRestoredIn, it.title || L.untitled, folderTitle(F.get(to))) : fmt(L.trRestored, it.title || L.untitled));
		await loadTree().catch(fail);
		if (view.kind === 'view' && view.view === 'trash') showList();
		if (location.hash !== at || selected !== it.id) return r; // the user went elsewhere meanwhile
		if (it.kind === 'note') openNote({ id: it.id, title: it.title || '', folder: to || '', updated: Date.now(), tags: [] });
		else newGone();
		return r;
	}

	/** 0.5 E: what went into the trash together without its notebook (an interrupted notebook trash), back as a whole. */
	async function untrashGroup(it, btn) {
		if (btn) btn.disabled = true;
		const r = await postJson('trash/restore', { time: it.time });
		if (btn?.isConnected) btn.disabled = false;
		if (r.status !== 200 || r.j.ok !== true) { toast(writeError(r)); return r; }
		toast(r.j.left ? fmt(L.tgLeft, String(r.j.left)) : fmt(L.tgDone, [nNotes(r.j.notes || 0), r.j.folders ? nSubs(r.j.folders) : ''].filter(Boolean).join(', ')));
		await loadTree().catch(fail);
		if (view.kind === 'view' && view.view === 'trash') showList();
		if (selected === it.id) newGone();
		return r;
	}

	// ---- Home screen (PWA stage 1; mockup state h): a hint in narrow browser windows, not in the installed app ----
	// 0.5 M4: a small message at the bottom, once (shown = done, a Nextcloud user setting), gone after 20 s unless
	// the user opened "So geht's"; never while a note is edited (it would cover the text).
	function pwaHint() {
		if (!prefs.pwaHint || ed || !matchMedia('(max-width:760px)').matches || matchMedia('(display-mode: standalone)').matches || navigator.standalone) return;
		prefs.pwaHint = false;
		save({ pwaHint: false }).catch(() => {});
		// one line with "So geht's" and ✕; the steps and what it means (nothing on the phone, needs internet) open below
		const how = el('div', { cls: 'how', hidden: 'hidden' }, el('p', { text: L.pwaT }), el('ol', {}, el('li', { text: L.pwaAndroid }), el('li', { text: L.pwaIos })));
		const show = el('button', { type: 'button', cls: 'lnk', text: L.pwaHow, 'aria-expanded': 'false' });
		const hide = el('button', { type: 'button', cls: 'x', text: '✕', title: L.pwaHide, 'aria-label': L.pwaHide });
		const box = el('div', { id: 'pwa-hint', role: 'note' }, el('div', { cls: 't' }, el('b', { text: L.pwaB }), ' ', show), hide, how);
		const gone = () => { clearTimeout(t); box.remove(); };
		const t = setTimeout(() => { if (how.hidden && !box.contains(document.activeElement)) gone(); }, 20000);
		show.addEventListener('click', () => { how.hidden = !how.hidden; show.setAttribute('aria-expanded', String(!how.hidden)); });
		hide.addEventListener('click', gone);
		pwaGone = gone;
		document.body.append(box);
	}
	let pwaGone = () => {};

	// ---- 0.6: after the update, admins see once how to switch the Joplin web app on (it is off by default now) ----
	// Shown until the admin closes it with ✕ (a Nextcloud user setting) or switches the web app on; the server decides
	// whether it is due (prefs.webAppHint) and gives the link to the admin settings.
	function webAppHint() {
		if (!prefs.webAppHint || !prefs.webAppAdmin) return;
		const hide = el('button', { type: 'button', cls: 'x', text: '✕', title: L.waHide, 'aria-label': L.waHide });
		const box = el('div', { id: 'wa-hint', role: 'note' }, el('div', { cls: 't' }, el('b', { text: L.waB }), ' ', el('span', { text: L.waT }), ' ',
			el('a', { href: prefs.webAppAdmin, cls: 'lnk', text: L.waLink })), hide);
		hide.addEventListener('click', () => {
			prefs.webAppHint = false;
			box.remove();
			save({ webAppHint: false }).catch(() => {});
		});
		document.body.append(box);
	}

	// ---- Help (0.5, E1): an (i) button next to each main function opens a short text and a link to the guide ----
	// A non-modal dialog next to the button: focus goes into it, Escape or ✕ closes it and puts the focus back on the
	// button; a click outside or leaving it with Tab closes it as well. Texts from the server, put in as text only;
	// the guide's address is the server's (GitHub, the user's language) with a fixed section name.
	const HELP = L.help || {};
	let help = null; // { pop, btn }
	function helpButton(key) {
		const h = HELP[key];
		if (!h) return null;
		const b = el('button', { type: 'button', cls: 'hlp', 'data-help': key, 'aria-label': fmt(HELP.btn, h.t), title: fmt(HELP.btn, h.t),
			'aria-haspopup': 'dialog', 'aria-expanded': 'false' }, el('span', { 'aria-hidden': 'true', text: 'i' }));
		b.addEventListener('click', e => { e.stopPropagation(); if (help?.btn === b) closeHelp(true); else openHelp(b, key); });
		return b;
	}
	// A button and its (i) stay together when a row of buttons wraps (phone); no (i) for a function that is not there.
	function helpPair(b, key) { return b ? el('span', { cls: 'hw' }, b, helpButton(key)) : null; }
	function closeHelp(refocus) {
		if (!help) return;
		const { pop, btn } = help;
		help = null;
		pop.remove();
		btn.setAttribute('aria-expanded', 'false');
		btn.removeAttribute('aria-controls');
		document.removeEventListener('pointerdown', helpAway, true);
		window.removeEventListener('keydown', helpKey, true);
		window.removeEventListener('scroll', helpMoved, true);
		window.removeEventListener('resize', helpMoved);
		if (refocus && btn.isConnected) btn.focus();
	}
	// Gone with a redrawn list or dialog: forget it, so that it swallows no Escape and no click.
	function helpGone() { if (help && !help.pop.isConnected) closeHelp(false); return !help; }
	function helpAway(e) { if (!helpGone() && !help.pop.contains(e.target) && !help.btn.contains(e.target)) closeHelp(false); }
	// Its place is computed once: when the page scrolls (not the help itself) or the window changes, it closes.
	function helpMoved(e) { if (!helpGone() && !(e?.target instanceof Node && help.pop.contains(e.target))) closeHelp(false); }
	// On the window in the capture phase: before the dialogs' own keys (document, capture), so Escape closes only the
	// help, and Tab from the help itself goes to its first control (a dialog's focus trap does not know the help box).
	function helpKey(e) {
		if (helpGone()) return;
		if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeHelp(true); return; }
		if (e.key === 'Tab' && document.activeElement === help.pop) {
			e.preventDefault(); e.stopPropagation();
			(e.shiftKey ? help.btn : help.pop.querySelector('button')).focus();
		}
	}
	function openHelp(b, key) {
		closeHelp(false);
		const h = HELP[key];
		const x = el('button', { type: 'button', cls: 'x', 'aria-label': HELP.close, title: HELP.close, text: '✕' });
		const pop = el('div', { cls: 'hpop', id: 'help-pop', role: 'dialog', 'aria-labelledby': 'help-t', 'aria-describedby': 'help-b', tabindex: '-1' },
			el('div', { cls: 'hh' }, el('b', { id: 'help-t', text: h.t }), x),
			el('p', { id: 'help-b', text: h.b }),
			el('a', { id: 'help-more', href: HELP.url + '#' + encodeURIComponent(h.a), target: '_blank', rel: 'noopener noreferrer' }, HELP.more, el('span', { 'aria-hidden': 'true', text: ' ↗' })),
			key === 'keys' || b.closest('.dlg') ? null : el('button', { type: 'button', cls: 'lnk', id: 'help-keys', text: (L.keys?.title || '') + ' (?)' }));
		x.addEventListener('click', () => closeHelp(true));
		pop.querySelector('#help-keys')?.addEventListener('click', () => { closeHelp(false); shortcutsDialog(); });
		pop.addEventListener('focusout', e => { if (help?.pop === pop && e.relatedTarget && !pop.contains(e.relatedTarget) && e.relatedTarget !== b) closeHelp(false); });
		// Right after its button: Tab goes from the button into the help and on to what follows, also in a dialog (its
		// focus trap includes the help). Fixed position: it takes no room in the row.
		b.after(pop);
		const r = b.getBoundingClientRect(), w = pop.offsetWidth, ht = pop.offsetHeight;
		const below = r.bottom + 6 + ht <= innerHeight || r.top - 6 - ht < 0;
		pop.style.top = Math.max(6, below ? r.bottom + 6 : r.top - 6 - ht) + 'px';
		pop.style.left = Math.max(6, Math.min(r.left - 12, innerWidth - w - 6)) + 'px';
		help = { pop, btn: b };
		b.setAttribute('aria-expanded', 'true');
		b.setAttribute('aria-controls', 'help-pop');
		document.addEventListener('pointerdown', helpAway, true);
		window.addEventListener('keydown', helpKey, true);
		window.addEventListener('scroll', helpMoved, true);
		window.addEventListener('resize', helpMoved);
		pop.focus();
	}

	// ---- B11 (0.6, mockup scene 1): quick note and the default notebook for new notes ----
	// The default notebook is a Nextcloud user setting (api/prefs defaultFolder), checked by the server: only a notebook
	// of the user's own sync folder, not in the trash, not encrypted; the tree answers it only while it still is one.
	const stdId = () => { const id = T.defaultFolder || ''; return id && F.has(id) && !F.get(id).enc ? id : ''; };
	/** Sets the default notebook (id; null or '' = none). Resolves with the id now set; rejects if the server refuses it. */
	async function setDefaultFolder(id, quiet = false) {
		id = id || '';
		if (id !== '' && !ID.test(id)) throw new Error('not a notebook id');
		let j;
		try { j = await save({ defaultFolder: id }); } catch (e) { if (!quiet) toast(fmt(L.error, e.message)); throw e; }
		T.defaultFolder = typeof j.defaultFolder === 'string' ? j.defaultFolder : id;
		renderTree();
		if (!quiet && T.defaultFolder && F.has(T.defaultFolder)) toast(fmt(L.stdNow, folderTitle(F.get(T.defaultFolder))));
		return T.defaultFolder;
	}
	/**
	 * The default notebook, or none set (or gone, in the trash): the notebook "Quick notes" at the top level (an existing
	 * one, else made through create/folder), set as the default and said. Null if it could not be made (said).
	 */
	async function quickFolder() {
		const id = stdId();
		if (id) return id;
		const name = L.quickName;
		let f = [...F.values()].find(x => !x.enc && !x.parent && x.title === name)?.id, made = false;
		if (!f) {
			const r = await postJson('create/folder', { parent: '', title: name });
			if (r.status !== 200 || !ID.test(r.j?.id || '')) { toast(writeError(r)); return null; }
			f = r.j.id; made = true;
		}
		try { await setDefaultFolder(f, true); } catch (e) { toast(fmt(L.error, e.message)); if (made) await loadTree().catch(() => {}); return null; }
		await loadTree().catch(() => {});
		if (!F.has(f)) return null;
		toast(fmt(made ? L.quickMade : L.quickTaken, name));
		return f;
	}
	let quickBusy = false;
	/** "Quick note" (head, Alt+N): a new note in the default notebook at once, the cursor in its text. */
	async function quickNote() {
		if (!EDIT) { toast(L.rDisabled); return; }
		if (quickBusy) return;
		quickBusy = true;
		try {
			const f = await quickFolder();
			if (f) await newNote(f, null, { text: true });
		} finally { quickBusy = false; }
	}
	/**
	 * For other parts of the page (e.g. the notebook menu's "Als Standard für neue Notizen", B11 0.6):
	 * - window.Note4ALL.setDefaultFolder(folderId): Promise; stores the default notebook for new notes (a setting of the
	 *   account), marks it in the tree and says so. null or '' resets (then "Quick note" makes or takes "Quick notes").
	 *   Resolves with the id now set ('' = none); rejects (and says so) if the server refuses it: not a notebook of the
	 *   user, in the trash, encrypted.
	 * - window.Note4ALL.defaultFolderId(): the default notebook's id while it is usable, else ''.
	 */
	window.Note4ALL = Object.assign(window.Note4ALL || {}, { setDefaultFolder: id => setDefaultFolder(id), defaultFolderId: () => stdId() });

	// ---- Keyboard (0.5 M6): shortcuts of the page, arrow keys in columns 1 and 2, the overview "?" ----
	const typing = () => { const a = document.activeElement; return !!a && (a.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName)); };
	const kmod = MAC ? '⌘' : L.kCtrl || 'Ctrl';
	const kk = s => s.replace(/Ctrl\+/g, kmod + '+').replace(/Alt\+/g, MAC ? '⌥' : (L.kAlt || 'Alt') + '+');
	function focusSearch() { const q = $('q'); q.focus(); q.select(); }
	function shortcutsDialog() {
		const K = L.keys || {};
		const groups = [
			[K.gPage, [['Alt+N', K.quick], ['Ctrl+Alt+N', K.newNote], ['/', K.search], ['Ctrl+E', K.search], ['?', K.overview], ['↑ ↓', K.move], ['→ ←', K.open], ['F2', K.rename],
				[L.kDel || 'Delete', K.trash], ['Shift+F10', K.menu], ['Ctrl+Z', K.undo]]],
			[K.gEdit, [['Ctrl+S', K.save], ['Enter', K.titleNext], ['Ctrl+K', K.link], ['[[', K.noteLink], ['[\u00a0] ␣', K.check], ['Ctrl+B', W.bold], ['Ctrl+I', W.italic],
				['Ctrl+U', W.underline], ['Ctrl+Alt+1 … 3', K.heads], ['Ctrl+1', W.checklist], ['Ctrl+.', W.bullet], ['Ctrl+/', W.numbered], ['Ctrl+Alt+H', W.mark],
				['Ctrl+Alt+X', W.strike], ['Ctrl+E', W.code], ['Tab', W.indent], ['Shift+Tab', W.outdent], ['Alt', W.keyTips], ['Ctrl+F1', W.rbCollapse]]],
		];
		const body = groups.map(([t, rows]) => el('section', { cls: 'keys' }, el('h3', { text: t }),
			el('dl', {}, ...rows.flatMap(([k, d]) => [el('dt', {}, ...kk(k).split(' ').map((x, i) => [i ? ' ' : '', el('kbd', { text: x })]).flat()), el('dd', { text: d || '' })]))));
		const close = el('button', { type: 'button', cls: 'btn pri', id: 'keys-close', text: W.close || 'OK' });
		const d = modal({ id: 'keys-dlg', title: K.title, body: [...body, el('p', { cls: 'hint', text: K.hint })], foot: [close], focus: close, help: 'keys' });
		close.addEventListener('click', () => d.close());
	}
	document.addEventListener('keydown', e => {
		if (e.defaultPrevented || e.isComposing || dlgEl || menuEl) return;
		const mod = MAC ? e.metaKey : e.ctrlKey;
		// a new note, also from the editor; by the key's place (code), so also where Windows reports Ctrl+Alt as AltGr:
		// AltGr+N types no character on the usual layouts
		if (mod && e.altKey && !e.shiftKey && e.code === 'KeyN') {
			if (!EDIT) return;
			e.preventDefault();
			const f = newFolder();
			if (f) newNote(f); else newFolderDialog('', L.newNoNb);
			return;
		}
		// B11: a quick note into the default notebook, also from the editor; not AltGr (it types characters), and on a
		// Mac not while typing (Option+N types ˜ for ñ there)
		if (e.altKey && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.code === 'KeyN' && !e.getModifierState?.('AltGraph') && !(MAC && typing())) {
			e.preventDefault();
			quickNote();
			return;
		}
		if (typing() || (e.getModifierState && e.getModifierState('AltGraph'))) return;
		if ((e.key === '/' && !mod && !e.altKey) || (mod && !e.altKey && !e.shiftKey && e.key.toLowerCase() === 'e')) { e.preventDefault(); focusSearch(); return; }
		if (e.key === '?' && !mod && !e.altKey) { e.preventDefault(); shortcutsDialog(); }
	});
	// Arrow keys between the entries of the notebook column and of the list (a list of buttons: one Tab stop each
	// column is not changed, ↑ ↓ Home End move; in the tree → opens a notebook with sub-notebooks, ← closes it or goes up)
	for (const [col, sel] of [['tree', 'button.go'], ['list', 'button.go']]) {
		$(col).addEventListener('keydown', e => {
			if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey || !e.target.matches?.(sel)) return;
			const all = [...$(col).querySelectorAll(sel)].filter(b => b.getClientRects().length);
			const i = all.indexOf(e.target);
			const to = { ArrowDown: i + 1, ArrowUp: i - 1, Home: 0, End: all.length - 1 }[e.key];
			if (to !== undefined) { if (all[to]) { e.preventDefault(); all[to].focus(); } return; }
			if (col !== 'tree' || (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft')) return;
			const id = e.target.dataset.folder, f = id && F.get(id);
			if (!f) return;
			const has = (kids.get(id) || []).length > 0 || (hiddenKids.get(id) || []).length > 0;
			e.preventDefault();
			if (e.key === 'ArrowRight' && has && !open.has(id)) { open.add(id); renderTree(); }
			else if (e.key === 'ArrowLeft' && open.has(id)) { open.delete(id); renderTree(); }
			else if (e.key === 'ArrowLeft' && f.parent && F.has(f.parent)) { $('tree').querySelector(`button.go[data-folder="${f.parent}"]`)?.focus(); return; }
			else if (e.key === 'ArrowRight' && has) { $('tree').querySelector(`button.go[data-folder="${(kids.get(id) || [])[0]?.id}"]`)?.focus(); return; }
			else return;
			$('tree').querySelector(`button.go[data-folder="${id}"]`)?.focus();
		});
	}
	// ---- Diagnostics (B27 0.6): the log above as text, on the clipboard and in a dialog that shows it ----
	const diagBrowser = () => {
		const ua = navigator.userAgent;
		const b = /Edg\/(\d+)/.exec(ua) ? 'Edge ' + RegExp.$1 : /Firefox\/(\d+)/.exec(ua) ? 'Firefox ' + RegExp.$1 : /(?:Chrome|CriOS)\/(\d+)/.exec(ua) ? 'Chrome ' + RegExp.$1
			: /Version\/(\d+)[\d.]* .*Safari/.exec(ua) ? 'Safari ' + RegExp.$1 : 'other';
		const os = /Android/.test(ua) ? 'Android' : /iPhone|iPad|iPod/.test(ua) ? 'iOS' : /Mac OS X/.test(ua) ? 'macOS' : /Windows/.test(ua) ? 'Windows' : /Linux|X11/.test(ua) ? 'Linux' : 'other';
		return b + ', ' + os + (/Mobi/.test(ua) ? ', mobile' : '') + ', ' + innerWidth + '×' + innerHeight;
	};
	function diagText() {
		// Last safety net: names the page knows (notebooks, tags, the notes listed and open, the search) never leave it,
		// even if a script error's message repeated one unquoted.
		const known = new Set([...F.values()].map(f => f.title).concat([...tagsById.values()].map(g => g.title), [...diagNames], current?.title, ed?.title, query,
			$('q')?.value, $('edit-title')?.value));
		const names = [...known].map(x => String(x || '').trim()).filter(x => x.length >= 3).sort((a, b) => b.length - a.length);
		const scrub = x => names.reduce((a, nm) => a.split(nm).join('[…]'), x);
		const head = ['Note4ALL ' + (root.dataset.version || '?') + ' – diagnostics', 'browser: ' + diagBrowser(), 'language: ' + (lang || '?') + ', editing: ' + (EDIT ? 'on' : 'off'),
			'copied: ' + new Date().toISOString().slice(0, 19) + 'Z, page open ' + Math.round((performance.now() - diagT0) / 1000) + ' s', 'events: ' + diagLog.length + ' (at most ' + DIAG_MAX + ')', '--'];
		return head.concat(diagLog.map(e => '+' + (e.t / 1000).toFixed(3) + 's ' + e.k + ' ' + scrub(e.s))).join('\n');
	}
	async function diagDialog(back) {
		const text = diagText();
		let copied = false;
		try { await navigator.clipboard.writeText(text); copied = true; } catch { /* no clipboard (not allowed, not a secure page): select it in the dialog */ }
		const area = el('textarea', { id: 'diag-text', cls: 'diagt', readonly: 'readonly', rows: '12', spellcheck: 'false', 'aria-label': L.diagCopy });
		area.value = text;
		const again = el('button', { type: 'button', cls: 'btn', id: 'diag-copy', text: L.diagAgain });
		const close = el('button', { type: 'button', cls: 'btn pri', text: W.close || 'OK' });
		const d = modal({ id: 'diag-dlg', title: L.diagTitle, back, help: 'diag', focus: copied ? close : area,
			body: [el('p', { role: 'status', text: copied ? fmt(L.diagCopied, String(diagLog.length)) : L.diagSelect }), el('p', { cls: 'hint', text: L.diagWhat }), area],
			foot: [again, close] });
		if (!copied) area.select();
		again.addEventListener('click', async () => {
			try { await navigator.clipboard.writeText(area.value); toast(fmt(L.diagCopied, String(diagLog.length))); } catch { area.focus(); area.select(); toast(L.diagSelect); }
		});
		close.addEventListener('click', () => d.close());
	}

	// ---- Light or dark (B24 0.6, mockup scene 18): Automatic / Light / Dark, a setting of the account. The server
	// sets data-theme in the HTML of the page and of every note document (no flicker); a change applies at once to the
	// page (dialogs, editor, page history) and to the note frames open now. ----
	const themeAttr = () => (prefs.theme === 'light' || prefs.theme === 'dark' ? prefs.theme : prefs.ncTheme === 'light' || prefs.ncTheme === 'dark' ? prefs.ncTheme : '');
	function themeOf(d) {
		const t = themeAttr();
		if (t) d.documentElement.dataset.theme = t; else delete d.documentElement.dataset.theme;
	}
	/** Shows light/dark t on the page and in the note frames open now (also when another device chose it, B37). */
	function showTheme(t) {
		prefs.theme = t;
		themeOf(document);
		for (const fr of document.querySelectorAll('iframe')) { try { const d = fr.contentDocument; if (d && d.URL !== 'about:blank') themeOf(d); } catch { /* not ours */ } }
		$('theme-btn')?.querySelector('use')?.setAttribute('href', '#i-' + ({ light: 'sun', dark: 'moon' }[t] || 'auto'));
	}
	function setTheme(t) {
		showTheme(t);
		save({ theme: t }).catch(() => {}); // a setting of the account (all devices)
	}
	(() => {
		const b = $('theme-btn');
		if (!b) return;
		const cur = () => (prefs.theme === 'light' || prefs.theme === 'dark' ? prefs.theme : 'auto');
		const open = () => menu({}, [
			{ label: prefs.ncTheme ? L.thAutoNc : L.thAuto, icon: cur() === 'auto' ? 'ok' : 'auto', checked: cur() === 'auto', run: () => setTheme('auto') },
			{ label: L.thLight, icon: cur() === 'light' ? 'ok' : 'sun', checked: cur() === 'light', run: () => setTheme('light') },
			{ label: L.thDark, icon: cur() === 'dark' ? 'ok' : 'moon', checked: cur() === 'dark', run: () => setTheme('dark') },
			'-',
			{ label: L.diagCopy, icon: 'copy', run: () => diagDialog(b) },
		], b);
		let wasOpen = false; // a click on the button while its menu is open closes it (the pointerdown closed it already)
		b.addEventListener('pointerdown', () => { wasOpen = menuBtn === b; });
		b.addEventListener('click', () => { if (wasOpen) { wasOpen = false; return; } open(); });
		b.addEventListener('keydown', e => { if (e.key === 'ArrowDown') { e.preventDefault(); open(); } });
	})();
	(() => { // the button in the head, before "Appearance"; shown on a phone too (its icon, the name for screen readers)
		const h = $('hacts');
		if (!h) return;
		const b = el('button', { type: 'button', cls: 'btn pri quickb', id: 'quick-btn', 'aria-label': L.quick, 'aria-keyshortcuts': 'Alt+N',
			'aria-disabled': EDIT ? null : 'true', title: EDIT ? fmt(L.quickT, kk('Alt+N')) : L.rDisabled }, icon('bolt'), el('span', { cls: 'ql', text: L.quick }));
		b.addEventListener('click', quickNote);
		h.prepend(b);
	})();
	(() => { // the overview also from the page's head (next to the search) and from every help
		const b = el('button', { type: 'button', cls: 'keysb', id: 'keys-btn', title: (L.keys?.title || '') + ' (?)', 'aria-label': (L.keys?.title || '') + ' (?)', 'aria-keyshortcuts': '?' },
			el('span', { 'aria-hidden': 'true', text: '⌨' }));
		b.addEventListener('click', shortcutsDialog);
		$('q').after(b);
		$('q').setAttribute('aria-keyshortcuts', '/ Control+E');
	})();

	// ---- Search ----
	let timer = null;
	$('q').addEventListener('input', e => {
		clearTimeout(timer);
		timer = setTimeout(() => { leaveShared(); query = e.target.value.trim(); renderTree(); showList(); if (query) level(2); }, 250);
	});
	window.addEventListener('hashchange', () => { if (!writeHash()) fromHash(true); });
	NAV = NAVF({
		el, fmt, L, $, prefs, save, fail, loc, root, COLORS, ID, EDIT, FINE, F, kids, hiddenKids, open, node, icon, helpButton, folderTitle, folderPath,
		renderTree, loadTree, showList, postJson, writeError, toast, menu, modal, cancelButton, moveDialog, move, canMove, isBelow, growBranch,
		openNote, goLinked, newNote, newFolder, newFolderDialog, newGone, api, aroundEditor, leaveEditorFor,
		view: () => view, selected: () => selected, listNote: id => listNotes.get(id), dialogOpen: () => !!dlgEl || !!menuEl,
		isLinkSel: n => !sharedOpen && !query && !filter.inc.length && !filter.exc.length && view.kind === 'link' && view.id === n.id,
		focusLater: sel => requestAnimationFrame(() => document.querySelector(sel)?.focus()),
	});
	NAV.header();
	NAV.installSelection();
	NAV.installMenus();
	newButton();
	treeDrop();
	loadTree().catch(fail);
	loadShares().then(refreshMarks, () => {});
	pwaHint();
	webAppHint();
})();
