// Browser test of the formatted editor (0.5, W) in the online view, headless Chromium via playwright-core. Run by
// tests/online/check-edit.sh after check-edit-browser.js (same users; notes wys* and the PNG attachment of
// check-edit.py --gen; synthetic data only). Checks: loaded only when a note opens (in the editor, B16); unedited = nothing written; checkbox,
// toolbar, shortcuts, link dialog, image resize, Markdown switch (kept for the account), protected block "Quelle
// bearbeiten", pasted HTML, view settings (read + edit, never in the note), phone width, roles/labels, keyboard only,
// a note too large for it, no CSP violation. Every check of a saved note compares the file on disk with the original:
// outside the edited part byte for byte.
// env: PW, CHROME, NC, CONTAINER, DATA, MANIFEST, USER_1, PASS_1, OUT (screenshots). Passwords are never printed.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);
const NC = process.env.NC, C = process.env.CONTAINER, DATA = process.env.DATA;
const M = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '.';
const U = { user: process.env.USER_1, pass: process.env.PASS_1 };
const ONLINE = NC + '/index.php/apps/note4all/online/';
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + String(detail).slice(0, 400) : '')); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const disk = id => { try { return execFileSync('docker', ['exec', C, 'cat', `${DATA}/${U.user}/files/Joplin/${id}.md`], { encoding: 'utf8' }); } catch { return ''; } };
/** The note's text in a Joplin sync item: between the title and the properties. */
const bodyOf = raw => { const i = raw.lastIndexOf('\n\nid: '); const head = i < 0 ? raw : raw.slice(0, i); const j = head.indexOf('\n\n'); return j < 0 ? '' : head.slice(j + 2); };
const RID = M.res;
const RICH = `# Wochenplan\n\nMontag *Team* und **Kunde**, ==wichtig==, H~2~O, x^2^, ++neu++ und $E=mc^2$.\n\n`
	+ `* [ ] Angebot schreiben\n* [X] Rechnung prüfen\n* [ ] Termin\n\n| Tag | Ort |\n|---|---|\n| Mo | Büro |\n\n`
	+ `![pic](:/${RID})\n\n<img src=":/${RID}" width="80"/>\n\n\`\`\`mermaid\ngraph TD\n  A-->B\n\`\`\`\n\n`
	+ `Siehe Fußnote[^1].\n\n[^1]: Die Fußnote.\n\n`
	+ `Link: [https://example.com/sehr/lange/adresse/mit/vielen/teilen/und/tracking?utm_source=x&utm_medium=y](https://example.com/a)\n\nLetzte Zeile`;
const diffChars = (a, b) => { if (a.length !== b.length) return -1; let d = 0; for (let i = 0; i < a.length; i++) if (a[i] !== b[i]) d++; return d; };

async function login(ctx) {
	const page = await ctx.newPage();
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', U.user);
	await page.fill('#password', U.pass);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	return page;
}

