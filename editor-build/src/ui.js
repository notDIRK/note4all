// The formatted editor of the online view: toolbar (desktop and phone), OneNote-like shortcuts, link dialog, image
// size, and the safe-mode core (safe.js). Loaded by online.js only when a note is edited (script editor.js of the
// app, allowed by the page's policy). The page gives texts (L), the attachment URL and a change callback; it reads
// the note's Markdown with getBody(). Nothing here talks to the server.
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
 * onFiles?([File]) (files pasted or dropped into the text)}.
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

	// Link dialog (Ctrl+K): address; with an empty selection also the text. Empty address removes the link.
	let dlg = null;
	function linkDialog() {
		if (dlg) { dlg.querySelector('input')?.focus(); return; }
		const v = E.view, st = v.state, lt = st.schema.marks.link;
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
		dlg = h('div', { cls: 'n4a-dlg', role: 'dialog', 'aria-label': L.link, 'aria-modal': 'false' },
			h('label', { for: 'n4a-link-url', text: L.linkUrl }), url,
			needText ? h('label', { for: 'n4a-link-text', text: L.linkText }) : null, needText ? txt : null,
			h('div', { cls: 'n4a-dlg-f' }, rm, no, ok));
		const close = () => { dlg?.remove(); dlg = null; v.focus(); };
		const apply = () => {
			const href = url.value.trim();
			if (href && !/^(https?:\/\/\S*|mailto:\S*|:\/[0-9a-f]{32}(?:[?#]\S*)?|#\S*)$/i.test(href)) { url.setCustomValidity(L.linkBad || 'http(s)'); url.reportValidity(); return; }
			let tr = v.state.tr;
			if (!href) tr = tr.removeMark(from, to, lt);
			else if (from === to) { const t = txt.value || href; tr = tr.insert(from, st.schema.text(t, [lt.create({ href })])); }
			else tr = tr.removeMark(from, to, lt).addMark(from, to, lt.create({ href }));
			v.dispatch(tr); close();
		};
		url.addEventListener('input', () => url.setCustomValidity(''));
		ok.addEventListener('click', apply);
		no.addEventListener('click', close);
		rm?.addEventListener('click', () => { v.dispatch(v.state.tr.removeMark(from, to, lt)); close(); });
		dlg.addEventListener('keydown', e => {
			if (e.key === 'Tab') { // Tab stays inside the dialog
				const f = [...dlg.querySelectorAll('input,button')], i = f.indexOf(document.activeElement);
				e.preventDefault(); f[(i + (e.shiftKey ? -1 : 1) + f.length) % f.length].focus();
			}
			if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
			else if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); apply(); }
		});
		host.insertBefore(dlg, area);
		url.focus();
	}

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
		const altGr = e.getModifierState ? e.getModifierState('AltGraph') : false;
		const digit = /^Digit[1-3]$/.test(e.code) && !altGr && (/^[1-3]$/.test(e.key) || e.altKey);
		let f = null;
		if (e.altKey && digit) f = heading(Number(e.code.slice(5)));
		else if (e.altKey && k === 'h') f = mark('n4a_mark');
		else if (!e.altKey && e.code === 'Digit1' && e.key === '1') f = task(true);
		else if (!e.altKey && k === 'u') f = mark('n4a_ins');
		else if (!e.altKey && k === 'k') f = linkDialog;
		else if (!e.altKey && k === '.') f = () => run(toggleBulletListCommand);
		else if (!e.altKey && k === '/') f = () => run(toggleOrderedListCommand);
		if (!f) return false;
		e.preventDefault();
		f();
		return true;
	};

	E = await createEditor(area, { L, resUrl: o.resUrl, onChange: () => o.onChange?.(), onSelection: () => refresh(), keymap, onFiles: o.onFiles });
	E.view.dom.id = 'n4a-pm';
	const api = {
		el: E.view.dom, toolbar: bar, core: E,
		open: md => { const i = E.open(md); refresh(); return i; },
		getBody: () => E.save(),
		focus: () => E.view.focus(),
		destroy: () => { dlg?.remove(); E.destroy(); host.textContent = ''; },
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
