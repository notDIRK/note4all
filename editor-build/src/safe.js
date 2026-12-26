// The editor core: Milkdown (ProseMirror + remark) with the safe mode (block-level source preservation).
// open(md): the note is split into its top-level blocks (remark positions). Each block is parsed alone; if its round
// trip through the editor does not mean the same (oracle.js, markdown-it like Joplin), or it depends on other blocks
// (reference links, footnotes), or it is something the editor must not touch (math, Mermaid, HTML), it becomes a
// protected block: shown as a preview, saved verbatim, its source editable on request. A last check opens and saves
// the note without any edit: the result must be the note byte for byte, else the note is for the Markdown mode only.
// save(): every top-level node the user did not touch is still the same object as after open (ProseMirror shares
// untouched nodes), so its ORIGINAL bytes are written; only changed or new blocks are serialized.
import { Editor, editorViewOptionsCtx, remarkStringifyOptionsCtx, rootCtx, editorViewCtx, parserCtx, serializerCtx, schemaCtx, remarkCtx } from '@milkdown/kit/core';
import { commonmark } from '@milkdown/kit/preset/commonmark';
import { gfm, remarkGFMPlugin, taskCheckboxPlugin } from '@milkdown/kit/preset/gfm';
import { history } from '@milkdown/kit/plugin/history';
import { $prose } from '@milkdown/kit/utils';
import { Plugin, EditorState, NodeSelection, TextSelection } from '@milkdown/kit/prose/state';
import { Decoration, DecorationSet } from '@milkdown/kit/prose/view';
import { Fragment, Slice } from '@milkdown/kit/prose/model';
import { inputRules, InputRule } from '@milkdown/kit/prose/inputrules';
import { findWrapping } from '@milkdown/kit/prose/transform';
import { render } from './oracle.js';
import { preview, RES } from './preview.js';
import { remarkJoplin, HANDLERS, markMark, insMark, supMark, subMark, mathNode, imgHtmlNode, rawNode, IMG_HTML } from './joplin.js';

/** Notes larger than this open in the Markdown mode (the block check would take too long in a phone browser). */
export const MAX_WYSIWYG = 400000;
const MAX_CONTEXT_PARTS = 300;
// markdown-it-front-matter: --- at the very start, closed by --- (or ...) on a line of its own
const FRONT_MATTER = /^---[ \t]*\r?\n[\s\S]*?\r?\n(?:---|\.\.\.)[ \t]*(?:\r?\n|$)/;
const LONG_URL = 50;

// a block is checked as it stands inside a note (not at its start, where `---` would open front matter)
const renderIn = s => render('\u2063\n\n' + s);
const CONTEXT = new Set(['definition', 'footnoteDefinition', 'linkReference', 'imageReference', 'footnoteReference']);
const hasContext = n => CONTEXT.has(n.type) || (n.children || []).some(hasContext);
/** Blocks the editor never edits as formatted text (their meaning depends on a renderer the editor has not). */
function protectedKind(k, src) {
	if (k.type === 'code' && /^mermaid\b/.test(k.lang || '')) return 'mermaid';
	if (/^\s*\$\$/.test(src)) return 'math';
	if (k.type === 'html' && !IMG_HTML.test(src.trim())) return 'html';
	return '';
}
const strip = j => {
	if (j.attrs && 'id' in j.attrs && j.type !== 'n4a_img') { j = { ...j, attrs: { ...j.attrs } }; delete j.attrs.id; }
	if (j.content) j = { ...j, content: j.content.map(strip) };
	return j;
};
const same = (a, b) => a === b || (a.type === b.type && JSON.stringify(strip(a.toJSON())) === JSON.stringify(strip(b.toJSON())));
const TASK = /^([ \t]*(?:>[ \t]*)*(?:[-*+]|\d{1,9}[.)])[ \t]+)\[([ xX])\](?=[ \t]+\S)/gm;
const tasks = n => { const out = []; n.descendants(c => { if (c.type.name === 'list_item' && c.attrs.checked != null) out.push(!!c.attrs.checked); }); return out; };
/** An empty line (Enter pressed): a paragraph with nothing but line breaks or spaces. Never saved (it would become `<br />`). */
const emptyLine = n => n.type.name === 'paragraph' && n.content.content.every(c => c.type.name === 'hardbreak' || (c.isText && !c.text.trim()));
const withoutChecks = j => { if (j.attrs && 'checked' in j.attrs) j = { ...j, attrs: { ...j.attrs, checked: j.attrs.checked == null ? null : false } }; if (j.content) j = { ...j, content: j.content.map(withoutChecks) }; return j; };

