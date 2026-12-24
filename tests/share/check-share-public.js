// Browser test of "share by link" (0.3) for the recipient: the public page /s/<token>, headless Chromium via
// playwright-core. Run by tests/share/check-share.sh when PW and CHROME are set, after check-share-browser.js.
// env: PW, CHROME, NC, CONTAINER, GW, USER_1/PASS_1 (data of gen-share.py), USER_2/PASS_2 (data of gen-attack.py),
// ATTACK (its manifest), SHOTS (screenshots)
// The links are made through the owner's API from a logged-in page (as the dialog does), the recipient has no login.
// Checks: notebook link with password: password page (401), wrong password refused, right password opens the list,
// the cookie holds (reload without password); list -> note, the image loads, a link to a note that is not shared is
// plain text; a note the owner hides later (F4) leaves the list and its page is 404; no script on any page; phone: list and note one at a time with a way back. XSS corpus (user 2's
// notebook "Angriffe", every input as Markdown and as HTML note): the list and every note open, no dialog, no request
// to another host, no "<script" in any answer, nothing written to the console by the page. All links revoked at the end.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);
const NC = process.env.NC;
const HOST = new URL(NC).host;
const OUT = process.env.SHOTS || '.';
const C = process.env.CONTAINER, GW = process.env.GW;
const ATTACK = JSON.parse(fs.readFileSync(process.env.ATTACK, 'utf8'));
const GARTEN = 'a'.repeat(31) + '1', HIDDEN = '4'.repeat(31) + '2';
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; console.log((ok ? 'PASS ' : 'FAIL ') + name + (ok || !detail ? '' : ': ' + detail)); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a]);
const reset = () => occ('security:bruteforce:reset', GW);
const PASSWORD = 'Empf-' + Math.random().toString(36).slice(2) + '-Test';

