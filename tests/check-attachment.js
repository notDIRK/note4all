// Attachment check: a note with an image, synced from another client (written straight into the sync folder),
// shows the image in the web app. Positive control for the image rules of the app's policy (img-src without
// the rest of Nextcloud): images of notes come from the app's own database, not from Nextcloud URLs.
// Usage: PW=<path to playwright-core> CHROME=<chrome binary> CONTAINER=nc-v33 NC=http://127.0.0.1:8183 \
//        PROFILE=<fresh dir> node tests/check-attachment.js
// It runs as its own throwaway account (tests/browser-env.js ownAccount; deleted at the end): with the shared test
// account and thousands of items left by earlier runs, the note did not show up within 5 minutes.
const { chromium } = require(process.env.PW);
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { NC, WEB, args, ownAccount } = require('./browser-env'); // NOTES set: the web app runs at the notes address
if (!process.env.CONTAINER) { console.error('CONTAINER is needed (the check creates its own account)'); process.exit(2); }
const USER = ownAccount(process.env.CONTAINER, 'n4a-att-');
const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };
const auth = { Authorization: 'Basic ' + Buffer.from(`${USER}:${process.env.NC_PASS}`).toString('base64') };
const D = `${NC}/remote.php/dav/files/${encodeURIComponent(USER)}/Joplin/`;
const put = (p, body) => fetch(D + p, { method: 'PUT', headers: auth, body }).then(r => r.status);
const del = p => fetch(D + p, { method: 'DELETE', headers: auth }).catch(() => {});
const id = () => crypto.randomBytes(16).toString('hex');
const FOLDER = id(), NOTE = id(), RES = id();
const PNG = fs.readFileSync(path.join(__dirname, '../images/webapp-icons/icon-192.png')); // 192x192
const T = 'Note4ALL attachment check ' + Date.now();
const iso = new Date().toISOString(), ms = Date.now();
const common = `created_time: ${iso}\nupdated_time: ${iso}\nuser_created_time: ${iso}\nuser_updated_time: ${iso}\nencryption_cipher_text: \nencryption_applied: 0\nis_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: `;
const items = {
	[`${FOLDER}.md`]: `${T} folder\n\nid: ${FOLDER}\n${common}\nparent_id: \nicon: \ndeleted_time: 0\ntype_: 2`,
	[`.resource/${RES}`]: PNG,
	[`${RES}.md`]: `logo.png\n\nid: ${RES}\nmime: image/png\nfilename: \n${common}\nfile_extension: png\nencryption_blob_encrypted: 0\nsize: ${PNG.length}\nblob_updated_time: ${ms}\nocr_text: \nocr_details: \nocr_status: 0\nocr_error: \ntype_: 4`,
	[`${NOTE}.md`]: `${T}\n\nImage:\n\n![logo](:/${RES})\n\nid: ${NOTE}\nparent_id: ${FOLDER}\n${common}\nis_conflict: 0\nlatitude: 0.00000000\nlongitude: 0.00000000\naltitude: 0.0000\nauthor: \nsource_url: \nis_todo: 0\ntodo_due: 0\ntodo_completed: 0\nsource: joplin-desktop\nsource_application: net.cozic.joplin-desktop\napplication_data: \norder: 0\nmarkup_language: 1\nconflict_original_id: \ndeleted_time: 0\ntype_: 1`,
};

(async () => {
	const st = [];
	// The sync folder of the new account, as another Joplin client set it up.
	for (const p of ['', '.resource/']) await fetch(D + p, { method: 'MKCOL', headers: auth });
	for (const [p, b] of Object.entries(items)) st.push(await put(p, b));
	check('test note with image written to the sync folder', st.every(s => s === 201), st.join(','));
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, args, locale: 'de-DE', viewport: { width: 1280, height: 800 },
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	const imgBlocks = [];
	const watch = p => p.on('console', m => { if (/Refused to load the image|img-src|media-src/i.test(m.text())) imgBlocks.push(m.text().slice(0, 200)); });
	watch(page);
	await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
	await page.goto(`${NC}/index.php/apps/note4all/`);
	await page.waitForFunction(() => window.crossOriginIsolated && window.ndConfig, null, { timeout: 120000, polling: 1000 });
	// The note arrives with the automatic sync after start.
	const arrived = await page.waitForFunction(t => document.body.innerText.includes(t), T, { timeout: 300000, polling: 2000 }).then(() => true, () => false);
	check('note arrived in the web app', arrived);
	await page.waitForTimeout(20000); // resource download
	const folderEntry = page.getByText(T + ' folder', { exact: true });
	for (let i = 0; i < 4 && !(await folderEntry.click({ timeout: 5000 }).then(() => true, () => false)); i++) { await page.mouse.click(31, 26); await page.waitForTimeout(3000); }
	await page.waitForTimeout(3000);
	await page.getByText(T, { exact: true }).first().click({ timeout: 30000 }).catch(e => console.log('INFO open note: ' + e.message.slice(0, 80)));
	// The note viewer renders in a sandboxed frame; look for the image in every frame.
	let shown = [];
	for (let i = 0; i < 20 && !shown.some(s => s.startsWith('192x192')); i++) {
		await page.waitForTimeout(3000);
		shown = [];
		for (const f of page.frames()) {
			const imgs = await f.evaluate(() => [...document.images].map(i => i.naturalWidth + 'x' + i.naturalHeight + ' ' + i.src.slice(0, 20))).catch(() => []);
			shown.push(...imgs);
		}
	}
	check('image of the note shown (192x192)', shown.some(s => s.startsWith('192x192')), JSON.stringify(shown.slice(0, 5)));
	check('no image blocked by the policy', imgBlocks.length === 0, imgBlocks.join(' || ').slice(0, 300));
	await ctx.close();
	for (const p of Object.keys(items)) await del(p);
	const n = results.filter(Boolean).length;
	console.log(`${n}/${results.length} passed`);
	process.exit(results.every(Boolean) ? 0 : 1);
})().catch(async e => { console.error('ERROR', e.message.slice(0, 300)); for (const p of Object.keys(items)) await del(p); process.exit(2); });
