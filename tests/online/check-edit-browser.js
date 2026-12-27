// Browser test of "edit a note in the online view" (0.4, mockup states a-g) and of the home screen web app (PWA stage 1,
// state h), headless Chromium via playwright-core. Run by tests/online/check-edit.sh after its HTTP checks when PW and
// CHROME are set (its users: 1 own sync target, 2 E2EE target, 3 read-only share of user 1; synthetic data only).
// env: PW, CHROME, NC, CONTAINER, DATA, MANIFEST (ids of check-edit.py --gen), USER_1..3, PASS_1..3, OUT (screenshots)
// Passwords come from the environment and are never printed.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);
const NC = process.env.NC;
const C = process.env.CONTAINER;
const DATA = process.env.DATA;
const M = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '.';
const U = [1, 2, 3].map(i => ({ user: process.env['USER_' + i], pass: process.env['PASS_' + i] }));
const ONLINE = NC + '/index.php/apps/note4all/online/';
const MD = '1c1d26a1379141268dd9ec9591f07bab'; // "Echte Notiz Markdown" of the Joplin CLI fixture
const HTML = '7046729da5014577ad5b4b4a84c57571';
const ENCRYPTED = '231c937440404f2a892776666640f571';
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };

const dexec = (...a) => execFileSync('docker', ['exec', C, ...a], { encoding: 'utf8' });
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const file = (uid, id) => `${DATA}/${uid}/files/Joplin/${id}.md`;
const disk = (uid, id) => { try { return dexec('cat', file(uid, id)); } catch { return ''; } };
const until = async (fn, ms = 10000) => { for (let t = 0; t < ms; t += 200) { if (await fn()) return true; await new Promise(r => setTimeout(r, 200)); } return false; };
const dav = (u, id, body) => fetch(`${NC}/remote.php/dav/files/${encodeURIComponent(u.user)}/Joplin/${id}.md`, {
	method: 'PUT', body, headers: { Authorization: 'Basic ' + Buffer.from(u.user + ':' + u.pass).toString('base64') },
}).then(r => r.status);
const LOCKS = `${DATA}/${U[0].user}/files/Joplin/locks`;
const scanLocks = () => occ('files:scan', '--path', `/${U[0].user}/files/Joplin/locks`);

async function login(ctx, u) {
	const page = await ctx.newPage();
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', u.user);
	await page.fill('#password', u.pass);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	return page;
}

