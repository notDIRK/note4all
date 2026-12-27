// Note4ALL online view: the network view (0.6 B36, mockup scenes 15/16). Loaded by online.js only when the view is
// opened (the page's policy allows exactly this URL). Read only: it asks GET api/graph (ids, titles, links, notebooks;
// never a note's text) and draws an SVG. Every title goes into the page as text (textContent, attributes), never as
// HTML. Own small force layout (Barnes-Hut repulsion, springs on links), no library.
'use strict';
(() => {
	const SVG = 'http://www.w3.org/2000/svg';
	const PALETTE = ['#3e63dd', '#30a46c', '#8e4ec6', '#12a594', '#d6409f', '#f76b15', '#e5484d', '#0090ff', '#ad7f58', '#8b8d98'];
	const MANY = 150; // more nodes: only the main titles are written (all when zoomed in, or the highlighted ones)
	const ID = /^[0-9a-f]{32}$/;

	const svgEl = (tag, attrs = {}) => {
		const e = document.createElementNS(SVG, tag);
		for (const [k, v] of Object.entries(attrs)) if (v !== undefined && v !== null) e.setAttribute(k, String(v));
		return e;
	};
	const hEl = (tag, props = {}, ...kids) => {
		const e = document.createElement(tag);
		for (const [k, v] of Object.entries(props)) {
			if (v === undefined || v === null || v === false) continue;
			if (k === 'text') e.textContent = v;
			else if (k === 'cls') e.className = v;
			else if (k === 'on') e.addEventListener('click', v);
			else if (k === 'vars') for (const [n, x] of Object.entries(v)) e.style.setProperty(n, x);
			else e.setAttribute(k, v);
		}
		for (const c of kids) if (c !== null && c !== undefined && c !== false) e.append(c);
		return e;
	};
	const hashColor = id => { let h = 0; for (const ch of id) h = (h * 31 + ch.codePointAt(0)) >>> 0; return PALETTE[h % PALETTE.length]; };
	let measureCtx = null;
	/** Width of a text in px (canvas measure; no DOM layout per title). */
	const textWidth = (s, font) => {
		if (!measureCtx) measureCtx = document.createElement('canvas').getContext('2d');
		if (!measureCtx) return s.length * 7;
		measureCtx.font = font;
		return measureCtx.measureText(s).width;
	};

	// ---- Force layout ----
	/** Barnes-Hut quadtree of the bodies: each cell keeps its mass and centre of mass. */
	function quadtree(nodes) {
		let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
		for (const n of nodes) { if (n.x < x0) x0 = n.x; if (n.y < y0) y0 = n.y; if (n.x > x1) x1 = n.x; if (n.y > y1) y1 = n.y; }
		const size = Math.max(x1 - x0, y1 - y0, 1) + 1;
		const root = { x: x0, y: y0, s: size, m: 0, cx: 0, cy: 0, b: null, k: null };
		const insert = (c, n, depth) => {
			for (;;) {
				c.cx = (c.cx * c.m + n.x) / (c.m + 1); c.cy = (c.cy * c.m + n.y) / (c.m + 1); c.m++;
				if (!c.k) {
					if (!c.b) { c.b = n; return; }
					if (depth > 40) return; // equal points: counted in the mass only
					const old = c.b; c.b = null; c.k = [null, null, null, null];
					const h = c.s / 2, q = (old.x >= c.x + h ? 1 : 0) + (old.y >= c.y + h ? 2 : 0);
					c.k[q] = { x: c.x + (q & 1 ? h : 0), y: c.y + (q & 2 ? h : 0), s: h, m: 1, cx: old.x, cy: old.y, b: old, k: null };
				}
				const h = c.s / 2, q = (n.x >= c.x + h ? 1 : 0) + (n.y >= c.y + h ? 2 : 0);
				if (!c.k[q]) { c.k[q] = { x: c.x + (q & 1 ? h : 0), y: c.y + (q & 2 ? h : 0), s: h, m: 1, cx: n.x, cy: n.y, b: n, k: null }; return; }
				c = c.k[q]; depth++;
			}
		};
		for (const n of nodes) insert(root, n, 0);
		return root;
	}
	/**
	 * Positions for nodes [{deg}] and edges [[i, j]] (indexes). pin: index kept at 0,0 (the centre note) or -1.
	 * Deterministic: the same graph gives the same picture. Returns the time taken in ms.
	 */
	function layout(nodes, edges, pin) {
		const t0 = performance.now();
		const N = nodes.length;
		// start: a sunflower spiral, the most linked nodes in the middle
		const order = nodes.map((n, i) => i).sort((a, b) => (b === pin) - (a === pin) || nodes[b].deg - nodes[a].deg || a - b);
		order.forEach((i, k) => { const r = 22 * Math.sqrt(k + 0.5), a = k * 2.39996; nodes[i].x = r * Math.cos(a); nodes[i].y = r * Math.sin(a); nodes[i].vx = 0; nodes[i].vy = 0; });
		if (N < 2) return performance.now() - t0;
		const REP = N < 60 ? 5200 : 2200, LEN = N < 60 ? 120 : 70, SPRING = 0.06, GRAV = 0.012, THETA2 = 0.81;
		const iters = Math.round(Math.max(90, Math.min(300, 90000 / N)));
		let alpha = 1;
		const decay = Math.pow(0.02, 1 / iters);
		for (let it = 0; it < iters; it++, alpha *= decay) {
			const qt = quadtree(nodes);
			for (const n of nodes) {
				let fx = 0, fy = 0;
				const stack = [qt];
				while (stack.length) {
					const c = stack.pop();
					if (!c.m) continue;
					const dx = n.x - c.cx, dy = n.y - c.cy, d2 = dx * dx + dy * dy;
					if (c.b === n && !c.k) continue;
					if (!c.k || (c.s * c.s) / (d2 || 1e-9) < THETA2) {
						const dd = Math.max(d2, 25), f = REP * (c.b === n ? c.m - 1 : c.m) / dd, d = Math.sqrt(dd);
						fx += dx / d * f; fy += dy / d * f;
					} else for (const k of c.k) if (k) stack.push(k);
				}
				n.vx += fx; n.vy += fy;
			}
			for (const [i, j] of edges) {
				const a = nodes[i], b = nodes[j], dx = b.x - a.x, dy = b.y - a.y, d = Math.sqrt(dx * dx + dy * dy) || 1;
				const f = (d - LEN) * SPRING / Math.sqrt(Math.min(a.deg, b.deg) || 1), fx = dx / d * f, fy = dy / d * f;
				a.vx += fx; a.vy += fy; b.vx -= fx; b.vy -= fy;
			}
			for (let i = 0; i < N; i++) {
				const n = nodes[i];
				n.vx -= n.x * GRAV; n.vy -= n.y * GRAV;
				const v = Math.hypot(n.vx, n.vy), max = 40 * alpha + 2;
				if (v > max) { n.vx *= max / v; n.vy *= max / v; }
				if (i === pin) { n.x = 0; n.y = 0; n.vx = 0; n.vy = 0; continue; }
				n.x += n.vx * alpha; n.y += n.vy * alpha;
				n.vx *= 0.55; n.vy *= 0.55;
			}
		}
		return performance.now() - t0;
	}

	/**
	 * Mounts the network view into host. o: {host, L (texts of the view), untitled, encrypted, error(text), fmt, loc,
	 * api(path, params) → JSON, note ({id, title, folder}) or null, folder (start notebook) or '', mode ('net'|'mind'),
	 * folderOf(id) → {title, parent, color, enc} (the page's notebooks), colors (Multitool name → hex),
	 * open(id) (open a note), close()}. Returns {dispose()}.
	 */
	function mount(o) {
		const L = o.L, fmt = o.fmt, num = x => Number(x).toLocaleString(o.loc);
		const topOf = id => { let t = id; for (let p = o.folderOf(id)?.parent, seen = new Set([id]); p && o.folderOf(p) && !seen.has(p) && seen.size < 200; p = o.folderOf(p)?.parent) { seen.add(p); t = p; } return t; };
		const st = {
			mode: o.mode === 'mind' ? 'mind' : 'net', scope: o.note ? 'note' : (o.folder ? 'folder' : 'all'), depth: 1, list: false,
			folder: o.folder || (o.note?.folder && o.folderOf(o.note.folder) ? topOf(o.note.folder) : ''),
			closed: null, // mind map: collapsed notebook ids
			kf: '', // keyboard node id
		};
		let data = null, req = 0, timer = 0, disposed = false, waits = 0;
		let view = { k: 1, tx: 0, ty: 0 };
		let nodes = [], byId = new Map(), adj = new Map(), nodeEls = new Map(), edgeEls = [], edgesOf = new Map();
		const folderInfo = id => { const s = data?.folderMap.get(id), p = o.folderOf(id); return s || p ? { title: s?.title ?? p?.title ?? '', parent: (p ? p.parent : s?.parent) || '', hex: s?.hex || (p?.color && o.colors[p.color]) || '', enc: !!(s?.enc ?? p?.enc) } : null; };
		const folderName = id => { const f = folderInfo(id); return !f ? L.noFolder : f.enc ? o.encrypted : (f.title || o.untitled); };
		/** The colour of a notebook: its own Multitool colour or the nearest above it; else one from the top notebook's id. */
		const colorOf = id => {
			if (!id) return '#8b8d98';
			let top = id;
			for (let f = id, seen = new Set(); f && !seen.has(f) && seen.size < 200; f = folderInfo(f)?.parent) {
				seen.add(f);
				const fi = folderInfo(f);
				if (!fi) break;
				if (fi.hex) return fi.hex;
				top = f;
			}
			return hashColor(top);
		};
		const topName = () => st.folder ? folderName(st.folder) : '';

		// ---- frame ----
		const sec = hEl('section', { id: 'graph', 'aria-labelledby': 'graph-h' });
		const tool = hEl('div', { cls: 'gtool' });
		const stage = hEl('div', { cls: 'gstage' });
		const status = hEl('span', { id: 'graph-status', role: 'status' });
		const legend = hEl('div', { cls: 'glegend' });
		sec.append(hEl('h2', { id: 'graph-h', cls: 'sr', text: L.btn }), tool, stage, legend);
		o.host.append(sec);
		sec.addEventListener('keydown', e => { if (e.key === 'Escape' && !e.defaultPrevented) { e.preventDefault(); o.close(); } });

		const seg = (label, key, opts, cur, run) => {
			const g = hEl('div', { cls: 'seg', role: 'group', 'aria-label': label });
			for (const [v, t, title] of opts) {
				const b = hEl('button', { type: 'button', ['data-' + key]: v, 'aria-pressed': String(String(cur) === String(v)), title: title || null, text: t });
				b.addEventListener('click', () => run(v));
				g.append(b);
			}
			return g;
		};
		const iconBtn = (id, label, text, run, pressed) => {
			const b = hEl('button', { type: 'button', cls: 'gib', id, title: label, 'aria-label': label, 'aria-pressed': pressed === undefined ? null : String(pressed), text });
			b.addEventListener('click', run);
			return b;
		};
		function drawTool() {
			tool.textContent = '';
			tool.append(seg(L.view, 'gmode', [['net', L.net], ['mind', L.mind]], st.mode, v => { st.mode = v; st.list = false; reload(); }));
			if (st.mode === 'net') {
				const sc = [];
				if (o.note) sc.push(['note', L.sNote]);
				if (st.folder) sc.push(['folder', fmt(L.sFolder, topName())]);
				sc.push(['all', L.sAll]);
				tool.append(hEl('span', { cls: 'lbl', text: L.scope }), seg(L.scope, 'gscope', sc, st.scope, v => { st.scope = v; reload(); }));
				if (st.scope === 'note') tool.append(hEl('span', { cls: 'lbl', text: L.depth }), seg(L.depth, 'gdepth', [['1', '1', L.depthT], ['2', '2', L.depthT]], st.depth, v => { st.depth = Number(v); reload(); }));
				tool.append(hEl('span', { cls: 'hint', text: L.hintNet }));
			} else tool.append(hEl('span', { cls: 'hint', text: st.folder ? fmt(L.hintMind, topName()) : L.hintMindAll }));
			tool.append(hEl('span', { cls: 'gbtns' },
				iconBtn('graph-list-btn', L.list, '☰', () => { st.list = !st.list; drawTool(); draw(); }, st.list),
				iconBtn('graph-zoom-out', L.zout, '−', () => zoomBy(1 / 1.3)),
				iconBtn('graph-zoom-in', L.zin, '+', () => zoomBy(1.3)),
				iconBtn('graph-fit', L.fit, '⤢', () => fit()),
				iconBtn('graph-close', L.close, '✕', () => o.close())));
			const lb = tool.querySelector('#graph-list-btn');
			lb.append(hEl('span', { cls: 'gt', text: L.list }));
		}

		// ---- data ----
		function params() {
			if (st.mode === 'mind' || st.scope !== 'note') return st.mode === 'mind' ? (st.folder ? { folder: st.folder } : { all: '1' }) : st.scope === 'folder' && st.folder ? { folder: st.folder } : { all: '1' };
			return { note: o.note.id, depth: String(st.depth) };
		}
		async function reload() {
			const my = ++req;
			clearTimeout(timer);
			drawTool();
			stage.textContent = '';
			legend.textContent = '';
			stage.append(hEl('div', { cls: 'gmsg', text: L.loading }));
			let j;
			try { j = await o.api('graph', params()); } catch (e) { if (my === req && !disposed) message(o.error(e.message)); return; }
			if (my !== req || disposed) return;
			if (j.building) { message(fmt(L.building, num(j.building.done), num(j.building.total))); timer = setTimeout(reload, Math.min(15000, 1500 * 2 ** Math.min(4, waits++))); return; }
			if (j.missing || !Array.isArray(j.nodes)) { message(L.empty); return; }
			j.folderMap = new Map((j.folders || []).map(f => [f.id, f]));
			data = j;
			if (j.updating) timer = setTimeout(() => { if (!disposed && my === req) reload(); }, 4000);
			draw();
		}
		function message(t) { stage.textContent = ''; stage.append(hEl('div', { cls: 'gmsg', role: 'alert', text: t })); }

		function draw() {
			if (!data) return;
			stage.textContent = '';
			legend.textContent = '';
			if (st.mode === 'mind') drawMind(); else if (st.list) drawList(); else drawNet();
			drawLegend();
		}
		const titleOf = n => n.title || o.untitled;
		function drawLegend() {
			const tops = new Map();
			if (st.mode === 'net') {
				for (const n of data.nodes) { const t = n.folder ? topOf(n.folder) : ''; if (!tops.has(t)) tops.set(t, t ? colorOf(n.folder) : '#8b8d98'); }
			} else for (const f of data.folders || []) if (!f.parent || !data.folderMap.has(f.parent)) tops.set(f.id, colorOf(f.id));
			let k = 0;
			for (const [id, c] of tops) {
				if (k++ >= 12) break;
				legend.append(hEl('span', { cls: 'lg' }, hEl('span', { cls: 'dot', 'aria-hidden': 'true', vars: { '--c': c } }), id ? folderName(id) : L.noFolder));
			}
			legend.append(hEl('span', { cls: 'sp' }));
			const parts = [];
			if (st.mode === 'net') parts.push(data.nodes.length <= 1 && st.scope === 'note' ? L.none : fmt(L.status, num(data.nodes.length), num(data.edges.length)));
			if (data.truncated) parts.push(fmt(L.cut, num(data.nodes.length), num(data.total?.nodes ?? data.nodes.length)));
			if (data.encrypted) parts.push(fmt(L.enc, num(data.encrypted)));
			status.textContent = parts.join(' · ');
			legend.append(status, hEl('span', { cls: 'lgt', text: st.mode === 'net' ? L.legendNet : L.legendMind }));
		}

		// ---- network ----
		let svg = null, vp = null;
		function prepare() {
			nodes = data.nodes.filter(n => ID.test(n.id || '')).map(n => ({ ...n, deg: 0 }));
			byId = new Map(nodes.map((n, i) => [n.id, i]));
			adj = new Map(nodes.map(n => [n.id, new Set()]));
			const edges = [];
			for (const e of data.edges) {
				const a = byId.get(e[0]), b = byId.get(e[1]);
				if (a === undefined || b === undefined || a === b) continue;
				edges.push([a, b]); nodes[a].deg++; nodes[b].deg++;
				adj.get(e[0]).add(e[1]); adj.get(e[1]).add(e[0]);
			}
			return edges;
		}
		function drawNet() {
			const edges = prepare();
			const pin = st.scope === 'note' ? (byId.get(o.note.id) ?? -1) : -1;
			const ms = layout(nodes, edges, pin);
			svg = svgEl('svg', { id: 'graph-svg', role: 'group', 'aria-label': L.netLabel, 'data-layout-ms': Math.max(1, Math.round(ms)), 'data-ready': '0' });
			if (nodes.length > MANY) svg.classList.add('many');
			const defs = svgEl('defs'), mk = svgEl('marker', { id: 'graph-ar', viewBox: '0 0 10 10', refX: 10, refY: 5, markerWidth: 7, markerHeight: 7, orient: 'auto' });
			mk.append(svgEl('path', { d: 'M0 0L10 5L0 10z', class: 'arh' }));
			defs.append(mk);
			vp = svgEl('g', { class: 'vp' });
			const ge = svgEl('g', { class: 'ges' }), gn = svgEl('g', { class: 'gns' });
			const big = nodes.length > MANY;
			const rad = n => n.r = (pin >= 0 && nodes[pin] === n ? 12 : big ? 2.5 : 5) + Math.min(big ? 8 : 14, Math.sqrt(n.deg) * (big ? 1.2 : 2.6));
			nodes.forEach(rad);
			const arrows = edges.length <= 3000;
			edgesOf = new Map();
			edgeEls = edges.map(([i, j]) => {
				const a = nodes[i], b = nodes[j], dx = b.x - a.x, dy = b.y - a.y, d = Math.hypot(dx, dy) || 1, r = b.r + 2;
				const l = svgEl('line', { class: 'ge', x1: a.x.toFixed(1), y1: a.y.toFixed(1), x2: (b.x - dx / d * r).toFixed(1), y2: (b.y - dy / d * r).toFixed(1), 'marker-end': arrows ? 'url(#graph-ar)' : null });
				l.dataset.a = a.id; l.dataset.b = b.id;
				ge.append(l);
				for (const id of [a.id, b.id]) { if (!edgesOf.has(id)) edgesOf.set(id, []); edgesOf.get(id).push(l); }
				return l;
			});
			// the main titles of a large graph: the most linked ones and the centre
			const main = new Set(nodes.map((n, i) => i).sort((a, b) => nodes[b].deg - nodes[a].deg).slice(0, 40));
			nodeEls = new Map();
			const first = pin >= 0 ? nodes[pin].id : nodes.slice().sort((a, b) => b.deg - a.deg)[0]?.id;
			nodes.forEach((n, i) => {
				const g = svgEl('g', { class: 'gn' + (i === pin ? ' me' : '') + (main.has(i) ? ' lbl' : ''), tabindex: n.id === first ? '0' : '-1', role: 'link',
					'aria-label': fmt(L.node, titleOf(n), folderName(n.folder), num(n.deg)) });
				g.dataset.id = n.id;
				const c = svgEl('circle', { cx: n.x.toFixed(1), cy: n.y.toFixed(1), r: n.r.toFixed(1), fill: colorOf(n.folder) });
				const t = svgEl('text', { x: (n.x + n.r + 5).toFixed(1), y: (n.y + 4).toFixed(1) });
				t.textContent = titleOf(n);
				g.append(c, t);
				gn.append(g);
				nodeEls.set(n.id, g);
			});
			vp.append(ge, gn);
			svg.append(defs, vp);
			stage.append(svg);
			wireNet();
			fit();
			svg.setAttribute('data-ready', '1');
		}
		// Highlight: the svg's class "hl" dims every node and edge by CSS; only the neighbourhood gets classes (no pass over all)
		let lit = [];
		function highlight(id) {
			for (const e of lit) e.classList.remove('nb', 'hl');
			lit = [];
			const nb = id ? adj.get(id) : null;
			svg?.classList.toggle('hl', !!nb);
			if (!nb) return;
			for (const k of [id, ...nb]) { const g = nodeEls.get(k); if (g) { g.classList.add('nb'); lit.push(g); } }
			for (const l of edgesOf.get(id) || []) { l.classList.add('hl'); lit.push(l); }
		}
		const nodeOf = t => t instanceof Element ? t.closest('g.gn, g.mn') : null;
		function wireNet() {
			let hover = '';
			svg.addEventListener('pointerover', e => { const g = nodeOf(e.target); if (g?.classList.contains('gn') && g.dataset.id !== hover) { hover = g.dataset.id; highlight(hover); } });
			svg.addEventListener('pointerout', e => { const g = nodeOf(e.target); if (g && !g.contains(e.relatedTarget)) { hover = ''; highlight(document.activeElement?.closest?.('g.gn')?.dataset.id || ''); } });
			svg.addEventListener('focusin', e => { const g = nodeOf(e.target); if (g) { setRoving(g); highlight(g.dataset.id); } });
			svg.addEventListener('focusout', () => { setTimeout(() => { if (!svg?.contains(document.activeElement)) highlight(hover); }, 0); });
			svg.addEventListener('click', e => { const g = nodeOf(e.target); if (g && !moved) o.open(g.dataset.id); });
			svg.addEventListener('keydown', e => {
				const g = nodeOf(e.target);
				if (!g) return;
				if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (!e.repeat) o.open(g.dataset.id); return; }
				const dir = { ArrowRight: [1, 0], ArrowLeft: [-1, 0], ArrowDown: [0, 1], ArrowUp: [0, -1] }[e.key];
				if (e.key === 'Home') { e.preventDefault(); const c = svg.querySelector('g.gn.me') || svg.querySelector('g.gn'); c?.focus(); return; }
				if (!dir) return;
				e.preventDefault();
				const a = nodes[byId.get(g.dataset.id)];
				let best = null, bs = Infinity;
				for (const n of nodes) {
					if (n === a) continue;
					const dx = n.x - a.x, dy = n.y - a.y, along = dx * dir[0] + dy * dir[1];
					if (along <= 0) continue;
					const perp = Math.abs(dx * dir[1] - dy * dir[0]);
					if (perp > along * 1.8) continue;
					const s = along + perp * 2;
					if (s < bs) { bs = s; best = n; }
				}
				if (!best) best = nodes[(byId.get(a.id) + (dir[0] + dir[1] > 0 ? 1 : nodes.length - 1)) % nodes.length];
				const t = nodeEls.get(best.id);
				t.focus();
				ensureVisible(best);
			});
			wirePanZoom(svg);
		}
		function setRoving(g) {
			const sel = st.mode === 'mind' ? 'g.mn' : 'g.gn';
			svg.querySelectorAll(sel + '[tabindex="0"]').forEach(x => { if (x !== g) x.setAttribute('tabindex', '-1'); });
			g.setAttribute('tabindex', '0');
		}

		// ---- zoom and pan ----
		let moved = false;
		const apply = () => {
			vp?.setAttribute('transform', `translate(${view.tx.toFixed(1)} ${view.ty.toFixed(1)}) scale(${view.k.toFixed(4)})`);
			svg?.classList.toggle('zoomed', view.k >= 1.4);
		};
		function zoomAt(f, px, py) {
			const k = Math.min(6, Math.max(0.05, view.k * f));
			f = k / view.k;
			view = { k, tx: px - (px - view.tx) * f, ty: py - (py - view.ty) * f };
			apply();
		}
		function zoomBy(f) { if (!svg) return; const r = svg.getBoundingClientRect(); zoomAt(f, r.width / 2, r.height / 2); }
		function bbox() {
			let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
			if (st.mode === 'mind') { for (const m of mindRows) { x0 = Math.min(x0, m.x); y0 = Math.min(y0, m.y - 14); x1 = Math.max(x1, m.x + m.w + 20); y1 = Math.max(y1, m.y + 14); } }
			else for (const n of nodes) { const lw = nodes.length > MANY ? 0 : Math.min(180, titleOf(n).length * 6.5); x0 = Math.min(x0, n.x - n.r); y0 = Math.min(y0, n.y - n.r); x1 = Math.max(x1, n.x + n.r + 6 + lw); y1 = Math.max(y1, n.y + n.r); }
			return isFinite(x0) ? { x0, y0, x1, y1 } : { x0: -50, y0: -50, x1: 50, y1: 50 };
		}
		function fit() {
			if (!svg) return;
			const r = svg.getBoundingClientRect(), W = r.width || 600, H = r.height || 400, b = bbox(), pad = 24;
			const k = Math.min(st.mode === 'mind' ? 1.2 : 1, Math.max(0.05, Math.min((W - 2 * pad) / (b.x1 - b.x0 || 1), (H - 2 * pad) / (b.y1 - b.y0 || 1))));
			const mk = st.mode === 'mind' ? Math.max(k, Math.min(1, 0.75)) : k; // a big tree: readable, then pan
			view = { k: mk, tx: st.mode === 'mind' && mk > k ? pad - b.x0 * mk : W / 2 - (b.x0 + b.x1) / 2 * mk, ty: H / 2 - (b.y0 + b.y1) / 2 * mk };
			apply();
		}
		function ensureVisible(p) {
			const r = svg.getBoundingClientRect(), x = p.x * view.k + view.tx, y = p.y * view.k + view.ty, m = 40;
			if (x < m || y < m || x > r.width - m || y > r.height - m) { view.tx += r.width / 2 - x; view.ty += r.height / 2 - y; apply(); }
		}
		function wirePanZoom(s) {
			s.addEventListener('wheel', e => { e.preventDefault(); const r = s.getBoundingClientRect(); zoomAt(Math.exp(-e.deltaY * 0.0015), e.clientX - r.left, e.clientY - r.top); }, { passive: false });
			const pts = new Map();
			let last = null, pinch = 0;
			s.addEventListener('pointerdown', e => {
				moved = false;
				if (nodeOf(e.target)) return; // a click or tap on a node (no capture: the click must reach the node)
				pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
				s.setPointerCapture?.(e.pointerId);
				last = { x: e.clientX, y: e.clientY };
				if (pts.size === 2) { const [a, b] = [...pts.values()]; pinch = Math.hypot(a.x - b.x, a.y - b.y); }
			});
			s.addEventListener('pointermove', e => {
				if (!pts.has(e.pointerId)) return;
				pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
				if (pts.size === 2) {
					const [a, b] = [...pts.values()], d = Math.hypot(a.x - b.x, a.y - b.y), r = s.getBoundingClientRect();
					if (pinch) zoomAt(d / pinch, (a.x + b.x) / 2 - r.left, (a.y + b.y) / 2 - r.top);
					pinch = d; moved = true; return;
				}
				const dx = e.clientX - last.x, dy = e.clientY - last.y;
				if (Math.abs(dx) + Math.abs(dy) > 2) moved = true;
				view.tx += dx; view.ty += dy; last = { x: e.clientX, y: e.clientY };
				apply();
				s.classList.add('panning');
			});
			const up = e => { pts.delete(e.pointerId); pinch = 0; if (pts.size === 1) last = [...pts.values()][0]; s.classList.remove('panning'); };
			s.addEventListener('pointerup', up);
			s.addEventListener('pointercancel', up);
		}

		// ---- list (keyboard and screen reader fallback) ----
		function drawList() {
			prepare();
			const ul = hEl('ul', { id: 'graph-listv', 'aria-label': L.listT });
			const sorted = nodes.slice().sort((a, b) => (b.id === o.note?.id) - (a.id === o.note?.id) || b.deg - a.deg || titleOf(a).localeCompare(titleOf(b), o.loc));
			for (const n of sorted) {
				const b = hEl('button', { type: 'button', 'data-id': n.id },
					hEl('span', { cls: 'dot', 'aria-hidden': 'true', vars: { '--c': colorOf(n.folder) } }),
					hEl('span', { cls: 't', text: titleOf(n) }),
					hEl('span', { cls: 'm', text: folderName(n.folder) + ' · ' + fmt(L.links, num(n.deg)) }));
				if (n.id === o.note?.id) b.setAttribute('aria-current', 'true');
				b.addEventListener('click', () => o.open(n.id));
				ul.append(hEl('li', {}, b));
			}
			svg = null; vp = null;
			stage.append(ul);
		}

		// ---- mind map ----
		let mindRows = [];
		function drawMind() {
			const tree = (data.tree || []).filter(t => ID.test(t.id || ''));
			const kids = new Map(), meta = new Map();
			const nodeMap = new Map(data.nodes.map(n => [n.id, n]));
			const roots = [];
			for (const t of tree) {
				meta.set(t.id, t);
				if (t.parent && meta.has(t.parent)) { if (!kids.has(t.parent)) kids.set(t.parent, []); kids.get(t.parent).push(t.id); } else roots.push(t.id);
			}
			if (!st.closed) { // first time: notebooks with many notes start closed
				st.closed = new Set();
				for (const [id, ks] of kids) if (ks.filter(k => meta.get(k).type === 'note').length > 40 || (meta.get(id).depth >= 3 && ks.length > 12)) st.closed.add(id);
			}
			const rootId = roots.length === 1 && meta.get(roots[0]).type === 'folder' ? roots[0] : '';
			const FONT = '13px ' + (getComputedStyle(sec).fontFamily || 'sans-serif');
			const label = id => { const t = meta.get(id); return t.type === 'folder' ? folderName(id) : titleOf(nodeMap.get(id) || {}); };
			// layout: columns by depth (widest label of that depth), one line per leaf
			const LH = 30, rows = [];
			const visit = (id, depth, parentRow, color, idx) => {
				const t = meta.get(id), isF = t.type === 'folder', has = (kids.get(id)?.length || 0) > 0, open = has && !st.closed.has(id);
				const own = isF ? folderInfo(id)?.hex : '';
				const col = own || (depth === 1 && !rootId ? colorOf(id) : color || (depth <= 1 ? PALETTE[idx % PALETTE.length] : color));
				const lbl = label(id), w = Math.min(260, textWidth(lbl, FONT) + (isF ? 32 : 18));
				const row = { id, depth, isF, open, col, lbl, w, parent: parentRow, y: 0, x: 0, kids: [], has };
				rows.push(row);
				if (open) (kids.get(id) || []).forEach((k, i) => row.kids.push(visit(k, depth + 1, row, depth === 0 ? (folderInfo(k)?.hex || PALETTE[i % PALETTE.length]) : col, i)));
				return row;
			};
			const top = rootId ? [visit(rootId, 0, null, colorOf(rootId), 0)]
				: [(() => { const r = { id: '', depth: 0, isF: true, open: true, col: 'var(--fg)', lbl: L.sAll, w: textWidth(L.sAll, FONT) + 32, parent: null, x: 0, y: 0, kids: [], root: 1, has: true }; rows.push(r); r.kids = roots.map((k, i) => visit(k, 1, r, '', i)); return r; })()];
			const colW = [];
			for (const r of rows) colW[r.depth] = Math.max(colW[r.depth] || 0, r.w);
			const colX = [0];
			for (let d = 1; d < colW.length; d++) colX[d] = colX[d - 1] + colW[d - 1] + 48;
			let line = 0;
			const place = r => { r.x = colX[r.depth]; if (!r.kids.length) r.y = line++ * LH; else { r.kids.forEach(place); r.y = (r.kids[0].y + r.kids[r.kids.length - 1].y) / 2; } };
			top.forEach(place);
			mindRows = rows;
			svg = svgEl('svg', { id: 'graph-svg', 'data-mode': 'mind', role: 'tree', 'aria-label': L.mindLabel, 'data-ready': '0' });
			vp = svgEl('g', { class: 'vp' });
			const lk = svgEl('g', { class: 'lks' }), nd = svgEl('g', { class: 'mns' });
			nodeEls = new Map();
			const focusId = st.kf;
			for (const r of rows) {
				if (r.parent) {
					const p = r.parent, x1 = p.x + p.w, y1 = p.y, x2 = r.x - (r.isF ? 0 : 2), y2 = r.y, mx = (x1 + x2) / 2;
					lk.append(svgEl('path', { class: 'lk', stroke: r.col, d: `M${x1.toFixed(1)} ${y1.toFixed(1)} C${mx.toFixed(1)} ${y1.toFixed(1)} ${mx.toFixed(1)} ${y2.toFixed(1)} ${x2.toFixed(1)} ${y2.toFixed(1)}` }));
				}
				const isRoot = !r.parent;
				const g = svgEl('g', { class: 'mn' + (isRoot ? ' root' : '') + (r.isF ? ' f' : ' n'), tabindex: '-1', role: 'treeitem', 'aria-level': r.depth + 1,
					'aria-expanded': r.has && !isRoot ? String(r.open) : null, 'aria-label': r.lbl });
				g.dataset.id = r.id; g.dataset.kind = r.isF ? 'folder' : 'note';
				if (r.isF) g.append(svgEl('rect', { class: 'box', x: r.x.toFixed(1), y: (r.y - 13).toFixed(1), width: r.w.toFixed(1), height: 26, rx: 13, stroke: isRoot ? null : r.col }));
				else g.append(svgEl('circle', { cx: (r.x + 4).toFixed(1), cy: r.y.toFixed(1), r: 4, fill: r.col }));
				const t = svgEl('text', { x: (r.x + (r.isF ? 14 : 14)).toFixed(1), y: (r.y + 4.5).toFixed(1) });
				t.textContent = r.lbl + (r.has && !r.open ? ' ▸' : '');
				g.append(t);
				nd.append(g);
				r.el = g;
				if (r.id) nodeEls.set(r.id, g);
			}
			(rows.find(r => r.id && r.id === focusId)?.el || rows[0].el).setAttribute('tabindex', '0');
			vp.append(lk, nd);
			svg.append(vp);
			stage.append(svg);
			wireMind(rows);
			fit();
			if (focusId && nodeEls.get(focusId)) { nodeEls.get(focusId).focus(); const r = rows.find(x => x.id === focusId); ensureVisible({ x: r.x, y: r.y }); }
			svg.setAttribute('data-ready', '1');
		}
		function toggle(id) {
			if (!id) return;
			if (st.closed.has(id)) st.closed.delete(id); else st.closed.add(id);
			const keepView = { ...view };
			st.kf = id;
			stage.textContent = ''; legend.textContent = '';
			drawMind(); drawLegend();
			view = keepView; apply();
		}
		function wireMind(rows) {
			const rowOf = g => rows.find(r => r.el === g);
			svg.addEventListener('click', e => {
				const g = nodeOf(e.target);
				if (!g || moved) return;
				if (g.dataset.kind === 'note') o.open(g.dataset.id);
				else if (rowOf(g)?.has && g.dataset.id && !g.classList.contains('root')) { st.kf = g.dataset.id; toggle(g.dataset.id); }
			});
			svg.addEventListener('focusin', e => { const g = nodeOf(e.target); if (g) setRoving(g); });
			svg.addEventListener('keydown', e => {
				const g = nodeOf(e.target);
				if (!g) return;
				const r = rowOf(g), i = rows.indexOf(r);
				const go = x => { if (!x) return; e.preventDefault(); st.kf = x.id; x.el.focus(); ensureVisible(x); };
				if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (!r.isF) o.open(r.id); else if (r.has && r.parent) toggle(r.id); return; }
				if (e.key === 'ArrowDown') return go(rows[i + 1]);
				if (e.key === 'ArrowUp') return go(rows[i - 1]);
				if (e.key === 'Home') return go(rows[0]);
				if (e.key === 'End') return go(rows[rows.length - 1]);
				if (e.key === 'ArrowRight') { e.preventDefault(); if (r.has && !r.open && r.parent) toggle(r.id); else go(r.kids[0]); return; }
				if (e.key === 'ArrowLeft') { e.preventDefault(); if (r.open && r.has && r.parent) toggle(r.id); else go(r.parent); }
			});
			wirePanZoom(svg);
		}

		const onResize = () => { if (svg && !disposed) fit(); };
		window.addEventListener('resize', onResize);
		reload();
		return {
			dispose() { disposed = true; clearTimeout(timer); window.removeEventListener('resize', onResize); sec.remove(); },
			layout, // for tests: the layout function alone
		};
	}
	window.Note4ALLGraph = { mount, layout };
})();
