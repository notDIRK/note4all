// Note4ALL online view: notebooks | content | note, like a file explorer. Read only; keeps nothing in the browser (no
// storage, no cache: every request is fetched with cache 'no-store', the server answers no-store). Column widths,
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
	document.querySelectorAll('.back').forEach(b => b.addEventListener('click', () => level(Number(b.dataset.to))));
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
		const isSel = (k, v) => !query && !filter.inc.length && !filter.exc.length && view.kind === k && (view.id === v || view.view === v);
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
					el('span', { cls: 'cnt', text: String(f.total) })], {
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
		if ((T.tags || []).length) {
			const tl = el('ul');
			for (const g of T.tags) {
				const name = g.enc ? L.encrypted : g.title;
				const state = filter.inc.includes(g.id) ? '✓' : filter.exc.includes(g.id) ? '−' : '';
				tl.append(el('li', {}, node([el('span', { cls: 'st', text: state, 'aria-hidden': 'true' }), el('span', { cls: 'dot', vars: { '--c': tagColor(name) }, 'aria-hidden': 'true' }),
					el('span', { cls: 'name', text: '#' + name }), el('span', { cls: 'cnt', text: String(g.count) })],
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
		view = { kind: 'folder', id };
		query = ''; $('q').value = '';
		// open the notebooks above it (a parent loop in broken data ends: each notebook once, at most 100 levels)
		for (let p = F.get(id)?.parent, seen = new Set([id]); p && !seen.has(p) && seen.size < 100; p = F.get(p)?.parent) { seen.add(p); open.add(p); }
		renderTree(); showList(); level(2);
	}
	function goView(v) { view = { kind: 'view', view: v }; query = ''; $('q').value = ''; renderTree(); showList(); level(2); }
	function addTag(id) {
		if (!filter.inc.includes(id)) filter.inc.push(id);
		filter.exc = filter.exc.filter(x => x !== id);
		renderTree(); showList(); level(2);
	}
	function setFilter(f) { filter = f; renderTree(); showList(); }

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
		} else c.append({ all: L.all, orphans: L.orphans, conflicts: L.conflicts }[view.view] || '');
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

	function showList() { crumb(); filterBar(); list(0).catch(fail); }

	async function list(offset) {
		const my = ++listToken;
		const box = $('list');
		const filtering = filter.inc.length || filter.exc.length;
		const params = query || filtering
			? { q: query, inc: filter.inc.join(','), exc: filter.exc.join(','), mode: filter.mode, offset }
			: view.kind === 'folder' ? { folder: view.id, offset } : { view: view.view, offset };
		const r = await api('notes', params);
		if (my !== listToken) return; // a newer list was asked for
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
							el('div', {}, el('div', { cls: 't', text: folderTitle(f) }), el('div', { cls: 'm', text: fmt(L.entries, f.total) })));
						go.addEventListener('click', () => goFolder(f.id));
						const row = el('div', { cls: 'row sub' }, go);
						row.addEventListener('contextmenu', e => { e.preventDefault(); folderMenu(f, e); });
						box.append(row);
					}
				}
			}
			box.append(el('div', { cls: 'sec', id: 'notes-count', text: fmt(L.notes, r.total) }));
			if (!r.total) box.append(el('div', { cls: 'empty', text: L.noNotes }));
		}
		box.querySelector('.more')?.remove();
		const showFolder = !!(query || filtering || view.kind === 'view');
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
			el('div', {}, el('div', { cls: 't' + (n.enc ? ' enc' : '') }, title,
				n.attachments ? el('span', { title: L.attachments, 'aria-label': L.attachments, text: ' 📎' }) : null,
				n.conflict ? el('span', { cls: 'conf', text: L.conflict }) : null), meta));
		go.addEventListener('click', () => openNote(n));
		const tags = n.tags?.length ? el('div', { cls: 'tags' }, ...n.tags.map(id => tagChip(id)).filter(Boolean)) : null;
		const row = el('div', { cls: 'row' + (n.done ? ' done' : '') + (n.id === selected ? ' sel' : ''), 'data-note': n.id, vars: { '--ind': (12 + depth * 18) + 'px' } }, go);
		if (tags) go.lastChild.append(tags);
		row.addEventListener('contextmenu', e => { e.preventDefault(); noteMenu(n, e); });
		go.addEventListener('keydown', e => { if (e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) { e.preventDefault(); noteMenu(n, e); } });
		return row;
	}

	// ---- Column 3: the note ----
	let current = null;
	function openNote(n) {
		if (!ID.test(n.id)) return;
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
		reader.append(
			el('div', { cls: 'head' },
				el('h2', { text: (n.todo ? (n.done ? '☑ ' : '☐ ') : '') + (n.enc ? '🔒 ' + L.encrypted : (n.title || L.untitled)) }),
				meta,
				n.tags?.length ? el('div', { cls: 'tags' }, ...n.tags.map(id => tagChip(id)).filter(Boolean)) : null,
				el('div', { cls: 'btns' },
					el('a', { cls: 'btn pri open', id: 'open-joplin', href: joplinUrl(n.id), title: L.openTitle, text: L.open }),
					el('button', { type: 'button', cls: 'btn', id: 'copy-link', text: L.copy, on: copyLink }))),
			// No allow-scripts: nothing in the note can run. allow-same-origin only so that the note's images load
			// with the login (the document's own CSP forbids scripts as well); allow-modals only for printing.
			el('iframe', { title: L.note, referrerpolicy: 'no-referrer', sandbox: 'allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation allow-modals', src: base + 'note/' + n.id }),
		);
		if (location.hash !== '#note=' + n.id) history.replaceState(null, '', '#note=' + n.id);
		level(3);
	}
	function copyLink() {
		const u = location.origin + location.pathname + '#note=' + selected;
		navigator.clipboard?.writeText(u).then(() => { const b = $('copy-link'); if (b) b.textContent = L.copied; }, () => {});
	}
	function fromHash() {
		const m = /^#note=([0-9a-f]{32})$/.exec(location.hash);
		if (m && m[1] !== selected) openNote({ id: m[1], title: '', updated: 0 });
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
			{ label: L.copy, run: () => { selected = n.id; copyLink(); } },
			'-',
			{ label: L.mShowIn, disabled: !F.has(n.folder), run: () => { goFolder(n.folder); } },
			{ label: L.mByTags, disabled: !n.tags?.length, run: () => setFilter({ inc: [...n.tags], exc: [], mode: 'all' }) },
			'-',
			{ label: L.mPrint, run: () => printNote(n) },
			hiddenNoteIds.includes(n.id)
				? { label: L.mUnhideNote, run: () => saveHidden('hiddenNotes', hiddenNoteIds.filter(id => id !== n.id)) }
				: { label: L.mHideNote, run: () => saveHidden('hiddenNotes', [...hiddenNoteIds, n.id]) },
			{ label: L.mMove, disabled: true }, // writing comes later, with its own approval
			{ label: L.mShare, disabled: true }, // sharing comes later (0.3)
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
			{ label: L.mShare, disabled: true }, // sharing comes later (0.3)
		]);
	}
	function printNote(n) {
		if (selected !== n.id) openNote(n);
		const fr = document.querySelector('#reader iframe');
		const go = () => { try { fr.contentWindow.print(); } catch (err) { fail(err); } };
		if (fr.contentDocument?.readyState === 'complete' && fr.contentDocument.querySelector('article')) go();
		else fr.addEventListener('load', go, { once: true });
	}

	// ---- Search ----
	let timer = null;
	$('q').addEventListener('input', e => {
		clearTimeout(timer);
		timer = setTimeout(() => { query = e.target.value.trim(); renderTree(); showList(); if (query) level(2); }, 250);
	});
	window.addEventListener('hashchange', fromHash);
	loadTree().catch(fail);
})();
