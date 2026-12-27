// Browser test of B11 (0.6, mockup scene 1): the button "Schnellnotiz" in the head (always shown, also on a phone) and
// Alt+N make a note in the default notebook at once, the cursor in the text, the title from the first line (B2). The
// default notebook is a Nextcloud user setting (api/prefs defaultFolder), checked by the server: only a notebook of the
// user's own sync folder that is not in the trash and not encrypted; the tree answers it only while it is still such
// a notebook. Marked "Standard" in the tree; chosen in the view settings or by window.Note4ALL.setDefaultFolder()
// (the notebook menu's "Als Standard für neue Notizen"). None set (or gone): the notebook "Schnellnotizen" is made
// (or an existing one at the top level taken), set as the default, and said. Editing off: the button says why.
// Headless Chromium via playwright-core, run by tests/online/check-quick-browser.sh (its user 1, data of gen-quick.py).
// env: PW, CHROME, NC, CONTAINER, DATA, MANIFEST, USER_1, PASS_1, OUT (screenshots). Passwords are never printed.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);
const NC = process.env.NC;
const C = process.env.CONTAINER;
const DATA = process.env.DATA;
const I = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '.';
const USER = process.env.USER_1;
const ONLINE = NC + '/index.php/apps/note4all/online/';
const KEY = 'online_default_folder';
let fails = 0, n = 0, at = '';
const check = (name, ok, detail = '') => { n++; at = name; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const setting = k => { try { return occ('user:setting', USER, 'note4all', k).trim(); } catch { return ''; } }; // '' when not set
const setDefault = v => (v ? occ('user:setting', USER, 'note4all', KEY, v) : occ('user:setting', '--delete', USER, 'note4all', KEY));
const disk = id => { try { return execFileSync('docker', ['exec', C, 'cat', `${DATA}/${USER}/files/Joplin/${id}.md`], { encoding: 'utf8' }); } catch { return ''; } };
const field = (s, k) => (new RegExp('^' + k + ': (.*)$', 'm').exec(s) || [])[1];
const sleep = ms => new Promise(r => setTimeout(r, ms));
const until = async (fn, ms = 10000) => { for (let t = 0; t < ms; t += 200) { if (await fn()) return true; await sleep(200); } return false; };
/** Folders of the user's sync folder titled `title` (not in the trash), as ids. */
const foldersNamed = title => {
	const out = execFileSync('docker', ['exec', C, 'sh', '-c', `grep -l '^type_: 2$' ${DATA}/${USER}/files/Joplin/*.md || true`], { encoding: 'utf8' });
	return out.split('\n').filter(Boolean).map(f => path.basename(f, '.md')).filter(id => { const s = disk(id); return s.split('\n')[0] === title && field(s, 'deleted_time') === '0'; });
};

(async () => {
	for (const k of ['online_view', 'online_open_edit', 'online_pwa_hint', 'online_theme', KEY]) occ('user:setting', '--delete', USER, 'note4all', k);
	occ('user:setting', USER, 'note4all', 'online_editor', 'markdown'); // the Markdown field; the formatted editor at the end
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Europe/Berlin', viewport: { width: 1400, height: 850 } });
	const page = await ctx.newPage();
	const errors = [];
	page.on('pageerror', e => errors.push(at + ': ' + String(e)));
	page.on('console', m => { if (/Content.Security.Policy|Refused/i.test(m.text())) errors.push(at + ': ' + m.text()); });
	const posts = [];
	page.on('request', r => { if (r.method() === 'POST' && /\/online\/api\//.test(r.url())) posts.push({ url: r.url().replace(/.*\/online\/api\//, ''), body: r.postData() || '' }); });
	const postsTo = re => posts.filter(p => re.test(p.url));
	const body = p => { try { return JSON.parse(p.body); } catch { return {}; } };
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', USER);
	await page.fill('#password', process.env['PASS_' + '1']);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const shot = async name => page.screenshot({ path: path.join(OUT, name) }).catch(() => {});
	const ready = async (hash = '') => {
		await page.goto(ONLINE + hash);
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).waitFor({ timeout: 30000 });
	};
	// api/prefs as the page sends it (its CSRF token and header), with any body
	const prefs = b => page.evaluate(async b => {
		const r = await fetch(document.getElementById('n4o').dataset.base + 'api/prefs', { method: 'POST', body: typeof b === 'string' ? b : JSON.stringify(b),
			headers: { 'X-Note4ALL': '1', requesttoken: document.getElementById('n4o').dataset.token, 'Content-Type': 'application/json' } });
		return { status: r.status, j: await r.json().catch(() => null) };
	}, b);
	const tree = () => page.evaluate(async () => (await fetch(document.getElementById('n4o').dataset.base + 'api/tree', { headers: { 'X-Note4ALL': '1' } })).json());
	// the notebook of the note in the editor, by its title in the editor's head line ("Bearbeiten · Notizbuch Privat · …")
	const T = { [I.Q]: 'Privat', [I.P]: 'Projekt', [I.S]: 'Sub' };
	// updated on purpose (B22): the notebook of the note in the editor is the last part of the note head's path
	const edFolder = () => page.evaluate(() => {
		if (!document.getElementById('edit-body') && !document.getElementById('edit-wys')) return null;
		const c = [...document.querySelectorAll('#reader #note-nb button.crumb[data-folder]')];
		return c.length ? c[c.length - 1].dataset.folder : null;
	});
	const inBody = () => page.evaluate(() => { const a = document.activeElement; return !!a && (a.id === 'edit-body' || !!a.closest?.('#edit-wys')); });
	const saved = () => until(async () => /Gespeichert/.test(await page.locator('#edit-dirty').innerText().catch(() => '')), 15000);

	try {
		await ready();
		// ---- the server checks the setting ----
		const bad = [['not an id', { defaultFolder: 'zz' }], ['a number', { defaultFolder: 123 }], ['a list', { defaultFolder: [I.Q] }],
			['an id no notebook of the user has (another user\'s, made up)', { defaultFolder: 'f9'.repeat(16) }], ['a note, not a notebook', { defaultFolder: I.A }],
			['a notebook in the trash', { defaultFolder: I.X }], ['an encrypted notebook', { defaultFolder: I.E }]];
		for (const [what, b] of bad) {
			const r = await prefs(b);
			check(`(server) refuses ${what}: 400, nothing stored`, r.status === 400 && setting(KEY) === '', r.status + ' ' + setting(KEY));
		}
		let r = await prefs({ defaultFolder: I.Q });
		check('(server) takes a notebook of the user: 200, answered and stored', r.status === 200 && r.j?.defaultFolder === I.Q && setting(KEY) === I.Q, JSON.stringify(r.j?.defaultFolder) + ' ' + setting(KEY));
		check('(server) the tree answers the default notebook', (await tree()).defaultFolder === I.Q);
		r = await prefs({ defaultFolder: '' });
		check('(server) "" resets: 200, nothing stored', r.status === 200 && r.j?.defaultFolder === '' && setting(KEY) === '', setting(KEY));
		r = await prefs({ defaultFolder: I.S2 });
		r = await prefs({ defaultFolder: null });
		check('(server) null resets too', r.status === 200 && r.j?.defaultFolder === '' && setting(KEY) === '', setting(KEY));
		setDefault(I.X); // stored before the notebook went into the trash
		check('(server) a stored notebook now in the trash: the tree answers none', (await tree()).defaultFolder === '');
		setDefault('');

		// ---- the button in the head, the mark in the tree, the JS functions ----
		setDefault(I.Q);
		await ready();
		const qb = page.locator('#hacts #quick-btn');
		check('(B11) "Schnellnotiz" in the head, before "Darstellung"', await qb.count() === 1
			&& await page.evaluate(() => document.getElementById('quick-btn')?.nextElementSibling?.id === 'theme-btn'));
		check('(B11) the button says its text and Alt+N', /Schnellnotiz/.test(await qb.innerText()) && await qb.getAttribute('aria-keyshortcuts') === 'Alt+N'
			&& /Alt\+N/.test(await qb.getAttribute('title') || ''), await qb.getAttribute('title'));
		const mark = page.locator(`#tree button.go[data-folder="${I.Q}"] .std`);
		check('(B11) the default notebook is marked "Standard" in the tree (text, with a title)', await mark.count() === 1 && (await mark.innerText()).trim() === 'Standard'
			&& !!(await mark.getAttribute('title')));
		check('(B11) only there', await page.locator('#tree .std').count() === 1);
		check('(B11) window.Note4ALL.defaultFolderId()', await page.evaluate(() => window.Note4ALL?.defaultFolderId?.()) === I.Q);
		await shot('quick-head.png');

		// ---- click: a note in the default notebook, cursor in the text, the title from the first line ----
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click(); // another notebook is open: the note still goes to the default
		await qb.click();
		await page.locator('#edit-body').waitFor({ timeout: 10000 });
		check('(B11) click: the editor of a new note in the default notebook', await edFolder() === I.Q, String(await edFolder()));
		check('(B11) the cursor is in the text, not in the title', await inBody());
		await page.keyboard.type('Brot kaufen\nund Milch');
		check('(B2) the title follows the first line', await page.locator('#edit-title').inputValue() === 'Brot kaufen');
		check('(B11) autosave writes the note into the default notebook', await saved());
		const made = postsTo(/^create\/note$/).map(body).pop() || {};
		check('(B11) create/note with the default notebook', made.folder === I.Q && made.title === 'Brot kaufen', JSON.stringify(made));
		const newId = await page.evaluate(() => (/#note=([0-9a-f]{32})/.exec(location.hash) || [])[1] || '');
		const onDisk = disk(newId);
		check('(B11) the file: in Privat, title and text', field(onDisk, 'parent_id') === I.Q && onDisk.startsWith('Brot kaufen\n\nBrot kaufen\nund Milch'), onDisk.slice(0, 60));

		// ---- Alt+N (from the tree), Ctrl+Alt+N stays "new note in this notebook" ----
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).focus();
		await page.keyboard.press('Alt+N');
		check('(B11) Alt+N: a new note in the default notebook', await until(async () => await edFolder() === I.Q && !(await page.evaluate(() => /#note=/.test(location.hash)))), String(await edFolder()));
		check('(B11) Alt+N: the cursor in the text', await inBody());
		await page.keyboard.press('Alt+N'); // again in the empty text: nothing typed, still one new note
		check('(B11) Alt+N in the text types nothing', await page.locator('#edit-body').inputValue() === '');
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).focus();
		await page.keyboard.press('Control+Alt+N');
		check('(B11) Ctrl+Alt+N still makes the note in the open notebook', await until(async () => await edFolder() === I.P), String(await edFolder()));
		await page.keyboard.press('Escape');

		// ---- choose the default: window.Note4ALL.setDefaultFolder (the notebook menu) and the view settings ----
		await ready();
		const set = await page.evaluate(async id => { try { await window.Note4ALL.setDefaultFolder(id); return 'ok'; } catch (e) { return String(e); } }, I.P);
		check('(B11) setDefaultFolder(id) stores it', set === 'ok' && setting(KEY) === I.P, set + ' ' + setting(KEY));
		check('(B11) the mark moves to that notebook', await until(async () => await page.locator(`#tree button.go[data-folder="${I.P}"] .std`).count() === 1 && await page.locator('#tree .std').count() === 1));
		const no = await page.evaluate(async id => { try { await window.Note4ALL.setDefaultFolder(id); return 'ok'; } catch (e) { return 'refused'; } }, I.X);
		check('(B11) setDefaultFolder(a notebook in the trash) is refused, the default stays', no === 'refused' && setting(KEY) === I.P, no + ' ' + setting(KEY));
		const reset = await page.evaluate(async () => { await window.Note4ALL.setDefaultFolder(null); return window.Note4ALL.defaultFolderId(); });
		check('(B11) setDefaultFolder(null) resets', reset === '' && setting(KEY) === '' && await until(async () => await page.locator('#tree .std').count() === 0), String(reset));
		await page.evaluate(id => window.Note4ALL.setDefaultFolder(id), I.Q);
		// the view settings (Aa) of a note
		await page.goto(ONLINE + '#note=' + I.C);
		// the note opens in the editor (B16): its "Aa" only once the editor is drawn (before, column 3 was redrawn under the panel)
		await page.locator('#edit-title').waitFor({ timeout: 15000 }).catch(() => {});
		await page.locator('#view-btn').first().waitFor({ timeout: 15000 });
		await page.locator('#view-btn').first().click();
		const sel = page.locator('#view-dlg select#view-default');
		check('(B11) the view settings choose the default notebook', await sel.count() === 1 && await sel.inputValue() === I.Q);
		const opts = await sel.locator('option').evaluateAll(os => os.map(o => o.value));
		check('(B11) its choices: none, and the usable notebooks only', opts[0] === '' && opts.includes(I.P) && opts.includes(I.S2) && !opts.includes(I.X) && !opts.includes(I.E), JSON.stringify(opts));
		check('(B11) the choice has a label', /Standard-Notizbuch/.test(await page.locator('label[for="view-default"]').innerText().catch(() => '')));
		await sel.selectOption(I.S);
		check('(B11) choosing stores it', await until(() => setting(KEY) === I.S), setting(KEY));
		await shot('quick-settings.png');
		await page.keyboard.press('Escape');

		// ---- none set: "Schnellnotizen" is made, set as the default and said ----
		setDefault('');
		check('(setup) no notebook "Schnellnotizen" yet', foldersNamed('Schnellnotizen').length === 0);
		await ready();
		posts.length = 0;
		await qb.click();
		await page.locator('#edit-body').waitFor({ timeout: 15000 });
		const nb = foldersNamed('Schnellnotizen');
		T[nb[0]] = 'Schnellnotizen';
		check('(B11) none set: the notebook "Schnellnotizen" is made at the top level', nb.length === 1 && field(disk(nb[0]), 'parent_id') === '', JSON.stringify(nb));
		check('(B11) … through create/folder', postsTo(/^create\/folder$/).length === 1 && body(postsTo(/^create\/folder$/)[0]).title === 'Schnellnotizen');
		check('(B11) … set as the default', setting(KEY) === nb[0], setting(KEY));
		check('(B11) … the new note is in it, cursor in the text', await edFolder() === nb[0] && await inBody(), String(await edFolder()));
		const said = await page.locator('#toast').innerText().catch(() => '');
		check('(B11) … and a message says so', /Schnellnotizen/.test(said), said);
		await shot('quick-made.png');
		await page.keyboard.type('Zweite');
		await saved();
		// the default in the trash: the existing "Schnellnotizen" at the top level is taken, no second one
		setDefault(I.X);
		await ready();
		posts.length = 0;
		await qb.click();
		await page.locator('#edit-body').waitFor({ timeout: 15000 });
		check('(B11) default in the trash: the existing "Schnellnotizen" is taken, none made', postsTo(/^create\/folder$/).length === 0 && foldersNamed('Schnellnotizen').length === 1
			&& setting(KEY) === nb[0] && await edFolder() === nb[0], setting(KEY));
		await page.keyboard.press('Escape');

		// ---- the formatted editor: the cursor in the text too ----
		occ('user:setting', '--delete', USER, 'note4all', 'online_editor');
		await ready();
		await qb.click();
		check('(B11) formatted editor: the cursor in the text', await until(async () => await page.evaluate(() => !!document.activeElement?.closest?.('#edit-wys')), 15000));
		await page.keyboard.press('Escape');

		// ---- phone: the button stays in the head (icon, its name for screen readers) ----
		await page.setViewportSize({ width: 390, height: 800 });
		await ready();
		const box = await qb.boundingBox();
		check('(B11) phone: the button is shown in the head, at least 40 px', !!box && box.width >= 40 && box.height >= 40 && box.x + box.width <= 390, JSON.stringify(box));
		check('(B11) phone: its name stays for screen readers', /Schnellnotiz/.test(await qb.getAttribute('aria-label') || ''));
		await shot('quick-phone.png');
		await page.setViewportSize({ width: 1400, height: 850 });

		// ---- editing off: the button says why, nothing is made ----
		occ('config:app:set', 'note4all', 'edit_enabled', '--value=no');
		// Nextcloud caches the app config for a few seconds (APCu): load again until the page says editing is off
		for (let t = 0; t < 30; t++) { await ready(); if (await page.evaluate(() => document.getElementById('n4o').dataset.edit) === '0') break; await sleep(1000); }
		posts.length = 0;
		check('(B11) editing off: the button is marked unavailable and says why', await qb.getAttribute('aria-disabled') === 'true' && /Admin|abgeschaltet/i.test(await qb.getAttribute('title') || ''), await qb.getAttribute('title'));
		await qb.click({ force: true }); // aria-disabled: Playwright would wait for it to be enabled; a user can still click it
		const why = await page.locator('#toast').innerText().catch(() => '');
		check('(B11) editing off: a click says why, no editor, nothing written', /abgeschaltet/.test(why) && await page.locator('#edit-body').count() === 0 && postsTo(/^create\//).length === 0, why);
		await page.keyboard.press('Alt+N');
		await sleep(500);
		check('(B11) editing off: Alt+N makes nothing', await page.locator('#edit-body').count() === 0 && postsTo(/^create\//).length === 0);
		occ('config:app:set', 'note4all', 'edit_enabled', '--value=yes');

		check('no script errors and no policy violations', errors.length === 0, errors.slice(0, 3).join(' | '));
	} catch (e) {
		check('browser run (after: ' + at + ')', false, e.message.split('\n')[0]);
		await shot('quick-error.png');
	}
	await browser.close();
	for (const k of ['online_editor', 'online_view', 'online_open_edit', 'online_pwa_hint', KEY]) occ('user:setting', '--delete', USER, 'note4all', k);
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