export async function createEditor(root, o) {
	const L = o.L || {};
	const plugins = [];
	// Notify on every change of the document (the saver decides when to write).
	plugins.push($prose(() => new Plugin({ view: () => ({ update: (v, prev) => { if (v.state.doc !== prev.doc) o.onChange?.(); o.onSelection?.(); } }) })));
	// Long addresses as link text: shortened on screen only (CSS), not while the cursor is in them; Markdown unchanged.
	plugins.push($prose(() => new Plugin({ props: { decorations(state) {
		const d = [], { from, to } = state.selection;
		state.doc.descendants((n, pos) => {
			if (!n.isText || n.text.length <= LONG_URL || !/^(https?:\/\/|www\.)\S+$/.test(n.text)) return;
			if (from <= pos + n.nodeSize && to >= pos) return;
			d.push(Decoration.inline(pos, pos + n.nodeSize, { class: 'n4a-longurl', title: n.text }));
		});
		return DecorationSet.create(state.doc, d);
	} } })));
	// Paste and drop: only what the note may hold. HTML snippets become text, links only http(s)/mailto/note links,
	// images only the note's own attachments (others become their description).
	const LINK_OK = /^(https?:\/\/[^\s]*$|mailto:[^\s]*$|:\/[0-9a-f]{32}(?:[?#][^\s]*)?$|#[^\s]*$)/i;
	const clean = (frag, schema) => {
		const out = [];
		frag.forEach(n => {
			if (n.type.name === 'html') { if (n.attrs.value) out.push(schema.text(n.attrs.value, n.marks)); return; }
			if (n.type.name === 'image' && !RES.test(n.attrs.src)) { if (n.attrs.alt) out.push(schema.text(n.attrs.alt, n.marks)); return; }
			const marks = n.marks.filter(m => m.type.name !== 'link' || LINK_OK.test(m.attrs.href || ''));
			if (n.isText) { out.push(n.mark(marks)); return; }
			out.push(n.copy(clean(n.content, schema)).mark(marks));
		});
		return Fragment.fromArray(out);
	};
	plugins.push($prose(() => new Plugin({ props: { transformPasted: (slice, view) => new Slice(clean(slice.content, view.state.schema), slice.openStart, slice.openEnd) } })));
	// Files pasted or dropped (a screenshot, a photo): the page uploads them as attachments and inserts the links at the
	// cursor (o.onFiles, stage C); the browser's own insertion (blob: or data: pictures) never happens. A drop puts the
	// cursor where the files were dropped first. Text, HTML and moving within the note stay ProseMirror's.
	o.onFiles && plugins.push($prose(() => new Plugin({ props: {
		handlePaste: (view, e) => {
			const fs = [...(e.clipboardData?.files || [])];
			if (!fs.length) return false;
			e.preventDefault(); o.onFiles(fs); return true;
		},
		handleDrop: (view, e, slice, moved) => {
			const fs = [...(e.dataTransfer?.files || [])];
			if (moved || !fs.length) return false;
			e.preventDefault();
			const at = view.posAtCoords({ left: e.clientX, top: e.clientY });
			if (at) view.dispatch(view.state.tr.setSelection(TextSelection.near(view.state.doc.resolve(at.pos))));
			o.onFiles(fs); return true;
		},
	} })));
	// AltGr (= Ctrl+Alt on Windows) types characters such as ² ³ { @ €: never a shortcut.
	plugins.push($prose(() => new Plugin({ props: { handleKeyDown(view, e) {
		// the physical keys Ctrl+Alt+1..3 (no AltGr key) stay the heading shortcuts, also where they give "²" or "³"
		const altGr = e.getModifierState ? e.getModifierState('AltGraph') : false;
		if (!altGr && /^Digit[1-3]$/.test(e.code)) return false;
		if (e.ctrlKey && e.altKey && !e.metaKey && e.key.length === 1 && !/^[a-z0-9]$/i.test(e.key)) {
			view.dispatch(view.state.tr.insertText(e.key).scrollIntoView()); return true;
		}
		return false;
	} } })));
	o.keymap && plugins.push($prose(() => new Plugin({ props: { handleKeyDown: (view, e) => o.keymap(e) } })));
	// Typed text and pasted text the page handles itself (ui.js: "[[" opens the note search, an address of the online
	// view becomes a note link); false = the editor's own handling.
	o.textInput && plugins.push($prose(() => new Plugin({ props: { handleTextInput: (view, from, to, text) => o.textInput(view, from, to, text) } })));
	o.pasteText && plugins.push($prose(() => new Plugin({ props: { handlePaste: (view, e) => {
		if (e.clipboardData?.files?.length) return false;
		const t = e.clipboardData?.getData('text/plain') || '';
		if (!t || !o.pasteText(view, t)) return false;
		e.preventDefault(); return true;
	} } })));
	// "[ ] " or "[x] " at the start of a line outside a list: a checklist item (as in Joplin's own editor); inside a
	// list item the preset's rule makes the item a task.
	plugins.push($prose(() => inputRules({ rules: [new InputRule(/^\[([ xX])\] $/, (state, m, start, end) => {
		const $s = state.doc.resolve(start), s = state.schema;
		if ($s.parent.type !== s.nodes.paragraph || $s.node(-1)?.type === s.nodes.list_item) return null;
		const tr = state.tr.delete(start, end);
		const range = tr.doc.resolve(start).blockRange();
		const wrap = range && findWrapping(range, s.nodes.bullet_list);
		if (!wrap) return null;
		const item = wrap.find(w => w.type === s.nodes.list_item);
		if (!item) return null;
		item.attrs = { ...(item.attrs || {}), checked: m[1] !== ' ' };
		return tr.wrap(range, wrap);
	})] })));
	// Node views: images (attachments via the app's URL, resize handle), protected blocks (preview + "Quelle bearbeiten").
	plugins.push($prose(() => new Plugin({ props: { nodeViews: {
		image: (n, v, g) => imageView(n, v, g, o),
		n4a_img: (n, v, g) => imageView(n, v, g, o),
		n4a_raw: (n, v, g) => rawView(n, v, g, o),
	} } })));

	const editor = await Editor.make().config(ctx => {
		ctx.set(rootCtx, root);
		ctx.update(remarkStringifyOptionsCtx, x => ({ ...x, bullet: '-', rule: '-', emphasis: '*', strong: '*', fence: '`', handlers: { ...(x.handlers || {}), ...HANDLERS } }));
		ctx.set(remarkGFMPlugin.options.key, { singleTilde: false }); // ~x~ is Joplin's subscript, ~~x~~ strikethrough
		ctx.update(editorViewOptionsCtx, p => ({ ...p, attributes: { role: 'textbox', 'aria-multiline': 'true', 'aria-label': L.body || 'Text', spellcheck: 'true', class: 'n4a-pm' } }));
	}).use(commonmark).use(gfm).use(taskCheckboxPlugin).use(history)
		.use([remarkJoplin, markMark, insMark, supMark, subMark, mathNode, imgHtmlNode, rawNode].flat()).use(plugins).create();
	const E = { editor };
	editor.action(ctx => { E.parse = ctx.get(parserCtx); E.ser = ctx.get(serializerCtx); E.schema = ctx.get(schemaCtx); E.remark = ctx.get(remarkCtx); E.view = ctx.get(editorViewCtx); });
	const serBlock = nodes => E.ser(E.schema.topNodeType.create(null, nodes)).replace(/\n+$/, '');
	const raw = (src, why) => E.schema.nodes.n4a_raw.create({ src, why });

	/** Opens md. Returns {blocks, raw, markdownOnly, why}: why = 'toolarge' | 'check' (did not come back byte-identical). */
	E.open = md => {
		E.md = md;
		if (md.length > MAX_WYSIWYG) return { markdownOnly: true, why: 'toolarge', blocks: 0, raw: 0 };
		const tree = E.remark.parse(md);
		const kids = tree.children.filter(k => k.position);
		const parts = [];
		let nraw = 0;
		// Front matter (Joplin imports): remark reads it as a rule and a heading; it stays one protected block.
		const fm = FRONT_MATTER.exec(md);
		if (fm) {
			let end = fm[0].replace(/\r?\n$/, '').length;
			while (kids.length && kids[0].position.start.offset < fm[0].length) end = Math.max(end, kids.shift().position.end.offset);
			parts.push({ start: 0, end, node: raw(md.slice(0, end), 'fm') }); nraw++;
		}
		for (const k of kids) {
			const start = k.position.start.offset, end = k.position.end.offset, src = md.slice(start, end);
			let nodes = null, why = protectedKind(k, src);
			if (!why && hasContext(k)) why = 'context';
			if (!why) {
				try {
					const d = E.parse(src); nodes = []; d.forEach(n => nodes.push(n));
					if (nodes.length !== 1) why = 'split';
					else if (renderIn(serBlock(nodes)) !== renderIn(src)) why = 'lossy';
				} catch { why = 'error'; }
			}
			if (why) { nraw++; nodes = [raw(src, why)]; }
			parts.push({ start, end, node: nodes[0] });
		}
		// The whole note: all editable blocks rewritten at once must render like the original (remark and markdown-it
		// split some texts differently, e.g. front matter); if not, the culprits are found block by block.
		const whole = only => {
			let s = '', at = 0;
			parts.forEach((p, i) => { s += md.slice(at, p.start); s += (p.node.type.name !== 'n4a_raw' && (only === undefined || only === i)) ? serBlock([p.node]) : md.slice(p.start, p.end); at = p.end; });
			return s + md.slice(at);
		};
		const R0 = render(md);
		if (render(whole()) !== R0) {
			if (parts.length > MAX_CONTEXT_PARTS) return { markdownOnly: true, why: 'check', raw: nraw, blocks: parts.length };
			parts.forEach((p, i) => { if (p.node.type.name !== 'n4a_raw' && render(whole(i)) !== R0) { p.node = raw(md.slice(p.start, p.end), 'note-context'); nraw++; } });
			if (render(whole()) !== R0) return { markdownOnly: true, why: 'check', raw: nraw, blocks: parts.length };
		}
		E.parts = parts;
		E.orig = new Map(parts.map((p, i) => [p.node, i]));
		const doc = E.schema.topNodeType.create(null, parts.length ? parts.map(p => p.node) : [E.schema.nodes.paragraph.create()]);
		E.view.updateState(EditorState.create({ doc, plugins: E.view.state.plugins }));
		// Last check: unedited, the note comes back byte for byte.
		if (E.save() !== md) return { markdownOnly: true, why: 'check', raw: nraw, blocks: parts.length };
		return { raw: nraw, blocks: parts.length, markdownOnly: false };
	};
	/** A changed block whose only change is checked/unchecked tasks: its source with just those markers changed. */
	const patchTasks = (n, i) => {
		const p = E.parts[i];
		if (JSON.stringify(strip(withoutChecks(n.toJSON()))) !== JSON.stringify(strip(withoutChecks(p.node.toJSON())))) return null;
		const src = E.md.slice(p.start, p.end), now = tasks(n);
		const marks = [...src.matchAll(TASK)];
		if (marks.length !== now.length) return null;
		let s = '', at = 0;
		marks.forEach((m, k) => {
			const was = m[2] !== ' ';
			const pos = m.index + m[1].length + 1;
			s += src.slice(at, pos) + (was === now[k] ? m[2] : now[k] ? 'x' : ' ');
			at = pos + 1;
		});
		s += src.slice(at);
		return renderIn(s) === renderIn(serBlock([n])) ? s : null;
	};
	E.save = () => {
		const md = E.md, P = E.parts, nodes = [];
		// empty lines the user added (Enter at the end, between blocks) are not written: Markdown has no empty
		// paragraph, the serializer would write `<br />` (a protected HTML block when the note is opened again)
		E.view.state.doc.forEach(n => { if (!emptyLine(n) || E.orig?.has(n)) nodes.push(n); });
		if (!P) return md;
		if (!P.length) { const t = serBlock(nodes); return t === '' ? md : t + (md.endsWith('\n') ? '\n' : ''); }
		// 1. untouched nodes -> their original block
		const idx = []; let prev = -1;
		nodes.forEach((n, k) => {
			let i = E.orig.has(n) ? E.orig.get(n) : -1;
			for (let j = prev + 1; i < 0 && j < Math.min(P.length, prev + 4); j++) if (same(n, P[j].node)) i = j;
			idx[k] = i; if (i >= 0) prev = i;
		});
		// 2. edited nodes between two untouched ones (or the note's start/end) that are as many as the original blocks
		// there take those blocks' places one to one (keep their separators; a changed task list can be patched)
		const slot = idx.slice();
		for (let k = 0; k < nodes.length;) {
			if (idx[k] >= 0) { k++; continue; }
			let e = k; while (e < nodes.length && idx[e] < 0) e++;
			const p = k > 0 ? idx[k - 1] : -1, q = e < nodes.length ? idx[e] : P.length;
			if (q - p - 1 === e - k) for (let j = k; j < e; j++) slot[j] = p + 1 + (j - k);
			k = e;
		}
		const out = []; let last = -1, top = -1, lastChanged = false, lastText = '';
		nodes.forEach((n, k) => {
			const i = slot[k];
			if (i > top) top = i;
			let text;
			if (idx[k] >= 0) text = md.slice(P[idx[k]].start, P[idx[k]].end);
			else if (n.type.name === 'n4a_raw') text = n.attrs.src;
			else text = (i >= 0 ? patchTasks(n, i) : null) ?? serBlock([n]);
			const changed = !(i >= 0 && text === md.slice(P[i].start, P[i].end));
			if (k === 0) out.push(idx[0] === 0 || (i === 0 && P.length) ? md.slice(0, P[0].start) : '');
			else {
				const sep = i >= 0 && last >= 0 && i === last + 1 ? md.slice(P[last].end, P[i].start) : '\n\n';
				// next to a changed block a single line break could join the two ("Title" + "---" = a heading): blank line,
				// unless the two read the same either way (lists of another marker or after a line of text: a picture added
				// to a tight checklist must not put blank lines between its items)
				const join = (changed || lastChanged) && !/\n[ \t]*\n/.test(sep) && render(lastText + sep + text) !== render(lastText + '\n\n' + text);
				out.push(join ? '\n\n' : sep);
			}
			out.push(text);
			last = i; lastChanged = changed; lastText = text;
		});
		// the note's end as it was (blank lines, final newline) if its last block is still there, else one newline as before
		if (P.length && top === P.length - 1) out.push(md.slice(P[top].end)); else if (md.endsWith('\n')) out.push('\n');
		return out.join('');
	};
	E.focus = () => E.view.focus();
	E.destroy = () => editor.destroy();
	return E;
}

// ---- Node views ----
const ID_SRC = /^:\/([0-9a-f]{32})$/;
function imageView(node, view, getPos, o) {
	const L = o.L || {};
	const w = document.createElement('span');
	w.className = 'n4a-imgw';
	let img = null, cur = node;
	const draw = n => {
		w.textContent = '';
		const id = n.type.name === 'n4a_img' ? n.attrs.id : (ID_SRC.exec(n.attrs.src) || [])[1];
		if (!id) { // not an attachment of the note: not loaded (the page's policy allows only the app's own addresses)
			img = null;
			const s = document.createElement('span'); s.className = 'n4a-noimg'; s.textContent = '[' + (n.attrs.alt || L.image || 'image') + ']';
			s.title = n.attrs.src || ''; w.append(s); return;
		}
		img = document.createElement('img');
		img.src = o.resUrl(id); img.alt = n.attrs.alt || ''; img.draggable = false;
		if (n.attrs.width) img.setAttribute('width', n.attrs.width);
		if (n.attrs.height) img.setAttribute('height', n.attrs.height);
		const h = document.createElement('span');
		h.className = 'n4a-rh'; h.setAttribute('aria-hidden', 'true'); h.title = L.resize || '';
		h.addEventListener('pointerdown', e => startResize(e, h));
		w.append(img, h);
	};
	const startResize = (e, h) => {
		if (!img || !view.editable) return;
		e.preventDefault(); e.stopPropagation();
		h.setPointerCapture(e.pointerId);
		const x0 = e.clientX, w0 = img.getBoundingClientRect().width;
		const max = Math.max(40, view.dom.clientWidth - 8);
		let width = Math.round(w0);
		const move = ev => { width = Math.round(Math.max(24, Math.min(max, w0 + ev.clientX - x0))); img.style.width = width + 'px'; img.style.height = 'auto'; };
		const up = () => {
			h.removeEventListener('pointermove', move); h.removeEventListener('pointerup', up); h.removeEventListener('pointercancel', up);
			if (Math.abs(width - w0) >= 2) setImageWidth(view, getPos(), width);
		};
		h.addEventListener('pointermove', move); h.addEventListener('pointerup', up); h.addEventListener('pointercancel', up);
	};
	draw(node);
	return {
		dom: w,
		update: n => { if (n.type !== cur.type) return false; if (n.attrs !== cur.attrs) draw(n); cur = n; return true; },
		selectNode: () => w.classList.add('sel'), deselectNode: () => w.classList.remove('sel'),
		stopEvent: e => e.target instanceof Element && e.target.classList.contains('n4a-rh'),
		ignoreMutation: () => true,
	};
}
/** Image at pos gets width N (px): stored as Joplin's <img src=":/id" alt="…" width="N"/>; only attachments of the note. */
export function setImageWidth(view, pos, width) {
	const n = view.state.doc.nodeAt(pos);
	if (!n) return false;
	const id = n.type.name === 'n4a_img' ? n.attrs.id : (ID_SRC.exec(n.attrs.src || '') || [])[1];
	if (!id) return false;
	const t = view.state.schema.nodes.n4a_img.create({ id, alt: n.attrs.alt || '', width: width ? String(Math.round(width)) : '', height: '', raw: '' });
	const tr = view.state.tr.replaceWith(pos, pos + n.nodeSize, t);
	tr.setSelection(NodeSelection.create(tr.doc, pos));
	view.dispatch(tr);
	return true;
}

function rawView(node, view, getPos, o) {
	const L = o.L || {};
	const box = document.createElement('div');
	box.className = 'n4a-prot';
	box.contentEditable = 'false';
	box.setAttribute('role', 'group');
	let cur = node, editing = false;
	const label = document.createElement('div');
	label.className = 'n4a-prot-h';
	const draw = () => {
		box.textContent = '';
		const why = cur.attrs.why;
		box.setAttribute('aria-label', L.protected || 'Protected');
		box.dataset.why = why;
		const t = document.createElement('span');
		t.className = 'n4a-prot-t';
		t.textContent = (L['why_' + why] || L.why_lossy || '');
		const b = document.createElement('button');
		b.type = 'button'; b.className = 'n4a-prot-b';
		label.textContent = '';
		if (!editing) {
			b.textContent = L.editSource || 'Edit source';
			b.addEventListener('click', () => { editing = true; draw(); box.querySelector('textarea')?.focus(); });
			label.append(t, b);
			const pv = document.createElement('div');
			pv.className = 'n4a-prot-p';
			try { pv.append(preview(cur.attrs.src, o)); } catch { pv.textContent = cur.attrs.src; }
			box.append(label, pv);
			return;
		}
		const ta = document.createElement('textarea');
		ta.className = 'n4a-prot-src'; ta.value = cur.attrs.src; ta.spellcheck = false;
		ta.setAttribute('aria-label', L.sourceOf || 'Markdown');
		ta.rows = Math.min(20, Math.max(3, cur.attrs.src.split('\n').length + 1));
		const done = document.createElement('button');
		done.type = 'button'; done.className = 'n4a-prot-b pri'; done.textContent = L.done || 'Done';
		const cancel = document.createElement('button');
		cancel.type = 'button'; cancel.className = 'n4a-prot-b'; cancel.textContent = L.cancel || 'Cancel';
		// Every keystroke goes into the note at once (autosave and Ctrl+S see it); "Abbrechen" puts the source back.
		const before = cur.attrs.src;
		const put = src => { const pos = getPos(); if (pos != null && src !== cur.attrs.src) view.dispatch(view.state.tr.setNodeMarkup(pos, null, { ...cur.attrs, src })); };
		ta.addEventListener('input', () => put(ta.value));
		const finish = keep => {
			editing = false;
			if (!keep) put(before);
			const pos = getPos();
			if (keep && cur.attrs.src.trim() === '' && pos != null) view.dispatch(view.state.tr.delete(pos, pos + cur.nodeSize));
			else draw();
			view.focus();
		};
		for (const x of [done, cancel]) x.addEventListener('mousedown', e => e.preventDefault());
		done.addEventListener('click', () => finish(true));
		cancel.addEventListener('click', () => finish(false));
		ta.addEventListener('keydown', e => {
			if (e.key === 'Escape') { e.preventDefault(); finish(true); } // leaves the field, keeps the text ("Abbrechen" undoes)
			else if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); finish(true); }
		});
		t.textContent = L.editingSource || '';
		label.append(t, cancel, done);
		box.append(label, ta);
	};
	draw();
	return {
		dom: box,
		update: n => { if (n.type !== cur.type) return false; const ch = n.attrs.src !== cur.attrs.src; cur = n; if (ch && !editing) draw(); return true; },
		stopEvent: e => e.target instanceof Element && !!e.target.closest('button,textarea'),
		ignoreMutation: () => true,
		selectNode: () => box.classList.add('sel'), deselectNode: () => box.classList.remove('sel'),
	};
}
