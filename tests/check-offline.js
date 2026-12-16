// Offline check: after one online start, the web app opens a note (viewer) and a new note (editor) without network.
// Both run in sandboxed frames (frame document sandbox-frame.html), which the service worker does not answer; the
// frame document must come from the browser's HTTP cache (versioned URL, cached for good).
// Usage: PW=<path to playwright-core> CHROME=<chrome binary> NC=http://127.0.0.1:8183 NC_USER=.. NC_PASS=.. \
//        PROFILE=<fresh dir> node tests/check-offline.js
// The password comes from the environment and is never printed. The test items are deleted at the end.
const { chromium } = require(process.env.PW);
const crypto = require('crypto');
const { NC, WEB, args } = require('./browser-env'); // NOTES set: the web app runs at the notes address
const USER = process.env.NC_USER;
const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };
const auth = { Authorization: 'Basic ' + Buffer.from(`${USER}:${process.env.NC_PASS}`).toString('base64') };
const D = `${NC}/remote.php/dav/files/${encodeURIComponent(USER)}/Joplin/`;
const put = (p, body) => fetch(D + p, { method: 'PUT', headers: auth, body }).then(r => r.status);
const del = p => fetch(D + p, { method: 'DELETE', headers: auth }).catch(() => {});
const id = () => crypto.randomBytes(16).toString('hex');
const FOLDER = id(), NOTE = id();
const T = 'Note4ALL offline check ' + Date.now();
const iso = new Date().toISOString();
const common = `created_time: ${iso}\nupdated_time: ${iso}\nuser_created_time: ${iso}\nuser_updated_time: ${iso}\nencryption_cipher_text: \nencryption_applied: 0\nis_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: `;
const items = {
	[`${FOLDER}.md`]: `${T} folder\n\nid: ${FOLDER}\n${common}\nparent_id: \nicon: \ndeleted_time: 0\ntype_: 2`,
	[`${NOTE}.md`]: `${T}\n\nFormel $x^2$\n\n- [ ] offen\n\nid: ${NOTE}\nparent_id: ${FOLDER}\n${common}\nis_conflict: 0\nlatitude: 0.00000000\nlongitude: 0.00000000\naltitude: 0.0000\nauthor: \nsource_url: \nis_todo: 0\ntodo_due: 0\ntodo_completed: 0\nsource: joplin-desktop\nsource_application: net.cozic.joplin-desktop\napplication_data: \norder: 0\nmarkup_language: 1\nconflict_original_id: \ndeleted_time: 0\ntype_: 1`,
};

// Opens the test note and returns what the viewer frame shows.
async function openNote(page) {
	const folderEntry = page.getByText(T + ' folder', { exact: true });
	for (let i = 0; i < 4 && !(await folderEntry.click({ timeout: 5000 }).then(() => true, () => false)); i++) { await page.mouse.click(31, 26); await page.waitForTimeout(3000); }
	await page.waitForTimeout(3000);
	await page.getByText(T, { exact: true }).first().click({ timeout: 30000 }).catch(e => console.log('INFO open note: ' + e.message.slice(0, 80)));
	let r = null;
	for (let i = 0; i < 10 && !(r && r.katex); i++) {
		await page.waitForTimeout(3000);
		for (const f of page.frames()) {
			const x = await f.evaluate(() => ({ katex: document.querySelectorAll('.katex').length, href: location.href })).catch(() => null);
			if (x && x.katex) r = x;
		}
	}
	return { r, frames: page.frames().map(f => f.url().slice(0, 70)) };
}

async function newNoteEditor(page, text) {
	await page.getByRole('button', { name: 'Neu hinzufügen' }).click().catch(() => {}); await page.waitForTimeout(1500);
	await page.getByText('Neue Notiz', { exact: false }).last().click().catch(() => {}); await page.waitForTimeout(4000);
	let editor = null;
	for (let i = 0; i < 8 && !editor; i++) {
		for (const f of page.frames()) if (await f.locator('.cm-content').count().catch(() => 0)) editor = f;
		if (!editor) await page.waitForTimeout(2000);
	}
	if (!editor) return { typed: '', frames: page.frames().map(f => f.url().slice(0, 70)) };
	await editor.locator('.cm-content').click(); await page.keyboard.type(text, { delay: 10 }); await page.waitForTimeout(2000);
	return { typed: await editor.evaluate(() => document.querySelector('.cm-content').innerText).catch(() => '') };
}

(async () => {
	const st = [];
	for (const [p, b] of Object.entries(items)) st.push(await put(p, b));
	check('test note written to the sync folder', st.every(s => s === 201), st.join(','));
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, args, locale: 'de-DE', viewport: { width: 1280, height: 800 },
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
	await page.goto(`${NC}/index.php/apps/note4all/`);
	await page.waitForFunction(() => window.crossOriginIsolated && window.ndConfig, null, { timeout: 120000, polling: 1000 }).catch(() => {});
	check('online: note arrived', await page.waitForFunction(t => document.body.innerText.includes(t), T, { timeout: 300000, polling: 2000 }).then(() => true, () => false));
	// Online once: the viewer (calibration: the check can see a rendered note).
	const on = await openNote(page);
	check('online: viewer renders the note', !!on.r, JSON.stringify(on.r || on.frames));

	// Offline: reload the app (from the service worker), open the note again and a new note.
	await ctx.setOffline(true);
	await page.reload().catch(e => console.log('INFO reload: ' + e.message.slice(0, 80)));
	const started = await page.waitForFunction(() => window.ndConfig && document.body.innerText.includes('Alle Notizen'), null, { timeout: 120000, polling: 1000 }).then(() => true, () => false);
	check('offline: app starts (control)', started);
	await page.waitForTimeout(10000);
	const off = await openNote(page);
	check('offline: viewer renders the note', !!off.r, JSON.stringify(off.r || off.frames));
	await page.reload().catch(() => {}); await page.waitForTimeout(15000);
	const ed = await newNoteEditor(page, 'offline getippt');
	check('offline: editor opens and takes input', (ed.typed || '').includes('offline getippt'), JSON.stringify(ed).slice(0, 200));
	await ctx.setOffline(false);
	await ctx.close();
	for (const p of Object.keys(items)) await del(p);
	console.log(`${results.filter(Boolean).length}/${results.length} passed`);
	process.exit(results.every(Boolean) ? 0 : 1);
})().catch(async e => { console.error('ERROR', e.message.slice(0, 300)); for (const p of Object.keys(items)) await del(p); process.exit(2); });
