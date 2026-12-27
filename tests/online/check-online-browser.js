// Browser test of the online view, headless Chromium via playwright-core. Run by tests/online/check-online.sh when PW
// and CHROME are set (user 1 of that check, index removed and a small step limit set before, so PROGRESS=1).
// env: PW (playwright-core dir), CHROME (binary), NC, NC_USER, NC_PASS, MANIFEST, OUT (screenshots), PROGRESS
// Checks: first index shows its progress; three levels (tree | sub-notebooks + notes | note), separators by keyboard
// and mouse kept on the server, collapsing columns, tags filter, context menus, hiding a notebook, phone levels; German texts; attack notes run nothing (no dialog),
// load nothing external; an attachment image loads; a note link opens the note; "Open in Joplin" link per note;
// external links open a new tab without opener and referrer; nothing is kept in the browser (no IndexedDB, Cache
// Storage, local/session storage, service worker); the note frame is sandboxed without scripts.
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PW);
const NC = process.env.NC || 'http://127.0.0.1:8190';
const M = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '.';
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; if (!ok) { fails++; console.log('FAIL ' + name + (detail ? ': ' + detail : '')); } };
// B16 (0.6): with editing on, a note opens in the editor; this suite checks the reading view (sandboxed frame), so it
// goes there by "⋯ › Leseansicht" once the editor is open (a note that cannot be edited stays in the reading view)
async function toReader(p) {
	if (!(await p.locator('#edit-body').waitFor({ state: 'attached', timeout: 10000 }).then(() => true, () => false))) return;
	await p.locator('#more-btn').click();
	await p.locator('.cmenu [role=menuitem]', { hasText: 'Leseansicht' }).first().click();
	await p.locator('#rmain > iframe').waitFor({ timeout: 10000 });
}

