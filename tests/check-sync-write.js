// Write check: a note created in the web app arrives as a file in the user's Nextcloud sync folder, and so does
// a 2 MB attachment.
// Positive control for the containment rules (tests/check-isolation.js): they must not break uploads.
// Usage: PW=<path to playwright-core> CHROME=<chrome binary> CONTAINER=nc-v33 NC=http://127.0.0.1:8183 \
//        PROFILE=<fresh dir> node tests/check-sync-write.js
// It runs as its own throwaway account (created with occ in CONTAINER, language de_DE as the German strings below
// expect, deleted at the end) and creates its own notebook first, so the start is the same on every run: with the
// shared test account the web app opened on "Alle Notizen" (no add button there) when earlier runs had left many
// notebooks, and an empty sync folder has none (the web app adds no welcome notebook). The random password is never printed.
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);
const { NC, WEB, args } = require('./browser-env'); // NOTES set: the web app runs at the notes address
const C = process.env.CONTAINER;
if (!C) { console.error('CONTAINER is needed (the check creates its own account)'); process.exit(2); }
const occ = (a, env = []) => execFileSync('docker', ['exec', '-u', 'www-data', ...env.flatMap(e => ['-e', e]), C, 'php', 'occ', ...a], { stdio: 'pipe' }).toString();
// Accounts of interrupted runs first.
for (const u of Object.keys(JSON.parse(occ(['user:list', '--output=json'])))) if (u.startsWith('n4a-sw-')) occ(['user:delete', u]);
const USER = `n4a-sw-${Date.now().toString(36)}`;
process.env.NC_PASS = 'N4a-' + require('crypto').randomBytes(18).toString('base64url');
occ(['user:add', '--password-from-env', USER], ['OC_PASS=' + process.env.NC_PASS]);
occ(['user:setting', USER, 'core', 'lang', 'de_DE']);
process.on('exit', () => { try { occ(['user:delete', USER]); } catch (e) { /* best effort */ } });
const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };
const auth = { Authorization: 'Basic ' + Buffer.from(`${USER}:${process.env.NC_PASS}`).toString('base64') };
const folder = `${NC}/remote.php/dav/files/${encodeURIComponent(USER)}/Joplin/`;

// Newest note files in the sync folder (Basic auth, outside the browser).
async function newestNotes(n) {
	const r = await fetch(folder, { method: 'PROPFIND', headers: Object.assign({ Depth: '1' }, auth) });
	const xml = await r.text();
	const items = [...xml.matchAll(/<d:response>([\s\S]*?)<\/d:response>/g)].map(m => ({
		href: (m[1].match(/<d:href>([^<]*)<\/d:href>/) || [])[1] || '',
		mod: Date.parse((m[1].match(/<d:getlastmodified>([^<]*)</) || [])[1] || 0),
	})).filter(i => i.href.endsWith('.md'));
	return items.sort((a, b) => b.mod - a.mod).slice(0, n);
}

