// B28 (0.6): one icon set for the editor's ribbon. 24 px grid, 2 px stroke in currentColor (light and dark follow the
// text colour), shown at 24 px (1:1, so the lines stay sharp). Own drawings in the notDIRK style, no third-party icons.
// Lines run on whole pixels: a 2 px stroke centred on an integer coordinate covers two whole pixels.
// A string is one path; 'c x y r' a filled dot (list bullets).
const P = {
	bold: 'M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z',
	italic: 'M19 4h-9M14 20H5M15 4 9 20',
	ins: 'M6 4v6a6 6 0 0 0 12 0V4M4 20h16',
	strike: 'M16 7c-.5-2-2-3-4-3-3 0-4 2-4 3.5 0 1 .5 2 1.5 2.5M4 12h16M8 17c.5 2 2 3 4 3 3 0 4-2 4-3.5',
	mark: 'M15 5l4 4-8 8H7v-4zM13 7l4 4M4 21h16',
	code: 'M8 7l-5 5 5 5M16 7l5 5-5 5',
	clear: 'M4 7V5h12v2M10 5 7 19M5 19h4M15 14l6 6M21 14l-6 6',
	h1: 'M3 6v12M11 6v12M3 12h8M16 10l3-2v10M16 18h6',
	h2: 'M3 6v12M11 6v12M3 12h8M15 10a3 3 0 0 1 6 0c0 2-6 4-6 8h6',
	h3: 'M3 6v12M11 6v12M3 12h8M15 8h6l-3 4a3 3 0 1 1-3 4',
	ul: ['M9 6h12M9 12h12M9 18h12', 'c 4 6 1.5', 'c 4 12 1.5', 'c 4 18 1.5'],
	ol: 'M10 6h11M10 12h11M10 18h11M4 4l2-1v6M4 9h4M4 15a2 2 0 0 1 4 0c0 1-4 3-4 5h4',
	task: 'M3 4h7v7H3zM4 17l2 2 4-4M14 7h7M14 17h7',
	outdent: 'M3 4h18M11 9h10M11 15h10M3 20h18M8 9l-4 3 4 3',
	indent: 'M3 4h18M11 9h10M11 15h10M3 20h18M4 9l4 3-4 3',
	quote: 'M4 11h5v6H4zM4 11c0-3 1-5 5-6M14 11h5v6h-5zM14 11c0-3 1-5 5-6',
	link: 'M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1',
	notelink: 'M14 3H5v18h14V8zM14 3v5h5M8 13h8M8 17h5',
	attach: 'M20 11l-8 8a5 5 0 0 1-7-7l8-8a3 3 0 0 1 5 4l-8 8a1 1 0 0 1-2-2l7-7',
	table: 'M3 4h18v16H3zM3 10h18M3 15h18M10 10v10',
	hr: 'M3 12h18M7 6h10M7 18h10',
	codeblock: 'M3 4h18v16H3zM9 9l-3 3 3 3M15 9l3 3-3 3',
	undo: 'M9 14 4 9l5-5M4 9h11a5 5 0 0 1 0 10h-4',
	redo: 'M15 14l5-5-5-5M20 9H9a5 5 0 0 0 0 10h4',
	rowadd: 'M3 3h18v9H3zM12 15v6M9 18h6',
	coladd: 'M3 3h9v18H3zM18 9v6M15 12h6',
	rowdel: 'M3 3h18v9H3zM9 18h6',
	coldel: 'M3 3h9v18H3zM15 12h6',
	trash: 'M3 6h18M8 6V3h8v3M5 6l1 15h12l1-15M10 10v7M14 10v7',
	image: 'M3 4h18v16H3zM3 16l5-5 5 5M13 14l3-3 5 5M15 8h1',
	read: 'M2 5h7a3 3 0 0 1 3 3v12a2 2 0 0 0-2-2H2zM22 5h-7a3 3 0 0 0-3 3v12a2 2 0 0 1 2-2h8z',
	markdown: 'M2 6h20v12H2zM6 15V9l3 3 3-3v6M17 9v6M15 13l2 2 2-2',
	viewset: 'M3 18 7 6l4 12M5 13h4M17 12a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM20 12v6',
	history: 'M3 12a9 9 0 1 0 3-7L3 8M3 3v5h5M12 7v5l3 3',
	share: 'M18 2a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM6 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM18 16a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM9 13l6 4M15 7l-6 4',
	move: 'M3 5h6l2 2h10v12H3zM10 13h7M14 10l3 3-3 3',
	tags: 'M3 3h8l10 10-8 8L3 11zM8 7h1',
	joplin: 'M14 3h7v7M21 3l-9 9M19 14v7H3V5h7',
	copylink: 'M8 8h12v12H8zM16 8V4H4v12h4',
	print: 'M6 9V3h12v6M6 18H3v-8h18v8h-3M6 14h12v7H6z',
	chevron: 'M6 15l6-6 6 6',
};
const SVG = 'http://www.w3.org/2000/svg';
/** The icon `name` as an <svg> (aria-hidden: the button carries the name). Unknown names give an empty icon. */
export function icon(name) {
	const s = document.createElementNS(SVG, 'svg');
	for (const [k, v] of Object.entries({ viewBox: '0 0 24 24', width: '24', height: '24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2',
		'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true', focusable: 'false', class: 'n4a-i' })) s.setAttribute(k, v);
	const p = P[name];
	for (const d of Array.isArray(p) ? p : p ? [p] : []) {
		if (d.startsWith('c ')) {
			const [x, y, r] = d.slice(2).split(' ');
			const c = document.createElementNS(SVG, 'circle');
			c.setAttribute('cx', x); c.setAttribute('cy', y); c.setAttribute('r', r); c.setAttribute('fill', 'currentColor'); c.setAttribute('stroke', 'none');
			s.append(c);
		} else {
			const e = document.createElementNS(SVG, 'path');
			e.setAttribute('d', d);
			s.append(e);
		}
	}
	return s;
}
export const ICONS = Object.keys(P);
