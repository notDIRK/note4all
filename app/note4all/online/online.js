// Note4ALL online view: tree, list and reader. Read only; keeps nothing in the browser (no storage, no cache: every
// request is fetched with cache 'no-store', the server answers no-store). All values from the server go into the
// page as text (textContent), never as HTML; the note itself is a separate, sandboxed document.
'use strict';
(() => {
	const root = document.getElementById('n4o');
	const base = root.dataset.base; // absolute URL of …/apps/note4all/online/
	const L = JSON.parse(root.dataset.l10n); // texts, translated by the server
	const fmt = (s, ...a) => s.replace(/%(?:(\d)\$)?s/g, (m, i) => String(a[i ? i - 1 : 0] ?? ''));
	const ID = /^[0-9a-f]{32}$/;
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
	const lang = document.documentElement.lang || undefined;
	const date = ms => ms ? new Date(ms).toLocaleString(lang, { dateStyle: 'medium', timeStyle: 'short' }) : '';
	// Link that opens a note in the installed Joplin app (Joplin's x-callback URL; the note must be synced there).
	const joplinUrl = id => ID.test(id) ? 'joplin://x-callback-url/openNote?id=' + id : null;
	let current = null; // {params, button}
	let selected = null;

	function select(btn) {
		document.querySelectorAll('nav button.sel').forEach(b => b.classList.remove('sel'));
		if (btn) btn.classList.add('sel');
	}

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
		nav.textContent = '';
		const ul = el('ul');
		const entry = (title, count, params, cls) => {
			const b = el('button', { type: 'button', on: () => { select(b); list(params, b); } }, el('span', { cls: 'cnt', text: String(count) }), title);
			if (cls) b.classList.add(cls);
			return el('li', {}, b);
		};
		ul.append(entry(L.all, t.all, { view: 'all' }));
		const kids = new Map();
		for (const f of t.folders) { if (!kids.has(f.parent)) kids.set(f.parent, []); kids.get(f.parent).push(f); }
		const branch = (pid, depth) => {
			const list = el('ul');
			for (const f of kids.get(pid) || []) {
				const li = entry(f.enc ? '🔒 ' + L.encrypted : f.title || L.untitled, f.count, { folder: f.id }, f.enc ? 'enc' : '');
				if (kids.has(f.id) && depth < 50) li.append(branch(f.id, depth + 1));
				list.append(li);
			}
			return list;
		};
		ul.append(el('li', {}, document.createTextNode(L.notebooks), branch('', 0)));
		if (t.orphans) ul.append(entry(L.orphans, t.orphans, { view: 'orphans' }));
		if (t.conflicts) ul.append(entry(L.conflicts, t.conflicts, { view: 'conflicts' }));
		nav.append(ul);
		if (t.updating) { // changes since the last visit are still being read
			nav.append(el('div', { cls: 'empty', role: 'status', text: fmt(L.updating, t.updating.done, t.updating.total) }));
			setTimeout(() => loadTree().catch(fail), 2000);
		}
		const first = ul.querySelector('button');
		if (first && !current) { select(first); list({ view: 'all' }, first); }
		fromHash();
	}

	async function list(params, btn, offset = 0) {
		current = { params, btn };
		const box = $('list');
		if (!offset) box.textContent = '';
		const r = await api('notes', { ...params, offset });
		if (current.params !== params) return; // a newer list was asked for
		box.querySelector('.more')?.remove();
		if (!r.total) box.append(el('div', { cls: 'empty', text: L.noNotes }));
		for (const n of r.notes) {
			const b = el('button', { type: 'button', 'data-id': n.id, on: () => open(n) },
				el('div', { cls: 't' + (n.enc ? ' enc' : ''), text: (n.todo ? (n.done ? '☑ ' : '☐ ') : '') + (n.enc ? '🔒 ' + L.encrypted : n.title || L.untitled) }),
				el('div', { cls: 'd', text: date(n.updated) }));
			box.append(b);
		}
		if (r.offset + r.notes.length < r.total) {
			const more = el('button', { type: 'button', cls: 'more', text: fmt(L.more, r.total - r.offset - r.notes.length), on: () => list(params, btn, r.offset + r.notes.length) });
			box.append(more);
		}
	}

	function open(n) {
		if (!ID.test(n.id)) return;
		selected = n.id;
		document.querySelectorAll('#list button.sel').forEach(b => b.classList.remove('sel'));
		document.querySelector(`#list button[data-id="${n.id}"]`)?.classList.add('sel');
		const reader = $('reader');
		reader.textContent = '';
		reader.append(
			el('div', { cls: 'head' },
				el('h2', { text: n.enc ? '🔒 ' + L.encrypted : (n.title || L.untitled) }),
				el('a', { cls: 'open', id: 'open-joplin', href: joplinUrl(n.id), title: L.openTitle, text: L.open })),
			el('div', { cls: 'meta', text: n.updated ? fmt(L.changed, date(n.updated)) : '' }),
			// No allow-scripts: nothing in the note can run. allow-same-origin only so that the note's images load
			// with the login (the document's own CSP forbids scripts as well).
			el('iframe', { title: L.note, referrerpolicy: 'no-referrer', sandbox: 'allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation', src: base + 'note/' + n.id }),
		);
		if (location.hash !== '#note=' + n.id) history.replaceState(null, '', '#note=' + n.id);
	}

	function fromHash() {
		const m = /^#note=([0-9a-f]{32})$/.exec(location.hash);
		if (m && m[1] !== selected) open({ id: m[1], title: '', updated: 0 });
	}

	function fail(e) { $('tree').textContent = fmt(L.error, e.message); }

	let timer = null;
	$('q').addEventListener('input', e => {
		clearTimeout(timer);
		const q = e.target.value.trim();
		timer = setTimeout(() => { select(null); q ? list({ q }, null) : loadTree(); }, 250);
	});
	window.addEventListener('hashchange', fromHash);
	loadTree().catch(fail);
})();