(async () => {
	const title = `Note4ALL sync check ${Date.now()}`;
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, args, locale: 'de-DE', viewport: { width: 1280, height: 800 },
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	const cspBlocks = []; page.on('console', m => { if (/Content Security Policy|Refused to/i.test(m.text()) && !/joplinapp\.org\/connection_check/.test(m.text())) cspBlocks.push(m.text().slice(0, 200)); });
	await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
	await page.goto(`${NC}/index.php/apps/note4all/`);
	await page.waitForFunction(() => window.crossOriginIsolated && window.ndConfig, null, { timeout: 120000, polling: 1000 });
	await page.waitForTimeout(20000);

	// Own notebook (the empty sync folder has none); the new notebook is then the selected one.
	await page.getByRole('button', { name: /Notizbuch erstellen/i }).click(); await page.waitForTimeout(2000);
	await page.getByPlaceholder('Titel des Notizbuchs eingeben').fill('Sync-Prüfung');
	await page.getByRole('button', { name: 'Änderungen speichern' }).click(); await page.waitForTimeout(3000);
	// New note with a unique title.
	await page.getByRole('button', { name: 'Neu hinzufügen' }).click(); await page.waitForTimeout(1500);
	await page.getByText('Neue Notiz', { exact: false }).last().click(); await page.waitForTimeout(4000);
	await page.getByPlaceholder('Titel hinzufügen').fill(title); await page.waitForTimeout(5000);
	check('note created in the web app', await page.getByPlaceholder('Titel hinzufügen').inputValue() === title);

	// Synchronise.
	await page.goto(`${WEB}`); await page.waitForTimeout(30000);
	// Side menu (top left); with many notes it can take a moment before its sync entry is visible.
	const syncButton = page.getByText('Synchronisieren', { exact: true });
	// (A closed menu still counts as visible for Playwright, but its content is inert: retry opening it.)
	for (let i = 0; i < 4; i++) {
		await page.mouse.click(31, 26); await page.waitForTimeout(3000);
		if (await syncButton.click({ timeout: 5000 }).then(() => true, () => false)) break;
	}
	// The status line appears when the sync has ended (slow with many notes: a fresh profile loads the whole test
	// folder, over 1000 items after many runs, which took more than 2 minutes); then let it settle. At most 5 minutes,
	// as for the note's arrival in check-attachment.js and check-offline.js.
	const syncStart = Date.now();
	await page.waitForFunction(() => /Abgeschlossen|Letzte Fehlermeldung|Last error/.test(document.body.innerText), null, { timeout: 300000, polling: 2000 }).catch(() => {});
	console.log(`INFO sync status line after ${Math.round((Date.now() - syncStart) / 1000)} s`);
	await page.waitForTimeout(10000);
	const t = (await page.evaluate(() => document.body.innerText)).replace(/\n+/g, ' | ');
	// "Abgeschlossen" is shown after failed syncs too; an error shows up as "Letzte Fehlermeldung" (last error).
	const syncErr = (t.match(/(Letzte Fehlermeldung|Last error)[^|]*/i) || [''])[0];
	check('sync finished without error', /Abgeschlossen/.test(t) && !syncErr, syncErr || (t.match(/Abgeschlossen[^|]*/) || [''])[0]);
	check('no CSP blocks during sync', cspBlocks.length === 0, cspBlocks.join(' || ').slice(0, 300));

	// A 2 MB attachment as Joplin uploads it (fetch PUT of the resource file through the bridge and the passthrough).
	const up = await page.evaluate(async () => {
		const b = new Uint8Array(2 * 1024 * 1024);
		for (let i = 0; i < b.length; i += 65536) crypto.getRandomValues(b.subarray(i, i + 65536));
		const id = [...crypto.getRandomValues(new Uint8Array(16))].map(x => x.toString(16).padStart(2, '0')).join('');
		const r = await fetch(window.ndConfig.davUrl + '/.resource/' + id, { method: 'PUT', body: b });
		const h = [...new Uint8Array(await crypto.subtle.digest('SHA-256', b))].map(x => x.toString(16).padStart(2, '0')).join('');
		return { status: r.status, id, h };
	});
	await ctx.close();
	const got = await fetch(`${folder}.resource/${up.id}`, { headers: auth });
	const gotHash = require('crypto').createHash('sha256').update(Buffer.from(await got.arrayBuffer())).digest('hex');
	check('2 MB attachment uploaded through the bridge arrives identical', up.status === 201 && gotHash === up.h, `PUT ${up.status}, GET ${got.status}`);
	await fetch(`${folder}.resource/${up.id}`, { method: 'DELETE', headers: auth });

	// The note is a file in the Nextcloud sync folder.
	let found = null;
	for (const it of await newestNotes(20)) {
		const body = await (await fetch(new URL(it.href, NC), { headers: auth })).text();
		if (body.startsWith(title + '\n')) { found = it.href; break; }
	}
	check('note file in the Nextcloud sync folder (WebDAV)', !!found, found || 'not among the 20 newest .md files');
	if (found) await fetch(new URL(found, NC), { method: 'DELETE', headers: auth });
	process.exit(results.every(Boolean) ? 0 : 1);
})().catch(e => { console.error('ERR', e.message.slice(0, 500)); process.exit(2); });
