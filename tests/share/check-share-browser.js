// Browser test of "share by link" (0.3) for the owner, in the online view: headless Chromium via playwright-core.
// Run by tests/share/check-share.sh when PW and CHROME are set (user 1 with the data of gen-share.py: notebooks
// "Garten" > "Hochbeete", "Andere", tag "familie", an encrypted note in Garten), after check-share-api.py.
// env: PW (playwright-core dir), CHROME (binary), NC, CONTAINER, GW, USER_1, PASS_1, SHOTS (screenshots)
// Checks: context menus of notebook, note and tag offer "Share …" (disabled with the reason for an encrypted note);
// the dialog as in the approved mockup (sub-notebooks with the preview's counts, the notice what is never shared,
// the tag warning, expiry with the admin's default and maximum, password, display name); creating a link; copying
// it (clipboard; /s/ + 43 characters); marks in the tree, the list and the note's head (orange when it ends in under
// 2 days); the filter "Shared" with the overview table and the view counter; deactivate/activate, new link (old link
// 404), expiry over the maximum refused and shown, a password required later by the admin (status and reason), revoke (link 404, mark gone); narrow screen; no JS error; nothing
// kept in the browser; the page script builds the page with DOM APIs only (no innerHTML and the like).
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium, request } = require(process.env.PW);
const NC = process.env.NC;
const OUT = process.env.SHOTS || '.';
const C = process.env.CONTAINER, GW = process.env.GW;
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; console.log((ok ? 'PASS ' : 'FAIL ') + name + (ok || !detail ? '' : ': ' + detail)); if (!ok) fails++; };
const LINK = /\/index\.php\/apps\/note4all\/s\/[A-Za-z0-9]{43}$/;
const NOT_SHARED = 'Nicht mitgeteilt: Tags und Multitool-Marken, ausgeblendete Notizen und Notizbücher, verschlüsselte (E2EE) Notizen, Konflikte und Papierkorb.';

