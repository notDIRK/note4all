// Browser test of the account's settings on several devices (B37/B38, 0.6): two pages of one user, both loaded before
// any change (two devices). B38 (bug of a real user: notebooks hidden long ago on the PC showed up again on the iPhone):
// a page whose lists are old must not undo what the other page hid or showed. B37: a page takes the other's changes
// over when it is shown again (visibilitychange), without a reload; the count of "Alle Notizen" names the hidden
// notebooks. View settings: one setting changed on each page, both kept. Headless Chromium via playwright-core, run by
// tests/online/check-prefs-browser.sh (its user 1, synthetic data of gen-ux.py).
// env: PW, CHROME, NC, CONTAINER, MANIFEST, USER_1, PASS_1, OUT (screenshots), PART=nav (only B39/B40). Passwords are never printed.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);
const NC = process.env.NC;
const C = process.env.CONTAINER;
const I = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '.';
const USER = process.env.USER_1;
const ONLINE = NC + '/index.php/apps/note4all/online/';
const KEYS = ['online_hidden', 'online_hidden_notes', 'online_hidden_tags', 'online_view', 'online_nav', 'online_ribbon', 'online_theme'];
let fails = 0, n = 0, at = '';
const check = (name, ok, detail = '') => { n++; at = name; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const setting = k => { try { return occ('user:setting', USER, 'note4all', k).trim(); } catch { return ''; } }; // '' when not set
const hiddenSet = () => { try { return JSON.parse(setting('online_hidden') || '[]').sort(); } catch { return ['unreadable']; } };
const sleep = ms => new Promise(r => setTimeout(r, ms));
const until = async (fn, ms = 10000) => { for (let t = 0; t < ms; t += 200) { if (await fn()) return true; await sleep(200); } return false; };

(async () => {
	for (const k of KEYS) occ('user:setting', '--delete', USER, 'note4all', k);
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const errors = [];
	const PHONE = { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 };
	const device = async (name, opts = {}, start = '') => {
		const ctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Europe/Berlin', viewport: { width: 1400, height: 850 }, ...opts });
		const page = await ctx.newPage();
		page.on('pageerror', e => errors.push(name + ' ' + at + ': ' + String(e)));
		page.on('console', m => { if (/Content.Security.Policy|Refused/i.test(m.text())) errors.push(name + ' ' + at + ': ' + m.text()); });
		if (start) await page.goto(ONLINE + start); // not logged in yet: on to the login page (B39)
		else await page.goto(NC + '/index.php/login');
		await page.waitForURL(x => x.toString().includes('/login'), { timeout: 30000 });
		page.loginUrl = page.url();
		await page.fill('#user', USER);
		await page.fill('#password', process.env['PASS_' + '1']);
		await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
		if (!start) await page.goto(ONLINE);
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).waitFor({ timeout: 30000 });
		return page;
	};
	// a notebook in the tree (not in the list of hidden notebooks)
	const shown = (page, id) => page.locator(`#tree .node:not(.ghost) button.go[data-folder="${id}"]`).count().then(c => c > 0);
	const prefsPost = page => page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('/online/api/prefs'), { timeout: 10000 }).catch(() => null);
	const hide = async (page, id) => {
		const got = prefsPost(page);
		await page.locator(`#tree .node:not(.ghost):has(button.go[data-folder="${id}"]) button.hide`).click();
		await got;
		await until(async () => !await shown(page, id), 5000);
	};
	// the other device comes back to the page (tab shown again): no reload
	const comeBack = page => page.evaluate(() => {
		Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
		document.dispatchEvent(new Event('visibilitychange'));
	});
	let A, B;
	try {
		at = 'setup';
		if (process.env.PART !== 'nav') { // PART=nav: only B39/B40 (to see them fail on an older app)
		A = await device('A');
		B = await device('B');   // loaded now: nothing hidden in its lists
		check('both pages show Projekte and Privat', await shown(A, I.P) && await shown(A, I.Q) && await shown(B, I.P) && await shown(B, I.Q));

		// ---- B38: device A hides Privat, device B (loaded before) hides Projekte: both stay hidden ----
		await hide(A, I.Q);
		check('(B38) A hid Privat: stored', JSON.stringify(hiddenSet()) === JSON.stringify([I.Q]), JSON.stringify(hiddenSet()));
		await hide(B, I.P);
		check('(B38) B, loaded before, hides Projekte: Privat stays hidden (no lost update)', JSON.stringify(hiddenSet()) === JSON.stringify([I.P, I.Q].sort()), JSON.stringify(hiddenSet()));
		check('(B38) B shows both hidden after its own change (the server\'s list)', !await shown(B, I.Q) && !await shown(B, I.P));

		// ---- B38: A (still without Projekte in its list) shows Privat again: Projekte stays hidden ----
		await A.locator('#hidden-list button.more').click();
		const got = prefsPost(A);
		await A.locator(`#hidden-list .node.ghost:has(button.go[data-folder="${I.Q}"]) button.hide`).click();
		await got;
		check('(B38) A shows Privat again: Projekte, hidden by B, stays hidden', JSON.stringify(hiddenSet()) === JSON.stringify([I.P]), JSON.stringify(hiddenSet()));

		// ---- B37: B takes over A's change when it is shown again, without a reload ----
		check('negative control: B still shows Privat hidden before it comes back', !await shown(B, I.Q));
		await comeBack(B);
		check('(B37) B shows Privat again after coming back, no reload', await until(() => shown(B, I.Q), 8000));
		await hide(A, I.Q);
		await comeBack(B);
		check('(B37) B hides Privat after coming back, no reload', await until(async () => !await shown(B, I.Q), 8000));

		// ---- B37: the count of "Alle Notizen" names the hidden notebooks ----
		const allRow = B.locator('#tree button.go[data-view="all"]');
		const allText = await allRow.innerText().catch(() => '');
		check('(B37) "Alle Notizen" names the 2 hidden notebooks next to its count', /\b2 Notizbücher ausgeblendet\b/.test(allText), allText);
		await B.locator('#hidden-list button.more').click();
		const g2 = prefsPost(B);
		await B.locator(`#hidden-list .node.ghost:has(button.go[data-folder="${I.P}"]) button.hide`).click();
		await g2;
		const g3 = prefsPost(B);
		await B.locator(`#hidden-list .node.ghost:has(button.go[data-folder="${I.Q}"]) button.hide`).click();
		await g3;
		await until(async () => !/ausgeblendet/.test(await allRow.innerText().catch(() => 'x')), 5000);
		const allText2 = await allRow.innerText().catch(() => '');
		check('(B37) nothing hidden: no hidden count at "Alle Notizen", setting removed', !/ausgeblendet/.test(allText2) && setting('online_hidden') === '', allText2);
		await B.screenshot({ path: path.join(OUT, 'prefs-b.png') }).catch(() => {});

		// ---- view settings: A changes the font size, B (loaded before) the line spacing: both kept ----
		at = 'view';
		for (const p of [A, B]) {
			await p.locator(`#tree button.go[data-folder="${I.P}"]`).click();
			await p.locator(`#list .row[data-note="${I.K}"] button.go`).click();
			// updated on purpose (B16): the note opens in the editor, which replaces the reading view (and a panel opened in it)
			await p.locator('#edit-title').waitFor({ timeout: 15000 });
			await p.locator('#view-btn').click();
			await p.locator('#view-fs-l').waitFor({ timeout: 10000 });
		}
		await A.locator('#view-fs-l').check();
		await until(() => /"fs":"l"/.test(setting('online_view')), 5000);
		await B.locator('#view-lh-xl').check();
		await until(() => /"lh":"xl"/.test(setting('online_view')), 5000);
		const v = setting('online_view');
		check('(B38) view: font size of A and line spacing of B both kept', /"fs":"l"/.test(v) && /"lh":"xl"/.test(v), v);

		// ---- B37: another device changes the sort and sections, the ribbon and light/dark: A takes them over when shown again ----
		at = 'B37 nav/ribbon/theme';
		occ('user:setting', USER, 'note4all', 'online_nav', JSON.stringify({ sort: 'za', closed: ['tags'], sizes: {} }));
		occ('user:setting', USER, 'note4all', 'online_ribbon', 'classic');
		occ('user:setting', USER, 'note4all', 'online_theme', 'dark');
		const sortText = () => A.locator('#nb-sort').innerText().catch(() => '');
		const themeOfA = () => A.evaluate(() => document.documentElement.dataset.theme || '');
		const tagsClosed = () => A.locator('#tree .navsec[data-sec="tags"] .secbody[hidden]').count().then(c => c === 1);
		check('negative control: A still has its sort and theme before it comes back', !/Z–A/.test(await sortText()) && await themeOfA() !== 'dark', await sortText() + ' ' + await themeOfA());
		const postsA = [];
		const onReq = r => { if (r.method() === 'POST' && r.url().includes('/online/api/prefs')) postsA.push(r.postData() || ''); };
		A.on('request', onReq);
		await comeBack(A);
		check('(B37) A takes the sort over without a reload', await until(async () => /Z–A/.test(await sortText()), 8000), await sortText());
		check('(B37) ... and the collapsed section', await until(tagsClosed, 5000));
		check('(B37) A takes light/dark over without a reload', await until(async () => await themeOfA() === 'dark', 5000), await themeOfA());
		await A.locator(`#list .row[data-note="${I.A}"] button.go`).click();
		await A.locator('#edit-wys .n4a-rb').waitFor({ timeout: 15000 });
		check('(B37) the next editor opens with the ribbon of the other device', await until(async () => await A.locator('#edit-wys .n4a-rb').getAttribute('data-layout') === 'classic', 5000),
			await A.locator('#edit-wys .n4a-rb').getAttribute('data-layout').catch(() => ''));
		A.off('request', onReq);
		check('(B37) taking them over writes nothing back', postsA.length === 0 && setting('online_theme') === 'dark' && setting('online_ribbon') === 'classic' && /"za"/.test(setting('online_nav')), postsA.join(' | ').slice(0, 200));
		// a choice of this page whose save is still on its way is newer than what the server reads back meanwhile
		const slow = async route => { await sleep(2500); await route.continue().catch(() => {}); };
		const prefsUrl = u => u.toString().includes('/online/api/prefs');
		await A.route(prefsUrl, (route, req) => req.method() === 'POST' ? slow(route) : route.continue().catch(() => {}));
		await A.locator('header #theme-btn').click();
		await A.locator('.cmenu [role=menuitemradio]').nth(1).click(); // "Hell"
		await sleep(200);
		await comeBack(A); // its GET answers "dark" (the save of "Hell" is not there yet)
		await sleep(1200);
		check('(B37) a choice being saved is not undone by coming back meanwhile', await themeOfA() === 'light', await themeOfA());
		await A.unroute(prefsUrl);
		await until(() => setting('online_theme') === 'light', 8000);
		check('(B37) ... and it is stored', setting('online_theme') === 'light', setting('online_theme'));
		for (const k of ['online_nav', 'online_ribbon', 'online_theme']) occ('user:setting', '--delete', USER, 'note4all', k);
		}

		// ---- B39: the address says where the page is; a reload stays there (phone: also the column) ----
		at = 'B39';
		const Ph = await device('phone', PHONE);
		const lvl = () => Ph.evaluate(() => document.getElementById('n4o').dataset.level);
		const hash = () => Ph.evaluate(() => location.hash);
		const reload = async () => { await Ph.reload(); await Ph.locator(`#tree button.go[data-folder="${I.P}"]`).waitFor({ state: 'attached', timeout: 30000 }); await sleep(1500); };
		await Ph.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await Ph.locator(`#list .row[data-note="${I.K}"]`).waitFor({ timeout: 10000 });
		check('(B39) phone: a notebook opened, the address names it', await hash() === '#folder=' + I.P, await hash());
		await reload();
		check('(B39) phone: after a reload the notebook\'s list again (column 2)', await lvl() === '2' && await Ph.locator(`#list .row[data-note="${I.K}"]`).count() > 0
			&& await Ph.locator(`#tree .node.sel button.go[data-folder="${I.P}"]`).count() === 1, await lvl());
		await Ph.locator(`#list .row[data-note="${I.K}"] button.go`).click();
		await Ph.locator('#rmain > iframe, #edit-body').first().waitFor({ state: 'attached', timeout: 15000 }); // B16: reading view or editor
		check('(B39) phone: a note opened, the address names it', await hash() === '#note=' + I.K && await lvl() === '3', await hash());
		await Ph.locator('#p3 .back').click();
		check('(B39) phone: back to the list, the address names the notebook again (not the note)', await until(async () => await hash() === '#folder=' + I.P, 3000) && await lvl() === '2', await hash());
		await reload();
		check('(B39) phone: after a reload the list, no note opened', await lvl() === '2' && await hash() === '#folder=' + I.P, await lvl() + ' ' + await hash());
		await Ph.locator('#p2 .back').click();
		check('(B39) phone: back to the notebooks, the address has no place', await until(async () => await hash() === '', 3000) && await lvl() === '1', await hash());
		await reload();
		check('(B39) phone: after a reload the notebooks (column 1)', await lvl() === '1', await lvl());
		await Ph.locator(`#tree button.go[data-view="recent"]`).click();
		await sleep(500);
		check('(B39) a view ("Zuletzt bearbeitet") in the address', await hash() === '#view=recent', await hash());
		await reload();
		check('(B39) after a reload the view again', await lvl() === '2' && await Ph.locator('#tree .node.sel button.go[data-view="recent"]').count() === 1, await hash());
		await Ph.locator('#p2 .back').click();
		await Ph.locator(`#tree button.go[data-view="all"]`).click();
		await sleep(500);
		await reload();
		check('(B39) phone: "Alle Notizen" also stays after a reload (column 2)', await hash() === '#view=all' && await lvl() === '2', await hash() + ' ' + await lvl());
		// the note's own address (links, bookmarks) still opens the note, its notebook in column 2
		await Ph.goto(ONLINE + '#note=' + I.A);
		await Ph.locator('#rmain > iframe, #edit-body').first().waitFor({ state: 'attached', timeout: 15000 }); // B16: reading view or editor
		check('(B39) #note= still opens the note', await lvl() === '3' && await hash() === '#note=' + I.A);

		// ---- B39: through the login page the place is kept ----
		const Lg = await device('login', {}, '#folder=' + I.Q);
		check('(B39) the login page was shown on the way', /\/login/.test(Lg.loginUrl || ''), Lg.loginUrl);
		await Lg.locator(`#list .row[data-note="${I.E}"]`).waitFor({ timeout: 15000 }).catch(() => {});
		check('(B39) after the login the page is at the notebook of the address', await Lg.evaluate(() => location.hash) === '#folder=' + I.Q
			&& await Lg.locator(`#list .row[data-note="${I.E}"]`).count() > 0, await Lg.evaluate(() => location.href));

		// ---- B40: refresh on the phone: a button, and pulling down at the top of the notebooks ----
		at = 'B40';
		await Ph.locator('#p3 .back').click(); await Ph.locator('#p2 .back').click();
		const refreshBtn = Ph.locator('#refresh-btn');
		check('(B40) a refresh button above the notebooks, 44 px high on the phone', await refreshBtn.isVisible().catch(() => false)
			&& (await refreshBtn.boundingBox())?.height >= 44, String((await refreshBtn.boundingBox().catch(() => null))?.height));
		occ('user:setting', USER, 'note4all', 'online_hidden', JSON.stringify([I.Q])); // another device hid Privat
		let tree = Ph.waitForRequest(r => r.url().includes('/online/api/tree'), { timeout: 8000 }).then(() => true, () => false);
		await refreshBtn.click();
		check('(B40) the button reads the notebooks again', await tree);
		check('(B40) and takes the other device\'s change over', await until(async () => !await shown(Ph, I.Q), 5000));
		occ('user:setting', '--delete', USER, 'note4all', 'online_hidden');
		const cdp = await Ph.context().newCDPSession(Ph);
		const touch = async (type, y) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: type === 'touchEnd' ? [] : [{ x: 200, y }] });
		const pull = async dy => { await touch('touchStart', 150); for (let y = 150; y <= 150 + dy; y += 20) { await touch('touchMove', y); await sleep(16); } await touch('touchEnd'); };
		tree = Ph.waitForRequest(r => r.url().includes('/online/api/tree'), { timeout: 4000 }).then(() => true, () => false);
		await pull(40);
		check('negative control: a short pull does not refresh', !await tree);
		tree = Ph.waitForRequest(r => r.url().includes('/online/api/tree'), { timeout: 8000 }).then(() => true, () => false);
		await pull(200);
		check('(B40) pulling down at the top of the notebooks refreshes', await tree);
		check('(B40) and shows Privat again', await until(() => shown(Ph, I.Q), 5000));
		await Ph.screenshot({ path: path.join(OUT, 'prefs-phone.png') }).catch(() => {});
	} catch (e) {
		check('browser run (after: ' + at + ')', false, e.message.split('\n')[0]);
		await A?.screenshot({ path: path.join(OUT, 'prefs-error-a.png') }).catch(() => {});
		await B?.screenshot({ path: path.join(OUT, 'prefs-error-b.png') }).catch(() => {});
	}
	check('no script errors, no CSP refusals', errors.length === 0, errors.slice(0, 3).join(' | '));
	await browser.close();
	for (const k of KEYS) occ('user:setting', '--delete', USER, 'note4all', k);
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
