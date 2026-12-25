// Note4ALL online view: notebooks | content | note, like a file explorer. Reads; edits one note at a time on request
// (0.4: title and Markdown text, written by the server into that note's file only); keeps nothing in the browser (no
// storage, no cache, no service worker: every request is fetched with cache 'no-store', the server answers no-store). Column widths,
// collapsed columns and hidden notebooks are Nextcloud user settings (POST api/prefs with Nextcloud's CSRF token).
// All values from the server go into the page through DOM APIs (textContent, attributes), never as HTML; the note
// itself is a separate, sandboxed document.
'use strict';
(() => {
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
	const api = async (path, params = {}) => {
		const u = new URL(base + 'api/' + path);
		for (const [k, v] of Object.entries(params)) if (v !== '' && v !== undefined) u.searchParams.set(k, v);
		const r = await fetch(u, { headers: { 'X-Note4ALL': '1' }, cache: 'no-store', credentials: 'same-origin' });
		if (!r.ok) throw new Error(path + ': HTTP ' + r.status);
		return r.json();
	};
	const save = async body => {
		const r = await fetch(base + 'api/prefs', {
			method: 'POST', cache: 'no-store', credentials: 'same-origin', body: JSON.stringify(body),
			headers: { 'X-Note4ALL': '1', requesttoken: token, 'Content-Type': 'application/json' },
		});
		if (!r.ok) throw new Error('prefs: HTTP ' + r.status);
		return r.json();
	};
	const lang = document.documentElement.lang || undefined;
	const date = ms => ms ? new Date(ms).toLocaleString(lang, { dateStyle: 'medium', timeStyle: 'short' }) : '';
	const day = ms => ms ? new Date(ms).toLocaleDateString(lang, { dateStyle: 'medium' }) : '';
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
	let listToken = 0;
	let showHidden = false;
	// Hidden by the user (Nextcloud user settings): notebooks (with sub-notebooks), notes, tags.
	let hiddenIds = prefs.hidden || [];
	let hiddenNoteIds = prefs.hiddenNotes || [];
	let hiddenTagIds = prefs.hiddenTags || [];
	let showHiddenNotes = false;
	let showHiddenTags = false;
	let layout = { ...prefs.layout };
	const level = n => { root.dataset.level = String(n); };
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
			const was = ed;
			leaveEdit().then(ok => { if (!ok) return; if (ed === was) closeEditor(); openNote(was.n); level(Number(b.dataset.to)); });
			return;
		}
		level(Number(b.dataset.to));
	}));
	applyLayout();

	// ---- Marks ----
	function folderMark(f) {
		if (f.enc) return el('span', { cls: 'ico', text: '🔒' });
		if (f.mark) return el('span', { cls: 'ico', text: f.mark }); // Multitool emoji instead of the colour dot
		if (f.icon?.type === 'emoji') return el('span', { cls: 'ico', text: f.icon.emoji });
		if (f.icon?.type === 'image' && /^data:image\/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/=]+$/.test(f.icon.src)) {
			return el('span', { cls: 'ico' }, el('img', { src: f.icon.src, alt: '' }));
		}
		if (f.color && COLORS[f.color]) return el('span', { cls: 'dot', vars: { '--c': COLORS[f.color] }, 'aria-hidden': 'true' });
		return el('span', { cls: 'ico', text: '📁' }); // also FontAwesome icons: the font is not shipped
	}
	const folderTitle = f => f.enc ? L.encrypted : (f.title || L.untitled);
	function tagChip(id, opts = {}) {
		const t = tagsById.get(id);
		if (!t || (t.hidden && !opts.force)) return null;
		const name = t.enc ? L.encrypted : t.title;
		const b = el('button', { type: 'button', cls: 'tag' + (opts.exc ? ' exc' : ''), 'data-tag': id, vars: { '--c': tagColor(name) },
			title: opts.title || fmt(L.addTag, '#' + name), text: (opts.exc ? fmt(L.not, '#' + name) : '#' + name) });
		b.addEventListener('click', e => { e.stopPropagation(); (opts.on || (() => addTag(id)))(); });
		b.addEventListener('contextmenu', e => { e.preventDefault(); e.stopPropagation(); tagMenu(id, e); });
		return b;
	}

	// ---- Column 1: tree ----
	function progress(nav, text, p) {
		nav.textContent = '';
		const bar = el('progress', { max: String(Math.max(p.total, 1)), value: String(p.done) });
		nav.append(el('div', { id: 'progress', role: 'status' }, el('div', { text: fmt(text, p.done, p.total) }), bar));
	}

	async function loadTree() {
		const t = await api('tree');
		const nav = $('tree');
		if (t.missing) { nav.textContent = ''; nav.append(el('div', { cls: 'empty', text: L.missing })); return; }
		if (t.building) { // first index: the server reads on, the page asks again
			progress(nav, L.building, t.building);
			setTimeout(() => loadTree().catch(fail), 1000);
			return;
		}
		T = t;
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
			setTimeout(() => loadTree().catch(fail), 2000);
		}
		if (!listToken) showList();
		fromHash();
	}

	function node(label, opts) {
		const go = el('button', { type: 'button', cls: 'go', 'data-folder': opts.folder, 'data-view': opts.view, 'data-tag': opts.tag }, ...label);
		go.addEventListener('click', opts.go);
		const row = el('div', { cls: 'node' + (opts.sel ? ' sel' : ''), vars: { '--ind': (8 + (opts.depth || 0) * 14) + 'px' } }, opts.twisty || el('span', { cls: 'tw' }), go);
		if (opts.menu) {
			row.addEventListener('contextmenu', e => { e.preventDefault(); opts.menu(e); });
			go.addEventListener('keydown', e => { if (e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) { e.preventDefault(); opts.menu(e); } });
		}
		return row;
	}

	function hiddenLine(parent, depth) {
		const list = hiddenKids.get(parent) || [];
		if (!list.length) return null;
		const b = el('button', { type: 'button', cls: 'hline', 'aria-label': fmt(L.hiddenHere, list.length), title: fmt(L.hiddenHere, list.length), vars: { '--ind': (8 + depth * 14) + 'px' } },
			el('span', { text: fmt(L.hiddenHere, list.length) }));
		b.addEventListener('click', () => setHidden(hiddenIds.filter(id => !list.some(f => f.id === id))));
		return el('li', {}, b);
	}

	function renderTree() {
		const nav = $('tree');
		nav.textContent = '';
		const ul = el('ul');
		const isSel = (k, v) => !sharedOpen && !query && !filter.inc.length && !filter.exc.length && view.kind === k && (view.id === v || view.view === v);
		if (SH.allowed || SH.shares.length) {
			ul.append(el('li', {}, node([icon('people'), el('span', { cls: 'name', text: L.shared }), el('span', { cls: 'cnt', text: String(activeShares()) })],
				{ view: 'shared', sel: sharedOpen, go: showShared })));
		}
		ul.append(el('li', {}, node([el('span', { cls: 'ico', text: '🗂️' }), el('span', { cls: 'name', text: L.all }), el('span', { cls: 'cnt', text: String(T.all) })],
			{ view: 'all', sel: isSel('view', 'all'), go: () => goView('all') })));
		const branch = (pid, depth) => {
			const list = el('ul');
			for (const f of kids.get(pid) || []) {
				const has = (kids.get(f.id) || []).length > 0 || (hiddenKids.get(f.id) || []).length > 0;
				const op = open.has(f.id);
				const tw = el('button', { type: 'button', cls: 'tw', text: has ? (op ? '▾' : '▸') : '', 'aria-expanded': has ? String(op) : null,
					'aria-label': has ? fmt(L.expand, folderTitle(f)) : null, tabindex: has ? null : '-1' });
				if (has) tw.addEventListener('click', () => { op ? open.delete(f.id) : open.add(f.id); renderTree(); });
				const li = el('li', {}, node([folderMark(f), el('span', { cls: 'name', text: folderTitle(f) }), f.favorite ? el('span', { cls: 'fav', text: '★', title: '★' }) : null,
					shareMark(shareFor('folder', f.id)), el('span', { cls: 'cnt', text: String(f.total) })], {
					folder: f.id, depth, twisty: tw, sel: isSel('folder', f.id), go: () => goFolder(f.id), menu: e => folderMenu(f, e),
				}));
				const hide = el('button', { type: 'button', cls: 'hide', title: L.hideTitle, 'aria-label': L.hideTitle + ': ' + folderTitle(f), text: '🙈' });
				hide.addEventListener('click', () => setHidden([...hiddenIds, f.id]));
				li.firstChild.append(hide);
				if (has && op && depth < 50) li.append(branch(f.id, depth + 1));
				list.append(li);
			}
			const line = hiddenLine(pid, depth);
			if (line) list.append(line);
			return list;
		};
		ul.append(el('li', {}, el('div', { cls: 'sec', text: L.notebooks }), branch('', 0)));
		if (T.orphans) ul.append(el('li', {}, node([el('span', { cls: 'ico', text: '📄' }), el('span', { cls: 'name', text: L.orphans }), el('span', { cls: 'cnt', text: String(T.orphans) })], { view: 'orphans', sel: isSel('view', 'orphans'), go: () => goView('orphans') })));
		if (T.conflicts) ul.append(el('li', {}, node([el('span', { cls: 'conf', text: '!' }), el('span', { cls: 'name', text: L.conflicts }), el('span', { cls: 'cnt', text: String(T.conflicts) })], { view: 'conflicts', sel: isSel('view', 'conflicts'), go: () => goView('conflicts') })));
		// B2 (0.5, mockup bl): links between notes as a filter like tags: the notes linking to the open note, and
		// the notes without any link (to or from another note)
		if (typeof T.unlinked === 'number') {
			const ll = el('ul', {}, el('li', { id: 'linked-with' }));
			ll.append(el('li', { title: L.unlinkedHint }, node([el('span', { cls: 'ico', text: '◌', 'aria-hidden': 'true' }), el('span', { cls: 'name', text: L.unlinked }), el('span', { cls: 'cnt', text: String(T.unlinked) })],
				{ view: 'unlinked', sel: isSel('view', 'unlinked'), go: () => goView('unlinked') })));
			ul.append(el('li', {}, el('div', { cls: 'sec', text: L.links }), ll));
		}
		if ((T.tags || []).length) {
			const tl = el('ul');
			for (const g of T.tags) {
				const name = g.enc ? L.encrypted : g.title;
				const state = filter.inc.includes(g.id) ? '✓' : filter.exc.includes(g.id) ? '−' : '';
				tl.append(el('li', {}, node([el('span', { cls: 'st', text: state, 'aria-hidden': 'true' }), el('span', { cls: 'dot', vars: { '--c': tagColor(name) }, 'aria-hidden': 'true' }),
					el('span', { cls: 'name', text: '#' + name }), shareMark(shareFor('tag', g.id)), el('span', { cls: 'cnt', text: String(g.count) })],
				{ tag: g.id, sel: !!state, go: () => addTag(g.id), menu: e => tagMenu(g.id, e) })));
			}
			ul.append(el('li', {}, el('div', { cls: 'sec', text: L.tags }), tl));
		}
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
					un.addEventListener('click', () => saveHidden('hiddenTags', hiddenTagIds.filter(id => id !== g.id)));
					const n = node([el('span', { cls: 'dot', vars: { '--c': tagColor(name) }, 'aria-hidden': 'true' }), el('span', { cls: 'name', text: '#' + name }), el('span', { cls: 'cnt', text: String(g.count) })],
						{ tag: g.id, go: () => addTag(g.id), menu: e => tagMenu(g.id, e) });
					n.classList.add('ghost');
					n.append(un);
					hl.append(el('li', {}, n));
				}
				li.append(hl);
			}
			ul.append(li);
		}
		const roots = (T.hidden || []).filter(f => f.root);
		if (roots.length) {
			const m = el('button', { type: 'button', cls: 'more', 'aria-expanded': String(showHidden), text: fmt(L.hiddenCount, roots.length) + ' · ' + L.hiddenManage });
			m.addEventListener('click', () => { showHidden = !showHidden; renderTree(); });
			const li = el('li', { id: 'hidden-list' }, m);
			if (showHidden) {
				const hl = el('ul');
				for (const f of roots) {
					const un = el('button', { type: 'button', cls: 'hide', title: L.unhide, 'aria-label': L.unhide + ': ' + folderTitle(f), text: '👁' });
					un.addEventListener('click', () => setHidden(hiddenIds.filter(id => id !== f.id)));
					const n = node([folderMark(f), el('span', { cls: 'name', text: folderTitle(f) }), el('span', { cls: 'cnt', text: String(f.total) })],
						{ folder: f.id, go: () => goFolder(f.id), menu: e => folderMenu(f, e) });
					n.classList.add('ghost');
					n.append(un);
					hl.append(el('li', {}, n));
				}
				li.append(hl);
			}
			ul.append(li);
		}
		nav.append(ul);
		updateLinked();
	}
	// "Linked with „…“": the notes that link to the note open in column 3 (or the one the list shows)
	function updateLinked() {
		const li = $('linked-with');
		if (!li) return;
		li.textContent = '';
		const n = view.kind === 'link' ? { id: view.id, title: view.title } : current;
		if (!n || n.enc || !ID.test(n.id || '')) return;
		const sel = !sharedOpen && !query && !filter.inc.length && !filter.exc.length && view.kind === 'link' && view.id === n.id;
		const label = fmt(L.linkedWith, n.title || L.untitled);
		li.append(node([icon('link'), el('span', { cls: 'name', title: label, text: label })], { view: 'linked', sel, go: () => goLinked(n) }));
	}
	function goLinked(n) {
		leaveShared(); view = { kind: 'link', id: n.id, title: n.title || '' }; query = ''; $('q').value = ''; renderTree(); showList(); level(2);
	}

	async function saveHidden(key, ids) {
		const r = await save({ [key]: [...new Set(ids)] }).catch(fail);
		if (!r) return;
		hiddenIds = r.hidden; hiddenNoteIds = r.hiddenNotes; hiddenTagIds = r.hiddenTags;
		await loadTree();
		showList();
	}
	const setHidden = ids => saveHidden('hidden', ids);

	// ---- Navigation ----
	function goFolder(id) {
		leaveShared();
		view = { kind: 'folder', id };
		query = ''; $('q').value = '';
		// open the notebooks above it (a parent loop in broken data ends: each notebook once, at most 100 levels)
		for (let p = F.get(id)?.parent, seen = new Set([id]); p && !seen.has(p) && seen.size < 100; p = F.get(p)?.parent) { seen.add(p); open.add(p); }
		renderTree(); showList(); level(2);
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
		} else if (view.kind === 'link') c.append(L.links + ' › ' + fmt(L.linkedWith, view.title || L.untitled));
		else if (view.view === 'unlinked') c.append(L.links + ' › ' + L.unlinked);
		else c.append({ all: L.all, orphans: L.orphans, conflicts: L.conflicts }[view.view] || '');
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

	function showList(retries = 0) { crumb(); filterBar(); list(0, retries).catch(fail); }

	// retries: after saving a note the index may still be read by another request (the note itself, the background
	// job); while the server says "updating", ask again a few times so that the saved note or its copy shows up.
	async function list(offset, retries = 0) {
		const my = ++listToken;
		const box = $('list');
		const filtering = filter.inc.length || filter.exc.length;
		const params = query || filtering
			? { q: query, inc: filter.inc.join(','), exc: filter.exc.join(','), mode: filter.mode, offset }
			: view.kind === 'folder' ? { folder: view.id, offset } : view.kind === 'link' ? { link: view.id, offset } : { view: view.view, offset };
		const r = await api('notes', params);
		if (my !== listToken) return; // a newer list was asked for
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
							el('div', {}, el('div', { cls: 't' }, folderTitle(f), shareMark(shareFor('folder', f.id))), el('div', { cls: 'm', text: fmt(L.entries, f.total) })));
						go.addEventListener('click', () => goFolder(f.id));
						const row = el('div', { cls: 'row sub' }, go);
						row.addEventListener('contextmenu', e => { e.preventDefault(); folderMenu(f, e); });
						box.append(row);
					}
				}
			}
			box.append(el('div', { cls: 'sec', id: 'notes-count', text: fmt(L.notes, r.total) }));
			if (!r.total) box.append(el('div', { cls: 'empty', text: L.noNotes }));
			if (r.updating && retries > 0) setTimeout(() => { if (my === listToken) list(0, retries - 1).catch(fail); }, 1000);
		}
		box.querySelector('.more')?.remove();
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
		const byParent = new Map();
		for (const n of r.notes) { const p = parent.get(n.id); if (!byParent.has(p)) byParent.set(p, []); byParent.get(p).push(n); }
		const stack = [...(byParent.get('') || [])].reverse().map(n => [n, 0]);
		while (stack.length) {
			const [n, depth] = stack.pop();
			box.append(noteRow(n, Math.min(depth, 20), showFolder));
			for (const k of [...(byParent.get(n.id) || [])].reverse()) stack.push([k, depth + 1]);
		}
		if (had && ID.test(had) && (!document.activeElement || document.activeElement === document.body)) box.querySelector(`button.go[data-id="${had}"]`)?.focus();
		if (r.offset + r.notes.length < r.total) {
			box.append(el('button', { type: 'button', cls: 'more', text: fmt(L.more, r.total - r.offset - r.notes.length), on: () => list(r.offset + r.notes.length).catch(fail) }));
		}
		if (!offset && r.hiddenTotal) { // hidden by the user: a line at the end, greyed out when shown
			const box2 = el('div', { id: 'hidden-notes' });
			const t = el('button', { type: 'button', cls: 'more', 'aria-expanded': String(showHiddenNotes), text: fmt(L.hiddenNotes, r.hiddenTotal) });
			t.addEventListener('click', () => { showHiddenNotes = !showHiddenNotes; showList(); });
			box2.append(t);
			if (showHiddenNotes) {
				for (const n of r.hidden) {
					const row = noteRow(n, 0, showFolder);
					row.classList.add('ghost');
					const un = el('button', { type: 'button', cls: 'hide', title: L.mUnhideNote, 'aria-label': L.mUnhideNote + ': ' + (n.title || L.untitled), text: '👁' });
					un.addEventListener('click', () => saveHidden('hiddenNotes', hiddenNoteIds.filter(id => id !== n.id)));
					row.append(un);
					box2.append(row);
				}
			}
			box.append(box2);
		}
	}

	function noteRow(n, depth, showFolder) {
		const title = n.enc ? '🔒 ' + L.encrypted : (n.title || L.untitled);
		const overdue = n.todo && !n.done && n.due;
		const f = F.get(n.folder);
		const meta = el('div', { cls: 'm' }, date(n.updated),
			overdue ? ' · ' : null, overdue ? el('span', { cls: 'due', text: fmt(L.due, day(n.due)) }) : null);
		if (showFolder && f) meta.append(' · ', folderMark(f), ' ', folderTitle(f));
		const go = el('button', { type: 'button', cls: 'go', 'data-id': n.id },
			n.todo ? el('span', { cls: 'chk' + (n.done ? ' on' : ''), role: 'img', 'aria-label': n.done ? '☑' : '☐', text: n.done ? '✓' : '' }) : el('span', { cls: 'ico', text: '📄' }),
			el('div', {}, el('div', { cls: 't' + (n.enc ? ' enc' : '') }, title, shareMark(shareFor('note', n.id)),
				n.attachments ? el('span', { title: L.attachments, 'aria-label': L.attachments, text: ' 📎' }) : null,
				n.conflict ? el('span', { cls: 'conf', text: L.conflict }) : null,
				fresh.has(n.id) ? el('span', { cls: 'new', text: L.eNew }) : null), meta));
		go.addEventListener('click', () => openNote(n));
		const tags = n.tags?.length ? el('div', { cls: 'tags' }, ...n.tags.map(id => tagChip(id)).filter(Boolean)) : null;
		const row = el('div', { cls: 'row' + (n.done ? ' done' : '') + (n.id === selected ? ' sel' : '') + (fresh.has(n.id) ? ' fresh' : ''), 'data-note': n.id, vars: { '--ind': (12 + depth * 18) + 'px' } }, go);
		if (tags) go.lastChild.append(tags);
		row.addEventListener('contextmenu', e => { e.preventDefault(); noteMenu(n, e); });
		go.addEventListener('keydown', e => { if (e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) { e.preventDefault(); noteMenu(n, e); } });
		return row;
	}

	// ---- Column 3: the note ----
	let current = null;
	function openNote(n, msg = null) {
		if (!ID.test(n.id)) return;
		if (ed) { // another note (list, link, hash) while editing: autosave writes first, else ask if changed
			const was = ed;
			leaveEdit().then(ok => {
				if (!ok) { history.replaceState(null, '', '#note=' + was.n.id); return; }
				if (ed === was) closeEditor();
				openNote(n, msg);
			});
			return;
		}
		leaveShared();
		selected = n.id;
		current = n;
		document.querySelectorAll('#list .row.sel').forEach(b => b.classList.remove('sel'));
		document.querySelector(`#list .row[data-note="${n.id}"]`)?.classList.add('sel');
		const reader = $('reader');
		reader.textContent = '';
		const f = F.get(n.folder);
		const meta = el('div', { cls: 'm' }, n.updated ? fmt(L.changed, date(n.updated)) : '');
		if (n.todo && n.due) meta.append(' · ', el('span', { cls: n.done ? '' : 'due', text: fmt(L.due, day(n.due)) }));
		if (f) meta.append(' · ', fmt(L.inNotebook, folderTitle(f)));
		// column 3 in a wrapper from the start: the page history opens beside it without moving the note's frame
		// (a moved iframe loads again)
		const rmain = el('div', { cls: 'rmain', id: 'rmain' });
		reader.append(el('div', { cls: 'rwrap', id: 'rwrap' }, rmain));
		rmain.append(
			el('div', { cls: 'head' },
				el('h2', { text: (n.todo ? (n.done ? '☑ ' : '☐ ') : '') + (n.enc ? '🔒 ' + L.encrypted : (n.title || L.untitled)) }),
				meta,
				n.tags?.length ? el('div', { cls: 'tags' }, ...n.tags.map(id => tagChip(id)).filter(Boolean)) : null,
				el('div', { cls: 'shbar', id: 'share-bar' }),
				el('div', { cls: 'btns' },
					editButton(n),
					el('a', { cls: 'btn pri open', id: 'open-joplin', href: joplinUrl(n.id), title: L.openTitle, text: L.open }),
					n.enc ? null : el('button', { type: 'button', cls: 'btn', id: 'copy-link', text: L.copy, on: copyLink }),
					n.enc ? null : el('button', { type: 'button', cls: 'btn', id: 'history-btn', 'aria-expanded': 'false', 'aria-controls': 'hist', on: () => ($('hist') ? closeHistory(n) : openHistory(n)) },
						icon('hist'), el('span', { text: L.history })),
					n.enc && EDIT ? el('span', { id: 'edit-why', text: L.rEncrypted }) : null)),
			msg ?? '',
			// No allow-scripts: nothing in the note can run. allow-same-origin only so that the note's images load
			// with the login (the document's own CSP forbids scripts as well); allow-modals only for printing.
			el('iframe', { title: L.note, referrerpolicy: 'no-referrer', sandbox: 'allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation allow-modals', src: base + 'note/' + n.id }),
		);
		shareBar();
		updateLinked();
		if (location.hash !== '#note=' + n.id) history.replaceState(null, '', '#note=' + n.id);
		level(3);
	}
	// ---- Page history (0.5 B1, D-c86; mockup vh1-vh4): Nextcloud's earlier versions of the note's file ----
	// The list on the right; an earlier version in place of the note: its changes against now (line diff, + and −
	// marked by sign and colour) or the whole version (rendered by the server like a note). Restoring asks first and
	// writes the old text as a new current version (the server's conditional write; the current one stays in the
	// history), or as a note of its own.
	const kb = b => b < 1024 ? b + ' B' : (b / 1024).toLocaleString(lang, { maximumFractionDigits: 1 }) + ' KB';
	const getJson = async url => {
		try {
			const r = await fetch(url, { headers: { 'X-Note4ALL': '1' }, cache: 'no-store', credentials: 'same-origin' });
			return { status: r.status, j: await r.json().catch(() => ({})) };
		} catch { return { status: 0, j: {} }; }
	};
	async function openHistory(n) {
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
		for (const v of j.versions) {
			const b = el('button', { type: 'button', cls: 'ver' + (v.current ? ' sel' : ''), 'aria-pressed': String(!!v.current), 'data-rev': v.rev },
				el('b', { text: date(v.time * 1000) }), el('div', { cls: 'm', text: [v.current ? L.histCurrent : '', v.label || '', kb(v.size)].filter(Boolean).join(' · ') }));
			b.addEventListener('click', () => showVersion(n, v, b));
			lst.append(b);
		}
		if (j.versions.length <= 1) lst.append(el('div', { cls: 'pad', text: L.histNone }));
		lst.append(el('div', { cls: 'pad', text: L.histAbout }));
		(lst.querySelector('.ver:not(.sel)') || lst.querySelector('.ver') || close).focus();
	}
	function closeHistory(n) {
		if (dlgEl) return;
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
		const eb = $('edit-note');
		if (eb) eb.style.display = v.current ? '' : 'none'; // (not `hidden`: .btn sets display)
		if (v.current) { if (frame) frame.hidden = false; return; }
		if (frame) frame.hidden = true;
		const box = el('div', { id: 'vcmp' }, el('div', { cls: 'vbody', role: 'status', text: L.histLoading }));
		main.append(box);
		const { status, j } = await getJson(base + 'api/note/' + n.id + '/versions/' + encodeURIComponent(v.rev));
		if (!box.isConnected || btn.getAttribute('aria-pressed') !== 'true') return;
		box.textContent = '';
		if (status !== 200 || typeof j.body !== 'string' || typeof j.current?.body !== 'string') {
			box.append(el('div', { cls: 'vbody', role: 'alert', text: status === 403 ? (REASON[j.reason] || fmt(L.error, 'HTTP 403')) : fmt(L.error, status ? 'HTTP ' + status : L.eNet) }));
			return;
		}
		const when = date(v.time * 1000);
		const live = $('hist-live');
		if (live) live.textContent = fmt(L.histShown, when);
		if (matchMedia('(max-width: 760px)').matches) box.scrollIntoView({ block: 'start' });
		const canRestore = EDIT && !n.enc && j.markup === 1;
		const bRestore = canRestore ? el('button', { type: 'button', cls: 'btn pri', id: 'hist-restore' }, icon('restore'), el('span', { text: L.histRestore })) : null;
		bRestore?.addEventListener('click', () => restoreDialog(n, v, j, bRestore));
		const bChanges = el('button', { type: 'button', cls: 'btn', id: 'hist-changes', 'aria-pressed': 'true', text: L.histChanges });
		const bWhole = el('button', { type: 'button', cls: 'btn', id: 'hist-whole', 'aria-pressed': 'false', text: L.histWhole });
		const body = el('div', { cls: 'vbody' });
		const why = !canRestore ? el('span', { id: 'hist-why', cls: 'vnote', text: !EDIT ? L.histNoEdit : j.markup !== 1 ? L.histHtml : '' }) : null;
		box.append(el('div', { cls: 'vhead' }, el('div', { cls: 'm', text: fmt(L.histCompare, when) }),
			el('div', { cls: 'btns' }, bRestore, el('span', { cls: 'seg', role: 'group', 'aria-label': L.histShow }, bChanges, bWhole), why)), body);
		const show = whole => {
			bChanges.setAttribute('aria-pressed', String(!whole)); bWhole.setAttribute('aria-pressed', String(whole));
			body.textContent = '';
			body.hidden = false;
			box.querySelector(':scope > iframe')?.remove();
			if (whole) {
				body.hidden = true;
				box.append(el('iframe', { title: fmt(L.histCompare, when), referrerpolicy: 'no-referrer', sandbox: 'allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-modals',
					src: base + 'note/' + n.id + '?version=' + encodeURIComponent(v.rev) }));
				return;
			}
			const d = lineDiff(j.body.split('\n'), j.current.body.split('\n'));
			if (d === null) { body.append(el('p', { cls: 'vnote', text: L.histBig })); show(true); return; }
			body.append(el('div', { cls: 'leg' }, el('span', { cls: 'la', text: L.histAdded }), el('span', { cls: 'ld', text: L.histRemoved })),
				el('p', { cls: 'vnote', style: null, text: j.title === j.current.title ? L.histTitleSame : fmt(L.histTitleWas, j.title || L.untitled) }));
			if (!d.some(x => x[0] !== 's')) body.append(el('p', { text: L.histSame }));
			else body.append(diffView(d));
			body.append(el('p', { cls: 'vnote', text: L.histTextOnly }));
		};
		bChanges.addEventListener('click', () => show(false));
		bWhole.addEventListener('click', () => show(true));
		show(false);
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
		const when = date(v.time * 1000);
		const cb = el('input', { type: 'checkbox', id: 'hist-asnote' });
		const err = el('div', { cls: 'err', id: 'hist-err', role: 'alert', hidden: 'hidden' });
		const okText = el('span', { text: L.histDoRestore });
		const bOk = el('button', { type: 'button', cls: 'btn pri', id: 'hist-do' }, icon('restore'), okText);
		cb.addEventListener('change', () => { okText.textContent = cb.checked ? L.histDoCopy : L.histDoRestore; });
		const bCancel = el('button', { type: 'button', cls: 'btn', id: 'hist-cancel', text: L.eCancel });
		const box = el('div', { cls: 'dlg', id: 'restore-dlg', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'hist-dt', 'aria-describedby': 'hist-db' },
			el('h2', { id: 'hist-dt', text: fmt(L.histRestoreT, when) }),
			el('div', { cls: 'bd' }, el('p', { id: 'hist-db', text: L.histRestoreB }),
				el('div', {}, el('label', {}, cb, ' ', fmt(L.histAsNote, j.copyTitle || ''))), err),
			el('div', { cls: 'ft' }, el('span', { cls: 'sp' }), bCancel, bOk));
		const ov = el('div', { cls: 'ov' }, box);
		dlgEl = ov;
		const done = () => { closeDialog(); if (opener.isConnected) opener.focus(); };
		const trap = e => {
			if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (!bOk.disabled) done(); return; }
			if (e.key !== 'Tab') return;
			const fs = [cb, bCancel, bOk], k = fs.indexOf(document.activeElement);
			e.preventDefault(); fs[(k + (e.shiftKey ? fs.length - 1 : 1)) % fs.length].focus();
		};
		box.addEventListener('keydown', trap);
		ov.addEventListener('click', e => { if (e.target === ov && !bOk.disabled) done(); });
		bCancel.addEventListener('click', done);
		bOk.addEventListener('click', async () => {
			bOk.disabled = true; bCancel.disabled = true; cb.disabled = true;
			const copy = cb.checked;
			let r;
			try {
				const res = await fetch(base + 'api/note/' + n.id + '/restore', {
					method: 'POST', cache: 'no-store', credentials: 'same-origin', body: JSON.stringify(copy ? { rev: v.rev, copy } : { rev: v.rev, ver: j.current.ver, copy }),
					headers: { 'X-Note4ALL': '1', requesttoken: token, 'Content-Type': 'application/json' },
				});
				r = { status: res.status, j: await res.json().catch(() => ({})) };
			} catch { r = { status: 0, j: {} }; }
			const copyId = ID.test(r.j.copyId || '') ? r.j.copyId : null;
			if (r.status === 200 && r.j.ok === true) {
				closeDialog(); toast(L.histRestored); showList(3); openNote(n); $('history-btn')?.focus(); return;
			}
			if ((r.status === 200 && r.j.copied === true || r.status === 409 && r.j.conflict === true) && copyId) {
				fresh.add(copyId); loadTree().catch(() => {}); showList(3);
				closeDialog(); toast(fmt(r.status === 409 ? L.histConflict : L.histCopied, String(r.j.copyTitle || '')));
				if (r.status === 409) { openNote(n); $('history-btn')?.focus(); } else if (opener.isConnected) opener.focus();
				return;
			}
			bOk.disabled = false; bCancel.disabled = false; cb.disabled = false;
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
	function fromHash() {
		const m = /^#note=([0-9a-f]{32})$/.exec(location.hash);
		if (!m || m[1] === selected) return;
		const id = m[1];
		// A5: the note's list entry first (title, notebook, encrypted …); without it (not in the index yet) only the id
		api('notes', { note: id }).catch(() => ({})).then(r => {
			if (location.hash !== '#note=' + id || selected === id) return;
			openNote((r.notes || []).concat(r.hidden || []).find(x => x.id === id) || { id, title: '', updated: 0 });
		});
	}
	function fail(e) { const t = $('tree'); t.textContent = ''; t.append(el('div', { cls: 'empty', role: 'alert', text: fmt(L.error, e.message) })); }

	// ---- Context menus (own menu only on notebooks, notes and tags; read-only actions) ----
	let menuEl = null;
	function closeMenu() { menuEl?.remove(); menuEl = null; }
	function menu(e, items) {
		closeMenu();
		const back = document.activeElement;
		const m = el('div', { cls: 'cmenu', role: 'menu' });
		for (const it of items) {
			if (!it) continue;
			if (it === '-') { m.append(el('div', { cls: 'sep', role: 'separator' })); continue; }
			const b = el('button', { type: 'button', role: 'menuitem', text: it.label, disabled: it.disabled ? 'disabled' : null });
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
		if (!x && !y) { const r = (e.target.closest?.('.node,.row,.tag') || e.target).getBoundingClientRect(); x = r.left + 16; y = r.bottom; }
		const w = m.offsetWidth, h = m.offsetHeight;
		m.style.left = Math.max(4, Math.min(x, innerWidth - w - 4)) + 'px';
		m.style.top = Math.max(4, Math.min(y, innerHeight - h - 4)) + 'px';
		menuEl = m;
		m.querySelector('button:not([disabled])')?.focus();
	}
	document.addEventListener('pointerdown', e => { if (menuEl && !menuEl.contains(e.target)) closeMenu(); });
	window.addEventListener('blur', closeMenu);
	window.addEventListener('resize', closeMenu);

	function folderMenu(f, e) {
		const below = (T.hidden || []).filter(h => h.root && isBelow(h.id, f.id));
		menu(e, [
			f.isHidden ? { label: L.unhide, run: () => setHidden(hiddenIds.filter(id => id !== f.id)) } : { label: L.hide, run: () => setHidden([...hiddenIds, f.id]) },
			{ label: L.unhideSub, disabled: !below.length, run: () => setHidden(hiddenIds.filter(id => !below.some(h => h.id === id))) },
			{ label: L.unhideAll, disabled: !hiddenIds.length, run: () => setHidden([]) },
			'-',
			shareItem('folder', f.id, folderTitle(f), { enc: f.enc, hidden: f.isHidden }),
		]);
	}
	function isBelow(id, ancestor) {
		for (let p = F.get(id)?.parent, n = 0; p && n < 100; p = F.get(p)?.parent, n++) if (p === ancestor) return true;
		return false;
	}
	function noteMenu(n, e) {
		menu(e, [
			{ label: L.mOpen, run: () => openNote(n) },
			{ label: L.open, run: () => { location.href = joplinUrl(n.id); } },
			n.enc ? null : { label: L.copy, run: () => { selected = n.id; copyLink(); } },
			'-',
			{ label: L.mShowIn, disabled: !F.has(n.folder), run: () => { goFolder(n.folder); } },
			{ label: L.mByTags, disabled: !n.tags?.length, run: () => setFilter({ inc: [...n.tags], exc: [], mode: 'all' }) },
			'-',
			{ label: L.mPrint, run: () => printNote(n) },
			hiddenNoteIds.includes(n.id)
				? { label: L.mUnhideNote, run: () => saveHidden('hiddenNotes', hiddenNoteIds.filter(id => id !== n.id)) }
				: { label: L.mHideNote, run: () => saveHidden('hiddenNotes', [...hiddenNoteIds, n.id]) },
			{ label: L.mMove, disabled: true }, // writing comes later, with its own approval
			shareItem('note', n.id, n.title || L.untitled, { enc: n.enc, note: true, hidden: hiddenNoteIds.includes(n.id) }),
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
				? { label: L.mUnhideTag, run: () => saveHidden('hiddenTags', hiddenTagIds.filter(x => x !== id)) }
				: { label: L.mHideTag, run: () => saveHidden('hiddenTags', [...hiddenTagIds, id]) },
			shareItem('tag', id, tagsById.get(id)?.title || '', { enc: tagsById.get(id)?.enc, hidden: hiddenTagIds.includes(id) }),
		]);
	}
	function printNote(n) {
		if (selected !== n.id) openNote(n);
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
	let toastTimer = null;
	function toast(text) {
		let t = $('toast');
		if (!t) { t = el('div', { id: 'toast', role: 'status' }); document.body.append(t); }
		t.textContent = text;
		t.hidden = false;
		clearTimeout(toastTimer);
		toastTimer = setTimeout(() => { t.hidden = true; }, 2500);
	}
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
		const box = el('div', { cls: 'dlg', id: 'share-dlg', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'sh-title' }, title, bd, ft);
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
		// location and photo data of pictures (0.5, D-c81): off by default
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
		if (!SH.allowed) box.append(el('div', { cls: 'warn', text: L.ovOff }));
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
		const hint = s.kind === 'note' ? s.folder : s.kind === 'tag' ? fmt(L.ovTagHint, s.count) : s.withSub ? fmt(L.ovSub, s.count) : fmt(L.entries, s.count);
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

	// ---- Editing a note (0.4, D-c69; mockup states a-g) ----
	// Only here, in the owner's online view: shared pages (/s/...) are the server's own documents without this script.
	// Nothing is loaded before "Edit"; the text lives only in this page's memory (no draft store, no storage). The
	// server writes only that note's file and only if it is unchanged since it was opened; else it saves the text as
	// a new note (conflict copy). Server values go into the page as text or input values, never as HTML.
	const REASON = { encrypted: L.rEncrypted, e2ee: L.rE2ee, html: L.rHtml, locked: L.rLocked, trash: L.rTrash, readonly: L.rReadonly,
		toolarge: L.rToolarge, format: L.rFormat, disabled: L.rDisabled };
	// Saving (0.4 + autosave 0.5, A1, D-c7f; mockup 0.5 states as1-as4). The editing widget and the saving are apart:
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
			inflight = postNote(o.id, c, ver, copy, keepalive);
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
		return s;
	}

	// The Markdown editor: a title field and a text field (the WYSIWYG editor of a later stage replaces this part only).
	function markdownEditor(j, onChange) {
		const title = el('input', { type: 'text', cls: 'title', id: 'edit-title', autocomplete: 'off', spellcheck: 'true' });
		title.value = j.title;
		const body = el('textarea', { cls: 'md', id: 'edit-body', 'aria-label': L.eBody, spellcheck: 'true' });
		body.value = j.body;
		for (const f of [title, body]) f.addEventListener('input', onChange);
		return {
			parts: [el('label', { cls: 'lbl', for: 'edit-title', text: L.eTitle }), title, body],
			getContent: () => ({ title: title.value, body: body.value }),
			focus: () => body.focus(),
		};
	}

	const isDirty = () => !!ed && (ed.saver.dirty() || ed.saver.busy());
	window.addEventListener('beforeunload', e => {
		if (!isDirty()) return;
		if (autosave && !ed.saver.stopped) ed.saver.write(false, true).catch(() => {}); // sent even if the tab closes
		e.preventDefault(); e.returnValue = '';                                      // and the browser's own question
	});
	document.addEventListener('visibilitychange', () => {
		if (document.visibilityState === 'hidden' && ed && autosave && !ed.saver.stopped && ed.saver.dirty()) ed.saver.write(false, true).catch(() => {});
	});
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
	function closeEditor() { ed?.saver.dispose(); clearInterval(ed?.tick); ed = null; }

	function editButton(n) {
		if (!EDIT) return null;
		const b = el('button', { type: 'button', cls: 'btn', id: 'edit-note', title: L.editTitle, disabled: n.enc ? 'disabled' : null,
			'aria-describedby': n.enc ? 'edit-why' : null }, icon(n.enc ? 'lock' : 'edit'), el('span', { text: L.edit }));
		b.addEventListener('click', () => startEdit(n));
		return b;
	}
	// Why this note cannot be edited (or why not now): one line next to the buttons.
	function editWhy(text, off) {
		const b = $('edit-note');
		if (!b) return;
		b.disabled = !!off;
		if (off) { b.textContent = ''; b.append(icon('lock'), el('span', { text: L.edit })); }
		let w = $('edit-why');
		if (!w) { w = el('span', { id: 'edit-why' }); b.parentNode.append(w); }
		w.textContent = text;
		b.setAttribute('aria-describedby', 'edit-why');
	}
	function message(kind, ico, ...parts) {
		const close = kind === 'okb' ? el('button', { type: 'button', cls: 'x', 'aria-label': L.eClose, title: L.eClose, text: '✕' }) : null;
		const m = el('div', { id: 'edit-msg', cls: 'msg ' + kind, role: kind === 'okb' ? 'status' : 'alert' }, icon(ico), el('div', {}, ...parts), close);
		close?.addEventListener('click', () => m.remove());
		return m;
	}
	const bold = t => el('b', { text: t });

	async function startEdit(n) {
		const b = $('edit-note');
		if (!b || b.disabled || ed) return;
		b.disabled = true;
		let r = null, j = {};
		try {
			r = await fetch(base + 'api/note/' + n.id + '/source', { headers: { 'X-Note4ALL': '1' }, cache: 'no-store', credentials: 'same-origin' });
			j = await r.json().catch(() => ({}));
		} catch { r = null; }
		if (selected !== n.id || !$('edit-note')) return; // another note was opened meanwhile
		if (r?.status === 200 && j.editable === true && typeof j.body === 'string' && typeof j.title === 'string' && typeof j.ver === 'string') return renderEdit(n, j);
		if (r?.status === 403) return editWhy(REASON[j.reason] || fmt(L.error, 'HTTP 403'), true);
		if (r?.status === 404) return editWhy(L.rGone, true);
		if (r?.status === 423) return editWhy(L.eBusyB, false);
		editWhy(fmt(L.error, r ? 'HTTP ' + r.status : L.eNet), false);
	}

	function renderEdit(n, j) {
		if (!n.title) n = { ...n, title: j.title }; // a note opened by its link (#note=...) knows only its id
		const reader = $('reader');
		reader.textContent = '';
		const f = F.get(n.folder);
		const opened = Date.now();
		const head = [L.eHead];
		if (f) head.push(fmt(L.inNotebook, folderTitle(f)));
		head.push(fmt(L.eOpened, time(opened)));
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
		const cur = { n, opened, saving: false };
		const editor = markdownEditor(j, () => cur.saver?.changed());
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
		const show = (st, info) => {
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
		cur.saver = makeSaver({ id: n.id, ver: j.ver, base: { title: j.title, body: j.body }, getContent: editor.getContent, onState: show });
		const bar = () => {
			actions.textContent = '';
			foot.textContent = '';
			if (autosave) {
				const done = el('button', { type: 'button', cls: 'btn pri', id: 'edit-done', text: L.eDone });
				done.addEventListener('click', async () => {
					if (!(await leaveEdit()) || ed !== cur) return;
					const wrote = cur.saver.savedAt > 0;
					closeEditor();
					openNote({ ...n, title: editor.getContent().title.replace(/[\r\n]+/g, ' ') || n.title, updated: Date.now() });
					if (wrote) showList(5);
				});
				actions.append(done);
				foot.append(el('span', { text: L.eAutoFoot1 }), el('span', { text: L.eAutoFoot2 }));
			} else {
				const save = el('button', { type: 'button', cls: 'btn pri', id: 'edit-save' }, el('span', { text: L.eSave }));
				save.addEventListener('click', saveEdit);
				const cancel = el('button', { type: 'button', cls: 'btn', id: 'edit-cancel', text: L.eCancel });
				cancel.addEventListener('click', async () => { if (await leaveEdit() && ed === cur) { closeEditor(); openNote(n); } });
				actions.append(save, cancel);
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
		cur.tick = setInterval(() => { if (ed === cur) ago(); }, 5000);
		let editBox;
		reader.append(
			el('div', { cls: 'head' }, el('div', { cls: 'm', text: head.join(' · ') })),
			el('div', { id: 'edit-slot' }),
			editBox = el('div', { cls: 'edit' },
				el('div', { cls: 'bar' }, sw, el('span', { cls: 'st' }, status, agoEl), live, el('span', { cls: 'sp' }), actions),
				...editor.parts,
				foot,
				root.dataset.versions === '0' ? el('div', { cls: 'warn', id: 'edit-noversions', role: 'note', text: L.eNoVersions }) : null,
				whyBox()));
		editBox.addEventListener('keydown', keys);
		bar();
		editor.focus();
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
		if (r.status === 200 && r.j.ok === true) { // written, read back and checked by the server: show it from the server
			closeEditor();
			openNote({ ...cur.n, title: c.replace(/[\r\n]+/g, ' '), updated: Date.now() }, message('okb', 'ok', bold(L.eSavedB), ' ', L.eSavedT));
			showList(5);
			return;
		}
		if (r.status === 409 && r.j.conflict === true && !r.j.stale) { // nothing overwritten: the text is a new note; show the newer version
			closeEditor();
			if (ID.test(r.j.copyId || '')) fresh.add(r.j.copyId);
			const copy = ID.test(r.j.copyId || '') ? el('a', { href: '#note=' + r.j.copyId, text: fmt(L.eQuote, String(r.j.copyTitle || '')) }) : null;
			openNote({ ...cur.n, updated: Date.now() }, message('warn', 'warn', bold(L.eConfB), ' ', L.eConfCopy, ' ', copy, '.', el('br'), L.eConfT));
			showList(5);
			loadTree().catch(() => {}); // the copy is one more note: counts in the tree (A5)
			return;
		}
		showSaveResult(cur, r);
	}
	const time = ms => new Date(ms).toLocaleTimeString(lang, { hour: '2-digit', minute: '2-digit' });

	// ---- Home screen (PWA stage 1, D-c6a; mockup state h): a hint in narrow browser windows, not in the installed app ----
	function pwaHint() {
		if (!prefs.pwaHint || !matchMedia('(max-width:760px)').matches || matchMedia('(display-mode: standalone)').matches || navigator.standalone) return;
		const how = el('ol', { hidden: 'hidden' }, el('li', { text: L.pwaAndroid }), el('li', { text: L.pwaIos }));
		const show = el('button', { type: 'button', cls: 'btn pri', text: L.pwaHow, 'aria-expanded': 'false' });
		const hide = el('button', { type: 'button', cls: 'btn', text: L.pwaHide });
		const box = el('div', { id: 'pwa-hint', role: 'note' }, el('b', { text: L.pwaB }), el('span', { text: L.pwaT }), how, el('div', { cls: 'r' }, show, hide));
		show.addEventListener('click', () => { how.hidden = !how.hidden; show.setAttribute('aria-expanded', String(!how.hidden)); });
		hide.addEventListener('click', () => { box.remove(); save({ pwaHint: false }).catch(fail); }); // a Nextcloud user setting
		document.body.append(box);
	}

	// ---- Search ----
	let timer = null;
	$('q').addEventListener('input', e => {
		clearTimeout(timer);
		timer = setTimeout(() => { leaveShared(); query = e.target.value.trim(); renderTree(); showList(); if (query) level(2); }, 250);
	});
	window.addEventListener('hashchange', fromHash);
	loadTree().catch(fail);
	loadShares().then(refreshMarks, () => {});
	pwaHint();
})();
