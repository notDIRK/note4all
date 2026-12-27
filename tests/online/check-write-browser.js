// Browser test of 0.5 stage C (mockup states nw1-nw3, mv1-mv3, tg, mn, up1, up2, img, imgrm, del1-del3) and the stage B
// leftovers, headless Chromium via playwright-core. Run by tests/online/check-write-browser.sh (its user 1, synthetic
// data of gen-write.py). MOCK=1: the stage C write routes are answered in the browser by the API contract (the page is
// checked, not the server); else the real server writes and the files are read back.
// env: PW, CHROME, NC, CONTAINER, DATA, MANIFEST, USER_1, PASS_1, OUT (screenshots), MOCK. Passwords are never printed.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);
const NC = process.env.NC;
const C = process.env.CONTAINER;
const DATA = process.env.DATA;
const I = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '.';
const MOCK = process.env.MOCK === '1';
const USER = process.env.USER_1;
const ONLINE = NC + '/index.php/apps/note4all/online/';
let fails = 0, n = 0, at = '';
const check = (name, ok, detail = '') => { n++; at = name; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const disk = id => { try { return execFileSync('docker', ['exec', C, 'cat', `${DATA}/${USER}/files/Joplin/${id}.md`], { encoding: 'utf8' }); } catch { return ''; } };
const field = (s, k) => (new RegExp('^' + k + ': (.*)$', 'm').exec(s) || [])[1];
const sleep = ms => new Promise(r => setTimeout(r, ms));
const PNG = Buffer.from('89504e470d0a1a0a0000000d49484452000000080000000808020000004b6d29dc0000001149444154789c63d0a8388115310c2d090002d55a01c4917bad0000000049454e44ae426082', 'hex'); // 8x8, written by zlib (as gen-write.py)

// ---- Contract mock (MOCK=1): answers of the stage C routes, as tests/../n4a-050c-api.md says ----
const NEW = 'f1'.repeat(16), NEWNB = 'f2'.repeat(16), NEWTAG = 'f3'.repeat(16), RES = 'f4'.repeat(16);
const folderOf = { [I.A]: I.P, [I.B]: I.P, [I.C]: I.Q, [I.D]: I.S2 };
const parentOf = { [I.P]: '', [I.S]: I.P, [I.S2]: I.S, [I.Q]: '' };
let untrashTries = 0;
async function mock(ctx) {
	const json = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
	await ctx.route(/\/online\/api\/(create\/(note|folder)|note\/[0-9a-f]{32}\/(move|tags|attach|unlink|trash|untrash)|folder\/[0-9a-f]{32}\/(move|trash|untrash|rename)|trash|trash\/restore)(\?|$)/, async route => {
		const u = new URL(route.request().url()), p = u.pathname.replace(/.*\/online\/api\//, '');
		const b = (() => { try { return JSON.parse(route.request().postData() || '{}'); } catch { return {}; } })();
		if (p === 'create/note') return json(route, 200, { id: NEW, ver: 'v1', title: b.title });
		if (p === 'create/folder') return json(route, 200, { id: NEWNB, title: b.title });
		if (p === 'trash') return json(route, 200, { notes: [{ id: I.B, title: 'Besprechung', updated: Date.now(), folder: I.P, folderTitle: 'Projekt', folderGone: true }],
			folders: [{ id: 'a9'.repeat(16), title: 'Reisen', updated: Date.now(), parent: '', parentTitle: '', notes: 2, folders: 1 }],
			groups: [{ time: '1766224800000', run: true, updated: Date.now() - 1000, notes: 2, folders: 0, folder: I.P, folderTitle: 'Projekt',
				items: [{ id: I.C, kind: 'note', title: 'Einkauf' }, { id: I.D, kind: 'note', title: 'Tief' }] }] });
		if (p === 'trash/restore') return json(route, 200, { ok: true, notes: 2, folders: 0, left: 0 });
		const [kind, id, what] = p.split('/');
		if (what === 'move') {
			const from = kind === 'note' ? folderOf[id] : parentOf[id];
			if (kind === 'note') folderOf[id] = b.folder; else parentOf[id] = b.parent;
			return json(route, 200, { ok: true, from });
		}
		if (what === 'rename') return json(route, 200, { ok: true, from: b.from, title: b.title.trim() });
		if (what === 'tags') return json(route, 200, { ok: true, tag: b.create ? { id: NEWTAG, title: b.create } : { id: b.add || b.remove, title: '' } });
		if (what === 'attach') {
			const name = u.searchParams.get('name');
			if (/\.html$/.test(name)) return json(route, 415, { reason: 'type', kind: 'html' });
			if (/\.mp4$/.test(name)) return json(route, 413, { reason: 'toolarge', max: 20971520 });
			return json(route, 200, { id: RES, name, mime: 'image/png', size: 70, image: true, markdown: `![${name}](:/${RES})`,
				meta: u.searchParams.get('keep') === '1' ? { time: '2026-12-23 15:42', lat: 51.96, lon: 7.63 } : {}, ...(u.searchParams.get('append') === '1' ? { ver: 'v9' } : {}) });
		}
		if (what === 'unlink') return json(route, 200, { ok: true, removed: 1, ver: 'v3' });
		if (what === 'trash') return json(route, 200, kind === 'note' ? { ok: true } : { ok: true, notes: 1, folders: 1 });
		if (what === 'untrash') {
			if (kind === 'note' && !b.folder && untrashTries++ === 0) return json(route, 409, { reason: 'parent' });
			return json(route, 200, kind === 'note' ? { ok: true, folder: b.folder || I.P } : { ok: true, notes: 2, folders: 1, top: false });
		}
		return json(route, 404, {});
	});
	// edit#save of the created note; the recent view
	await ctx.route(new RegExp('/online/api/note/' + NEW + '$'), route => route.request().method() === 'POST' ? json(route, 200, { ok: true, ver: 'v2' }) : route.continue());
	await ctx.route(/\/online\/api\/notes\?(.*&)?view=recent/, route => json(route, 200, { notes: [{ id: I.C, title: 'Einkauf', folder: I.Q, updated: Date.now(), tags: [] }], total: 1, offset: 0 }));
}

(async () => {
	// The stage C checks below use the Markdown field (#edit-body); the formatted editor gets its own section (W + C).
	occ('user:setting', USER, 'note4all', 'online_editor', 'markdown');
	occ('user:setting', '--delete', USER, 'note4all', 'online_view');
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', viewport: { width: 1400, height: 850 } });
	if (MOCK) await mock(ctx);
	const page = await ctx.newPage();
	const errors = [];
	page.on('pageerror', e => errors.push(String(e)));
	const posts = [];
	page.on('request', r => { if (r.method() === 'POST' && /\/online\/api\//.test(r.url())) posts.push({ url: r.url().replace(/.*\/online\/api\//, ''), body: r.postData() || '' }); });
	const postsTo = re => posts.filter(p => re.test(p.url));
	const answers = []; // attach answers (status, body) for the failure details
	page.on('response', async r => { if (/\/attach\?/.test(r.url())) answers.push(r.status() + ' ' + (await r.text().catch(() => '')).slice(0, 200)); });
	const body = p => { try { return JSON.parse(p.body); } catch { return {}; } };
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', USER);
	await page.fill('#password', process.env['PASS_' + '1']);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const shot = async name => page.screenshot({ path: path.join(OUT, name) }).catch(() => {});
	const ready = async (hash = '') => {
		await page.goto(ONLINE + hash);
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).waitFor({ timeout: 30000 });
	};
	// updated on purpose (B16): a note opens straight in the editor where editing is possible (before: the reading view).
	// want 'edit' waits for a new editor (not the one of the note before), 'any' also takes this note's reading view.
	// The same note again (same address: no navigation): its editor as it is, or back into it by "⋯ › Im Editor öffnen".
	const openNote = async (id, want = 'edit') => {
		if (await page.evaluate(i => location.hash === '#note=' + i, id)) {
			if (!(await page.locator('#reader .edit #edit-title').count()) && want === 'edit') await menuItem('Im Editor öffnen');
		} else {
			await page.evaluate(() => document.querySelector('#reader .edit')?.setAttribute('data-was', '1')).catch(() => {});
			await page.goto(ONLINE + '#note=' + id);
		}
		await page.waitForFunction(([i, w]) => location.hash === '#note=' + i && (!!document.querySelector('#reader .edit:not([data-was]) #edit-title')
			|| (w === 'any' && (document.querySelector('#rmain > iframe')?.getAttribute('src') || '').includes('note/' + i))), [id, want], { timeout: 30000 });
	};
	// B16: "⋯ › Leseansicht" (from the editor) and "⋯ › Im Editor öffnen" (back from the reading view chosen by the user)
	const menuItem = async label => {
		await page.locator('#more-btn').click();
		const it = page.locator('.cmenu [role=menuitem]', { hasText: label });
		const has = await it.count() > 0;
		if (has) await it.first().click(); else await page.keyboard.press('Escape');
		return has;
	};
	const menuTexts = async () => page.locator('.cmenu button').allInnerTexts();
	const until = async (fn, ms = 8000) => { for (let t = 0; t < ms; t += 200) { if (await fn()) return true; await sleep(200); } return false; };

	try {
		// ---- 7: search hint, singular, "Recently edited" ----
		await ready();
		check('(B) the search field mentions link:', /link:/.test(await page.locator('#q').getAttribute('placeholder')));
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await page.locator('#notes-count').waitFor();
		const subText = await page.locator(`#list button[data-sub="${I.S}"] .m`).innerText();
		check('(B) singular: a notebook with one note says "1 Notiz"', subText.trim() === '1 Notiz', subText);
		const recent = page.locator('#tree button.go[data-view="recent"]');
		check('(8) "Zuletzt bearbeitet" in the tree', await recent.count() === 1 && /Zuletzt bearbeitet/.test(await recent.innerText()));
		const recentReq = page.waitForRequest(r => /\/api\/notes\?.*view=recent/.test(r.url()), { timeout: 8000 }).then(() => true, () => false);
		await recent.click();
		check('(8) it lists api/notes?view=recent', await recentReq);
		check('(8) crumb "Zuletzt bearbeitet"', /Zuletzt bearbeitet/.test(await page.locator('#crumb').innerText()));

		// ---- 7: "Wiederholen" after a network error of the list ----
		await page.route(/\/online\/api\/notes\?/, r => r.abort());
		await page.locator(`#tree button.go[data-folder="${I.Q}"]`).click();
		const retry = page.locator('#list button.retry');
		check('(B) a network error of the list shows "Wiederholen"', await retry.waitFor({ timeout: 8000 }).then(() => true, () => false));
		await page.unroute(/\/online\/api\/notes\?/);
		await retry.click().catch(() => {});
		check('(B) "Wiederholen" loads the list again', await page.locator(`#list .row[data-note="${I.C}"]`).waitFor({ timeout: 8000 }).then(() => true, () => false));

		// ---- C1: "+ Neu" ----
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await page.locator('#notes-count').waitFor();
		const newBtn = page.locator('#new-btn');
		check('(nw1) "＋ Neu" above the note list', await newBtn.count() === 1 && await newBtn.getAttribute('aria-haspopup') === 'menu');
		await newBtn.click();
		const nm = await menuTexts();
		check('(nw1) menu: Neue Notiz (in Projekt), Neues Notizbuch …, Neues Unter-Notizbuch (in Projekt)', nm.length === 3 && /^Neue Notiz\s*in Projekt$/.test(nm[0].replace(/\n/g, ' ')) && nm[1] === 'Neues Notizbuch …' && /^Neues Unter-Notizbuch\s*in Projekt$/.test(nm[2].replace(/\n/g, ' ')), JSON.stringify(nm));
		await shot('write-nw1.png');
		await page.keyboard.press('Escape');
		check('(nw1) Escape closes the menu, focus back on "Neu"', await page.locator('.cmenu').count() === 0 && await page.evaluate(() => document.activeElement?.id) === 'new-btn');
		// a new note: editor at once, title focused, nothing created while empty
		await newBtn.click();
		await page.locator('.cmenu button', { hasText: 'Neue Notiz' }).click();
		await page.locator('#edit-title').waitFor({ timeout: 8000 });
		check('(nw3) the editor opens with the cursor in the title', await page.evaluate(() => document.activeElement?.id) === 'edit-title');
		check('(nw3) the list shows the unsaved note', /noch nicht gespeichert/.test(await page.locator('#list').innerText()));
		await shot('write-nw3.png');
		await sleep(2600);
		check('(nw3) empty: nothing created', postsTo(/^create\//).length === 0);
		// updated on purpose (B16): before, "Fertig" (gone); now "⋯ › Leseansicht" leaves the new note
		await menuItem('Leseansicht');
		await sleep(300);
		check('(nw3) leaving an empty new note ("⋯ › Leseansicht"): nothing created, editor closed', postsTo(/^create\//).length === 0 && await page.locator('#edit-title').count() === 0);
		// now with a title: created on the first (auto)save, then saved normally
		await newBtn.click();
		await page.locator('.cmenu button', { hasText: 'Neue Notiz' }).click();
		await page.locator('#edit-title').fill('Neu aus dem Test');
		await until(async () => postsTo(/^create\/note$/).length > 0, 9000);
		const cr = postsTo(/^create\/note$/);
		check('(nw3) the first save creates the note in the selected notebook', cr.length === 1 && body(cr[0]).folder === I.P && body(cr[0]).title === 'Neu aus dem Test', JSON.stringify(cr));
		await until(async () => /Gespeichert/.test(await page.locator('#edit-dirty').innerText()), 6000);
		await page.locator('#edit-body').fill('Zweiter Satz.');
		await until(async () => posts.some(p => /^note\/[0-9a-f]{32}$/.test(p.url) && body(p).body === 'Zweiter Satz.'), 9000);
		const sv = posts.filter(p => /^note\/[0-9a-f]{32}$/.test(p.url) && body(p).body === 'Zweiter Satz.');
		check('(nw3) later saves go to edit#save with the new id and version', sv.length >= 1 && postsTo(/^create\/note$/).length === 1 && (MOCK ? sv[0].url === 'note/' + NEW && body(sv[0]).ver === 'v1' : true), JSON.stringify(sv));
		let newId = MOCK ? NEW : (sv[0]?.url || '').slice(5);
		if (!MOCK) check('(nw3) the file is in the notebook with the text', await until(async () => field(disk(newId), 'parent_id') === I.P && disk(newId).startsWith('Neu aus dem Test\n\nZweiter Satz.')), disk(newId).slice(0, 80));
		await menuItem('Leseansicht'); // updated on purpose (B16): before, "Fertig"
		await sleep(500);

		// new notebook (dialog with place picker)
		await newBtn.click();
		await page.locator('.cmenu button', { hasText: 'Neues Unter-Notizbuch' }).click();
		const nb = page.locator('#nb-dlg');
		check('(nw2) "Neues Unter-Notizbuch": dialog with name and place, the notebook preselected', await nb.isVisible() && await nb.locator(`input[name=pk][value="${I.P}"]`).isChecked()
			&& await nb.locator('input[name=pk][value=""]').count() === 1 && await page.evaluate(() => document.activeElement?.id) === 'nb-name');
		await shot('write-nw2.png');
		await page.fill('#nb-name', 'Messe 2027');
		await page.locator('#nb-ok').click();
		await until(async () => postsTo(/^create\/folder$/).length > 0);
		const cf = postsTo(/^create\/folder$/);
		check('(nw2) creates the notebook below the chosen one', cf.length === 1 && body(cf[0]).parent === I.P && body(cf[0]).title === 'Messe 2027', JSON.stringify(cf));
		check('(nw2) dialog closed after creating', await until(async () => await page.locator('#nb-dlg').count() === 0));

		// ---- "Mehr" menu, tags, move dialog (note A) ----
		await openNote(I.A);
		const more = page.locator('#more-btn');
		// updated on purpose (B31): in the editor "Anhang" is on the ribbon's tab "Einfügen" (and in "⋯"), not at the head
		await page.locator('#edit-wys .n4a-rb').waitFor({ timeout: 20000 }).catch(() => {}); // the ribbon comes with the editor bundle
		check('(mn) "Mehr" at the note head, "Anhang" on the tab "Einfügen"', await more.count() === 1 && await page.locator('#reader .head #attach-btn').count() === 0
			&& (await page.locator('#edit-wys [data-cmd="attach"]').count() === 1 || !(await page.locator('#edit-wys').isVisible())), // (Markdown mode: no ribbon)
			await page.evaluate(() => JSON.stringify({ rb: !!document.querySelector('#edit-wys .n4a-rb'), wys: !document.getElementById('edit-wys')?.hidden, note: document.getElementById('edit-wys-note')?.textContent })));
		await more.click();
		const mt = (await menuTexts()).map(t => t.replace(/\s+/g, ' ').trim());
		// updated on purpose (B16): "Leseansicht" (from the editor) and "Drucken / als PDF" came first in the menu
		check('(mn) Mehr: Leseansicht, Drucken / als PDF, Verschieben …, Tags bearbeiten, Anhang einfügen …, Seitenverlauf, In den Papierkorb … (no export without test features)',
			// updated on purpose (B31): "In Joplin öffnen" and "Link kopieren" first (in the editor no longer in the row)
			JSON.stringify(mt) === JSON.stringify(['In Joplin öffnen', 'Link kopieren', 'Leseansicht', 'Drucken / als PDF', 'Verschieben …', 'Tags bearbeiten', 'Anhang einfügen …', 'Seitenverlauf', 'In den Papierkorb …']), JSON.stringify(mt));
		check('(mn) the trash entry is red and after a separator', await page.locator('.cmenu .sep + button.red').count() === 1);
		await shot('write-mn.png');
		await page.keyboard.press('Escape');
		await page.waitForFunction(() => document.activeElement?.id === 'more-btn', null, { timeout: 3000 }).catch(() => {}); // focus moves after the close
		check('(mn) Escape: focus back on "Mehr"', await page.evaluate(() => document.activeElement?.id) === 'more-btn');
		// tags
		await page.locator('#tag-add').click();
		const q = page.locator('#tg-q');
		check('(tg) "＋ Tag" opens the combobox, focused', await q.getAttribute('role') === 'combobox' && await page.evaluate(() => document.activeElement?.id) === 'tg-q');
		await q.fill('gar');
		const opts = (await page.locator('#tg-l [role=option]').allInnerTexts()).map(t => t.replace(/\s+/g, ''));
		check('(tg) suggests existing tags with counts (singular), and "Neuen Tag … anlegen"', opts[0] === '#garten2Notizen' && opts[1] === '#gartenhaus1Notiz' && opts[2] === 'NeuenTag„gar“anlegen', JSON.stringify(opts));
		await shot('write-tg.png');
		await q.press('Enter');
		await until(async () => postsTo(/\/tags$/).length > 0);
		check('(tg) Enter adds the first suggestion', postsTo(/\/tags$/).length === 1 && body(postsTo(/\/tags$/)[0]).add === I.G, JSON.stringify(postsTo(/\/tags$/)));
		check('(tg) the tag shows at the note with ×', await until(async () => await page.locator(`#note-tags [data-tag="${I.G}"]`).count() === 1 && await page.locator('#note-tags button.rm').count() >= 1));
		await q.fill('Neuer Tag');
		await q.press('ArrowDown').catch(() => {});
		const created = page.locator('#tg-l [role=option]', { hasText: 'Neuen Tag „Neuer Tag“ anlegen' });
		check('(tg) a new name offers "Neuen Tag „…“ anlegen"', await created.count() === 1);
		await created.click();
		await until(async () => postsTo(/\/tags$/).length > 1);
		check('(tg) creating sends {create}', body(postsTo(/\/tags$/)[1]).create === 'Neuer Tag', JSON.stringify(postsTo(/\/tags$/)));
		await page.keyboard.press('Escape');
		check('(tg) Escape closes, focus back on "＋ Tag"', await page.locator('#tag-pop').count() === 0 && await page.evaluate(() => document.activeElement?.id) === 'tag-add');
		await page.locator(`#note-tags .tagx:has([data-tag="${I.G}"]) button.rm`).click();
		await until(async () => postsTo(/\/tags$/).length > 2);
		check('(tg) × removes the tag from this note', body(postsTo(/\/tags$/)[2]).remove === I.G);
		if (!MOCK) await sleep(500);
		// trash dialog of a notebook (only asked here, cancelled): what goes along
		await page.locator(`#tree .node:has(button.go[data-folder="${I.S}"])`).click({ button: 'right' });
		await page.locator('.cmenu button', { hasText: 'In den Papierkorb' }).click();
		const dn = page.locator('#del-dlg');
		const dnText = await dn.innerText().catch(() => '');
		check('(del2) names what goes along', /Notizbuch „Sub“ in den Papierkorb/.test(dnText) && /1 Notiz\b/.test(dnText) && /1 Unter-Notizbuch\b/.test(dnText) && /Standard: 90 Tage/.test(dnText) && !/30 Tage/.test(dnText), dnText);
		check('(del2) alertdialog, focus on "Abbrechen"', await dn.getAttribute('role') === 'alertdialog' && await page.evaluate(() => document.activeElement?.textContent) === 'Abbrechen');
		await shot('write-del2.png');
		await page.keyboard.press('Escape');
		check('(del2) Escape cancels', await page.locator('#del-dlg').count() === 0 && postsTo(/^folder\/[0-9a-f]{32}\/trash$/).length === 0);
		// move by dialog
		await more.click();
		await page.locator('.cmenu button', { hasText: 'Verschieben' }).click();
		const mv = page.locator('#mv-dlg');
		await mv.waitFor();
		const cur = mv.locator(`input[name=pk][value="${I.P}"]`);
		check('(mv2) the hint names the undo in the message', /Rückgängig: in der Meldung danach oder erneut verschieben/.test(await mv.innerText()));
		check('(mv2) dialog: search, the current notebook marked and disabled', await page.locator('#mv-q').count() === 1 && await cur.isDisabled()
			&& /jetzt hier/.test(await mv.locator(`label:has(input[value="${I.P}"])`).innerText()));
		await page.fill('#mv-q', 'Priv');
		check('(mv2) the search narrows the notebooks', await mv.locator(`label:has(input[value="${I.S}"])`).isHidden() && await mv.locator(`label:has(input[value="${I.Q}"])`).isVisible());
		await mv.locator(`input[value="${I.Q}"]`).check();
		check('(mv2) the button names the target', /Nach „Privat“ verschieben/.test(await page.locator('#mv-ok').innerText()));
		await shot('write-mv2.png');
		await page.locator('#mv-ok').click();
		await until(async () => postsTo(/^note\/[0-9a-f]{32}\/move$/).length > 0);
		const m1 = postsTo(/^note\/[0-9a-f]{32}\/move$/);
		check('(mv2) moves the note', m1.length === 1 && m1[0].url === `note/${I.A}/move` && body(m1[0]).folder === I.Q, JSON.stringify(m1));
		const toast = page.locator('#toast');
		check('(mv3) toast "… nach „Privat“ verschoben" with "Rückgängig"', await until(async () => /„Kickoff Nordlicht“ nach „Privat“ verschoben/.test(await toast.innerText().catch(() => '')) && await toast.locator('button', { hasText: 'Rückgängig' }).count() === 1), await toast.innerText().catch(() => ''));
		if (!MOCK) check('(mv2) the file has the new notebook', await until(async () => field(disk(I.A), 'parent_id') === I.Q));
		await shot('write-mv3.png');
		check('(mv3) the message names the key: "Rückgängig: Strg+Z"', /Rückgängig: Strg\+Z/.test(await toast.innerText().catch(() => '')), await toast.innerText().catch(() => ''));
		await toast.locator('button', { hasText: 'Rückgängig' }).click();
		await until(async () => postsTo(/^note\/[0-9a-f]{32}\/move$/).length > 1);
		check('(mv3) "Rückgängig" moves it back (from)', body(postsTo(/^note\/[0-9a-f]{32}\/move$/)[1]).folder === I.P);
		if (!MOCK) check('(mv3) back in Projekt on disk', await until(async () => field(disk(I.A), 'parent_id') === I.P));

		// ---- C2 drag (desktop) ----
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await page.locator(`#list .row[data-note="${I.B}"]`).waitFor();
		// the notebook's actions without a right click (iOS: no contextmenu on a long press; keyboard)
		const nbMore = page.locator('#crumb #nb-more');
		check('(nbm) "⋯" next to the path: "Notizbuch-Aktionen", a menu button', await nbMore.count() === 1 && await nbMore.getAttribute('aria-label') === 'Notizbuch-Aktionen' && await nbMore.getAttribute('aria-haspopup') === 'menu');
		await nbMore.focus();
		await page.keyboard.press('Enter');
		const nbm = await page.locator('.cmenu button').allInnerTexts().catch(() => []);
		check('(nbm) it opens the notebook menu (sub-notebook, move, trash), focus inside', nbm.includes('Neues Unter-Notizbuch …') && nbm.includes('Verschieben …') && nbm.includes('In den Papierkorb …')
			&& await nbMore.getAttribute('aria-expanded') === 'true' && await page.evaluate(() => !!document.activeElement?.closest('.cmenu')), JSON.stringify(nbm));
		await page.keyboard.press('Escape');
		await page.waitForFunction(() => document.activeElement?.id === 'nb-more', null, { timeout: 3000 }).catch(() => {});
		check('(nbm) Escape: closed, focus back on "⋯"', await page.locator('.cmenu').count() === 0 && await page.evaluate(() => document.activeElement?.id) === 'nb-more' && await nbMore.getAttribute('aria-expanded') === 'false');
		// ---- E rename a notebook (notebook menu), "Rückgängig" in the message ----
		await nbMore.click();
		await page.locator('.cmenu button', { hasText: 'Umbenennen' }).click();
		const rn = page.locator('#rn-dlg');
		check('(rn) "Umbenennen …": a dialog with the current name, selected', await rn.waitFor({ timeout: 5000 }).then(() => true, () => false)
			&& await page.locator('#rn-name').inputValue() === 'Projekt' && /Notizbuch „Projekt“ umbenennen/.test(await rn.innerText())
			&& await page.evaluate(() => document.activeElement?.id === 'rn-name' && document.activeElement.selectionEnd - document.activeElement.selectionStart === 7));
		check('(rn) the same name: "Umbenennen" disabled', await page.locator('#rn-ok').isDisabled());
		check('(rn) the dialog has its (i) help: "Hilfe: Notizbuch umbenennen"', await rn.locator('.dh .hlp[data-help="rename"]').getAttribute('aria-label').catch(() => '') === 'Hilfe: Notizbuch umbenennen');
		await page.locator('#rn-name').fill('Projekt 2027');
		await shot('write-rename.png');
		await page.keyboard.press('Enter');
		await until(async () => postsTo(/^folder\/[0-9a-f]{32}\/rename$/).length > 0);
		const rp = postsTo(/^folder\/[0-9a-f]{32}\/rename$/);
		check('(rn) Enter: rename request with the old name (changed-elsewhere guard)', rp[0]?.url === `folder/${I.P}/rename` && body(rp[0]).title === 'Projekt 2027' && body(rp[0]).from === 'Projekt', JSON.stringify(rp));
		const rnToast = page.locator('#toast');
		check('(rn) message "„Projekt“ umbenannt in „Projekt 2027“" with "Rückgängig", dialog closed', await until(async () => /„Projekt“ umbenannt in „Projekt 2027“/.test(await rnToast.innerText().catch(() => ''))
			&& await rnToast.locator('button', { hasText: 'Rückgängig' }).count() === 1) && await rn.count() === 0, await rnToast.innerText().catch(() => ''));
		if (!MOCK) {
			check('(rn) on disk: the new title', await until(async () => disk(I.P).startsWith('Projekt 2027\n\n')));
			check('(rn) the tree shows the new name', await until(async () => (await page.locator(`#tree button.go[data-folder="${I.P}"]`).innerText().catch(() => '')).includes('Projekt 2027')));
		}
		await rnToast.locator('button', { hasText: 'Rückgängig' }).click();
		await until(async () => postsTo(/^folder\/[0-9a-f]{32}\/rename$/).length > 1);
		const rp2 = postsTo(/^folder\/[0-9a-f]{32}\/rename$/)[1];
		check('(rn) "Rückgängig" renames it back, guarded by the new name', body(rp2 || {}).title === 'Projekt' && body(rp2 || {}).from === 'Projekt 2027', JSON.stringify(rp2));
		if (!MOCK) check('(rn) on disk: the old title again', await until(async () => disk(I.P).startsWith('Projekt\n\n')));
		check('(mv1) note rows and notebooks are draggable (fine pointer)', await page.locator(`#list .row[data-note="${I.B}"]`).getAttribute('draggable') === 'true'
			&& await page.locator(`#tree .node:has(button.go[data-folder="${I.S}"])`).getAttribute('draggable') === 'true');
		const dragTo = async (src, dst, inspect) => {
			await src.hover();
			await page.mouse.down();
			const b = await dst.boundingBox();
			await page.mouse.move(b.x + 20, b.y + b.height / 2, { steps: 6 });
			await page.mouse.move(b.x + 24, b.y + b.height / 2, { steps: 2 });
			const r = inspect ? await inspect() : null;
			await page.mouse.up();
			return r;
		};
		const posts0 = posts.length;
		const seen = await dragTo(page.locator(`#list .row[data-note="${I.B}"]`), page.locator(`#tree .node:has(button.go[data-folder="${I.Q}"])`), async () => ({
			drop: await page.locator(`#tree .node.drop:has(button.go[data-folder="${I.Q}"])`).count(), tip: await page.locator('#droptip').innerText().catch(() => '') }));
		await shot('write-mv1.png');
		check('(mv1) while dragging: the target is highlighted, tip "Verschieben nach „Privat“"', seen.drop === 1 && /Verschieben nach „Privat“/.test(seen.tip), JSON.stringify(seen));
		await until(async () => posts.length > posts0);
		const m2 = posts.slice(posts0).filter(p => /\/move$/.test(p.url));
		check('(mv1) dropping a note on a notebook moves it', m2.length === 1 && m2[0].url === `note/${I.B}/move` && body(m2[0]).folder === I.Q, JSON.stringify(m2));
		if (!MOCK) check('(mv1) on disk', await until(async () => field(disk(I.B), 'parent_id') === I.Q));
		await sleep(400);
		const posts1 = posts.length;
		const tiefNode = page.locator(`#tree .node:has(button.go[data-folder="${I.S2}"])`);
		await page.locator(`#tree .node:has(button.go[data-folder="${I.P}"]) .tw[aria-expanded="false"]`).click().catch(() => {});
		await page.locator(`#tree .node:has(button.go[data-folder="${I.S}"]) .tw[aria-expanded="false"]`).click().catch(() => {});
		await tiefNode.waitFor({ timeout: 5000 }).catch(() => {});
		const seen2 = await dragTo(page.locator(`#tree .node:has(button.go[data-folder="${I.S}"])`), tiefNode, async () => ({ drop: await page.locator('#tree .node.drop').count() }));
		await sleep(600);
		check('(mv1) a notebook onto its own sub-notebook: refused before any request (no cycle)', seen2.drop === 0 && posts.slice(posts1).filter(p => /move$/.test(p.url)).length === 0, JSON.stringify(seen2));
		const posts2 = posts.length;
		await dragTo(page.locator(`#tree .node:has(button.go[data-folder="${I.S2}"])`), page.locator(`#tree .node:has(button.go[data-folder="${I.Q}"])`));
		await until(async () => posts.length > posts2);
		const m3 = posts.slice(posts2).filter(p => /\/move$/.test(p.url));
		check('(mv1) a notebook onto another notebook moves it', m3.length === 1 && m3[0].url === `folder/${I.S2}/move` && body(m3[0]).parent === I.Q, JSON.stringify(m3));
		if (!MOCK) check('(mv1) notebook on disk', await until(async () => field(disk(I.S2), 'parent_id') === I.Q));
		// the message stays while the pointer is on it; Ctrl+Z (not in a text field) undoes
		await until(async () => /„Tief“ nach „Privat“ verschoben/.test(await toast.innerText().catch(() => '')));
		await toast.hover();
		await sleep(10600);
		check('(mv3) the message stays while hovered (> 10 s)', await toast.isVisible());
		await page.mouse.move(5, 5);
		await page.evaluate(() => document.activeElement?.blur?.());
		const posts3 = posts.length;
		await page.keyboard.press('Control+z');
		await until(async () => posts.length > posts3);
		const m4 = posts.slice(posts3).filter(p => /\/move$/.test(p.url));
		check('(mv3) Ctrl+Z outside a text field undoes the last move', m4.length === 1 && m4[0].url === `folder/${I.S2}/move` && body(m4[0]).parent === I.S, JSON.stringify(m4));
		if (!MOCK) check('(mv3) Ctrl+Z: back in Sub on disk', await until(async () => field(disk(I.S2), 'parent_id') === I.S));
		await until(async () => /„Tief“ nach „Sub“ verschoben/.test(await toast.innerText().catch(() => '')));
		// a dialog hides the message (it lay above the dialog); the create dialog says how to rename
		await page.locator('#new-btn').click();
		await page.locator('.cmenu button', { hasText: 'Neues Notizbuch' }).click();
		await page.locator('#nb-dlg').waitFor();
		check('(13) an open dialog hides the message', await toast.isHidden());
		check('(10) the create dialog: "Umbenennen geht später im Menü des Notizbuchs."', (await page.locator('#nb-rename').innerText().catch(() => '')) === 'Umbenennen geht später im Menü des Notizbuchs.');
		await page.keyboard.press('Escape');
		check('(mv3) Ctrl+Z with the message gone: nothing', await (async () => { const k = posts.length; await page.keyboard.press('Control+z'); await sleep(500); return posts.slice(k).filter(p => /\/move$/.test(p.url)).length === 0; })());

		// ---- C4 upload dialog (read mode: append=1) ----
		await openNote(I.A);
		await menuItem('Leseansicht'); // updated on purpose (B16): the note opens in the editor; the reading view on request
		await page.locator('#rmain > iframe').waitFor({ timeout: 15000 });
		await page.locator('#attach-btn').click();
		const up = page.locator('#up-dlg');
		await up.waitFor();
		const keep = page.locator('#up-keep');
		check('(up1) drop zone, "Dateien wählen", switch "Bilddaten behalten" on (default) with the honest hint',
			await up.locator('.drop').count() === 1 && await up.locator('button', { hasText: 'Dateien wählen' }).count() === 1
			&& await keep.getAttribute('aria-checked') === 'true' && /Note4ALL entfernt diese Daten vor dem Speichern/.test(await up.innerText()));
		await shot('write-up1.png');
		const prefReq = page.waitForRequest(r => /\/api\/prefs$/.test(r.url()) && r.method() === 'POST', { timeout: 5000 }).catch(() => null);
		await keep.click();
		const pr = await prefReq;
		check('(up1) switching it off is remembered (POST api/prefs {keepMeta:false})', !!pr && JSON.parse(pr.postData() || '{}').keepMeta === false);
		await up.locator('input[type=file]').first().setInputFiles([{ name: 'foto.png', mimeType: 'image/png', buffer: PNG },
			{ name: 'formular.html', mimeType: 'text/html', buffer: Buffer.from('<p>x</p>') }]);
		await until(async () => await up.locator('ul.files li').count() === 2 && !(await up.locator('#up-done').isDisabled()), 10000);
		const lis = (await up.locator('ul.files li').allInnerTexts()).map(t => t.replace(/\s+/g, ' '));
		check('(up2) progress per file: the picture inserted, the HTML file refused with the tip', /foto\.png.*✓ eingefügt/.test(lis[0]) && /formular\.html.*nicht eingefügt.*als PDF speichern/.test(lis[1]), JSON.stringify(lis));
		const at1 = postsTo(/\/attach\?/);
		check('(up2) one request per file, keep=0 append=1, the file name in the URL', at1.length === 2 && at1.every(p => /keep=0/.test(p.url) && /append=1/.test(p.url)) && /name=foto\.png/.test(at1[0].url), JSON.stringify(at1.map(p => p.url)));
		await shot('write-up2.png');
		await up.locator('#up-done').click();
		check('(up2) "Fertig" closes the dialog', await until(async () => await page.locator('#up-dlg').count() === 0));
		if (!MOCK) check('(up2) the note links the picture (append)', await until(async () => /!\[foto\.png\]\(:\/[0-9a-f]{32}\)/.test(disk(I.A))), disk(I.A).split('\n\nid: ')[0].slice(-200) + ' | ' + answers.join(' ; '));
		await keep.count(); // (gone)

		// ---- C4 paste into the editor (append=0, markdown at the cursor) ----
		await menuItem('Im Editor öffnen'); // updated on purpose (B16): before, "Bearbeiten"
		await page.locator('#edit-body').waitFor();
		await page.evaluate(() => { const t = document.getElementById('edit-body'); t.focus(); t.setSelectionRange(0, 0); });
		const before = postsTo(/\/attach\?/).length;
		await page.evaluate(hex => {
			const b = new Uint8Array(hex.match(/../g).map(h => parseInt(h, 16)));
			const dt = new DataTransfer();
			dt.items.add(new File([b], 'screenshot.png', { type: 'image/png' }));
			document.getElementById('edit-body').dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
		}, PNG.toString('hex'));
		await until(async () => postsTo(/\/attach\?/).length > before && /!\[screenshot\.png\]\(:\/[0-9a-f]{32}\)/.test(await page.locator('#edit-body').inputValue()), 10000);
		const pa = postsTo(/\/attach\?/).slice(before);
		const val = await page.locator('#edit-body').inputValue();
		check('(C4) a pasted screenshot is uploaded with append=0 and inserted at the cursor', pa.length === 1 && /append=0/.test(pa[0].url) && /^!\[screenshot\.png\]\(:\/[0-9a-f]{32}\)/.test(val), JSON.stringify(pa.map(p => p.url)) + ' ' + val.slice(0, 60) + ' | ' + answers.slice(-1).join('') + ' | ' + (await page.locator('#up-dlg').innerText().catch(() => 'no dialog')).slice(0, 300));
		await menuItem('Leseansicht').catch(() => {}); // updated on purpose (B16): before, "Fertig"
		await sleep(1500);
		await page.locator('#leave-discard').click({ timeout: 3000 }).catch(() => {});

		// ---- W + C: attachments in the formatted editor (toolbar, paste, drop; "Bilddaten behalten"), move while editing ----
		occ('user:setting', '--delete', USER, 'note4all', 'online_editor'); // the default: formatted
		const wpm = page.locator('#n4a-pm');
		const bNb = MOCK ? I.P : I.Q, bTo = MOCK ? I.Q : I.P; // B lies in "Privat" after mv1 (MOCK: still in "Projekt")
		await ready();
		await page.locator(`#tree button.go[data-folder="${bNb}"]`).click();
		await page.locator(`#list .row[data-note="${I.B}"]`).click();
		await wpm.waitFor({ timeout: 20000 }); // updated on purpose (B16): before, the reading view and a click on "Bearbeiten"
		await sleep(400);
		/** The note's Markdown as the editor would save it (through the Markdown switch and back). */
		const mdNow = async () => {
			await page.locator('#edit-mode-md').click();
			const v = await page.locator('#edit-body').inputValue();
			await page.locator('#edit-mode-wys').click();
			await wpm.waitFor();
			return v;
		};
		const RID = MOCK ? RES : '[0-9a-f]{32}';
		const att = () => postsTo(/\/attach\?/);
		const fileIn = async (sel, name) => page.locator(sel).first().setInputFiles([{ name, mimeType: 'image/png', buffer: PNG }]);
		const dispatchFiles = async (type, name) => page.evaluate(([type, name, hex]) => {
			const b = new Uint8Array(hex.match(/../g).map(h => parseInt(h, 16)));
			const dt = new DataTransfer();
			dt.items.add(new File([b], name, { type: 'image/png' }));
			const t = document.getElementById('n4a-pm');
			const p = t.querySelector('p'), r = p.getBoundingClientRect();
			const ev = type === 'paste' ? new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true })
				: new DragEvent('drop', { dataTransfer: dt, bubbles: true, cancelable: true, clientX: r.left + 2, clientY: r.top + r.height / 2 });
			t.dispatchEvent(ev);
			return ev.defaultPrevented;
		}, [type, name, PNG.toString('hex')]);
		const tbAttach = page.locator('#edit-wys button[data-cmd="attach"]');
		check('(W+C) the toolbar has "Datei anhängen"', await tbAttach.count() === 1);
		await wpm.click();
		await page.keyboard.press('Control+End');
		let k = att().length;
		await page.locator('#edit-wys [role=tab][data-tab="insert"]').click(); // updated on purpose (B31): on the tab "Einfügen"
		await tbAttach.click();
		const wup = page.locator('#up-dlg');
		check('(W+C) it opens the attachment dialog with "Bilddaten behalten" as remembered (off)', await wup.waitFor({ timeout: 5000 }).then(() => true, () => false)
			&& await page.locator('#up-keep').getAttribute('aria-checked') === 'false');
		await fileIn('#up-dlg input[type=file]', 'foto.png');
		await until(async () => att().length > k && await page.locator('#up-dlg').count() === 0, 10000);
		const w1 = att().slice(k);
		check('(W+C) toolbar upload: one request, append=0, keep=0 (switch off)', w1.length === 1 && /append=0/.test(w1[0].url) && /keep=0/.test(w1[0].url), JSON.stringify(w1.map(p => p.url)));
		check('(W+C) the picture is shown in the editor', await until(async () => await wpm.locator('img[src*="/res/"]').count() >= 1, 5000));
		let wmd = await mdNow();
		check('(W+C) inserted at the cursor (end of the text, own paragraph)', new RegExp(`^Mit Anna\\.\\n\\n!\\[foto\\.png\\]\\(:/${RID}\\)\\n?$`).test(wmd), JSON.stringify(wmd));
		// paste at the start
		await wpm.locator('p', { hasText: 'Mit Anna.' }).click({ position: { x: 2, y: 5 } });
		await page.keyboard.press('Control+Home');
		await sleep(300);
		k = att().length;
		check('(W+C) a pasted screenshot is taken by the page (the browser does not insert it)', await dispatchFiles('paste', 'screenshot.png') === true);
		await until(async () => att().length > k && await page.locator('#up-dlg').count() === 0, 10000);
		await sleep(300);
		const w2 = att().slice(k);
		check('(W+C) paste: exactly one upload, append=0, keep=0 (the remembered setting)', w2.length === 1 && /append=0/.test(w2[0].url) && /keep=0/.test(w2[0].url) && /name=screenshot\.png/.test(w2[0].url), JSON.stringify(w2.map(p => p.url)));
		wmd = await mdNow();
		check('(W+C) paste: inserted at the cursor (start), nothing else changed', new RegExp(`^!\\[screenshot\\.png\\]\\(:/${RID}\\)\\n\\nMit Anna\\.\\n\\n!\\[foto\\.png\\]\\(:/${RID}\\)\\n?$`).test(wmd), JSON.stringify(wmd));
		check('(W+C) no blob: or data: picture in the editor or the text', await wpm.locator('img[src^="blob:"], img[src^="data:"]').count() === 0 && !/\]\((blob|data):/.test(wmd));
		// "Bilddaten behalten" on in the dialog: that upload and the next paste keep the data
		await wpm.click();
		await page.keyboard.press('Control+End');
		await page.locator('#edit-wys [role=tab][data-tab="insert"]').click(); // updated on purpose (B31): on the tab "Einfügen"
		await tbAttach.click();
		await wup.waitFor();
		await page.locator('#up-keep').click();
		k = att().length;
		await fileIn('#up-dlg input[type=file]', 'mitdaten.png');
		await until(async () => att().length > k && await page.locator('#up-dlg').count() === 0, 10000);
		check('(W+C) switch on in the dialog: keep=1', att().slice(k).length === 1 && /keep=1/.test(att().slice(k)[0].url), JSON.stringify(att().slice(k).map(p => p.url)));
		k = att().length;
		await dispatchFiles('drop', 'gezogen.png');
		await until(async () => att().length > k && await page.locator('#up-dlg').count() === 0, 10000);
		await sleep(300);
		const w3 = att().slice(k);
		check('(W+C) a file dropped into the editor: one upload, append=0, keep=1 (remembered)', w3.length === 1 && /append=0/.test(w3[0].url) && /keep=1/.test(w3[0].url) && /name=gezogen\.png/.test(w3[0].url), JSON.stringify(w3.map(p => p.url)));
		wmd = await mdNow();
		check('(W+C) drop: inserted where it was dropped (first paragraph), the rest unchanged', new RegExp(`!\\[gezogen\\.png\\]\\(:/${RID}\\)`).test(wmd)
			&& wmd.indexOf('gezogen.png') < wmd.indexOf('Mit Anna.') && /Mit Anna\.\n\n!\[foto\.png\]/.test(wmd) && /!\[mitdaten\.png\]\(:\/[0-9a-f]{32}\)\n?$/.test(wmd), JSON.stringify(wmd));
		const want = wmd;
		if (!MOCK) check('(W+C) autosave writes exactly that text', await until(async () => disk(I.B).split('\n\nid: ')[0].replace(/^[^\n]*\n\n/, '') === want.replace(/\n$/, ''), 15000),
			JSON.stringify(disk(I.B).split('\n\nid: ')[0].slice(-200)));
		await shot('write-wys-attach.png');

		// move the note while it is open in the editor, with an autosave on its way: the move waits for it, the editor
		// keeps the text, names the new notebook, and its next save is not stopped as "changed elsewhere"
		await until(async () => /Gespeichert/.test(await page.locator('#edit-dirty').innerText()), 15000);
		const times = {};
		const saveRe = new RegExp(`/api/note/${I.B}$`);
		await page.route(saveRe, async r => { if (r.request().method() !== 'POST') return r.continue(); times.saveHeld = Date.now(); await sleep(3000); times.saveSent = Date.now(); return r.continue(); });
		const onResp = r => { if (saveRe.test(r.url()) && r.request().method() === 'POST' && !times.saveDone) times.saveDone = Date.now(); };
		const onReq = r => { if (/\/note\/[0-9a-f]{32}\/move$/.test(r.url()) && !times.move) times.move = Date.now(); };
		page.on('response', onResp); page.on('request', onReq);
		await wpm.click();
		await page.keyboard.press('Control+End');
		await page.keyboard.type(' x');
		await until(async () => !!times.saveHeld, 8000);
		await page.locator(`#list .row[data-note="${I.B}"]`).click({ button: 'right' });
		await page.locator('.cmenu button', { hasText: 'Verschieben' }).click();
		await page.locator('#mv-dlg').waitFor();
		await page.locator(`#mv-dlg input[name=pk][value="${bTo}"]`).check();
		await page.locator('#mv-ok').click();
		await until(async () => !!times.move && !!times.saveDone, 12000);
		page.off('response', onResp); page.off('request', onReq);
		await page.unroute(saveRe);
		check('(W+C) a move of the open note waits for the save on its way', !!times.move && !!times.saveDone && times.move >= times.saveDone, JSON.stringify(times));
		const toName = bTo === I.P ? 'Projekt' : 'Privat';
		// updated on purpose (B22): before, the head line "Bearbeiten · im Notizbuch …" (.head .m); now the path in #note-meta
		check('(W+C) after the move the editor is still open and names the new notebook', await wpm.isVisible()
			&& await until(async () => (await page.locator('#reader #note-meta #note-nb').innerText().catch(() => '')).includes(toName), 5000), await page.locator('#reader #note-meta').innerText().catch(() => ''));
		check('(W+C) the move dialog gave the focus back (not into the text)', await page.evaluate(() => !document.getElementById('n4a-pm')?.contains(document.activeElement)));
		await wpm.click();
		await page.keyboard.press('Control+End');
		await sleep(200);
		await page.keyboard.type(' y');
		await until(async () => !/^Gespeichert/.test(await page.locator('#edit-dirty').innerText()), 3000);
		const savedY = await until(async () => /Gespeichert/.test(await page.locator('#edit-dirty').innerText()) && !(await page.locator('#edit-ascopy').count()), 15000);
		check('(W+C) the next save after the move is written (not stopped as changed elsewhere)', savedY && await page.locator('#edit-ascopy').count() === 0,
			await page.locator('#edit-dirty').innerText().catch(() => ''));
		if (!MOCK) check('(W+C) on disk: in the new notebook, with both edits', await until(async () => field(disk(I.B), 'parent_id') === bTo && /x y\n\nid: /.test(disk(I.B)), 10000),
			field(disk(I.B), 'parent_id') + ' ' + JSON.stringify(disk(I.B).split('\n\nid: ')[0].slice(-80)));
		// Ctrl+Z on the editor's own buttons (not a text field) is not the "Rückgängig" of the move message
		const kz = posts.length;
		// updated on purpose (B16): before, on "Fertig" (gone); now on the editor's switch "Automatisch speichern"
		await page.locator('#edit-auto').focus();
		await page.keyboard.press('Control+z');
		await sleep(600);
		check('(W+C) Ctrl+Z on a button of the editor does not undo the move', posts.slice(kz).filter(p => /\/move$/.test(p.url)).length === 0, JSON.stringify(posts.slice(kz).map(p => p.url)));
		// the view button closes its panel also when its text is clicked
		const vSpan = page.locator('#view-btn span').first();
		await vSpan.scrollIntoViewIfNeeded();
		const vClick = async () => { const bb = await vSpan.boundingBox(); await page.mouse.click(bb.x + bb.width / 2, bb.y + bb.height / 2); await sleep(250); };
		await vClick();
		const vOpen = await page.locator('#view-dlg').count();
		await vClick();
		check('(W) "Ansicht": a click on its text opens and closes the panel', vOpen === 1 && await page.locator('#view-dlg').count() === 0 && await page.locator('#view-btn').getAttribute('aria-expanded') === 'false');
		if (!MOCK) {
			// changed elsewhere (another device) while the editor is open, then moved: the editor must not take the moved
			// version as its own (its next save would overwrite that change); it stops, the change elsewhere stays
			await sleep(2600); // an autosave of the steps above (e.g. Ctrl+Z) is written before the change elsewhere
			await until(async () => /Gespeichert|Keine Änderungen/.test(await page.locator('#edit-dirty').innerText()), 10000);
			await page.locator(`#tree button.go[data-folder="${bTo}"]`).click(); // the list where the note is now
			await page.locator(`#list .row[data-note="${I.B}"]`).waitFor({ timeout: 8000 });
			const otherText = 'Von einem anderen Gerät geändert.';
			const ow = await page.evaluate(async ([id, text]) => {
				const tok = document.querySelector('[data-token]').dataset.token, h = { 'X-Note4ALL': '1', requesttoken: tok, 'Content-Type': 'application/json' };
				const src = await (await fetch('api/note/' + id + '/source', { headers: { 'X-Note4ALL': '1' }, cache: 'no-store' })).json();
				const r = await fetch('api/note/' + id, { method: 'POST', headers: h, body: JSON.stringify({ title: src.title, body: text, ver: src.ver, copy: false }) });
				return r.status;
			}, [I.B, otherText]);
			check('(W+C) setup: the note changed elsewhere', ow === 200 && disk(I.B).includes(otherText), String(ow));
			const kb = posts.length;
			await page.locator(`#list .row[data-note="${I.B}"]`).click({ button: 'right' });
			await page.locator('.cmenu button', { hasText: 'Verschieben' }).click();
			await page.locator('#mv-dlg').waitFor();
			await page.locator(`#mv-dlg input[name=pk][value="${bNb}"]`).check();
			await page.locator('#mv-ok').click();
			await until(async () => posts.slice(kb).some(p => /\/move$/.test(p.url)), 8000);
			await sleep(500);
			await wpm.click();
			await page.keyboard.press('Control+End');
			await sleep(200);
			await page.keyboard.type(' z');
			check('(W+C) changed elsewhere, then moved: the editor stops ("Meine Fassung als Kopie speichern")', await until(async () => await page.locator('#edit-ascopy').count() === 1, 9000),
				await page.locator('#edit-dirty').innerText().catch(() => ''));
			await sleep(3000);
			check('(W+C) changed elsewhere, then moved: the change elsewhere is not overwritten', disk(I.B).includes(otherText) && !/ z\n\nid: /.test(disk(I.B)), JSON.stringify(disk(I.B).split('\n\nid: ')[0].slice(-120)));
			await page.locator('#edit-reload').click();
			await sleep(800);
			await wpm.waitFor({ timeout: 20000 }); // updated on purpose (B16): before, a click on "Bearbeiten" after the reload
			// trash the note open in the editor (list menu) right after typing: the text is saved first, the editor closes
			await wpm.click();
			await page.keyboard.press('Control+End');
			await sleep(200);
			await page.keyboard.type(' vor dem Papierkorb');
			await page.locator(`#tree button.go[data-folder="${bNb}"]`).click();
			await page.locator(`#list .row[data-note="${I.B}"]`).click({ button: 'right' });
			await page.locator('.cmenu button', { hasText: 'In den Papierkorb' }).click();
			check('(W+C) trash while editing: the typed text is saved before the question', await until(async () => / vor dem Papierkorb\n\nid: /.test(disk(I.B)), 8000)
				&& await page.locator('#del-dlg').waitFor({ timeout: 8000 }).then(() => true, () => false), JSON.stringify(disk(I.B).split('\n\nid: ')[0].slice(-80)));
			await page.locator('#del-ok').click();
			await until(async () => Number(field(disk(I.B), 'deleted_time')) > 0, 8000);
			check('(W+C) trash while editing: the editor is closed', await until(async () => await page.locator('#edit-title').count() === 0 && await page.locator('#n4a-pm').count() === 0, 5000));
			await page.locator('#toast button', { hasText: 'Rückgängig' }).click();
			check('(W+C) undo: the note is back', await until(async () => Number(field(disk(I.B), 'deleted_time')) === 0, 8000));
			await sleep(800);
			await page.locator(`#tree button.go[data-folder="${bNb}"]`).click();
			await page.locator(`#list .row[data-note="${I.B}"]`).click();
			// updated on purpose (B16): before, "Bearbeiten" works again; now the note opens in the editor again
			check('(W+C) the note opens in the editor again afterwards', await wpm.waitFor({ timeout: 20000 }).then(() => true, () => false));
		}
		await menuItem('Leseansicht').catch(() => {}); // updated on purpose (B16): before, "Fertig"
		await sleep(800);
		// a new note, nothing typed yet: a paste does not upload (the note does not exist yet), it says why
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await page.locator('#notes-count').waitFor();
		await page.locator('#new-btn').click();
		await page.locator('.cmenu button', { hasText: 'Neue Notiz' }).click();
		await wpm.waitFor({ timeout: 20000 });
		k = att().length;
		await dispatchFiles('paste', 'zu-frueh.png');
		await sleep(800);
		check('(W+C) a new note not saved yet: no upload, a hint', att().length === k && /Erst Titel oder Text eingeben/.test(await page.locator('#toast').innerText().catch(() => '')),
			await page.locator('#toast').innerText().catch(() => ''));
		await menuItem('Leseansicht').catch(() => {}); // updated on purpose (B16): before, "Fertig"
		await sleep(500);
		occ('user:setting', USER, 'note4all', 'online_editor', 'markdown');

		// ---- C4 hashes from the note: #maps, #unlink= ----
		await openNote(I.A);
		await page.evaluate(() => { location.hash = '#maps'; });
		const md = page.locator('#maps-dlg');
		check('(img) #maps: dialog with OpenStreetMap, Google Maps, Apple Karten (no Nextcloud Maps unless installed), hint', await md.waitFor({ timeout: 5000 }).then(() => true, () => false)
			&& await md.locator('input[name=maps]').count() === 3 && /OpenStreetMap/.test(await md.innerText()) && /Koordinaten/.test(await md.innerText()));
		await md.locator('input[value=google]').check();
		const mapReq = page.waitForRequest(r => /\/api\/prefs$/.test(r.url()) && r.method() === 'POST', { timeout: 5000 }).catch(() => null);
		await page.locator('#maps-ok').click();
		const mq = await mapReq;
		check('(img) saves {maps:"google"}, the address is #note=… again', !!mq && JSON.parse(mq.postData() || '{}').maps === 'google' && await until(async () => page.url().endsWith('#note=' + I.A)));
		// updated on purpose (B16): the note is in the editor now; #unlink= comes from the picture menu of the reading view
		await menuItem('Leseansicht');
		await page.locator('#rmain > iframe').waitFor({ timeout: 15000 });
		await page.evaluate(([a, r]) => { location.hash = '#unlink=' + a + '/' + r; }, [I.A, I.R]);
		const ul = page.locator('#unlink-dlg');
		check('(imgrm) #unlink=: asks, says only the link goes', await ul.waitFor({ timeout: 5000 }).then(() => true, () => false) && /Joplin räumt/.test(await ul.innerText()));
		await shot('write-imgrm.png');
		await page.locator('#unlink-ok').click();
		await until(async () => postsTo(/\/unlink$/).length > 0);
		check('(imgrm) unlink with the resource id', postsTo(/\/unlink$/).length === 1 && postsTo(/\/unlink$/)[0].url === `note/${I.A}/unlink` && body(postsTo(/\/unlink$/)[0]).resource === I.R);
		check('(imgrm) the address is #note=… again', await until(async () => page.url().endsWith('#note=' + I.A)));
		if (!MOCK) check('(imgrm) the link is gone from the file', await until(async () => !disk(I.A).includes(':/' + I.R)));

		// ---- C5 trash: note (Mehr), notebook (context menu), the trash view ----
		occ('user:setting', USER, 'note4all', 'online_view', JSON.stringify({ lh: 'l', fs: 'l', ff: 'sans', w: 'full' })); // for the trash view (W)
		await openNote(I.C);
		await page.reload(); // the view settings come with the page
		await page.locator('#reader .edit #edit-title').waitFor({ timeout: 30000 }); // updated on purpose (B16): before, the reading view
		await page.locator('#more-btn').click();
		await page.locator('.cmenu button', { hasText: 'In den Papierkorb' }).click();
		const dl = page.locator('#del-dlg');
		check('(del1) asks: not deleted for good, Joplin deletes', await dl.waitFor({ timeout: 5000 }).then(() => true, () => false) && /nicht endgültig gelöscht/.test(await dl.innerText()) && /Endgültig löscht nur Joplin/.test(await dl.innerText())
			&& /in Joplin eingestellten Frist \(Standard: 90 Tage\)/.test(await dl.innerText()) && !/30 Tage/.test(await dl.innerText()));
		await shot('write-del1.png');
		await page.locator('#del-ok').click();
		await until(async () => postsTo(/^note\/[0-9a-f]{32}\/trash$/).length > 0);
		check('(del1) trash request', postsTo(/^note\/[0-9a-f]{32}\/trash$/).at(-1)?.url === `note/${I.C}/trash`); // (the W+C section trashed B before)
		check('(del1) the note is closed', await until(async () => await page.locator('#reader iframe, #reader .edit').count() === 0)); // updated on purpose (B16): the editor too
		if (!MOCK) check('(del1) deleted_time set in the file', await until(async () => Number(field(disk(I.C), 'deleted_time')) > 0));
		const trashNode = page.locator('#tree button.go[data-view="trash"]');
		check('(del3) "Papierkorb" at the bottom of the tree', await trashNode.count() === 1);
		await trashNode.click();
		await page.locator('#list .row[data-trash]').first().waitFor({ timeout: 8000 }).catch(() => {});
		const tl = await page.locator('#list').innerText();
		check('(del3) the trash list with the hint', /Endgültig löscht nur Joplin/.test(tl) && await page.locator('#list .row[data-trash]').count() >= 1, tl.slice(0, 200));
		const tid = MOCK ? I.B : I.C;
		await page.locator(`#list .row[data-trash="${tid}"] button.go`).click();
		check('(del3) a trashed note opens read only (?trash=1) with "Wiederherstellen"', await until(async () => /\?trash=1$/.test(await page.locator('#reader iframe').getAttribute('src').catch(() => '')))
			&& await page.locator('#untrash').count() === 1 && await page.locator('#reader .edit').count() === 0); // updated on purpose (B16): before, no "Bearbeiten"; now no editor
		await shot('write-del3.png');
		check('(W) the trashed note has the account\'s view settings (line spacing, font size)', await page.waitForFunction(() => {
			const b = document.querySelector('#reader iframe')?.contentDocument?.body;
			return !!b && b.style.lineHeight === '1.85' && b.style.fontSize === '17px';
		}, null, { timeout: 8000 }).then(() => true, () => false));
		await page.locator('#untrash').click();
		if (MOCK) {
			const pk = page.locator('#mv-dlg');
			check('(del3) 409 parent: asks for a notebook', await pk.waitFor({ timeout: 5000 }).then(() => true, () => false));
			await pk.locator(`input[value="${I.Q}"]`).check();
			await page.locator('#mv-ok').click();
			await until(async () => postsTo(/untrash$/).length > 1);
			check('(del3) untrash again with the folder', body(postsTo(/untrash$/)[1]).folder === I.Q, JSON.stringify(postsTo(/untrash$/)));
		} else {
			check('(del3) restored on disk', await until(async () => Number(field(disk(I.C), 'deleted_time')) === 0), field(disk(I.C), 'deleted_time'));
		}
		check('(del3) toast after restoring', await until(async () => /wiederhergestellt/.test(await page.locator('#toast').innerText().catch(() => ''))), await page.locator('#toast').innerText().catch(() => '') + ' | ' + JSON.stringify(postsTo(/untrash$/)));

		// ---- E: what went into the trash together without its notebook (an interrupted notebook trash): one entry ----
		const T0 = '1766224800000';
		if (!MOCK) { // the state an interrupted notebook trash leaves (made on the disk; the interruption itself: check-write.py)
			for (const id of [I.C, I.D]) {
				execFileSync('docker', ['exec', C, 'sed', '-i', `s/^deleted_time: 0$/deleted_time: ${T0}/`, `${DATA}/${USER}/files/Joplin/${id}.md`]);
				occ('files:scan', '--path', `/${USER}/files/Joplin/${id}.md`);
			}
		}
		const grow = page.locator(`#list .row[data-trash="g${T0}"]`);
		// the index sees a change made on the disk at its next step: open the trash again until it shows (at most 5 times)
		let tgSeen = false;
		for (let k = 0; k < 5 && !tgSeen; k++) {
			await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
			await trashNode.click();
			tgSeen = await grow.waitFor({ timeout: 4000 }).then(() => true, () => false);
		}
		check('(tg) the trash list: one entry "Zusammen in den Papierkorb gegangen: 2 Notizen" from the notebook', tgSeen
			&& /Zusammen in den Papierkorb gegangen: 2 Notizen/.test(await grow.innerText()) && (!MOCK || /Projekt/.test(await grow.innerText())),
			await page.locator('#list').innerText() + ' | disk ' + [I.C, I.D].map(id => field(disk(id), 'deleted_time')).join(',') + ' | ' + await page.evaluate(() => fetch('api/trash', { headers: { 'X-Note4ALL': '1' } }).then(r => r.text())));
		if (!MOCK) check('(tg) its notes are not listed alone', await page.locator(`#list .row[data-trash="${I.C}"], #list .row[data-trash="${I.D}"]`).count() === 0);
		await grow.locator('button.go').click();
		// critic 0.5 E3 M1: "stopped midway" only for a recorded run of the online view (MOCK: run true); made on the disk
		// (as Joplin's multi-select delete: one time, no run) it says "at the same moment"
		const tgText = MOCK ? /brach mittendrin ab: Diese Einträge kamen hinein/ : /im selben Moment in den Papierkorb, ohne ihr Notizbuch/;
		check('(tg) opened: what it is (run or not), its notes, "Wiederherstellen"', await until(async () => tgText.test(await page.locator('#reader').innerText().catch(() => '')))
			&& (MOCK || !/mittendrin ab:/.test(await page.locator('#reader').innerText()))
			&& (await page.locator('#tg-items li').allInnerTexts()).length === 2 && await page.locator('#untrash').count() === 1, await page.locator('#reader').innerText().catch(() => ''));
		check('(tg) each of them can also be restored alone', await page.locator('#tg-items button[data-restore]').count() === 2
			&& (await page.locator('#tg-items button[data-restore]').allInnerTexts()).every(t => t === 'Wiederherstellen'));
		await shot('write-trash-group.png');
		await page.locator('#untrash').click();
		await until(async () => postsTo(/^trash\/restore$/).length > 0);
		check('(tg) "Wiederherstellen": one request for the time', body(postsTo(/^trash\/restore$/)[0] || {}).time === T0, JSON.stringify(postsTo(/^trash\/restore$/)));
		check('(tg) message "Wiederhergestellt: 2 Notizen"', await until(async () => /Wiederhergestellt: 2 Notizen/.test(await page.locator('#toast').innerText().catch(() => ''))), await page.locator('#toast').innerText().catch(() => ''));
		if (!MOCK) check('(tg) on disk: both back', await until(async () => [I.C, I.D].every(id => Number(field(disk(id), 'deleted_time')) === 0)));

		// ---- B leftover: "Öffnen" after restoring as a note of its own ----
		await page.route(new RegExp(`/api/note/${I.A}/versions$`), r => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ available: true, versions: [
			{ rev: 'cur', time: 1766700000, size: 10, current: true }, { rev: '1766600000', time: 1766600000, size: 9 }] }) }));
		await page.route(new RegExp(`/api/note/${I.A}/versions/1766600000(\\?|$)`), r => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({
			title: 'Kickoff Nordlicht', body: 'alt', markup: 1, copyTitle: 'Kickoff Nordlicht (Fassung)', current: { title: 'Kickoff Nordlicht', body: 'neu', ver: 'x' } }) }));
		await page.route(new RegExp(`/api/note/${I.A}/restore$`), r => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ copied: true, copyId: I.D, copyTitle: 'Kickoff Nordlicht (Fassung)' }) }));
		await openNote(I.A);
		await page.locator('#history-btn').click();
		await page.locator('#hist .ver[data-rev="1766600000"]').click();
		await page.locator('#hist-restore').click();
		await page.locator('#hist-asnote').check();
		await page.locator('#hist-do').click();
		const op = page.locator('#toast button', { hasText: 'Öffnen' });
		check('(B) "als eigene Notiz": the toast has "Öffnen"', await op.waitFor({ timeout: 5000 }).then(() => true, () => false));
		await op.click().catch(() => {});
		check('(B) "Öffnen" opens the new note', await until(async () => page.url().endsWith('#note=' + I.D)));
		await page.unrouteAll({ behavior: 'ignoreErrors' }).catch(() => {});

		// ---- home screen "#new", share target ----
		const c0 = postsTo(/^create\/note$/).length;
		await page.goto('about:blank');
		await page.goto(ONLINE + '#new');
		check('(8) #new opens a new note, title focused', await page.locator('#edit-title').waitFor({ timeout: 15000 }).then(() => true, () => false)
			&& await until(async () => await page.evaluate(() => document.activeElement?.id) === 'edit-title'));
		check('(8) #new: no "shared" hint (nothing came from outside)', await page.locator('#st-hint').count() === 0);
		await page.goto('about:blank');
		await page.goto(ONLINE + '?st_title=Linsensuppe&st_text=Lecker&st_url=' + encodeURIComponent('https://example.org/suppe'));
		await page.locator('#edit-title').waitFor({ timeout: 15000 }).catch(() => {});
		const stTitle = await page.locator('#edit-title').inputValue().catch(() => '');
		const stBody = await page.locator('#edit-body').inputValue().catch(() => '');
		check('(8) share target: a new note prefilled with title, text and link', stTitle === 'Linsensuppe' && /Lecker/.test(stBody) && /https:\/\/example\.org\/suppe/.test(stBody), stTitle + ' | ' + stBody);
		check('(8) share target: a hint says where the text comes from (a shared link or app), not saved yet', await until(async () =>
			/^Aus einem geteilten Link oder einer anderen App übernommen – noch nicht gespeichert\. Prüf(e|en Sie) den Text, bevor (du|Sie) speicher(st|n)\.$/.test(await page.locator('#st-hint').innerText().catch(() => ''))),
			await page.locator('#st-hint').innerText().catch(() => '(no #st-hint)'));
		await sleep(3000);
		check('(8) share target: nothing created automatically', postsTo(/^create\/note$/).length === c0);
		const saveBtn = page.locator('#edit-save');
		check('(8) share target: "Speichern" is there', await saveBtn.count() === 1);
		await saveBtn.click().catch(() => {});
		check('(8) share target: created by "Speichern"', await until(async () => postsTo(/^create\/note$/).length === c0 + 1));
		// no notebook yet: the shared text is not dropped silently
		await page.goto('about:blank');
		await page.route(/\/api\/tree(\?|$)/, async r => { const res = await r.fetch(); const j = await res.json(); r.fulfill({ response: res, body: JSON.stringify({ ...j, folders: [], hidden: [] }) }); });
		await page.goto(ONLINE + '?st_title=Ohne&st_text=Buch');
		const nbMsg = page.locator('#nb-dlg #nb-msg');
		check('(11) share target without a notebook: the create dialog says the text was not saved', await nbMsg.waitFor({ timeout: 15000 }).then(() => true, () => false)
			&& /^Leg(e|en Sie) zuerst ein Notizbuch an – der geteilte Text wurde nicht gespeichert\.$/.test(await nbMsg.innerText()) && await page.locator('#edit-title').count() === 0,
			(await nbMsg.innerText().catch(() => '–')) + ' | ' + (await page.locator('body').innerText().catch(() => '')).slice(0, 300));
		await page.keyboard.press('Escape');
		await page.unrouteAll({ behavior: 'ignoreErrors' }).catch(() => {});

		// ---- phone: no drag, upload with camera; touch targets ----
		const phone = await browser.newContext({ locale: 'de-DE', viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, storageState: await ctx.storageState() });
		if (MOCK) await mock(phone);
		const pp = await phone.newPage();
		await pp.goto(ONLINE + '#note=' + I.A);
		await pp.locator('#more-btn').waitFor({ timeout: 30000 });
		check('(phone) note rows not draggable', await pp.locator('#list .row[draggable="true"]').count() === 0 && await pp.locator('#tree .node[draggable="true"]').count() === 0);
		// on a phone "Anhang" is in the menu "⋯" (0.5 M4)
		await pp.locator('#more-btn').click();
		await pp.locator('.cmenu button', { hasText: 'Anhang' }).click();
		const pu = pp.locator('#up-dlg');
		await pu.waitFor();
		check('(up1 phone) "Foto aufnehmen" (capture), "Aus Fotos", "Datei wählen"', await pu.locator('input[type=file][capture=environment][accept="image/*"]').count() === 1
			&& /Foto aufnehmen/.test(await pu.innerText()) && /Aus Fotos/.test(await pu.innerText()) && /Datei wählen/.test(await pu.innerText()) && await pu.locator('.drop').count() === 0);
		const small = await pu.locator('button:visible').evaluateAll(bs => bs.filter(b => b.getBoundingClientRect().height < 44).map(b => b.textContent.trim()));
		check('(phone) the dialog\'s buttons are at least 44 px high', small.length === 0, JSON.stringify(small));
		await pp.screenshot({ path: path.join(OUT, 'write-up1-phone.png') }).catch(() => {});
		await pp.keyboard.press('Escape');
		await pp.locator('#more-btn').click();
		const pm = await pp.locator('.cmenu button').evaluateAll(bs => bs.filter(b => b.getBoundingClientRect().height < 44).length);
		check('(phone) menu entries at least 44 px high', pm === 0, String(pm));
		await phone.close();

		// ---- editing off: no write entries ----
		occ('config:app:set', 'note4all', 'edit_enabled', '--value=no');
		// Nextcloud caches the app config for a few seconds (APCu): load again until the page says editing is off
		// updated on purpose (B16): while editing is still on (cache) the note opens in the editor
		for (let t = 0; t < 30; t++) { await openNote(I.A, 'any'); await page.reload(); await page.locator('#reader iframe, #reader .edit #edit-title').first().waitFor({ timeout: 30000 }); if (await page.evaluate(() => document.getElementById('n4o').dataset.edit) === '0') break; await sleep(1000); }
		check('(off) no "Neu", no "Anhang", no "＋ Tag", no "Mehr" (no test features)', await page.locator('#new-btn').count() === 0 && await page.locator('#attach-btn').count() === 0
			&& await page.locator('#tag-add').count() === 0 && !(await page.locator('#more-btn').isVisible())); // "⋯" only on a phone then (it holds the row's buttons)
		await page.locator(`#list .row[data-note="${I.A}"]`).click({ button: 'right' }).catch(() => {});
		const ctxm = await menuTexts();
		check('(off) note context menu without move/trash', !ctxm.some(t => /Verschieben|Papierkorb/.test(t)), JSON.stringify(ctxm));
		await page.keyboard.press('Escape');
		check('(off) notes and notebooks not draggable', await page.locator('[draggable="true"]').count() === 0);
		occ('config:app:set', 'note4all', 'edit_enabled', '--value=yes');
	} catch (e) {
		const st = await page.evaluate(() => ({ url: location.href.replace(/^.*\/online\//, ''), reader: document.getElementById('reader')?.innerText.slice(0, 160),
			src: document.querySelector('#reader iframe')?.getAttribute('src'), dialog: document.querySelector('.ov .dlg')?.id || '', dlgText: (document.querySelector('.ov .dlg')?.innerText || '').slice(0, 300), edit: !!document.getElementById('edit-body') })).catch(() => ({}));
		check('no exception (last: ' + at + ')', false, String(e).slice(0, 300) + ' | state ' + JSON.stringify(st));
	}
	check('no script errors on the page', errors.length === 0, errors.join(' | ').slice(0, 400));
	await browser.close();
	console.log(`${n - fails}/${n} browser checks passed${MOCK ? ' (MOCK: stage C routes answered by the contract)' : ''}`);
	process.exit(fails ? 1 : 0);
})();
