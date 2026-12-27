// Browser test of the online view against slow, hanging and failing answers (B25 "frozen columns": column 1 reacts,
// columns 2 and 3 stay as they were). Playwright's page.route delays, hangs (never answers) or fails the page's
// requests: the list (api/notes), the note (note/<id>), the tree (api/tree) and the save (POST api/note/<id>); the
// tree and the list answer "updating" for a while (a Joplin sync being read). Headless Chromium via playwright-core,
// run by tests/online/check-robust-browser.sh (its user 1, synthetic data of gen-ux.py).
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
let fails = 0, n = 0, at = '';
const check = (name, ok, detail = '') => { n++; at = name; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const disk = id => { try { return execFileSync('docker', ['exec', C, 'cat', `${DATA}/${USER}/files/Joplin/${id}.md`], { encoding: 'utf8' }); } catch { return ''; } };
const sleep = ms => new Promise(r => setTimeout(r, ms));
const until = async (fn, ms = 10000) => { for (const end = Date.now() + ms; Date.now() < end; await sleep(200)) if (await fn()) return true; return false; };
const SYNC = /nach dem Sync aktualisiert|updated after the sync/i;
// the page's time limit is 20 s: a hanging answer must be said within this
const LIMIT = 30000;
let phase = '';
const step = s => { phase = s; console.log('# ' + s); };
// a page that waits forever must not stop the test run: said with the step it was in
setTimeout(() => { console.log('FAIL watchdog: stuck in step "' + phase + '"'); process.exit(1); }, 12 * 60000).unref();

(async () => {
	for (const k of ['online_editor', 'online_view', 'online_open_edit', 'online_pwa_hint', 'online_autosave']) occ('user:setting', '--delete', USER, 'note4all', k);
	occ('user:setting', USER, 'note4all', 'online_editor', 'markdown');
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Europe/Berlin', viewport: { width: 1400, height: 850 } });
	const page = await ctx.newPage();
	const errors = [];
	page.on('pageerror', e => errors.push(at + ': ' + String(e)));
	const failed = [];
	page.on('requestfailed', r => failed.push(r.url() + ' ' + (r.failure()?.errorText || '')));
	let treeHits = 0;
	page.on('request', r => { if (/\/online\/api\/tree(\?|$)/.test(r.url())) treeHits++; });
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', USER);
	await page.fill('#password', process.env['PASS_' + '1']);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const shot = async name => page.screenshot({ path: path.join(OUT, name) }).catch(() => {});
	const ready = async (hash = '') => {
		await page.goto(ONLINE + hash);
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).waitFor({ timeout: 30000 });
	};
	const hang = () => () => {}; // a route handler that never answers
	const listHas = id => page.locator(`#list .row[data-note="${id}"]`).count().then(c => c > 0);
	const notesOf = id => new RegExp('/online/api/notes\\?.*folder=' + id);
	const noteDoc = id => new RegExp('/online/note/' + id + '(\\?|$)');

	try {
		step('tree hangs');
		// ---- the tree hangs at the start: column 1 says so, with "Wiederholen" ----
		await page.route(/\/online\/api\/tree(\?|$)/, hang());
		await page.goto(ONLINE);
		const treeSaid = await until(() => page.locator('#tree [role=alert] button.retry').count().then(c => c > 0), LIMIT);
		check('a hanging tree request ends in column 1 with an error and "Wiederholen"', treeSaid);
		await page.unroute(/\/online\/api\/tree(\?|$)/);
		if (treeSaid) await page.locator('#tree button.retry').click();
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).waitFor({ timeout: 30000 }).catch(() => {});
		check('"Wiederholen" in column 1 loads the tree', await page.locator(`#tree button.go[data-folder="${I.P}"]`).count() > 0);

		step('list hangs');
		// ---- column 2: a hanging list is said in column 2, "Wiederholen" there loads it ----
		await ready();
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await until(() => listHas(I.A));
		await page.route(notesOf(I.Q), hang());
		await page.locator(`#tree button.go[data-folder="${I.Q}"]`).click();
		const listSaid = await until(() => page.locator('#list [role=alert] button.retry').count().then(c => c > 0), LIMIT);
		await shot('robust-list-timeout.png');
		check('a hanging list request ends in column 2 with an error and "Wiederholen"', listSaid);
		check('… and column 2 does not keep showing the notebook before (no stale list)', !(await listHas(I.A)));
		check('… and column 1 stays as it is (no error there)', await page.locator('#tree [role=alert]').count() === 0);
		await page.unroute(notesOf(I.Q));
		if (listSaid) await page.locator('#list button.retry').click();
		check('"Wiederholen" in column 2 loads the list', await until(() => listHas(I.E)));

		step('newer navigation');
		// ---- newer navigation aborts the older pending list request of the same column ----
		failed.length = 0;
		await page.route(notesOf(I.Q), hang());
		await page.locator(`#tree button.go[data-folder="${I.Q}"]`).click();
		await sleep(500);
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		check('the newer notebook is shown in column 2', await until(() => listHas(I.A)));
		check('… and the older list request was aborted (not left waiting)', await until(() => failed.some(f => notesOf(I.Q).test(f)), 3000), failed.join(' | ').slice(0, 200));
		check('… and the abort is not reported as an error', await page.locator('#list [role=alert]').count() === 0);
		await page.unroute(notesOf(I.Q));

		step('note hangs');
		// ---- column 3: a hanging note is said in column 3, "Wiederholen" there loads it ----
		// updated on purpose (B16): a note opens in the editor (its text from api/note/<id>/source) over its reading view
		// (the document); both hang here
		const srcOf = id => new RegExp('/online/api/note/' + id + '/source(\\?|$)');
		await page.route(noteDoc(I.A), hang());
		await page.route(srcOf(I.A), hang());
		await page.locator(`#list .row[data-note="${I.A}"] button.go`).click();
		const noteSaid = await until(() => page.locator('#reader [role=alert] button.retry').count().then(c => c > 0), LIMIT);
		await shot('robust-note-timeout.png');
		check('a hanging note ends in column 3 with an error and "Wiederholen"', noteSaid);
		await page.unroute(noteDoc(I.A));
		await page.unroute(srcOf(I.A));
		if (noteSaid) await page.locator('#reader button.retry').first().click();
		const aOpen = async () => (await page.locator('#edit-title').inputValue({ timeout: 1000 }).then(v => v === 'Alpha', () => false))
			|| await (async () => { const f = page.frames().find(x => noteDoc(I.A).test(x.url())); return !!f && /Erste Notiz/.test(await f.content().catch(() => '')); })();
		check('"Wiederholen" in column 3 loads the note', await until(aOpen));
		check('… and the error in column 3 is gone', await page.locator('#reader [role=alert]').count() === 0);

		step('note text hangs');
		// ---- 0.6: the note's text for the editor hangs (its reading view comes): after the time limit the reading view
		// says why, with "Erneut versuchen"; that opens the editor ----
		await page.locator(`#list .row[data-note="${I.K}"] button.go`).click();
		await until(async () => await page.locator('#edit-title').inputValue({ timeout: 1000 }).then(v => /Kickoff/.test(v), () => false));
		await page.route(srcOf(I.A), hang());
		await page.locator(`#list .row[data-note="${I.A}"] button.go`).click();
		const whySaid = await until(() => page.locator('#edit-why #edit-retry').count().then(c => c > 0), LIMIT + 8000);
		await shot('robust-source-timeout.png');
		check('a hanging note text: the reading view says so with "Erneut versuchen" (no endless wait)', whySaid
			&& /rechtzeitig/.test(await page.locator('#edit-why').innerText().catch(() => '')), await page.locator('#edit-why').innerText().catch(() => ''));
		await page.unroute(srcOf(I.A));
		if (whySaid) await page.locator('#edit-retry').click();
		check('… "Erneut versuchen" opens the editor', await until(async () => await page.locator('#edit-title').inputValue({ timeout: 1000 }).then(v => v === 'Alpha', () => false)));

		step('updating');
		// ---- while the server says "updating": a status line in columns 2 and 3, exactly one tree poll ----
		let updating = true;
		await page.route(/\/online\/api\/(tree|notes)(\?|$)/, async route => {
			const r = await route.fetch();
			const j = await r.json().catch(() => null);
			if (!j || !updating) return route.fulfill({ response: r });
			j.updating = /\/tree/.test(route.request().url()) ? { done: 1, total: 9 } : true;
			return route.fulfill({ response: r, json: j });
		});
		await ready();
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await until(() => listHas(I.A));
		check('while updating, column 2 shows "Wird nach dem Sync aktualisiert …"', await until(() => page.locator('#list').innerText({ timeout: 1000 }).then(t => SYNC.test(t), () => false), 5000));
		await page.locator(`#list .row[data-note="${I.A}"] button.go`).click();
		check('while updating, column 3 shows "Wird nach dem Sync aktualisiert …"', await until(() => page.locator('#reader').innerText({ timeout: 1000 }).then(t => SYNC.test(t), () => false), 5000));
		// more callers of the tree (hide a notebook, show it again): each must not start a poll of its own
		await page.locator(`#tree button.go[data-folder="${I.Q}"]`).locator('xpath=..').locator('button.hide').click();
		await until(() => page.locator('#tree button.hline').count().then(c => c > 0));
		await page.locator('#tree button.hline').first().click();
		await until(() => page.locator(`#tree button.go[data-folder="${I.Q}"]`).count().then(c => c > 0));
		await sleep(1500);
		treeHits = 0;
		await sleep(10000);
		check('exactly one tree poll while updating (≤ 7 tree requests in 10 s, every 2 s)', treeHits <= 7, treeHits + ' requests');
		let listHits = 0;
		page.on('request', r => { if (/\/online\/api\/notes\?.*folder=/.test(r.url())) listHits++; });
		updating = false;
		// 0.6 (B16: notes open in the editor): the list is drawn again after the update also while a note is edited
		check('after the update the list is asked again while the note is in the editor', await until(async () => listHits > 0, 8000)
			&& await page.locator('#edit-title').count() === 1, listHits + ' list requests, editor ' + await page.locator('#edit-title').count());
		check('after the update the status line in column 2 goes', await until(() => page.locator('#list').innerText({ timeout: 1000 }).then(t => !SYNC.test(t), () => false), 8000));
		check('… and in column 3', await until(() => page.locator('#reader').innerText({ timeout: 1000 }).then(t => !SYNC.test(t), () => false), 8000));
		await page.unroute(/\/online\/api\/(tree|notes)(\?|$)/);

		step('leave while the save hangs');
		// ---- leaving the editor while the save hangs: the click is not lost, the text is kept ----
		await ready();
		await page.locator(`#tree button.go[data-folder="${I.P}"]`).click();
		await until(() => listHas(I.A));
		await page.locator(`#list .row[data-note="${I.A}"] button.go`).click();
		await page.locator('#edit-body').waitFor({ timeout: 15000 }); // updated on purpose (B16): the note opens in the editor
		const save = req => req.method() === 'POST' && new RegExp('/online/api/note/' + I.A + '$').test(req.url());
		await page.route(new RegExp('/online/api/note/' + I.A + '$'), (route, req) => (save(req) ? undefined : route.continue()));
		await page.locator('#edit-body').press('End');
		await page.locator('#edit-body').type(' Robust eins');
		await page.locator(`#list .row[data-note="${I.K}"] button.go`).click();
		// updated on purpose (B16): the clicked note opens in the editor (its title in the field) or, else, the reading view
		const kOpen = async () => (await page.locator('#reader h2').innerText({ timeout: 1000 }).then(t => /Kickoff/.test(t), () => false))
			|| (await page.locator('#edit-title').inputValue({ timeout: 1000 }).then(t => /Kickoff/.test(t), () => false));
		const dlg = () => page.locator('#leave-dlg').count().then(c => c > 0);
		const said = await until(async () => (await kOpen()) || (await dlg()), 50000);
		await shot('robust-leave-hang.png');
		check('a hanging save does not swallow the click: the note opens or the page asks', said);
		check('… and the typed text is still in the editor (never discarded)', await page.locator('#edit-body').inputValue({ timeout: 1000 }).then(v => v.includes('Robust eins'), () => false) || await kOpen());
		await page.unroute(new RegExp('/online/api/note/' + I.A + '$'));
		if (await dlg()) await page.locator('#leave-save').click();
		check('… after "Speichern" the clicked note opens', await until(kOpen, 15000));
		check('… and the text was written', /Robust eins/.test(disk(I.A)));

		step('leave while the save fails');
		// ---- leaving while the save fails at once: asked, "Abbrechen" keeps the editor and the text ----
		await page.locator(`#list .row[data-note="${I.A}"] button.go`).click();
		await page.locator('#edit-body').waitFor({ timeout: 15000 }); // updated on purpose (B16): the note opens in the editor
		await page.route(new RegExp('/online/api/note/' + I.A + '$'), (route, req) => (save(req) ? route.abort('failed') : route.continue()));
		await page.locator('#edit-body').press('End');
		await page.locator('#edit-body').type(' Robust zwei');
		await page.locator(`#list .row[data-note="${I.K}"] button.go`).click();
		check('a failing save: the page asks (Speichern / Verwerfen / Abbrechen)', await until(dlg, LIMIT));
		if (await dlg()) await page.locator('#leave-cancel').click();
		check('… "Abbrechen" keeps the editor with the text', await page.locator('#edit-body').inputValue({ timeout: 1000 }).then(v => v.includes('Robust zwei'), () => false));
		await page.unroute(new RegExp('/online/api/note/' + I.A + '$'));
		await page.locator(`#list .row[data-note="${I.K}"] button.go`).click();
		check('… the next click saves and opens the clicked note', await until(kOpen, 20000));
		check('… and the text was written', await until(async () => /Robust zwei/.test(disk(I.A)), 5000));

		check('no script errors', errors.length === 0, errors.join(' | ').slice(0, 300));
	} catch (e) {
		check('no exception (' + at + ')', false, String(e).slice(0, 300));
		await shot('robust-exception.png');
	} finally {
		await browser.close();
	}
	console.log(`${n - fails}/${n} PASS`);
	process.exit(fails ? 1 : 0);
})();
