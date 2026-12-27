// Browser test of the 0.6 P1 navigation (approved mockup, scenes 1-6, 12, 14, 17, 18): B4 multi-select + bulk move/trash,
// B5 drop into the note list, B6 expand/collapse menu + numpad * / -, B7 bigger triangles, B8 custom order by drag, B9 sort,
// B10 drag (badge, forbidden greyed, hover expands, Esc, undo), B14 favourites, B15 pins, B19 own context menu, B20 symbol
// + colour, B21 sections with splitters, B32 "Shared" greyed, B30/B33 "Links to this note". Headless Chromium via
// playwright-core, run by tests/online/check-nav-browser.sh (its user 1, synthetic data of gen-nav.py).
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
const MP = 'io.github.notdirk.notebook-multitool';
let fails = 0, n = 0, at = '';
const check = (name, ok, detail = '') => { n++; at = name; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { encoding: 'utf8' });
const setting = k => { try { return occ('user:setting', USER, 'note4all', k).trim(); } catch { return ''; } };
const disk = id => { try { return execFileSync('docker', ['exec', C, 'cat', `${DATA}/${USER}/files/Joplin/${id}.md`], { encoding: 'utf8' }); } catch { return ''; } };
const field = (s, k) => (new RegExp('^' + k + ': (.*)$', 'm').exec(s) || [])[1];
const ud = id => { try { return JSON.parse(field(disk(id), 'user_data') || '{}'); } catch { return {}; } };
const sleep = ms => new Promise(r => setTimeout(r, ms));
const until = async (fn, ms = 10000) => { for (let t = 0; t < ms; t += 200) { if (await fn()) return true; await sleep(200); } return false; };

