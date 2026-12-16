// Browser check: Nextcloud login -> app entry -> web app runs isolated -> sync with the same Nextcloud.
// Usage: PW=<path to playwright-core> CHROME=<chrome binary> NC=http://127.0.0.1:8181 NC_USER=.. NC_PASS=.. \
//        PROFILE=<fresh dir> [SHOTS=<dir>] EXPECT_NOTE="Project Alpha" node tests/check-browser.js
// The password comes from the environment and is never printed. Screenshots go to SHOTS, by default to a new
// temp dir (printed). The sync target is preset by the app (no manual setup step).
const fs = require('fs');
const os = require('os');
const path = require('path');
const SHOTS = process.env.SHOTS || fs.mkdtempSync(path.join(os.tmpdir(), 'note4all-shots-'));
fs.mkdirSync(SHOTS, { recursive: true });
if (process.env.SHOTS_ONLY) { console.log('SHOTS ' + SHOTS); process.exit(0); }
console.log('INFO screenshots: ' + SHOTS);
const { chromium } = require(process.env.PW);
const { NC, WEB, args } = require('./browser-env'); // NOTES set: the web app runs at the notes address
const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };

(async () => {
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, args, locale: 'de-DE', viewport: { width: 1280, height: 800 },
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	const errs = []; page.on('pageerror', e => errs.push(e.message.slice(0, 200)));
	const cspBlocks = []; page.on('console', m => { if (/Content Security Policy|Refused to/i.test(m.text())) cspBlocks.push(m.text().slice(0, 200)); });
	const txt = async () => (await page.evaluate(() => document.body.innerText)).replace(/\n+/g, ' | ');
	const shot = n => page.screenshot({ path: path.join(SHOTS, `${n}.png`) });

	// 1 Nextcloud login, then the navigation entry of the app.
	await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', process.env.NC_USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
	// The Files app first, as users do: whatever other apps register there must not keep the web app from
	// starting.
	await page.goto(`${NC}/index.php/apps/files/`);
	await page.waitForTimeout(8000);
	await page.goto(`${NC}/index.php/apps/dashboard/`);
	await page.waitForTimeout(3000);
	const nav = page.locator('a[href*="/apps/note4all"]').first();
	if (!await nav.count()) {
		// Nextcloud 34+: apps sit in the app menu (waffle button); a first-run wizard may cover it.
		const wiz = page.locator('#firstrunwizard');
		if (await wiz.count()) {
			await wiz.locator('.modal-header button').last().click({ timeout: 5000 }).catch(() => page.keyboard.press('Escape'));
			await page.waitForTimeout(1500);
		}
		await page.locator('.app-menu__waffle').click({ timeout: 5000 }).catch(() => {});
		await page.waitForTimeout(2000);
	}
	check('navigation entry in Nextcloud', await nav.count() > 0);
	check('navigation entry named Note4ALL', (await nav.innerText().catch(() => '')).includes('Note4ALL'), (await nav.innerText().catch(() => '')).trim());
	await page.goto(`${NC}/index.php/apps/note4all/`);
	await page.waitForTimeout(45000); // first start: service worker reload + database setup
	await shot('b1-start');
	check('landed on web app path', page.url().endsWith('/apps/note4all/web/'), page.url());

	// 2 Runs isolated (service worker adds COOP/COEP) — needed for the SQLite database (OPFS).
	const env = await page.evaluate(async () => ({
		isolated: window.crossOriginIsolated,
		sw: (await navigator.serviceWorker.getRegistration())?.scope || null,
	}));
	check('bridge config present', await page.evaluate(() => window.ndConfig && window.ndConfig.user) === process.env.NC_USER);
	check('crossOriginIsolated', env.isolated === true);
	check('service worker scope = app web path', (env.sw || '').endsWith('/apps/note4all/web/'), env.sw);
	const t1 = await txt();
	check('web app UI visible', /Andere|Notizbücher|Alle Notizen|Synchronisieren|Joplin Cloud/.test(t1), t1.slice(0, 120));

	// 3 Sync target: Nextcloud under the same origin, preset by the app: nothing to type, no sync wizard.
	check('no sync wizard', !(await page.getByText('Andere', { exact: true }).isVisible().catch(() => false)));
	check(`note "${process.env.EXPECT_NOTE}" there without any input`, (await txt()).includes(process.env.EXPECT_NOTE));

	// 4 Synchronise and see the notes from the desktop app.
	await page.goto(`${WEB}`); await page.waitForTimeout(30000);
	// Side menu (top left); a closed menu counts as visible for Playwright but its content is inert: retry.
	const syncButton = page.getByText('Synchronisieren', { exact: true });
	for (let i = 0; i < 4; i++) {
		await page.mouse.click(31, 26); await page.waitForTimeout(3000);
		if (await syncButton.click({ timeout: 5000 }).then(() => true, () => false)) break;
	}
	// Wait for the end of the sync (it takes longer the more the test folder holds), at most 3 minutes.
	let t3 = '';
	for (let i = 0; i < 36; i++) { await page.waitForTimeout(5000); t3 = await txt(); if (/Abgeschlossen/.test(t3) && i >= 3) break; }
	await shot('b3-synced');
	// "Abgeschlossen" is shown after failed syncs too; an error shows up as "Letzte Fehlermeldung" (last error).
	const syncErr = (t3.match(/(Letzte Fehlermeldung|Last error)[^|]*/i) || [''])[0];
	check('sync finished without error', /Abgeschlossen/.test(t3) && !syncErr, syncErr || (t3.match(/Abgeschlossen[^|]*/) || [''])[0]);
	check(`note "${process.env.EXPECT_NOTE}" from desktop visible`, t3.includes(process.env.EXPECT_NOTE));

	check('no page errors', errs.length === 0, errs.join(' || ').slice(0, 300));
	// Blocked on purpose: no calls to third parties (privacy). Joplin's online check works without it.
	const expected = /joplinapp\.org\/connection_check/;
	const unexpected = cspBlocks.filter(m => !expected.test(m));
	check('no unexpected CSP blocks', unexpected.length === 0, unexpected.join(' || ').slice(0, 300));
	console.log(`INFO blocked third-party calls: ${cspBlocks.length - unexpected.length} (joplinapp.org/connection_check)`);
	await ctx.close();
	process.exit(results.every(Boolean) ? 0 : 1);
})().catch(e => { console.error('ERR', e.message.slice(0, 500)); process.exit(2); });
