// The formatted editor of the online view: toolbar (desktop and phone), OneNote-like shortcuts, link dialog, image
// size, and the safe-mode core (safe.js). Loaded by online.js only when a note is edited (script editor.js of the
// app, allowed by the page's policy). The page gives texts (L), the attachment URL and a change callback; it reads
// the note's Markdown with getBody(). Nothing here talks to the server (the note search of the link dialog asks the page).
import { isAltGr } from './altgr.js';
import { callCommand } from '@milkdown/kit/utils';
import { editorViewCtx } from '@milkdown/kit/core';
import {
	toggleStrongCommand, toggleEmphasisCommand, toggleInlineCodeCommand, wrapInHeadingCommand, turnIntoTextCommand,
	toggleBulletListCommand, toggleOrderedListCommand, toggleBlockquoteCommand, createCodeBlockCommand,
	sinkListItemCommand, liftListItemCommand,
} from '@milkdown/kit/preset/commonmark';
import { toggleStrikethroughCommand, toggleTaskListCommand, toggleTaskCheckedCommand, insertTableCommand, getGfmFormat } from '@milkdown/kit/preset/gfm';
import { undoCommand, redoCommand } from '@milkdown/kit/plugin/history';
import { toggleMark } from '@milkdown/kit/prose/commands';
import { NodeSelection, TextSelection } from '@milkdown/kit/prose/state';
import { addRowAfter, addColumnAfter, deleteRow, deleteColumn, deleteTable, isInTable, goToNextCell } from '@milkdown/kit/prose/tables';
import { createEditor, setImageWidth, MAX_WYSIWYG } from './safe.js';
import { render } from './oracle.js';

const h = (tag, props = {}, ...kids) => {
	const e = document.createElement(tag);
	for (const [k, v] of Object.entries(props)) {
		if (v === null || v === undefined || v === false) continue;
		if (k === 'text') e.textContent = v; else if (k === 'cls') e.className = v; else e.setAttribute(k, v);
	}
	for (const c of kids) if (c) e.append(c);
	return e;
};
const isMac = /Mac|iPhone|iPad/.test(navigator.platform || '');
const key = s => isMac ? s.replace(/Ctrl\+/g, '⌘').replace(/Alt\+/g, '⌥') : s;

/**
 * host: element to fill. o: {body, L, resUrl(id), onChange(), onAttach?() (toolbar button "Attach file"),
 * onFiles?([File]) (files pasted or dropped into the text), findNotes?(q) -> Promise<[{id, title, path}]> (the link
 * dialog's note search), noteTitle?(id) -> Promise<string|null> (a pasted note address gets the note's title)}.
 * Returns {info, getBody(), open(md) -> info, focus(), destroy(), el, toolbar}. info.markdownOnly: the note must
 * be edited in the Markdown mode (info.why: 'toolarge' | 'check').
 */
