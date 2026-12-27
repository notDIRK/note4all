// Browser test of the 0.5 usability fixes (the OneNote comparison): links to notes from the editor ("[[", Ctrl+K), title →
// text, notes open in the editor (B16; the switch "Notizen direkt im Editor öffnen" is gone), the phone (one-time home screen message, "⋯", toolbar in one row), page shortcuts
// and the overview "?", arrow keys in the columns, the trash date, Delete with its default button, names of pasted
// pictures, rename first / F2 / double click, fresh list and counts. Headless Chromium via playwright-core, run by
// tests/online/check-ux-browser.sh (its user 1, synthetic data of gen-ux.py).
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

(async () => {
	for (const k of ['online_editor', 'online_view', 'online_open_edit', 'online_pwa_hint', 'online_theme']) occ('user:setting', '--delete', USER, 'note4all', k);
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Europe/Berlin', viewport: { width: 1400, height: 850 } });
	const page = await ctx.newPage();
	const errors = [];
	page.on('pageerror', e => errors.push(at + ': ' + String(e)));
	const posts = [];
	page.on('response', async r => { if (r.request().method() === 'POST' && /\/online\/api\//.test(r.url())) posts.push(r.url().replace(/.*\/online\/api\//, '') + ' ' + r.status() + ' ' + (r.request().postData() || '').slice(0, 120) + ' -> ' + (await r.text().catch(() => '')).slice(0, 120)); });
	page.on('console', m => { if (/Content.Security.Policy|Refused/i.test(m.text())) errors.push(at + ': ' + m.text() + ' @ ' + (m.location()?.url || '')); });
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', USER);
	await page.fill('#password', process.env['PASS_' + '1']);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const shot = async name => page.screenshot({ path: path.join(OUT, name) }).catch(() => {});
	const ready = async (hash = '') => {
		await page.goto(ONLINE + hash);
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).waitFor({ timeout: 30000 });
	};
	const goFolder = async id => {
		const got = page.waitForResponse(r => r.url().includes('/api/notes?') && r.url().includes(id), { timeout: 15000 }).catch(() => null);
		await page.locator(`#tree button.go[data-folder="${id}"]`).click();
		await got;
		await page.waitForFunction(() => !!document.querySelector('#notes-count'), null, { timeout: 15000 });
		await sleep(200);
	};
	const listIds = () => page.$$eval('#list .row[data-note]', rs => rs.map(r => r.dataset.note));
	const unlinkedCount = () => page.locator('#tree button.go[data-view="unlinked"] .cnt').innerText().then(Number, () => NaN);
	const focusId = () => page.evaluate(() => document.activeElement?.id || document.activeElement?.closest('[id]')?.id || '');
	// B16: "⋯ › Leseansicht" leaves the editor (autosave writes first); it replaces "Fertig" in the steps below
	const menuItem = async (label, p = page) => {
		await p.locator('#more-btn').click();
		const it = p.locator('.cmenu [role=menuitem]', { hasText: label });
		const has = await it.count() > 0;
		if (has) await it.first().click(); else await p.keyboard.press('Escape');
		return has;
	};

	try {
		// ---- M6: page shortcuts, the overview "?", arrow keys ----
		await ready();
		// B29 (0.5.1, Dirk 26.12.): the browser tab shows the Note4ALL icon
		const favHref = await page.evaluate(() => document.querySelector('link[rel~="icon"]')?.href || '');
		const fav = favHref ? await page.request.get(favHref).then(r => r.status() + ' ' + r.headers()['content-type'], e => 'ERR ' + e.message) : 'no link';
		check('(B29) the tab has the Note4ALL icon (link rel=icon, a PNG that loads)', /^200 image\/png/.test(fav), fav);
		await page.locator('body').click({ position: { x: 700, y: 5 } }).catch(() => {});
		await page.evaluate(() => document.activeElement?.blur());
		await page.keyboard.press('/');
		check('(M6) "/" puts the focus into the search', await focusId() === 'q');
		await page.keyboard.type('Alpha');
		check('(M6) typing in the search is not taken as a shortcut', await page.locator('#q').inputValue() === 'Alpha');
		await page.locator('#q').fill('');
		await page.evaluate(() => document.activeElement?.blur());
		await page.keyboard.press('Control+e');
		check('(M6) Ctrl+E puts the focus into the search', await focusId() === 'q');
		await page.evaluate(() => document.activeElement?.blur());
		await page.keyboard.press('Shift+?');
		const kd = page.locator('#keys-dlg');
		await kd.waitFor({ timeout: 5000 }).catch(() => {});
		const kt = await kd.innerText().catch(() => '');
		const emptyKeys = await kd.locator('kbd').evaluateAll(ks => ks.filter(k => !k.textContent.trim()).length).catch(() => -1);
		check('(M6) the overview has no empty key boxes', emptyKeys === 0, String(emptyKeys));
		check('(M6) "?" opens the overview of all shortcuts (page and editor)', /Tastenkürzel/.test(kt) && /Strg\+Alt\+N/.test(kt) && /Neue Notiz/.test(kt) && /\[\[/.test(kt) && /Strg\+K/.test(kt), kt.slice(0, 300));
		await shot('ux-keys.png');
		await page.keyboard.press('Escape');
		check('(M6) Escape closes it', await kd.count() === 0);
		await page.locator('#keys-btn').click();
		check('(M6) the overview also from the button in the head', await kd.waitFor({ timeout: 5000 }).then(() => true, () => false));
		await page.keyboard.press('Escape');
		await page.goto(ONLINE + '#note=' + I.K);
		// the note opens in the editor (B16): its help box only once the editor is drawn (before, column 3 was redrawn under the click)
		await page.locator('#edit-title').waitFor({ timeout: 15000 }).catch(() => {});
		await page.locator('#reader .hlp').first().click().catch(() => {});
		const hk = page.locator('#help-keys');
		check('(M6) and from every help box', await hk.waitFor({ timeout: 5000 }).then(() => true, () => false));
		await hk.click().catch(() => {});
		check('(M6) the link in the help box opens it', await kd.waitFor({ timeout: 5000 }).then(() => true, () => false));
		await page.keyboard.press('Escape');
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).focus();
		await page.keyboard.press('ArrowDown');
		const next = await page.evaluate(() => document.activeElement?.closest('#tree') ? document.activeElement.textContent : '');
		check('(M6) ↓ in the notebook column: the next entry', next !== '' && !/Projekte/.test(next), next);
		await page.keyboard.press('ArrowUp');
		check('(M6) ↑: back', await page.evaluate(p => document.activeElement?.dataset.folder === p, I.P));
		await page.keyboard.press('ArrowRight');
		check('(M6) →: opens the notebook with sub-notebooks', await until(() => page.locator(`#tree button.go[data-folder="${I.S}"]`).isVisible().catch(() => false), 5000));
		await goFolder(I.P);
		await page.locator('#list .row[data-note] button.go').first().focus();
		await page.keyboard.press('ArrowDown');
		check('(M6) ↓ in the list: the next note', await page.evaluate(() => document.activeElement?.closest('.row')?.dataset.note || '') === (await listIds())[1]);

		// ---- m6: rename first, F2, double click ----
		await page.locator(`#tree button.go[data-folder="${I.Q}"]`).click({ button: 'right' });
		const first = (await page.locator('.cmenu button').allInnerTexts())[0] || '';
		check('(m6) the notebook menu starts with "Umbenennen …"', /^Umbenennen/.test(first.trim()), first);
		await page.keyboard.press('Escape');
		await page.locator(`#tree button.go[data-folder="${I.Q}"]`).focus();
		await page.keyboard.press('F2');
		check('(m6) F2 on a notebook: rename', await page.locator('#rn-name').waitFor({ timeout: 5000 }).then(() => true, () => false));
		await page.keyboard.press('Escape');
		await page.locator(`#tree button.go[data-folder="${I.Q}"]`).dblclick();
		check('(m6) double click on a notebook: rename', await page.locator('#rn-name').waitFor({ timeout: 5000 }).then(() => true, () => false));
		await page.keyboard.press('Escape');

		// ---- m1: the trash by the date of deleting ----
		await page.locator('#tree button.go[data-view="trash"]').click();
		const tr = page.locator('#list', { hasText: 'Alter Entwurf' });
		await tr.waitFor({ timeout: 15000 }).catch(() => {});
		const ttext = await page.locator('#list').innerText().catch(() => '');
		check('(m1) the trash names the day it was deleted (11.12.), not the last edit (2.12.)', /11\.12\.2026|11\. Dez/.test(ttext) && !/0?2\.12\.2026|2\. Dez/.test(ttext), ttext.slice(0, 300));

		// ---- M1 + M2: a new note (Ctrl+Alt+N), Enter in the title, "[[" links a note ----
		await goFolder(I.P);
		const before = await unlinkedCount();
		await page.evaluate(() => document.activeElement?.blur());
		await page.keyboard.press('Control+Alt+n');
		await page.locator('#edit-title').waitFor({ timeout: 15000 });
		check('(M6) Ctrl+Alt+N: a new note, the title has the focus', await focusId() === 'edit-title');
		await page.keyboard.type('Verweis-Test');
		await page.locator('#n4a-pm').waitFor({ timeout: 20000 });
		await page.keyboard.press('Enter');
		check('(M2) Enter in the title: on to the text', await page.evaluate(() => !!document.activeElement?.closest('#n4a-pm')));
		await page.keyboard.type('Siehe ');
		await page.keyboard.type('[[');
		const q = page.locator('#n4a-link-q');
		check('(M1) "[[" opens the note search', await q.waitFor({ timeout: 5000 }).then(() => true, () => false));
		await page.keyboard.type('Lose');
		const opt = page.locator('#n4a-link-res [role=option]', { hasText: 'Lose Notiz' });
		check('(M1) it finds the note by its title, with its notebook', await opt.waitFor({ timeout: 8000 }).then(() => true, () => false)
			&& /Privat/.test(await opt.innerText()), await page.locator('#n4a-link-res').innerText().catch(() => ''));
		await shot('ux-link-search.png');
		await page.keyboard.press('Enter');
		await sleep(300);
		const inEd = await page.locator('#n4a-pm').innerHTML().catch(() => '');
		check('(M1) Enter picks it: a link with the title in the text', /<a [^>]*>Lose Notiz<\/a>/.test(inEd), inEd.slice(0, 300));
		await menuItem('Leseansicht'); // updated on purpose (B16): before, "Fertig" (gone)
		const saved = await until(async () => {
			const id = await page.evaluate(() => (/#note=([0-9a-f]{32})/.exec(location.hash) || [])[1] || '');
			return id && disk(id).includes(`[Lose Notiz](:/${I.L})`) ? id : false;
		}, 15000);
		const newId = await page.evaluate(() => (/#note=([0-9a-f]{32})/.exec(location.hash) || [])[1] || '');
		check('(M1) saved as a Joplin link [title](:/id)', saved && disk(newId).includes(`Siehe [Lose Notiz](:/${I.L})`), newId + ' ' + disk(newId).slice(0, 200) + ' | ' + posts.join(' || ') + ' | ' + (await page.locator('#reader').innerText().catch(() => '')).slice(0, 200));
		check('(m7) "Ohne Verweise" counts one note less, without reloading', await until(async () => await unlinkedCount() === before - 1, 8000), `${before} → ${await unlinkedCount()}`);
		let href = '';
		await until(async () => { href = await page.frameLocator('#reader iframe').locator('a', { hasText: 'Lose Notiz' }).first().getAttribute('href', { timeout: 1000 }).catch(() => '') || ''; return !!href; }, 15000);
		check('(M1) the link opens the note in the online view', href.includes(I.L), href + ' | ' + await page.locator('#reader iframe').count() + ' | ' + await page.locator('#reader iframe').getAttribute('src').catch(() => '')
			+ ' | ' + JSON.stringify((await page.frameLocator('#reader iframe').locator('body').innerText({ timeout: 2000 }).catch(e => 'ERR ' + e.message.split('\n')[0])).slice(0, 200)) + ' | ' + newId);

		// ---- B2 (0.5.1, Dirk 26.12.): a new note without a title takes it from its first line (as OneNote), until the
		// title is typed by hand ----
		const newNoteId = () => page.evaluate(() => (/#note=([0-9a-f]{32})/.exec(location.hash) || [])[1] || '');
		// The cause of a failure seen on a slow server (nc-v33): the page drew the tree again (here: after a tag change, its
		// answer held back 3 s) while a new note was being written; the address still named the note shown before, and
		// the tree's "open the note of the address" opened that one: the editor of the new note went away.
		await goFolder(I.P);
		await page.locator(`#list .row[data-note="${I.K}"] button.go`).click();
		await page.locator('#tag-add').waitFor({ timeout: 15000 });
		await page.route(/\/online\/api\/tree/, async r => { await sleep(3000); await r.continue().catch(() => {}); });
		await page.locator('#tag-add').click();
		await page.locator('#tg-q').fill('ux-b2');
		const tagged = page.waitForResponse(r => /\/tags$/.test(r.url()), { timeout: 15000 }).catch(() => null);
		await page.locator('#tg-q').press('Enter');
		await tagged;
		await page.keyboard.press('Escape');
		const treeBack = page.waitForResponse(r => /\/online\/api\/tree/.test(r.url()), { timeout: 20000 }).catch(() => null);
		await page.evaluate(() => document.activeElement?.blur());
		await page.keyboard.press('Control+Alt+n');
		await page.locator('#edit-title').waitFor({ timeout: 15000 });
		await page.locator('#n4a-pm').waitFor({ timeout: 20000 });
		await treeBack;
		await sleep(800);
		check('(B2) the new note stays in the editor when the tree is drawn again (the address named the note before)',
			await page.locator('#edit-title').count() === 1 && !(await page.evaluate(() => location.hash)).includes(I.K), await page.evaluate(() => location.hash));
		await page.unroute(/\/online\/api\/tree/);
		await page.keyboard.press('Enter'); // the title left empty: on to the text
		await page.keyboard.type('## Einkauf Samstag');
		await page.keyboard.press('Enter');
		await page.keyboard.type('Milch und Brot');
		check('(B2) the empty title follows the first line while typing (heading marks left out)', await until(async () => await page.locator('#edit-title').inputValue() === 'Einkauf Samstag', 3000),
			await page.locator('#edit-title').inputValue());
		await menuItem('Leseansicht'); // updated on purpose (B16): before, "Fertig" (gone)
		const autoId = await until(async () => { const id = await newNoteId(); return id && disk(id).startsWith('Einkauf Samstag\n') ? id : false; }, 15000);
		check('(B2) saved with that title (the Joplin file\'s first line)', !!autoId, (await newNoteId()) + ' ' + disk(await newNoteId()).slice(0, 80)
			+ ' | editor ' + await page.locator('#edit-title').count() + ' dialog ' + JSON.stringify(await page.locator('.dlg, [role=dialog], [role=alertdialog]').allInnerTexts().catch(() => []))
			+ ' msg ' + JSON.stringify(await page.locator('#edit-msg, #edit-dirty').allInnerTexts().catch(() => [])) + ' | ' + posts.slice(-4).join(' || '));
		await page.keyboard.press('Control+Alt+n');
		await page.locator('#n4a-pm').waitFor({ timeout: 20000 });
		await page.keyboard.press('Enter');
		await page.keyboard.type('Erste Zeile');
		await until(async () => await page.locator('#edit-title').inputValue() === 'Erste Zeile', 3000);
		await page.locator('#edit-title').fill('Eigener Titel');
		await page.locator('#n4a-pm').click();
		await page.keyboard.press('Control+End');
		await page.keyboard.type(' und mehr');
		await sleep(500);
		check('(B2) a title typed by hand stays when the first line changes', await page.locator('#edit-title').inputValue() === 'Eigener Titel', await page.locator('#edit-title').inputValue());
		// updated on purpose (B16): before, "Fertig" (gone); leaving by opening another note (autosave writes first; a new
		// note's head may have no "⋯" before its first save)
		// updated on purpose: the new note may have no id yet (its first autosave comes 2 s after typing; before, the
		// address still named the note before it, and the check read that one): a Joplin file whose first line it is
		await page.locator(`#list .row[data-note]:not([data-note="${await newNoteId()}"]) button.go`).first().click();
		const saved2 = () => { try { return execFileSync('docker', ['exec', C, 'sh', '-c', `head -qn1 ${DATA}/${USER}/files/Joplin/*.md`], { encoding: 'utf8' }).split('\n').includes('Eigener Titel'); } catch { return false; } };
		check('(B2) saved with the title typed by hand', await until(saved2, 15000));

		// ---- a just created note opens at once, also while the tree and the list are loading (the index is busy) ----
		const race = [];
		for (let k = 0; k < 8; k++) {
			const id = await page.evaluate(async ([u, folder, k]) => {
				const t = document.getElementById('n4o').dataset.token;
				const c = await (await fetch(u + 'api/create/note', { method: 'POST', headers: { 'X-Note4ALL': '1', requesttoken: t, 'Content-Type': 'application/json' }, body: JSON.stringify({ folder, title: 'Gleich ' + k, body: 'x' }) })).json();
				fetch(u + 'api/tree', { headers: { 'X-Note4ALL': '1' } }); fetch(u + 'api/notes?folder=' + folder, { headers: { 'X-Note4ALL': '1' } }); // as the page does after a save
				return c.id;
			}, [ONLINE, I.S, k]);
			race.push((await page.request.get(ONLINE + 'note/' + id)).status());
		}
		check('a just created note opens at once, also while tree and list load (8 of 8)', race.every(x => x === 200), JSON.stringify(race));

		// ---- m7: a note opened by its address: the list follows ----
		await goFolder(I.Q);
		await page.evaluate(id => { location.hash = '#note=' + id; }, I.K);
		check('(m7) opened by its address: the list shows its notebook with it selected', await until(async () =>
			(await page.locator(`#list .row.sel[data-note="${I.K}"]`).count()) === 1, 10000), (await listIds()).join(','));

		// ---- B13 (0.5.1, Dirk 26.12.): "Im Notizbuch zeigen" on a search result: the notebook with that note selected ----
		await goFolder(I.Q);
		await page.fill('#q', 'Beta');
		await page.locator(`#list .row[data-note="${I.B}"]`).waitFor({ timeout: 10000 });
		await page.locator(`#list .row[data-note="${I.B}"]`).click({ button: 'right' });
		await page.locator('.cmenu button', { hasText: 'Im Notizbuch zeigen' }).click();
		check('(B13) "Im Notizbuch zeigen": the list shows the notebook with that note selected', await until(async () =>
			(await page.locator('#crumb').innerText().catch(() => '')).includes('Projekte')
			&& (await page.locator(`#list .row.sel[data-note="${I.B}"]`).count()) === 1, 10000), (await listIds()).join(',') + ' sel=' + await page.$$eval('#list .row.sel', rs => rs.map(r => r.dataset.note).join(',')));
		check('(B13) the note has the focus (Enter opens it, arrow keys go on from it)', await until(() => page.evaluate(id => document.activeElement?.closest('.row')?.dataset.note === id, I.B), 5000));
		check('(B13) the search is left', await page.locator('#q').inputValue() === '');

		// ---- B12 (0.6, mockup scene 12): search results and lists of several notebooks show the notebook's full path,
		// cut at the front when long, the whole path as a tooltip, each part opens its notebook ----
		const pathOf = async id => page.locator(`#list .row[data-note="${id}"] .npath`).first();
		const FULL = 'Projekte › Archiv › Abgeschlossene Kundenprojekte des Jahres 2025 › Viertes Quartal mit einem sehr langen Namen';
		await page.fill('#q', 'Tiefe');
		await page.locator(`#list .row[data-note="${I.N}"]`).waitFor({ timeout: 10000 }).catch(() => {});
		let np = await pathOf(I.N);
		check('(B12) a search result shows the full path of its notebook, one button per part', await np.count() === 1
			&& JSON.stringify(await np.locator('button').allInnerTexts()) === JSON.stringify(FULL.split(' › ')), JSON.stringify(await np.locator('button').allInnerTexts().catch(() => [])));
		check('(B12) the whole path as a tooltip', await np.getAttribute('title').catch(() => '') === FULL, await np.getAttribute('title').catch(() => ''));
		const cut = await np.evaluate(e => { const r = e.getBoundingClientRect(), b = [...e.querySelectorAll('button')], f = b[0].getBoundingClientRect(), l = b[b.length - 1].getBoundingClientRect();
			return { over: e.scrollWidth > e.clientWidth + 1, firstCut: f.left < r.left - 1, lastIn: l.right <= r.right + 1, ell: getComputedStyle(e).textOverflow, h: r.height }; }).catch(e => ({ err: String(e) }));
		check('(B12) a long path is cut at the front (the last parts stay visible, "…" at the start, one line)', cut.over && cut.firstCut && cut.lastIn && cut.ell === 'ellipsis' && cut.h < 30, JSON.stringify(cut));
		check('(B12) a short path is not cut', await page.fill('#q', 'Beta').then(() => page.locator(`#list .row[data-note="${I.B}"] .npath`).waitFor({ timeout: 10000 })).then(async () =>
			(await (await pathOf(I.B)).evaluate(e => e.scrollWidth <= e.clientWidth + 1)) && (await (await pathOf(I.B)).innerText()).replace(/\s+/g, ' ').trim() === 'Projekte', () => false));
		await shot('ux-b12-path.png');
		await page.fill('#q', 'Tiefe');
		await page.locator(`#list .row[data-note="${I.N}"] .npath`).waitFor({ timeout: 10000 }).catch(() => {});
		np = await pathOf(I.N);
		await np.locator('button', { hasText: 'Abgeschlossene' }).click({ force: true }).catch(() => {});
		check('(B12) a click on a part opens that notebook (the search is left)', await until(async () => (await page.locator('#crumb').innerText().catch(() => '')).replace(/\s+/g, ' ').includes('Archiv › Abgeschlossene Kundenprojekte des Jahres 2025')
			&& await page.locator('#q').inputValue() === '', 8000), await page.locator('#crumb').innerText().catch(() => ''));
		await page.locator('#tree button.go[data-view="all"]').click();
		await page.locator(`#list .row[data-note="${I.N}"] .npath`).waitFor({ timeout: 10000 }).catch(() => {});
		check('(B12) "Alle Notizen" shows the path as well', await (await pathOf(I.N)).getAttribute('title').catch(() => '') === FULL);
		await goFolder(I.P);
		check('(B12) a notebook\'s own list has no path (the column head says it)', await page.locator('#list .npath').count() === 0);

		// ---- M3: notes open in the editor (B16: always; the switch "Notizen direkt im Editor öffnen" is gone) ----
		await page.locator('#view-btn').click();
		await page.locator('#view-dlg').waitFor({ timeout: 5000 }).catch(() => {});
		const vb = await page.evaluate(() => { const d = document.querySelector('.viewdlg'), r = d?.getBoundingClientRect(), h = document.querySelector('header')?.getBoundingClientRect(); return r ? { top: r.top, bottom: r.bottom, head: h ? h.bottom : 0, vh: innerHeight } : null; });
		check('(M3) the View panel stays inside the window, below the page head', !!vb && vb.top >= vb.head - 1 && vb.bottom <= vb.vh + 1, JSON.stringify(vb));
		// updated on purpose (B16): before, the panel had the switch "Notizen direkt im Editor öffnen" (off), and the checks
		// "switched on: kept in the account" / "switched off again"; the switch is removed (opening in the editor is always on)
		check('(M3) the View panel has no switch "Notizen direkt im Editor öffnen" any more', await page.locator('#view-openedit').count() === 0
			&& !/Notizen direkt im Editor öffnen/.test(await page.locator('#view-dlg').innerText().catch(() => '')));
		await page.keyboard.press('Escape');
		await goFolder(I.P);
		await page.locator(`#list .row[data-note="${I.A}"] button.go`).click();
		check('(M3) a note from the list opens in the editor', await page.locator('#n4a-pm').waitFor({ timeout: 15000 }).then(() => true, () => false));
		// updated on purpose (B16): before, "Fertig" (gone) showed the note; now "⋯ › Leseansicht"
		await menuItem('Leseansicht');
		check('(M3) "⋯ › Leseansicht" shows the note (not the editor again)', await page.locator('#reader iframe').waitFor({ timeout: 10000 }).then(() => true, () => false)
			&& await page.locator('#n4a-pm').count() === 0);

		// ---- m5: a pasted picture gets a name of its own ----
		await page.locator(`#list .row[data-note="${I.B}"] button.go`).click();
		await page.locator('#n4a-pm').waitFor({ timeout: 15000 }); // updated on purpose (B16): before, a click on "Bearbeiten"
		await page.locator('#n4a-pm').click();
		const att = page.waitForRequest(r => /\/api\/note\/[0-9a-f]{32}\/attach\?/.test(r.url()), { timeout: 10000 }).catch(() => null);
		await page.evaluate(() => {
			const png = Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/iZk9HQAAAABJRU5ErkJggg=='), c => c.charCodeAt(0));
			const dt = new DataTransfer();
			dt.items.add(new File([png], 'image.png', { type: 'image/png' }));
			document.querySelector('#n4a-pm').dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
		});
		const ar = await att;
		const nm = ar ? new URL(ar.url()).searchParams.get('name') : '';
		check('(m5) a pasted "image.png" is uploaded as "Bildschirmfoto JJJJ-MM-TT HH-MM.png" (local time)', /^Bildschirmfoto \d{4}-\d\d-\d\d \d\d-\d\d\.png$/.test(nm || ''), nm);
		const up = page.locator('#up-dlg');
		await up.waitFor({ timeout: 10000 }).catch(() => {});
		await until(async () => /eingefügt/.test(await up.innerText().catch(() => '')) || await up.count() === 0, 15000);
		const upText = await up.innerText().catch(() => '');
		check('(m5) the upload went through', !/nicht eingefügt/.test(upText), upText.slice(0, 200));
		if (await up.count()) await up.locator('button', { hasText: 'Fertig' }).click().catch(() => {});
		await sleep(2500); // autosave
		await menuItem('Leseansicht').catch(() => {}); // updated on purpose (B16): before, "Fertig" (gone)
		await page.locator('#reader iframe').waitFor({ timeout: 15000 }).catch(() => {});

		// ---- m8: "Aus der Notiz entfernen" behind "⋯" ----
		const imgFrame = page.frameLocator('#reader iframe');
		await imgFrame.locator('img').first().waitFor({ timeout: 10000 }).catch(() => {});
		const unl = await imgFrame.locator('a[href*="#unlink="]').evaluateAll(as => as.map(a => [!!a.closest('details.n4a-imenu'), a.checkVisibility()])).catch(() => []);
		check('(m8) the remove link is inside the picture menu "⋯", hidden until opened', unl.length >= 1 && unl.every(([inMenu, shown]) => inMenu && !shown), JSON.stringify(unl));
		await imgFrame.locator('details.n4a-imenu summary').first().click().catch(() => {});
		check('(m8) "⋯" opens it', await imgFrame.locator('a[href*="#unlink="]').first().evaluate(a => a.checkVisibility()).catch(() => false));
		await shot('ux-picture-menu.png');

		// ---- m3: Delete on a note in the list, Enter confirms, undo stays ----
		await goFolder(I.P);
		await page.locator(`#list .row[data-note="${I.B}"] button.go`).focus();
		await page.keyboard.press('Delete');
		const dd = page.locator('#del-dlg');
		check('(m3) Delete on a note in the list asks first', await dd.waitFor({ timeout: 5000 }).then(() => true, () => false));
		check('(m3) the default button is "In den Papierkorb"', await focusId() === 'del-ok');
		await page.keyboard.press('Enter');
		check('(m3) Enter: in the trash', await until(() => (field(disk(I.B), 'deleted_time') || '0') !== '0', 10000));
		check('(m3) the focus goes to the next note in the list (Delete again, arrow keys work on)', await until(() => page.evaluate(() => !!document.activeElement?.closest('#list .row[data-note]')), 5000),
			await page.evaluate(() => document.activeElement?.outerHTML?.slice(0, 120)));
		const undo = page.locator('#toast button', { hasText: 'Rückgängig' });
		check('(m3) the message offers to undo it', await undo.waitFor({ timeout: 5000 }).then(() => true, () => false));
		await undo.click().catch(() => {});
		check('(m3) undone', await until(() => (field(disk(I.B), 'deleted_time') || '0') === '0', 10000));

		// ---- m7: a moved note keeps its place by date ----
		const mv = await page.evaluate(async ([u, id, f]) => {
			const t = document.getElementById('n4o').dataset.token;
			const r = await fetch(u + 'api/note/' + id + '/move', { method: 'POST', headers: { 'X-Note4ALL': '1', requesttoken: t, 'Content-Type': 'application/json' }, body: JSON.stringify({ folder: f }) });
			return r.status;
		}, [ONLINE, I.A, I.Q]);
		await goFolder(I.Q);
		const order = await listIds();
		check('(m7) moved: the note sorted by its edit date, not on top', mv === 200 && JSON.stringify(order.filter(x => [I.E, I.A, I.L].includes(x))) === JSON.stringify([I.E, I.A, I.L]), `${mv} ${order.join(',')}`);
		// ---- a note address pasted in the Markdown field: a link, and Ctrl+Z takes it back ----
		occ('user:setting', USER, 'note4all', 'online_editor', 'markdown');
		await page.goto(ONLINE + '#note=' + I.L);
		await page.reload(); // the editor mode is read when the page loads (B16, updated on purpose: no "Bearbeiten" click)
		const ta = page.locator('#edit-body');
		await ta.waitFor({ timeout: 15000 });
		await ta.evaluate(t => { t.focus(); t.setSelectionRange(t.value.length, t.value.length); });
		const before2 = await ta.inputValue();
		await ta.evaluate((t, url) => { const dt = new DataTransfer(); dt.setData('text/plain', url); t.dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true })); }, ONLINE + '#note=' + I.K);
		await until(async () => (await ta.inputValue()).includes(`(:/${I.K})`), 5000);
		check('(M1) a note address pasted in the Markdown field becomes [title](:/id)', (await ta.inputValue()).includes(`[Kickoff Nordlicht](:/${I.K})`), await ta.inputValue());
		await page.keyboard.press('Control+z');
		check('(M1) Ctrl+Z takes the pasted link back', await until(async () => await ta.inputValue() === before2, 3000), await ta.inputValue());
		await menuItem('Leseansicht').catch(() => {}); // updated on purpose (B16): before, "Fertig"/"Abbrechen" (gone)
		occ('user:setting', '--delete', USER, 'note4all', 'online_editor');
		// ---- B23 (0.6): a visible way back to Nextcloud in the page head (also in the installed web app) ----
		await page.goto(ONLINE + '#note=' + I.K);
		await page.locator('#reader iframe').waitFor({ timeout: 30000 });
		const back = page.locator('header a#nc-back');
		const backHref = await back.getAttribute('href').catch(() => null);
		check('(B23) the head has a link "Nextcloud" back to Nextcloud\'s start page (from the server)', await back.isVisible().catch(() => false)
			&& /Nextcloud/.test(await back.innerText().catch(() => '')) && !!backHref && !/apps\/note4all/.test(backHref), backHref || '');
		check('(B23) its accessible name says where it goes', /Nextcloud/.test(await back.getAttribute('aria-label').catch(() => '') || '') && /Zurück/.test(await back.getAttribute('aria-label').catch(() => '') || ''),
			await back.getAttribute('aria-label').catch(() => ''));
		await page.reload(); // a fresh page: Tab starts at its beginning
		await page.locator('#tree button.go').first().waitFor({ timeout: 30000 });
		await page.keyboard.press('Tab');
		check('(B23) the first stop of the keyboard (Tab)', await focusId() === 'nc-back', await focusId());
		await Promise.all([page.waitForURL(u => !u.toString().includes('/apps/note4all/'), { timeout: 20000 }).catch(() => {}), page.keyboard.press('Enter')]);
		check('(B23) Enter on it opens Nextcloud', !page.url().includes('/apps/note4all/') && page.url().startsWith(NC), page.url());

		// ---- B24 (0.6, mockup scene 18): Automatic / Light / Dark in the head, kept for the account, set by the server ----
		const bgOf = async (loc = page) => loc.evaluate ? loc.evaluate(() => getComputedStyle(document.body).backgroundColor) : '';
		const frameBg = () => page.frameLocator('#reader iframe').locator('body').evaluate(b => [b.ownerDocument.documentElement.dataset.theme || '', getComputedStyle(b).backgroundColor].join(' '), null, { timeout: 5000 }).catch(e => 'ERR ' + e.message.split('\n')[0]);
		const DARKBG = 'rgb(26, 26, 26)', LIGHTBG = 'rgb(255, 255, 255)';
		await page.emulateMedia({ colorScheme: 'light' });
		await page.goto(ONLINE + '#note=' + I.K);
		// updated on purpose (B16): the note opens in the editor; the note's frame is the reading view ("⋯ › Leseansicht")
		await page.locator('#edit-title').waitFor({ timeout: 30000 }).catch(() => {});
		await menuItem('Leseansicht');
		await page.locator('#reader iframe').waitFor({ timeout: 30000 });
		const thb = page.locator('header #theme-btn');
		check('(B24) the head has the button "Darstellung" (a menu)', await thb.isVisible().catch(() => false) && await thb.getAttribute('aria-haspopup').catch(() => '') === 'menu'
			&& /Darstellung/.test(await thb.getAttribute('aria-label').catch(() => '') || ''), await thb.getAttribute('aria-label').catch(() => ''));
		await thb.click().catch(() => {});
		const radios = page.locator('.cmenu [role=menuitemradio]');
		check('(B24) its menu: Automatisch, Hell, Dunkel; Automatisch checked', JSON.stringify((await radios.allInnerTexts().catch(() => [])).map(t => t.trim().split(/\s*\(/)[0]))
			=== JSON.stringify(['Automatisch', 'Hell', 'Dunkel']) && await radios.nth(0).getAttribute('aria-checked').catch(() => '') === 'true',
			JSON.stringify(await radios.allInnerTexts().catch(() => [])));
		await radios.nth(2).click().catch(() => {});
		check('(B24) "Dunkel": the page is dark at once, although the system is light', await until(async () => await page.evaluate(() => document.documentElement.dataset.theme) === 'dark' && await bgOf() === DARKBG, 3000),
			await page.evaluate(() => document.documentElement.dataset.theme) + ' ' + await bgOf());
		check('(B24) and the note\'s frame at once', await until(async () => await frameBg() === 'dark ' + DARKBG, 3000), await frameBg());
		check('(B24) kept in the account', await until(() => setting('online_theme') === 'dark', 5000), setting('online_theme'));
		const raw = await page.request.get(ONLINE).then(r => r.text()).catch(() => '');
		check('(B24) the server sets data-theme="dark" in the page\'s HTML (no flicker while loading)', /^<!DOCTYPE html><html [^>]*data-theme="dark"/.test(raw), raw.slice(0, 160));
		const rawNote = await page.request.get(ONLINE + 'note/' + I.K).then(r => r.text()).catch(() => '');
		check('(B24) and in the note\'s document', /^<!DOCTYPE html><html [^>]*data-theme="dark"/.test(rawNote), rawNote.slice(0, 160));
		await page.reload();
		// updated on purpose (B16): the note opens in the editor; the note's frame is the reading view ("⋯ › Leseansicht")
		await page.locator('#edit-title').waitFor({ timeout: 30000 }).catch(() => {});
		await menuItem('Leseansicht');
		await page.locator('#reader iframe').waitFor({ timeout: 30000 });
		check('(B24) after a reload still dark (page and note)', await bgOf() === DARKBG && await until(async () => await frameBg() === 'dark ' + DARKBG, 5000), await bgOf() + ' | ' + await frameBg());
		await shot('ux-b24-dark.png');
		await menuItem('Im Editor öffnen'); // updated on purpose (B16): before, "Bearbeiten"
		await page.locator('#n4a-pm').waitFor({ timeout: 20000 }).catch(() => {});
		const edCol = await page.locator('#n4a-pm').evaluate(e => { const s = getComputedStyle(e); return s.color; }).catch(() => '');
		check('(B24) the editor is dark as well (light text)', edCol === 'rgb(237, 237, 237)', edCol);
		await menuItem('Leseansicht'); // updated on purpose (B16): before, "Fertig"
		await page.locator('#reader iframe').waitFor({ timeout: 15000 }).catch(() => {});
		// the other way round: "Hell" with a dark system
		await page.emulateMedia({ colorScheme: 'dark' });
		await thb.click().catch(() => {});
		await radios.nth(1).click().catch(() => {});
		check('(B24) "Hell" with a dark system: page and note light', await until(async () => await bgOf() === LIGHTBG && await frameBg() === 'light ' + LIGHTBG, 5000), await bgOf() + ' | ' + await frameBg());
		check('(B24) "Hell" kept', await until(() => setting('online_theme') === 'light', 5000), setting('online_theme'));
		await thb.click().catch(() => {});
		check('(B24) the menu shows the choice', await radios.nth(1).getAttribute('aria-checked').catch(() => '') === 'true' && await radios.nth(0).getAttribute('aria-checked').catch(() => '') === 'false');
		await radios.nth(0).click().catch(() => {});
		check('(B24) "Automatisch" follows the system again (dark here), nothing stored', await until(async () => await bgOf() === DARKBG && await frameBg() === ' ' + DARKBG, 5000)
			&& await until(() => setting('online_theme') === '', 5000), await bgOf() + ' | ' + await frameBg() + ' | ' + setting('online_theme'));
		const rawAuto = await page.request.get(ONLINE).then(r => r.text()).catch(() => '');
		check('(B24) "Automatisch": no data-theme in the HTML', /^<!DOCTYPE html><html /.test(rawAuto) && !/^<!DOCTYPE html><html [^>]*data-theme=/.test(rawAuto), rawAuto.slice(0, 120));
		await page.emulateMedia({ colorScheme: 'light' });

		check('no script error, no CSP violation (desktop)', errors.length === 0, errors.slice(0, 3).join(' | '));

		// ---- M4: phone ----
		const phone = await browser.newContext({ locale: 'de-DE', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, storageState: await ctx.storageState() });
		const pp = await phone.newPage();
		const perr = [];
		pp.on('pageerror', e => perr.push(String(e)));
		// updated on purpose (B16): before, the note's reading view with the message; a note now opens in the editor, which
		// the message never covers: first the page without a note
		await pp.goto(ONLINE);
		await pp.locator('#tree button.go').first().waitFor({ timeout: 30000 });
		const pb = await pp.locator('header a#nc-back').boundingBox().catch(() => null);
		check('(B23) phone: the way back to Nextcloud is there (the logo, at least 40 px to tap)', !!pb && pb.width >= 40 && pb.height >= 40 && pb.x < 60, JSON.stringify(pb));
		const hint = pp.locator('#pwa-hint');
		await hint.waitFor({ timeout: 8000 }).catch(() => {});
		const hb = await hint.boundingBox().catch(() => null);
		check('(M4) the home screen message is small (at most 96 px high) with a ✕', !!hb && hb.height <= 96 && await hint.locator('button.x').count() === 1, JSON.stringify(hb));
		await pp.screenshot({ path: path.join(OUT, 'ux-phone-hint.png') }).catch(() => {});
		await pp.goto(ONLINE + '#note=' + I.K);
		await pp.locator('#n4a-pm').waitFor({ timeout: 30000 });
		// updated on purpose (B16): before, "gone when editing starts" (after "Bearbeiten"); now when the note opens in the editor
		check('(M4) the message never covers the editor: gone when the note opens in the editor', await pp.locator('#pwa-hint').count() === 0);
		const row = await pp.$$eval('#reader .btns > *', es => es.filter(e => e.getClientRects().length).map(e => e.id || e.querySelector('[id]')?.id || e.className));
		// updated on purpose (B16): before, only "Bearbeiten" and "⋯"; "Bearbeiten" is gone
		// updated on purpose (B31, mockup scene 17): besides "⋯" the quick access (undo, redo) and the save state, nothing else
		check('(M4) phone: only "⋯" in the note row (above the editor)', row.filter(x => !/^(edit-quick|edit-dirty|sp)$/.test(x)).length <= 2 && row.some(x => /more-btn|hlp/.test(x)) && !row.some(x => /edit-note/.test(x))
			&& !(await pp.locator('#open-joplin').isVisible()) && !(await pp.locator('#history-btn').isVisible()), JSON.stringify(row));
		await pp.locator('#more-btn').click();
		const mt = (await pp.locator('.cmenu button').allInnerTexts()).join(' | ');
		check('(M4) phone: "⋯" has open in Joplin, copy link, view, history, attachment', /In Joplin öffnen/.test(mt) && /Link kopieren/.test(mt) && /Ansicht/.test(mt) && /Seitenverlauf/.test(mt) && /Anhang/.test(mt), mt);
		await pp.keyboard.press('Escape');
		const tb = await pp.evaluate(() => { const t = document.querySelector('.n4a-tb'), r = t.getBoundingClientRect(); return { h: Math.round(r.height), sw: t.scrollWidth, cw: t.clientWidth, page: document.documentElement.scrollWidth > innerWidth + 1 }; });
		check('(M4) phone: the toolbar is one row that scrolls sideways (the page does not)', tb.h <= 60 && tb.sw > tb.cw && !tb.page, JSON.stringify(tb));
		await pp.screenshot({ path: path.join(OUT, 'ux-phone-edit.png') }).catch(() => {});
		// updated on purpose (B16): before, "Fertig" and the reading view after the reload; now the editor again
		await pp.reload();
		await pp.locator('#n4a-pm').waitFor({ timeout: 30000 });
		await sleep(800);
		check('(M4) the message comes once: not again after a reload', await pp.locator('#pwa-hint').count() === 0);
		check('no script error (phone)', perr.length === 0, perr.slice(0, 2).join(' | '));
		await phone.close();

		// ---- B3 (0.5.1, Dirk 26.12.): times follow the Nextcloud locale ("Gebietsschema"), not only the language ----
		// language English, locale Deutschland: 24 hours ("10:00"), never "10:00 AM"
		occ('user:setting', USER, 'core', 'lang', 'en');
		occ('user:setting', USER, 'core', 'locale', 'de_DE');
		at = 'B3';
		await ready();
		await goFolder(I.P);
		const metaK = await page.locator(`#list .row[data-note="${I.K}"] .m`).first().innerText().catch(() => '');
		check('(B3) English with locale de_DE: the list time in 24 hours', /\b10:00\b/.test(metaK) && !/\b(AM|PM)\b/i.test(metaK), metaK);
		occ('user:setting', USER, 'core', 'locale', 'en_US');
		await ready();
		await goFolder(I.P);
		const metaU = await page.locator(`#list .row[data-note="${I.K}"] .m`).first().innerText().catch(() => '');
		check('(B3) negative control: locale en_US gives 12 hours ("AM")', /\bAM\b/.test(metaU), metaU);
		occ('user:setting', '--delete', USER, 'core', 'lang');
		occ('user:setting', '--delete', USER, 'core', 'locale');
	} catch (e) {
		check('browser run (after: ' + at + ')', false, e.message.split('\n')[0]);
		await shot('ux-error.png');
	}
	await browser.close();
	for (const k of ['online_editor', 'online_view', 'online_open_edit', 'online_pwa_hint']) occ('user:setting', '--delete', USER, 'note4all', k);
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