(async () => {
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', viewport: { width: 1400, height: 850 } });
	const requests = [];
	const dialogs = [];
	const consoleMsgs = [];
	const finished = [];
	ctx.on('request', r => requests.push(r.url()));
	// Outside requests that were not stopped by the CSP (a CSP block fires request + requestfailed ERR_BLOCKED_BY_CSP;
	// an unresolvable host would fail with a DNS error, which counts as a leak here).
	const csp_blocked = new Set();
	ctx.on('requestfailed', r => { if (['csp', 'net::ERR_BLOCKED_BY_CSP'].includes(r.failure()?.errorText)) csp_blocked.add(r); });
	ctx.on('request', r => finished.push(r));
	const page = await ctx.newPage();
	page.on('dialog', d => { dialogs.push(d.message()); d.dismiss(); });
	page.on('console', m => consoleMsgs.push(m.type() + ' ' + m.text()));
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', process.env.NC_USER);
	await page.fill('#password', process.env.NC_PASS);
	await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const keysBefore = await page.evaluate(() => Object.keys(localStorage).sort());
	// Count every storage write made while the online view is the page (Nextcloud's own pages write their keys).
	await ctx.addInitScript(() => {
		if (!location.pathname.includes('/apps/note4all/online/')) return;
		window.__n4aWrites = 0;
		for (const fn of ['setItem', 'removeItem', 'clear']) {
			const orig = Storage.prototype[fn];
			Storage.prototype[fn] = function (...a) { window.__n4aWrites++; return orig.apply(this, a); };
		}
	});
	const t0 = Date.now();
	await page.goto(NC + '/index.php/apps/note4all/online/');
	if (process.env.PROGRESS) {
		const bar = await page.locator('#progress progress').waitFor({ timeout: 15000 }).then(() => true, () => false);
		const txt = bar ? await page.locator('#progress').innerText() : '';
		check('first index: progress shown (files of the total)', bar && /zum ersten Mal gelesen: \d+ von \d+ Dateien/.test(txt), txt);
	}
	await page.locator('#list button').first().waitFor({ timeout: 600000 });
	const firstPaint = Date.now() - t0;
	check('page language German (browser language de-DE)', (await page.evaluate(() => document.documentElement.lang)).startsWith('de'));
	const navText = await page.locator('#tree').innerText();
	check('tree shows all notes count', navText.includes('Alle Notizen') && navText.includes(String(M.notes_visible)), navText.slice(0, 200));
	check('list filled (first page of all, at most 500)', await page.locator('#list button[data-id]').count() === Math.min(500, M.notes_visible));
	const folderBtn = name => page.locator('#tree button.go', { has: page.locator('.name', { hasText: new RegExp('^' + name.replace(/\./g, '\\.') + '$') }) }).first();
	// Three levels: notebook -> its sub-notebooks and notes -> note; the tree follows.
	await folderBtn('Buch 00').click();
	await page.locator('#list .row.sub').first().waitFor({ timeout: 10000 });
	const subs = await page.locator('#list .row.sub .t').allInnerTexts();
	check('level 2 lists the sub-notebooks first', subs.length === 4 && subs[0] === 'Buch 00.0' && (await page.locator('#list .sec').first().innerText()).toLowerCase().includes('notizbücher'), JSON.stringify(subs));
	check('level 2 lists the notes after them', await page.locator('#list .row.sub ~ .sec ~ .row button[data-id]').count() > 0);
	await page.locator('#list .row.sub button', { hasText: 'Buch 00.0' }).first().click();
	await page.locator('#list .row.sub button', { hasText: 'Buch 00.0.0' }).first().waitFor({ timeout: 10000 });
	check('path shows the notebook path', (await page.locator('#crumb').innerText()).replace(/\s+/g, ' ') === 'Buch 00 › Buch 00.0', await page.locator('#crumb').innerText());
	check('tree follows: sub-notebook expanded and selected', await page.locator('#tree .node.sel .name').innerText() === 'Buch 00.0');
	await page.locator('#list .row.sub button', { hasText: 'Buch 00.0.0' }).first().click();
	await page.locator('#list .row.sub button', { hasText: 'Buch 00.0.0 tief' }).first().waitFor({ timeout: 10000 });
	check('nested notebooks reachable 4 levels deep', (await page.locator('#crumb').innerText()).replace(/\s+/g, ' ') === 'Buch 00 › Buch 00.0 › Buch 00.0.0'
		&& await page.locator('#tree .node.sel .name').innerText() === 'Buch 00.0.0', await page.locator('#crumb').innerText());
	// Separators: keyboard and mouse; widths stored on the server (not in the browser), kept after a reload.
	const w = async id => Math.round((await page.locator(id).boundingBox()).width);
	const w1 = await w('#p1');
	await page.locator('#s1').focus();
	await page.keyboard.press('ArrowRight'); await page.keyboard.press('ArrowRight');
	check('separator 1 by keyboard: +40 px, aria-valuenow', await w('#p1') === w1 + 40 && await page.locator('#s1').getAttribute('aria-valuenow') === String(w1 + 40), `${w1} ${await w('#p1')}`);
	const b2 = await page.locator('#s2').boundingBox();
	const w2 = await w('#p2');
	await page.mouse.move(b2.x + 3, b2.y + 200); await page.mouse.down(); await page.mouse.move(b2.x + 63, b2.y + 200, { steps: 5 }); await page.mouse.up();
	check('separator 2 by mouse: +60 px', Math.abs(await w('#p2') - (w2 + 60)) <= 2, `${w2} ${await w('#p2')}`);
	const saved = page.waitForResponse(r => r.url().endsWith('/online/api/prefs') && r.request().method() === 'POST', { timeout: 5000 }).catch(() => null);
	const sr = await saved;
	check('widths saved on the server (POST api/prefs with CSRF token)', !!sr && sr.status() === 200 && !!sr.request().headers()['requesttoken'], sr ? String(sr.status()) : 'no request');
	await page.locator('.collapse[data-col="1"]').click();
	check('column 1 collapses, "all columns" appears', !(await page.locator('#p1').isVisible()) && await page.locator('.showall').isVisible());
	await page.waitForTimeout(800);
	await page.reload();
	await page.locator('#list button[data-id]').first().waitFor({ timeout: 30000 });
	check('after reload: column 1 still collapsed, widths kept (from the server)', !(await page.locator('#p1').isVisible()) && Math.abs(await w('#p2') - (w2 + 60)) <= 2, String(await w('#p2')));
	await page.locator('.showall').click();
	check('"all columns" shows column 1 again with its width', await page.locator('#p1').isVisible() && await w('#p1') === w1 + 40);
	await page.locator('#s1').focus(); await page.keyboard.press('ArrowLeft'); await page.keyboard.press('ArrowLeft');
	await page.locator('#s2').focus(); for (let k = 0; k < 3; k++) await page.keyboard.press('ArrowLeft');
	await page.waitForTimeout(800);
	// Tags: colour chips, filter over all notebooks (server side), include/exclude, clear; markup in a tag name stays text.
	const xssTag = page.locator('#tree button.go[data-tag="' + M.tags[0] + '"]');
	check('tag with markup in its name listed as text', (await xssTag.innerText()).includes('#<img src=x onerror=alert(9)>'), await xssTag.innerText());
	const tag1 = page.locator('#tree button.go[data-tag="' + M.tags[1] + '"]');
	const tag1Count = Number((await tag1.locator('.cnt').innerText()).trim());
	await tag1.click();
	await page.waitForFunction(c => document.querySelectorAll('#filter .tag').length === 1 && document.getElementById('notes-count')?.textContent.includes('(' + c + ')'), tag1Count, { timeout: 10000 }).catch(() => {});
	check('tag click: filter chip, path "über alle Notizbücher", list = tag count', (await page.locator('#crumb').innerText()).includes('über alle Notizbücher')
		&& (await page.locator('#notes-count').innerText()).includes('(' + tag1Count + ')'), await page.locator('#crumb').innerText() + ' ' + await page.locator('#notes-count').innerText());
	check('sidebar marks the tag as included (✓)', (await tag1.locator('.st').innerText()) === '✓');
	await page.locator('#filter .tag').first().click();
	await page.waitForFunction(() => document.querySelector('#filter .tag.exc'), null, { timeout: 10000 });
	check('filter chip click: exclude ("nicht #"), sidebar shows −', (await page.locator('#filter .tag').innerText()).startsWith('nicht #') && (await tag1.locator('.st').innerText()) === '−');
	await page.locator('#filter .clear').click();
	await page.waitForFunction(() => !document.querySelector('#filter .tag'), null, { timeout: 10000 });
	// Context menus: own menu on notes, tags and notebooks; keyboard. Editing is allowed (default): "Move …" and
	// "Move to trash …" (0.5 stage C; without editing they are not there, tests/online/check-write-browser.js).
	// a plain note (B39: after the reload above the page is back in its notebook, whose newest notes are encrypted)
	const firstNote = page.locator('#list button[data-id]:not(:has(.t.enc))').first();
	await firstNote.click({ button: 'right' });
	const menuItems = async () => page.locator('.cmenu button').allInnerTexts();
	const items = await menuItems();
	check('note context menu: open, Joplin, link, notebook, tags, print, hide, move, share (off: admin), trash', ['Öffnen', 'In Joplin öffnen', 'Link kopieren', 'Im Notizbuch zeigen', 'Nach Tags dieser Notiz filtern', 'Drucken / als PDF', 'Notiz ausblenden', 'Verschieben …', 'Teilen – vom Admin nicht freigegeben', 'In den Papierkorb …'].every(t => items.includes(t)), JSON.stringify(items));
	check('"Share" is disabled (sharing not allowed for this user), "Move" is not', !(await page.locator('.cmenu button', { hasText: 'Verschieben' }).isDisabled()) && await page.locator('.cmenu button', { hasText: 'Teilen' }).isDisabled());
	const mb = await page.locator('.cmenu').boundingBox();
	check('menu inside the window', mb.x >= 0 && mb.y >= 0 && mb.x + mb.width <= 1400 && mb.y + mb.height <= 850, JSON.stringify(mb));
	await page.keyboard.press('ArrowDown');
	check('menu: arrow keys move the focus', await page.evaluate(() => document.activeElement?.textContent) === 'In Joplin öffnen');
	await page.keyboard.press('Escape');
	check('menu: Escape closes', await page.locator('.cmenu').count() === 0);
	await firstNote.focus(); await page.keyboard.press('Shift+F10');
	check('menu by keyboard (Shift+F10)', await page.locator('.cmenu').count() === 1);
	await page.keyboard.press('Escape');
	await tag1.click({ button: 'right' });
	const titems = await menuItems();
	check('tag context menu', ['Nach diesem Tag filtern', 'Notizen mit diesem Tag ausschließen', 'Nur diesen Tag', 'Tag ausblenden', 'Teilen – vom Admin nicht freigegeben'].every(t => titems.includes(t)), JSON.stringify(titems));
	await page.keyboard.press('Escape');
	// Hide a notebook (user setting): gone, a double line marks the place, a click shows it again.
	await folderBtn('Buch 01').click({ button: 'right' });
	await page.locator('.cmenu button', { hasText: /^Ausblenden$/ }).click();
	await page.locator('#tree .hline').first().waitFor({ timeout: 10000 });
	check('hidden notebook gone from the tree, line with label', await folderBtn('Buch 01').count() === 0 && /1 ausgeblendet/.test(await page.locator('#tree .hline').first().getAttribute('aria-label')));
	await page.reload();
	await page.locator('#list button[data-id]').first().waitFor({ timeout: 30000 });
	check('hidden notebook stays hidden after a reload (server setting)', await folderBtn('Buch 01').count() === 0);
	await page.locator('#tree .hline').first().click();
	await folderBtn('Buch 01').waitFor({ timeout: 10000 });
	check('line click shows the notebook again', await folderBtn('Buch 01').count() === 1);
	// Search and open the attack notes.
	await page.fill('#q', 'Angriff');
	await page.waitForFunction(() => document.querySelectorAll('#list button[data-id]').length === 4, null, { timeout: 10000 });
	for (const id of ['script', 'external', 'html', 'svgres'].map(k => M.attack[k])) {
		await page.locator(`#list button[data-id="${id}"]`).click();
		await toReader(page); // updated on purpose (B16): notes open in the editor
		const frame = page.frameLocator('#reader iframe');
		await frame.locator('article').waitFor({ timeout: 10000 });
	}
	await page.waitForTimeout(1500);
	const sandbox = await page.locator('#reader iframe').getAttribute('sandbox');
	check('note frame sandbox has no allow-scripts', sandbox && !sandbox.includes('allow-scripts'), sandbox);
	check('no dialog from attack notes', dialogs.length === 0, dialogs.join(' | '));
	const outside = requests.filter(u => !u.startsWith(NC));
	check('no request outside the server', outside.length === 0, outside.join(' '));
	await page.screenshot({ path: path.join(OUT, 'online-attack.png') });
	// Note with an attachment image and a note link.
	await page.fill('#q', 'Link auf Notiz');
	await page.locator(`#list button[data-id="${M.attack.notelink}"]`).waitFor({ timeout: 10000 });
	await page.locator(`#list button[data-id="${M.attack.notelink}"]`).click();
	await toReader(page);
	const frame = page.frameLocator('#reader iframe');
	await frame.locator('img').waitFor({ timeout: 10000 });
	await page.waitForTimeout(800);
	const nat = await frame.locator('img').evaluate(i => i.naturalWidth).catch(e => 'eval: ' + e.message);
	check('attachment image loaded in the note', typeof nat === 'number' && nat > 0, String(nat));
	const open = await page.locator('#reader a#open-joplin').getAttribute('href').catch(() => null);
	check('"In Joplin öffnen" links to the note in the Joplin app', open === 'joplin://x-callback-url/openNote?id=' + M.attack.notelink && (await page.locator('#reader a#open-joplin').innerText()) === 'In Joplin öffnen', String(open));
	check('no joplin: link inside the note document', await frame.locator('a[href^="joplin:"]').count() === 0);
	await page.screenshot({ path: path.join(OUT, 'online-image.png') });
	await frame.locator('a', { hasText: 'zur ersten' }).click();
	await page.waitForFunction(id => location.hash === '#note=' + id, M.notes[0], { timeout: 10000 });
	await toReader(page);
	await page.frameLocator('#reader iframe').locator('h1').waitFor({ timeout: 10000 });
	const h1 = await page.frameLocator('#reader iframe').locator('h1').innerText();
	check('note link opens the linked note', h1.startsWith('Notiz 00000'), h1);
	// Big note and encrypted note.
	await page.fill('#q', 'Riesennotiz');
	await page.locator(`#list button[data-id="${M.big_note}"]`).waitFor({ timeout: 10000 });
	const tb = Date.now();
	await page.locator(`#list button[data-id="${M.big_note}"]`).click();
	await toReader(page);
	// Over the Markdown limit (256 KB): shown whole as plain text, with a notice.
	await page.frameLocator('#reader iframe').locator('pre', { hasText: /Ende\s*$/ }).waitFor({ state: 'attached', timeout: 20000 });
	const bigMs = Date.now() - tb;
	check('big note shown to the end (plain text, notice)', await page.frameLocator('#reader iframe').locator('pre', { hasText: 'Anfang der Riesennotiz' }).count() === 1
		&& await page.frameLocator('#reader iframe').locator('.n4a-notice').count() === 1);
	// "Show formatted": a 370 KB note is plain text with the button; a click formats it in the same frame.
	await page.fill('#q', 'Formatierbar');
	await page.locator(`#list button[data-id="${M.fmt_note}"]`).click({ timeout: 10000 });
	await toReader(page);
	const fmtFrame = page.frameLocator('#reader iframe');
	await fmtFrame.locator('a.n4a-fmt').waitFor({ timeout: 20000 });
	const plainBefore = await fmtFrame.locator('pre').count() === 1 && await fmtFrame.locator('h1').count() === 0;
	await fmtFrame.locator('a.n4a-fmt').click();
	await fmtFrame.locator('h1', { hasText: 'Formatierbar' }).waitFor({ timeout: 20000 }).catch(() => {});
	check('show formatted: plain text with the button, after the click formatted (heading, bold, no notice)', plainBefore
		&& await fmtFrame.locator('h1', { hasText: 'Formatierbar' }).count() === 1 && await fmtFrame.locator('strong').count() > 100
		&& await fmtFrame.locator('.n4a-notice').count() === 0);
	// Layers 2 and 3 without the sanitizer: markup that got through anyway (put into the note document from outside)
	// must neither run nor load anything external.
	const before = finished.length;
	const window_flag = await page.evaluate(async () => {
		const doc = document.querySelector('#reader iframe').contentDocument;
		const box = doc.createElement('div');
		box.innerHTML = '<img src="https://evil.example/bypass.png"><img src=x onerror="parent.n4aPwned=1"><style>body{background:url(https://evil.example/bg.png)}</style>';
		doc.body.append(box);
		const s = doc.createElement('script'); s.textContent = 'parent.n4aPwned = 2'; doc.body.append(s);
		await new Promise(r => setTimeout(r, 1500));
		return window.n4aPwned || 0;
	});
	check('injected script/handler in the note document does not run (sandbox + CSP)', window_flag === 0, String(window_flag));
	await page.waitForTimeout(500);
	const leaked = finished.slice(before).filter(r => !r.url().startsWith(NC) && !csp_blocked.has(r)).map(r => r.url());
	const blocked = finished.slice(before).filter(r => csp_blocked.has(r)).map(r => r.url());
	check('the injected external image was blocked by the CSP', blocked.includes('https://evil.example/bypass.png'), JSON.stringify(blocked));
	check('injected external image/CSS is not loaded (CSP img-src/style)', leaked.length === 0, leaked.join(' '));
	// External links in a note: new tab, no window.opener, no referrer (the target answers locally, nothing goes out).
	await ctx.route('https://evil.example/**', r => r.fulfill({ status: 200, contentType: 'text/html', body: '<p>outside</p>' }));
	await page.fill('#q', 'Angriff extern');
	await page.locator(`#list button[data-id="${M.attack.external}"]`).waitFor({ timeout: 10000 });
	await page.locator(`#list button[data-id="${M.attack.external}"]`).click();
	await toReader(page);
	const ext = page.frameLocator('#reader iframe').locator('a[href="https://evil.example/t.png"]');
	await ext.waitFor({ timeout: 10000 });
	check('external link: target _blank, rel noopener noreferrer', (await ext.getAttribute('target')) === '_blank' && /noopener/.test(await ext.getAttribute('rel')) && /noreferrer/.test(await ext.getAttribute('rel')));
	const [popup] = await Promise.all([ctx.waitForEvent('page', { timeout: 10000 }), ext.click()]);
	await popup.waitForLoadState().catch(() => {});
	const pop = await popup.evaluate(() => ({ opener: window.opener === null, referrer: document.referrer })).catch(e => ({ error: e.message }));
	check('the opened tab has no opener and no referrer', pop.opener === true && pop.referrer === '', JSON.stringify(pop));
	check('the page itself stayed on the online view', page.url().startsWith(NC + '/index.php/apps/note4all/online/'), page.url());
	await popup.close();
	await ctx.unroute('https://evil.example/**');
	// Narrow screen (phone): one level at a time, with back buttons.
	const mob = await browser.newContext({ locale: 'de-DE', viewport: { width: 390, height: 800 }, storageState: await ctx.storageState() });
	const mp = await mob.newPage();
	mp.on('dialog', d => { dialogs.push(d.message()); d.dismiss(); });
	await mp.goto(NC + '/index.php/apps/note4all/online/');
	await mp.locator('#tree button.go').first().waitFor({ timeout: 30000 });
	const vis = async () => ({ p1: await mp.locator('#p1').isVisible(), p2: await mp.locator('#p2').isVisible(), p3: await mp.locator('#p3').isVisible() });
	check('phone: level 1 only (notebooks)', JSON.stringify(await vis()) === JSON.stringify({ p1: true, p2: false, p3: false }), JSON.stringify(await vis()));
	await mp.locator('#tree button.go', { has: mp.locator('.name', { hasText: /^Buch 00$/ }) }).first().click();
	await mp.locator('#list button[data-id]').first().waitFor({ timeout: 10000 });
	check('phone: notebook opens level 2 with a back button', JSON.stringify(await vis()) === JSON.stringify({ p1: false, p2: true, p3: false }) && await mp.locator('#p2 .back').isVisible());
	await mp.locator('#list button[data-id]').first().click();
	await toReader(mp);
	await mp.locator('#reader iframe').waitFor({ timeout: 10000 });
	check('phone: note opens level 3', JSON.stringify(await vis()) === JSON.stringify({ p1: false, p2: false, p3: true }));
	await mp.screenshot({ path: path.join(OUT, 'online-phone.png') });
	await mp.locator('#p3 .back').click();
	check('phone: back goes to level 2', JSON.stringify(await vis()) === JSON.stringify({ p1: false, p2: true, p3: false }));
	await mob.close();
	// Nothing stored in the browser.
	const store = await page.evaluate(async () => ({
		idb: (await indexedDB.databases()).map(d => d.name),
		caches: await caches.keys().catch(e => ['error ' + e.message]),
		local: Object.keys(localStorage).sort(), session: sessionStorage.length,
		sw: (await navigator.serviceWorker.getRegistrations()).length,
	}));
	check('no IndexedDB', store.idb.length === 0, JSON.stringify(store));
	check('no Cache Storage', store.caches.length === 0, JSON.stringify(store));
	const writes = await page.evaluate(() => window.__n4aWrites);
	check('no local/session storage written by the online view (Nextcloud\'s own keys from its pages aside)', writes === 0 && store.local.filter(k => !k.startsWith('nextcloud_') && !keysBefore.includes(k)).length === 0 && store.session === 0, JSON.stringify({ writes, store, keysBefore }));
	check('no service worker', store.sw === 0, JSON.stringify(store));
	// The online responses were not stored in the HTTP cache: after a reload every one comes over the network again
	// (Resource Timing: transferSize 0 would mean served from the browser's cache).
	await page.reload();
	await page.locator('#list button[data-id]').first().waitFor({ timeout: 30000 });
	await page.locator('#list button[data-id]').first().click();
	await toReader(page);
	await page.frameLocator('#reader iframe').locator('article').waitFor({ timeout: 10000 });
	await page.waitForTimeout(500);
	const entries = await page.evaluate(() => performance.getEntriesByType('resource').filter(e => e.name.includes('/online/')).map(e => [e.name.replace(location.origin, ''), e.transferSize, e.initiatorType]));
	check('after reload: script, API and note document fetched from the server (no cache)', entries.length >= 4 && entries.every(([, size]) => size > 0), JSON.stringify(entries));
	check('CSP reported the blocked external image', consoleMsgs.some(m => m.includes("Loading the image 'https://evil.example/bypass.png' violates")));
	const csp = consoleMsgs.filter(m => /Content.Security.Policy|Refused/i.test(m));
	console.log(JSON.stringify({ first_list_ms: firstPaint, big_note_ms: bigMs, csp_console: csp.length, csp_sample: csp.slice(0, 3) }));
	// Notebook loops in broken data: the server puts loop members at the top level; the page must not hang on a loop
	// either. The tree answer is changed in the browser: the first note's notebook becomes its own parent, two other
	// notebooks each other's parent; then "Show in notebook" on that note and a click on a crumb.
	await ctx.route('**/apps/note4all/online/api/tree**', async route => {
		const res = await route.fetch();
		const j = await res.json();
		const f = j.folders || [];
		const target = loopFolder && f.find(x => x.id === loopFolder);
		if (target) target.parent = target.id;
		const others = f.filter(x => x.id !== loopFolder).slice(0, 2);
		if (others.length === 2) { others[0].parent = others[1].id; others[1].parent = others[0].id; }
		await route.fulfill({ response: res, json: j });
	});
	const loopFolder = await page.evaluate(async () => {
		const r = await fetch('api/notes?view=all', { headers: { 'X-Note4ALL': '1' } });
		return (await r.json()).notes.find(n => n.folder)?.folder;
	});
	await page.reload();
	await page.locator('#tree button.go[data-view="all"]').click();
	await page.locator('#list button[data-id]').first().waitFor({ timeout: 30000 });
	const loopNote = page.locator('#list button[data-id]').first();
	await loopNote.click({ button: 'right' });
	// A hanging page does not finish the click (Playwright waits for it): give it 5 s.
	const clicked = await page.locator('.cmenu button', { hasText: 'Im Notizbuch zeigen' }).click({ timeout: 5000 }).then(() => true, () => false);
	const alive = clicked && await Promise.race([page.evaluate(() => document.getElementById('crumb').textContent.length).then(() => true), new Promise(r => setTimeout(() => r(false), 5000))]);
	check('notebook loop: "Show in notebook" does not hang the page', alive && !!loopFolder, String(loopFolder));
	const alive2 = alive && await Promise.race([page.locator('#crumb button').first().click({ timeout: 3000 }).then(() => page.evaluate(() => 1)).then(() => true, () => false), new Promise(r => setTimeout(() => r(false), 5000))]);
	check('notebook loop: path click does not hang the page', alive2);
	if (!alive2) { // a hanging page would block everything after it, closing the browser too
		console.log(`${n} checks, ${fails} failed (stopped: page hangs)`);
		process.exit(1);
	}
	await ctx.unroute('**/apps/note4all/online/api/tree**');
	// Subpage loops and long chains in a notes answer (the server breaks them; the page must not lose notes either):
	// note 0 its own parent, notes 1 <-> 2, notes 3..29 a chain of 27 (deeper than the indent cap).
	let ringIds = [];
	const allNotes = u => u.pathname.endsWith('/online/api/notes') && u.searchParams.get('view') === 'all';
	await ctx.route(allNotes, async route => {
		const res = await route.fetch();
		const j = await res.json();
		const ns = j.notes || [];
		if (ns.length >= 30) {
			ns[0].parent = ns[0].id;
			ns[1].parent = ns[2].id; ns[2].parent = ns[1].id;
			for (let i = 4; i < 30; i++) ns[i].parent = ns[i - 1].id;
			ns[3].parent = '';
			ringIds = ns.map(x => x.id);
		}
		await route.fulfill({ response: res, json: j });
	});
	await page.reload();
	await page.locator('#tree button.go[data-view="all"]').click();
	await page.locator('#list button[data-id]').first().waitFor({ timeout: 30000 });
	await page.waitForTimeout(500);
	const shown = await page.evaluate(() => [...document.querySelectorAll('#list [data-note]')].map(r => r.dataset.note));
	const want = ringIds.length ? ringIds : ['(fewer than 30 notes)'];
	check('subpage loops and a chain of 27: every note of the answer listed once',
		want.every(id => shown.filter(x => x === id).length === 1), `${want.filter(id => !shown.includes(id)).length} missing of ${want.length}`);
	check('subpage loop members at the top level', ringIds.length >= 3 && await page.evaluate(ids => ids.every(id =>
		document.querySelector(`#list [data-note="${id}"]`)?.style.getPropertyValue('--ind') === '12px'), ringIds.slice(0, 3)));
	await ctx.unroute(allNotes);
	check('no dialog at all (attack notes, tag names, menus)', dialogs.length === 0, dialogs.join(' | '));
	await browser.close();
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
