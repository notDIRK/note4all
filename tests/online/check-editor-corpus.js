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
	// A picture added to a tight checklist keeps it tight: no blank line between its items or before it. Lists that
	// touch with a single line break (another marker, a list right after a line of text) stay as they were.
	const ID = 'c3'.repeat(16), PIC = `![p.png](:/${ID})`;
	const TL = await page.evaluate(ID => {
		const host = document.createElement('div'); document.body.append(host);
		return Note4ALLEditor.mount(host, { body: '', L: {}, resUrl: id => '/res/' + id, onChange: () => {} }).then(api => {
			const v = api.core.view, out = [];
			for (const md of ['- [ ] a\n- [ ] b\n- [ ] c\n', '- [ ] a\n* [ ] b\n- [ ] c\n', 'Einkauf:\n- [ ] a\n- [ ] b\n', '- [x] a\n+ [ ] b\n']) {
				api.open(md);
				let pos = -1;
				v.state.doc.descendants((n, p) => { if (pos < 0 && n.type.name === 'paragraph' && n.textContent === 'b') pos = p + 1 + n.content.size; });
				v.dispatch(v.state.tr.setSelection(v.state.selection.constructor.near(v.state.doc.resolve(pos))));
				api.insertResources([{ id: ID, name: 'p.png', image: true }]);
				out.push({ md, got: api.getBody() });
			}
			return out;
		});
	}, ID);
	const tlOk = TL.filter(x => x.got === x.md.replace('b\n', 'b' + PIC + '\n'));
	check(`a picture in a tight checklist adds no blank line (${tlOk.length}/${TL.length})`, tlOk.length === TL.length && TL.length === 4,
		TL.filter(x => !tlOk.includes(x)).map(x => JSON.stringify(x.md) + ' -> ' + JSON.stringify(x.got)).join(' | '));
	// Empty lines at the end (Enter pressed a few times) and between blocks: never saved as `<br />` (which opens as a
	// protected HTML block next time); trailing ones are dropped, so an unedited note stays byte for byte (0.5 m2).
	const EMPTY = await page.evaluate(corpus => {
		const host = document.createElement('div'); document.body.append(host);
		return Note4ALLEditor.mount(host, { body: '', L: {}, resUrl: id => '/res/' + id, onChange: () => {} }).then(api => {
			const v = api.core.view, s = v.state.schema, P = () => s.nodes.paragraph.create();
			const tail = md => { api.open(md); v.dispatch(v.state.tr.insert(v.state.doc.content.size, [P(), P(), P()])); return api.getBody(); };
			const out = { corpus: 0, corpusOk: 0, bad: [] };
			for (const c of corpus) {
				if (api.open(c.md).markdownOnly) continue;
				out.corpus++;
				const b = tail(c.md);
				if (b === c.md) out.corpusOk++; else if (out.bad.length < 5) out.bad.push(c.cat + ' ' + JSON.stringify(b.slice(-40)));
			}
			// a new note: text, then Enter Enter Enter
			api.open('');
			v.dispatch(v.state.tr.insertText('Hallo', 1));
			v.dispatch(v.state.tr.insert(v.state.doc.content.size, [P(), P()]));
			out.fresh = api.getBody();
			out.freshRaw = api.open(out.fresh).raw;
			// only empty lines in a new note: nothing
			api.open(''); v.dispatch(v.state.tr.insert(v.state.doc.content.size, [P(), P()])); out.blank = api.getBody();
			// an empty paragraph between two unedited blocks, and one between two new ones
			api.open('Eins\n\nZwei\n'); v.dispatch(v.state.tr.insert(v.state.doc.child(0).nodeSize, P())); out.mid = api.getBody();
			api.open(''); v.dispatch(v.state.tr.insertText('A', 1)); v.dispatch(v.state.tr.insert(v.state.doc.content.size, [P(), s.nodes.paragraph.create(null, s.text('B'))]));
			out.mid2 = api.getBody();
			return out;
		});
	}, corpus);
	check(`empty lines: trailing empty paragraphs leave every note byte for byte (${EMPTY.corpusOk}/${EMPTY.corpus})`, EMPTY.corpus > 400 && EMPTY.corpusOk === EMPTY.corpus, EMPTY.bad.join(' | '));
	check('empty lines: a new note "Hallo" + Enter Enter is saved as "Hallo" (no <br />, opens without a protected block)',
		EMPTY.fresh === 'Hallo' && EMPTY.freshRaw === 0, JSON.stringify(EMPTY.fresh) + ' raw ' + EMPTY.freshRaw);
	check('empty lines: a new note of empty lines only stays empty', EMPTY.blank === '', JSON.stringify(EMPTY.blank));
	check('empty lines: an empty line between blocks is never <br />', EMPTY.mid === 'Eins\n\nZwei\n' && EMPTY.mid2 === 'A\n\nB',
		JSON.stringify(EMPTY.mid) + ' ' + JSON.stringify(EMPTY.mid2));

	// Typing (real key events): "[ ] " and "[x] " at the start of a line make a checklist item (0.5 m4); a link to
	// another note: "[[" opens the note search, the link dialog searches notes, an address of the online view pasted
	// or typed becomes Joplin's own note link (:/id) (0.5 M1).
	const NOTES = [{ id: 'a1'.repeat(16), title: 'Kickoff Nordlicht', path: 'Projekte' }, { id: 'b2'.repeat(16), title: 'Einkaufsliste', path: 'Privat' }];
	await page.evaluate(NOTES => {
		const host = document.createElement('div'); host.id = 'host2'; document.body.append(host);
		window.findCalls = 0;
		return Note4ALLEditor.mount(host, { body: '', L: { linkNotes: 'Notiz', noteSearch: 'Notiz suchen' }, resUrl: id => '/res/' + id, onChange: () => {},
			findNotes: async q => { window.findCalls++; return NOTES.filter(n => n.title.toLowerCase().includes(q.toLowerCase())); },
			noteTitle: async id => (NOTES.find(n => n.id === id) || {}).title || null,
		}).then(api => { window.api2 = api; });
	}, NOTES);
	const typed = async (md, keys) => {
		await page.evaluate(md => { api2.open(md); api2.focus(); const v = api2.core.view; v.dispatch(v.state.tr.setSelection(v.state.selection.constructor.atEnd(v.state.doc))); }, md);
		for (const k of keys) { if (k.startsWith('#')) await page.keyboard.press(k.slice(1)); else await page.keyboard.type(k, { delay: 5 }); await page.waitForTimeout(60); }
		await page.waitForTimeout(200);
		return page.evaluate(() => api2.getBody());
	};
	let b;
	check('typing "[ ] Aufgabe" at the start of a line makes an open checklist item', await typed('', ['[ ] Aufgabe']) === '- [ ] Aufgabe');
	check('typing "[x] Erledigt" makes a done checklist item', await typed('', ['[x] Erledigt']) === '- [x] Erledigt');
	check('typing "[ ] " in an existing note: the new line is a checklist item, the rest stays', await typed('Kopf\n', ['#Enter', '[ ] Neu']) === 'Kopf\n\n- [ ] Neu\n');
	b = await typed('', ['Wort [ ] mehr']);
	check('"[ ]" in the middle of a line stays text', b.replace(/\\\[/g, '[') === 'Wort [ ] mehr', JSON.stringify(b));
	const dlgOpen = () => page.evaluate(() => !!document.querySelector('#host2 .n4a-dlg'));
	b = await typed('', ['Siehe [[']);
	check('"[[" opens the note search (the dialog, focus in the search field)', await dlgOpen() && await page.evaluate(() => document.activeElement?.id === 'n4a-link-q'), b);
	await page.keyboard.type('kick', { delay: 5 }); await page.waitForTimeout(400);
	const opts = await page.$$eval('#host2 [role=option]', os => os.map(o => o.textContent));
	check('note search lists the matching notes with their notebook', opts.length === 1 && /Kickoff Nordlicht/.test(opts[0]) && /Projekte/.test(opts[0]), JSON.stringify(opts));
	await page.keyboard.press('Enter'); await page.waitForTimeout(200);
	b = await page.evaluate(() => api2.getBody());
	check('Enter inserts Joplin\'s note link [title](:/id) in place of "[["', b === `Siehe [Kickoff Nordlicht](:/${NOTES[0].id})` && !await dlgOpen(), JSON.stringify(b));
	b = await typed('', ['Text [[', '#Escape']);
	check('"[[" then Escape: the two brackets stay as typed', b.replace(/\\\[/g, '[') === 'Text [[' && !await dlgOpen(), JSON.stringify(b));
	b = await typed('', ['Text [[', 'Kick', '#Escape']);
	check('"[[Kick" then Escape: what was typed in the search stays in the text too', b.replace(/\\\[/g, '[') === 'Text [[Kick' && !await dlgOpen(), JSON.stringify(b));
	// Ctrl+K on a selected word: link it to a note found by the search
	await page.evaluate(() => { api2.open('Der Einkauf heute'); api2.focus(); const v = api2.core.view; v.dispatch(v.state.tr.setSelection(v.state.selection.constructor.create(v.state.doc, 5, 12))); });
	await page.keyboard.press('Control+k'); await page.waitForTimeout(200);
	const hasQ = await page.evaluate(() => !!document.querySelector('#host2 #n4a-link-q'));
	await page.locator('#host2 #n4a-link-q').fill('einkauf'); await page.waitForTimeout(400);
	await page.locator('#host2 [role=option]').first().click(); await page.waitForTimeout(200);
	b = await page.evaluate(() => api2.getBody());
	check('Ctrl+K has a note search; choosing a note links the selected words to it', hasQ && b === `Der [Einkauf](:/${NOTES[1].id}) heute`, JSON.stringify(b));
	// an address of the online view typed into the address field: a note link, not a web link
	const onlineUrl = id => base + '/index.php/apps/note4all/online/#note=' + id;
	await typed('', ['Mehr: ']);
	await page.keyboard.press('Control+k'); await page.waitForTimeout(200);
	await page.locator('#host2 #n4a-link-url').fill(onlineUrl(NOTES[0].id)); await page.locator('#host2 #n4a-link-text').fill('Kickoff');
	await page.keyboard.press('Enter'); await page.waitForTimeout(200);
	b = await page.evaluate(() => api2.getBody());
	check('an online-view address in the link dialog becomes the note link :/id', b === `Mehr: [Kickoff](:/${NOTES[0].id})`, JSON.stringify(b));
	// pasted as text
	const paste = async text => {
		await page.evaluate(text => { const dt = new DataTransfer(); dt.setData('text/plain', text); api2.core.view.dom.dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true })); }, text);
		await page.waitForTimeout(400);
		return page.evaluate(() => api2.getBody());
	};
	await typed('', ['Siehe ']);
	b = await paste(onlineUrl(NOTES[1].id));
	check('a pasted online-view address becomes [title](:/id)', b === `Siehe [Einkaufsliste](:/${NOTES[1].id})`, JSON.stringify(b));
	await typed('', ['Web ']);
	b = await paste('https://example.com/#note=' + NOTES[1].id);
	check('an address of another site stays as pasted', !b.includes(':/' + NOTES[1].id), JSON.stringify(b));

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