(async () => {
	for (const k of ['online_editor', 'online_autosave', 'online_view']) occ('user:setting', '--delete', U.user, 'note4all', k);
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', viewport: { width: 1280, height: 900 } });
	const page = await login(ctx);
	const msgs = [], errors = [], requests = [], dialogs = [];
	page.on('console', m => msgs.push(m.type() + ' ' + m.text()));
	page.on('pageerror', e => errors.push(String(e)));
	page.on('request', r => requests.push(r.method() + ' ' + r.url()));
	page.on('dialog', d => { dialogs.push(d.message()); d.dismiss().catch(() => {}); });
	const pm = page.locator('#n4a-pm');
	// B16: "⋯ › Leseansicht" (from the editor) and "⋯ › Im Editor öffnen" (back)
	const menuItem = async (label, p = page) => {
		await p.locator('#more-btn').click();
		const it = p.locator('.cmenu [role=menuitem]', { hasText: label });
		const has = await it.count() > 0;
		if (has) await it.first().click(); else await p.keyboard.press('Escape');
		return has;
	};
	// updated on purpose (B16): a note opens straight in the editor (before: the reading view, then "Bearbeiten"); this
	// waits for a new editor of this note (not the one of the note before)
	const openNote = async id => {
		await page.evaluate(() => document.querySelector('#reader .edit')?.setAttribute('data-was', '1')).catch(() => {});
		// the same note in the reading view (after leave()): the same address changes nothing, back by "⋯ › Im Editor öffnen"
		if (await page.evaluate(i => location.hash === '#note=' + i && !document.querySelector('#reader .edit'), id)) await menuItem('Im Editor öffnen');
		else await page.goto(ONLINE + '#note=' + id);
		await page.waitForFunction(i => location.hash === '#note=' + i && !!document.querySelector('#reader .edit:not([data-was]) #edit-title'), id, { timeout: 30000 })
			.catch(e => { console.log('page errors:', errors.concat(msgs).slice(0, 5).join(' | ')); throw e; });
	};
	const edit = async id => {
		await openNote(id); // updated on purpose (B16): before, a click on "Bearbeiten" after opening
		await page.waitForFunction(() => !document.getElementById('edit-body')?.readOnly, null, { timeout: 20000 });
	};
	const posts = id => requests.filter(r => r.startsWith('POST ') && r.endsWith('/api/note/' + id));
	/** Waits until autosave has written the note (file changed from `from`), returns its text. */
	const saved = async (id, from, ms = 20000) => {
		const t0 = Date.now();
		for (;;) {
			const b = bodyOf(disk(id));
			if (b !== from && await page.evaluate(() => /Gespeichert/.test(document.getElementById('edit-dirty')?.textContent || ''))) return b;
			if (Date.now() - t0 > ms) return b;
			await page.waitForTimeout(400);
		}
	};
	const toEnd = async () => { await pm.click({ position: { x: 5, y: 5 } }); await page.keyboard.press('Control+End'); };
	// updated on purpose (B16): before, "Fertig" (gone); now "⋯ › Leseansicht" (autosave writes first)
	const leave = async () => { if (await page.locator('#reader .edit').count() && await menuItem('Leseansicht')) { await page.locator('#rmain > iframe').waitFor({ timeout: 15000 }).catch(() => {}); await page.waitForTimeout(300); } };

	// ---- A: loading, unedited, display ----
	check('setup: the rich note is on disk as generated', bodyOf(disk(M.wys)) === RICH, JSON.stringify(bodyOf(disk(M.wys)).slice(0, 80)));
	// updated on purpose (B16): before, "not loaded before Bearbeiten" / "Bearbeiten loads them"; now not loaded before a
	// note is opened, loaded once each when it opens in the editor
	await page.goto(ONLINE);
	await page.locator('#tree button.go').first().waitFor({ timeout: 60000 });
	await page.waitForTimeout(500);
	check('editor.js and editor.css are not loaded before a note is opened', !requests.some(r => /\/online\/editor\.(js|css)$/.test(r)));
	await openNote(M.wys);
	await pm.waitFor({ timeout: 20000 });
	check('opening a note loads editor.js and editor.css once each', requests.filter(r => r.endsWith('/online/editor.js')).length === 1 && requests.filter(r => r.endsWith('/online/editor.css')).length === 1);
	check('formatted mode is the default ("Formatiert" pressed, Markdown field hidden)', await page.locator('#edit-mode-wys').getAttribute('aria-pressed') === 'true'
		&& !(await page.locator('#edit-body').isVisible()) && await pm.isVisible());
	await page.waitForTimeout(1000);
	const disp = await page.evaluate(() => {
		const r = document.getElementById('n4a-pm');
		const imgs = [...r.querySelectorAll('.n4a-imgw img')];
		const lu = r.querySelector('.n4a-longurl');
		return { imgs: imgs.length, loaded: imgs.filter(i => i.complete && i.naturalWidth > 0).length, srcs: imgs.map(i => i.getAttribute('src')),
			longShort: !!lu && lu.scrollWidth > lu.clientWidth, h1: r.querySelector('h1')?.textContent, mark: r.querySelector('mark')?.textContent,
			sub: r.querySelector('sub')?.textContent, sup: r.querySelector('sup')?.textContent, ins: r.querySelector('ins')?.textContent,
			math: r.querySelector('.n4a-math')?.textContent, tasks: r.querySelectorAll('input.milkdown-task-checkbox').length,
			checked: [...r.querySelectorAll('input.milkdown-task-checkbox')].map(c => c.checked), prot: [...r.querySelectorAll('.n4a-prot')].map(p => p.dataset.why),
			table: !!r.querySelector('table td'), literal: /!\[|\]\(:\//.test(r.innerText) };
	});
	check('images of the note shown through the attachment address, loaded', disp.imgs === 2 && disp.loaded === 2 && disp.srcs.every(s => s.endsWith('/online/res/' + RID)), JSON.stringify(disp));
	check('no Markdown syntax of images/links visible', !disp.literal);
	check('Joplin formats shown: heading, ==mark==, ~sub~, ^sup^, ++ins++, $math$ as source, table', disp.h1 === 'Wochenplan' && disp.mark === 'wichtig' && disp.sub === '2'
		&& disp.sup === '2' && disp.ins === 'neu' && disp.math === 'E=mc^2' && disp.table, JSON.stringify(disp));
	check('tasks shown as checkboxes ([X] counts as checked)', disp.tasks === 3 && JSON.stringify(disp.checked) === '[false,true,false]', JSON.stringify(disp.checked));
	check('long link text shortened on screen', disp.longShort);
	check('Mermaid and the footnote are protected blocks (preview + "Quelle bearbeiten")', disp.prot.includes('mermaid') && disp.prot.filter(w => /context/.test(w)).length === 2
		&& await page.locator('.n4a-prot[data-why=mermaid] .n4a-prot-b').innerText() === 'Quelle bearbeiten', JSON.stringify(disp.prot));
	await page.screenshot({ path: path.join(OUT, 'wys-1-editor-desktop.png') });
	await page.waitForTimeout(3000);
	check('opened and not edited: nothing written, "Keine Änderungen"', posts(M.wys).length === 0 && bodyOf(disk(M.wys)) === RICH
		&& /Keine Änderungen/.test(await page.locator('#edit-dirty').innerText()));
	// roles and labels (screen readers)
	const a11y = await page.evaluate(() => {
		const r = document.getElementById('n4a-pm'), tb = document.querySelector('.n4a-tb[role=toolbar]');
		const bs = [...tb.querySelectorAll('button')];
		return { role: r.getAttribute('role'), multi: r.getAttribute('aria-multiline'), label: r.getAttribute('aria-label'), tb: tb?.getAttribute('aria-label'),
			unlabelled: bs.filter(b => !b.getAttribute('aria-label')).length, buttons: bs.length, pressed: bs.filter(b => b.hasAttribute('aria-pressed')).map(b => b.dataset.cmd),
			tabStops: bs.filter(b => b.tabIndex === 0).length, boxes: [...r.querySelectorAll('input.milkdown-task-checkbox')].map(c => c.getAttribute('aria-label')),
			prot: [...r.querySelectorAll('.n4a-prot')].every(p => p.getAttribute('role') === 'group' && p.getAttribute('aria-label')),
			mode: document.querySelector('.n4a-mode')?.getAttribute('role') + '/' + document.querySelector('.n4a-mode')?.getAttribute('aria-label') };
	});
	check('screen reader: text field role=textbox, multi-line, labelled', a11y.role === 'textbox' && a11y.multi === 'true' && a11y.label === 'Notiztext', JSON.stringify(a11y));
	check('screen reader: toolbar labelled, every button labelled, toggles with aria-pressed, one tab stop', a11y.tb === 'Formatierung' && a11y.unlabelled === 0
		&& a11y.buttons >= 15 && ['h1', 'bold', 'italic', 'mark', 'ul', 'task'].every(c => a11y.pressed.includes(c)) && a11y.tabStops === 1, JSON.stringify(a11y));
	check('screen reader: checkboxes named by their task, protected parts are labelled groups, mode switch a labelled group',
		JSON.stringify(a11y.boxes) === '["Angebot schreiben","Rechnung prüfen","Termin"]' && a11y.prot && a11y.mode === 'group/Editor', JSON.stringify(a11y));

	// ---- R: B28 icon set and B31 ribbon (mockup scenes 1, 8-11, 17, 18) ----
	const rb = page.locator('#edit-wys .n4a-rb');
	const rset = () => { try { return occ('user:setting', U.user, 'note4all', 'online_ribbon').trim(); } catch { return ''; } }; // none: the default
	const tabNames = async () => page.$$eval('#edit-wys .n4a-rb [role=tab]:not([hidden])', ts => ts.map(t => t.textContent.replace(/\s+/g, ' ').trim().replace(/ [A-Z0-9]$/, '')));
	const selTab = () => page.evaluate(() => document.querySelector('#edit-wys .n4a-rb [role=tab][aria-selected=true]')?.dataset.tab || '');
	const icons = await page.evaluate(() => {
		const bs = [...document.querySelectorAll('#edit-wys .n4a-rb button.n4a-b, .n4a-qa button')].filter(b => b.offsetParent);
		const bad = [];
		for (const b of bs) {
			const s = b.querySelector('svg'), r = b.getBoundingClientRect(), sr = s?.getBoundingClientRect();
			const own = [...b.childNodes].filter(n => n.nodeType === 3).map(n => n.textContent.trim()).join('');
			if (!s || s.getAttribute('viewBox') !== '0 0 24 24' || Math.round(sr.width) !== 24 || Math.round(sr.height) !== 24) bad.push(b.dataset.cmd + ':svg');
			else if (s.getAttribute('stroke') !== 'currentColor' || s.getAttribute('stroke-width') !== '2' || s.getAttribute('fill') !== 'none') bad.push(b.dataset.cmd + ':stroke');
			if (own) bad.push(b.dataset.cmd + ':glyph ' + own);
			if (!b.title || !b.getAttribute('aria-label')) bad.push(b.dataset.cmd + ':label');
			if (r.width < 32 || r.height < 32) bad.push(b.dataset.cmd + ':size ' + Math.round(r.width) + 'x' + Math.round(r.height));
		}
		const t = c => document.querySelector(`#edit-wys [data-cmd="${c}"], .n4a-qa [data-cmd="${c}"]`);
		const d = c => [...(t(c)?.querySelectorAll('svg path') || [])].map(p => p.getAttribute('d')).join(' ');
		return { n: bs.length, bad, bold: t('bold')?.title, indent: t('indent')?.title, outdent: t('outdent')?.title, undo: t('undo')?.title,
			io: d('indent') !== '' && d('indent') !== d('outdent'), aria: t('bold')?.getAttribute('aria-label') };
	});
	check('B28: every ribbon button an SVG icon (24 px, viewBox 24, stroke 2, currentColor), no glyph, title + aria-label, at least 32 px', icons.n >= 15 && icons.bad.length === 0, JSON.stringify(icons));
	check('B28: titles name the shortcut (Fett (Strg+B), Einzug vergrößern (Tab), Einzug verkleinern (Shift+Tab), Rückgängig (Strg+Z)); indent and outdent different icons',
		icons.bold === 'Fett (Strg+B)' && icons.indent === 'Einzug vergrößern (Tab)' && icons.outdent === 'Einzug verkleinern (Shift+Tab)' && icons.undo === 'Rückgängig (Strg+Z)' && icons.io && icons.aria === 'Fett (Strg+B)', JSON.stringify(icons));
	check('B31: ribbon with tabs Start · Einfügen · Ansicht · Notiz, Start selected, a labelled tablist', JSON.stringify(await tabNames()) === '["Start","Einfügen","Ansicht","Notiz"]'
		&& await selTab() === 'start' && await page.locator('#edit-wys .n4a-rb [role=tablist]').getAttribute('aria-label') === 'Menüband', JSON.stringify(await tabNames()));
	check('B31: simplified ribbon is the default (one row)', await rb.getAttribute('data-layout') === 'simple'
		&& await page.evaluate(() => { const p = document.querySelector('#edit-wys .n4a-rb [role=tabpanel]:not([hidden]) .n4a-tb'); return p && p.getBoundingClientRect().height <= 46; }));
	const qa = await page.evaluate(() => { const q = document.querySelector('#reader .head .n4a-qa'), s = document.getElementById('edit-dirty');
		return { cmds: q ? [...q.querySelectorAll('button')].map(b => b.dataset.cmd) : [], state: !!s?.closest('#reader .head') }; });
	check('B31: quick access in the note row: undo, redo and the save state', JSON.stringify(qa.cmds) === '["undo","redo"]' && qa.state, JSON.stringify(qa));
	const inPanel = (tab, cmds) => page.evaluate(([tab, cmds]) => { const p = document.querySelector(`#edit-wys .n4a-rb [role=tabpanel][data-tab="${tab}"]`);
		return !!p && !p.hidden && cmds.every(c => { const b = p.querySelector(`[data-cmd="${c}"]`); return b && b.offsetParent; }); }, [tab, cmds]);
	await page.locator('#edit-wys .n4a-rb [role=tab][data-tab="insert"]').click();
	check('B31: tab Einfügen: link, note link, attachment, table, rule, code block; the text keeps the focus', await selTab() === 'insert'
		&& await inPanel('insert', ['link', 'notelink', 'attach', 'table', 'hr', 'codeblock']) && await page.evaluate(() => document.activeElement?.id) === 'n4a-pm');
	await page.locator('#edit-wys .n4a-rb [role=tab][data-tab="view"]').click();
	check('B31: tab Ansicht: reading view, Markdown, view settings', await inPanel('view', ['read', 'markdown', 'viewset']));
	await page.locator('#edit-wys .n4a-rb [role=tab][data-tab="note"]').click();
	check('B31: tab Notiz: history, share, move, tags, open in Joplin, copy link, print, trash', await inPanel('note', ['history', 'share', 'move', 'tags', 'joplin', 'copylink', 'print', 'trash']));
	// the note's action buttons: in the ribbon and in "⋯", the row above the editor holds only icons (mockup)
	const row = await page.evaluate(() => ({ joplin: !!document.querySelector('#reader .head #open-joplin'), copy: !!document.querySelector('#reader .head #copy-link'),
		attach: !!document.querySelector('#reader .head #attach-btn'), more: !!document.querySelector('#reader .head #more-btn'), hist: !!document.querySelector('#reader .head #history-btn') }));
	check('B31: the row above the editor: history and "⋯", no buttons "In Joplin öffnen" / "Link kopieren" / "Anhang"', row.more && row.hist && !row.joplin && !row.copy && !row.attach, JSON.stringify(row));
	await page.locator('#more-btn').click();
	const mi = await page.$$eval('.cmenu [role=menuitem]', is => is.map(i => i.textContent.trim()));
	await page.keyboard.press('Escape');
	check('B31: "⋯" holds "In Joplin öffnen" and "Link kopieren"', mi.some(t => t.includes('In Joplin öffnen')) && mi.some(t => t.includes('Link kopieren')), JSON.stringify(mi));
	await page.locator('#edit-wys .n4a-rb [role=tab][data-tab="start"]').click();
	// keyboard: arrows move between the tabs
	await page.locator('#edit-wys .n4a-rb [role=tab][data-tab="start"]').focus();
	await page.keyboard.press('ArrowRight');
	check('B31: ArrowRight on a tab selects the next one', await selTab() === 'insert' && await page.evaluate(() => document.activeElement?.dataset.tab) === 'insert');
	await page.keyboard.press('ArrowLeft');
	// classic: several rows with named groups, kept for the account
	await page.locator('#edit-wys .n4a-rb [data-layout-set="classic"]').click();
	await page.waitForTimeout(800);
	const groups = await page.$$eval('#edit-wys .n4a-rb [role=tabpanel][data-tab="start"] .n4a-gl', ls => ls.filter(l => l.offsetParent).map(l => l.textContent));
	const classicH = await page.evaluate(() => Math.round(document.querySelector('#edit-wys .n4a-rb [role=tabpanel][data-tab="start"]').getBoundingClientRect().height));
	check('B31: classic ribbon: named groups Schriftart · Absatz · Listen, several rows', await rb.getAttribute('data-layout') === 'classic'
		&& JSON.stringify(groups) === '["Schriftart","Absatz","Listen"]' && classicH >= 70, JSON.stringify(groups) + ' ' + classicH);
	check('B31: the ribbon layout is kept for the account', rset() === 'classic');
	await page.screenshot({ path: path.join(OUT, 'wys-r-classic.png') });
	// collapse: the tabs stay, the commands hide; Ctrl+F1 pins it again
	const coll = page.locator('#edit-wys .n4a-rb button.n4a-coll');
	await coll.click();
	const collapsed = await page.evaluate(() => [...document.querySelectorAll('#edit-wys .n4a-rb [role=tabpanel]')].every(p => !p.offsetParent));
	check('B31: collapse button hides the commands, the tabs stay, aria-expanded false', collapsed && await coll.getAttribute('aria-expanded') === 'false' && (await tabNames()).length === 4);
	await page.waitForTimeout(800);
	check('B31: collapsed kept for the account', rset() === 'classic-collapsed');
	await pm.click({ position: { x: 5, y: 5 } });
	await page.keyboard.press('Control+F1');
	check('B31: Ctrl+F1 shows the commands again', await coll.getAttribute('aria-expanded') === 'true' && await page.locator('#edit-wys .n4a-rb [role=tabpanel][data-tab="start"]').isVisible());
	await page.waitForTimeout(800);
	check('B31: pinned again kept for the account', rset() === 'classic');
	await page.reload();
	await pm.waitFor({ timeout: 30000 });
	check('B31: after reloading: classic again', await page.locator('#edit-wys .n4a-rb').getAttribute('data-layout') === 'classic');
	await page.locator('#edit-wys .n4a-rb [data-layout-set="simple"]').click();
	await page.waitForTimeout(800);
	check('B31: back to simplified (the setting removed again)', await page.locator('#edit-wys .n4a-rb').getAttribute('data-layout') === 'simple'
		&& rset() === '');
	// key tips: Alt pressed and released alone shows them; a letter opens its tab; Escape hides them
	await pm.click({ position: { x: 5, y: 5 } });
	await page.keyboard.press('Alt');
	const tips = await page.$$eval('#edit-wys .n4a-rb.kt .n4a-tip', ts => ts.filter(t => t.offsetParent).map(t => t.textContent));
	check('B31: Alt shows key tips (tabs S E A N, numbers for the commands)', ['S', 'E', 'A', 'N', '1', '2'].every(k => tips.includes(k)), JSON.stringify(tips));
	await page.screenshot({ path: path.join(OUT, 'wys-r-keytips.png') });
	await page.keyboard.press('e');
	check('B31: key tip E opens Einfügen, tips stay for its commands', await selTab() === 'insert' && await page.locator('#edit-wys .n4a-rb.kt').count() === 1);
	await page.keyboard.press('Escape');
	check('B31: Escape hides the key tips, the text keeps the focus, nothing typed', await page.locator('#edit-wys .n4a-rb.kt').count() === 0
		&& await page.evaluate(() => document.activeElement?.id) === 'n4a-pm' && !(await pm.innerText()).includes('\ne\n'));
	await page.locator('#edit-wys .n4a-rb [role=tab][data-tab="start"]').click();
	await page.keyboard.press('Alt'); await page.keyboard.press('1');
	check('B31: key tip 1 runs the first command (Fett: on for the next text) and hides the tips', await page.locator('#edit-wys .n4a-rb.kt').count() === 0
		&& await page.locator('#edit-wys [data-cmd="bold"]').getAttribute('aria-pressed') === 'true');
	await page.keyboard.press('Control+b');
	// AltGr (Windows: Ctrl + AltRight; also Ctrl + left Alt) never shows key tips; Alt with another key neither
	const noTips = async () => await page.locator('#edit-wys .n4a-rb.kt').count() === 0;
	await page.evaluate(() => { const pm = document.getElementById('n4a-pm'); const ev = (t, o) => pm.dispatchEvent(new KeyboardEvent(t, { bubbles: true, cancelable: true, ...o }));
		ev('keydown', { key: 'Control', code: 'ControlLeft', ctrlKey: true }); ev('keydown', { key: 'AltGraph', code: 'AltRight', ctrlKey: true, altKey: true });
		ev('keyup', { key: 'AltGraph', code: 'AltRight', ctrlKey: true }); ev('keyup', { key: 'Control', code: 'ControlLeft' });
		ev('keydown', { key: 'Control', code: 'ControlLeft', ctrlKey: true }); ev('keydown', { key: 'Alt', code: 'AltLeft', ctrlKey: true, altKey: true });
		ev('keyup', { key: 'Alt', code: 'AltLeft', ctrlKey: true }); ev('keyup', { key: 'Control', code: 'ControlLeft' }); });
	const t1 = await noTips();
	await page.keyboard.down('Alt'); await page.keyboard.press('Shift'); await page.keyboard.up('Alt');
	check('B31: AltGr and Ctrl+left Alt show no key tips, Alt with another key neither', t1 && await noTips());
	await page.waitForTimeout(2500);
	check('R: the ribbon checks wrote nothing', posts(M.wys).length === 0 && bodyOf(disk(M.wys)) === RICH, String(posts(M.wys).length));
	// dark: the icons follow the text colour (currentColor)
	await page.emulateMedia({ colorScheme: 'dark' });
	const dark = await page.evaluate(() => { const b = document.querySelector('#edit-wys [data-cmd="bold"]'), s = b.querySelector('svg');
		return { b: getComputedStyle(b).color, s: getComputedStyle(s).color, bg: getComputedStyle(document.querySelector('#edit-wys .n4a-rb')).backgroundColor }; });
	await page.screenshot({ path: path.join(OUT, 'wys-r-dark.png') });
	await page.emulateMedia({ colorScheme: 'light' });
	const lum = c => { const m = c.match(/\d+/g).map(Number); return (m[0] * 299 + m[1] * 587 + m[2] * 114) / 1000; };
	check('B28: dark: icons in the text colour, light on dark', dark.b === dark.s && lum(dark.s) > 150, JSON.stringify(dark));

	// ---- B: a checkbox click changes exactly that one character ----
	await page.locator('#n4a-pm input.milkdown-task-checkbox').first().click();
	let body = await saved(M.wys, RICH);
	check('checkbox click: saved by autosave, exactly one character changed ([ ] -> [x]), [X] untouched', diffChars(body, RICH) === 1
		&& body.includes('* [x] Angebot schreiben') && body.includes('* [X] Rechnung prüfen'), JSON.stringify(body.slice(0, 160)));
	let base = body;

	// ---- C: toolbar ----
	// updated on purpose (B31): the commands are on the ribbon's tabs (undo/redo in the quick access): the tab first
	const tb = async cmd => {
		const b = page.locator(`#edit-wys .n4a-rb [data-cmd="${cmd}"], .n4a-qa [data-cmd="${cmd}"]`).first();
		if (!(await b.isVisible())) { const t = await b.evaluate(x => x.closest('[role=tabpanel]')?.dataset.tab); if (t) await page.locator(`#edit-wys .n4a-rb [role=tab][data-tab="${t}"]`).click(); }
		await b.click();
	};
	const line = async (text, cmd, select = true) => {
		await page.keyboard.press('Enter');
		await page.keyboard.type(text);
		if (select) await page.keyboard.press('Shift+Home');
		await tb(cmd);
		await page.keyboard.press('End');
	};
	await toEnd();
	await line('Kopf1', 'h1', false); await line('Kopf2', 'h2', false); await line('Kopf3', 'h3', false);
	await page.keyboard.press('Enter'); await page.keyboard.type('Absatz ');
	for (const [w, c] of [['fett', 'bold'], ['schraeg', 'italic'], ['unter', 'ins'], ['durch', 'strike'], ['gelb', 'mark'], ['kode', 'code']]) {
		await page.keyboard.type(w); for (let i = 0; i < w.length; i++) await page.keyboard.press('Shift+ArrowLeft');
		await tb(c); await page.keyboard.press('End'); if (c !== 'code') await tb(c); await page.keyboard.type(' '); // inline code does not extend past its end
	}
	await line('Zitat', 'quote', false); await page.keyboard.press('Enter'); await page.keyboard.press('Enter');
	await line('Punkt', 'ul', false); await page.keyboard.press('Enter'); await page.keyboard.press('Enter');
	await line('Nummer', 'ol', false); await page.keyboard.press('Enter'); await page.keyboard.press('Enter');
	await line('Aufgabe', 'task', false); await page.keyboard.press('Enter'); await page.keyboard.type('Unterpunkt'); await tb('indent');
	await page.keyboard.press('Enter'); await page.keyboard.press('Enter'); await page.keyboard.press('Enter');
	await page.keyboard.type('Vor der Linie'); await tb('hr'); await page.waitForTimeout(700); // undo below: its own step
	await page.keyboard.type('Tippfehler'); await tb('undo');
	const undone = !(await pm.innerText()).includes('Tippfehler');
	await tb('redo'); const redone = (await pm.innerText()).includes('Tippfehler'); await tb('undo');
	// link dialog (button): text selected -> address
	await page.keyboard.press('Enter'); await page.keyboard.type('Webseite'); await page.keyboard.press('Shift+Home');
	await tb('link');
	await page.locator('#n4a-link-url').fill('javascript:alert(1)'); await page.keyboard.press('Enter');
	const refused = await page.locator('#n4a-link-url').isVisible();
	for (let i = 0; i < 6; i++) await page.keyboard.press('Tab');
	const trapped = await page.evaluate(() => !!document.activeElement.closest('.n4a-dlg'));
	await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Shift+Tab');
	const trapped2 = await page.evaluate(() => !!document.activeElement.closest('.n4a-dlg'));
	await page.locator('#n4a-link-url').focus();
	await page.locator('#n4a-link-url').fill('https://example.org/'); await page.keyboard.press('Enter');
	await page.keyboard.press('End');
	// table: insert, add a row and a column, delete one column
	await page.keyboard.press('Enter'); await tb('table');
	await page.locator('.n4a-tb2 button[data-cmd="row+"]').waitFor({ timeout: 5000 }).catch(async e => {
		await page.screenshot({ path: path.join(OUT, 'wys-fail-table.png') });
		console.log('DEBUG', await page.evaluate(() => { const s = getSelection(); return [s.anchorNode?.parentElement?.outerHTML?.slice(0, 200), document.activeElement.outerHTML.slice(0, 80), document.querySelectorAll('#n4a-pm table').length]; }));
		throw e;
	});
	const ctxShown = await page.locator('.n4a-tb2').isVisible();
	await page.keyboard.type('Z1');
	await page.locator('.n4a-tb2 button[data-cmd="row+"]').click();
	await page.locator('.n4a-tb2 button[data-cmd="col+"]').click();
	await page.locator('.n4a-tb2 button[data-cmd="col+"]').click();
	await page.keyboard.press('Tab'); // next cell (column 2): that column is deleted
	await page.locator('.n4a-tb2 button[data-cmd="col-"]').click();
	const cells = await page.evaluate(() => { const t = [...document.querySelectorAll('#n4a-pm table')].pop(); return [t.rows.length, t.rows[0].cells.length]; });
	// updated on purpose (B31): the table commands are a contextual tab; the ribbon keeps its height, the text its place
	const ctxTop = await page.evaluate(() => document.querySelector('#edit-wys .n4a-rb').offsetHeight);
	await page.locator('#n4a-pm table').last().locator('tr').last().locator('td,th').last().click(); // the last cell
	await page.keyboard.press('Tab'); await page.keyboard.type('Neu'); // Tab there: a new row, the cursor in its first cell
	const tabRow = await page.evaluate(() => { const t = [...document.querySelectorAll('#n4a-pm table')].pop(); return [t.rows.length, t.rows[t.rows.length - 1].textContent]; });
	await page.keyboard.press('Control+End'); // leave the table: the text below does not move (the table toolbar keeps its place)
	await page.waitForTimeout(200);
	const ctxTop2 = await page.evaluate(() => document.querySelector('#edit-wys .n4a-rb').offsetHeight);
	await page.screenshot({ path: path.join(OUT, 'wys-2-toolbar-table.png') });
	body = await saved(M.wys, base);
	if (!body.includes('| Z1')) console.log('DEBUG table', JSON.stringify(body.slice(-400)));
	const want = ['# Kopf1', '## Kopf2', '### Kopf3', '**fett**', '*schraeg*', '++unter++', '~~durch~~', '==gelb==', '`kode`', '> Zitat', '- Punkt', '1. Nummer',
		'- [ ] Aufgabe', '  - [ ] Unterpunkt', 'Vor der Linie\n\n---', '[Webseite](https://example.org/)', '| Z1'];
	const missing = want.filter(w => !body.includes(w));
	check('toolbar: headings 1-3, bold, italic, underline, strike, mark, code, quote, lists, checklist, indent, rule, link, table written as Markdown', missing.length === 0,
		'missing ' + JSON.stringify(missing) + ' in ' + JSON.stringify(body.slice(base.length - 20)));
	check('toolbar: everything before the new text is unchanged byte for byte', body.startsWith(base + '\n\n'), JSON.stringify(body.slice(0, 120)));
	check('toolbar: undo and redo', undone && redone && !body.includes('Tippfehler'));
	check('link dialog: a javascript: address is refused', refused && !body.includes('javascript:'));
	check('link dialog: Tab and Shift+Tab stay inside the dialog', trapped && trapped2);
	check('table: own toolbar inside a table; row and column added, column deleted (4 rows, 4 columns)', ctxShown && cells[0] === 4 && cells[1] === 4, JSON.stringify(cells));
	check('table: Tab in the last cell adds a row (as in OneNote)', tabRow[0] === 5 && tabRow[1] === 'Neu', JSON.stringify(tabRow));
	check('table: leaving the table does not move the text (the table toolbar keeps its place)', ctxTop > 60 && ctxTop === ctxTop2, `${ctxTop} ${ctxTop2}`);
	await leave();

	// ---- D: shortcuts, AltGr, keyboard only ----
	await edit(M.wyskbd);
	await pm.waitFor({ timeout: 15000 });
	// keyboard only: from the title with Tab to the toolbar (one stop), arrows inside, Escape back to the text
	await page.locator('#edit-title').focus();
	let reached = '';
	for (let i = 0; i < 12 && !reached; i++) { await page.keyboard.press('Tab'); // updated on purpose (B31): 8 -> 12 (tabs, layout switch, collapse before it)
		 reached = await page.evaluate(() => document.activeElement.closest('.n4a-tb') ? document.activeElement.dataset.cmd : ''); }
	await page.keyboard.press('ArrowRight');
	const next = await page.evaluate(() => document.activeElement.dataset.cmd);
	await page.keyboard.press('Escape');
	const back = await page.evaluate(() => document.activeElement.id);
	// updated on purpose (B31): the first command is "Fett" (mockup order), the tabs are one stop before it
	check('keyboard only: Tab reaches the toolbar at its first button, ArrowRight moves, Escape goes back to the text', reached === 'bold' && next === 'italic' && back === 'n4a-pm', `${reached} ${next} ${back}`);
	await toEnd();
	const kbdBase = bodyOf(disk(M.wyskbd));
	await page.keyboard.press('Enter'); await page.keyboard.type('Zwischen'); await page.keyboard.press('Control+Alt+2');
	await page.keyboard.press('End'); await page.keyboard.press('Enter'); await page.keyboard.type('Erledigen'); await page.keyboard.press('Control+1');
	await page.keyboard.press('Enter'); await page.keyboard.type('Fertig'); await page.keyboard.press('Control+1'); // Enter after a task: a task again; Ctrl+1 checks it
	await page.keyboard.press('Enter'); await page.keyboard.press('Enter');
	for (const [w, k] of [['dick', 'Control+b'], ['kursiv', 'Control+i'], ['linie', 'Control+u'], ['hell', 'Control+Alt+h']]) {
		await page.keyboard.press(k); await page.keyboard.type(w); await page.keyboard.press(k); await page.keyboard.type(' ');
	}
	await page.keyboard.press('Enter'); await page.keyboard.type('Liste'); await page.keyboard.press('Control+.');
	await page.keyboard.press('Enter'); await page.keyboard.press('Enter'); await page.keyboard.type('Zahl');
	// German layout: "/" is Shift+7
	await page.evaluate(() => document.getElementById('n4a-pm').dispatchEvent(new KeyboardEvent('keydown', { key: '/', code: 'Digit7', ctrlKey: true, shiftKey: true, bubbles: true, cancelable: true })));
	await page.keyboard.press('Enter'); await page.keyboard.press('Enter'); await page.keyboard.type('Ziel'); await page.keyboard.press('Shift+Home');
	await page.keyboard.press('Control+k'); await page.locator('#n4a-link-url').waitFor({ timeout: 5000 });
	await page.keyboard.type('https://example.net/'); await page.keyboard.press('Enter'); await page.keyboard.press('End');
	// AltGr (Ctrl+Alt on Windows) types characters: never a shortcut
	await page.keyboard.press('Enter'); await page.keyboard.type('Fläche m');
	// as Windows sends it (B26 0.5.1, Dirk's test 26.12.): the AltGr key is Ctrl (left) + AltRight, the digit says "AltGraph"
	const winKeys = (alt, key, code) => page.evaluate(([alt, key, code]) => {
		const pm = document.getElementById('n4a-pm');
		const ev = (type, o) => pm.dispatchEvent(new KeyboardEvent(type, { bubbles: true, cancelable: true, ...o }));
		const mods = { ctrlKey: true, altKey: true, modifierAltGraph: true };
		ev('keydown', { key: 'Control', code: 'ControlLeft', ctrlKey: true });
		ev('keydown', { key: alt === 'AltRight' ? 'AltGraph' : 'Alt', code: alt, ...mods });
		ev('keydown', { key, code, ...mods });
		ev('keyup', { key, code, ...mods });
		ev('keyup', { key: alt === 'AltRight' ? 'AltGraph' : 'Alt', code: alt, ctrlKey: true });
		ev('keyup', { key: 'Control', code: 'ControlLeft' });
	}, [alt, key, code]);
	await winKeys('AltRight', '²', 'Digit2');
	// German Windows: the physical keys Ctrl + left Alt + 3 give "³" and also say "AltGraph": still heading 3
	await page.keyboard.press('Enter'); await page.keyboard.type('Drei');
	await winKeys('AltLeft', '³', 'Digit3');
	await page.keyboard.press('Enter'); await page.keyboard.type('Zwei');
	await winKeys('AltLeft', '²', 'Digit2');
	await page.keyboard.press('Enter'); await page.keyboard.type('Klammer ');
	await winKeys('AltRight', '{', 'Digit7');
	body = await saved(M.wyskbd, kbdBase);
	const wantK = ['## Zwischen', '- [ ] Erledigen', '- [x] Fertig', '**dick**', '*kursiv*', '++linie++', '==hell==', '- Liste', '1. Zahl', '[Ziel](https://example.net/)', 'Fläche m²', '### Drei', '## Zwei', 'Klammer {'];
	const missK = wantK.filter(w => !body.includes(w));
	check('shortcuts: Ctrl+Alt+2/3 (also as ³ on German Windows), Ctrl+1 (task, again = checked), Ctrl+B/I/U, Ctrl+Alt+H, Ctrl+., Ctrl+/ (also Shift+7), Ctrl+K; AltGr types ²', missK.length === 0 && body.startsWith(kbdBase + '\n\n'),
		'missing ' + JSON.stringify(missK) + ' in ' + JSON.stringify(body.slice(kbdBase.length)));
	await leave();

	// ---- E: image resize (handle), image size menu ----
	await edit(M.wysimg);
	await pm.waitFor({ timeout: 15000 });
	const img = page.locator('#n4a-pm .n4a-imgw img').first();
	await img.click();
	const handle = page.locator('#n4a-pm .n4a-imgw.sel .n4a-rh').first();
	await handle.waitFor({ timeout: 5000 });
	const hb = await handle.boundingBox(), ib = await img.boundingBox();
	await page.mouse.move(hb.x + hb.width / 2, hb.y + hb.height / 2); await page.mouse.down();
	await page.mouse.move(hb.x - 50, hb.y, { steps: 6 }); await page.mouse.up();
	await page.screenshot({ path: path.join(OUT, 'wys-3-image-resize.png') });
	body = await saved(M.wysimg, RICH);
	const m = new RegExp(`<img src=":/${RID}" alt="pic" width="(\\d+)"/>`).exec(body);
	check('image resize by handle: stored as Joplin\'s <img src=":/id" alt="…" width="N"/>, smaller, rest unchanged',
		!!m && Number(m[1]) < ib.width && Number(m[1]) > 40 && body.replace(m[0], `![pic](:/${RID})`) === RICH, JSON.stringify(body.slice(150, 330)));
	// the second image (HTML, width 80): size menu 100 %
	const before = body;
	await page.locator('#n4a-pm .n4a-imgw img').nth(1).click();
	await page.locator('.n4a-tb3 select').selectOption('100'); // updated on purpose (B31): the image size on the contextual tab "Bild"
	body = await saved(M.wysimg, before);
	const m2 = new RegExp(`<img src=":/${RID}" width="(\\d+)"/>`).exec(body);
	check('image size menu (keyboard reachable): width set, only that image changed', !!m2 && Number(m2[1]) > 300 && body.replace(m2[0], `<img src=":/${RID}" width="80"/>`) === before, JSON.stringify(body.slice(150, 400)));
	await leave();

	// ---- F: Markdown switch, kept for the account ----
	await edit(M.wysmd);
	await pm.waitFor({ timeout: 15000 });
	await page.locator('#edit-mode-md').click();
	const ta = page.locator('#edit-body');
	check('switch to Markdown: the text field shows the note byte for byte', await ta.isVisible() && await ta.inputValue() === RICH && !(await pm.isVisible()));
	await page.screenshot({ path: path.join(OUT, 'wys-4-markdown-mode.png') });
	await ta.focus(); await page.keyboard.press('Control+End'); await page.keyboard.type('\n\nAus Markdown');
	await page.locator('#edit-mode-wys').click();
	await pm.waitFor({ state: 'visible', timeout: 10000 });
	check('switch back: the formatted editor shows the change made in Markdown', (await pm.innerText()).includes('Aus Markdown'));
	body = await saved(M.wysmd, RICH);
	check('after switching twice: saved = original + the change only', body === RICH + '\n\nAus Markdown', JSON.stringify(body.slice(-60)));
	await page.locator('#edit-mode-md').click();
	await page.waitForTimeout(800);
	const pref = occ('user:setting', U.user, 'note4all', 'online_editor').trim();
	await leave();
	await edit(M.wysmd);
	check('the chosen mode is kept for the account (Markdown after reopening)', pref === 'markdown' && await page.locator('#edit-mode-md').getAttribute('aria-pressed') === 'true'
		&& await page.locator('#edit-body').isVisible(), pref);
	await page.locator('#edit-mode-wys').click();
	await pm.waitFor({ state: 'visible', timeout: 10000 });
	await leave();

	// ---- G: protected block: preview, "Quelle bearbeiten" ----
	await edit(M.wysprot);
	await pm.waitFor({ timeout: 15000 });
	const prot = page.locator('#n4a-pm .n4a-prot[data-why=mermaid]');
	check('protected Mermaid block: preview shows the diagram source, no grey Markdown box', (await prot.locator('.n4a-prot-p').innerText()).includes('A-->B'));
	await prot.locator('.n4a-prot-b').click();
	const src = prot.locator('textarea');
	await src.waitFor({ timeout: 5000 });
	await page.screenshot({ path: path.join(OUT, 'wys-5-edit-source.png') });
	check('"Quelle bearbeiten": the text field holds the block\'s Markdown', await src.inputValue() === '```mermaid\ngraph TD\n  A-->B\n```');
	await src.fill('```mermaid\ngraph TD\n  A-->B\n  B-->C\n```');
	await src.press('Escape'); // Escape leaves the field and keeps what was typed
	const gone = await src.count() === 0 || !(await src.isVisible());
	body = await saved(M.wysprot, RICH);
	check('"Quelle bearbeiten": Escape closes the field and keeps the text', gone);
	check('"Quelle bearbeiten": only that block changed, exactly as typed', body === RICH.replace('  A-->B\n```', '  A-->B\n  B-->C\n```'), JSON.stringify(body.slice(200, 330)));
	await leave();

	// ---- G2: a protected formula block shows its label "Formel", not the "$" marks of inline math ----
	await edit(M.wysmath);
	await pm.waitFor({ timeout: 15000 });
	const fm = page.locator('#n4a-pm .n4a-prot[data-why=math] .n4a-prot-p pre.n4a-math');
	await fm.waitFor({ timeout: 10000 }).catch(() => {});
	const marks = await fm.evaluate(e => [getComputedStyle(e, '::before').content, getComputedStyle(e, '::after').content]).catch(() => []);
	check('protected formula: label "Formel" above, no "$" before or after the source', marks[0] === '"Formel"' && !/\$/.test(marks[1] || '') && (await fm.innerText()) === 'B = h \\times r', JSON.stringify(marks));
	await leave();

	// ---- H: pasted HTML ----
	await edit(M.wyspaste);
	await pm.waitFor({ timeout: 15000 });
	await toEnd(); await page.keyboard.press('Enter');
	await page.evaluate(rid => {
		const dt = new DataTransfer();
		dt.setData('text/html', '<p><a href="javascript:alert(6)"><img src=":/' + rid + '" alt="i"></a> <a href=":/' + rid + 'x\njavascript:alert(7)">n</a> vorher <a href="javascript:alert(1)">böse</a> <img src="https://tracker.invalid/p.gif" alt="Pixel" onerror="alert(2)">'
			+ ' <span data-type="html" data-value="<script>alert(3)</script>">h</span> <a href="https://ok.example/">gut</a>'
			+ ' <pre class="n4a-raw">&lt;iframe src=x&gt;</pre> <b onclick="alert(4)">laut</b></p><script>alert(5)</script>');
		dt.setData('text/plain', 'vorher böse gut');
		document.getElementById('n4a-pm').dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
	}, RID);
	body = await saved(M.wyspaste, RICH);
	const tail = body.slice(RICH.length);
	const unfenced = tail.replace(/```[\s\S]*?```/g, '');
	check('pasted HTML: text and safe links kept; no javascript:, script, event handler, external image, raw HTML in the note (only as escaped text or code)',
		body.startsWith(RICH + '\n\n') && /böse/.test(tail) && tail.includes('[gut](https://ok.example/)') && tail.includes('**laut**')
		&& !/javascript:|(?<!\\)<script|(?<!\\)<\/script|onerror|onclick|tracker\.invalid|<img|<iframe/i.test(unfenced)
		&& dialogs.length === 0, JSON.stringify(tail));
	await leave();

	// ---- I: view settings (read and edit; never in the note) ----
	await openNote(M.wysview);
	await menuItem('Leseansicht'); // updated on purpose (B16): the reading view first (before: it came by itself)
	await page.locator('#rmain > iframe').waitFor({ timeout: 15000 });
	await page.locator('#view-btn').click();
	await page.locator('#view-dlg').waitFor({ timeout: 5000 });
	// The first save is held back 2 s (a slow request): it must not land after the later ones and undo them.
	let held = false;
	await page.route('**/api/prefs', async r => {
		if (!held && /"view"/.test(r.request().postData() || '')) { held = true; await new Promise(res => setTimeout(res, 2000)); }
		await r.continue();
	});
	await page.locator('#view-fs-xl').check(); await page.locator('#view-lh-l').check(); await page.locator('#view-ff-serif').check(); await page.locator('#view-w-narrow').check();
	await page.waitForTimeout(600);
	await page.screenshot({ path: path.join(OUT, 'wys-6-view-settings.png') });
	const rv = await page.evaluate(() => { const b = document.querySelector('#reader iframe').contentDocument.body, s = getComputedStyle(b); return [s.fontSize, s.lineHeight, s.fontFamily, s.maxWidth]; });
	await page.keyboard.press('Escape');
	let stored = '';
	// (Until all four changes are stored, at most 15 s; then 3 s more: a late save would show up there.)
	const viewStored = () => { try { return occ('user:setting', U.user, 'note4all', 'online_view').trim(); } catch { return ''; } }; // (none yet: occ fails)
	for (let t = 0; t < 60; t++) { stored = viewStored(); if (/narrow/.test(stored) && /serif/.test(stored)) break; await page.waitForTimeout(250); }
	await page.waitForTimeout(3000);
	stored = viewStored();
	await page.unroute('**/api/prefs');
	check('view settings: applied to the read view (font size, line spacing, serif, narrow)', rv[0] === '20px' && rv[1] === '37px' && /Georgia|serif/.test(rv[2]) && rv[3] !== 'none', JSON.stringify(rv));
	check('view settings: kept for the account', JSON.stringify(JSON.parse(stored)) === JSON.stringify({ lh: 'l', fs: 'xl', ff: 'serif', w: 'narrow' }), stored);
	await menuItem('Im Editor öffnen'); // updated on purpose (B16): before, "Bearbeiten"
	await pm.waitFor({ timeout: 15000 });
	const ev = await page.evaluate(() => { const s = getComputedStyle(document.getElementById('n4a-pm')); return [s.fontSize, s.lineHeight, s.fontFamily]; });
	check('view settings: applied to the editor', ev[0] === '20px' && ev[1] === '37px' && /Georgia|serif/.test(ev[2]), JSON.stringify(ev));
	await page.screenshot({ path: path.join(OUT, 'wys-7-editor-view-settings.png') });
	await page.waitForTimeout(3000);
	check('view settings: the note file is not touched', bodyOf(disk(M.wysview)) === RICH && posts(M.wysview).length === 0);
	await leave();
	occ('user:setting', '--delete', U.user, 'note4all', 'online_view');

	// ---- K: a note too large for the formatted editor ----
	await edit(M.wysbig);
	await page.locator('#edit-body').waitFor({ state: 'visible', timeout: 20000 });
	check('a very large note opens in the Markdown mode with a notice', /zu groß für den formatierten Editor/.test(await page.locator('#edit-wys-note').innerText()) && !(await pm.isVisible()));
	await leave();

	// ---- J: phone ----
	const pc = await browser.newContext({ locale: 'de-DE', viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
	const pp = await login(pc);
	const perr = [];
	pp.on('console', m => { if (/Content.Security.Policy|Refused/i.test(m.text())) perr.push(m.text()); });
	await pp.goto(ONLINE + '#note=' + M.wysphone);
	await pp.locator('#n4a-pm').waitFor({ timeout: 30000 }); // updated on purpose (B16): before, a tap on "Bearbeiten" first
	await pp.waitForTimeout(500);
	const ph = await pp.evaluate(() => {
		const tb = document.querySelector('.n4a-tb'), bs = [...tb.querySelectorAll('button')].filter(b => b.offsetParent);
		const r = tb.getBoundingClientRect(), hid = bs.filter(b => { const q = b.getBoundingClientRect(); return q.left < r.left - 1 || q.right > r.right + 1; }).map(b => b.dataset.cmd);
		const box = document.querySelector('#n4a-pm input.milkdown-task-checkbox').getBoundingClientRect();
		const over = (a, b) => { const x = a.getBoundingClientRect(), y = b.getBoundingClientRect(); return x.width && y.width && x.left < y.right && y.left < x.right && x.top < y.bottom && y.top < x.bottom; };
		// updated on purpose (B16): before, "Fertig" must not cover the status; "Fertig" is gone: no button of the bar may
		const st = document.getElementById('edit-dirty'), bar = [...document.querySelectorAll('#reader .edit .bar button')].filter(b => b.offsetParent);
		return { pageOverflow: document.documentElement.scrollWidth > innerWidth + 1, hidden: hid, rows: Math.round(r.height),
			minH: Math.min(...bs.map(b => b.getBoundingClientRect().height)), minW: Math.min(...bs.map(b => b.getBoundingClientRect().width)),
			box: Math.round(Math.min(box.width, box.height)), statusShown: !!st && st.getBoundingClientRect().width > 0 && st.getBoundingClientRect().right <= innerWidth + 1,
			barOverStatus: bar.filter(b => over(st, b)).map(b => b.id || b.className) };
	});
	// 0.5 M4: one row that scrolls sideways inside the toolbar (the page itself never scrolls sideways)
	check('phone: no sideways scrolling of the page; the toolbar one row that scrolls; buttons at least 44 px', !ph.pageOverflow && ph.rows <= 60 && ph.minH >= 44 && ph.minW >= 44, JSON.stringify(ph));
	check('phone: task checkboxes at least 24 px; no button of the bar covers the save status', ph.box >= 24 && ph.statusShown && ph.barOverStatus.length === 0, JSON.stringify(ph));
	await pp.locator('#n4a-pm input.milkdown-task-checkbox').nth(2).tap();
	const pbody = await (async () => { const t0 = Date.now(); for (;;) { const b = bodyOf(disk(M.wysphone)); if (b !== RICH || Date.now() - t0 > 20000) return b; await pp.waitForTimeout(400); } })();
	check('phone: tapping a checkbox saves exactly that one character', diffChars(pbody, RICH) === 1 && pbody.includes('* [x] Termin'));
	await pp.screenshot({ path: path.join(OUT, 'wys-8-phone.png') });
	await pp.locator('#n4a-pm table td').first().tap(); await pp.waitForTimeout(300);
	await pp.screenshot({ path: path.join(OUT, 'wys-9-phone-table.png') });
	// 0.6 (B31 critic): with the cursor in a table (contextual tab "Tabelle") the text stays inside the editor's frame:
	// nothing of it below or beside the frame, over the hints that follow
	const tf = await pp.evaluate(() => {
		const R = e => { const r = e?.getBoundingClientRect(); return r ? { l: Math.round(r.left), r: Math.round(r.right), t: Math.round(r.top), b: Math.round(r.bottom) } : null; };
		const fr = document.querySelector('.n4a-wys'), pm = document.getElementById('n4a-pm'), tb = pm?.querySelector('table');
		const after = fr?.nextElementSibling && !fr.nextElementSibling.hidden ? fr.nextElementSibling : null;
		const out = [...document.querySelectorAll('.n4a-wys *')].filter(e => { const r = e.getBoundingClientRect(), f = fr.getBoundingClientRect(); return r.width && r.height && getComputedStyle(e).visibility !== 'hidden' && !e.closest('.n4a-tabs,.n4a-tb,.n4a-res') && (r.bottom > f.bottom + 1 || r.right > f.right + 1 || r.left < f.left - 1) && !(e.closest('[style*="overflow"]')); })
			.slice(0, 4).map(e => e.tagName + '.' + [...e.classList].join('.') + JSON.stringify(R(e)));
		return { frame: R(fr), pm: R(pm), table: R(tb), after: after ? after.className + JSON.stringify(R(after)) : null, out, vw: innerWidth };
	});
	check('phone: a table with the cursor in it stays inside the editor frame (nothing below or beside it)', !!tf.frame && !!tf.table && tf.out.length === 0
		&& tf.pm.b <= tf.frame.b + 1 && tf.table.r <= tf.frame.r + 1, JSON.stringify(tf));
	check('phone: no CSP violation', perr.length === 0, perr.slice(0, 2).join(' | '));
	await pc.close();

	const csp = msgs.filter(x => /Content.Security.Policy|Refused/i.test(x));
	check('no CSP violation and no script error on the online page with the formatted editor', csp.length === 0 && errors.length === 0, csp.concat(errors).slice(0, 3).join(' | '));
	await browser.close();
	for (const k of ['online_editor', 'online_view']) occ('user:setting', '--delete', U.user, 'note4all', k);
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
