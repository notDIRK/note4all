// Browser part of tests/check-update.sh for the update to 0.6 (one menu entry, the Joplin web app behind an admin
// switch, off by default): an admin logs in to Nextcloud, opens the online view and reports whether the one-time hint
// about the web app shows (with its link to the admin settings); closes it with ✕ and reloads (it must not come back);
// with ENABLE=1 then switches the web app on in Administration settings → Note4ALL and saves.
// Usage: PW=<playwright-core> CHROME=<chrome binary> NC=.. NC_USER=.. NC_PASS=.. OUT=<file.json> [SHOTS=<dir>] [ENABLE=1]
//        node tests/check-update-admin.js
// The password comes from the environment and is never printed.
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PW);
const { NC, args } = require('./browser-env');
const SHOTS = process.env.SHOTS || '';
setTimeout(() => { console.error('ERR no result after 4 min'); process.exit(3); }, 240000).unref();
(async () => {
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true, args });
	const page = await browser.newPage({ locale: 'de-DE', viewport: { width: 1280, height: 900 } });
	const errs = []; page.on('pageerror', e => errs.push(e.message.slice(0, 200)));
	const shot = async n => { if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `${n}.png`) }).catch(() => {}); };
	await page.goto(`${NC}/index.php/login`);
	await page.fill('#user', process.env.NC_USER);
	await page.fill('#password', process.env.NC_PASS);
	await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const online = `${NC}/index.php/apps/note4all/online/`;
	const hint = async () => {
		await page.goto(online);
		await page.locator('#tree .row, #tree [role=treeitem], #tree .empty').first().waitFor({ timeout: 30000 }).catch(() => {});
		await page.waitForTimeout(1500);
		const box = page.locator('#wa-hint');
		const visible = await box.isVisible().catch(() => false);
		return {
			visible,
			text: visible ? (await box.innerText()).replace(/\s+/g, ' ').trim() : '',
			adminLink: visible ? await box.locator('a[href*="settings/admin/note4all"]').count() : 0,
		};
	};
	const first = await hint();
	await shot('a1-hint');
	let closed = false;
	if (first.visible) {
		await page.locator('#wa-hint button.x').click();
		await page.waitForTimeout(1500); // the setting is stored (savePrefs)
		closed = !await page.locator('#wa-hint').isVisible().catch(() => false);
	}
	const again = await hint();
	await shot('a2-reloaded');
	let enabled = null;
	if (process.env.ENABLE === '1') {
		await page.goto(`${NC}/index.php/settings/admin/note4all`);
		const box = page.locator('#n4a-webapp-enabled');
		await box.waitFor({ state: 'attached', timeout: 20000 });
		// a new account gets Nextcloud's first-run wizard over the page: close it
		const wiz = page.locator('#firstrunwizard');
		if (await wiz.waitFor({ timeout: 3000 }).then(() => true, () => false)) {
			await wiz.locator('.modal-header button').last().click({ timeout: 5000 }).catch(() => page.keyboard.press('Escape'));
			await wiz.waitFor({ state: 'detached', timeout: 5000 }).catch(() => {});
		}
		// Nextcloud's checkbox style draws the box on the label (the input itself is hidden): click the label
		if (!await box.isChecked()) await page.locator('label[for="n4a-webapp-enabled"]').click();
		await Promise.all([page.waitForURL(u => u.toString().includes('n4a-webapp=saved'), { timeout: 30000, waitUntil: 'domcontentloaded' }), page.locator('#n4a-webapp-save').click()]);
		await shot('a3-enabled');
		await page.locator('#n4a-webapp-result').waitFor({ timeout: 15000 }).catch(() => {});
		enabled = { saved: await page.locator('#n4a-webapp-result').isVisible().catch(() => false), checked: await page.locator('#n4a-webapp-enabled').isChecked() };
	}
	fs.writeFileSync(process.env.OUT, JSON.stringify({ first, closed, again, enabled, pageErrors: errs }, null, 1));
	await browser.close();
})().catch(e => { console.error('ERR', e.message.slice(0, 500)); process.exit(2); });
