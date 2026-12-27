// Browser test of 0.5 stage B (mockup states vh1-vh4, bl) and of the A6 rendering fixes, headless Chromium via
// playwright-core. Run by tests/online/check-history.sh after its HTTP checks when PW and CHROME are set (its user 1;
// synthetic data of check-history.py --gen; note H has several versions by then).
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
const U1 = { user: process.env.USER_1, pass: process.env.PASS_1 };
const ONLINE = NC + '/index.php/apps/note4all/online/';
let fails = 0, n = 0, at = '';
const check = (name, ok, detail = '') => { n++; at = name; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const disk = id => { try { return execFileSync('docker', ['exec', C, 'cat', `${DATA}/${U1.user}/files/Joplin/${id}.md`], { encoding: 'utf8' }); } catch { return ''; } };
const files = () => execFileSync('docker', ['exec', C, 'ls', `${DATA}/${U1.user}/files/Joplin`], { encoding: 'utf8' }).split('\n').filter(Boolean);
const title = s => s.split('\n')[0];
const sleep = ms => new Promise(r => setTimeout(r, ms));
const until = async (fn, ms = 10000) => { for (let t = 0; t < ms; t += 200) { if (await fn()) return true; await sleep(200); } return false; };

(async () => {
	// view settings of the account (0.5 W): they apply to every view of a note, also the versions shown here
	occ('user:setting', U1.user, 'note4all', 'online_view', JSON.stringify({ lh: 'xl', fs: 'm', ff: 'serif', w: 'full' }));
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	// a time zone far from the server's (UTC): the copy's title must name the time the list shows (0.5 M5)
	const ctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Asia/Tokyo', viewport: { width: 1400, height: 850 } });
	const page = await ctx.newPage();
	const errors = [];
	page.on('pageerror', e => errors.push(String(e)));
	// only the app's pages count (Nextcloud's dashboard after the login asks for a user status a new user does not have: 404)
	page.on('console', m => { if (m.type() === 'error' && page.url().includes('/apps/note4all/')) errors.push(m.text()); });
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', U1.user);
	await page.fill('#password', U1.pass);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	// B16: "⋯ › Leseansicht" (from the editor) and "⋯ › Im Editor öffnen" (back)
	const menuItem = async label => {
		await page.locator('#more-btn').click();
		const it = page.locator('.cmenu [role=menuitem]', { hasText: label });
		const has = await it.count() > 0;
		if (has) await it.first().click(); else await page.keyboard.press('Escape');
		return has;
	};
	// updated on purpose (B16): a note opens straight in the editor (before: the reading view). want 'read': then
	// "⋯ › Leseansicht" (the note's frame with "Verlinkt von" is the reading view's). The same note again (same address,
	// no navigation): back into the editor by "⋯ › Im Editor öffnen".
	const openNote = async (id, want = 'edit') => {
		if (!(await page.evaluate(i => location.hash === '#note=' + i, id))) {
			await page.evaluate(() => document.querySelector('#reader .edit')?.setAttribute('data-was', '1')).catch(() => {});
			await page.goto(ONLINE + '#note=' + id);
		} else if (!(await page.locator('#reader .edit #edit-title').count())) await menuItem('Im Editor öffnen');
		await page.waitForFunction(i => location.hash === '#note=' + i && !!document.querySelector('#reader .edit:not([data-was]) #edit-title'), id, { timeout: 30000 });
		if (want === 'read') {
			await menuItem('Leseansicht');
			await page.waitForFunction(i => (document.querySelector('#rmain > iframe')?.getAttribute('src') || '').endsWith('note/' + i), id, { timeout: 30000 });
		}
	};
	const frame = () => page.frameLocator('#reader .rmain > iframe, #reader > iframe').first();
	const shot = async name => page.screenshot({ path: path.join(OUT, name) }).catch(() => {});

	// ---- B2: "Verlinkt von" below the note, a link opens the note ----
	await openNote(I.A, 'read');
	const bl = frame().locator('#n4a-backlinks');
	await bl.waitFor({ timeout: 15000 });
	const blText = await bl.innerText();
	check('(bl) "Verlinkt von (3)" below the note with titles and notebooks', /Verlinkt von \(3\)/.test(blText) && /Besprechung/.test(blText) && /Grosses Protokoll/.test(blText) && /Privat/.test(blText), blText);
	check('(bl) the search hint', /Suche: link:"Kickoff Nordlicht"/.test(blText), blText);
	await shot('history-bl-note.png');
	await frame().locator('#n4a-backlinks a', { hasText: 'Besprechung' }).click();
	// updated on purpose (B16): before, the note's reading view (its h2); now it opens in the editor (its title field)
	await page.waitForFunction(i => location.hash === '#note=' + i && !!document.querySelector('#reader .edit #edit-title'), I.B, { timeout: 15000 }).catch(() => {});
	check('(bl) a link in "Verlinkt von" opens that note in the online view (in the editor)', (await page.locator('#edit-title').inputValue().catch(() => '')).includes('Besprechung') && page.url().endsWith('#note=' + I.B), page.url());
	// sidebar: section "Verweise" with "Verlinkt mit …" (the open note) and "Ohne Verweise"
	await openNote(I.A);
	// updated on purpose (0.6 B21/B30): the section has its own header; its first entry is "Verweise auf diese Notiz (n)"
	// (the note's title in its tooltip), followed by the linking notes themselves
	const sec = page.locator('#tree #sechd-links', { hasText: 'Verweise' });
	check('(bl) sidebar section "Verweise"', await sec.count() === 1);
	const lw = page.locator('#linked-with > .node button.go').first();
	await page.waitForFunction(() => /\(\d+\)/.test(document.querySelector('#linked-with > .node')?.textContent || ''), null, { timeout: 15000 }).catch(() => {});
	check('(bl) "Verweise auf diese Notiz (3)" for the open note, its title in the tooltip', (await lw.innerText()).includes('Verweise auf diese Notiz (3)')
		&& (await lw.locator('.name').getAttribute('title')).includes('Verweise auf „Kickoff Nordlicht“'), await lw.innerText().catch(() => ''));
	await lw.click();
	await page.locator('#notes-count').waitFor();
	await page.waitForFunction(() => /\(3\)/.test(document.getElementById('notes-count')?.textContent || ''), null, { timeout: 15000 }).catch(() => {});
	const crumb = await page.locator('#crumb').innerText();
	check('(bl) the list: the 3 notes linking to it, crumb "Verweise › Verweise auf …"', /Verweise › Verweise auf „Kickoff Nordlicht“/.test(crumb)
		&& await page.locator('#list .row[data-note]').count() === 3, crumb);
	await shot('history-bl-list.png');
	await page.locator('#tree button.go[data-view="unlinked"]').click();
	await page.waitForFunction(z => !!document.querySelector(`#list .row[data-note="${z}"]`), I.Z, { timeout: 15000 }).catch(() => {});
	const ids = await page.$$eval('#list .row[data-note]', rs => rs.map(r => r.dataset.note));
	check('(bl) "Ohne Verweise": the lone notes', ids.includes(I.Z) && !ids.includes(I.A) && !ids.includes(I.B), ids.join(','));
	await page.fill('#q', 'link:"Kickoff Nordlicht"');
	await page.press('#q', 'Enter');
	await page.waitForFunction(() => /Suche/.test(document.getElementById('crumb')?.textContent || ''), null, { timeout: 15000 }).catch(() => {});
	await page.waitForFunction(() => document.querySelectorAll('#list .row[data-note]').length === 3, null, { timeout: 15000 }).catch(() => {});
	check('(bl) search link:"Kickoff Nordlicht": 3 notes', await page.locator('#list .row[data-note]').count() === 3);

	// ---- B1: page history ----
	await openNote(I.H);
	const hb = page.locator('#history-btn');
	// updated on purpose (B31): in the editor's row an icon button named "Seitenverlauf" (before: its text)
	check('(vh1) "Seitenverlauf" button on the note', ((await hb.innerText()).trim() || await hb.getAttribute('aria-label')) === 'Seitenverlauf' && await hb.getAttribute('aria-expanded') === 'false');
	await hb.click();
	await page.locator('#hist .ver').first().waitFor({ timeout: 15000 });
	const vers = await page.$$eval('#hist .ver', bs => bs.map(b => ({ rev: b.dataset.rev, t: b.innerText, sel: b.getAttribute('aria-pressed') })));
	check('(vh1) the list: newest first, the first "aktuell", sizes', vers.length >= 4 && /aktuell/.test(vers[0].t) && vers[0].sel === 'true' && /\d+ B|KB/.test(vers[1].t), JSON.stringify(vers));
	check('(vh1) the button says the panel is open', await hb.getAttribute('aria-expanded') === 'true');
	check('(vh1) focus on the first earlier version', await page.evaluate(() => document.activeElement?.classList.contains('ver') && document.activeElement.getAttribute('aria-pressed') === 'false'));
	check('(vh1) the note is still shown next to the list, with its text (frame not emptied)', await page.locator('#rmain > iframe').isVisible()
		&& await page.locator('#rmain > iframe').evaluate(f => f.clientHeight > 100) && /Zeile eins/.test(await frame().locator('body').innerText({ timeout: 10000 }).catch(() => '')));
	check('(vh1) the hint about thinning out', /dünnt alte Fassungen/.test(await page.locator('#hist').innerText()));
	await shot('history-vh1.png');
	// the earlier version with the text "neu" (v3 of the HTTP check; the note is v1's text now)
	const v3 = vers[1]; // the newest earlier version: v3 (the HTTP check restored v1's text)
	const whens = await page.$$eval('#hist .ver b', bs => bs.map(b => b.textContent));
	check('(vh1) every version has its own time label (seconds or "#n" where minutes are equal)', new Set(whens).size === whens.length, JSON.stringify(whens));
	const v3when = await page.locator(`#hist .ver[data-rev="${v3.rev}"] b`).innerText();
	await page.locator(`#hist .ver[data-rev="${v3.rev}"]`).click();
	// 0.5 M5: "Änderungen" first shows the changes formatted (rendered by the server, added and removed parts marked)
	const fd = page.frameLocator('#hist-fdiff');
	await fd.locator('body').waitFor({ timeout: 15000 });
	const fsrc = await page.locator('#hist-fdiff').getAttribute('src');
	const ftext = await fd.locator('body').innerText({ timeout: 10000 }).catch(() => '');
	const fadd = await fd.locator('.n4a-dadd').allInnerTexts().catch(() => []), fdel = await fd.locator('.n4a-ddel').allInnerTexts().catch(() => []);
	check('(vh2) "Änderungen" by default: formatted, from the server (diff=1), no Markdown signs', fsrc.includes('&diff=1') && await page.locator('#hist-changes').getAttribute('aria-pressed') === 'true'
		&& !(await page.locator('#hist-diff').isVisible().catch(() => false)), fsrc);
	check('(vh2) formatted: "Zeile zwei" marked added, "neu" marked removed, the old title named', fadd.some(t => /Zeile zwei/.test(t)) && fdel.some(t => /neu/.test(t))
		&& /Titel damals: „Plan dritte Fassung“/.test(ftext), JSON.stringify([fadd, fdel, ftext.slice(0, 200)]));
	check('(vh2) formatted: a legend above it', /hinzugekommen seit damals/.test(await page.locator('#vcmp').innerText()));
	await shot('history-vh2-formatted.png');
	await page.locator('#hist-md').click();
	await page.locator('#hist-diff, #vcmp .vbody p').first().waitFor({ timeout: 15000 });
	const vtext = await page.locator('#vcmp').innerText();
	check('(vh2) comparison "Fassung vom … mit jetzt", legend, title then', /Vergleich: Fassung vom .* mit jetzt/.test(vtext) && /hinzugekommen seit damals/.test(vtext)
		&& /Titel damals: „Plan dritte Fassung“/.test(vtext), vtext.slice(0, 400));
	const lines = await page.$$eval('#hist-diff > div', ds => ds.map(d => [d.className, [...d.childNodes].filter(x => !(x.classList && x.classList.contains('vh'))).map(x => x.textContent).join('')]));
	const said = await page.$$eval('#hist-diff > div.a .vh, #hist-diff > div.d .vh', ss => ss.map(x => x.textContent));
	check('(vh2) screen readers hear "hinzugekommen" / "entfernt" for each changed line', said.length === 2 && said.every(t => /hinzugekommen|entfernt/.test(t)), JSON.stringify(said));
	check('(vh2) + and − lines: "Zeile zwei" added since, "neu" removed since', JSON.stringify(lines) === JSON.stringify([['s', 'Zeile eins'], ['a', 'Zeile zwei'], ['d', 'neu']])
		|| JSON.stringify(lines) === JSON.stringify([['s', 'Zeile eins'], ['d', 'neu'], ['a', 'Zeile zwei']]), JSON.stringify(lines));
	const signs = await page.evaluate(() => ['a', 'd'].map(c => getComputedStyle(document.querySelector('#hist-diff .' + c), '::before').content));
	check('(vh2) changes marked by a sign, not only by colour', signs[0].startsWith('"+ "') && signs[1].startsWith('"− "'), JSON.stringify(signs));
	// updated on purpose (B16): before, the frame and "Bearbeiten" (with its (i), a check of its own) were hidden while
	// comparing; "Bearbeiten" is gone: the frame is hidden and no editor is open beside the comparison
	check('(vh2) the note frame is hidden while comparing, no editor beside it', !(await page.locator('#rmain > iframe').isVisible()) && await page.locator('#reader .edit').count() === 0
		&& await page.locator('#edit-note').count() === 0);
	check('(vh2) screen readers hear which version is shown', /Fassung vom .* angezeigt/.test(await page.locator('#hist-live').innerText()));
	await shot('history-vh2.png');
	await page.locator('#hist-whole').click();
	const wf = page.frameLocator('#vcmp iframe');
	await wf.locator('body').waitFor({ timeout: 15000 });
	check('(vh2) "Ganze Fassung": the version rendered', /neu/.test(await wf.locator('body').innerText()) && (await page.locator('#vcmp iframe').getAttribute('src')).includes('?version='));
	check('(W) "Ganze Fassung" has the account\'s view settings (line spacing, font)', await page.waitForFunction(() => {
		const b = document.querySelector('#vcmp iframe')?.contentDocument?.body;
		return !!b && b.style.lineHeight === '2.2' && /Georgia/.test(b.style.fontFamily);
	}, null, { timeout: 8000 }).then(() => true, () => false));
	await page.locator('#hist-changes').click();
	// restore dialog: Escape = nothing, focus back
	const before = disk(I.H), nfiles = files().length;
	await page.locator('#hist-restore').click();
	await page.locator('#restore-dlg').waitFor();
	const dtext = await page.locator('#restore-dlg').innerText();
	// B17 (0.6, updated on purpose: the checkbox became two choices): "In diese Notiz übernehmen" first and chosen, "Als neue Notiz"
	check('(vh4/B17) dialog: question, two choices, "bleibt im Seitenverlauf", copy title named', /Fassung vom .* wiederherstellen\?/.test(dtext) && /bleibt im Seitenverlauf/.test(dtext)
		&& /In diese Notiz übernehmen/.test(dtext) && /Als neue Notiz/.test(dtext) && /Kopie „Plan dritte Fassung \(Fassung vom /.test(dtext), dtext);
	check('(B17) "In diese Notiz übernehmen" is chosen, the button says "Übernehmen"', await page.locator('#hist-into').isChecked() && !(await page.locator('#hist-asnote').isChecked())
		&& (await page.locator('#hist-do').innerText()).trim() === 'Übernehmen');
	check('(B17) the choices are a radio group', await page.locator('#restore-dlg [role=radiogroup] input[type=radio]').count() === 2);
	check('(vh4) focus on "Übernehmen"', await page.evaluate(() => document.activeElement?.id === 'hist-do'));
	await shot('history-vh4.png');
	await page.keyboard.press('Escape');
	check('(vh4) Escape: dialog closed, focus back on the button, nothing written', await page.locator('#restore-dlg').count() === 0
		&& await page.evaluate(() => document.activeElement?.id === 'hist-restore') && disk(I.H) === before && files().length === nfiles);
	// as a note of its own
	await page.locator('#hist-restore').click();
	await page.locator('#hist-asnote').check();
	check('(B17) "Als neue Notiz" chosen: the button says "Als Notiz anlegen"', (await page.locator('#hist-do').innerText()).trim() === 'Als Notiz anlegen');
	await page.locator('#hist-do').click();
	await page.waitForFunction(() => !document.getElementById('restore-dlg'), null, { timeout: 15000 });
	const nf = files();
	const added = nf.filter(f => f.endsWith('.md')).map(f => f.slice(0, 32)).filter(id => title(disk(id)).startsWith('Plan dritte Fassung (Fassung vom '));
	check('(vh4) as a note of its own: a new note with the old text, the note itself unchanged', added.length >= 1 && disk(I.H) === before, nf.length + ' ' + added.join(','));
	const hm = (v3when.match(/(\d{1,2}:\d{2})/) || [])[1] || '?';
	const ctitle = added.map(id => title(disk(id))).find(t => t.includes(hm));
	check('(vh4) the copy\'s title has the time of the list (the browser\'s time zone)', !!ctitle, hm + ' | ' + added.map(id => title(disk(id))).join(' | '));
	check('(vh4) as a note of its own: a message', /Als eigene Notiz angelegt/.test(await page.locator('body').innerText()));
	// restore proper
	await page.locator('#hist-restore').click();
	await page.locator('#hist-do').click();
	await page.waitForFunction(() => !document.getElementById('restore-dlg'), null, { timeout: 15000 });
	await page.waitForFunction(() => !document.getElementById('hist'), null, { timeout: 15000 }).catch(() => {});
	const now = disk(I.H);
	check('(vh4) restored: the old text is the note now', title(now) === 'Plan dritte Fassung' && now.includes('\n\nZeile eins\nneu\n\n'), now.slice(0, 120));
	// B16 (0.6, updated on purpose): the history was opened from the editor, so the note is in the editor again
	check('(vh4/B16) restored: the note in the editor again, focus on "Seitenverlauf"', await page.locator('#n4a-pm').waitFor({ timeout: 20000 }).then(() => true, () => false)
		&& await until(() => page.evaluate(() => document.activeElement?.id === 'history-btn'), 5000));
	check('(vh4) restored: a message', /Fassung wiederhergestellt/.test(await page.locator('body').innerText()));
	await hb.click();
	await page.locator('#hist .ver').first().waitFor();
	check('(vh4) the replaced version is in the history', await page.locator('#hist .ver').count() === vers.length + 1);
	await page.keyboard.press('Escape');
	check('Escape closes the page history, focus on its button', await page.locator('#hist').count() === 0 && await page.evaluate(() => document.activeElement?.id === 'history-btn'));
	// the formatted editor after a restore: it shows the restored text (B16, updated on purpose: no "Bearbeiten" click)
	await page.locator('#n4a-pm').waitFor({ timeout: 20000 });
	const pmText = await page.locator('#n4a-pm').innerText();
	check('(W) after the restore: the formatted editor shows the restored text', /Zeile eins/.test(pmText) && /neu/.test(pmText) && !/Zeile zwei/.test(pmText)
		&& await page.locator('#edit-title').inputValue() === 'Plan dritte Fassung', pmText.slice(0, 200));
	check('(W) the editor has the view settings too', /\blh-xl\b/.test(await page.locator('#reader .edit').getAttribute('class')));
	// B16 (updated on purpose; before: no "Seitenverlauf" while editing): it leaves the editor for the reading view first
	await page.locator('#history-btn').click();
	check('(B16) "Seitenverlauf" in the editor: the history beside the reading view, the editor closed', await page.locator('#hist .ver').first().waitFor({ timeout: 15000 }).then(() => true, () => false)
		&& await page.locator('#reader .edit').count() === 0);
	await page.keyboard.press('Escape');
	check('(B16) closing the history: back in the editor', await page.locator('#n4a-pm').waitFor({ timeout: 20000 }).then(() => true, () => false));
	check('(W) nothing written by opening and closing the editor', disk(I.H) === now);
	// files_versions off: said openly
	occ('app:disable', 'files_versions');
	try {
		// Nextcloud caches the app list for a few seconds (occ runs in another process): wait until the server says so
		for (let k = 0; k < 40; k++) {
			const off = await page.evaluate(u => fetch(u, { headers: { 'X-Note4ALL': '1' } }).then(r => r.json()).then(j => j.available === false, () => false), ONLINE + 'api/note/' + I.H + '/versions');
			if (off) break;
			await page.waitForTimeout(500);
		}
		await openNote(I.H);
		await page.locator('#history-btn').click();
		await page.locator('#hist-off').waitFor({ timeout: 20000 });
		check('(vh3) Versions off: "Keine früheren Fassungen verfügbar … „Versionen“ ist … aus"', /Keine früheren Fassungen verfügbar.*„Versionen“ ist auf diesem Server aus/.test(await page.locator('#hist-off').innerText()));
		await shot('history-vh3.png');
	} finally {
		occ('app:enable', 'files_versions');
	}
	for (let k = 0; k < 40; k++) {
		const on = await page.evaluate(u => fetch(u, { headers: { 'X-Note4ALL': '1' } }).then(r => r.json()).then(j => j.available === true, () => false), ONLINE + 'api/note/' + I.H + '/versions');
		if (on) break;
		await page.waitForTimeout(500);
	}
	// phone width: the list above the comparison, nothing cut off
	await page.setViewportSize({ width: 390, height: 800 });
	await openNote(I.H);
	if (await page.locator('#hist').count()) await page.locator('#hist-close').click(); // still open from (vh3): the same note
	// on a phone "Seitenverlauf" is in the menu "⋯" (0.5 M4), not in the row
	check('(phone) "Seitenverlauf" not in the row, but in "⋯"', !(await page.locator('#history-btn').isVisible()));
	await page.locator('#more-btn').click();
	await page.locator('.cmenu button', { hasText: 'Seitenverlauf' }).click();
	await page.locator('#hist .ver').nth(1).waitFor({ timeout: 15000 });
	await page.locator('#hist .ver').nth(1).click();
	await page.locator('#hist-fdiff, #hist-diff, #vcmp .vbody p').first().waitFor({ timeout: 15000 });
	const box = await page.evaluate(() => { const h = document.getElementById('hist').getBoundingClientRect(), v = document.getElementById('vcmp').getBoundingClientRect(); return { h: [h.top, h.bottom, h.width], v: [v.top, v.width] }; });
	check('(phone) the list above the comparison, full width', box.h[1] <= box.v[0] + 1 && box.h[2] >= 380 && box.v[1] >= 380, JSON.stringify(box));
	await shot('history-phone.png');
	await page.setViewportSize({ width: 1400, height: 850 });

	// ---- A6: escaped "<" before a link, an image first in a list item ----
	await openNote(I.A6, 'read');
	const a6 = frame();
	await a6.locator('li img').first().waitFor({ timeout: 15000 });
	await page.waitForTimeout(300);
	const geo = await a6.locator('body').evaluate(() => {
		const img = document.querySelector('li img'), li = img.closest('li');
		const r = document.createRange();
		const t = [...li.childNodes].find(x => x.nodeType === 3 && x.textContent.includes('Text unter'));
		r.selectNodeContents(t);
		const tr = r.getBoundingClientRect(), ir = img.getBoundingClientRect(), lr = li.getBoundingClientRect();
		return { img: [ir.left, ir.bottom], text: [tr.left, tr.top], li: lr.left, p: document.querySelector('article p:last-of-type')?.textContent };
	});
	check('(A6) image first in a list item: the text below it, not pushed right', geo.text[1] >= geo.img[1] - 1 && Math.abs(geo.text[0] - geo.img[0]) < 4, JSON.stringify(geo));
	check('(A6) \\< before a link: shown as "<", no backslash', /Siehe <https:\/\/example\.org>/.test(geo.p || '') && !/\\/.test(geo.p || ''), geo.p);
	await shot('history-a6.png');

	check('no script errors on the page', errors.length === 0, errors.join(' | ').slice(0, 400));
	await browser.close();
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL browser run (after: ' + at + '): ' + e.message.split('\n')[0]); process.exit(1); });
