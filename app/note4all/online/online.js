// Note4ALL online view (spike D-bb9): tree, list and reader. Read only; keeps nothing in the browser (no storage,
// no cache: every request is fetched with cache 'no-store', the server answers no-store). All values from the server
// go into the page as text (textContent), never as HTML; the note itself is a separate, sandboxed document.
'use strict';
(() => {
	const root = document.getElementById('n4o');
	const base = root.dataset.base; // absolute URL of …/apps/note4all/online/
	const $ = id => document.getElementById(id);
	const el = (tag, props = {}, ...kids) => {
		const e = document.createElement(tag);
		for (const [k, v] of Object.entries(props)) {
			if (k === 'text') e.textContent = v; else if (k === 'cls') e.className = v; else if (k === 'on') e.addEventListener('click', v); else e.setAttribute(k, v);
		}
		for (const c of kids) e.append(c);
		return e;
	};
	const api = async (path, params = {}) => {
		const u = new URL(base + 'api/' + path);
		for (const [k, v] of Object.entries(params)) u.searchParams.set(k, v);
		const r = await fetch(u, { headers: { 'X-Note4ALL': '1' }, cache: 'no-store', credentials: 'same-origin' });
		if (!r.ok) throw new Error(path + ': HTTP ' + r.status);
		return r.json();
	};
	const date = ms => ms ? new Date(ms).toLocaleString('de-DE', { dateStyle: 'medium', timeStyle: 'short' }) : '';
	let current = null; // {params, button}
	let selected = null;

	function select(btn) {
		document.querySelectorAll('nav button.sel').forEach(b => b.classList.remove('sel'));
		if (btn) btn.classList.add('sel');
	}

	async function loadTree() {
		const t = await api('tree');
		const nav = $('tree');
		nav.textContent = '';
		if (t.missing) { nav.append(el('div', { cls: 'empty', text: 'Kein Ordner „Joplin“ in deinen Dateien.' })); return; }
		const ul = el('ul');
		const entry = (title, count, params, cls) => {
			const b = el('button', { type: 'button', on: () => { select(b); list(params, b); } }, el('span', { cls: 'cnt', text: String(count) }), title);
			if (cls) b.classList.add(cls);
			return el('li', {}, b);
		};
		ul.append(entry('Alle Notizen', t.all, { view: 'all' }));
		const kids = new Map();
		for (const f of t.folders) { if (!kids.has(f.parent)) kids.set(f.parent, []); kids.get(f.parent).push(f); }
		const branch = (pid, depth) => {
			const list = el('ul');
			for (const f of kids.get(pid) || []) {
				const li = entry(f.enc ? '🔒 (verschlüsselt)' : f.title || '(ohne Titel)', f.count, { folder: f.id }, f.enc ? 'enc' : '');
				if (kids.has(f.id) && depth < 50) li.append(branch(f.id, depth + 1));
				list.append(li);
			}
			return list;
		};
		const nb = el('li', {}, el('div', { cls: 'cnt', text: '' }), document.createTextNode('Notizbücher'), branch('', 0));
		ul.append(nb);
		if (t.orphans) ul.append(entry('Ohne Notizbuch', t.orphans, { view: 'orphans' }));
		if (t.conflicts) ul.append(entry('Konflikte', t.conflicts, { view: 'conflicts' }));
		nav.append(ul);
		const first = ul.querySelector('button');
		if (first && !current) { select(first); list({ view: 'all' }, first); }
	}

	async function list(params, btn, offset = 0) {
		current = { params, btn };
		const box = $('list');
		if (!offset) box.textContent = '';
		const r = await api('notes', { ...params, offset });
		if (current.params !== params) return; // a newer list was asked for
		box.querySelector('.more')?.remove();
		if (!r.total) box.append(el('div', { cls: 'empty', text: 'Keine Notizen.' }));
		for (const n of r.notes) {
			const b = el('button', { type: 'button', 'data-id': n.id, on: () => open(n) },
				el('div', { cls: 't' + (n.enc ? ' enc' : ''), text: (n.todo ? (n.done ? '☑ ' : '☐ ') : '') + (n.enc ? '🔒 (verschlüsselt)' : n.title || '(ohne Titel)') }),
				el('div', { cls: 'd', text: date(n.updated) }));
			box.append(b);
		}
		if (r.offset + r.notes.length < r.total) {
			const more = el('button', { type: 'button', cls: 'more', text: `Weitere ${r.total - r.offset - r.notes.length} laden`, on: () => list(params, btn, r.offset + r.notes.length) });
			box.append(more);
		}
	}

	function open(n) {
		selected = n.id;
		document.querySelectorAll('#list button.sel').forEach(b => b.classList.remove('sel'));
		document.querySelector(`#list button[data-id="${n.id}"]`)?.classList.add('sel');
		const reader = $('reader');
		reader.textContent = '';
		reader.append(
			el('h2', { text: n.enc ? '🔒 (verschlüsselt)' : (n.title || '(ohne Titel)') }),
			el('div', { cls: 'meta', text: n.updated ? 'Geändert ' + date(n.updated) : '' }),
			// No allow-scripts: nothing in the note can run. allow-same-origin only so that the note's images load
			// with the login (the document's own CSP forbids scripts as well).
			el('iframe', { title: 'Notiz', referrerpolicy: 'no-referrer', sandbox: 'allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation', src: base + 'note/' + n.id }),
		);
		if (location.hash !== '#note=' + n.id) history.replaceState(null, '', '#note=' + n.id);
	}

	function fromHash() {
		const m = /^#note=([0-9a-f]{32})$/.exec(location.hash);
		if (m && m[1] !== selected) open({ id: m[1], title: '', updated: 0 });
	}

	let timer = null;
	$('q').addEventListener('input', e => {
		clearTimeout(timer);
		const q = e.target.value.trim();
		timer = setTimeout(() => { select(null); q ? list({ q }, null) : loadTree(); }, 250);
	});
	window.addEventListener('hashchange', fromHash);
	loadTree().then(fromHash).catch(e => { $('tree').textContent = 'Fehler: ' + e.message; });
})();
