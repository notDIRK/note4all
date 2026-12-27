// Browser test of B27 (0.6): the diagnostics log of the online view. A ring buffer in the page's memory (the last 500
// events): requests (method, path with ids replaced, query names without values, status, duration, the server's
// building/updating), script errors (cleaned message, file:line), the kind of view or note change, the app version and
// the browser. "Darstellung › Diagnose kopieren" puts it on the clipboard and shows it in a dialog that says what is in
// it and what is not, with its help (i). Checked: after opening, searching and editing notes with known titles, texts,
// ids and a search word, the copied text contains none of them, but the expected paths and statuses; at most 500
// events; a script error is in it, without the title or id in its message.
// Headless Chromium via playwright-core, run by tests/online/check-diag-browser.sh (its user 1, data of gen-write.py).
// env: PW, CHROME, NC, CONTAINER, MANIFEST, USER_1, PASS_1, OUT (screenshots). Passwords are never printed.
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
let fails = 0, n = 0, at = '';
const check = (name, ok, detail = '') => { n++; at = name; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const sleep = ms => new Promise(r => setTimeout(r, ms));
const until = async (fn, ms = 10000) => { for (let t = 0; t < ms; t += 200) { if (await fn()) return true; await sleep(200); } return false; };
// What must never be in the log: titles of notebooks, notes and tags, note texts, the search word, the typed text, ids.
const TITLES = ['Projekt', 'Privat', 'Tief', 'Kickoff Nordlicht', 'Besprechung', 'Einkauf', 'Unten', 'garten', 'gartenhaus', 'bild.png'];
const TEXTS = ['Der Auftakt', 'Mit Anna', 'Milch', 'Ganz unten'];
const SEARCH = 'Nordlicht';
const TYPED = 'Zebrafink';
const IDS = Object.values(I);

(async () => {
	for (const k of ['online_view', 'online_open_edit', 'online_pwa_hint', 'online_theme']) occ('user:setting', '--delete', USER, 'note4all', k);
	occ('user:setting', USER, 'note4all', 'online_editor', 'markdown');
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Europe/Berlin', viewport: { width: 1400, height: 850 } });
	await ctx.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: new URL(NC).origin });
	const page = await ctx.newPage();
	const errors = [];
	page.on('pageerror', e => { if (!/n4a-diag-probe/.test(String(e))) errors.push(at + ': ' + String(e)); });
	page.on('console', m => { if (/Content.Security.Policy|Refused/i.test(m.text())) errors.push(at + ': ' + m.text()); });
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', USER);
	await page.fill('#password', process.env['PASS_' + '1']);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const shot = async name => page.screenshot({ path: path.join(OUT, name) }).catch(() => {});
	const ready = async (hash = '') => {
		await page.goto(ONLINE + hash);
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).waitFor({ timeout: 30000 });
	};
	const clip = () => page.evaluate(() => navigator.clipboard.readText());
	const copyDiag = async () => {
		await page.evaluate(() => navigator.clipboard.writeText('-'));
		await page.locator('#theme-btn').click();
		const item = page.locator('.cmenu [role^=menuitem]', { hasText: 'Diagnose kopieren' });
		check('(B27) "Diagnose kopieren" in the menu of the head', await item.count() === 1);
		await item.click();
		await page.locator('#diag-dlg').waitFor({ timeout: 5000 });
		await until(async () => (await clip()) !== '-', 5000);
		return clip();
	};
	const leaks = t => [...TITLES, ...TEXTS, SEARCH, TYPED, ...IDS, USER].filter(s => t.toLowerCase().includes(s.toLowerCase()));

	try {
		await ready();
		// ---- use the page: notebook, note, search, edit and save ----
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await page.locator(`#list [data-note="${I.A}"]`).first().waitFor({ timeout: 10000 });
		await page.locator(`#list [data-note="${I.B}"] button.go, #list button.go[data-note="${I.B}"]`).first().click();
		await page.locator('#edit-body').waitFor({ state: 'attached', timeout: 10000 }); // updated on purpose (B16): opens in the editor
		await page.fill('#q', SEARCH);
		await until(async () => await page.locator(`#list [data-note="${I.A}"]`).count() > 0 && await page.locator(`#list [data-note="${I.B}"]`).count() === 0, 10000);
		await sleep(800);
		await page.fill('#q', '');
		await sleep(800);
		await page.locator('#edit-body').waitFor({ timeout: 10000 });
		await page.locator('#edit-body').press('End');
		const saving = page.waitForResponse(r => r.request().method() === 'POST' && new RegExp('/online/api/note/' + I.B + '$').test(r.url()), { timeout: 20000 });
		await page.keyboard.type(' ' + TYPED);
		if (await page.locator('#edit-save').isVisible().catch(() => false)) await page.locator('#edit-save').click(); // else autosave writes
		check('(setup) the note is saved', (await saving).status() === 200);
		await sleep(500);
		// a script error whose message holds a title, an id and a quoted text (as a careless message could)
		await page.evaluate(([t, id]) => { setTimeout(() => { throw new Error(`n4a-diag-probe ${t} ${id} “${'Zebrafink'}”`); }, 0); }, ['Kickoff Nordlicht', I.A]);
		await sleep(300);

		const t = await copyDiag();
		await shot('diag-dialog.png');
		const lines = t.split('\n');
		check('(B27) copied: a header with "Note4ALL", the app version and the browser', /^Note4ALL/.test(t) && /\b\d+\.\d+\.\d+\b/.test(t) && /Chrom/.test(t), lines.slice(0, 6).join(' | '));
		check('(B27) no title, note text, search word, typed text, id or user name in it', leaks(t).length === 0, leaks(t).join(', '));
		check('(B27) no 32-hex id at all', !/[0-9a-f]{32}/.test(t));
		check('(B27) the tree request with status and duration', /GET api\/tree 200 \d+ ?ms/.test(t), lines.filter(l => /tree/.test(l)).slice(0, 2).join(' | '));
		check('(B27) the list request with its query names only (no values)', /GET api\/notes\?[a-z&]*\bfolder\b[a-z&]* 200/.test(t) && !/=/.test(lines.filter(l => /api\/notes/.test(l)).join('')),
			lines.filter(l => /api\/notes/.test(l)).slice(0, 3).join(' | '));
		check('(B27) the search request: the name q, not the word', /GET api\/notes\?[a-z&]*\bq\b/.test(t));
		check('(B27) the save: POST api/note/:id 200', /POST api\/note\/:id 200/.test(t), lines.filter(l => /POST/.test(l)).join(' | '));
		check('(B27) the editor source: GET api/note/:id/source 200', /GET api\/note\/:id\/source 200/.test(t));
		check('(B27) view and note changes by kind', /view folder/.test(t) && /note open/.test(t) && /view search/.test(t) && /edit start/.test(t),
			lines.filter(l => /view|note|edit/.test(l)).slice(0, 6).join(' | '));
		check('(B27) the script error: kind, cleaned message, file:line', lines.some(l => /error/.test(l) && /n4a-diag-probe/.test(l) && /:\d+/.test(l)),
			lines.filter(l => /error/.test(l)).join(' | '));
		const dlg = page.locator('#diag-dlg');
		const dt = await dlg.innerText();
		check('(B27) the dialog says what is in it and what is not', /keine/i.test(dt) && /Titel/.test(dt) && /Suchbegriff/.test(dt) && /Version/.test(dt), dt.slice(0, 200));
		check('(B27) the dialog shows the copied text', (await dlg.locator('textarea').inputValue()) === t);
		check('(B27) the dialog has its help (i)', await dlg.locator('.help, [aria-label^="Hilfe"]').count() >= 1);
		check('(B27) the feedback says it was copied', /kopiert/i.test(dt + ' ' + await page.locator('#toast').innerText().catch(() => '')));
		await page.keyboard.press('Escape');

		// ---- at most 500 events, the oldest go ----
		await page.evaluate(() => { for (let i = 0; i < 700; i++) window.dispatchEvent(new ErrorEvent('error', { message: 'n4a-diag-fill ' + i, filename: location.href, lineno: i })); });
		const t2 = await copyDiag();
		const ev = t2.split('\n').filter(l => /^\s*\+?\d+(\.\d+)?s /.test(l));
		check('(B27) the log keeps at most 500 events', ev.length === 500 && /500/.test(t2.split('\n').slice(0, 8).join(' ')), String(ev.length));
		check('(B27) filled: still no id (the page address of a script error without its hash)', leaks(t2).length === 0 && !/[0-9a-f]{32}/.test(t2), leaks(t2).join(', '));
		check('(B27) the newest stay, the oldest went', /n4a-diag-fill 699\b/.test(t2) && !/n4a-diag-fill 199\b/.test(t2) && !/GET api\/tree/.test(t2));
		await page.keyboard.press('Escape');

		check('no script errors and no policy violations', errors.length === 0, errors.slice(0, 3).join(' | '));
	} catch (e) {
		check('browser run (after: ' + at + ')', false, e.message.split('\n')[0]);
		await shot('diag-error.png');
	}
	await browser.close();
	for (const k of ['online_editor', 'online_view', 'online_open_edit', 'online_pwa_hint']) occ('user:setting', '--delete', USER, 'note4all', k);
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
