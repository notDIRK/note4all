// Browser test of the note column of 0.6: notes open straight in the editor, no "Bearbeiten" button, the reading view by
// itself where editing is not possible (encrypted, conflict copy, editing off) and on request in "⋯" (B16, D-cab), no
// keyboard on a phone; the note head variant A (B22: relative time with the full date as tooltip, the notebook path as
// links, tags as chips); a note dragged from the list into the text becomes the link [title](:/id) where it is dropped,
// also in the Markdown field (B35). Headless Chromium via playwright-core, run by tests/online/check-note-browser.sh
// (its user 1, synthetic data of gen-note.py).
// env: PW, CHROME, NC, CONTAINER, DATA, MANIFEST, USER_1, PASS_1, OUT (screenshots). Passwords are never printed.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);
const NC = process.env.NC;
const C = process.env.CONTAINER;
const DATA = process.env.DATA;
const I = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '.';
const USER = process.env.USER_1;
const ONLINE = NC + '/index.php/apps/note4all/online/';
let fails = 0, n = 0, at = '';
const check = (name, ok, detail = '') => { n++; at = name; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const setting = k => { try { return occ('user:setting', USER, 'note4all', k).trim(); } catch { return ''; } }; // '' when not set
const disk = id => { try { return execFileSync('docker', ['exec', C, 'cat', `${DATA}/${USER}/files/Joplin/${id}.md`], { encoding: 'utf8' }); } catch { return ''; } };
const field = (s, k) => (new RegExp('^' + k + ': (.*)$', 'm').exec(s) || [])[1];
const sleep = ms => new Promise(r => setTimeout(r, ms));
const until = async (fn, ms = 10000) => { for (let t = 0; t < ms; t += 200) { if (await fn()) return true; await sleep(200); } return false; };

const KEYS = ['online_editor', 'online_view', 'online_open_edit', 'online_pwa_hint', 'online_autosave'];

(async () => {
	for (const k of KEYS) occ('user:setting', '--delete', USER, 'note4all', k);
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const errors = [], posts = [];
	const login = async (ctx) => {
		const page = await ctx.newPage();
		page.on('pageerror', e => errors.push(at + ': ' + String(e)));
		page.on('response', r => { if (r.request().method() === 'POST' && /\/online\/api\//.test(r.url())) posts.push(r.url().replace(/.*\/online\/api\//, '') + ' ' + r.status()); });
		page.on('console', m => { if (/Content.Security.Policy|Refused/i.test(m.text())) errors.push(at + ': ' + m.text()); });
		await page.goto(NC + '/index.php/login');
		await page.fill('#user', USER);
		await page.fill('#password', process.env['PASS_' + '1']);
		await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
		return page;
	};
	const ctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Europe/Berlin', viewport: { width: 1400, height: 850 } });
	const page = await login(ctx);
	const shot = async name => page.screenshot({ path: path.join(OUT, name) }).catch(() => {});
	const ready = async (p = page) => {
		await p.goto(ONLINE);
		await p.locator(`#tree button.go[data-folder="${I.P}"]`).waitFor({ timeout: 30000 });
		await p.locator(`#tree .node:has(button.go[data-folder="${I.P}"]) .tw[aria-expanded="false"]`).click({ timeout: 3000 }).catch(() => {});
		await p.locator(`#tree button.go[data-folder="${I.S}"]`).waitFor({ timeout: 10000 });
	};
	const goFolder = async (id, p = page) => {
		const got = p.waitForResponse(r => r.url().includes('/api/notes?') && r.url().includes(id), { timeout: 15000 }).catch(() => null);
		await p.locator(`#tree button.go[data-folder="${id}"]`).click();
		await got;
		await p.locator('#list .row[data-note]').first().waitFor({ timeout: 15000 });
	};
	const open = async (id, p = page) => p.locator(`#list .row[data-note="${id}"] button.go`).click();
	const editorUp = (p = page) => p.locator('#reader .edit #edit-title').waitFor({ timeout: 15000 }).then(() => true, () => false);
	const readUp = (p = page) => p.locator('#rmain > iframe').waitFor({ timeout: 15000 }).then(() => true, () => false);
	const menuItem = async (label, p = page) => {
		await p.locator('#more-btn').click();
		const it = p.locator('.cmenu [role=menuitem]', { hasText: label });
		const has = await it.count() > 0;
		if (has) await it.first().click(); else await p.keyboard.press('Escape');
		return has;
	};

	try {
		await ready();
		await goFolder(I.S);
		// ---- B16: open straight in the editor ----
		const before = disk(I.K);
		const p0 = posts.length;
		await open(I.K);
		check('(B16) a note opens straight in the editor (no click on "Bearbeiten")', await editorUp());
		check('(B16) there is no "Bearbeiten" button', await page.locator('#edit-note').count() === 0);
		await sleep(1500);
		check('(B16) only opening writes nothing (file byte-equal, no POST)', disk(I.K) === before && posts.length === p0, posts.slice(p0).join(', '));
		// leaving without a change (another note, then back) writes nothing either (critic L9)
		await page.locator('#n4a-pm').waitFor({ timeout: 15000 }).catch(() => {});
		await open(I.B); await editorUp(); await sleep(800);
		check('(B16) leaving an unchanged note for another writes nothing', disk(I.K) === before && !posts.slice(p0).some(x => x.includes('/save')), posts.slice(p0).join(', '));
		await open(I.K); await editorUp();
		await page.locator('#n4a-pm').waitFor({ timeout: 15000 }).catch(() => {});
		check('(B16) the editor has the focus on the computer', await page.evaluate(() => !!document.activeElement?.closest('#reader .edit')));
		check('(B16) with autosave on: no "Fertig" button', await page.locator('#edit-done').count() === 0);
		// updated on purpose (B31): open in Joplin and copy link on the ribbon's tab "Notiz" (and in "⋯"), history and "⋯" in the row
		check('(B16) in the editor: open in Joplin, copy link, history and "⋯" are there', await page.locator('#edit-wys [data-cmd="joplin"]').count() === 1
			&& await page.locator('#edit-wys [data-cmd="copylink"]').count() === 1 && await page.locator('#history-btn').count() === 1 && await page.locator('#more-btn').count() === 1);
		// ---- B22: note head A ----
		const metaE = page.locator('#reader #note-meta');
		check('(B22) editor: the note head line is there', await metaE.count() === 1);
		const when = page.locator('#note-meta #note-when');
		const wt = (await when.innerText().catch(() => '')).trim(), wTitle = await when.getAttribute('title').catch(() => '') || '';
		const kDay = new Date(I.kTime).toLocaleDateString('de-DE', { timeZone: 'Europe/Berlin', day: '2-digit', month: '2-digit', year: 'numeric' });
		check('(B22) relative time ("vor 3 Tagen"), the full date as tooltip', wt === 'vor 3 Tagen' && wTitle.includes(kDay), wt + ' | ' + wTitle + ' | ' + kDay);
		const crumbs = await page.$$eval('#note-meta #note-nb button.crumb', bs => bs.map(b => b.textContent));
		check('(B22) the notebook path as links: Projekte › Archiv', crumbs.join('›') === 'Projekte›Archiv', crumbs.join('›'));
		check('(B22) tags as chips in the head line', await page.locator('#note-meta .tag, #note-meta .chip', { hasText: 'wichtig' }).count() >= 1);
		check('(B22) the head line comes after the title field', await page.evaluate(() => { const t = document.getElementById('edit-title'), m = document.getElementById('note-meta');
			return !!(t && m && (t.compareDocumentPosition(m) & Node.DOCUMENT_POSITION_FOLLOWING)); }));
		await shot('note-editor.png');
		// ---- B35: drag a note from the list into the text ----
		const pm = page.locator('#reader .edit .ProseMirror');
		await pm.waitFor({ timeout: 15000 });
		const para = pm.locator('p', { hasText: 'Der Auftakt.' });
		const pb = await para.boundingBox();
		const savedB35 = page.waitForResponse(r => /\/api\/note\/[0-9a-f]{32}\/save/.test(r.url()) && r.request().method() === 'POST', { timeout: 20000 }).catch(() => null);
		await page.locator(`#list .row[data-note="${I.A}"]`).dragTo(pm, { targetPosition: { x: Math.round(pb.x - (await pm.boundingBox()).x + pb.width - 2), y: Math.round(pb.y - (await pm.boundingBox()).y + pb.height / 2) } });
		await savedB35;
		await sleep(800);
		const kBody = disk(I.K);
		check('(B35) dropped at the end of the first paragraph: [Alpha](:/id) there', kBody.includes(`Der Auftakt.[Alpha](:/${I.A})`) || kBody.includes(`Der Auftakt. [Alpha](:/${I.A})`), kBody.split('\n').slice(0, 4).join(' / '));
		check('(B35) the rest of the text stays', kBody.includes('Zweiter Absatz.') && field(kBody, 'id') === I.K);
		check('(B35) the drop did not move the note (still in Archiv)', field(disk(I.A), 'parent_id') === I.S);
		// a title with brackets: escaped in the link text
		const savedB = page.waitForResponse(r => /\/api\/note\/[0-9a-f]{32}\/save/.test(r.url()) && r.request().method() === 'POST', { timeout: 20000 }).catch(() => null);
		const p2 = pm.locator('p', { hasText: 'Zweiter Absatz.' }), b2 = await p2.boundingBox(), pmb = await pm.boundingBox();
		await page.locator(`#list .row[data-note="${I.B}"]`).dragTo(pm, { targetPosition: { x: Math.round(b2.x - pmb.x + 1), y: Math.round(b2.y - pmb.y + b2.height / 2) } });
		await savedB;
		await sleep(800);
		check('(B35) dropped at the start of the second paragraph, "[" "]" of the title escaped', disk(I.K).includes(`[Beta \\[x\\]](:/${I.B})Zweiter Absatz.`) || disk(I.K).includes(`[Beta \\[x\\]](:/${I.B}) Zweiter Absatz.`), disk(I.K).split('\n').slice(0, 4).join(' / '));
		// into the title field: nothing
		const t0 = await page.locator('#edit-title').inputValue();
		await page.locator(`#list .row[data-note="${I.A}"]`).dragTo(page.locator('#edit-title'));
		await sleep(300);
		check('(B35) a note dropped on the title field changes nothing', await page.locator('#edit-title').inputValue() === t0);
		// the Markdown field
		await page.locator('#reader .edit button', { hasText: 'Markdown' }).first().click();
		const ta = page.locator('#edit-body');
		await ta.waitFor({ state: 'visible', timeout: 5000 });
		await page.locator(`#list .row[data-note="${I.A}"]`).dragTo(ta, { targetPosition: { x: 5, y: 5 } });
		await sleep(300);
		const tv = await ta.inputValue();
		check('(B35) Markdown field: the link where it was dropped (start of the text)', tv.startsWith(`[Alpha](:/${I.A})`), tv.slice(0, 80));
		await page.locator('#reader .edit button', { hasText: 'Formatiert' }).first().click().catch(() => {});
		await sleep(1500);
		// ---- B16: "⋯ › Leseansicht" and back ----
		check('(B16) "⋯" has "Leseansicht"', await menuItem('Leseansicht'));
		check('(B16) "Leseansicht": the note in the reading view, no editor', await readUp() && await page.locator('#reader .edit').count() === 0);
		check('(B22) reading view: the note head line is there', await page.locator('#rmain #note-meta #note-when').count() === 1);
		await shot('note-read.png');
		check('(B16) "⋯" in the reading view: "Im Editor öffnen" leads back', await menuItem('Im Editor öffnen') && await editorUp());
		// crumb click: the notebook in the list
		await page.locator('#note-meta #note-nb button.crumb', { hasText: 'Projekte' }).click();
		check('(B22) a click on a notebook of the path shows it in the list', await until(() => page.evaluate(id => !!document.querySelector(`#tree .sel button.go[data-folder="${id}"], #tree button.go.sel[data-folder="${id}"], #tree [aria-current] button.go[data-folder="${id}"], #tree button.go[aria-current][data-folder="${id}"]`), I.P), 8000));
		await goFolder(I.S);
		// ---- B16: reading view by itself where editing is not possible ----
		await open(I.X);
		check('(B16) encrypted note: reading view by itself, reason shown', await page.locator('#edit-why').waitFor({ timeout: 10000 }).then(() => true, () => false)
			&& await page.locator('#reader .edit').count() === 0);
		await page.evaluate(id => { location.hash = '#note=' + id; }, I.C); // conflict copies are not in the notebook's list
		const why = await page.locator('#edit-why').waitFor({ timeout: 10000 }).then(() => page.locator('#edit-why').innerText(), () => '');
		check('(B16) conflict copy: reading view by itself, reason shown', why.length > 5 && await page.locator('#reader .edit').count() === 0 && await readUp(), why);
		// autosave off: "Speichern", no "Abbrechen"
		occ('user:setting', USER, 'note4all', 'online_autosave', 'off');
		await ready(); await goFolder(I.S); await open(I.A);
		check('(B16) autosave off: "Speichern", no "Fertig"/"Abbrechen"', await editorUp() && await page.locator('#edit-save').count() === 1
			&& await page.locator('#edit-done').count() === 0 && await page.locator('#edit-cancel').count() === 0);
		occ('user:setting', '--delete', USER, 'note4all', 'online_autosave');
		// editing off by the admin: reading view, no reason line needed
		occ('config:app:set', 'note4all', 'edit_enabled', '--value=no');
		for (let i = 0; i < 20; i++) { // the app config is cached for a moment: a real load each time
			await ready();
			if (await page.evaluate(() => document.querySelector('[data-edit]')?.dataset.edit) !== '1') break;
			await sleep(500);
		}
		await goFolder(I.S); await open(I.A);
		const offR = await readUp(), offE = await sleep(800).then(() => page.locator('#reader .edit').count());
		check('(B16) editing off: reading view, no editor', offR && offE === 0, 'frame ' + offR + ', editor ' + offE + ', data-edit ' + await page.evaluate(() => document.getElementById('n4a-online')?.dataset.edit ?? document.querySelector('[data-edit]')?.dataset.edit));
		await shot('note-editoff.png');
		occ('config:app:set', 'note4all', 'edit_enabled', '--value=yes');
		// ---- B16: phone: the editor, but no keyboard (no focus in a text field) ----
		const pctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Europe/Berlin', viewport: { width: 390, height: 800 }, isMobile: true, hasTouch: true });
		const ph = await login(pctx);
		await ready(ph); await goFolder(I.S, ph); await open(I.B, ph);
		check('(B16) phone: the note opens in the editor', await editorUp(ph));
		await sleep(1500);
		check('(B16) phone: no focus in the editor (no keyboard pops up)', await ph.evaluate(() => !document.activeElement?.closest('#reader .edit')
			&& !['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName) && !document.activeElement?.isContentEditable));
		await ph.screenshot({ path: path.join(OUT, 'note-phone.png') }).catch(() => {});
		await pctx.close();
		check('no page errors, no CSP reports', errors.length === 0, errors.join(' | '));
	} catch (e) {
		check('browser run (after: ' + at + ')', false, e.message.split('\n')[0]);
		await shot('note-error.png');
	}
	await browser.close();
	for (const k of KEYS) occ('user:setting', '--delete', USER, 'note4all', k);
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