export async function mount(host, o) {
	const L = o.L || {};
	const bar = h('div', { cls: 'n4a-tb', role: 'toolbar', 'aria-label': L.toolbar || 'Format', 'aria-controls': 'n4a-pm' });
	const ctxbar = h('div', { cls: 'n4a-tb n4a-tb2', role: 'toolbar', 'aria-label': L.toolbarCtx || 'Table', hidden: 'hidden' });
	const area = h('div', { cls: 'n4a-ed' });
	host.textContent = '';
	host.append(bar, ctxbar, area);
	let E = null;
	const run = (cmd, payload) => { E.editor.action(callCommand(cmd.key, payload)); E.view.focus(); };
	const prose = fn => { const v = E.view; fn(v.state, v.dispatch, v); v.focus(); };
	const fmt = () => { try { return E.editor.action(ctx => getGfmFormat(ctx, ctx.get(editorViewCtx).state)); } catch { return {}; } };
	const markActive = name => { const s = E.view.state, t = s.schema.marks[name]; if (!t) return false;
		const { from, $from, to, empty } = s.selection; return empty ? !!t.isInSet(s.storedMarks || $from.marks()) : s.doc.rangeHasMark(from, to, t); };

	const heading = n => () => { if (fmt().headingLevel === n) run(turnIntoTextCommand); else run(wrapInHeadingCommand, n); };
	/** Ctrl+1 (OneNote): a line becomes a task; on a task: checked/unchecked. The button: task on/off. */
	const task = toggleCheck => () => {
		if (fmt().list === 'task' && toggleCheck) return run(toggleTaskCheckedCommand);
		run(toggleTaskListCommand);
	};
	/** Code: selected text = inline code (also off again right after it); else the line becomes a code block (or back). */
	const code = () => {
		if (fmt().block === 'code_block') return run(turnIntoTextCommand);
		if (!E.view.state.selection.empty || markActive('inlineCode')) return run(toggleInlineCodeCommand);
		run(createCodeBlockCommand);
	};
	const mark = name => () => prose(toggleMark(E.view.state.schema.marks[name]));
	/** Horizontal rule after the current block (an empty line becomes the rule); the cursor goes to the line below it. */
	const rule = () => prose((st, dispatch) => {
		const { $from } = st.selection, s = st.schema;
		if ($from.depth < 1) return;
		const empty = $from.parent.type.name === 'paragraph' && $from.parent.content.size === 0 && $from.depth === 1;
		const at = empty ? $from.before(1) : $from.after(1);
		let tr = empty ? st.tr.replaceWith(at, at + $from.parent.nodeSize, s.nodes.hr.create()) : st.tr.insert(at, s.nodes.hr.create());
		const after = at + 1;
		const next = tr.doc.nodeAt(after);
		if (!next || !next.isTextblock || next.content.size) tr = tr.insert(after, s.nodes.paragraph.create());
		tr.setSelection(TextSelection.create(tr.doc, after + 1));
		dispatch(tr.scrollIntoView());
	});
	const table = fn => () => prose(fn);

	// [id, label, title, action, active?] ; '|' = group separator
	const B = [
		['h1', 'H1', L.h1 + ' (' + key('Ctrl+Alt+1') + ')', heading(1), () => fmt().headingLevel === 1],
		['h2', 'H2', L.h2 + ' (' + key('Ctrl+Alt+2') + ')', heading(2), () => fmt().headingLevel === 2],
		['h3', 'H3', L.h3 + ' (' + key('Ctrl+Alt+3') + ')', heading(3), () => fmt().headingLevel === 3],
		'|',
		['bold', 'B', L.bold + ' (' + key('Ctrl+B') + ')', () => run(toggleStrongCommand), () => markActive('strong')],
		['italic', 'I', L.italic + ' (' + key('Ctrl+I') + ')', () => run(toggleEmphasisCommand), () => markActive('emphasis')],
		['ins', 'U', L.underline + ' (' + key('Ctrl+U') + ')', mark('n4a_ins'), () => markActive('n4a_ins')],
		['strike', 'S', L.strike + ' (' + key('Ctrl+Alt+X') + ')', () => run(toggleStrikethroughCommand), () => markActive('strike_through')],
		['mark', 'ab', L.mark + ' (' + key('Ctrl+Alt+H') + ')', mark('n4a_mark'), () => markActive('n4a_mark')],
		'|',
		['ul', '•', L.bullet + ' (' + key('Ctrl+.') + ')', () => run(toggleBulletListCommand), () => fmt().list === 'bullet'],
		['ol', '1.', L.numbered + ' (' + key('Ctrl+/') + ')', () => run(toggleOrderedListCommand), () => fmt().list === 'ordered'],
		['task', '☑', L.checklist + ' (' + key('Ctrl+1') + ')', task(false), () => fmt().list === 'task'],
		['outdent', '⇤', L.outdent + ' (Shift+Tab)', () => run(liftListItemCommand)],
		['indent', '⇥', L.indent + ' (Tab)', () => run(sinkListItemCommand)],
		'|',
		['quote', '❝', L.quote, () => run(toggleBlockquoteCommand), () => !!fmt().blockquote],
		['code', '</>', L.code + ' (' + key('Ctrl+E') + ')', code, () => markActive('inlineCode') || fmt().block === 'code_block'],
		['table', '⊞', L.table, () => run(insertTableCommand, { row: 3, col: 3 })],
		['link', '🔗︎', L.link + ' (' + key('Ctrl+K') + ')', () => linkDialog(), () => markActive('link')],
		['hr', '―', L.hr, rule],
		o.onAttach ? ['attach', '📎︎', L.attach, () => o.onAttach()] : null,
		'|',
		['undo', '↶', L.undo + ' (' + key('Ctrl+Z') + ')', () => run(undoCommand)],
		['redo', '↷', L.redo + ' (' + key(isMac ? 'Ctrl+Shift+Z' : 'Ctrl+Y') + ')', () => run(redoCommand)],
	].filter(Boolean);
	const T = [
		['row+', L.rowAdd, table(addRowAfter)], ['col+', L.colAdd, table(addColumnAfter)],
		['row-', L.rowDel, table(deleteRow)], ['col-', L.colDel, table(deleteColumn)], ['tbl-', L.tableDel, table(deleteTable)],
	];
	const buttons = [], states = [];
	const button = (id, label, title, act, cls) => {
		const b = h('button', { type: 'button', cls: 'n4a-b ' + (cls || ''), 'data-cmd': id, title, 'aria-label': title, tabindex: '-1', text: label });
		b.addEventListener('mousedown', e => e.preventDefault()); // keep the editor's selection
		b.addEventListener('click', () => { if (E) act(); });
		return b;
	};
	let group = h('span', { cls: 'n4a-g', role: 'group' });
	bar.append(group);
	for (const x of B) {
		if (x === '|') { group = h('span', { cls: 'n4a-g', role: 'group' }); bar.append(group); continue; }
		const b = button(x[0], x[1], x[2], x[3]);
		if (x[4]) { b.setAttribute('aria-pressed', 'false'); states.push([b, x[4]]); }
		group.append(b); buttons.push(b);
	}
	// image size: only while an image is selected
	const imgSel = h('select', { cls: 'n4a-sel', 'aria-label': L.imgSize, title: L.imgSize, tabindex: '-1' });
	for (const [v, t] of [['', L.imgSize], ['25', '25 %'], ['50', '50 %'], ['75', '75 %'], ['100', '100 %'], ['orig', L.imgOrig]]) imgSel.append(h('option', { value: v, text: t }));
	imgSel.addEventListener('change', () => {
		const s = E.view.state.selection, v = imgSel.value;
		imgSel.value = '';
		if (!(s instanceof NodeSelection) || !v) return;
		const full = E.view.dom.clientWidth - 24;
		setImageWidth(E.view, s.from, v === 'orig' ? 0 : Math.max(24, Math.round(full * Number(v) / 100)));
		E.view.focus();
	});
	const tb2 = [];
	for (const [id, t, act] of T) { const b = button(id, t, t, act, 'txt'); ctxbar.append(b); tb2.push(b); }
	const imgGroup = h('span', { cls: 'n4a-g', role: 'group', hidden: 'hidden' }, imgSel);
	ctxbar.append(imgGroup);

	// Toolbars: one tab stop each, arrow keys move inside (WAI-ARIA toolbar pattern); Escape goes back to the text.
	const roving = (tb, items) => {
		const list = () => items().filter(b => { const x = b.closest('[hidden]'); return (!x || !tb.contains(x)) && !b.disabled; });
		const focusAt = i => { const l = list(); if (!l.length) return; l.forEach(b => b.tabIndex = -1); const b = l[(i + l.length) % l.length]; b.tabIndex = 0; b.focus(); };
		tb.addEventListener('keydown', e => {
			const l = list(), i = l.indexOf(document.activeElement);
			if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { if (e.target.tagName === 'SELECT') return; e.preventDefault(); focusAt(i + (e.key === 'ArrowRight' ? 1 : -1)); }
			else if (e.key === 'Home') { e.preventDefault(); focusAt(0); }
			else if (e.key === 'End') { e.preventDefault(); focusAt(l.length - 1); }
			else if (e.key === 'Escape') { e.preventDefault(); E?.view.focus(); }
		});
		tb.addEventListener('focusin', e => { list().forEach(b => b.tabIndex = b === e.target ? 0 : -1); });
		const l = list(); if (l[0]) l[0].tabIndex = 0;
	};
	roving(bar, () => buttons);
	roving(ctxbar, () => [...tb2, imgSel]);

	let tiDoc = null, tiHas = false;
	const refresh = () => {
		if (!E) return;
		for (const [b, on] of states) { let v = false; try { v = !!on(); } catch {} if (b.getAttribute('aria-pressed') !== String(v)) b.setAttribute('aria-pressed', String(v)); }
		const st = E.view.state, inT = isInTable(st);
		const sel = st.selection instanceof NodeSelection && /^(image|n4a_img)$/.test(st.selection.node.type.name);
		tb2.forEach(b => { b.hidden = sel && !inT; }); // idle (neither): the table buttons hold the row's height, invisible
		imgGroup.hidden = !sel;
		// The row keeps its place while the note has a table or an image (the text does not jump when the cursor
		// enters or leaves one); without any it takes no room.
		if (st.doc !== tiDoc) { tiDoc = st.doc; tiHas = false; st.doc.descendants(n => { if (!tiHas && /^(table|image|n4a_img)$/.test(n.type.name)) tiHas = true; return !tiHas; }); }
		ctxbar.hidden = !tiHas && !inT && !sel;
		ctxbar.classList.toggle('idle', !inT && !sel);
		ctxbar.setAttribute('aria-hidden', String(!inT && !sel));
	};

	// Link dialog (Ctrl+K): address; with an empty selection also the text. Empty address removes the link. With
	// o.findNotes (the online view) also a note search: a chosen note is linked as Joplin does it, [title](:/id) (a
	// backlink for the online view, a working link in every Joplin app). "[[" opens it with the focus in the search
	// (mode.bracket: where the two brackets were; they come back if the dialog is closed without a choice).
	let dlg = null;
	function linkDialog(mode = {}) {
		if (dlg) { dlg.querySelector(mode.note ? '#n4a-link-q' : 'input')?.focus(); return; }
		const v = E.view, st = v.state, lt = st.schema.marks.link, doc0 = st.doc;
		let { from, to } = st.selection;
		const $f = st.doc.resolve(from);
		const cur = lt.isInSet($f.marks()) || (from < to ? null : null);
		if (cur && from === to) { // whole link around the cursor
			const p = $f.parent, off = $f.parentOffset; let s = 0, e = 0;
			p.forEach((n, pos) => { if (lt.isInSet(n.marks) === cur && pos <= off && pos + n.nodeSize >= off) { s = pos; e = pos + n.nodeSize; } });
			from = $f.start() + s; to = $f.start() + e;
		}
		const url = h('input', { type: 'url', cls: 'n4a-in', id: 'n4a-link-url', autocomplete: 'off', spellcheck: 'false', placeholder: 'https://' });
		url.value = cur?.attrs.href || '';
		const txt = h('input', { type: 'text', cls: 'n4a-in', id: 'n4a-link-text', autocomplete: 'off' });
		const needText = from === to;
		const ok = h('button', { type: 'button', cls: 'n4a-b txt pri', text: L.ok || 'OK' });
		const rm = cur ? h('button', { type: 'button', cls: 'n4a-b txt', text: L.linkRemove }) : null;
		const no = h('button', { type: 'button', cls: 'n4a-b txt', text: L.cancel });
		// the note search (combobox: arrow keys choose, Enter links, a click links)
		let q = null, res = null, hits = [], act = 0, seq = 0, timer = null;
		const find = !!o.findNotes;
		if (find) {
			q = h('input', { type: 'search', cls: 'n4a-in', id: 'n4a-link-q', autocomplete: 'off', spellcheck: 'false', role: 'combobox',
				'aria-expanded': 'false', 'aria-controls': 'n4a-link-res', 'aria-autocomplete': 'list', placeholder: L.noteSearchPh || '' });
			res = h('ul', { cls: 'n4a-res', id: 'n4a-link-res', role: 'listbox', 'aria-label': L.noteSearch || 'Notes' });
		}
		const draw = () => {
			res.textContent = '';
			hits.forEach((n, i) => {
				const li = h('li', { role: 'option', id: 'n4a-link-o' + i, cls: i === act ? 'hl' : null, 'aria-selected': String(i === act) },
					h('span', { cls: 'n4a-rt', text: n.title || L.untitled || '…' }), n.path ? h('span', { cls: 'n4a-rp', text: n.path }) : null);
				li.addEventListener('mousedown', e => e.preventDefault());
				li.addEventListener('click', () => pick(n));
				res.append(li);
			});
			if (!hits.length && q.value.trim()) res.append(h('li', { cls: 'n4a-none', text: L.noteNone || '–' }));
			q.setAttribute('aria-expanded', String(hits.length > 0));
			if (hits.length) q.setAttribute('aria-activedescendant', 'n4a-link-o' + act); else q.removeAttribute('aria-activedescendant');
		};
		const search = () => {
			const my = ++seq, s = q.value.trim();
			if (!s) { hits = []; draw(); return; }
			Promise.resolve(o.findNotes(s)).then(r => { if (my !== seq || !dlg) return; hits = (Array.isArray(r) ? r : []).filter(n => /^[0-9a-f]{32}$/.test(n?.id || '')).slice(0, 8); act = 0; draw(); }, () => {});
		};
		dlg = h('div', { cls: 'n4a-dlg', role: 'dialog', 'aria-label': L.link, 'aria-modal': 'false' },
			h('label', { for: 'n4a-link-url', text: L.linkUrl }), url,
			needText ? h('label', { for: 'n4a-link-text', text: L.linkText }) : null, needText ? txt : null,
			find ? h('label', { for: 'n4a-link-q', text: L.linkNote || 'Note' }) : null, q, res,
			h('div', { cls: 'n4a-dlg-f' }, rm, no, ok));
		let done = false;
		const close = () => {
			if (!dlg) return;
			dlg.remove(); dlg = null; clearTimeout(timer);
			if (!done && mode.bracket != null) { // "[[" without a choice: the brackets and what was typed in the search
				const at = v.state.doc === doc0 ? mode.bracket : v.state.selection.from;
				v.dispatch(v.state.tr.insertText('[[' + (q?.value || '').replace(/[\r\n]+/g, ' '), at));
			}
			v.focus();
		};
		/** Inserts or sets the link (href), with text t where nothing was selected. */
		const put = (href, t) => {
			let tr = v.state.tr;
			if (!href) tr = tr.removeMark(from, to, lt);
			else if (from === to) { tr = tr.insert(from, st.schema.text(t || href, [lt.create({ href })])); tr = tr.removeStoredMark(lt); }
			else tr = tr.removeMark(from, to, lt).addMark(from, to, lt.create({ href }));
			done = true;
			v.dispatch(tr); close();
		};
		const pick = n => put(':/' + n.id, txt.value || n.title || n.id);
		const apply = () => {
			let href = url.value.trim();
			const nid = noteIdOf(href); // the online view's address of a note: Joplin's own note link
			if (nid) href = ':/' + nid;
			if (href && !/^(https?:\/\/\S*|mailto:\S*|:\/[0-9a-f]{32}(?:[?#]\S*)?|#\S*)$/i.test(href)) { url.setCustomValidity(L.linkBad || 'http(s)'); url.reportValidity(); return; }
			if (!href && from === to) { close(); return; }
			put(href, txt.value);
		};
		url.addEventListener('input', () => url.setCustomValidity(''));
		ok.addEventListener('click', () => (q && document.activeElement === q && hits[act] && !url.value.trim() ? pick(hits[act]) : apply()));
		no.addEventListener('click', close);
		rm?.addEventListener('click', () => { done = true; v.dispatch(v.state.tr.removeMark(from, to, lt)); close(); });
		q?.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 150); });
		q?.addEventListener('keydown', e => {
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (hits.length) { act = (act + (e.key === 'ArrowDown' ? 1 : -1) + hits.length) % hits.length; draw(); } }
			else if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); if (hits[act]) pick(hits[act]); else if (url.value.trim()) apply(); }
		});
		dlg.addEventListener('keydown', e => {
			if (e.key === 'Tab') { // Tab stays inside the dialog
				const f = [...dlg.querySelectorAll('input,button')], i = f.indexOf(document.activeElement);
				e.preventDefault(); f[(i + (e.shiftKey ? -1 : 1) + f.length) % f.length].focus();
			}
			if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
			else if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target !== q) { e.preventDefault(); apply(); }
		});
		host.insertBefore(dlg, area);
		(mode.note && q ? q : url).focus();
	}
	/** A note link from an address of the online view (…/apps/note4all/online/#note=<id>, this server), else null. */
	function noteIdOf(s) {
		try {
			const u = new URL(String(s).trim()), m = /^#note=([0-9a-f]{32})$/.exec(u.hash);
			return m && u.origin === location.origin && /\/apps\/note4all\/online\/?$/.test(u.pathname) ? m[1] : null;
		} catch { return null; }
	}
	// "[[" (not in code): the note search; the second bracket is not typed, the first one taken out again
	const textInput = (view, from, to, text) => {
		if (text !== '[' || !o.findNotes || from !== to || dlg) return false;
		const $p = view.state.doc.resolve(from);
		if (!$p.parent.inlineContent || $p.parent.type.spec.code || $p.marks().some(m => m.type.name === 'inlineCode')) return false;
		if (from - $p.start() < 1 || view.state.doc.textBetween(from - 1, from) !== '[') return false;
		view.dispatch(view.state.tr.delete(from - 1, from));
		linkDialog({ note: true, bracket: from - 1 });
		return true;
	};
	// A pasted address of a note in the online view: the note's link with its title (selected words keep theirs)
	const pasteText = (view, t) => {
		const id = noteIdOf(t);
		if (!id) return false;
		const s = view.state, sel = s.selection, lt = s.schema.marks.link, doc0 = s.doc;
		const ins = title => {
			const v = E.view, same = v.state.doc === doc0, { from, to } = same ? sel : v.state.selection;
			const mark = lt.create({ href: ':/' + id });
			let tr = v.state.tr;
			if (from < to) tr = tr.addMark(from, to, mark);
			else tr = tr.insert(from, v.state.schema.text(title || id, [mark])).removeStoredMark(lt);
			v.dispatch(tr.scrollIntoView());
		};
		if (sel.from < sel.to || !o.noteTitle) ins('');
		else Promise.resolve(o.noteTitle(id)).then(t => ins(typeof t === 'string' ? t : ''), () => ins(''));
		return true;
	};

	// OneNote-like shortcuts where the browser leaves them free (Ctrl+B/I and Ctrl+Z/Y come with the editor).
	const keymap = e => {
		const mod = isMac ? e.metaKey : e.ctrlKey;
		// Tab in the last cell of a table: a new row (as in OneNote)
		if (e.key === 'Tab' && !e.shiftKey && !mod && !e.altKey && isInTable(E.view.state) && !goToNextCell(1)(E.view.state)) {
			e.preventDefault();
			prose(addRowAfter); prose(goToNextCell(1));
			return true;
		}
		if (!mod) return false;
		const k = e.key.toLowerCase();
		if (e.shiftKey) { // only Ctrl+/ (Shift+7 on German keyboards)
			if (k !== '/' || e.altKey) return false;
			e.preventDefault(); run(toggleOrderedListCommand); return true;
		}
		const altGr = isAltGr(e);
		const digit = /^Digit[1-3]$/.test(e.code) && !altGr && (/^[1-3]$/.test(e.key) || e.altKey);
		let f = null;
		if (e.altKey && digit) f = heading(Number(e.code.slice(5)));
		else if (e.altKey && k === 'h') f = mark('n4a_mark');
		else if (!e.altKey && e.code === 'Digit1' && e.key === '1') f = task(true);
		else if (!e.altKey && k === 'u') f = mark('n4a_ins');
		else if (!e.altKey && k === 'k') f = () => linkDialog();
		else if (!e.altKey && k === '.') f = () => run(toggleBulletListCommand);
		else if (!e.altKey && k === '/') f = () => run(toggleOrderedListCommand);
		if (!f) return false;
		e.preventDefault();
		f();
		return true;
	};

	E = await createEditor(area, { L, resUrl: o.resUrl, onChange: () => o.onChange?.(), onSelection: () => refresh(), keymap, onFiles: o.onFiles, textInput, pasteText });
	E.view.dom.id = 'n4a-pm';
	let dropMark = null; // B35: where a dragged note would be linked (the page has no drop cursor of its own)
	const api = {
		el: E.view.dom, toolbar: bar, core: E,
		open: md => { const i = E.open(md); refresh(); return i; },
		getBody: () => E.save(),
		focus: () => E.view.focus(),
		destroy: () => { dlg?.remove(); dropMark?.remove(); E.destroy(); host.textContent = ''; },
		/** B35: the mark at the window point (x, y) while a note is dragged over the text; mark(null) removes it. */
		mark: (x, y) => {
			const v = E.view, at = x == null ? null : v.posAtCoords({ left: x, top: y });
			if (!at) { dropMark?.remove(); dropMark = null; return; }
			const c = v.coordsAtPos(at.pos);
			if (!dropMark) { dropMark = h('div', { cls: 'n4a-dropmark', 'aria-hidden': 'true' }); document.body.append(dropMark); }
			Object.assign(dropMark.style, { left: Math.round(c.left) + 'px', top: Math.round(c.top) + 'px', height: Math.max(12, Math.round(c.bottom - c.top)) + 'px' });
		},
		/**
		 * B35: a note dropped at the window point (x, y): its link as Joplin writes it, [title](:/id), at that place
		 * (in code as the Markdown text). The cursor ends after it; typing on is not part of the link. false: not in the text.
		 */
		linkAt: (x, y, id, title) => {
			api.mark(null);
			if (!/^[0-9a-f]{32}$/.test(id || '')) return false;
			const v = E.view, at = v.posAtCoords({ left: x, top: y });
			if (!at) return false;
			const st = v.state, s = st.schema, $p = st.doc.resolve(at.pos);
			if (!$p.parent.inlineContent) return false;
			const text = String(title || id).replace(/[\r\n]+/g, ' ');
			const code = $p.parent.type.spec.code || $p.marks().some(m => m.type.spec.code);
			let tr = code ? st.tr.insertText('[' + text.replace(/([\[\]\\])/g, '\\$1') + '](:/' + id + ')', at.pos)
				: st.tr.insert(at.pos, s.text(text, [s.marks.link.create({ href: ':/' + id })]));
			const end = at.pos + tr.doc.content.size - st.doc.content.size;
			tr = tr.setSelection(TextSelection.create(tr.doc, end)).setStoredMarks([]);
			v.dispatch(tr.scrollIntoView());
			v.focus();
			return true;
		},
		/**
		 * Stage C: attachments at the cursor, [{id, name, image}]: pictures as images, other files as links. In a
		 * paragraph of its own level (not in a list, quote or table) each goes into a paragraph of its own (as the
		 * Markdown field puts them on lines of their own): before, after or into the cursor's paragraph, which is split
		 * when the cursor is inside it; elsewhere inline, separated by a space. The cursor ends after the last one.
		 */
		insertResources: items => {
			const v = E.view, s = v.state.schema;
			const nodes = (items || []).filter(x => x && /^[0-9a-f]{32}$/.test(x.id)).map(x => (x.image
				? s.nodes.image.create({ src: ':/' + x.id, alt: x.name || '' }) : s.text(x.name || x.id, [s.marks.link.create({ href: ':/' + x.id })])));
			if (!nodes.length) return false;
			const paras = () => nodes.map(n => s.nodes.paragraph.create(null, n));
			const after = (tr, at, ps) => { tr = tr.insert(at, ps); return tr.setSelection(TextSelection.near(tr.doc.resolve(at + ps.reduce((a, p) => a + p.nodeSize, 0) - 1), -1)); };
			let tr = v.state.tr.deleteSelection();
			const $p = tr.selection.$from, par = $p.parent;
			if ($p.depth === 1 && par.type === s.nodes.paragraph) {
				if (par.content.size === 0) { const at = $p.before(), ps = paras(); tr = after(tr.delete(at, $p.after()), at, ps); }
				else if ($p.parentOffset === par.content.size) tr = after(tr, $p.after(), paras());
				else if ($p.parentOffset === 0) tr = after(tr, $p.before(), paras());
				else { const pos = $p.pos; tr = after(tr.split(pos), pos + 1, paras()); }
			} else if ($p.parent.inlineContent && $p.parent.type.spec.code !== true && $p.parent.type !== s.nodes.code_block) {
				let pos = $p.pos;
				nodes.forEach((n, i) => { if (i) { tr = tr.insert(pos, s.text(' ')); pos += 1; } tr = tr.insert(pos, n); pos += n.nodeSize; });
				tr = tr.setSelection(TextSelection.near(tr.doc.resolve(pos)));
			} else {
				tr = after(tr, $p.depth ? $p.after(1) : tr.doc.content.size, paras()); // e.g. in a code block: below it
			}
			v.dispatch(tr.scrollIntoView()); v.focus(); return true;
		},
		insertResource: (id, name, image) => api.insertResources([{ id, name, image }]),
	};
	api.info = api.open(o.body);
	// a click below the last line puts the cursor at the end (as in a word processor)
	area.addEventListener('mousedown', e => {
		if (e.target !== area) return;
		e.preventDefault();
		const v = E.view; v.dispatch(v.state.tr.setSelection(TextSelection.atEnd(v.state.doc))); v.focus();
	});
	return api;
}
export { MAX_WYSIWYG };
// check.render: the oracle, for the corpus check (tests/online/check-editor-corpus.js)
window.Note4ALLEditor = { mount, version: 1, check: { render } };
