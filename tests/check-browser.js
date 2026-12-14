// Browser check: Nextcloud login -> app entry -> web app runs isolated -> sync with the same Nextcloud.
// Usage: PW=<path to playwright-core> CHROME=<chrome binary> NC=http://127.0.0.1:8181 NC_USER=.. NC_PASS=.. \
//        PROFILE=<fresh dir> SHOTS=<dir> EXPECT_NOTE="Project Alpha" node tests/check-browser.js
// The password comes from the environment and is never printed.
const { chromium } = require(process.env.PW);
const NC = process.env.NC || 'http://127.0.0.1:8181';
const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };

(async () => {
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, locale: 'de-DE', viewport: { width: 1280, height: 800 },
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	const errs = []; page.on('pageerror', e => errs.push(e.message.slice(0, 200)));
	const cspBlocks = []; page.on('console', m => { if (/Content Security Policy|Refused to/i.test(m.text())) cspBlocks.push(m.text().slice(0, 200)); });
	const txt = async () => (await page.evaluate(() => document.body.innerText)).replace(/\n+/g, ' | ');
	const shot = n => page.screenshot({ path: `${process.env.SHOTS}/${n}.png` });

	// 1 Nextcloud login, then the navigation entry of the app.
	await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', process.env.NC_USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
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

	// 3 Sync target: Nextcloud under the same origin. PRECONFIGURED=1: nothing to type, no sync wizard.
	if (process.env.PRECONFIGURED) {
		check('no sync wizard', !(await page.getByText('Andere', { exact: true }).isVisible().catch(() => false)));
		check(`note "${process.env.EXPECT_NOTE}" there without any input`, (await txt()).includes(process.env.EXPECT_NOTE));
	} else {
	if (await page.getByText('Andere', { exact: true }).isVisible().catch(() => false)) {
		await page.getByText('Andere', { exact: true }).click(); await page.waitForTimeout(3000);
	} else {
		await page.mouse.click(31, 26); await page.waitForTimeout(1500);
		await page.getByText('Konfiguration', { exact: true }).click(); await page.waitForTimeout(2000);
		await page.getByText('Synchronisation', { exact: true }).first().click(); await page.waitForTimeout(2000);
	}
	await page.getByText('(Kein)').first().click(); await page.waitForTimeout(1500);
	await page.getByText('Nextcloud', { exact: true }).last().click(); await page.waitForTimeout(2000);
	const ins = page.locator('input');
	await ins.nth(0).fill(`${NC}/remote.php/dav/files/${process.env.NC_USER}/Joplin`);
	await ins.nth(1).fill(process.env.NC_USER);
	await ins.nth(2).fill('not-the-password'); // the Nextcloud session is the login (bridge)
	await page.getByText('SYNCHRONISATIONSKONFIGURATION PRÜFEN').click(); await page.waitForTimeout(8000);
	const t2 = await txt();
	check('sync check succeeds', /Erfolgreich/.test(t2), (t2.split('PRÜFEN')[1] || '').slice(0, 160));
	await shot('b2-sync-check');
	await page.mouse.click(31, 26); await page.waitForTimeout(3000); // back (saves)
	}

	// 4 Synchronise and see the notes from the desktop app.
	await page.goto(`${NC}/index.php/apps/note4all/web/`); await page.waitForTimeout(30000);
	await page.mouse.click(31, 26); await page.waitForTimeout(1500);
	await page.getByText('Synchronisieren', { exact: true }).click(); await page.waitForTimeout(40000);
	const t3 = await txt();
	await shot('b3-synced');
	check('sync finished', /Abgeschlossen/.test(t3), (t3.match(/Abgeschlossen[^|]*/) || [''])[0]);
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
