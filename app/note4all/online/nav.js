// Note4ALL online view, 0.6 P1: the navigation (approved mockup, scenes 1-6, 12, 14, 17, 18). Served in front of
// online.js in the same script response (the page's policy allows exactly that URL); online.js takes N4NAV, removes it
// from the global object and calls it with its own helpers and state (x). Everything shown goes through DOM APIs.
// - B21 sections (notebooks, links, tags, hidden) with draggable/keyboard splitters, saved sizes, collapsible; phone stacked
// - B4 multi-select (Ctrl/Shift+click, Ctrl+A, Shift+arrows), bulk move (dialog, drag) and trash, each with undo
// - B5/B8/B10 drag: badge, forbidden targets greyed, line "between" (custom order) vs. area "into", the open notebook's
//   note list as a target, 0.7 s hover opens a notebook, autoscroll, Esc (the browser), a short animation, undo
// - B6 expand/collapse menu + numpad * / -, B9 sort A-Z/Z-A/custom, B14 favourites, B15 pins, B20 symbol + colour,
//   B19 own context menu (not in text fields or the editor; Shift+right click = the browser's), B30 links to the note
// Marks are written by the server (POST api/folder|note/{id}/marks): Joplin's icon prop and the Multitool's user_data.
'use strict';
globalThis.N4NAV = x => {
	const { el, fmt, L, $ } = x;
	const nav = { sort: 'custom', sizes: {}, closed: [], ...(x.prefs.nav || {}) };
	if (!nav.sizes || Array.isArray(nav.sizes)) nav.sizes = {}; // PHP sends an empty object as []
	let navTimer = null;
	const saveNav = () => { clearTimeout(navTimer); navTimer = setTimeout(() => { navTimer = null; x.save({ nav }).catch(x.fail); }, 400); };
	const PHONE = () => matchMedia('(max-width: 760px), (pointer: coarse)').matches;
	const typing = t => !!t?.closest?.('input,textarea,select,[contenteditable=""],[contenteditable="true"],.ProseMirror,#reader .edit .body');
	const titleOf = f => x.folderTitle(f);

	// ---- B9/B15: order of notebooks of one level: pinned first, then the chosen sort ----
	const coll = (() => { try { return new Intl.Collator(x.loc, { numeric: true, sensitivity: 'base' }); } catch { return null; } })();
	const byName = (a, b) => (coll ? coll.compare(titleOf(a), titleOf(b)) : titleOf(a).localeCompare(titleOf(b))) || (a.id < b.id ? -1 : 1);
	function order(list) {
		const l = [...list];
		if (nav.sort === 'az') l.sort(byName);
		else if (nav.sort === 'za') l.sort((a, b) => -byName(a, b));
		return [...l.filter(f => f.pinned), ...l.filter(f => !f.pinned)]; // custom: the server's order (Multitool order, then name)
	}
	function setSort(s) { nav.sort = s; saveNav(); x.renderTree(); }
	const sortLabel = s => ({ custom: L.nvSortCustom, az: L.nvSortAz, za: L.nvSortZa })[s];
	const sortItems = prefix => ['custom', 'az', 'za'].map(s => ({ label: (prefix ? prefix + ': ' : '') + sortLabel(s), hint: nav.sort === s ? '✓' : '', run: () => setSort(s) }));

	// ---- B21: sections ----
	const scroll = new Map();
	let refocus = null; // what had the focus in the tree before it was drawn again (the same element gets it back)
	function keepScroll() {
		for (const b of document.querySelectorAll('#tree .secbody')) scroll.set(b.parentElement.dataset.sec, b.scrollTop);
		const a = document.activeElement;
		refocus = !a?.closest?.('#tree') ? null : a.matches('.nsplit') ? `#tree .nsplit[data-sec="${a.dataset.sec}"]` : a.id ? '#' + CSS.escape(a.id)
			: a.dataset.folder ? `#tree button.${[...a.classList].join('.')}[data-folder="${a.dataset.folder}"]` : a.dataset.view ? `#tree button.go[data-view="${a.dataset.view}"]`
				: a.dataset.tag ? `#tree button.go[data-tag="${a.dataset.tag}"]` : null;
	}
	function restoreScroll() {
		for (const b of document.querySelectorAll('#tree .secbody')) { const t = scroll.get(b.parentElement.dataset.sec); if (t) b.scrollTop = t; }
		if (refocus && (!document.activeElement || document.activeElement === document.body)) document.querySelector(refocus)?.focus({ preventScroll: true });
		refocus = null;
	}
	/** A section: header (collapses it), optional extra buttons, body. */
	function section(key, title, body, o = {}) {
		const closed = nav.closed.includes(key);
		const hd = el('button', { type: 'button', cls: 'sechd', 'aria-expanded': String(!closed), id: 'sechd-' + key },
			el('span', { cls: 'chev', 'aria-hidden': 'true', text: closed ? '›' : '⌄' }), el('span', { text: title }), o.count !== undefined ? el('span', { cls: 'cnt', text: String(o.count) }) : null);
		hd.addEventListener('click', () => { nav.closed = closed ? nav.closed.filter(k => k !== key) : [...nav.closed, key]; saveNav(); x.renderTree(); });
		const s = el('div', { cls: 'navsec' + (closed ? ' closed' : ''), 'data-sec': key, role: 'group', 'aria-labelledby': 'sechd-' + key },
			el('div', { cls: 'sechead' }, hd, ...(o.extra || [])), el('div', { cls: 'secbody', hidden: closed ? 'hidden' : null }, ...[].concat(body)));
		if (nav.sizes[key] && !closed) s.style.setProperty('--h', nav.sizes[key] + 'px');
		if (nav.sizes[key]) s.classList.add('sized');
		return s;
	}
	/** Splitters in front of every section below the notebooks; the notebooks take the rest. */
	function splitters(tree) {
		for (const s of tree.querySelectorAll(':scope > .navsec')) {
			const key = s.dataset.sec;
			if (key === 'views' || key === 'nb' || s.classList.contains('closed')) continue;
			const cur = () => Math.round(s.getBoundingClientRect().height);
			const sp = el('div', { cls: 'nsplit', role: 'separator', tabindex: '0', 'aria-orientation': 'horizontal', 'data-sec': key,
				'aria-label': fmt(L.nvSplit, s.querySelector('.sechd span:nth-child(2)')?.textContent || key), 'aria-valuemin': '48', 'aria-valuemax': '2000' });
			const set = h => { nav.sizes[key] = Math.round(Math.max(48, Math.min(2000, h))); s.style.setProperty('--h', nav.sizes[key] + 'px'); s.classList.add('sized'); sp.setAttribute('aria-valuenow', String(cur())); };
			sp.addEventListener('pointerdown', e => {
				e.preventDefault();
				sp.setPointerCapture(e.pointerId);
				const y0 = e.clientY, h0 = cur();
				const move = ev => set(h0 - (ev.clientY - y0));
				const up = () => { sp.removeEventListener('pointermove', move); sp.removeEventListener('pointerup', up); saveNav(); };
				sp.addEventListener('pointermove', move);
				sp.addEventListener('pointerup', up);
			});
			sp.addEventListener('keydown', e => {
				const step = e.shiftKey ? 60 : 20;
				const to = { ArrowUp: cur() + step, ArrowDown: cur() - step, Home: 2000, End: 48 }[e.key];
				if (e.key === 'Enter') { e.preventDefault(); delete nav.sizes[key]; saveNav(); x.renderTree(); x.focusLater(`#tree .nsplit[data-sec="${key}"]`); return; }
				if (to === undefined) return;
				e.preventDefault();
				set(to);
				saveNav();
			});
			sp.addEventListener('dblclick', () => { delete nav.sizes[key]; saveNav(); x.renderTree(); }); // the fitting size again
			s.before(sp);
			requestAnimationFrame(() => sp.setAttribute('aria-valuenow', String(cur())));
		}
	}
	function header() { // buttons in the column title: expand all, collapse all
		const t = document.querySelector('#p1 .ptitle');
		if (!t || $('nav-expand')) return;
		const b = (id, text, label, run) => { const e = el('button', { type: 'button', id, cls: 'hbtn', title: label, 'aria-label': label, text }); e.addEventListener('click', run); return e; };
		t.querySelector('.collapse')?.before(b('nav-expand', '⇕', L.nvExpandAll, () => expandAll(true)), b('nav-collapse', '⇳', L.nvCollapseAll, () => expandAll(false)));
	}

	// ---- B6: expand / collapse ----
	function below(id) { const out = []; const st = [id]; while (st.length && out.length < 100000) { const p = st.pop(); for (const f of x.kids.get(p) || []) { out.push(f.id); st.push(f.id); } } return out; }
	function expandBelow(id, on) {
		for (const k of [id, ...below(id)]) if ((x.kids.get(k) || []).length || (x.hiddenKids.get(k) || []).length) on ? x.open.add(k) : x.open.delete(k);
		x.renderTree();
		x.focusLater(`#tree button.go[data-folder="${id}"]`);
	}
	function expandAll(on) { if (on) for (const f of x.F.values()) { if ((x.kids.get(f.id) || []).length) x.open.add(f.id); } else x.open.clear(); x.renderTree(); }
	const expandItems = f => [
		{ label: L.nvExpandBelow, hint: 'Num *', run: () => expandBelow(f.id, true) },
		{ label: L.nvCollapseBelow, hint: 'Num -', run: () => expandBelow(f.id, false) },
		{ label: L.nvExpandAll, run: () => expandAll(true) },
		{ label: L.nvCollapseAll, run: () => expandAll(false) },
	];

	// ---- B14/B15/B20: marks ----
	async function mark(kind, id, data) {
		const send = () => x.postJson(kind + '/' + id + '/marks', data);
		const r = await (kind === 'note' ? x.aroundEditor(id, send) : send()); // the note open in the editor: with its saver
		if (r.status !== 200 || r.j.ok !== true) { x.toast(x.writeError(r)); return r; }
		await x.loadTree().catch(x.fail);
		if (kind === 'note' || (x.view().kind === 'view' && x.view().view === 'favorites')) x.showList(2);
		return r;
	}
	function folderItems(f) {
		if (!x.EDIT || f.enc || f.isHidden) return [...expandItems(f), '-', ...sortItems(L.nvSortSub)];
		return [
			{ label: L.nvIcon, run: () => iconPicker(f) },
			{ label: L.nvColor, hint: '›', run: () => colorPicker(f) },
			f.favorite ? { label: L.nvUnfav, run: () => mark('folder', f.id, { favourite: false }) } : { label: L.nvFav, run: () => mark('folder', f.id, { favourite: true }) },
			f.pinned ? { label: L.nvUnpin, run: () => mark('folder', f.id, { pin: false }) } : { label: L.nvPin, run: () => mark('folder', f.id, { pin: true }) },
			'-', { label: L.nvUp, hint: 'Alt+↑', run: () => step(f, -1) }, { label: L.nvDown, hint: 'Alt+↓', run: () => step(f, 1) },
			'-', ...expandItems(f), '-', ...sortItems(L.nvSortSub),
		];
	}
	function noteItems(n) {
		if (!x.EDIT || n.enc || n.conflict) return [];
		return [
			n.favorite ? { label: L.nvUnfav, run: () => mark('note', n.id, { favourite: false }) } : { label: L.nvFav, run: () => mark('note', n.id, { favourite: true }) },
			n.pinned ? { label: L.nvUnpin, run: () => mark('note', n.id, { pin: false }) } : { label: L.nvPin, run: () => mark('note', n.id, { pin: true }) },
		];
	}
	const colorDot = f => f.color && x.COLORS[f.color] ? el('span', { cls: 'cdot', vars: { '--c': x.COLORS[f.color] }, title: L['nvC_' + f.color], 'aria-label': L['nvC_' + f.color] }) : null;
	const pinMark = o => o.pinned ? el('span', { cls: 'pin', title: L.nvPinned, 'aria-label': L.nvPinned, text: '📌' }) : null;

	let pop = null;
	function closePopup(refocus = true) { if (!pop) return; const p = pop; pop = null; p.el.remove(); document.removeEventListener('pointerdown', p.away, true); document.removeEventListener('keydown', p.key, true); if (refocus && p.back?.isConnected) p.back.focus(); }
	function popup(id, label, kids, anchor) {
		closePopup(false);
		const back = anchor;
		const box = el('div', { cls: 'npop', id, role: 'dialog', 'aria-label': label }, ...kids);
		document.body.append(box);
		const r = (anchor?.getBoundingClientRect?.() || { left: 40, bottom: 120 });
		box.style.left = Math.max(4, Math.min(r.left + 20, innerWidth - box.offsetWidth - 4)) + 'px';
		box.style.top = Math.max(4, Math.min(r.bottom + 2, innerHeight - box.offsetHeight - 4)) + 'px';
		const away = e => { if (!box.contains(e.target)) closePopup(false); };
		const key = e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closePopup(); } };
		document.addEventListener('pointerdown', away, true);
		document.addEventListener('keydown', key, true);
		pop = { el: box, away, key, back };
		return box;
	}
	// A small built-in set (no downloads): emoji with English and German search words, in four groups
	const EMOJI = [
		['📁', 'folder ordner', 0], ['📥', 'inbox eingang', 0], ['💼', 'work arbeit job', 0], ['🏡', 'home haus zuhause privat', 0], ['🌱', 'plant garden garten pflanze', 2],
		['✈️', 'travel reisen flug', 3], ['🍝', 'food essen rezepte kochen', 0], ['📚', 'books bücher buch lernen', 1], ['🏃', 'sport laufen verein', 0], ['🧭', 'compass kompass wiki', 1],
		['💡', 'idea idee', 1], ['⭐', 'star stern favorit', 0], ['📌', 'pin anheften', 1], ['🎯', 'goal ziel', 1], ['🧪', 'test labor', 1], ['🗂️', 'archive archiv ablage', 1],
		['🛠️', 'tools werkzeug technik', 1], ['💶', 'money geld finanzen', 1], ['🧾', 'receipt beleg rechnung steuer', 1], ['🏥', 'health gesundheit arzt', 3], ['🎓', 'school schule studium', 1],
		['🎵', 'music musik', 1], ['🎨', 'art kunst design', 1], ['📷', 'photo foto kamera', 1], ['🐾', 'pet haustier tiere', 2], ['🚗', 'car auto', 3], ['🏠', 'house haus wohnung', 3],
		['🌍', 'world welt reisen', 3], ['🔒', 'lock privat geheim', 1], ['❤️', 'heart herz liebe', 0], ['✅', 'done erledigt aufgaben todo', 0], ['🗓️', 'calendar kalender termine', 1],
		['📝', 'note notiz schreiben', 0], ['📖', 'book buch lesen', 1], ['🧠', 'brain gehirn wissen zettelkasten', 1], ['🌳', 'tree baum natur', 2], ['🌸', 'flower blume', 2], ['☀️', 'sun sonne sommer', 2],
		['🐟', 'fish fisch', 2], ['🏔️', 'mountain berg', 3], ['🏖️', 'beach strand urlaub', 3], ['🚲', 'bike fahrrad', 3], ['🚆', 'train zug bahn', 3], ['🛒', 'shopping einkaufen', 0],
	];
	function iconPicker(f) {
		const q = el('input', { type: 'search', id: 'icon-q', cls: 'full', placeholder: L.nvIconSearch, 'aria-label': L.nvIconSearch, autocomplete: 'off' });
		const grid = el('div', { cls: 'emogrid', role: 'listbox', 'aria-label': L.nvIcon });
		const tabs = el('div', { cls: 'emotabs', role: 'tablist' });
		let group = 0;
		const draw = () => {
			grid.textContent = '';
			const words = q.value.trim().toLowerCase();
			for (const [e, kw, g] of EMOJI) {
				if (words ? !kw.includes(words) : g !== group) continue;
				const b = el('button', { type: 'button', cls: 'emo', role: 'option', 'aria-label': kw.split(' ')[0], title: kw, text: e });
				b.addEventListener('click', () => { closePopup(); mark('folder', f.id, { icon: e }); });
				grid.append(b);
			}
			for (const t of tabs.children) t.setAttribute('aria-selected', String(!words && Number(t.dataset.g) === group));
		};
		[L.nvIcFreq, L.nvIcObj, L.nvIcNat, L.nvIcTrav].forEach((t, i) => {
			const b = el('button', { type: 'button', role: 'tab', 'data-g': String(i), text: t });
			b.addEventListener('click', () => { group = i; q.value = ''; draw(); });
			tabs.append(b);
		});
		q.addEventListener('input', draw);
		const none = el('button', { type: 'button', cls: 'btn', id: 'icon-none', text: L.nvIconNone, disabled: f.icon ? null : 'disabled' });
		none.addEventListener('click', () => { closePopup(); mark('folder', f.id, { icon: '' }); });
		const close = el('button', { type: 'button', cls: 'x', 'aria-label': L.close || '×', text: '×' });
		close.addEventListener('click', () => closePopup());
		popup('icon-pop', L.nvIcon, [el('div', { cls: 'ph' }, el('b', { text: L.nvIcon }), close), q, tabs, grid, el('div', { cls: 'pf' }, none, el('span', { cls: 'hint', text: L.nvIconHint }))], nodeEl(f.id));
		draw();
		q.focus();
	}
	function colorPicker(f) {
		const sw = [];
		for (const c of Object.keys(x.COLORS)) {
			const b = el('button', { type: 'button', cls: 'csw' + (f.color === c ? ' on' : ''), 'data-color': c, vars: { '--c': x.COLORS[c] }, title: L['nvC_' + c], 'aria-label': L['nvC_' + c], 'aria-pressed': String(f.color === c) });
			b.addEventListener('click', () => { closePopup(); mark('folder', f.id, { color: c }); });
			sw.push(b);
		}
		const none = el('button', { type: 'button', cls: 'csw none', 'data-color': '', title: L.nvColorNone, 'aria-label': L.nvColorNone, 'aria-pressed': String(!f.color) });
		none.addEventListener('click', () => { closePopup(); mark('folder', f.id, { color: null }); });
		popup('color-pop', L.nvColor, [el('div', { cls: 'swgrid' }, ...sw, none)], nodeEl(f.id));
		sw[0].focus();
	}
	const nodeEl = id => document.querySelector(`#tree button.go[data-folder="${id}"]`);

	// ---- B4: multi-select ----
	const sel = new Map(); // 'note:id' | 'folder:id' -> {kind, id, title, from}
	let anchor = null;
	const keyOf = (k, id) => k + ':' + id;
	const itemOf = b => {
		if (b.dataset.id) { const n = x.listNote(b.dataset.id); return n ? { kind: 'note', id: n.id, title: n.enc ? L.encrypted : (n.title || L.untitled), from: n.folder } : null; }
		const fid = b.dataset.folder || b.dataset.sub;
		const f = fid && x.F.get(fid);
		return f && !f.enc ? { kind: 'folder', id: f.id, title: titleOf(f), from: f.parent || '' } : null;
	};
	const scopeButtons = b => b.closest('#list') ? [...document.querySelectorAll('#list .row[data-note] > button.go')]
		: [...document.querySelectorAll('#tree .navsec[data-sec="nb"] button.go[data-folder]')];
	function toggle(b, range) {
		const it = itemOf(b);
		if (!it) return;
		if (range && anchor && anchor.isConnected && scopeButtons(anchor).includes(b)) {
			const bs = scopeButtons(b), i = bs.indexOf(anchor), j = bs.indexOf(b);
			for (const y of bs.slice(Math.min(i, j), Math.max(i, j) + 1)) { const t = itemOf(y); if (t) sel.set(keyOf(t.kind, t.id), t); }
		} else {
			const k = keyOf(it.kind, it.id);
			if (!sel.size && x.selected() && b.closest('#list') && x.selected() !== it.id) { const cur = document.querySelector(`#list .row[data-note="${x.selected()}"] > button.go`); const t = cur && itemOf(cur); if (t) sel.set(keyOf('note', t.id), t); }
			sel.has(k) ? sel.delete(k) : sel.set(k, it);
			anchor = b;
		}
		paint();
	}
	function clearSel() { if (!sel.size) return; sel.clear(); anchor = null; paint(); }
	function paint() {
		for (const r of document.querySelectorAll('.msel')) { r.classList.remove('msel'); r.querySelector(':scope > button.go')?.removeAttribute('aria-pressed'); }
		for (const it of sel.values()) {
			const r = it.kind === 'note' ? document.querySelector(`#list .row[data-note="${it.id}"]`) : document.querySelector(`#tree .node:has(> button.go[data-folder="${it.id}"])`);
			r?.classList.add('msel');
			r?.querySelector(':scope > button.go')?.setAttribute('aria-pressed', 'true');
		}
		for (const id of landed) document.querySelector(`#list .row[data-note="${id}"], #tree .node:has(> button.go[data-folder="${id}"])`)?.classList.add('landed');
		let bar = $('selbar');
		if (!sel.size) { bar?.remove(); return; }
		if (!bar) { bar = el('div', { id: 'selbar', role: 'toolbar', 'aria-label': L.nvSelection }); document.querySelector('#p1 .ptitle')?.after(bar); }
		bar.textContent = '';
		const n = el('span', { cls: 'n', role: 'status', text: fmt(L.nvSelected, sel.size) });
		const mv = el('button', { type: 'button', cls: 'btn', id: 'sel-move', text: L.nvMove, disabled: x.EDIT ? null : 'disabled' });
		mv.addEventListener('click', () => bulkMoveDialog());
		const tr = el('button', { type: 'button', cls: 'btn', id: 'sel-trash', title: L.trMenu, 'aria-label': L.trMenu, text: '🗑', disabled: x.EDIT ? null : 'disabled' });
		tr.addEventListener('click', () => bulkTrashDialog());
		const cl = el('button', { type: 'button', cls: 'btn x', id: 'sel-clear', title: L.nvSelClear, 'aria-label': L.nvSelClear, text: '×' });
		cl.addEventListener('click', clearSel);
		bar.append(n, mv, tr, cl);
	}
	/** Ctrl+A selects all of the column, Shift+↑/↓ extends the selection; true if the key was used. */
	function selectKeys(e, b) {
		if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'a' && !e.altKey && !e.shiftKey) {
			e.preventDefault();
			for (const y of scopeButtons(b)) { const t = itemOf(y); if (t) sel.set(keyOf(t.kind, t.id), t); }
			anchor = b; paint(); return true;
		}
		if (e.shiftKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp') && !e.ctrlKey && !e.altKey) {
			e.preventDefault(); e.stopPropagation();
			const bs = scopeButtons(b), j = bs.indexOf(b) + (e.key === 'ArrowDown' ? 1 : -1);
			if (!bs[j]) return true;
			if (!sel.size) { const t = itemOf(b); if (t) sel.set(keyOf(t.kind, t.id), t); anchor = b; }
			const t = itemOf(bs[j]); if (t) sel.set(keyOf(t.kind, t.id), t);
			bs[j].focus(); paint(); return true;
		}
		return false;
	}
	function installSelection() {
		for (const id of ['tree', 'list']) {
			$(id).addEventListener('click', e => {
				const b = e.target.closest?.('button.go[data-id], button.go[data-folder], button.go[data-sub]');
				if (!b || e.button !== 0) return;
				if (e.ctrlKey || e.metaKey || e.shiftKey) {
					if (b.closest('.ghost') || (id === 'tree' && !b.closest('.navsec[data-sec="nb"]'))) return;
					e.preventDefault(); e.stopPropagation();
					toggle(b, e.shiftKey && !e.ctrlKey && !e.metaKey);
					b.focus();
				} else if (sel.size) clearSel();
			}, true);
		}
		$('list').addEventListener('keydown', e => { const b = e.target.closest?.('.row[data-note] > button.go'); if (b) selectKeys(e, b); }, true);
		document.addEventListener('keydown', e => { if (e.key === 'Escape' && sel.size && !x.dialogOpen() && !pop && !typing(e.target)) clearSel(); });
	}
	// what is inside a selected notebook goes with it: not sent again (a nested structure stays as it is)
	const selItems = () => { const all = [...sel.values()]; const fs = all.filter(i => i.kind === 'folder').map(i => i.id);
		return all.filter(i => !fs.some(id => id !== i.id && (i.kind === 'note' ? i.from === id || x.isBelow(i.from, id) : x.isBelow(i.id, id)))); };

	// ---- bulk move / trash, with undo ----
	async function bulk(action, items, target) {
		const r = await x.postJson('bulk', { action, items: items.map(i => ({ type: i.kind, id: i.id })), ...(action === 'move' ? { target } : {}) });
		const done = (r.j?.results || []).filter(y => y.code === 'ok').map(y => items.find(i => i.id === y.id && i.kind === y.type)).filter(Boolean);
		return { r, done };
	}
	async function moveMany(items, to) {
		if (items.length === 1) { const i = items[0]; const r = await x.move(i.kind, i.id, to, i.title); if (r.status === 200) flash([i.id]); else x.toast(x.writeError(r)); return r; }
		// the note open in the editor among them: saved or asked first (the move changes its file)
		if (!(await x.leaveEditorFor(e => items.some(i => i.kind === 'note' && i.id === e.id)))) return { status: 0, j: {} };
		const { r, done } = await bulk('move', items, to);
		const where = to ? titleOf(x.F.get(to) || { title: '' }) : L.topLevel;
		clearSel();
		if (done.length) {
			const text = done.length === items.length ? fmt(L.nvMovedN, done.length, where) : fmt(L.nvMovedPart, done.length, items.length, where) + ' ' + x.writeError(firstBad(r));
			x.toast(text, { label: L.undo, undo: true, run: () => undoMove(done) });
			if (to) x.open.add(to);
			flash(done.map(i => i.id));
		} else x.toast(x.writeError(firstBad(r)));
		await x.loadTree().catch(x.fail);
		x.showList(3);
		return { status: done.length ? 200 : r.status, j: r.j };
	}
	const firstBad = r => { const b = (r.j?.results || []).find(y => y.code !== 'ok' && y.code !== 'skipped'); return b ? { status: { refused: 403, busy: 423, notfound: 404 }[b.code] || r.status, j: b } : r; };
	async function undoMove(items) {
		const groups = new Map();
		for (const i of items) { if (!groups.has(i.from)) groups.set(i.from, []); groups.get(i.from).push(i); }
		let bad = null;
		for (const [from, list] of groups) { const { r, done } = await bulk('move', list, from); if (done.length < list.length) bad = firstBad(r); }
		if (bad) x.toast(x.writeError(bad));
		await x.loadTree().catch(x.fail);
		x.showList(3);
	}
	function bulkMoveDialog() {
		const items = selItems();
		if (!items.length) return;
		const folder = items.find(i => i.kind === 'folder');
		const first = folder || items[0];
		x.moveDialog(first.kind, first.id, first.title, items.every(i => i.from === first.from) ? first.from : null, {
			title: fmt(L.nvMoveTitle, items.length), back: $('sel-move'),
			run: to => moveMany(items, to),
		});
	}
	async function bulkTrashDialog() {
		const items = selItems();
		if (!items.length) return;
		// the note open in the editor (or in a notebook going to the trash): saved or asked first, as for one note
		if (!(await x.leaveEditorFor(e => items.some(i => (i.kind === 'note' && i.id === e.id) || (i.kind === 'folder' && !!e.folder && (e.folder === i.id || x.isBelow(e.folder, i.id))))))) return;
		const ok = el('button', { type: 'button', cls: 'btn pri red', text: L.trMenu });
		const cancel = x.cancelButton();
		const d = x.modal({ id: 'bulk-dlg', title: fmt(L.nvTrashTitle, items.length), body: [el('p', { text: L.nvTrashBody }), el('ul', { cls: 'blist' }, ...items.slice(0, 8).map(i => el('li', { text: i.title })), items.length > 8 ? el('li', { text: '…' }) : null)], foot: [cancel, ok], focus: ok, back: $('sel-trash') });
		cancel.addEventListener('click', () => d.close());
		ok.addEventListener('click', async () => {
			ok.disabled = true;
			const { r, done } = await bulk('trash', items);
			d.close();
			clearSel();
			if (done.length) x.toast(done.length === items.length ? fmt(L.nvTrashedN, done.length) : fmt(L.nvTrashedPart, done.length, items.length) + ' ' + x.writeError(firstBad(r)),
				{ label: L.undo, undo: true, run: () => untrashMany(done) });
			else x.toast(x.writeError(firstBad(r)));
			if (done.some(i => i.kind === 'note' && i.id === x.selected())) x.newGone();
			await x.loadTree().catch(x.fail);
			x.showList(3);
		});
	}
	async function untrashMany(items) {
		let bad = null;
		for (const i of items) { const r = await x.postJson(i.kind + '/' + i.id + '/untrash', {}); if (r.status !== 200 || r.j.ok !== true) bad = bad || r; }
		if (bad) x.toast(x.writeError(bad)); else x.toast(fmt(L.nvRestoredN, items.length));
		await x.loadTree().catch(x.fail);
		x.showList(3);
	}
	const landed = new Set();
	function flash(ids) { for (const id of ids) landed.add(id); setTimeout(() => { for (const id of ids) landed.delete(id); for (const e of document.querySelectorAll('.landed')) e.classList.remove('landed'); }, 1600); }

	// ---- B5/B8/B10: drag and drop ----
	let drag = null; // {items, el}
	let hover = null; // {id, timer}
	function canInto(items, to) { return items.every(d => x.canMove(d.kind === 'note' ? { kind: 'note', id: d.id, folder: d.from } : { kind: 'folder', id: d.id }, to)); }
	const forbidden = (items, to) => items.some(d => d.kind === 'folder' && (d.id === to || x.isBelow(to, d.id)));
	function badge(items) {
		const notes = items.filter(i => i.kind === 'note').length, folders = items.length - notes;
		const text = items.length === 1 ? items[0].title : folders && notes ? fmt(L.nvDragMixed, items.length) : folders ? fmt(L.nvDragFolders, folders) : fmt(L.nvDragNotes, notes);
		const b = el('div', { id: 'dragbadge', 'aria-hidden': 'true' }, el('span', { cls: 'ico', text: folders ? '📁' : '📄' }), el('span', { text }), items.length > 1 ? el('span', { cls: 'n', text: String(items.length) }) : null);
		document.body.append(b);
		return b;
	}
	function dragSource(elm, item) {
		if (!x.EDIT || !x.FINE) return;
		elm.setAttribute('draggable', 'true');
		elm.addEventListener('dragstart', e => {
			const it = item.kind === 'note' ? { kind: 'note', id: item.id, title: item.title, from: item.folder } : { kind: 'folder', id: item.id, title: item.title, from: x.F.get(item.id)?.parent || '' };
			const k = keyOf(it.kind, it.id);
			const items = sel.has(k) ? selItems() : [it];
			if (!sel.has(k)) clearSel();
			const b = badge(items);
			drag = { items, el: elm };
			// one note may also go into the text of the note being edited (B35): there as a link, in the Markdown field as text
			const one = items.length === 1 && it.kind === 'note';
			e.dataTransfer.effectAllowed = one ? 'copyMove' : 'move';
			e.dataTransfer.setData('application/x-note4all', it.kind + ':' + it.id);
			if (one) e.dataTransfer.setData('text/plain', '[' + String(it.title || '').replace(/[\r\n]+/g, ' ').replace(/([\[\]\\])/g, '\\$1') + '](:/' + it.id + ')');
			try { e.dataTransfer.setDragImage(b, 12, 12); } catch { /* the default picture */ }
			elm.classList.add('dragging');
			for (const g of document.querySelectorAll('#tree button.go[data-folder]')) if (forbidden(items, g.dataset.folder)) g.closest('.node').classList.add('forbid');
		});
		elm.addEventListener('dragend', endDrag);
	}
	// A dragged note gives its link as text (B35, for the Markdown field): no other field takes it (title, search).
	const noInput = e => drag && e.target instanceof HTMLInputElement;
	document.addEventListener('dragover', e => { if (noInput(e)) e.dataTransfer.dropEffect = 'none'; }, true);
	document.addEventListener('drop', e => { if (noInput(e)) e.preventDefault(); }, true);
	function endDrag() {
		drag?.el?.classList.remove('dragging');
		drag = null;
		clearTimeout(hover?.timer); hover = null;
		$('dragbadge')?.remove();
		dropOff();
		for (const g of document.querySelectorAll('#tree .forbid')) g.classList.remove('forbid');
		listOff();
	}
	function dropOff(keep) {
		for (const y of document.querySelectorAll('#tree .drop, #tree .dropline')) if (y !== keep) { y.classList.remove('drop', 'dropline'); y.removeAttribute('aria-dropeffect'); delete y.dataset.pos; }
		if (!keep) $('droptip')?.remove();
	}
	function tip(e, text) {
		let t = $('droptip');
		if (!t) { t = el('div', { id: 'droptip', role: 'status' }); document.body.append(t); }
		if (t.textContent !== text) t.textContent = text;
		t.style.left = (e.clientX + 14) + 'px';
		t.style.top = (e.clientY + 18) + 'px';
	}
	// the list under the pointer scrolls when the pointer stays near its upper or lower edge (after 0.4 s, so that an
	// item near the edge can still be the target)
	let edge = null;
	function autoscroll(e) {
		const box = e.target.closest?.('.secbody, #p2');
		if (!box) { edge = null; return; }
		const r = box.getBoundingClientRect();
		const dir = e.clientY < r.top + 28 ? -1 : e.clientY > r.bottom - 28 ? 1 : 0;
		if (!dir) { edge = null; return; }
		if (edge?.box !== box || edge.dir !== dir) { edge = { box, dir, t: Date.now() }; return; }
		if (Date.now() - edge.t > 400) box.scrollTop += dir * 14;
	}
	/** What is under the pointer in the tree: {node, to, pos: into|before|after}. */
	function target(e) {
		const node = e.target.closest?.('#tree .node');
		const go = node?.querySelector(':scope > button.go[data-folder]');
		if (go && !node.classList.contains('ghost')) {
			const r = node.getBoundingClientRect(), y = (e.clientY - r.top) / r.height;
			const between = nav.sort === 'custom' && drag.items.every(i => i.kind === 'folder');
			return { node, to: go.dataset.folder, pos: between && y < 0.25 ? 'before' : between && y > 0.75 ? 'after' : 'into' };
		}
		const sec = e.target.closest?.('#tree .nbsec, #tree .navsec[data-sec="nb"] > .sechead');
		return sec && drag.items.every(i => i.kind === 'folder') ? { node: sec, to: '', pos: 'into' } : null;
	}
	function canBetween(items, t) {
		const p = x.F.get(t)?.parent || '';
		return !items.some(i => i.id === t) && (!p || canIntoOrSame(items, p));
	}
	const canIntoOrSame = (items, p) => items.every(d => d.id !== p && !x.isBelow(p, d.id));
	function treeDrop() {
		if (!x.EDIT || !x.FINE) return;
		const t0 = $('tree');
		// dragenter too: the browser takes the operation of the last dragenter/dragover, and a release right after
		// entering a child element (before its first dragover) would otherwise be refused
		const over = e => {
			if (!drag) return;
			autoscroll(e);
			const t = target(e);
			const into = t && t.pos === 'into' && t.to !== undefined && canInto(drag.items, t.to);
			const line = t && t.pos !== 'into' && canBetween(drag.items, t.to);
			// B10: hovering 0.7 s over a closed notebook opens it (also while dragging from the note list)
			const fid = t?.to || '';
			if (hover?.id !== fid) {
				clearTimeout(hover?.timer);
				hover = fid && !x.open.has(fid) && (x.kids.get(fid) || []).length ? { id: fid, timer: setTimeout(() => { if (drag) x.growBranch(fid); }, 700) } : { id: fid };
			}
			if (!into && !line) { dropOff(); return; }
			e.preventDefault();
			e.dataTransfer.dropEffect = 'move';
			dropOff(t.node);
			if (line) { t.node.classList.remove('drop'); t.node.removeAttribute('aria-dropeffect'); t.node.classList.add('dropline'); t.node.dataset.pos = t.pos; tip(e, fmt(L.nvDropBetween, titleOf(x.F.get(t.to)))); return; }
			t.node.classList.remove('dropline'); delete t.node.dataset.pos;
			t.node.classList.add('drop');
			t.node.setAttribute('aria-dropeffect', 'move');
			tip(e, fmt(L.mvDropTip, t.to ? x.folderPath(t.to) : L.pickTop));
		};
		t0.addEventListener('dragenter', over);
		t0.addEventListener('dragover', over);
		t0.addEventListener('dragleave', e => { if (!t0.contains(e.relatedTarget)) dropOff(); });
		t0.addEventListener('drop', e => {
			const d = drag, t = d && target(e);
			dropOff();
			if (!t) return;
			if (t.pos === 'into' && canInto(d.items, t.to)) { e.preventDefault(); endDrag(); moveMany(d.items, t.to); }
			else if (t.pos !== 'into' && canBetween(d.items, t.to)) { e.preventDefault(); endDrag(); reorder(d.items, t.to, t.pos); }
		});
		// B5: the note list of the open notebook is a target too
		const p2 = $('p2');
		const here = () => x.view().kind === 'folder' && x.F.has(x.view().id) ? x.view().id : null;
		const overList = e => {
			if (!drag) return;
			autoscroll(e);
			const to = here();
			if (!to || !canInto(drag.items, to)) { listOff(); return; }
			e.preventDefault();
			e.dataTransfer.dropEffect = 'move';
			if (!p2.classList.contains('dropin')) {
				p2.classList.add('dropin');
				p2.append(el('div', { id: 'listdrop', role: 'status' }, el('b', { text: fmt(L.nvDropList, titleOf(x.F.get(to))) }), el('span', { text: L.nvDropListHint })));
			}
		};
		p2.addEventListener('dragenter', overList);
		p2.addEventListener('dragover', overList);
		p2.addEventListener('dragleave', e => { if (!p2.contains(e.relatedTarget)) listOff(); });
		p2.addEventListener('drop', e => {
			const d = drag, to = here();
			listOff();
			if (!d || !to || !canInto(d.items, to)) return;
			e.preventDefault();
			endDrag();
			moveMany(d.items, to);
		});
	}
	function listOff() { $('p2')?.classList.remove('dropin'); $('listdrop')?.remove(); }
	/** B8: notebooks between two others (custom order, the Multitool's field o). */
	async function reorder(items, t, pos) {
		const p = x.F.get(t)?.parent || '';
		const moving = items.filter(i => (x.F.get(i.id)?.parent || '') !== p);
		if (moving.length) { // into the new parent first (no message of its own: one undo for the whole change)
			const { r, done } = await bulk('move', moving, p);
			if (done.length < moving.length) { if (done.length) await undoMove(done); x.toast(x.writeError(firstBad(r))); await x.loadTree().catch(x.fail); return; }
			await x.loadTree().catch(x.fail);
		}
		const want = orders(p, items.map(i => i.id), t, pos);
		const written = [];
		const write = async (id, o) => { const r = await x.postJson('folder/' + id + '/marks', { order: o }); return r.status === 200 && r.j.ok === true ? null : r; };
		let bad = null;
		for (const [id, o] of want) { const old = x.F.get(id)?.order ?? null; bad = await write(id, o); if (bad) break; written.push([id, old]); }
		const back = async () => { // the orders as they were (newest first), then the old parents
			let err = null;
			for (const [id, o] of [...written].reverse()) err = (await write(id, o)) || err;
			if (moving.length) await undoMove(moving);
			if (err) x.toast(x.writeError(err));
			await x.loadTree().catch(x.fail);
		};
		if (bad) { x.toast(x.writeError(bad)); await back(); return; } // nothing half-written stays
		x.toast(L.nvOrdered, { label: L.undo, undo: true, run: back });
		flash(items.map(i => i.id));
		await x.loadTree().catch(x.fail);
	}
	/**
	 * The orders to write so that `ids` stand before/after `t` in level p: as few writes as possible. The server sorts
	 * notebooks with an order first (ascending), then the rest by name; only notebooks in front of the new place that
	 * have no order yet get one, the moved ones get values between their neighbours.
	 */
	function orders(p, ids, t, pos) {
		const set = new Set(ids);
		const sib = (x.kids.get(p) || []).filter(f => !set.has(f.id));
		let at = sib.findIndex(f => f.id === t) + (pos === 'after' ? 1 : 0);
		if (at < 0) at = sib.length;
		const want = new Map();
		let lo = null;
		for (const f of sib.slice(0, at)) {
			const o = typeof f.order === 'number' ? f.order : null;
			if (o === null || (lo !== null && o <= lo)) { const v = (lo ?? 0) + 1000; want.set(f.id, v); lo = v; } else lo = o;
		}
		const nxt = sib[at] && typeof sib[at].order === 'number' && !want.has(sib[at].id) ? sib[at].order : null;
		const k = ids.length;
		if (lo === null) lo = nxt !== null ? nxt - 1000 * (k + 1) : 0;
		ids.forEach((id, j) => want.set(id, nxt !== null && nxt > lo ? lo + (nxt - lo) * (j + 1) / (k + 1) : lo + 1000 * (j + 1)));
		for (const [id, o] of [...want]) if (x.F.get(id)?.order === o) want.delete(id); // already so: nothing to write
		return want;
	}
	// B8 by keyboard: a notebook one place up or down among its siblings (custom order; Alt+↑/↓ or the menu)
	// one step after the other: a key pressed again before the last step is written works on the new order
	let steps = Promise.resolve();
	function step(f0, dir) {
		steps = steps.then(async () => {
			const f = x.F.get(f0.id);
			if (!f) return;
			const list = x.kids.get(f.parent || '') || [];
			const i = list.findIndex(y => y.id === f.id), j = i + dir;
			if (i < 0 || j < 0 || j >= list.length) return;
			if (nav.sort !== 'custom') { nav.sort = 'custom'; saveNav(); }
			await reorder([{ kind: 'folder', id: f.id, title: titleOf(f), from: f.parent || '' }], list[j].id, dir < 0 ? 'before' : 'after');
			x.focusLater(`#tree button.go[data-folder="${f.id}"]`);
		}).catch(x.fail);
	}

	// ---- B19: an own context menu everywhere (not in text fields or the editor; Shift+right click = the browser's) ----
	function areaMenu(e) {
		const t = e.target;
		const v = t.closest?.('#tree button.go[data-view]')?.dataset.view || t.closest?.('#tree .node')?.querySelector('button.go[data-view]')?.dataset.view;
		const refresh = { label: L.nvRefresh, run: () => { x.loadTree().catch(x.fail); x.showList(); } };
		const newNote = x.EDIT ? { label: L.wNewNote, hint: 'Alt+N', run: () => x.newNote(x.newFolder()) } : null;
		if (v) {
			const go = () => t.closest('#tree .node')?.querySelector('button.go')?.click();
			return [{ label: L.mOpen, run: go }, v === 'trash' ? null : newNote, refresh];
		}
		const hd = t.closest?.('#tree .sechead');
		if (hd) {
			const key = hd.parentElement.dataset.sec;
			const closed = nav.closed.includes(key);
			return [{ label: closed ? L.nvSecOpen : L.nvSecClose, run: () => hd.querySelector('.sechd').click() }, key === 'nb' ? '-' : null,
				...(key === 'nb' ? [{ label: L.nvExpandAll, run: () => expandAll(true) }, { label: L.nvCollapseAll, run: () => expandAll(false) }, '-', ...sortItems('')] : [])];
		}
		if (t.closest?.('#tree')) {
			return [x.EDIT ? { label: L.wNewNb, run: () => x.newFolderDialog('') } : null, newNote, '-',
				{ label: L.nvExpandAll, run: () => expandAll(true) }, { label: L.nvCollapseAll, run: () => expandAll(false) }, '-', refresh];
		}
		if (t.closest?.('#list, #p2')) {
			const f = x.view().kind === 'folder' ? x.view().id : null;
			return [x.EDIT && f ? { label: L.wNewNote, hint: 'Alt+N', run: () => x.newNote(f) } : null,
				{ label: L.nvSelectAll, run: () => { const b = document.querySelector('#list .row[data-note] > button.go'); if (b) { for (const y of scopeButtons(b)) { const it = itemOf(y); if (it) sel.set(keyOf(it.kind, it.id), it); } paint(); } } }, refresh];
		}
		return null; // elsewhere: no menu (the browser's is suppressed too)
	}
	function installMenus() {
		x.root.addEventListener('contextmenu', e => {
			if (e.defaultPrevented || e.shiftKey || typing(e.target)) return;
			e.preventDefault();
			const items = areaMenu(e);
			if (items && items.some(i => i && i !== '-')) x.menu(e, items);
		});
		$('tree').addEventListener('keydown', e => {
			const b = e.target.closest?.('button.go[data-folder]');
			if (!b) return;
			const f = x.F.get(b.dataset.folder);
			if (e.altKey && !e.ctrlKey && !e.metaKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown') && x.EDIT && f && !f.enc && !f.isHidden) {
				e.preventDefault(); e.stopPropagation(); step(f, e.key === 'ArrowUp' ? -1 : 1); return;
			}
			if (b.closest('.navsec[data-sec="nb"]') && selectKeys(e, b)) return;
			if (e.ctrlKey || e.altKey || e.metaKey) return;
			if (e.code === 'NumpadMultiply' || e.key === '*') { e.preventDefault(); expandBelow(b.dataset.folder, true); }
			else if (e.code === 'NumpadSubtract') { e.preventDefault(); expandBelow(b.dataset.folder, false); }
		});
	}

	// ---- B30/B33: "Links to this note (n)" with the linking notes ----
	const linkCache = new Map();
	function linked(li, n) {
		li.textContent = '';
		li.dataset.for = n?.id || '';
		if (!n || n.enc || !x.ID.test(n.id || '')) return;
		const c = linkCache.get(n.id);
		const label = fmt(L.nvLinksTo, c ? c.total : '…');
		const row = x.node([x.icon('link'), el('span', { cls: 'name', title: fmt(L.linkedWith, n.title || L.untitled), text: label })], { view: 'linked', sel: x.isLinkSel(n), go: () => x.goLinked(n) });
		li.append(row);
		row.append(x.helpButton('linked'));
		if (!c) {
			x.api('notes', { link: n.id }).then(r => { linkCache.set(n.id, { total: r.total || 0, notes: (r.notes || []).slice(0, 5) }); if (li.isConnected && li.dataset.for === n.id) linked(li, n); }, () => {}); // only if that note is still the one shown
			return;
		}
		if (!c.total) {
			row.classList.add('off');
			li.append(el('div', { cls: 'empty lempty', text: fmt(L.nvLinksNone, n.title || L.untitled) }));
			return;
		}
		const ul = el('ul');
		for (const m of c.notes) {
			const go = el('button', { type: 'button', cls: 'go', 'data-note': m.id }, el('span', { cls: 'ico', text: '📄' }), el('span', { cls: 'name', text: m.enc ? L.encrypted : (m.title || L.untitled) }));
			go.addEventListener('click', () => x.openNote(m, null, 'user'));
			ul.append(el('li', {}, el('div', { cls: 'node', vars: { '--ind': '30px' } }, el('span', { cls: 'tw' }), go)));
		}
		if (c.total > c.notes.length) {
			const more = el('button', { type: 'button', cls: 'more', text: fmt(L.more, c.total - c.notes.length) });
			more.addEventListener('click', () => x.goLinked(n));
			ul.append(el('li', {}, more));
		}
		li.append(ul);
	}

	// ---- B15: pinned notes on top of the list ----
	function pinnedFirst(notes, searching) {
		if (searching) return { pinned: [], rest: notes };
		const ids = new Set(notes.map(n => n.id));
		const pinned = notes.filter(n => n.pinned && !(n.parent && ids.has(n.parent)));
		return { pinned, rest: notes.filter(n => !pinned.includes(n)) };
	}

	return {
		order, section, splitters, keepScroll, restoreScroll, header, folderItems, noteItems, colorDot, pinMark, paint, dragSource, treeDrop,
		installSelection, installMenus, linked, pinnedFirst, clearLinks: () => linkCache.clear(), sortLabel: () => sortLabel(nav.sort),
		sortMenu: b => x.menu({ clientX: 0, clientY: 0, target: b }, sortItems(''), b), endDrag,
		// B37: the sort and the collapsed sections another device saved (the section sizes stay this device's until the
		// next load, as the column widths); not while a change of this page is still waiting to be saved. true = changed
		takePrefs: n => {
			if (navTimer !== null || drag || !n || typeof n !== 'object') return false; // not during a drag either
			const sort = ['custom', 'az', 'za'].includes(n.sort) ? n.sort : 'custom';
			const closed = Array.isArray(n.closed) ? n.closed.filter(k => typeof k === 'string') : [];
			if (sort === nav.sort && JSON.stringify([...closed].sort()) === JSON.stringify([...nav.closed].sort())) return false;
			nav.sort = sort;
			nav.closed = closed;
			return true;
		},
		// B35: the one note being dragged (for a link into the editor's text), else null
		dragNote: () => (drag && drag.items.length === 1 && drag.items[0].kind === 'note' ? drag.items[0] : null),
	};
};