(async () => {
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	// A logged-in online view of a user: the owner's API with the page's own CSRF token.
	const owner = async (user, pass) => {
		const ctx = await browser.newContext({ locale: 'de-DE' });
		const page = await ctx.newPage();
		await page.goto(NC + '/index.php/login');
		await page.fill('#user', user);
		await page.fill('#password', pass);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
		await page.goto(NC + '/index.php/apps/note4all/online/');
		await page.locator('#tree button.go[data-folder]').first().waitFor({ timeout: 120000 });
		const call = (p, body) => page.evaluate(async ([p, body]) => {
			const root = document.getElementById('n4o');
			const h = { 'X-Note4ALL': '1' };
			if (body) Object.assign(h, { requesttoken: root.dataset.token, 'Content-Type': 'application/json' });
			const r = await fetch(root.dataset.base + 'api/shares' + p, body ? { method: 'POST', headers: h, body: JSON.stringify(body) } : { headers: h });
			return { status: r.status, json: await r.json().catch(() => null) };
		}, [p, body]);
		const revokeAll = async () => { for (const s of (await call('')).json?.shares || []) await call('/' + s.id + '/revoke', {}); };
		return { ctx, call, revokeAll };
	};
	// A recipient: no login; records requests, dialogs, console output and the HTML answers.
	const recipient = async opts => {
		const ctx = await browser.newContext({ locale: 'de-DE', ...opts });
		const page = await ctx.newPage();
		const r = { page, ctx, requests: [], dialogs: [], console: [], html: [] };
		ctx.on('request', q => r.requests.push(q.url()));
		page.on('dialog', d => { r.dialogs.push(d.message()); d.dismiss(); });
		page.on('console', m => r.console.push(m.type() + ' ' + m.text()));
		page.on('response', async res => {
			if ((res.headers()['content-type'] || '').startsWith('text/html')) r.html.push(await res.text().catch(() => ''));
		});
		return r;
	};
	// Sends the password form and waits for the answer to the POST and the page it leads to.
	const submit = async page => {
		await Promise.all([page.waitForResponse(r => r.request().method() === 'POST', { timeout: 60000 }), page.locator('#n4a-password button[type=submit]').click()]);
		await page.waitForLoadState('load');
	};
	const foreign = r => r.requests.filter(u => !u.startsWith('data:') && new URL(u).host !== HOST);
	const scripts = r => r.html.filter(h => /<script/i.test(h)).length;

	const u1 = await owner(process.env.USER_1, process.env.PASS_1);
	const made = await u1.call('', { kind: 'folder', item: GARTEN, sub: true, days: 5, password: PASSWORD, showName: true });
	const url = made.json?.url || '';
	check('owner: notebook link with password made', made.status === 200 && /\/s\/[A-Za-z0-9]{43}$/.test(url), JSON.stringify(made.json));

	// ---- desktop ----
	reset();
	const d = await recipient({ viewport: { width: 1280, height: 800 } });
	let res = await d.page.goto(url);
	check('desktop: password page first (401)', res.status() === 401 && await d.page.locator('#n4a-password input[type=password]').count() === 1);
	check('password page: German, no script', (await d.page.locator('#n4a-password h2').innerText()) === 'Diese Freigabe ist geschützt'
		&& await d.page.evaluate(() => document.scripts.length) === 0);
	await d.page.screenshot({ path: path.join(OUT, '09-passwortseite.png') });
	await d.page.fill('#n4a-password input[type=password]', 'falsch');
	await submit(d.page);
	await d.page.locator('.n4a-wrong').waitFor({ timeout: 15000 }).catch(() => {});
	check('wrong password: refused', await d.page.locator('.n4a-wrong').count() === 1 && await d.page.locator('#n4a-share').count() === 0, d.page.url() + ' ' + (await d.page.locator('body').innerText().catch(e => e.message)).slice(0, 300));
	reset();
	await d.page.fill('#n4a-password input[type=password]', PASSWORD);
	await submit(d.page);
	await d.page.locator('#n4a-share').waitFor({ timeout: 15000 }).catch(() => {});
	const listText = await d.page.locator('#n4a-share nav').innerText().catch(() => '');
	check('right password: list of the notebook', listText.includes('Aussaatkalender') && listText.includes('Tomatensorten') && listText.includes('Hochbeet bauen'), listText);
	check('list: nothing that is not shared', !/Bodenproben|Konfliktfassung|Papierkorb|Andere/.test(listText), listText);
	check('header: shared by the display name, valid until', (await d.page.locator('header').innerText()).includes('Geteilt von Anna Beispiel 1')
		&& (await d.page.locator('header').innerText()).includes('Link gültig bis'));
	// F4: the owner hides a note of the shared notebook (online view setting) after the link was made: from then on its
	// title and content are gone from the list and its page (by the address of before) is the 404 of a bad link.
	const LATER = 'Später ausgeblendet', LATER_TEXT = 'Nur sichtbar, bis der Besitzer die Notiz ausblendet.';
	const laterLink = d.page.locator('#n4a-share nav a', { hasText: LATER });
	const laterHref = await laterLink.count() === 1 ? await laterLink.evaluate(a => a.href) : '';
	check('before hiding: the note is listed', laterHref !== '', listText);
	occ('user:setting', process.env.USER_1, 'note4all', 'online_hidden_notes', JSON.stringify([HIDDEN]));
	res = await d.page.reload();
	check('cookie holds: reload without password (200)', res.status() === 200 && await d.page.locator('#n4a-share nav').count() === 1);
	const hiddenList = await d.page.locator('#n4a-share').innerText().catch(() => '');
	check('hidden by the owner: not in the list', hiddenList.includes('Aussaatkalender') && !hiddenList.includes(LATER), hiddenList);
	if (laterHref) {
		reset();
		const hr = await d.page.goto(laterHref);
		const body = await d.page.content();
		check('hidden by the owner: its page by the address of before is 404, without title and content',
			hr.status() === 404 && !body.includes(LATER) && !body.includes(LATER_TEXT), hr.status() + ' ' + body.slice(0, 300));
		reset();
		await d.page.goto(url);
	}
	await d.page.locator('#n4a-share nav a', { hasText: 'Aussaatkalender' }).first().click();
	await d.page.locator('article h2, article h1').first().waitFor({ timeout: 15000 }).catch(() => {});
	const art = await d.page.locator('article').innerText().catch(() => '');
	check('note opens beside the list', art.includes('Januar: Paprika.') && await d.page.locator('#n4a-share nav').isVisible(), art.slice(0, 200));
	check('link to a note that is not shared: plain text without title', art.includes('(nicht geteilte Notiz)') && !art.includes('Bodenproben geheim'), art.slice(0, 300));
	const img = d.page.locator('article img').first();
	await img.waitFor({ timeout: 10000 }).catch(() => {});
	await d.page.waitForFunction(() => { const i = document.querySelector('article img'); return i && i.complete; }, null, { timeout: 10000 }).catch(() => {});
	check('image of the note loads (a real picture, at least 32 px wide)', await img.count() === 1 && await img.evaluate(i => i.naturalWidth >= 32),
		String(await img.evaluate(i => i.naturalWidth).catch(e => e.message)));
	check('attack lines of the note do nothing (no dialog)', d.dialogs.length === 0, d.dialogs.join(' | '));
	await d.page.screenshot({ path: path.join(OUT, '07-empfaenger-desktop.png') });
	occ('user:setting', '--delete', process.env.USER_1, 'note4all', 'online_hidden_notes');
	check('desktop: no script in any answer, no script element', scripts(d) === 0 && await d.page.evaluate(() => document.scripts.length) === 0);
	check('desktop: nothing loaded from another host', foreign(d).length === 0, foreign(d).join(' '));
	await d.ctx.close();

	// ---- phone ----
	reset();
	const p = await recipient({ viewport: { width: 390, height: 800 }, isMobile: true, hasTouch: true });
	await p.page.goto(url);
	await p.page.fill('#n4a-password input[type=password]', PASSWORD);
	await submit(p.page);
	await p.page.locator('#n4a-share nav').waitFor({ timeout: 15000 }).catch(() => {});
	check('phone: the list alone', await p.page.locator('#n4a-share nav').isVisible() && !(await p.page.locator('article').isVisible()));
	check('phone: no horizontal scrolling', await p.page.evaluate(() => document.documentElement.scrollWidth) <= 392);
	await p.page.screenshot({ path: path.join(OUT, '08a-empfaenger-handy-liste.png') });
	await p.page.locator('#n4a-share nav a', { hasText: 'Aussaatkalender' }).first().click();
	await p.page.locator('article').waitFor({ timeout: 15000 }).catch(() => {});
	check('phone: the note alone, with a way back', await p.page.locator('article').isVisible() && !(await p.page.locator('#n4a-share nav').isVisible())
		&& await p.page.locator('article .back').isVisible());
	await p.page.screenshot({ path: path.join(OUT, '08b-empfaenger-handy-notiz.png') });
	await p.page.locator('article .back').click();
	await p.page.locator('#n4a-share nav').waitFor({ timeout: 15000 }).catch(() => {});
	check('phone: back to the list', await p.page.locator('#n4a-share nav').isVisible());
	check('phone: no script, nothing from another host, no dialog', scripts(p) === 0 && foreign(p).length === 0 && p.dialogs.length === 0);
	await p.ctx.close();
	await u1.revokeAll();
	reset();

	// ---- XSS corpus through a link of user 2 ----
	const u2 = await owner(process.env.USER_2, process.env.PASS_2);
	const att = await u2.call('', { kind: 'folder', item: ATTACK.folder, sub: false, days: 1, showName: false });
	const aurl = att.json?.url || '';
	check('owner 2: link of the notebook "Angriffe" made', att.status === 200 && /\/s\/[A-Za-z0-9]{43}$/.test(aurl), JSON.stringify(att.json));
	const a = await recipient({ viewport: { width: 1280, height: 800 } });
	res = await a.page.goto(aurl);
	check('attacks: list opens (200)', res.status() === 200);
	const hrefs = await a.page.locator('#n4a-share nav a').evaluateAll(as => as.map(x => x.href));
	check(`attacks: every note listed (${ATTACK.notes.length} notes, ${ATTACK.inputs} inputs, Markdown and HTML)`, hrefs.length === ATTACK.notes.length, String(hrefs.length));
	let opened = 0, executed = 0;
	for (const h of hrefs) {
		const r = await a.page.goto(h);
		if (r.status() === 200 && await a.page.locator('article').count() === 1) opened++;
		executed += await a.page.evaluate(() => document.scripts.length + (window.n4aPwned ? 1 : 0));
	}
	check('attacks: every note opens (200, with its article)', opened === hrefs.length, `${opened} of ${hrefs.length}`);
	check('attacks: no browser dialog', a.dialogs.length === 0, a.dialogs.slice(0, 5).join(' | '));
	check('attacks: no request to another host', foreign(a).length === 0, foreign(a).slice(0, 5).join(' '));
	check('attacks: no "<script" in any answer, no script element', scripts(a) === 0 && executed === 0, `${scripts(a)} answers, ${executed} executed`);
	// The page has no script: anything in the console other than the browser's own CSP reports came from a note.
	const own = a.console.filter(m => !/Content Security Policy|Refused to|net::ERR_|Failed to load resource/i.test(m));
	check('attacks: nothing run in the console', own.length === 0, own.slice(0, 5).join(' | '));
	await a.ctx.close();
	await u2.revokeAll();
	reset();
	// The logins in a de-DE browser stored the users' language; later checks compare pages with and without login.
	for (const u of [process.env.USER_1, process.env.USER_2]) {
		for (const k of ['lang', 'locale']) {
			try { execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', 'user:setting', '--delete', u, 'core', k], { stdio: 'ignore' }); } catch { /* not set */ }
		}
	}
	await browser.close();
	console.log(`share browser checks (recipient): ${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
