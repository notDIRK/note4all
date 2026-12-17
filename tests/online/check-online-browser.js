// Browser test of the online view (spike D-bb9), headless Chromium via playwright-core.
// env: PW (playwright-core dir), CHROME (binary), NC (http://127.0.0.1:8190), NC_USER, NC_PASS, MANIFEST, OUT (screenshots)
// Checks: tree/list/reader work; attack notes run nothing (no dialog), load nothing external; an attachment image
// loads; a note link opens the note; nothing is kept in the browser (no IndexedDB, Cache Storage, local/session
// storage, service worker); the note frame is sandboxed without scripts.
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PW);
const NC = process.env.NC || 'http://127.0.0.1:8190';
const M = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '.';
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; if (!ok) { fails++; console.log('FAIL ' + name + (detail ? ': ' + detail : '')); } };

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
	const t0 = Date.now();
	await page.goto(NC + '/index.php/apps/note4all/online/');
	await page.locator('#list button').first().waitFor({ timeout: 30000 });
	const firstPaint = Date.now() - t0;
	const navText = await page.locator('#tree').innerText();
	check('tree shows all notes count', navText.includes('Alle Notizen') && navText.includes(String(M.notes_visible)), navText.slice(0, 200));
	check('tree shows nested notebooks', navText.includes('Buch 00.0.0 tief'));
	check('list filled (500 of all)', await page.locator('#list button[data-id]').count() === 500);
	// A notebook.
	await page.locator('nav button', { hasText: /^\d+Buch 00$/ }).first().click().catch(() => {});
	await page.waitForTimeout(500);
	// Search and open the attack notes.
	await page.fill('#q', 'Angriff');
	await page.waitForFunction(() => document.querySelectorAll('#list button[data-id]').length === 4, null, { timeout: 10000 });
	for (const id of ['script', 'external', 'html', 'svgres'].map(k => M.attack[k])) {
		await page.locator(`#list button[data-id="${id}"]`).click();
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
	const frame = page.frameLocator('#reader iframe');
	await frame.locator('img').waitFor({ timeout: 10000 });
	await page.waitForTimeout(800);
	const nat = await frame.locator('img').evaluate(i => i.naturalWidth).catch(e => 'eval: ' + e.message);
	check('attachment image loaded in the note', typeof nat === 'number' && nat > 0, String(nat));
	await page.screenshot({ path: path.join(OUT, 'online-image.png') });
	await frame.locator('a', { hasText: 'zur ersten' }).click();
	await page.waitForFunction(id => location.hash === '#note=' + id, M.notes[0], { timeout: 10000 });
	await page.frameLocator('#reader iframe').locator('h1').waitFor({ timeout: 10000 });
	const h1 = await page.frameLocator('#reader iframe').locator('h1').innerText();
	check('note link opens the linked note', h1.startsWith('Notiz 00000'), h1);
	// Big note and encrypted note.
	await page.fill('#q', 'Riesennotiz');
	await page.locator(`#list button[data-id="${M.big_note}"]`).waitFor({ timeout: 10000 });
	const tb = Date.now();
	await page.locator(`#list button[data-id="${M.big_note}"]`).click();
	await page.frameLocator('#reader iframe').locator('p', { hasText: /^Ende$/ }).waitFor({ state: 'attached', timeout: 20000 });
	const bigMs = Date.now() - tb;
	check('big note rendered to the end', await page.frameLocator('#reader iframe').locator('p', { hasText: 'Anfang der Riesennotiz' }).count() === 1);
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
	// Nothing stored in the browser.
	const store = await page.evaluate(async () => ({
		idb: (await indexedDB.databases()).map(d => d.name),
		caches: await caches.keys().catch(e => ['error ' + e.message]),
		local: Object.keys(localStorage).sort(), session: sessionStorage.length,
		sw: (await navigator.serviceWorker.getRegistrations()).length,
	}));
	check('no IndexedDB', store.idb.length === 0, JSON.stringify(store));
	check('no Cache Storage', store.caches.length === 0, JSON.stringify(store));
	check('no local/session storage added by the online view (Nextcloud\'s own keys from the dashboard stay)', JSON.stringify(store.local) === JSON.stringify(keysBefore) && store.session === 0, JSON.stringify({ store, keysBefore }));
	check('no service worker', store.sw === 0, JSON.stringify(store));
	// The online responses were not stored in the HTTP cache: after a reload every one comes over the network again
	// (Resource Timing: transferSize 0 would mean served from the browser's cache).
	await page.reload();
	await page.locator('#list button[data-id]').first().waitFor({ timeout: 30000 });
	await page.locator('#list button[data-id]').first().click();
	await page.frameLocator('#reader iframe').locator('article').waitFor({ timeout: 10000 });
	await page.waitForTimeout(500);
	const entries = await page.evaluate(() => performance.getEntriesByType('resource').filter(e => e.name.includes('/online/')).map(e => [e.name.replace(location.origin, ''), e.transferSize, e.initiatorType]));
	check('after reload: script, API and note document fetched from the server (no cache)', entries.length >= 4 && entries.every(([, size]) => size > 0), JSON.stringify(entries));
	check('CSP reported the blocked external image', consoleMsgs.some(m => m.includes("Loading the image 'https://evil.example/bypass.png' violates")));
	const csp = consoleMsgs.filter(m => /Content.Security.Policy|Refused/i.test(m));
	console.log(JSON.stringify({ first_list_ms: firstPaint, big_note_ms: bigMs, csp_console: csp.length, csp_sample: csp.slice(0, 3) }));
	await browser.close();
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
