// Joplin's Markdown in the editor: ==mark==, ++ins++, ~sub~, ^sup^ as marks; $math$ kept as its source (an atom:
// nothing is rendered or executed); Joplin's resized images <img src=":/id" width="N"/> as an image node that keeps
// its HTML byte for byte until it is resized; protected blocks (n4a_raw) that are saved verbatim. Parsing is a
// remark transform after remark's own parse; writing uses remark-stringify handlers. The safe mode (safe.js) checks
// every block of a note with the oracle before it is editable, so a case these rules get wrong ends up protected.
import { $mark, $node, $remark } from '@milkdown/kit/utils';

// One inline construct per match, leftmost first (same order as markdown-it's inline rules for Joplin's plugins).
const INLINE = /\$(?=[^\s$])([^$\n]*?[^\s\\$])\$(?!\d)|==(?=[^\s=])([^=\n]*?[^\s=])==|\+\+(?=[^\s+])([^+\n]*?[^\s+])\+\+|\^([^\s^]+)\^|~([^\s~]+)~/;
const KINDS = [null, 'n4aMath', 'n4aMark', 'n4aIns', 'n4aSup', 'n4aSub'];
// Joplin's own resized image (Joplin desktop writes exactly this form) and simple variants of it.
export const IMG_HTML = /^<img\s+src=":\/([0-9a-f]{32})"(?:\s+alt="([^"<>]*)")?(?:\s+width="(\d{1,5})")?(?:\s+height="(\d{1,5})")?\s*\/?>$/;
const SKIP = new Set(['code', 'inlineCode', 'html', 'math', 'inlineMath', 'definition']);

function splitText(node) {
	const out = [];
	let s = node.value, m;
	while (s && (m = INLINE.exec(s))) {
		if (m.index > 0) out.push({ type: 'text', value: s.slice(0, m.index) });
		const k = m.slice(1).findIndex(x => x !== undefined) + 1;
		if (KINDS[k] === 'n4aMath') out.push({ type: 'n4aMath', value: m[1] });
		else out.push({ type: KINDS[k], children: [{ type: 'text', value: m[k] }] });
		s = s.slice(m.index + m[0].length);
	}
	if (!out.length) return null;
	if (s) out.push({ type: 'text', value: s });
	return out;
}
const imgNode = v => { const m = IMG_HTML.exec(v.trim()); return m && { type: 'n4aImg', raw: v, id: m[1], alt: m[2] ?? '', width: m[3] ?? '', height: m[4] ?? '' }; };
function transform(node, block) {
	if (!node.children) return;
	const kids = [];
	for (const c of node.children) {
		if (c.type === 'text' && !block) { const parts = splitText(c); if (parts) { kids.push(...parts); continue; } }
		if (c.type === 'html') {
			const img = imgNode(c.value);
			if (img) { kids.push(block ? { type: 'paragraph', children: [img], position: c.position } : img); continue; }
		}
		if (!SKIP.has(c.type)) transform(c, c.type === 'root' || c.type === 'blockquote' || c.type === 'listItem' || c.type === 'list');
		kids.push(c);
	}
	node.children = kids;
}
export const remarkJoplin = $remark('n4aJoplin', () => () => tree => { transform(tree, true); });

// remark-stringify handlers for the nodes above
const wrap = m => (node, _p, state, info) => {
	const exit = state.enter('n4aMark');
	const v = m + state.containerPhrasing(node, { ...info, before: m.slice(-1), after: m[0] }) + m;
	exit();
	return v;
};
export const HANDLERS = {
	n4aMark: wrap('=='), n4aIns: wrap('++'), n4aSup: wrap('^'), n4aSub: wrap('~'),
	n4aMath: node => '$' + node.value + '$',
	n4aImg: node => node.value,
};

function markOf(name, mdType, tag, more = []) {
	return $mark(name, () => ({
		parseDOM: [{ tag }, ...more.map(t => ({ tag: t }))],
		toDOM: () => [tag, 0],
		parseMarkdown: { match: n => n.type === mdType, runner: (st, n, t) => { st.openMark(t); st.next(n.children); st.closeMark(t); } },
		toMarkdown: { match: m => m.type.name === name, runner: (st, m) => { st.withMark(m, mdType); } },
	}));
}
export const markMark = markOf('n4a_mark', 'n4aMark', 'mark');
export const insMark = markOf('n4a_ins', 'n4aIns', 'ins', ['u']);
export const supMark = markOf('n4a_sup', 'n4aSup', 'sup');
export const subMark = markOf('n4a_sub', 'n4aSub', 'sub');

// $math$: an atom with its source, shown as source; Markdown out = the same source.
export const mathNode = $node('n4a_math', () => ({
	group: 'inline', inline: true, atom: true, selectable: true, marks: '',
	attrs: { src: { default: '' } },
	toDOM: n => ['span', { class: 'n4a-math', title: '$' + n.attrs.src + '$' }, n.attrs.src],
	parseDOM: [],
	parseMarkdown: { match: n => n.type === 'n4aMath', runner: (st, n, t) => { st.addNode(t, { src: n.value }); } },
	toMarkdown: { match: n => n.type.name === 'n4a_math', runner: (st, n) => { st.addNode('n4aMath', undefined, n.attrs.src); } },
}));

// <img src=":/id" …>: raw = the HTML as it was in the note (written back unchanged); a resize clears it.
export const imgHtmlNode = $node('n4a_img', () => ({
	group: 'inline', inline: true, atom: true, selectable: true, draggable: true, marks: '',
	attrs: { id: { default: '' }, alt: { default: '' }, width: { default: '' }, height: { default: '' }, raw: { default: '' } },
	toDOM: n => ['img', { 'data-id': n.attrs.id, alt: n.attrs.alt, width: n.attrs.width || null }],
	parseDOM: [],
	parseMarkdown: { match: n => n.type === 'n4aImg', runner: (st, n, t) => { st.addNode(t, { id: n.id, alt: n.alt, width: n.width, height: n.height, raw: n.raw }); } },
	toMarkdown: { match: n => n.type.name === 'n4a_img', runner: (st, n) => { st.addNode('n4aImg', undefined, imgHtml(n.attrs)); } },
}));
const attr = v => String(v).replace(/[&"<>]/g, c => ({ '&': '&amp;', '"': '&quot;', '<': '&lt;', '>': '&gt;' })[c]);
/** Joplin desktop's form: <img src=":/id" alt="…" width="N"/> (alt only if there is one). */
export function imgHtml(a) {
	if (a.raw) return a.raw;
	return '<img src=":/' + a.id + '"' + (a.alt ? ' alt="' + attr(a.alt) + '"' : '') + (a.width ? ' width="' + a.width + '"' : '')
		+ (a.height ? ' height="' + a.height + '"' : '') + '/>';
}

// A protected block: its source, saved verbatim; shown as a preview (nodeview in safe.js). Never parsed from
// pasted HTML (no parseDOM): a paste cannot smuggle raw Markdown or HTML into the note through it.
export const rawNode = $node('n4a_raw', () => ({
	group: 'block', atom: true, selectable: true, isolating: true,
	attrs: { src: { default: '' }, why: { default: '' } },
	toDOM: n => ['div', { class: 'n4a-prot' }, n.attrs.src],
	parseDOM: [],
	parseMarkdown: { match: () => false, runner: () => {} },
	toMarkdown: { match: n => n.type.name === 'n4a_raw', runner: (st, n) => { st.addNode('html', undefined, n.attrs.src); } },
}));
