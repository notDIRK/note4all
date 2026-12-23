// Browser part of tests/check-update.sh: log in to Nextcloud, open Note4ALL (with the given, kept browser profile:
// IndexedDB/OPFS and service worker stay between runs), reload the web app, run one sync to its end and write what
// the app shows to OUT (JSON): the side menu text (notebooks), the number of notes under "All notes", whether a
// conflicts notebook or a sync error shows.
// EDIT_NOTE/EDIT_TEXT: after the sync, with every sync request blocked, append EDIT_TEXT to the note EDIT_NOTE (a
// local change that is not synced; the browser closes before it could be). READ_NOTE: after the sync, open that
// note and report its text (noteText).
// Usage: PW=<playwright-core> CHROME=<chrome binary> NC=.. [NOTES=..] NC_USER=.. NC_PASS=.. PROFILE=<dir> OUT=<file.json>
//        [SHOTS=<dir>] [EDIT_NOTE=.. EDIT_TEXT=..] [READ_NOTE=..] node tests/check-update-browser.js
// The password comes from the environment and is never printed.
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PW);
const { NC, WEB, ENTRY, args } = require('./browser-env');
const SHOTS = process.env.SHOTS || '';
const t0 = Date.now();
const step = s => console.error(`${((Date.now() - t0) / 1000).toFixed(1)} s: ${s}`); // progress (the log of check-update.sh)

// A run that hangs (a page whose navigation never commits blocks Playwright's calls without a timeout) ends after
// 6 minutes with a report instead of running until the caller's timeout.
setTimeout(() => { console.error('ERR no result after 6 min (page hangs)'); process.exit(3); }, 360000).unref();
(async () => {
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, args: [...args, ...(process.env.DEBUG_PORT ? ['--remote-debugging-port=' + process.env.DEBUG_PORT] : [])], locale: 'de-DE', viewport: { width: 1280, height: 900 },
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	const errs = []; page.on('pageerror', e => errs.push(e.message.slice(0, 200)));
	if (process.env.TRACE) { // diagnosis of a hang: what the page does, every 10 s a sign of life
		page.on('crash', () => step('PAGE CRASHED'));
		page.on('close', () => step('page closed'));
		page.on('dialog', d => step('dialog ' + d.type() + ': ' + d.message().slice(0, 100)));
		page.on('framenavigated', f => { if (f === page.mainFrame()) step('navigated ' + f.url()); });
		page.on('console', m => step('console ' + m.type() + ': ' + m.text().slice(0, 160)));
		ctx.on('page', p => step('new page ' + p.url()));
		ctx.on('serviceworker', w => step('service worker ' + w.url()));
		setInterval(() => step('alive, pages: ' + ctx.pages().length), 10000).unref();
	}
	const txt = async () => (await page.evaluate(() => document.body.innerText).catch(() => '')).replace(/\n+/g, ' | ');
	const shot = async n => { if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `${n}.png`) }).catch(() => {}); };

	step('login'); await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', process.env.NC_USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
	// Joplin shows its report lines ("Lokale Elemente gelöscht: 1.", "Geladene Elemente: 3/3.") only while it syncs,
	// and syncs on its own when it starts: collect every line seen from opening the app to the end.
	const seenLines = new Set();
	let collecting = true;
	const collector = (async () => {
		while (collecting) {
			for (const l of (await txt()).match(/[^|]*\b(Elemente|items)\b[^|]*/gi) || []) seenLines.add(l.trim());
			await new Promise(r => setTimeout(r, 500));
		}
	})();
	step('open ' + ENTRY); await page.goto(ENTRY);
	await page.waitForTimeout(30000); // service worker, database
	step('reload ' + WEB); await page.goto(WEB); await page.waitForTimeout(20000); // the reload a user does after the update
	await shot('u1-open'); step('opened');
	const syncButton = page.getByText('Synchronisieren', { exact: true });
	let clicked = false;
	for (let i = 0; i < 4 && !clicked; i++) {
		await page.mouse.click(31, 26); await page.waitForTimeout(3000);
		clicked = await syncButton.click({ timeout: 5000 }).then(() => true, () => false);
	}
	let t = '';
	for (let i = 0; i < 300; i++) { await page.waitForTimeout(1000); t = await txt(); if (/Abgeschlossen/.test(t) && i >= 15) break; }
	await shot('u2-synced'); step('synced');
	collecting = false; await collector;
	const report = [...seenLines];
	const syncErr = (t.match(/(Letzte Fehlermeldung|Last error)[^|]*/i) || [''])[0];
	const sideMenu = t;
	// All notes: count the note list entries.
	await page.getByText('Alle Notizen', { exact: true }).first().click({ timeout: 5000 }).catch(() => {});
	await page.waitForTimeout(4000);
	await shot('u3-all-notes');
	const allNotes = await txt();
	// Open a note of the list (All notes is shown): its text is in the editor/viewer frames.
	const openNote = async title => {
		await page.getByText(title, { exact: true }).first().click({ timeout: 10000 });
		await page.waitForTimeout(5000);
	};
	const frameText = async () => (await Promise.all(page.frames().map(f => f.evaluate(() => document.body ? document.body.innerText : '').catch(() => '')))).join('\n');
	let edited = null, noteText = null;
	if (process.env.EDIT_NOTE) {
		// No sync from here on: requests to WebDAV and to the sync passthrough fail (also those of the service worker).
		let blocked = 0;
		await ctx.route(/\/(remote\.php\/dav|apps\/note4all\/dav)\//, r => { blocked++; return r.abort(); });
		await openNote(process.env.EDIT_NOTE);
		await page.getByLabel('Bearbeiten', { exact: true }).first().click({ timeout: 10000 });
		await page.waitForTimeout(4000);
		let typed = false;
		for (const f of page.frames()) {
			if (typed || !await f.locator('.cm-content').count().catch(() => 0)) continue;
			await f.locator('.cm-content').first().click();
			await page.keyboard.press('Control+End');
			await page.keyboard.type('\n\n' + process.env.EDIT_TEXT);
			typed = true;
		}
		await page.waitForTimeout(8000); // saved locally (debounced)
		await shot('u4-edited');
		edited = { typed, blockedRequests: blocked, text: (await frameText()).includes(process.env.EDIT_TEXT) };
	}
	if (process.env.READ_NOTE) {
		await openNote(process.env.READ_NOTE).catch(() => {});
		await shot('u5-read');
		noteText = await frameText();
	}
	const out = {
		edited,
		noteText,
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
