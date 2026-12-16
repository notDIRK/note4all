// Browser part of tests/check-update.sh: log in to Nextcloud, open Note4ALL (with the given, kept browser profile:
// IndexedDB/OPFS and service worker stay between runs), reload the web app, run one sync to its end and write what
// the app shows to OUT (JSON): the side menu text (notebooks), the number of notes under "All notes", whether a
// conflicts notebook or a sync error shows.
// Usage: PW=<playwright-core> CHROME=<chrome binary> NC=.. [NOTES=..] NC_USER=.. NC_PASS=.. PROFILE=<dir> OUT=<file.json>
//        [SHOTS=<dir>] node tests/check-update-browser.js
// The password comes from the environment and is never printed.
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PW);
const { NC, WEB, ENTRY, args } = require('./browser-env');
const SHOTS = process.env.SHOTS || '';

(async () => {
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, args, locale: 'de-DE', viewport: { width: 1280, height: 900 },
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	const errs = []; page.on('pageerror', e => errs.push(e.message.slice(0, 200)));
	const txt = async () => (await page.evaluate(() => document.body.innerText).catch(() => '')).replace(/\n+/g, ' | ');
	const shot = async n => { if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `${n}.png`) }).catch(() => {}); };

	await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', process.env.NC_USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
	await page.goto(ENTRY);
	await page.waitForTimeout(30000); // service worker, database
	await page.goto(WEB); await page.waitForTimeout(20000); // the reload a user does after the update
	await shot('u1-open');
	const syncButton = page.getByText('Synchronisieren', { exact: true });
	let clicked = false;
	for (let i = 0; i < 4 && !clicked; i++) {
		await page.mouse.click(31, 26); await page.waitForTimeout(3000);
		clicked = await syncButton.click({ timeout: 5000 }).then(() => true, () => false);
	}
	let t = '';
	for (let i = 0; i < 60; i++) { await page.waitForTimeout(5000); t = await txt(); if (/Abgeschlossen/.test(t) && i >= 3) break; }
	await shot('u2-synced');
	const report = (t.match(/(Abgerufen|Fetched|Erstellt|Aktualisiert|Gelöscht|Created|Updated|Deleted)[^|]*/g) || []);
	const syncErr = (t.match(/(Letzte Fehlermeldung|Last error)[^|]*/i) || [''])[0];
	const sideMenu = t;
	// All notes: count the note list entries.
	await page.getByText('Alle Notizen', { exact: true }).first().click({ timeout: 5000 }).catch(() => {});
	await page.waitForTimeout(4000);
	await shot('u3-all-notes');
	const allNotes = await txt();
	const out = {
		clickedSync: clicked,
		finished: /Abgeschlossen/.test(t),
		syncError: syncErr,
		syncReport: report,
		conflicts: /(^|\| )(Konflikte|Conflicts)( \||$)/.test(sideMenu),
		welcome: /(^|\| )(Willkommen!|Welcome!)( \||$)/.test(sideMenu),
		sideMenu,
		allNotes,
		pageErrors: errs,
	};
	fs.writeFileSync(process.env.OUT, JSON.stringify(out, null, 1));
	await ctx.close();
	process.exit(out.finished && !syncErr ? 0 : 1);
})().catch(e => { console.error('ERR', e.message.slice(0, 500)); process.exit(2); });