(async () => {
	const src = fs.readFileSync(path.join(__dirname, '../../app/note4all/online/online.js'), 'utf8');
	check('page script: no innerHTML, outerHTML, insertAdjacentHTML, document.write', !/innerHTML|outerHTML|insertAdjacentHTML|document\.write/.test(src));
	const anon = await request.newContext();
	// Status of a link without any login (the brute-force counter of the test address reset afterwards).
	const pub = async url => {
		const r = await anon.get(url, { maxRedirects: 0, failOnStatusCode: false });
		execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', 'security:bruteforce:reset', GW]);
		return r.status();
	};
	// The note "Später ausgeblendet" in Garten hidden by the owner (the preview counts it as hidden); undone at the end.
	const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a]);
	occ('user:setting', process.env.USER_1, 'note4all', 'online_hidden_notes', JSON.stringify(['4'.repeat(31) + '2']));
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', viewport: { width: 1400, height: 850 } });
	await ctx.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: new URL(NC).origin });
	const page = await ctx.newPage();
	const consoleErr = [];
	const dialogs = [];
	// The browser's own line for an answer with an error status (the refused expiry is one on purpose) is not a script error.
	page.on('console', m => { if (m.type() === 'error' && !m.text().startsWith('Failed to load resource')) consoleErr.push(m.text()); });
	page.on('pageerror', e => consoleErr.push('pageerror ' + e.message));
	page.on('dialog', d => { dialogs.push(d.message()); d.dismiss(); });
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', process.env.USER_1);
	await page.fill('#password', process.env.PASS_1);
	await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const keysBefore = await page.evaluate(() => Object.keys(localStorage).sort());
	await ctx.addInitScript(() => {
		if (!location.pathname.includes('/apps/note4all/online/')) return;
		window.__n4aWrites = 0;
		for (const fn of ['setItem', 'removeItem', 'clear']) {
			const orig = Storage.prototype[fn];
			Storage.prototype[fn] = function (...a) { window.__n4aWrites++; return orig.apply(this, a); };
		}
	});
	await page.goto(NC + '/index.php/apps/note4all/online/');
	await page.locator('#tree button.go[data-folder]').first().waitFor({ timeout: 120000 });
	consoleErr.length = 0; // from here on only the online view (Nextcloud's own pages before it report their own errors)
	const shot = name => page.screenshot({ path: path.join(OUT, name) });
	const folder = name => page.locator('#tree .node', { has: page.locator('.name', { hasText: new RegExp('^' + name + '$') }) }).first();
	const tag = name => page.locator('#tree .node', { has: page.locator('.name', { hasText: new RegExp('^#' + name + '$') }) }).first();
	const row = title => page.locator('#list .row[data-note]', { has: page.locator('.t', { hasText: title }) }).first();
	const item = text => page.locator('.cmenu button', { hasText: text }).first();
	const dlg = page.locator('#share-dlg');
	const toast = () => page.locator('#toast').innerText().catch(() => '');
	const clip = () => page.evaluate(() => navigator.clipboard.readText());
	// The owner's list of links straight from the API (the page's own token).
	const list = () => page.evaluate(async () => {
		const r = await fetch(document.getElementById('n4o').dataset.base + 'api/shares', { headers: { 'X-Note4ALL': '1' } });
		return (await r.json()).shares;
	});
	const sharedFilter = page.locator('#tree button.go[data-view="shared"]');
	await sharedFilter.waitFor({ timeout: 15000 }).catch(() => {});
	check('filter "Geteilt" at the top of column 1 with the number of active links (0)', await sharedFilter.count() === 1
		&& (await sharedFilter.innerText()).replace(/\s+/g, ' ').trim() === 'Geteilt 0', await sharedFilter.innerText().catch(e => e.message));

	// ---- notebook: dialog, preview, create, copy ----
	await folder('Garten').click({ button: 'right' });
	const share1 = item('Teilen …');
	check('notebook menu: "Teilen …" enabled', await share1.count() === 1 && await share1.isEnabled());
	await share1.click();
	await dlg.waitFor({ timeout: 10000 });
	check('dialog title: Teilen: Garten (Notizbuch)', await dlg.locator('h2').innerText() === 'Teilen: Garten (Notizbuch)', await dlg.locator('h2').innerText());
	check('dialog: notice what is never shared (F4/F5)', (await dlg.locator('#sh-not').innerText()).replace(/\s+/g, ' ').trim() === NOT_SHARED, await dlg.locator('#sh-not').innerText());
	check('dialog: no tag warning for a notebook', !(await dlg.locator('#sh-tag').isVisible().catch(() => false)));
	const pv = dlg.locator('#sh-preview');
	await page.waitForFunction(() => /Notizen werden sichtbar/.test(document.getElementById('sh-preview')?.textContent || ''), null, { timeout: 10000 });
	const pv1 = await pv.innerText();
	const m1 = /^(\d+) Notizen werden sichtbar\. Nicht geteilt: 1 verschlüsselte, (1) ausgeblendete, Konflikte und Papierkorb\.$/.exec(pv1.trim());
	check('dialog: preview without sub-notebooks (2 notes, 1 encrypted, 1 hidden)', !!m1 && m1[1] === '2', pv1);
	const sub = dlg.locator('#sh-sub');
	check('dialog: "mit Unter-Notizbüchern" off by default', await sub.count() === 1 && !(await sub.isChecked()));
	check('dialog: sub-notebooks named', (await dlg.locator('label[for="sh-sub"]').innerText()).includes('mit Unter-Notizbüchern (1)'), await dlg.locator('label[for="sh-sub"]').innerText().catch(() => ''));
	await sub.check();
	await page.waitForFunction(() => /^3 Notizen/.test(document.getElementById('sh-preview')?.textContent || ''), null, { timeout: 10000 }).catch(() => {});
	check('dialog: preview follows the check box (3 notes with Hochbeete)', (await pv.innerText()).startsWith('3 Notizen werden sichtbar'), await pv.innerText());
	const days = dlg.locator('#sh-days');
	check('dialog: expiry default 14 days, at most 90', await days.inputValue() === '14' && await days.getAttribute('max') === '90' && await days.getAttribute('min') === '1');
	const until = new Date(Date.now() + 14 * 86400e3).toLocaleDateString('de-DE', { dateStyle: 'medium' });
	check('dialog: expiry date shown', (await dlg.locator('#sh-until').innerText()) === until, await dlg.locator('#sh-until').innerText() + ' / ' + until);
	await days.fill('20');
	const until20 = new Date(Date.now() + 20 * 86400e3).toLocaleDateString('de-DE', { dateStyle: 'medium' });
	check('dialog: expiry date follows the days', (await dlg.locator('#sh-until').innerText()) === until20, await dlg.locator('#sh-until').innerText());
	check('dialog: password field, not required here', await dlg.locator('#sh-pw').getAttribute('type') === 'password'
		&& !(await dlg.locator('label[for="sh-pw"]').innerText()).includes('vorgeschrieben'));
	await dlg.locator('#sh-gen').click();
	const gen = await dlg.locator('#sh-pw').inputValue();
	check('dialog: "Erzeugen" makes a visible password of 16+ characters', gen.length >= 16 && await dlg.locator('#sh-pw').getAttribute('type') === 'text', String(gen.length));
	check('dialog: display name shown by default', await dlg.locator('#sh-name').isChecked());
	const geo = dlg.locator('#sh-geo');
	check('dialog: switch "Standortdaten mitteilen", off by default', await geo.getAttribute('role') === 'switch' && await geo.getAttribute('aria-checked') === 'false'
		&& (await geo.innerText()).includes('Standortdaten mitteilen'), await geo.innerText().catch(() => ''));
	check('dialog: location switch described (what off and on mean)', await geo.getAttribute('aria-describedby') === 'sh-geo-h'
		&& /Aus \(Standard\):/.test(await dlg.locator('#sh-geo-h').innerText()) && /An:/.test(await dlg.locator('#sh-geo-h').innerText()), await dlg.locator('#sh-geo-h').innerText().catch(() => ''));
	check('dialog: says honestly that only pictures are cleaned (PDFs, Office, ZIP keep what is embedded)', /Bereinigt werden nur Bilder: PDFs, Office-Dokumente, ZIP-Archive und alle anderen Dateien gehen genau so hinaus/.test(await dlg.locator('#sh-geo-h').innerText()),
		await dlg.locator('#sh-geo-h').innerText().catch(() => ''));
	check('dialog (new): no link, no revoke yet; button "Link erstellen"', !(await dlg.locator('#sh-link').isVisible().catch(() => false))
		&& !(await dlg.locator('#sh-revoke').isVisible().catch(() => false)) && await dlg.locator('#sh-ok').innerText() === 'Link erstellen');
	await dlg.locator('#sh-pw').fill('Garten-Test-Passwort-1');
	await shot('01-dialog-neu.png');
	await dlg.locator('#sh-ok').click();
	await page.waitForFunction(() => /\/s\/[A-Za-z0-9]{43}$/.test(document.getElementById('sh-link')?.value || ''), null, { timeout: 15000 }).catch(() => {});
	const gartenUrl = await dlg.locator('#sh-link').inputValue().catch(() => '');
	check('create: link shown (…/s/ + 43 characters)', LINK.test(gartenUrl), gartenUrl);
	check('create: toast', (await toast()).includes('Link erstellt'), await toast());
	check('create: location data not shared', (await list()).find(s => s.kind === 'folder')?.geo === false);
	check('create: title switches to "Freigabe: Garten (Notizbuch)", button "Speichern"', await dlg.locator('h2').innerText() === 'Freigabe: Garten (Notizbuch)'
		&& await dlg.locator('#sh-ok').innerText() === 'Speichern');
	await dlg.locator('#sh-copy').click();
	await page.waitForTimeout(300);
	check('copy: link in the clipboard', await clip() === gartenUrl, await clip());
	check('copy: toast "Link kopiert"', (await toast()).includes('Link kopiert'), await toast());
	check('dialog (existing): view counter without IP addresses', /^Noch keine Abrufe \(keine IP-Adressen gespeichert\)$/.test((await dlg.locator('#sh-hits').innerText()).trim()), await dlg.locator('#sh-hits').innerText());
	check('dialog (existing): switch "Link aktiv"', await dlg.locator('#sh-active').getAttribute('aria-checked') === 'true' && (await dlg.locator('#sh-active').innerText()).includes('Link aktiv'));
	check('dialog (existing): sub-notebooks fixed', await sub.isChecked() && await sub.isDisabled());
	await shot('02-dialog-bestehend.png');
	const g = (await list()).find(s => s.kind === 'folder');
	check('create: stored as asked (sub-notebooks, 20 days, password, display name)', g && g.withSub && g.password && g.showName
		&& Math.abs(g.expires - (Date.now() / 1000 + 20 * 86400)) < 120, JSON.stringify(g));
	check('create: link asks for the password (401)', await pub(gartenUrl) === 401);
	await dlg.locator('#sh-cancel').click();
	check('dialog closes with "Abbrechen"', await dlg.count() === 0 || !(await dlg.isVisible()));
	await page.waitForTimeout(300);
	check('mark: notebook Garten in the tree', await folder('Garten').locator('.shm').count() === 1);
	check('mark: notebook Hochbeete (not shared itself) none', await page.locator('#tree .node', { has: page.locator('.name', { hasText: /^Hochbeete$/ }) }).locator('.shm').count() === 0);
	check('filter "Geteilt": 1 active', (await sharedFilter.locator('.cnt').innerText()) === '1');

	// ---- note ----
	await folder('Garten').locator('button.go').click();
	await row('Tomatensorten').waitFor({ timeout: 10000 });
	const enc = page.locator('#list .row[data-note]', { has: page.locator('.t.enc') }).first();
	await enc.click({ button: 'right' });
	const encItem = item('Teilen – verschlüsselte Notizen können nicht geteilt werden');
	check('encrypted note: share item disabled with the reason', await encItem.count() === 1 && await encItem.isDisabled());
	await page.keyboard.press('Escape');
	await row('Tomatensorten').click({ button: 'right' });
	await item('Teilen …').click();
	await dlg.waitFor({ timeout: 10000 });
	check('note dialog: title, no sub-notebooks', await dlg.locator('h2').innerText() === 'Teilen: Tomatensorten (Notiz)' && await dlg.locator('#sh-sub').count() === 0);
	check('note dialog: notice what is never shared', (await dlg.locator('#sh-not').innerText()).replace(/\s+/g, ' ').trim() === NOT_SHARED);
	await dlg.locator('#sh-ok').click();
	await page.waitForFunction(() => /\/s\/[A-Za-z0-9]{43}$/.test(document.getElementById('sh-link')?.value || ''), null, { timeout: 15000 }).catch(() => {});
	let noteUrl = await dlg.locator('#sh-link').inputValue().catch(() => '');
	check('note: link created', LINK.test(noteUrl), noteUrl);
	await page.keyboard.press('Escape');
	check('dialog closes with Escape', await dlg.count() === 0 || !(await dlg.isVisible()));
	await page.waitForTimeout(300);
	check('mark: note in the list', await row('Tomatensorten').locator('.shm').count() === 1);
	check('mark: other note none', await row('Aussaatkalender').locator('.shm').count() === 0);
	await row('Tomatensorten').locator('button.go').click();
	await page.locator('#share-pill').waitFor({ timeout: 10000 }).catch(() => {});
	const until14 = new Date(Date.now() + 14 * 86400e3).toLocaleDateString('de-DE', { dateStyle: 'medium' });
	const pill = await page.locator('#share-pill').innerText().catch(() => '');
	check('mark: pill in the note head (until, views)', pill.replace(/\s+/g, ' ').trim() === `geteilt bis ${until14} · 0 Abrufe`, pill);
	check('note head: button "Freigabe verwalten"', await page.locator('#share-manage').innerText().catch(() => '') === 'Freigabe verwalten');
	await shot('03-markierung-baum-liste-notizkopf.png');
	check('note link: page without password (200)', await pub(noteUrl) === 200);
	await page.locator('#share-manage').click();
	await dlg.waitFor({ timeout: 10000 });
	check('manage from the note head: dialog of the link', await dlg.locator('h2').innerText() === 'Freigabe: Tomatensorten (Notiz)');
	await page.waitForFunction(() => document.getElementById('sh-link')?.value, null, { timeout: 10000 }).catch(() => {});
	check('manage: the link again (copy endpoint)', await dlg.locator('#sh-link').inputValue() === noteUrl);
	check('manage: view counter 1 with time', /^1 Abruf, zuletzt .+ \(keine IP-Adressen gespeichert\)$/.test((await dlg.locator('#sh-hits').innerText()).trim()), await dlg.locator('#sh-hits').innerText());
	// deactivate / activate in the dialog
	await dlg.locator('#sh-active').click();
	await page.waitForFunction(() => document.getElementById('sh-active')?.getAttribute('aria-checked') === 'false', null, { timeout: 10000 }).catch(() => {});
	check('dialog: deactivate at once ("Link deaktiviert", link 404)', (await dlg.locator('#sh-active').innerText()).includes('Link deaktiviert') && await pub(noteUrl) === 404);
	await dlg.locator('#sh-active').click();
	await page.waitForFunction(() => document.getElementById('sh-active')?.getAttribute('aria-checked') === 'true', null, { timeout: 10000 }).catch(() => {});
	check('dialog: activate again (link 200)', await pub(noteUrl) === 200);
	// expiry over the maximum: refused by the server, shown in the dialog, nothing changed
	const before = (await list()).find(s => s.kind === 'note');
	await dlg.locator('#sh-days').fill('120');
	await dlg.locator('#sh-ok').click();
	await page.locator('#sh-err').waitFor({ timeout: 10000 }).catch(() => {});
	const err = await page.locator('#sh-err').innerText().catch(() => '');
	check('expiry 120 days: refused and shown in the dialog', err.includes('höchstens 90 Tage') && await dlg.isVisible(), err);
	check('expiry 120 days: nothing changed', (await list()).find(s => s.kind === 'note').expires === before.expires);
	await dlg.locator('#sh-days').fill('1');
	await dlg.locator('#sh-ok').click();
	await dlg.waitFor({ state: 'detached', timeout: 10000 }).catch(() => {});
	check('expiry 1 day: saved, dialog closed, toast', await dlg.count() === 0 && (await toast()).includes('Gespeichert'), await toast());
	await page.waitForTimeout(300);
	check('mark: orange when it ends in under 2 days (list)', await row('Tomatensorten').locator('.shm.soon').count() === 1);
	check('mark: pill orange as well', await page.locator('#share-pill.soon').count() === 1);

	// ---- tag ----
	await tag('familie').click({ button: 'right' });
	await item('Teilen …').click();
	await dlg.waitFor({ timeout: 10000 });
	check('tag dialog: title', await dlg.locator('h2').innerText() === 'Teilen: familie (Tag)', await dlg.locator('h2').innerText());
	check('tag dialog: warning "dynamisch"', (await dlg.locator('#sh-tag').innerText()).includes('Tag-Freigaben sind dynamisch') && (await dlg.locator('#sh-tag').innerText()).includes('„familie“'), await dlg.locator('#sh-tag').innerText().catch(() => ''));
	await dlg.locator('#sh-name').uncheck();
	await dlg.locator('#sh-geo').press('Space');
	check('tag dialog: location switch on by keyboard', await dlg.locator('#sh-geo').getAttribute('aria-checked') === 'true');
	await dlg.locator('#sh-ok').click();
	await page.waitForFunction(() => /\/s\/[A-Za-z0-9]{43}$/.test(document.getElementById('sh-link')?.value || ''), null, { timeout: 15000 }).catch(() => {});
	check('tag: link created without display name', LINK.test(await dlg.locator('#sh-link').inputValue()) && (await list()).find(s => s.kind === 'tag')?.showName === false);
	check('tag: link created with location data', (await list()).find(s => s.kind === 'tag')?.geo === true);
	await dlg.locator('#sh-geo').click();
	await dlg.locator('#sh-ok').click();
	await page.waitForTimeout(800);
	check('existing link: location switch off again and saved', (await list()).find(s => s.kind === 'tag')?.geo === false);
	await tag('familie').click({ button: 'right' });
	await item('Freigabe verwalten …').click().catch(() => {});
	await dlg.waitFor({ timeout: 10000 }).catch(() => {});
	await dlg.locator('#sh-cancel').click();
	await page.waitForTimeout(300);
	check('mark: tag in the tree', await tag('familie').locator('.shm').count() === 1);

	// ---- overview "Shared" ----
	await sharedFilter.click();
	const table = page.locator('#shared table.sh');
	await table.waitFor({ timeout: 10000 });
	check('overview: heading "Geteilt (3 aktiv)"', (await page.locator('#shared h2').innerText()) === 'Geteilt (3 aktiv)', await page.locator('#shared h2').innerText().catch(() => ''));
	check('overview: column 2 out of the way', !(await page.locator('#p2').isVisible()));
	const trs = page.locator('#shared tr[data-share]');
	check('overview: 3 rows', await trs.count() === 3, String(await trs.count()));
	const tr = title => page.locator('#shared tr[data-share]', { has: page.locator('b', { hasText: new RegExp('^' + title + '$') }) }).first();
	const cells = async t => (await tr(t).locator('td').allInnerTexts()).map(x => x.replace(/\s+/g, ' ').trim());
	const cg = await cells('Garten');
	check('overview: notebook row (hint, kind, status, expiry, views)', cg[0] === 'Garten mit Unter-Notizbüchern · 3 Notizen' && cg[1] === 'Notizbuch' && cg[2] === 'aktiv'
		&& cg[3].startsWith(until20) && cg[3].endsWith('20 Tage') && cg[4] === '0', JSON.stringify(cg));
	const ct = await cells('Tomatensorten');
	check('overview: note row (notebook, 2 views, tomorrow)', ct[0] === 'Tomatensorten Garten' && ct[1] === 'Notiz' && ct[3].endsWith('morgen') && ct[4] === '2', JSON.stringify(ct));
	const cf = await cells('familie');
	check('overview: tag row (dynamic)', /^familie dynamisch · zurzeit \d+ Notizen?$/.test(cf[0]) && cf[1] === 'Tag', JSON.stringify(cf));
	check('overview: explanation below', (await page.locator('#shared .hint').last().innerText()).startsWith('Deaktivieren = Link zeigt „ungültig“'));
	await shot('04-filter-geteilt-tabelle.png');
	// copy, deactivate, activate, new link in the table
	await tr('Tomatensorten').locator('button', { hasText: 'Kopieren' }).click();
	await page.waitForTimeout(300);
	check('overview: copy puts the link in the clipboard', await clip() === noteUrl, await clip());
	await tr('Tomatensorten').locator('button', { hasText: 'Deaktivieren' }).click();
	await page.waitForFunction(() => [...document.querySelectorAll('#shared tr[data-share]')].some(r => r.textContent.includes('Tomatensorten') && r.textContent.includes('deaktiviert')), null, { timeout: 10000 }).catch(() => {});
	check('overview: deactivate (status, link 404, counter 2 active)', (await cells('Tomatensorten'))[2] === 'deaktiviert' && await pub(noteUrl) === 404
		&& (await sharedFilter.locator('.cnt').innerText()) === '2');
	await shot('05-filter-geteilt-deaktiviert.png');
	await tr('Tomatensorten').locator('button', { hasText: 'Aktivieren' }).click();
	await page.waitForFunction(() => [...document.querySelectorAll('#shared tr[data-share]')].some(r => r.textContent.includes('Tomatensorten') && r.textContent.includes('aktiv') && !r.textContent.includes('deaktiviert')), null, { timeout: 10000 }).catch(() => {});
	check('overview: activate (link 200)', (await cells('Tomatensorten'))[2] === 'aktiv' && await pub(noteUrl) === 200);
	await tr('Tomatensorten').locator('button', { hasText: 'Neuer Link' }).click();
	await page.waitForTimeout(800);
	check('overview: new link: toast', (await toast()).includes('Neuer Link'), await toast());
	await tr('Tomatensorten').locator('button', { hasText: 'Kopieren' }).click();
	await page.waitForTimeout(300);
	const newUrl = await clip();
	check('overview: new link: old link 404, new 200', LINK.test(newUrl) && newUrl !== noteUrl && await pub(noteUrl) === 404 && await pub(newUrl) === 200, newUrl);
	check('overview: new link keeps the counter', Number((await cells('Tomatensorten'))[4]) >= 2, JSON.stringify(await cells('Tomatensorten')));
	noteUrl = newUrl;
	// "Ändern" opens the dialog of the row
	await tr('familie').locator('button', { hasText: 'Ändern' }).click();
	await dlg.waitFor({ timeout: 10000 });
	check('overview: "Ändern" opens the dialog', await dlg.locator('h2').innerText() === 'Freigabe: familie (Tag)');
	check('dialog: no admin reason while nothing stricter applies', !(await dlg.locator('#sh-reason').isVisible()));
	await dlg.locator('#sh-cancel').click();

	// ---- a password required later by the admin: the owner sees why the links without one stopped ----
	const reopen = async want => {   // Nextcloud keeps app config in APCu for a few seconds: reload until it shows
		for (let i = 0; i < 20; i++) {
			await page.reload();
			await page.locator('#tree button.go[data-folder]').first().waitFor({ timeout: 120000 });
			await sharedFilter.click();
			await table.waitFor({ timeout: 10000 });
			if ((await cells('familie'))[2] === want) return true;
			await page.waitForTimeout(500);
		}
		return false;
	};
	occ('config:app:set', 'note4all', 'share_password_required', '--value=yes');
	check('password required later: status "Passwort nötig (Admin-Vorgabe)" for the tag link without password', await reopen('Passwort nötig (Admin-Vorgabe)'),
		JSON.stringify(await cells('familie')));
	check('password required later: the notebook link with password stays active', (await cells('Garten'))[2] === 'aktiv', JSON.stringify(await cells('Garten')));
	await shot('05b-filter-geteilt-passwort-noetig.png');
	await tr('familie').locator('button', { hasText: 'Ändern' }).click();
	await dlg.waitFor({ timeout: 10000 });
	const why = await dlg.locator('#sh-reason').innerText().catch(() => '');
	check('dialog: tells why (admin requires a password now)', await dlg.locator('#sh-reason').isVisible() && why.startsWith('Der Admin schreibt jetzt ein Passwort vor'), why);
	await dlg.locator('#sh-cancel').click();
	occ('config:app:set', 'note4all', 'share_password_required', '--value=no');
	check('password no longer required: status "aktiv" again', await reopen('aktiv'), JSON.stringify(await cells('familie')));

	// ---- revoke ----
	await folder('Garten').click({ button: 'right' });
	await item('Freigabe verwalten …').click();
	await dlg.waitFor({ timeout: 10000 });
	await dlg.locator('#sh-revoke').click();
	check('revoke asks once more (second click)', await dlg.isVisible() && (await dlg.locator('#sh-revoke').innerText()).includes('Wirklich'));
	await dlg.locator('#sh-revoke').click();
	await dlg.waitFor({ state: 'detached', timeout: 10000 }).catch(() => {});
	await page.waitForTimeout(300);
	check('revoke: dialog closed, toast', await dlg.count() === 0 && (await toast()).includes('widerrufen'), await toast());
	check('revoke: link 404, mark gone, row gone', await pub(gartenUrl) === 404 && await folder('Garten').locator('.shm').count() === 0
		&& await tr('Garten').count() === 0);
	// narrow screen: the overview stays usable
	await page.setViewportSize({ width: 390, height: 800 });
	await page.waitForTimeout(300);
	const wide = await page.evaluate(() => document.documentElement.scrollWidth);
	const btn = tr('Tomatensorten').locator('button', { hasText: 'Widerrufen' });
	check('narrow screen: overview shown, no horizontal scrolling, buttons visible', await table.isVisible() && wide <= 392 && await btn.isVisible(), String(wide));
	await shot('06-filter-geteilt-handy.png');
	for (const t of ['Tomatensorten', 'familie']) {
		await tr(t).locator('button', { hasText: 'Widerrufen' }).click();
		await tr(t).locator('button', { hasText: 'Wirklich' }).click();
		await tr(t).waitFor({ state: 'detached', timeout: 10000 }).catch(() => {});
	}
	check('revoke in the table: all gone, link 404', (await list()).length === 0 && await pub(noteUrl) === 404 && (await sharedFilter.locator('.cnt').innerText()) === '0');
	await page.setViewportSize({ width: 1400, height: 850 });

	// ---- nothing kept in the browser, no errors ----
	const store = await page.evaluate(async () => ({
		idb: (await indexedDB.databases()).map(d => d.name), caches: await caches.keys().catch(e => ['error ' + e.message]),
		local: Object.keys(localStorage).sort(), session: sessionStorage.length, sw: (await navigator.serviceWorker.getRegistrations()).length,
	}));
	const writes = await page.evaluate(() => window.__n4aWrites);
	check('nothing kept in the browser (storage, IndexedDB, Cache Storage, service worker)', writes === 0 && store.idb.length === 0 && store.caches.length === 0
		&& store.session === 0 && store.sw === 0 && store.local.filter(k => !k.startsWith('nextcloud_') && !keysBefore.includes(k)).length === 0, JSON.stringify({ writes, store }));
	check('no JavaScript error in the console', consoleErr.length === 0, consoleErr.join(' | ').slice(0, 400));
	check('no browser dialog', dialogs.length === 0, dialogs.join(' | '));
	// leftovers of a failed run: revoke
	await page.evaluate(async () => {
		const root = document.getElementById('n4o');
		const r = await fetch(root.dataset.base + 'api/shares', { headers: { 'X-Note4ALL': '1' } });
		for (const s of (await r.json()).shares) {
			await fetch(root.dataset.base + 'api/shares/' + s.id + '/revoke', { method: 'POST', headers: { 'X-Note4ALL': '1', requesttoken: root.dataset.token } });
		}
	});
	occ('user:setting', '--delete', process.env.USER_1, 'note4all', 'online_hidden_notes');
	// The login in a de-DE browser stored the user's language; later checks compare pages with and without login.
	for (const k of ['lang', 'locale']) { try { occ('user:setting', '--delete', process.env.USER_1, 'core', k); } catch { /* not set */ } }
	await browser.close();
	await anon.dispose();
	console.log(`share browser checks (owner): ${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
