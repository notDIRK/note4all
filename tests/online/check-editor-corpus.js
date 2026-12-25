// Safe mode of the formatted editor over the test corpus (fixtures/editor/corpus.json, 432 synthetic samples):
// 1. opened and saved without an edit, every note comes back byte for byte (or opens in the Markdown mode);
// 2. one block edited (text appended): everything outside that block stays byte for byte, the edit is in the note;
// 3. a task checked: exactly that one character changes;
// 4. no policy violation and no script error under the online view's strict policy (no inline script/style, no eval).
// Needs no Nextcloud: serves the built bundle (app/note4all/online/editor.js, editor.css) itself.
// Usage: PW=<playwright-core> CHROME=<chromium> node tests/online/check-editor-corpus.js [--json out.json]
const fs = require('fs'), path = require('path');
const { chromium } = require(process.env.PW);
const { serve } = require('./editor-page.js');
const FX = path.join(__dirname, 'fixtures/editor');
const corpus = JSON.parse(fs.readFileSync(path.join(FX, 'corpus.json'), 'utf8'));
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };

(async () => {
	const { base, server } = await serve();
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const page = await browser.newPage();
	const errs = [];
	page.on('pageerror', e => errs.push(String(e)));
	await page.goto(base + '/harness.html');
	await page.waitForFunction(() => window.Note4ALLEditor, null, { timeout: 20000 });
	const r = await page.evaluate(async corpus => {
		const api = await Note4ALLEditor.mount(document.getElementById('host'), { body: '', L: {}, resUrl: id => '/res/' + id, onChange: () => {} });
		const E = api.core, v = E.view, out = [];
		for (const s of corpus) {
			const o = { cat: s.cat };
			try {
				const t = performance.now();
				const info = api.open(s.md);
				o.ms = performance.now() - t; Object.assign(o, info);
				if (info.markdownOnly) { out.push(o); continue; }
				o.identical = api.getBody() === s.md;
				// a task: check the first one -> only its marker changes
				let tp = -1;
				v.state.doc.descendants((c, p) => { if (tp < 0 && c.type.name === 'list_item' && c.attrs.checked != null) tp = p; return tp < 0; });
				if (tp >= 0) {
					const was = v.state.doc.nodeAt(tp).attrs.checked;
					v.dispatch(v.state.tr.setNodeAttribute(tp, 'checked', !was));
					const md2 = api.getBody();
					let diff = 0; if (md2.length === s.md.length) for (let i = 0; i < md2.length; i++) if (md2[i] !== s.md[i]) diff++;
					o.taskOne = md2.length === s.md.length && diff === 1;
					api.open(s.md);
				}
				// a new paragraph after the first block: in the note, everything else byte for byte
				{
					const first = v.state.doc.firstChild, at = first.nodeSize;
					v.dispatch(v.state.tr.insert(at, v.state.schema.nodes.paragraph.create(null, v.state.schema.text('NEWBLOCK'))));
					const md2 = api.getBody(), p0 = E.parts[0];
					const rest = s.md.slice(E.parts[1] ? E.parts[1].start : p0.end); // the separator to the next block may become a blank line
					o.insertLocal = !!p0 && md2.startsWith(s.md.slice(0, p0.end) + '\n\nNEWBLOCK') && md2.endsWith(rest)
						&& md2.length <= s.md.length + 'NEWBLOCK'.length + 4;
					api.open(s.md);
				}
				// edit: append " EDITED" at the end of the first editable textblock
				let pos = -1, top = -1;
				v.state.doc.forEach((c, off, i) => {
					if (pos >= 0 || c.type.name === 'n4a_raw') return;
					if (c.isTextblock && c.type.name !== 'code_block') { pos = off + 1 + c.content.size; top = i; return; }
					c.descendants((d, dp) => { if (pos < 0 && d.isTextblock && d.type.name !== 'code_block') { pos = off + 1 + dp + 1 + d.content.size; top = i; } return pos < 0; });
				});
				if (pos >= 0) {
					v.dispatch(v.state.tr.insertText(' EDITED', pos));
					const md2 = api.getBody(), part = E.parts[top];
					o.editLocal = md2.startsWith(s.md.slice(0, part.start)) && md2.endsWith(s.md.slice(part.end));
					o.editVisible = Note4ALLEditor.check.render(md2).includes('EDITED');
				}
			} catch (e) { o.err = String(e).slice(0, 200); }
			out.push(o);
		}
		return out;
	}, corpus);
	// An edited block must not change the meaning of its neighbour: blocks joined by a single line break (a heading and
	// a following "---" or "===", a code block and a paragraph) get a blank line between them once one side changes.
	const NB = await page.evaluate(() => {
		const host = document.createElement('div'); document.body.append(host);
		return Note4ALLEditor.mount(host, { body: '', L: {}, resUrl: id => '/res/' + id, onChange: () => {} }).then(api => {
			const v = api.core.view, R = Note4ALLEditor.check.render, out = [];
			const cases = [['# Title\n---\nmore\n', 'Title\n\n---\nmore\n'], ['# T\n===\n', 'T\n\n===\n'],
				['```\nx\n```\nText\n', 'x\n\nText\n'], ['Vorher\n# Kopf\nNachher\n', 'Vorher\n\nKopf\n\nNachher\n', 1],
				['# A\n\n# B\n---\nc\n', '# A\n\nB\n\n---\nc\n', 1]];
			for (const [md, want, k = 0] of cases) {
				api.open(md);
				let at = 0; for (let i = 0; i < k; i++) at += v.state.doc.child(i).nodeSize;
				const n = v.state.doc.child(k);
				v.dispatch(v.state.tr.replaceWith(at, at + n.nodeSize, v.state.schema.nodes.paragraph.create(null, v.state.schema.text(n.textContent))));
				const got = api.getBody();
				out.push({ md, got, ok: R(got) === R(want) });
			}
			return out;
		});
	});
	const csp = await page.evaluate(() => window.CSPV);
	await browser.close();
	server.close();
	const f = k => r.filter(k).length;
	const mdOnly = f(x => x.markdownOnly), opened = r.length - mdOnly;
	const blocks = r.reduce((a, x) => a + (x.blocks || 0), 0), raw = r.reduce((a, x) => a + (x.raw || 0), 0);
	const bad = (k, ok) => r.map((x, i) => [i, x]).filter(([, x]) => k(x) && !ok(x)).map(([i, x]) => i + ':' + x.cat + (x.err ? ' ' + x.err : '')).slice(0, 8).join(', ');
	console.log(`corpus: ${r.length} samples, ${opened} formatted, ${mdOnly} Markdown mode only; ${blocks} blocks, ${raw} protected; slowest open ${Math.max(...r.map(x => x.ms || 0)).toFixed(0)} ms`);
	check('corpus: no script error while opening', !r.some(x => x.err) && !errs.length, bad(() => true, x => !x.err) + ' ' + errs.slice(0, 2).join(' | '));
	check(`corpus: every formatted note saved without an edit is byte-identical (${f(x => x.identical)}/${opened})`, f(x => x.identical) === opened, bad(x => !x.markdownOnly, x => x.identical));
	check(`corpus: at most 2 % of the notes need the Markdown mode (${mdOnly})`, mdOnly <= Math.floor(r.length * 0.02));
	const edited = f(x => 'editLocal' in x);
	check(`corpus: an edited block changes nothing outside it (${f(x => x.editLocal)}/${edited})`, edited > 300 && f(x => x.editLocal) === edited, bad(x => 'editLocal' in x, x => x.editLocal));
	check(`corpus: the edit is in the saved note (${f(x => x.editVisible)}/${edited})`, f(x => x.editVisible) === edited, bad(x => 'editVisible' in x, x => x.editVisible));
	const ins = f(x => 'insertLocal' in x);
	check(`corpus: a new block changes nothing else (${f(x => x.insertLocal)}/${ins})`, ins >= 400 && f(x => x.insertLocal) === ins, bad(x => 'insertLocal' in x, x => x.insertLocal));
	const tasks = f(x => 'taskOne' in x);
	check(`corpus: checking a task changes exactly one character (${f(x => x.taskOne)}/${tasks})`, tasks >= 8 && f(x => x.taskOne) === tasks, bad(x => 'taskOne' in x, x => x.taskOne));
	check(`neighbours: an edited block does not change the meaning of the block next to it (${NB.filter(x => x.ok).length}/${NB.length})`, NB.every(x => x.ok),
		NB.filter(x => !x.ok).map(x => JSON.stringify(x.md) + ' -> ' + JSON.stringify(x.got)).join(' | '));
	check('corpus: no policy violation (strict CSP, no inline script/style, no eval)', csp.length === 0, csp.slice(0, 3).join(' | '));
	const i = process.argv.indexOf('--json');
	if (i > 0) fs.writeFileSync(process.argv[i + 1], JSON.stringify({ samples: r.length, opened, mdOnly, blocks, raw, results: r }, null, 1));
	console.log(`${n - fails}/${n} passed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
