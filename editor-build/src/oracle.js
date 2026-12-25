// The meaning check of the safe mode: markdown-it configured like Joplin's renderer (line breaks, HTML, linkify,
// Joplin's plugins ==mark==, ~sub~, ^sup^, ++ins++, footnotes, definition lists, abbreviations, front matter; math
// kept as its source). Two Markdown texts mean the same if they render to the same HTML here. Used only to compare,
// never to show anything (the preview of protected blocks has its own allowlist, preview.js).
import MarkdownIt from 'markdown-it';
import footnote from 'markdown-it-footnote';
import mark from 'markdown-it-mark';
import sub from 'markdown-it-sub';
import sup from 'markdown-it-sup';
import ins from 'markdown-it-ins';
import deflist from 'markdown-it-deflist';
import abbr from 'markdown-it-abbr';
import frontMatter from 'markdown-it-front-matter';

/** Joplin's KaTeX syntax: $inline$ and $$block$$, kept as source (the oracle only compares). */
export const MATH_INLINE = /^\$([^$\n]*?[^\s\\$])\$(?!\d)/;
function math(md) {
	md.inline.ruler.before('escape', 'math_inline', (st, silent) => {
		const s = st.src, p = st.pos;
		if (s[p] !== '$' || s[p + 1] === '$' || /\s/.test(s[p + 1] || ' ')) return false;
		const m = MATH_INLINE.exec(s.slice(p));
		if (!m) return false;
		if (!silent) { const t = st.push('math_inline', 'math', 0); t.content = m[1]; }
		st.pos += m[0].length;
		return true;
	});
	md.block.ruler.before('fence', 'math_block', (st, start, end, silent) => {
		const l = st.src.slice(st.bMarks[start] + st.tShift[start], st.eMarks[start]);
		if (!l.startsWith('$$')) return false;
		let n = start, body = l.slice(2);
		if (body.trim().endsWith('$$') && body.trim().length >= 2) body = body.trim().slice(0, -2);
		else {
			for (n = start + 1; n < end; n++) {
				const x = st.src.slice(st.bMarks[n] + st.tShift[n], st.eMarks[n]);
				if (x.trim().endsWith('$$')) break;
				body += '\n' + x;
			}
			if (n >= end) return false;
		}
		if (silent) return true;
		const t = st.push('math_block', 'math', 0);
		t.content = body.trim(); t.map = [start, n + 1]; st.line = n + 1;
		return true;
	});
	md.renderer.rules.math_inline = (t, i) => '<m>' + md.utils.escapeHtml(t[i].content) + '</m>';
	md.renderer.rules.math_block = (t, i) => '<M>' + md.utils.escapeHtml(t[i].content) + '</M>';
}

export function joplinMarkdownIt() {
	const md = new MarkdownIt({ html: true, linkify: true, breaks: true })
		.use(math).use(footnote).use(mark).use(sub).use(sup).use(ins).use(deflist).use(abbr).use(frontMatter, () => {});
	md.renderer.rules.front_matter = (t, i) => '<FM>' + md.utils.escapeHtml(t[i].meta) + '</FM>';
	return md;
}
const md = joplinMarkdownIt();
/** Normalised HTML of a Markdown text (whitespace between tags and the case of task markers do not count). */
export const render = s => md.render(s).replace(/>\s+</g, '><').replace(/\s+$/, '').replace(/\[X\]/g, '[x]');
