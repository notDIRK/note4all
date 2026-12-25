// Preview of a protected block (shown instead of its source, "Quelle bearbeiten" opens the source): the block is
// rendered with markdown-it like Joplin, parsed into an inert document (DOMParser: no script runs, nothing loads)
// and copied element by element into the page through an allowlist (as the server's Sanitizer does): only the tags
// and attributes below, no style, no event handlers, no classes from the note; links become plain text with the
// address as tooltip (nothing in the editor navigates); images only from the note's own attachments (:/id);
// math and Mermaid stay their source (nothing is executed or drawn).
import { joplinMarkdownIt } from './oracle.js';

const md = joplinMarkdownIt();
md.renderer.rules.math_inline = (t, i) => '<code data-k="math">' + md.utils.escapeHtml(t[i].content) + '</code>';
md.renderer.rules.math_block = (t, i) => '<pre data-k="math">' + md.utils.escapeHtml(t[i].content) + '</pre>';
md.renderer.rules.front_matter = (t, i) => '<pre data-k="fm">' + md.utils.escapeHtml(t[i].meta) + '</pre>';
const fence = md.renderer.rules.fence;
md.renderer.rules.fence = (t, i, o, e, s) => (/^mermaid\b/.test(t[i].info.trim())
	? '<pre data-k="mermaid">' + md.utils.escapeHtml(t[i].content) + '</pre>' : fence(t, i, o, e, s));

const BLOCK = 'p h1 h2 h3 h4 h5 h6 ul ol li blockquote pre hr table thead tbody tfoot tr th td dl dt dd div details summary section';
const INLINE = 'strong b em i s del strike ins u mark sub sup code kbd span br abbr small';
const TAGS = new Set((BLOCK + ' ' + INLINE).split(' '));
const DROP = new Set(['script', 'style', 'template', 'iframe', 'object', 'embed', 'svg', 'math', 'noscript', 'textarea', 'select', 'button', 'form', 'video', 'audio', 'canvas', 'head', 'title', 'link', 'meta']);
export const RES = /^:\/([0-9a-f]{32})(?:[?#].*)?$/;
const KIND = new Set(['math', 'mermaid', 'fm']);

/**
 * src: Markdown of the block. o: {resUrl(id) -> URL, L: texts}. Returns a DocumentFragment built only from
 * document.createElement/createTextNode.
 */
export function preview(src, o) {
	const inert = new DOMParser().parseFromString('<!DOCTYPE html><body>' + defuse(md.render(src)), 'text/html');
	const out = document.createDocumentFragment();
	copy(inert.body, out, o, 0);
	return out;
}
/** The parser of the inert document reports style attributes and style elements to the page's policy (nothing
 * applies, but the reports are noise): renamed inside tags before parsing. The allowlist drops them anyway. */
const defuse = html => html.replace(/<\/?style\b/gi, m => m.replace(/style/i, 'n4a-style'))
	.replace(/<[a-z][^>]*>/gi, t => t.replace(/(\s)style(\s*=)/gi, '$1data-n4a-style$2'));
function copy(from, to, o, depth) {
	if (depth > 40) return;
	for (const n of from.childNodes) {
		if (n.nodeType === 3) { to.append(document.createTextNode(n.data)); continue; }
		if (n.nodeType !== 1) continue;
		const tag = n.localName;
		if (DROP.has(tag)) continue;
		if (tag === 'img') { to.append(image(n, o)); continue; }
		if (tag === 'a') {
			const a = document.createElement('span');
			a.className = 'n4a-a';
			const href = n.getAttribute('href') || '';
			if (href) a.title = href.length > 300 ? href.slice(0, 300) + '…' : href;
			copy(n, a, o, depth + 1);
			to.append(a);
			continue;
		}
		if (tag === 'input') {
			if ((n.getAttribute('type') || '').toLowerCase() === 'checkbox') {
				const c = document.createElement('input');
				c.type = 'checkbox'; c.disabled = true; c.checked = n.hasAttribute('checked'); c.tabIndex = -1;
				to.append(c);
			}
			continue;
		}
		if (!TAGS.has(tag)) { copy(n, to, o, depth + 1); continue; } // unknown tag: its text only
		const e = document.createElement(tag);
		const k = n.getAttribute('data-k');
		if (KIND.has(k)) { e.className = 'n4a-src n4a-' + k; e.dataset.label = o.L?.[k] || k; }
		if (tag === 'ol' && /^\d{1,9}$/.test(n.getAttribute('start') || '')) e.setAttribute('start', n.getAttribute('start'));
		if ((tag === 'td' || tag === 'th') && /^\d{1,3}$/.test(n.getAttribute('colspan') || '')) e.setAttribute('colspan', n.getAttribute('colspan'));
		if ((tag === 'td' || tag === 'th') && /^\d{1,3}$/.test(n.getAttribute('rowspan') || '')) e.setAttribute('rowspan', n.getAttribute('rowspan'));
		if (tag === 'abbr' && n.getAttribute('title')) e.title = n.getAttribute('title').slice(0, 300);
		if (tag === 'details' && n.hasAttribute('open')) e.open = true;
		copy(n, e, o, depth + 1);
		to.append(e);
	}
}
function image(n, o) {
	const src = n.getAttribute('src') || '', alt = n.getAttribute('alt') || '';
	const m = RES.exec(src);
	if (!m) { const s = document.createElement('span'); s.className = 'n4a-noimg'; s.textContent = '[' + (alt || o.L?.image || 'image') + ']'; return s; }
	const i = document.createElement('img');
	i.src = o.resUrl(m[1]); i.alt = alt; i.draggable = false;
	for (const a of ['width', 'height']) { const v = n.getAttribute(a) || ''; if (/^\d{1,5}%?$/.test(v)) i.setAttribute(a, v); }
	return i;
}