(async () => {
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', viewport: { width: 1400, height: 850 } });
	// The 0.4 flow (Speichern / Abbrechen) first: autosave off for this account; the autosave checks (A1) come later.
	occ('user:setting', U[0].user, 'note4all', 'online_autosave', 'off');
	// The Markdown text field of 0.4 (the formatted editor of 0.5 has its own check, check-editor-browser.js).
	occ('user:setting', U[0].user, 'note4all', 'online_editor', 'markdown');
	const page = await login(ctx, U[0]);
	const dialogs = [];
	const consoleMsgs = [];
	const requests = [];
	let accept = false; // dialogs are dismissed unless a check wants them accepted
	page.on('dialog', d => { dialogs.push(d.type() + ' ' + d.message()); (accept ? d.accept() : d.dismiss()).catch(() => {}); });
	page.on('console', m => consoleMsgs.push(m.type() + ' ' + m.text()));
	page.on('request', r => requests.push(r.method() + ' ' + r.url()));
	// updated on purpose (B16): a note opens straight in the editor where editing is possible (before: always the reading
	// view first). want 'edit' waits for a new editor (not the one of the note before), 'read' for this note's reading view.
	const openNote = async (id, want = 'edit') => {
		await page.evaluate(() => document.querySelector('#reader .edit')?.setAttribute('data-was', '1')).catch(() => {});
		await page.goto(ONLINE + '#note=' + id);
		// the page fetches the note's list entry first (A5): wait for this note, not the one shown before
		await page.waitForFunction(([i, w]) => location.hash === '#note=' + i && (w === 'edit' ? !!document.querySelector('#reader .edit:not([data-was]) #edit-title')
			: (document.querySelector('#rmain > iframe')?.getAttribute('src') || '').endsWith('note/' + i)), [id, want], { timeout: 30000 });
	};
	const editorUp = (p = page) => p.locator('#reader .edit #edit-title').waitFor({ timeout: 15000 }).then(() => true, () => false);
	const readUp = (p = page) => p.locator('#rmain > iframe').waitFor({ timeout: 15000 }).then(() => true, () => false);
	// B16: "⋯ › Leseansicht" (from the editor) and "⋯ › Im Editor öffnen" (back from the reading view chosen by the user)
	const menuItem = async (label, p = page, only = false) => { // only: is it there (the menu closed again, nothing run)
		if (!(await p.locator('#more-btn').isVisible())) return false; // (with editing off "⋯" is only on a phone)
		await p.locator('#more-btn').click();
		const it = p.locator('.cmenu [role=menuitem]', { hasText: label });
		const has = await it.count() > 0;
		if (has && !only) await it.first().click(); else await p.keyboard.press('Escape');
		return has;
	};
	const frameText = () => page.frameLocator('#reader iframe').locator('body').innerText({ timeout: 10000 }).catch(() => '');

	// ---- Header, manifest links ----
	await page.goto(ONLINE);
	await page.locator('#tree button.go').first().waitFor({ timeout: 60000 });
	const pill = await page.locator('header .ro').innerText();
	check('header pill: "Keine Kopie im Browser" (no "Nur lesen" any more)', pill.trim() === 'Keine Kopie im Browser', pill);
	const links = await page.evaluate(() => ({
		manifest: document.querySelector('link[rel=manifest]')?.href, theme: document.querySelector('meta[name=theme-color]')?.content,
		apple: document.querySelector('link[rel=apple-touch-icon]')?.href,
	}));
	check('page links the web app manifest, theme colour, apple-touch-icon', links.manifest === ONLINE + 'manifest.webmanifest' && links.theme === '#1a1a1a'
		&& /\/online\/icon\/apple-180\.png$/.test(links.apple || ''), JSON.stringify(links));

	// ---- (a) An editable note opens straight in the editor (B16), the note's buttons in a row above it ----
	await openNote(M.ui);
	// updated on purpose (B16): before, a "Bearbeiten" button stood on the note and nothing was loaded before its click
	check('(a) an editable note opens straight in the editor, no "Bearbeiten" button', await page.locator('#edit-body').isVisible() && await page.locator('#edit-note').count() === 0);
	// updated on purpose (B16): before, "Bearbeiten" left of "In Joplin öffnen"
	// updated on purpose (B31, mockup): "In Joplin öffnen" in "⋯" and on the ribbon's tab "Notiz", the row above the editor holds icons only
	await page.locator('#edit-wys .n4a-rb').waitFor({ timeout: 20000 }).catch(() => {}); // the ribbon comes with the editor bundle
	check('(a) "In Joplin öffnen" in "⋯" and on the tab "Notiz", not in the row above the editor', await page.locator('#reader .head #open-joplin').count() === 0
		&& (await page.locator('#edit-wys [data-cmd="joplin"]').count() === 1 || !(await page.locator('#edit-wys').isVisible())) // (Markdown mode: no ribbon)
		&& await menuItem('In Joplin öffnen', page, true), await page.evaluate(() => JSON.stringify({ rb: !!document.querySelector('#edit-wys .n4a-rb'), wys: !document.getElementById('edit-wys')?.hidden,
			menu: document.getElementById('more-btn')?.outerHTML.slice(0, 120) })));
	await page.screenshot({ path: path.join(OUT, 'edit-a-view-desktop.png') });

	// ---- (b) Edit mode ----
	// updated on purpose (B16): before, the source was fetched on the click on "Bearbeiten"; now on opening, once
	check('(b) source fetched once on opening', requests.filter(r => r.startsWith('GET ') && r.includes('/api/note/' + M.ui + '/source')).length === 1);
	check('(b) title field and Markdown text field filled from the server', await page.locator('#edit-title').inputValue() === 'Edit ui'
		&& await page.locator('#edit-body').inputValue() === 'Text of ui\n\nwith a blank line');
	// updated on purpose (B16): before, "Speichern" and "Abbrechen"
	check('(b) Speichern, no "Abbrechen", no preview toggle', await page.locator('#edit-save').innerText() === 'Speichern'
		&& await page.locator('#edit-cancel').count() === 0 && await page.locator('#reader', { hasText: 'Vorschau' }).count() === 0);
	check('(b) no changes yet', (await page.locator('#edit-dirty').innerText()).includes('Keine Änderungen'));
	const autoSw = page.locator('#edit-auto');
	check('(A1) switch "Automatisch speichern" in the bar, a switch, off for this account', await autoSw.isVisible() && await autoSw.getAttribute('role') === 'switch'
		&& await autoSw.getAttribute('aria-checked') === 'false' && (await autoSw.innerText()).trim() === 'Automatisch speichern');
	check('(A1) off: foot says it is written only at "Speichern"', /erst bei „Speichern“/.test(await page.locator('.edit .foot').innerText()), await page.locator('.edit .foot').innerText());
	// updated on purpose (B16/B22): before, the space between the head line "Bearbeiten · …" (gone) and the buttons
	const gap = await page.evaluate(() => document.getElementById('edit-save').getBoundingClientRect().top - document.querySelector('#reader .head .btns').getBoundingClientRect().bottom);
	check('(b) space between the note\'s button row and the editor bar (mockup b)', gap >= 6, String(gap));
	const why = page.locator('details.why');
	check('(b) info box closed by default', await why.count() === 1 && !(await why.evaluate(d => d.open)));
	await why.locator('summary').click();
	const whyText = await why.innerText();
	check('(b) info box: Ziel / Schützt vor / Schützt nicht vor', (await why.locator('summary').innerText()).trim() === 'Was beim Bearbeiten passiert'
		&& ['Ziel', 'Schützt vor', 'Schützt nicht vor'].every(t => whyText.includes(t)), whyText.slice(0, 200));
	check('(b) info box names the file lock and its honest limit (changes past Nextcloud, file versions)', /Dateisperre/.test(whyText) && /versionen/i.test(whyText) && /an Nextcloud vorbei/i.test(whyText), whyText);
	check('(b) info box: shared links stay read only', /Geteilte Links/.test(whyText));
	await page.screenshot({ path: path.join(OUT, 'edit-info-desktop.png') });
	await why.locator('summary').click();
	await page.locator('#edit-body').fill('Text of ui\n\nwith a blank line\n- neu aus dem Browser');
	check('(b) unsaved changes shown', (await page.locator('#edit-dirty').innerText()).includes('Ungespeicherte Änderungen'));
	await page.screenshot({ path: path.join(OUT, 'edit-desktop.png') });
	// Leaving with changes asks: the reading view (dismissed: stays), reload (beforeunload, dismissed: stays).
	// updated on purpose (B16): before, "Abbrechen" of the editor opened the dialog; now "⋯ › Leseansicht"
	await menuItem('Leseansicht');
	const leave = page.locator('#leave-dlg');
	await leave.waitFor({ timeout: 5000 }).catch(() => {});
	const lt = await leave.innerText().catch(() => '');
	check('(A1) "⋯ › Leseansicht" with changes: dialog "Ungespeicherte Änderungen in „Edit ui“" (mockup as3)', await leave.getAttribute('role').catch(() => '') === 'alertdialog'
		&& /Ungespeicherte Änderungen in „Edit ui“/.test(lt) && ['Speichern', 'Verwerfen', 'Abbrechen'].every(t => lt.includes(t)), lt);
	check('(A1) leave dialog: focus on "Speichern"', await page.evaluate(() => document.activeElement?.id) === 'leave-save');
	await page.keyboard.press('Tab');
	await page.keyboard.press('Tab');
	await page.keyboard.press('Tab');
	check('(A1) leave dialog: Tab stays in the dialog', await page.evaluate(() => !!document.activeElement?.closest('#leave-dlg')));
	await page.screenshot({ path: path.join(OUT, 'edit-leave-desktop.png') });
	await page.keyboard.press('Escape');
	await page.waitForTimeout(200);
	check('(A1) Escape = Abbrechen: dialog closed, still editing, text kept', await leave.count() === 0 && await page.locator('#edit-body').inputValue() === 'Text of ui\n\nwith a blank line\n- neu aus dem Browser'
		&& !disk(U[0].user, M.ui).includes('neu aus dem Browser'));
	dialogs.length = 0;
	page.evaluate(() => location.reload()).catch(() => {});
	await page.waitForTimeout(1500);
	check('(b) leaving the page with changes: beforeunload asks', dialogs.some(d => d.startsWith('beforeunload')), dialogs.join('|'));
	check('(b) dismissed: still editing, text kept', await page.locator('#edit-body').inputValue().catch(() => '') === 'Text of ui\n\nwith a blank line\n- neu aus dem Browser');
	// Another note from the hash while editing asks too.
	await page.evaluate(id => { location.hash = '#note=' + id; }, M.uiguard);
	await leave.waitFor({ timeout: 5000 }).catch(() => {});
	check('(b) opening another note with changes asks first', await leave.count() === 1);
	await page.locator('#leave-cancel').click();
	await page.waitForTimeout(300);
	check('(b) "Abbrechen": stays, the hash shows this note again', await leave.count() === 0 && await page.locator('#edit-body').isVisible()
		&& await page.evaluate(() => location.hash) === '#note=' + M.ui);

	// ---- Saving state and (c) success ----
	let posts = 0;
	await page.route('**/online/api/note/*', async r => {
		if (r.request().method() === 'POST') { posts++; await new Promise(x => setTimeout(x, 900)); }
		await r.continue();
	});
	await page.locator('#edit-title').fill('Edit ui geändert');
	await page.locator('#edit-save').click();
	await page.locator('#edit-save').click({ timeout: 300, force: true }).catch(() => {}); // double click
	const saving = page.locator('#edit-save');
	// updated on purpose (B16): before, "Abbrechen" was disabled too (it is gone)
	check('saving: button shows "Speichert …" and is disabled', (await saving.innerText()).includes('Speichert') && await saving.isDisabled());
	await page.locator('#edit-msg.okb').waitFor({ timeout: 15000 });
	check('saving: a double click sends one save', posts === 1, String(posts));
	await page.unroute('**/online/api/note/*');
	const ok = await page.locator('#edit-msg').innerText();
	check('(c) success: "Gespeichert – erscheint in Joplin nach dem nächsten Sync."', /Gespeichert/.test(ok) && /nächsten Sync/.test(ok), ok);
	await page.screenshot({ path: path.join(OUT, 'edit-saved-desktop.png') });
	// updated on purpose (B16, critic H3): before, back in the view with the "Bearbeiten" button; now "Speichern" keeps the editor
	check('(c) still in the editor after "Speichern", nothing unsaved', await page.locator('#edit-body').count() === 1 && await page.locator('#rmain > iframe').count() === 0
		&& /Gespeichert|Keine Änderungen/.test(await page.locator('#edit-dirty').innerText()), await page.locator('#edit-dirty').innerText().catch(() => ''));
	const saved = disk(U[0].user, M.ui);
	check('(c) file on the server: new title and text', saved.startsWith('Edit ui geändert\n\nText of ui\n\nwith a blank line\n- neu aus dem Browser\n\n'), saved.slice(0, 120));
	// a second change after the first save: written as a new version (the saver took the server's new version)
	await page.locator('#edit-body').press('End');
	await page.locator('#edit-body').type(' zwei');
	await page.locator('#edit-save').click();
	check('(c) a second "Speichern" in the same editor writes again (no conflict)', await until(() => disk(U[0].user, M.ui).includes('- neu aus dem Browser zwei'), 10000)
		&& await page.locator('#edit-msg.warn').count() === 0, disk(U[0].user, M.ui).slice(0, 120));
	check('(c) the list shows the new title', await until(() => page.locator(`#list .row[data-note="${M.ui}"]`).innerText().then(t => t.includes('Edit ui geändert'), () => false), 8000));
	dialogs.length = 0;
	await page.reload();
	await page.locator('#reader .edit #edit-title').waitFor({ timeout: 30000 }); // updated on purpose (B16): before, the reading view
	check('(c) after saving, leaving asks nothing', dialogs.length === 0, dialogs.join('|'));

	// ---- (d) Conflict: the file changed after opening -> own text as a copy, link to it, newer version shown ----
	await openNote(M.uiconflict);
	// A5: a note opened by its link (#note=) shows its title and notebook at once
	// updated on purpose (B16/B22): before, in the reading view's h2 and the line "Geändert … · Notizbuch …" (.head .m)
	check('(A5) #note= link: title in the editor\'s title field', await page.locator('#edit-title').inputValue() === 'Edit uiconflict', await page.locator('#edit-title').inputValue());
	const crumbs = async () => (await page.$$eval('#note-meta #note-nb button.crumb', bs => bs.map(b => b.textContent))).join(' › ');
	check('(A5) #note= link: notebook in the head line (path)', (await crumbs()).length > 0, await page.locator('#note-meta').innerText().catch(() => 'no #note-meta'));
	const allCount = async () => Number(await page.locator('#tree .go[data-view="all"] .cnt').innerText().catch(() => 'NaN'));
	const allBefore = await allCount();
	await page.locator('#edit-body').fill('Meine Fassung aus dem Browser');
	const other = disk(U[0].user, M.uiconflict).replace(/^Edit uiconflict\n\nText of uiconflict/, 'Edit uiconflict\n\nAndere Fassung vom Laptop');
	const putSt = await dav(U[0], M.uiconflict, other);
	check('conflict setup: the file changed by WebDAV', [201, 204].includes(putSt), String(putSt));
	// The first list after saving answers as if the index were still being read by another request (stale, without
	// the copy, "updating"): the page must ask again (deterministic stand-in for the race with the note's own request).
	let staleLists = 0;
	await page.route('**/online/api/notes?*', async r => {
		if (staleLists++) return r.continue();
		const res = await r.fetch();
		const j = res.ok ? await res.json().catch(() => null) : null;
		if (!j) { staleLists--; return r.fulfill({ response: res }); } // not a list (server error): passed on, the next one is made stale
		await r.fulfill({ response: res, json: { ...j, updating: true, notes: j.notes.filter(x => !(x.title || '').startsWith('Edit uiconflict (Kopie')), total: j.total - 1 } });
	});
	await page.locator('#edit-save').click();
	const warn = page.locator('#edit-msg.warn');
	await warn.waitFor({ timeout: 15000 });
	const wt = await warn.innerText();
	check('(d) conflict message: changed elsewhere, own text saved as a copy, nothing overwritten', /woanders geändert/.test(wt) && /Kopie/.test(wt) && /überschrieben/.test(wt), wt);
	const copyLink = warn.locator('a');
	const href = await copyLink.getAttribute('href');
	check('(d) link to the copy with its title', /^#note=[0-9a-f]{32}$/.test(href || '') && (await copyLink.innerText()).includes('Edit uiconflict (Kopie aus der Online-Ansicht)'), href);
	const ft = await frameText();
	if (!ft.includes('Andere Fassung vom Laptop')) { await page.screenshot({ path: path.join(OUT, 'fail-d.png') }); console.log('DEBUG d', JSON.stringify(await page.evaluate(() => [location.hash, document.querySelector('#reader iframe')?.getAttribute('src'), document.querySelector('#reader iframe')?.contentDocument?.URL, document.querySelector('#reader iframe')?.contentDocument?.body?.innerHTML.slice(0, 200)]))); }
	check('(d) the newer version shown below', ft.includes('Andere Fassung vom Laptop'), JSON.stringify(ft.slice(0, 200)) + ' frames ' + await page.locator('#reader iframe').count());
	check('(d) the note keeps its title in the header (opened by its link)', (await page.locator('#reader h2').innerText()).includes('Edit uiconflict'), await page.locator('#reader h2').innerText());
	check('(d) the original file is the other version (not overwritten)', disk(U[0].user, M.uiconflict) === other);
	const copyRow = page.locator(`#list [data-note="${(href || '').slice(6)}"]`);
	await copyRow.waitFor({ timeout: 10000 }).catch(() => {});
	await page.unroute('**/online/api/notes?*');
	check('(d) a stale list right after saving ("updating") was asked again', staleLists >= 2, String(staleLists));
	check('(d) the copy in the list, marked "neu" (mockup d)', await copyRow.count() === 1 && (await copyRow.locator('.new').textContent().catch(() => '')).trim() === 'neu',
		await copyRow.innerText().catch(() => 'no row'));
	check('(A5) the copy is the highlighted row, not the original', await copyRow.evaluate(r => r.classList.contains('fresh')).catch(() => false)
		&& !(await page.locator(`#list [data-note="${M.uiconflict}"]`).evaluate(r => r.classList.contains('fresh')).catch(() => true)));
	await page.waitForFunction(n => Number(document.querySelector('#tree .go[data-view="all"] .cnt')?.textContent) === n + 1, allBefore, { timeout: 10000 }).catch(() => {});
	check('(A5) tree count after the conflict copy: one more note', await allCount() === allBefore + 1, `${allBefore} -> ${await allCount()}`);
	await page.screenshot({ path: path.join(OUT, 'edit-conflict-desktop.png') });
	await copyLink.click();
	await page.waitForFunction(h => location.hash === h, href, { timeout: 10000 });
	await editorUp();
	await page.waitForTimeout(800);
	// updated on purpose (B16): before, the copy in the reading view (frame text, h2); now it opens in the editor
	check('(d) the link opens the copy with the own text (in the editor)', await page.locator('#edit-body').inputValue().catch(() => '') === 'Meine Fassung aus dem Browser');
	check('(A5) the copy opened by its link: its title in the title field', (await page.locator('#edit-title').inputValue().catch(() => '')).includes('Kopie aus der Online-Ansicht'), await page.locator('#edit-title').inputValue().catch(() => ''));

	// ---- (e) Busy: a fresh lock file of an old Joplin client -> nothing written, text kept, retry ----
	await openNote(M.uibusy); // updated on purpose (B16): before, a click on "Bearbeiten"
	await page.locator('#edit-body').fill('Busy-Text bleibt');
	const before = disk(U[0].user, M.uibusy);
	dexec('sh', '-c', `echo '{}' > ${LOCKS}/2_1_n4abrowser.json && chown www-data ${LOCKS}/2_1_n4abrowser.json`);
	scanLocks();
	await page.locator('#edit-save').click();
	const busy = page.locator('#edit-msg.infob');
	await busy.waitFor({ timeout: 15000 });
	await page.screenshot({ path: path.join(OUT, 'edit-busy-desktop.png') });
	check('(e) busy: "Joplin synchronisiert gerade – bitte gleich noch einmal."', /synchronisiert gerade/.test(await busy.innerText()), await busy.innerText());
	check('(e) busy: nothing written, text still in the field', disk(U[0].user, M.uibusy) === before && await page.locator('#edit-body').inputValue() === 'Busy-Text bleibt');
	dexec('sh', '-c', `rm -f ${LOCKS}/*.json`);
	scanLocks();
	await busy.locator('button', { hasText: 'Noch einmal speichern' }).click();
	await page.locator('#edit-msg.okb').waitFor({ timeout: 15000 });
	check('(e) "Noch einmal speichern" saves', disk(U[0].user, M.uibusy).includes('Busy-Text bleibt'));

	// ---- "Not confirmed" and network errors: never "saved", text kept ----
	await openNote(M.uiguard); // updated on purpose (B16): before, a click on "Bearbeiten"
	await page.locator('#edit-body').fill('Unbestätigt');
	await page.route('**/online/api/note/*', r => r.request().method() === 'POST'
		? r.fulfill({ status: 500, contentType: 'application/json', body: '{"error":true,"reason":"unconfirmed"}' }) : r.continue());
	await page.locator('#edit-save').click();
	await page.locator('#edit-msg.err').waitFor({ timeout: 10000 });
	const unc = await page.locator('#edit-msg').innerText();
	check('"nicht bestätigt": own message, versions named, text kept, still editing', /nicht bestätigt/.test(unc) && /versionen/i.test(unc)
		&& await page.locator('#edit-body').inputValue() === 'Unbestätigt' && !(await page.locator('#edit-save').isDisabled()), unc);
	await page.unroute('**/online/api/note/*');
	await page.route('**/online/api/note/*', r => r.request().method() === 'POST' ? r.abort('connectionreset') : r.continue());
	await page.locator('#edit-save').click();
	await page.waitForFunction(() => !/nicht bestätigt/.test(document.getElementById('edit-msg')?.textContent || ''), null, { timeout: 10000 });
	const net = await page.locator('#edit-msg').innerText();
	check('network error: error message, nothing reported as saved, text kept', /nicht gespeichert/i.test(net) && !/Gespeichert –/.test(net)
		&& await page.locator('#edit-body').inputValue() === 'Unbestätigt', net);
	await page.unroute('**/online/api/note/*');
	// updated on purpose (B16): before, "Abbrechen" of the editor; now "⋯ › Leseansicht"
	await menuItem('Leseansicht');
	await page.locator('#leave-discard').click({ timeout: 5000 });
	await page.waitForTimeout(500);
	check('"⋯ › Leseansicht" then "Verwerfen": the reading view, file untouched', await page.locator('#edit-body').count() === 0 && await page.locator('#rmain > iframe').count() === 1
		&& !disk(U[0].user, M.uiguard).includes('Unbestätigt'));
	// updated on purpose (B16): before, the focus on "Bearbeiten" (gone); now on the note shown (its title or "⋯")
	check('"Verwerfen": the focus on the note shown, not lost', await page.evaluate(() => !!document.activeElement?.closest('#rmain') && !document.activeElement.closest('.edit')),
		await page.evaluate(() => document.activeElement?.tagName + '#' + document.activeElement?.id));
	// leaving for another note of the list: after "Verwerfen" that note opens
	// updated on purpose (B16): before, back into the editor by "Bearbeiten"; now by "⋯ › Im Editor öffnen"
	check('the reading view chosen in "⋯": "⋯ › Im Editor öffnen" leads back', await menuItem('Im Editor öffnen') && await editorUp());
	await page.locator('#edit-body').fill('Wird verworfen');
	const otherRow = page.locator("#list .row[data-note] button.go").filter({ hasNotText: "Edit uiguard" }).first();
	const otherId = await otherRow.getAttribute("data-id");
	await otherRow.focus();
	await page.keyboard.press('Enter');
	await page.locator('#leave-discard').click({ timeout: 5000 });
	await page.waitForTimeout(500);
	// updated on purpose (B16): before, the other note in the reading view with the focus on its list entry; now it opens in
	// the editor and, opened by the user on a computer, the editor has the focus (a note that cannot be edited: its list entry)
	await page.waitForFunction(i => location.hash === '#note=' + i && (document.querySelector('#reader .edit') || document.getElementById('edit-why')), otherId, { timeout: 15000 }).catch(() => {});
	await page.waitForTimeout(500);
	check('"Verwerfen" on the way to another note: that note open, the focus in its editor (or on its list entry)', await page.evaluate(i => location.hash === '#note=' + i
		&& (document.querySelector('#reader .edit') ? !!document.activeElement?.closest('#reader .edit') : document.activeElement?.getAttribute('data-id') === i), otherId)
		&& !disk(U[0].user, M.uiguard).includes('Wird verworfen'), await page.evaluate(() => document.activeElement?.tagName + '#' + document.activeElement?.id));

	// ---- (f) Not editable: honest reason ----
	// updated on purpose (B16) in all (f) checks: before, the "Bearbeiten" button was disabled with the reason; now the
	// note stays in the reading view by itself (no editor) with the reason in #edit-why
	const noEditor = async (p = page) => await p.locator('#reader .edit').count() === 0 && await p.locator('#rmain > iframe').count() === 1;
	await openNote(ENCRYPTED, 'read');
	// A5: a hash-opened note knows it is encrypted (the list entry is fetched): the reading view at once, no "Link kopieren"
	await page.locator('#edit-why').waitFor({ timeout: 10000 });
	check('(A5) encrypted note: no "Link kopieren"', await page.locator('#copy-link').count() === 0);
	check('(f) encrypted note: reading view by itself, reason "Verschlüsselt … Joplin-Apps … Schlüssel"', await noEditor()
		&& /Verschlüsselt/.test(await page.locator('#edit-why').innerText()) && /Schlüssel/.test(await page.locator('#edit-why').innerText()), await page.locator('#edit-why').innerText());
	await page.screenshot({ path: path.join(OUT, 'edit-encrypted-desktop.png') });
	await openNote(HTML, 'read');
	await page.locator('#edit-why').waitFor({ timeout: 10000 });
	check('(f) HTML note: reading view by itself, reason HTML', await noEditor() && /HTML/.test(await page.locator('#edit-why').innerText()));
	await openNote(M.locked, 'read');
	await page.locator('#edit-why').waitFor({ timeout: 10000 });
	check('(f) locked note: reading view by itself, reason locked', await noEditor() && /gesperrt/i.test(await page.locator('#edit-why').innerText()));
	await openNote(M.big, 'read');
	await page.locator('#edit-why').waitFor({ timeout: 10000 });
	check('(f) note over 1 MiB: reading view by itself, reason too large', await noEditor() && /zu groß/i.test(await page.locator('#edit-why').innerText()));
	// Encrypted note opened from the list: disabled at once, without asking the server.
	requests.length = 0;
	await page.goto(ONLINE);
	await page.locator('#tree button.go').first().waitFor({ timeout: 60000 });
	await page.locator('#tree button.go[data-view="all"]').click();
	await page.locator('#list button[data-id]').first().waitFor({ timeout: 30000 });
	const encRow = page.locator(`#list button[data-id="${ENCRYPTED}"]`);
	if (await encRow.count()) {
		await encRow.click();
		await page.locator('#edit-why').waitFor({ timeout: 10000 });
		check('(f) encrypted note from the list: reading view at once, no request', await noEditor() && !requests.some(r => r.includes('/source')));
		check('(A5) encrypted note from the list: no "Link kopieren"', await page.locator('#copy-link').count() === 0);
	} else check('(f) encrypted note found in the list of all notes', false);

	// ---- Users 2 (E2EE target) and 3 (read-only share) ----
	for (const [u, reason, name] of [[U[1], /Ende-zu-Ende/, 'E2EE sync target'], [U[2], /nur lesen/i, 'read-only share']]) {
		const c2 = await browser.newContext({ locale: 'de-DE', viewport: { width: 1400, height: 850 } });
		const p2 = await login(c2, u);
		await p2.goto(ONLINE + '#note=' + MD);
		await p2.locator('#reader iframe, #reader .edit').first().waitFor({ timeout: 60000 }).catch(() => {});
		await p2.locator('#edit-why').waitFor({ timeout: 10000 }).catch(() => {});
		const t = await p2.locator('#edit-why').innerText().catch(() => '');
		check(`(f) ${name}: reading view by itself with its reason`, await noEditor(p2) && reason.test(t), t + ' | ' + await p2.evaluate(() => location.hash + ' ' + document.getElementById('reader')?.innerText.slice(0, 200)).catch(() => ''));
		await p2.screenshot({ path: path.join(OUT, 'edit-f-' + name.replace(/\W+/g, '-') + '.png') }).catch(() => {});
		await c2.close();
	}

	// ---- (A1) Autosave (mockup as1-as4): switch per account, 2 s after typing, never per key, stops on a conflict ----
	const mdCount = () => Number(dexec('sh', '-c', `ls ${DATA}/${U[0].user}/files/Joplin/*.md | wc -l`).trim());
	const prefBodies = [], notePosts = [];
	page.on('request', r => {
		if (r.method() !== 'POST') return;
		if (r.url().includes('/online/api/prefs')) prefBodies.push(r.postData() || '');
		const m = r.url().match(/\/online\/api\/note\/([0-9a-f]{32})$/);
		if (m) { try { notePosts.push({ id: m[1], ...JSON.parse(r.postData() || '{}') }); } catch { notePosts.push({ id: m[1] }); } }
	});
	const sentFor = id => notePosts.filter(x => x.id === id);
	const status = () => page.locator('#edit-dirty').innerText().catch(() => '');
	await openNote(M.uiauto); // updated on purpose (B16): before, a click on "Bearbeiten"
	await page.locator('#edit-auto').focus();
	await page.keyboard.press('Space');
	// updated on purpose (B16): before, "Fertig" in place of Speichern/Abbrechen; now no button at all
	check('(A1) switch on by keyboard: aria-checked, no button (no Speichern, Fertig, Abbrechen)', await page.locator('#edit-auto').getAttribute('aria-checked') === 'true'
		&& await page.locator('#edit-done').count() === 0 && await page.locator('#edit-save').count() === 0 && await page.locator('#edit-cancel').count() === 0);
	await page.waitForTimeout(800);
	check('(A1) the choice is saved for the account', prefBodies.some(b => b.includes('"autosave":true')) && !(() => { try { return occ('user:setting', U[0].user, 'note4all', 'online_autosave'); } catch { return ''; } })().includes('off'),
		prefBodies.join('|'));
	check('(A1) on: foot names when it saves', /2 s Tipp-Pause/.test(await page.locator('.edit .foot').innerText()));
	await page.locator('#edit-body').click();
	await page.keyboard.press('Control+End');
	await page.keyboard.type(' eins zwei drei', { delay: 60 });
	check('(A1) while typing: "Ungespeichert", nothing sent per key', /Ungespeichert/.test(await status()) && sentFor(M.uiauto).length === 0, await status());
	await page.waitForFunction(() => /Gespeichert/.test(document.getElementById('edit-dirty')?.textContent || ''), null, { timeout: 15000 }).catch(() => {});
	check('(A1) after the pause: one save, without a copy (copy: false), "Gespeichert"', sentFor(M.uiauto).length === 1 && sentFor(M.uiauto)[0].copy === false
		&& /Gespeichert/.test(await status()), JSON.stringify(sentFor(M.uiauto).map(x => x.copy)));
	// updated on purpose (B16): before, "left of Fertig" (gone); B31: in the note's row (quick access), not the editor bar
	check('(A1) status on one line, within the bar (critic: crushed on desktop)', await page.evaluate(() => {
		const st = document.querySelector('#reader .head .erow .est').getBoundingClientRect(), b = document.querySelector('#reader .head .erow').getBoundingClientRect();
		return st.height < 30 && st.right <= b.right && st.left >= b.left;
	}));
	check('(A1) screen readers: a quiet live region apart from the visible status', await page.locator('#edit-live[role=status]').count() === 1
		&& await page.locator('#edit-dirty').getAttribute('role') === null);
	check('(A1) the file has the text, the editor stays open', disk(U[0].user, M.uiauto).includes('eins zwei drei') && await page.locator('#edit-body').isVisible());
	check('(A1) "gerade eben" / "vor x s" next to it, outside the live region', /gerade eben|vor \d+ s/.test(await page.locator('#edit-ago').innerText()) && !(await status()).includes('vor'),
		await page.locator('#edit-ago').innerText());
	await page.screenshot({ path: path.join(OUT, 'edit-autosave-desktop.png') });
	await page.waitForTimeout(6000);
	check('(A1) a few seconds later: "vor x s"', /vor \d+ s/.test(await page.locator('#edit-ago').innerText()), await page.locator('#edit-ago').innerText());
	await page.keyboard.type(' vier', { delay: 60 });
	await page.waitForFunction(() => /Gespeichert/.test(document.getElementById('edit-dirty')?.textContent || ''), null, { timeout: 15000 }).catch(() => {});
	check('(A1) a second change: saved again with the new version', sentFor(M.uiauto).length === 2 && disk(U[0].user, M.uiauto).includes('eins zwei drei vier'));
	// as4: changed elsewhere -> stopped, nothing overwritten, no copy
	const files = mdCount();
	const otherAuto = disk(U[0].user, M.uiauto).replace('Text of uiauto', 'Fassung vom Laptop');
	await dav(U[0], M.uiauto, otherAuto);
	await page.keyboard.type(' fünf', { delay: 60 });
	const stop = page.locator('#edit-msg.warn');
	await stop.waitFor({ timeout: 15000 }).catch(() => {});
	const stopText = await stop.innerText().catch(() => '');
	check('(A1) changed elsewhere: "Angehalten", nothing overwritten, no copy made', /Angehalten/.test(stopText) && /nichts wurde überschrieben/.test(stopText)
		&& /Angehalten – nicht gespeichert/.test(await status()) && disk(U[0].user, M.uiauto) === otherAuto && mdCount() === files, stopText);
	check('(A1) stopped: "Meine Fassung als Kopie speichern" and "Neuere Fassung laden"', await page.locator('#edit-ascopy').isVisible() && await page.locator('#edit-reload').isVisible());
	await page.evaluate(id => { location.hash = '#note=' + id; }, M.uiauto2);
	await page.locator('#leave-dlg').waitFor({ timeout: 5000 }).catch(() => {});
	const ld = await page.locator('#leave-dlg').innerText().catch(() => '');
	check('(A1) stopped, leaving: the dialog asks, its save button says it makes a copy', /Meine Fassung als Kopie speichern/.test(await page.locator('#leave-save').innerText().catch(() => ''))
		&& /neue Notiz/.test(ld), ld);
	await page.keyboard.press('Escape');
	await page.waitForTimeout(300);
	check('(A1) Escape: still editing the stopped note', await page.locator('#edit-ascopy').isVisible() && await page.evaluate(() => location.hash) === '#note=' + M.uiauto);
	const sent = sentFor(M.uiauto).length;
	await page.keyboard.type(' sechs', { delay: 60 });
	await page.waitForTimeout(6000);
	check('(A1) stopped: further typing sends nothing', sentFor(M.uiauto).length === sent && disk(U[0].user, M.uiauto) === otherAuto, String(sentFor(M.uiauto).length - sent));
	await page.screenshot({ path: path.join(OUT, 'edit-autosave-stopped-desktop.png') });
	await page.locator('#edit-ascopy').click();
	await page.locator('#edit-msg.warn a').waitFor({ timeout: 15000 }).catch(() => {});
	check('(A1) "als Kopie speichern": a copy with the own text, the original stays the other version', mdCount() === files + 1 && disk(U[0].user, M.uiauto) === otherAuto
		&& /Kopie/.test(await page.locator('#edit-msg').innerText().catch(() => '')));
	// Leaving with autosave on: written first, no question
	await openNote(M.uiauto2); // updated on purpose (B16): before, a click on "Bearbeiten"
	await page.locator('#edit-body').fill('Sofort weg');
	const before2 = dialogs.length;
	await page.evaluate(() => document.querySelector('#reader .edit')?.setAttribute('data-was', '1'));
	await page.evaluate(id => { location.hash = '#note=' + id; }, M.uiauto3);
	// updated on purpose (B16): before, the other note's reading view; now its editor
	await page.waitForFunction(i => location.hash === '#note=' + i && !!document.querySelector('#reader .edit:not([data-was]) #edit-title'), M.uiauto3, { timeout: 15000 }).catch(() => {});
	check('(A1) another note right after typing: saved first, no question', disk(U[0].user, M.uiauto2).includes('Sofort weg') && await page.locator('#leave-dlg').count() === 0
		&& dialogs.length === before2, await page.evaluate(() => location.hash + ' | ' + (document.querySelector('.ov')?.innerText || 'no overlay').slice(0, 300) + ' | ' + (document.getElementById('edit-dirty')?.textContent || '')));
	await page.screenshot({ path: path.join(OUT, 'edit-a1-other-note.png') });
	await page.locator('#edit-body').fill('Fertig gedrückt');
	// updated on purpose (B16): before, "Fertig" (gone); now "⋯ › Leseansicht"
	await menuItem('Leseansicht');
	await page.locator('#edit-body').waitFor({ state: 'detached', timeout: 15000 }).catch(() => {});
	await readUp();
	check('(A1) "⋯ › Leseansicht": written first, no question, the reading view', disk(U[0].user, M.uiauto3).includes('Fertig gedrückt') && await page.locator('#edit-body').count() === 0
		&& await page.locator('#leave-dlg').count() === 0 && (await frameText()).includes('Fertig gedrückt'));
	// Autosave holds back a big deletion until it is confirmed; Ctrl+S saves at once
	await menuItem('Im Editor öffnen'); // updated on purpose (B16): before, "Bearbeiten"
	await page.locator('#edit-body').waitFor({ timeout: 10000 });
	const n3 = sentFor(M.uiauto3).length;
	await page.locator('#edit-body').fill('');
	await page.waitForTimeout(4000);
	check('(A1) emptied note: not saved automatically, asks for a confirmation', sentFor(M.uiauto3).length === n3 && await page.locator('#edit-held').isVisible()
		&& /bitte bestätigen/.test(await status()) && disk(U[0].user, M.uiauto3).includes('Fertig gedrückt'), await status());
	await page.locator('#edit-held-save').click();
	await page.waitForFunction(() => /Gespeichert/.test(document.getElementById('edit-dirty')?.textContent || ''), null, { timeout: 15000 }).catch(() => {});
	check('(A1) "Trotzdem speichern": written, the message gone', !disk(U[0].user, M.uiauto3).includes('Fertig gedrückt') && await page.locator('#edit-held').count() === 0);
	await page.locator('#edit-body').fill('Mit Strg+S');
	const n4 = sentFor(M.uiauto3).length;
	await page.locator('#edit-auto').focus();
	await page.keyboard.press('Control+s');
	await page.waitForTimeout(1000);
	check('(A1) Ctrl+S (focus on the switch): saved at once', sentFor(M.uiauto3).length === n4 + 1 && disk(U[0].user, M.uiauto3).includes('Mit Strg+S'));
	occ('user:setting', U[0].user, 'note4all', 'online_autosave', 'off');
	// The Markdown text field of 0.4 (the formatted editor of 0.5 has its own check, check-editor-browser.js).
	occ('user:setting', U[0].user, 'note4all', 'online_editor', 'markdown'); // the phone checks below use Speichern

	// ---- Admin switch off: the reading view, no editor ----
	// updated on purpose (B16): before, "no Bearbeiten button" / "the button is back"; now the reading view without an
	// editor (and no way into it in "⋯") / the note opens in the editor again
	occ('config:app:set', 'note4all', 'edit_enabled', '--value=no');
	let gone = false;
	for (let i = 0; i < 20 && !gone; i++) {
		await page.goto(ONLINE + '?reload=' + i + '#note=' + M.ui); // a real load each time (a hash change keeps the page)
		await page.locator('#reader iframe, #reader .edit #edit-title').first().waitFor({ timeout: 30000 }); // (still on: the editor, B16)
		gone = await page.evaluate(() => document.querySelector('[data-edit]')?.dataset.edit) !== '1';
		if (!gone) await page.waitForTimeout(500);
	}
	await page.waitForTimeout(1000);
	check('admin switch off: the reading view, no editor, no "Im Editor öffnen"', gone && await noEditor() && !(await menuItem('Im Editor öffnen')));
	occ('config:app:delete', 'note4all', 'edit_enabled');
	let back = false;
	for (let i = 0; i < 40 && !back; i++) {
		await page.goto(ONLINE + '?back=' + i + '#note=' + M.ui);
		await page.locator('#reader iframe, #reader .edit #edit-title').first().waitFor({ timeout: 30000 });
		back = await page.evaluate(() => document.querySelector('[data-edit]')?.dataset.edit) === '1';
		if (!back) await page.waitForTimeout(500);
	}
	check('admin switch on again: the note opens in the editor', back && await editorUp());

	// ---- (g) Phone: one column, edit over the full width, buttons on top; (h) home screen hint ----
	const mob = await browser.newContext({ locale: 'de-DE', viewport: { width: 390, height: 800 }, isMobile: true, hasTouch: true, storageState: await ctx.storageState() });
	const mp = await mob.newPage();
	const mdialogs = [];
	mp.on('dialog', d => { mdialogs.push(d.type()); d.dismiss().catch(() => {}); });
	await mp.goto(ONLINE);
	await mp.locator('#tree button.go').first().waitFor({ timeout: 60000 });
	const hint = mp.locator('#pwa-hint');
	await hint.waitFor({ timeout: 10000 }).catch(() => {});
	check('(h) phone browser: hint "Zum Startbildschirm hinzufügen"', await hint.isVisible() && /Startbildschirm/.test(await hint.innerText()));
	await hint.locator('button', { hasText: "So geht's" }).click().catch(() => {});
	const how = await hint.innerText().catch(() => '');
	check('(h) hint is honest: nothing stored on the phone, no offline', /nichts gespeichert/i.test(how) && /Internet/.test(how), how);
	check('(h) "So geht\'s": Android and iPhone steps', /Android/.test(how) && /iPhone/.test(how), how);
	await mp.screenshot({ path: path.join(OUT, 'pwa-hint-phone.png') });
	await mp.goto(ONLINE + '#note=' + M.uiphone);
	// updated on purpose (B16): before, the reading view and a tap on "Bearbeiten"; now the editor at once
	await mp.locator('#reader .edit #edit-body').waitFor({ timeout: 30000 });
	await mp.locator('#pwa-hint button.x').click().catch(() => {}); // gone anyway once editing starts
	await mp.locator('#edit-body').fill('Vom Handy');
	const bb = await mp.locator('#edit-body').boundingBox(), sb = await mp.locator('#edit-save').boundingBox();
	check('(g) phone: only the note column, edit field over the full width', !(await mp.locator('#p1').isVisible()) && !(await mp.locator('#p2').isVisible()) && bb.width >= 340, JSON.stringify(bb));
	check('(g) phone: Speichern above the text field', sb.y < bb.y, `${sb.y} ${bb.y}`);
	const swb = await mp.locator('#edit-auto').boundingBox();
	check('(g) phone: touch targets of Speichern and the switch at least 44 px high', sb.height >= 44 && swb.height >= 44, `${sb.height} ${swb.height}`);
	await mp.screenshot({ path: path.join(OUT, 'edit-phone.png') });
	await mp.locator('#p3 .back').click();
	await mp.locator('#leave-dlg').waitFor({ timeout: 5000 }).catch(() => {});
	const lb = await mp.locator('#leave-dlg').boundingBox().catch(() => null);
	check('(g) phone: back with changes asks first, dialog fits the screen', !!lb && lb.width <= 390 && lb.x >= 0, JSON.stringify(lb));
	await mp.screenshot({ path: path.join(OUT, 'edit-leave-phone.png') });
	await mp.locator('#leave-cancel').click();
	await mp.waitForTimeout(300);
	check('(g) phone: "Abbrechen" = stays', await mp.locator('#edit-body').isVisible());
	await mp.locator('#edit-save').click();
	await mp.locator('#edit-msg.okb').waitFor({ timeout: 15000 });
	await mp.screenshot({ path: path.join(OUT, 'edit-saved-phone.png') });
	check('(g) phone: saved', disk(U[0].user, M.uiphone).includes('Vom Handy'));
	await mp.reload();
	await mp.locator('#reader .edit #edit-title').waitFor({ timeout: 30000 }); // updated on purpose (B16): before, the reading view
	await mp.waitForTimeout(800);
	check('(h) shown once (kept on the server): no hint after a reload', await mp.locator('#pwa-hint').count() === 0);
	await mob.close();
	const desk = await page.locator('#pwa-hint').count();
	check('(h) no hint in a wide desktop window', desk === 0);

	// ---- Manifest, icons, installability (Chrome), CSP ----
	const mr = await fetch(ONLINE + 'manifest.webmanifest'); // no cookies: the browser fetches it without credentials
	const mt = mr.headers.get('content-type') || '';
	const man = await mr.json().catch(() => ({}));
	check('manifest: 200 application/manifest+json without login', mr.status === 200 && mt.startsWith('application/manifest+json'), `${mr.status} ${mt}`);
	check('manifest: name, short_name, start_url = scope = online view, standalone, colours', man.name === 'Note4ALL Online' && man.short_name === 'Note4ALL'
		&& man.start_url === ONLINE && man.scope === ONLINE && man.display === 'standalone' && man.theme_color === '#1a1a1a' && !!man.background_color, JSON.stringify(man));
	const icons = man.icons || [];
	const has = (s, p) => icons.some(i => i.sizes === s && (i.purpose || 'any') === p && i.type === 'image/png');
	check('manifest: icons 192 and 512 (any) and 512 maskable', has('192x192', 'any') && has('512x512', 'any') && has('512x512', 'maskable'), JSON.stringify(icons));
	for (const i of [...icons, { src: links.apple, sizes: '180x180' }]) {
		const r = await fetch(new URL(i.src, ONLINE));
		const b = Buffer.from(await r.arrayBuffer());
		const dim = b.length > 24 && b.readUInt32BE(0) === 0x89504e47 ? b.readUInt32BE(16) + 'x' + b.readUInt32BE(20) : '?';
		check(`icon ${i.src.split('/').pop()}: PNG ${i.sizes}`, r.status === 200 && (r.headers.get('content-type') || '').startsWith('image/png') && dim === i.sizes, `${r.status} ${dim}`);
	}
	const cdp = await ctx.newCDPSession(page);
	await page.goto(ONLINE);
	await page.locator('#tree button.go').first().waitFor({ timeout: 60000 });
	await page.waitForTimeout(1500);
	const am = await cdp.send('Page.getAppManifest');
	check('Chrome reads the manifest without errors (CSP manifest-src)', am.url === ONLINE + 'manifest.webmanifest' && (am.errors || []).length === 0 && /Note4ALL Online/.test(am.data || ''), JSON.stringify({ url: am.url, errors: am.errors }));
	// Installability needs a normal (not incognito) profile: a persistent context with its own empty profile.
	const prof = fs.mkdtempSync(path.join(require('os').tmpdir(), 'n4a-pwa-'));
	const pc = await chromium.launchPersistentContext(prof, { executablePath: process.env.CHROME, headless: true, locale: 'de-DE', viewport: { width: 1400, height: 850 } });
	const pp = pc.pages()[0] || await pc.newPage();
	await pp.goto(NC + '/index.php/login');
	await pp.fill('#user', U[0].user);
	await pp.fill('#password', U[0].pass);
	await Promise.all([pp.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), pp.locator('button[type=submit]').first().click()]);
	await pp.goto(ONLINE);
	await pp.locator('#tree button.go').first().waitFor({ timeout: 60000 });
	await pp.waitForTimeout(1500);
	const inst = await (await pc.newCDPSession(pp)).send('Page.getInstallabilityErrors');
	const sw = await pp.evaluate(async () => (await navigator.serviceWorker.getRegistrations()).length);
	check('Chrome: installable (no installability errors), without a service worker', (inst.installabilityErrors || []).length === 0 && sw === 0, JSON.stringify({ errors: inst.installabilityErrors, sw }));
	await pc.close();
	fs.rmSync(prof, { recursive: true, force: true });
	const csp = consoleMsgs.filter(m => /Content.Security.Policy|Refused/i.test(m));
	check('no CSP violation on the online page while editing', csp.length === 0, csp.slice(0, 3).join(' | '));
	const store = await page.evaluate(async () => ({
		idb: (await indexedDB.databases()).map(d => d.name), caches: await caches.keys(), sw: (await navigator.serviceWorker.getRegistrations()).length,
		local: Object.keys(localStorage).filter(k => !k.startsWith('nextcloud_')), session: sessionStorage.length,
	}));
	check('nothing kept in the browser after editing (no IndexedDB, Cache Storage, service worker, storage)', store.idb.length === 0 && store.caches.length === 0
		&& store.sw === 0 && store.local.length === 0 && store.session === 0, JSON.stringify(store));
	await browser.close();
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