(async () => {
	for (const k of ['online_nav', 'online_open_edit']) occ('user:setting', '--delete', USER, 'note4all', k);
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Europe/Berlin', viewport: { width: 1400, height: 850 } });
	const page = await ctx.newPage();
	const errors = [];
	page.on('pageerror', e => errors.push(at + ': ' + String(e)));
	const posts = [];
	page.on('response', async r => { if (r.request().method() === 'POST' && /\/online\/api\//.test(r.url())) posts.push(r.url().replace(/.*\/online\/api\//, '') + ' ' + r.status() + ' ' + (r.request().postData() || '').slice(0, 160) + ' -> ' + (await r.text().catch(() => '')).slice(0, 160)); });
	page.on('console', m => { if (/Content.Security.Policy|Refused/i.test(m.text())) errors.push(at + ': ' + m.text()); });
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', USER);
	await page.fill('#password', process.env['PASS_' + '1']);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const shot = async name => page.screenshot({ path: path.join(OUT, name) }).catch(() => {});
	const nodeOf = id => page.locator(`#tree .node:has(> button.go[data-folder="${id}"])`);
	const goOf = id => page.locator(`#tree button.go[data-folder="${id}"]`);
	const ready = async () => { await page.goto(ONLINE); await goOf(I.AR).waitFor({ timeout: 30000 }); await sleep(300); };
	const goFolder = async id => {
		const got = page.waitForResponse(r => r.url().includes('/api/notes?') && r.url().includes(id), { timeout: 15000 }).catch(() => null);
		await goOf(id).click();
		await got;
		await page.waitForFunction(() => !!document.querySelector('#notes-count'), null, { timeout: 15000 });
		await sleep(250);
	};
	const visible = async id => (await goOf(id).count()) > 0 && await goOf(id).isVisible();
	const menuOf = async (loc, label) => {
		await loc.click({ button: 'right' });
		await page.locator('.cmenu').waitFor({ timeout: 5000 });
		if (label) await page.locator('.cmenu button', { hasText: label }).first().click();
	};
	const topOrder = () => page.$$eval('#tree .navsec[data-sec="nb"] .secbody > ul > li > .node > button.go[data-folder], #tree .navsec[data-sec="nb"] .secbody > ul.pinned > li > .node > button.go[data-folder]',
		bs => bs.map(b => b.dataset.folder));
	const toastText = () => page.locator('#toast').innerText().catch(() => '');
	const drag = async (src, dst, o = {}) => {
		await src.hover();
		await page.mouse.down();
		const b = await dst.boundingBox();
		const y = o.y === undefined ? b.y + b.height / 2 : b.y + o.y * b.height;
		await page.mouse.move(b.x + 30, y, { steps: 6 });
		await page.mouse.move(b.x + 34, y, { steps: 2 });
		if (o.wait) await sleep(o.wait);
		const r = o.inspect ? await o.inspect() : null;
		if (o.cancel) await page.keyboard.press('Escape');
		await page.mouse.up();
		await sleep(300);
		return r;
	};

	try {
		await ready();
		await sleep(1200); // the first tree may be drawn again (shares, index): the splitter must keep the focus anyway
		await shot('nav-1.png');
		// ---- B21: sections with splitters ----
		const secs = await page.$$eval('#tree .navsec', s => s.map(x => x.dataset.sec));
		check('(B21) sections: views, notebooks, links, tags', ['views', 'nb', 'links', 'tags'].every(s => secs.includes(s)), secs.join(','));
		const splits = page.locator('#tree .nsplit[role="separator"]');
		check('(B21) draggable splitters between the sections (role=separator, focusable, value)', await splits.count() >= 2
			&& await splits.first().getAttribute('tabindex') === '0' && !!(await splits.first().getAttribute('aria-valuenow')), String(await splits.count()));
		const tagSec = page.locator('#tree .navsec[data-sec="tags"]');
		const h0 = (await tagSec.boundingBox()).height;
		await page.locator('#tree .nsplit[data-sec="tags"]').focus();
		for (let i = 0; i < 3; i++) await page.keyboard.press('ArrowUp');
		const h1 = (await tagSec.boundingBox()).height;
		check('(B21) arrow keys on a splitter resize the section', h1 > h0 + 30, `${h0} -> ${h1}`);
		check('(B21) the size is saved (user setting nav)', await until(async () => /"tags":\d+/.test(setting('online_nav'))), setting('online_nav'));
		await page.locator('#tree .navsec[data-sec="tags"] .sechd').click();
		check('(B21) a section header collapses it', await page.locator('#tree .navsec[data-sec="tags"] .sechd').getAttribute('aria-expanded') === 'false'
			&& !(await page.locator('#tree .navsec[data-sec="tags"] .secbody').isVisible()));
		check('(B21) collapsed sections are saved', await until(async () => /"closed":\["tags"\]/.test(setting('online_nav'))), setting('online_nav'));
		await ready();
		check('(B21) after a reload: still collapsed, size kept', await page.locator('#tree .navsec[data-sec="tags"] .sechd').getAttribute('aria-expanded') === 'false');
		await page.locator('#tree .navsec[data-sec="tags"] .sechd').click();
		// ---- B7: bigger triangles ----
		const tw = await nodeOf(I.AR).locator('.tw').boundingBox();
		check('(B7) the triangle has a click area of at least 24 px', tw && tw.width >= 24 && tw.height >= 24, JSON.stringify(tw));
		// ---- B6: expand/collapse ----
		await menuOf(nodeOf(I.AR), 'Alles darunter aufklappen');
		check('(B6) "Alles darunter aufklappen": all notebooks below are open', await until(() => visible(I.Y26)));
		check('(B6) ... but not other branches', !(await visible(I.HA)));
		await menuOf(nodeOf(I.AR), 'Alles darunter zuklappen');
		check('(B6) "Alles darunter zuklappen"', await until(async () => !(await visible(I.PR))));
		await goOf(I.AR).focus();
		await page.keyboard.press('NumpadMultiply');
		check('(B6) numpad * expands all below', await until(() => visible(I.Y26)));
		await goOf(I.AR).focus();
		await page.keyboard.press('NumpadSubtract');
		check('(B6) numpad - collapses', await until(async () => !(await visible(I.PR))));
		await menuOf(nodeOf(I.AC), 'Gesamte Liste aufklappen');
		check('(B6) "Gesamte Liste aufklappen"', await until(async () => await visible(I.Y26) && await visible(I.HA)));
		await page.locator('#nav-collapse').click();
		check('(B6) header button "Alles zuklappen"', await until(async () => !(await visible(I.PR)) && !(await visible(I.HA))));
		// ---- B9: sort ----
		const custom = await topOrder();
		check('(B9) default "Eigene" (no order set: by name)', custom.join() === [I.AR, I.AC, I.LE, I.PV, I.ZE].join(), custom.join());
		await page.locator('#nb-sort').click();
		await page.locator('.cmenu button', { hasText: 'Name Z–A' }).click();
		check('(B9) Name Z–A', await until(async () => (await topOrder()).join() === [I.ZE, I.PV, I.LE, I.AC, I.AR].join()), (await topOrder()).join());
		check('(B9) the sort is saved', await until(async () => /"sort":"za"/.test(setting('online_nav'))), setting('online_nav'));
		await menuOf(nodeOf(I.AR), 'Unterordner sortieren: Eigene Reihenfolge');
		check('(B9) back to "Eigene Reihenfolge" from the context menu', await until(async () => (await topOrder()).join() === custom.join()));
		// ---- B20: symbol and colour ----
		await menuOf(nodeOf(I.LE), 'Symbol wählen');
		const pop = page.locator('#icon-pop');
		await pop.waitFor({ timeout: 5000 });
		await shot('nav-6-emoji.png');
		await page.locator('#icon-q').fill('buch');
		const emo = pop.locator('button.emo').first();
		const picked = await emo.innerText();
		await emo.click();
		check('(B20) the symbol is Joplin\'s icon prop on disk', await until(async () => (JSON.parse(field(disk(I.LE), 'icon') || '{}').emoji || '') === picked), field(disk(I.LE), 'icon'));
		check('(B20) the icon alone leaves user_data byte-identical', field(disk(I.LE), 'user_data') === I.FOREIGN, field(disk(I.LE), 'user_data'));
		check('(B20) the tree shows the symbol', await until(async () => (await nodeOf(I.LE).locator('.ico').first().innerText().catch(() => '')) === picked));
		await menuOf(nodeOf(I.LE), 'Farbe');
		await page.locator('#color-pop button.csw[data-color="blue"]').click();
		check('(B20) the colour on disk (Multitool m.c), foreign entry kept byte-identical', await until(async () => ud(I.LE)[MP]?.m?.v?.c === 'blue')
			&& field(disk(I.LE), 'user_data').startsWith(I.FOREIGN.slice(0, -1) + ','), field(disk(I.LE), 'user_data'));
		check('(B20) colour dot right before the count', await until(async () => await nodeOf(I.LE).locator('.cdot + .cnt').count() === 1));
		// ---- B14 favourites, B15 pins ----
		await menuOf(nodeOf(I.LE), 'Als Favorit');
		check('(B14) notebook favourite on disk + star', await until(async () => ud(I.LE)[MP]?.m?.v?.f === true) && await until(async () => await nodeOf(I.LE).locator('.fav').count() === 1));
		await menuOf(nodeOf(I.ZE), 'Anheften');
		check('(B15) pin on disk in its own key, m untouched', await until(async () => ud(I.ZE)[MP]?.pin?.v === 1) && !ud(I.ZE)[MP]?.m, field(disk(I.ZE), 'user_data'));
		check('(B15) a pinned notebook is on top, in the sticky group', await until(async () => (await topOrder())[0] === I.ZE)
			&& await page.locator(`#tree ul.pinned button.go[data-folder="${I.ZE}"]`).count() === 1, (await topOrder()).join());
		check('(B15) sticky', await page.locator('#tree ul.pinned').evaluate(e => getComputedStyle(e).position) === 'sticky');
		await goFolder(I.AR);
		await menuOf(page.locator(`#list .row[data-note="${I.Z}"]`), 'Anheften');
		check('(B15) a pinned note is first in the list under "Angeheftet"', await until(async () => (await page.$$eval('#list .row[data-note]', r => r.map(x => x.dataset.note)))[0] === I.Z)
			&& await page.locator('#list .pinsec').count() === 1);
		await menuOf(page.locator(`#list .row[data-note="${I.K}"]`), 'Als Favorit');
		check('(B14) note favourite on disk', await until(async () => ud(I.K)[MP]?.m?.v?.f === true));
		await page.locator('#tree button.go[data-view="favorites"]').click();
		check('(B14) view "Favoriten": the favourite note and notebook', await until(async () => await page.locator(`#list .row[data-note="${I.K}"]`).count() === 1
			&& await page.locator(`#list .row.sub button.go[data-sub="${I.LE}"]`).count() === 1));
		const favCnt = () => page.locator('#tree button.go[data-view="favorites"] .cnt').innerText().catch(() => '');
		check('(B14) the count of favourites', await until(async () => await favCnt() === '2'), await favCnt());
		// 0.6 integration: the view in the address (reload); a mark of the note open in the editor goes with its saver
		await page.reload();
		check('(B14) the view "Favoriten" stays after a reload (address)', await until(async () => await page.evaluate(() => location.hash) === '#view=favorites'
			&& await page.locator('#tree .node.sel button.go[data-view="favorites"]').count() === 1, 15000), await page.evaluate(() => location.hash));
		await page.locator(`#list .row[data-note="${I.K}"] button.go`).click();
		await page.locator('#edit-title').waitFor({ timeout: 15000 });
		await sleep(800);
		await menuOf(page.locator(`#list .row[data-note="${I.K}"]`), 'Favorit entfernen');
		check('(B14) favourite removed while the note is in the editor', await until(async () => ud(I.K)[MP]?.m?.v?.f === undefined));
		const typeInEditor = async t => {
		const pm = page.locator('#n4a-pm');
		if (await pm.isVisible().catch(() => false)) { await pm.click(); await page.keyboard.press('Control+End'); }
		else { await page.locator('#edit-body').click(); await page.keyboard.press('Control+End'); }
		await page.keyboard.type(t);
	};
		await typeInEditor(' Nachtrag-fav');
		check('(B14) … typing goes on: the autosave writes (no "changed elsewhere")', await until(async () => disk(I.K).includes('Nachtrag-fav'), 15000)
			&& await page.locator('#edit-msg').count() === 0, await page.locator('#edit-msg').innerText().catch(() => 'no message'));
		await shot('nav-14-fav.png');
		// ---- B8: custom order by drag (line "between") ----
		const marks0 = posts.length;
		const seenLine = await drag(nodeOf(I.LE), nodeOf(I.AC), { y: 0.12, inspect: async () => page.locator('#tree .node.dropline').count() });
		check('(B8) dragging to the upper edge shows a line "between"', seenLine === 1, String(seenLine));
		check('(B8) the new custom order', await until(async () => (await topOrder()).join() === [I.ZE, I.AR, I.LE, I.AC, I.PV].join()), (await topOrder()).join());
		check('(B8) the order on disk (Multitool m.o): only the notebooks in front of the new place', await until(async () => ud(I.AR)[MP]?.m?.v?.o < ud(I.LE)[MP]?.m?.v?.o) && ud(I.AC)[MP]?.m?.v?.o === undefined, JSON.stringify([ud(I.AR), ud(I.LE), ud(I.AC)]));
		const orderPosts = posts.slice(marks0).filter(x => /^folder\/.*\/marks 200 \{"order"/.test(x));
		check('(B8) as few writes as possible (2, not the whole level)', orderPosts.length === 2, orderPosts.join(' | '));
		await goOf(I.LE).focus();
		await page.keyboard.press('Alt+ArrowDown');
		check('(B8) Alt+↓ moves a notebook one place down (keyboard)', await until(async () => (await topOrder()).join() === [I.ZE, I.AR, I.AC, I.LE, I.PV].join()), (await topOrder()).join());
		check('(B8) ... and it keeps the focus', await until(async () => await page.evaluate(id => document.activeElement?.dataset?.folder === id, I.LE)));
		// the step is written and the tree drawn again before the next key (a key pressed while the tree is redrawn
		// lands on the old, removed entry: seen as a sporadic failure here, the order unchanged)
		await until(async () => ud(I.LE)[MP]?.m?.v?.o > ud(I.AC)[MP]?.m?.v?.o);
		await sleep(800);
		await goOf(I.LE).focus();
		await page.keyboard.press('Alt+ArrowUp');
		check('(B8) Alt+↑ back', await until(async () => (await topOrder()).join() === [I.ZE, I.AR, I.LE, I.AC, I.PV].join()), (await topOrder()).join());
		await goOf(I.AR).focus();
		await page.keyboard.press('Shift+ArrowDown');
		check('(B4) Shift+↓ selects in the notebook column too', await page.locator('#tree .node.msel').count() === 2);
		await page.keyboard.press('Escape');
		check('(B8) the foreign entry still byte-identical', field(disk(I.LE), 'user_data').startsWith(I.FOREIGN.slice(0, -1) + ','));
		// ---- B10: forbidden targets, badge, hover expands, Esc ----
		await page.locator('#nav-expand').click();
		await page.locator('#nav-collapse').click();
		await menuOf(nodeOf(I.AR), 'Alles darunter aufklappen');
		const seen = await drag(nodeOf(I.AR), nodeOf(I.Y26), { inspect: async () => ({ forbid: await nodeOf(I.Y26).evaluate(e => e.classList.contains('forbid')), badge: await page.locator('#dragbadge').innerText().catch(() => '') }) });
		check('(B10) own sub-notebook greyed (forbidden)', seen.forbid, JSON.stringify(seen));
		check('(B10) drag badge with the name', /Arbeit/.test(seen.badge), JSON.stringify(seen));
		check('(B10) nothing moved', field(disk(I.AR), 'parent_id') === '');
		check('(B10) no greyed targets left after the drag', await page.locator('#tree .node.forbid').count() === 0);
		const hov = await drag(nodeOf(I.AC), nodeOf(I.PV), { wait: 1100, cancel: true, inspect: async () => visible(I.HA) });
		check('(B10) hovering 0.7 s over a closed notebook opens it', hov === true);
		check('(B10) Esc cancels: nothing moved', field(disk(I.AC), 'parent_id') === '' && await page.locator('#tree .drop, #tree .forbid').count() === 0);
		// ---- B4 multi-select + bulk move by drag, undo ----
		await goFolder(I.AR);
		await page.locator(`#list .row[data-note="${I.K}"] button.go`).click({ modifiers: ['Control'] });
		await page.locator(`#list .row[data-note="${I.R}"] button.go`).click({ modifiers: ['Control'] });
		check('(B4) Ctrl+click selects several notes', await page.locator('#list .row.msel').count() === 2);
		check('(B4) the selection bar says 2', /2 ausgewählt/.test(await page.locator('#selbar').innerText().catch(() => '')));
		await page.locator(`#list .row[data-note="${I.Z}"] button.go`).click({ modifiers: ['Shift'] });
		check('(B4) Shift+click selects a range', await page.locator('#list .row.msel').count() === 3);
		await page.locator(`#list .row[data-note="${I.K}"] button.go`).click({ modifiers: ['Control'] });
		const seen2 = await drag(page.locator(`#list .row[data-note="${I.R}"]`), nodeOf(I.LE), { inspect: async () => page.locator('#dragbadge').innerText().catch(() => '') });
		check('(B10) badge with the count', /2/.test(seen2), seen2);
		check('(B4) both moved (bulk)', await until(async () => field(disk(I.R), 'parent_id') === I.LE && field(disk(I.Z), 'parent_id') === I.LE), posts.slice(-2).join(' | ') + ' errors: ' + errors.slice(-2).join(' | '));
		check('(B10) toast "2 Einträge nach „Lernen“ verschoben" with "Rückgängig"', await until(async () => /2 Einträge nach „Lernen“ verschoben.*Rückgängig/s.test(await toastText())), await toastText());
		await page.locator('#toast button', { hasText: 'Rückgängig' }).click();
		check('(B10) undo moves both back', await until(async () => field(disk(I.R), 'parent_id') === I.AR && field(disk(I.Z), 'parent_id') === I.AR));
		// ---- B5: drop a notebook into the open notebook's note list ----
		await goFolder(I.PV);
		const seen3 = await drag(nodeOf(I.AC), page.locator('#list'), { inspect: async () => ({ cls: await page.locator('#p2').evaluate(e => e.classList.contains('dropin')), hint: await page.locator('#listdrop').innerText().catch(() => '') }) });
		check('(B5) the list is highlighted with a hint', seen3.cls && /Privat/.test(seen3.hint), JSON.stringify(seen3));
		check('(B5) dropping into the list moves the notebook there', await until(async () => field(disk(I.AC), 'parent_id') === I.PV));
		// ---- B4 bulk trash with undo ----
		await goFolder(I.HA);
		// 0.6 integration: H1 open in the editor with a change not saved yet; the bulk trash leaves the editor first
		await page.locator(`#list .row[data-note="${I.H1}"] button.go`).click();
		await page.locator('#edit-title').waitFor({ timeout: 15000 });
		await sleep(800);
		await page.locator(`#list .row[data-note="${I.H2}"] button.go`).click({ modifiers: ['Control'] });
		if (await page.locator('#list .row.msel').count() < 2) await page.locator(`#list .row[data-note="${I.H1}"] button.go`).click({ modifiers: ['Control'] });
		await typeInEditor(' Nachtrag-trash'); // straight before the trash: the autosave has not written it yet
		await page.locator('#sel-trash').click();
		await page.locator('#leave-save').click({ timeout: 3000 }).catch(() => {}); // asked only without autosave
		await page.locator('#bulk-dlg button.pri').click();
		await sleep(4000); // a late autosave of a still open editor would come now
		check('(B4) bulk trash of the note in the editor: its change saved first, the editor closed', await until(async () => disk(I.H1).includes('Nachtrag-trash')
			&& await page.locator('#edit-title').count() === 0), (await page.locator('#edit-title').count()) + ' ' + disk(I.H1).slice(0, 60));
		check('(B4) bulk trash', await until(async () => field(disk(I.H1), 'deleted_time') !== '0' && field(disk(I.H2), 'deleted_time') !== '0'));
		await until(async () => /Rückgängig/.test(await toastText()));
		await page.locator('#toast button', { hasText: 'Rückgängig' }).click();
		check('(B4) undo restores both', await until(async () => field(disk(I.H1), 'deleted_time') === '0' && field(disk(I.H2), 'deleted_time') === '0'));
		// bulk move by the dialog
		await goFolder(I.HA);
		await page.keyboard.press('Escape');
		await page.locator(`#list .row[data-note="${I.H1}"] button.go`).focus();
		await page.keyboard.press('Control+a');
		check('(B4) Ctrl+A in the list selects all notes', await page.locator('#list .row.msel').count() === 2);
		await page.locator('#sel-move').click();
		await page.locator('#mv-q').fill('Zeta');
		await page.keyboard.press('Enter');
		await page.keyboard.press('Enter');
		check('(B4) "Verschieben …" moves the selection', await until(async () => field(disk(I.H1), 'parent_id') === I.ZE && field(disk(I.H2), 'parent_id') === I.ZE));
		// ---- B19: own context menu everywhere, not in text fields; Shift = the browser's ----
		const prevented = sel => page.evaluate(s => { const e = document.querySelector(s); if (!e) return 'missing'; const ev = new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX: 50, clientY: 50 }); e.dispatchEvent(ev); document.querySelector('.cmenu')?.remove(); return ev.defaultPrevented; }, sel);
		const prevShift = sel => page.evaluate(s => { const e = document.querySelector(s); const ev = new MouseEvent('contextmenu', { bubbles: true, cancelable: true, shiftKey: true }); e.dispatchEvent(ev); return ev.defaultPrevented; }, sel);
		for (const s of ['#tree', '#tree button.go[data-view="all"]', '#tree button.go[data-view="trash"]', '#list', '#p3', '#tree .navsec[data-sec="tags"] .sechd']) {
			check('(B19) own menu (browser menu suppressed): ' + s, await prevented(s) === true);
		}
		check('(B19) the search field keeps the browser menu', await prevented('#q') === false);
		check('(B19) Shift+right click = the browser menu', await prevShift(`#tree button.go[data-folder="${I.AR}"]`) === false);
		// ---- B30/B33: links to this note ----
		await goFolder(I.AR);
		await page.locator(`#list .row[data-note="${I.K}"] button.go`).click();
		check('(B30) "Verweise auf diese Notiz (1)" lists the linking note', await until(async () => /Verweise auf diese Notiz \(1\)/.test(await page.locator('#linked-with').innerText().catch(() => ''))
			&& await page.locator(`#linked-with button.go[data-note="${I.R}"]`).count() === 1), await page.locator('#linked-with').innerText().catch(() => ''));
		const rInfo = await page.evaluate(id => { const b = document.querySelector(`#list .row[data-note="${id}"] button.go`); if (!b) return 'missing: ' + document.getElementById('list').innerText.slice(0, 300); const r = b.getBoundingClientRect(); const top = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2); return JSON.stringify([Math.round(r.y), Math.round(r.height), top?.id || top?.className]); }, I.R);
		await page.locator(`#list .row[data-note="${I.R}"] button.go`).click({ timeout: 10000 }).catch(() => console.log('R click', rInfo));
		check('(B30) at 0: greyed, with an explaining empty text', await until(async () => /\(0\)/.test(await page.locator('#linked-with').innerText().catch(() => ''))
			&& await page.locator('#linked-with .off').count() > 0 && /\[\[/.test(await page.locator('#linked-with').innerText().catch(() => ''))), await page.locator('#linked-with').innerText().catch(() => ''));
		check('(B33) "Ohne Verweise" stays', await page.locator('#tree button.go[data-view="unlinked"]').count() === 1);
		// ---- B32: "Geteilt" always there, greyed when sharing is off ----
		const sh = page.locator('#tree button.go[data-view="shared"]');
		check('(B32) "Geteilt" shown and greyed while sharing is off', await sh.count() === 1 && await page.locator('#tree .node.off:has(button.go[data-view="shared"])').count() === 1);
		await sh.click();
		check('(B32) the overview says sharing is off', await until(async () => await page.locator('#sh-off').count() === 1));
		await shot('nav-18.png');
		// ---- phone: stacked sections, no splitters ----
		await page.setViewportSize({ width: 390, height: 800 });
		await ready();
		check('(B21) phone: no splitters, sections stacked and collapsible', await page.locator('#tree .nsplit:visible').count() === 0 && await page.locator('#tree .navsec .sechd').count() >= 3);
		await shot('nav-17-phone.png');
		check('no page errors, no CSP refusals', errors.length === 0, errors.slice(0, 3).join(' | '));
	} catch (e) {
		check('browser run (after: ' + at + ')', false, e.message.split('\n')[0]);
		await shot('nav-error.png');
	}
	fs.writeFileSync(path.join(OUT, 'nav-posts.txt'), posts.join('\n'));
	await browser.close();
	for (const k of ['online_nav', 'online_open_edit']) occ('user:setting', '--delete', USER, 'note4all', k);
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
