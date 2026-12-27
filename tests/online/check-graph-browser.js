// Browser test of the network view (0.6 B36, mockup scenes 15/16): graph.js is loaded only when the view is opened (the
// page's policy allows it), the graph around a note (depth 1 and 2), of its notebook and of all notes, titles shown as
// text only (titles that look like HTML/SVG), colours by notebook, hover/focus highlights the neighbours, a click opens
// the note, keyboard (arrows, Enter), "As list", zoom, the mind map of a notebook (expand/collapse), dark mode, the phone,
// read only (no POST), and the layout time with 1300 notes. Headless Chromium via playwright-core, run by
// tests/online/check-graph-browser.sh (its user 1, synthetic data of gen-graph-ui.py).
// env: PW, CHROME, NC, MANIFEST, USER_1, PASS_1, OUT (screenshots), LAYOUT_MAX_MS (default 1500). Passwords are never printed.
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PW);
const NC = process.env.NC;
const I = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '.';
const USER = process.env.USER_1;
const MAX_MS = Number(process.env.LAYOUT_MAX_MS || 1500);
const ONLINE = NC + '/index.php/apps/note4all/online/';
let fails = 0, n = 0, at = '';
const check = (name, ok, detail = '') => { n++; at = name; console.log((ok ? 'PASS ' : 'FAIL ') + name + (detail !== '' ? ': ' + detail : '')); if (!ok) fails++; };
const sleep = ms => new Promise(r => setTimeout(r, ms));
const until = async (fn, ms = 10000) => { for (let t = 0; t < ms; t += 150) { if (await fn().catch(() => false)) return true; await sleep(150); } return false; };
const lum = rgb => { const m = /(\d+),\s*(\d+),\s*(\d+)/.exec(rgb || ''); return m ? (0.2126 * m[1] + 0.7152 * m[2] + 0.0722 * m[3]) / 255 : -1; };

(async () => {
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', timezoneId: 'Europe/Berlin', viewport: { width: 1440, height: 900 } });
	const page = await ctx.newPage();
	const errors = [], posts = [], scripts = [];
	page.on('pageerror', e => errors.push(at + ': ' + String(e)));
	page.on('console', m => { if (/Content.Security.Policy|Refused/i.test(m.text())) errors.push(at + ': ' + m.text()); });
	page.on('request', r => { if (r.method() === 'POST' && /\/online\/api\//.test(r.url())) posts.push(r.url()); if (r.resourceType() === 'script') scripts.push(r.url()); });
	page.on('dialog', d => { errors.push(at + ': dialog ' + d.message()); d.dismiss().catch(() => {}); });
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', USER);
	await page.fill('#password', process.env['PASS_' + '1']);
	await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	const shot = async name => page.screenshot({ path: path.join(OUT, name) }).catch(() => {});
	let indexed = false;
	const openAt = async id => {
		if (!indexed) { // the first visit reads the sync folder (1300+ notes): wait for the tree
			await page.goto(ONLINE);
			await page.locator(`#tree button.go[data-folder="${I.W}"]`).waitFor({ timeout: 180000 });
			indexed = true;
		}
		await page.goto('about:blank'); // a fresh page (the same address with only the hash would not load again)
		await page.goto(ONLINE + '#note=' + id);
		// updated on purpose (B16): the note opens in the editor; the network view's button is in the reading view
		if (await page.locator('#edit-body').waitFor({ state: 'attached', timeout: 30000 }).then(() => true, () => false)) {
			await page.locator('#more-btn').click();
			await page.locator('.cmenu [role=menuitem]', { hasText: 'Leseansicht' }).first().click();
		}
		await page.locator('#reader iframe').waitFor({ timeout: 30000 });
	};
	const nodeIds = () => page.$$eval('#graph-svg g.gn[data-id]', gs => gs.map(g => g.dataset.id).sort());
	const loaded = async () => until(async () => (await page.locator('#graph-svg').getAttribute('data-ready')) === '1', 30000);
	const graphJs = () => scripts.filter(u => /\/online\/graph\.js/.test(u)).length;

	try {
		await openAt(I.k);
		check('graph.js is not loaded with the page', graphJs() === 0 && await page.evaluate(() => !window.Note4ALLGraph), String(graphJs()));
		const gb = page.locator('#graph-btn');
		check('the note column has the button "Netzansicht"', await gb.count() === 1 && /Netz/.test(await gb.innerText().catch(() => '')), await gb.innerText().catch(() => 'none'));
		await gb.click();
		check('opening loads graph.js once', await until(async () => graphJs() === 1 && await page.evaluate(() => !!window.Note4ALLGraph)), scripts.filter(u => /graph/.test(u)).join(' '));
		check('the graph is drawn', await loaded());
		await shot('graph-note-d1.png');
		const d1 = await nodeIds();
		check('depth 1 (default): the note and its direct links, both directions', JSON.stringify(d1) === JSON.stringify(I.d1), d1.length + ' vs ' + I.d1.length);
		check('the note is the centre (class me)', await page.locator(`#graph-svg g.gn.me[data-id="${I.k}"]`).count() === 1);
		check('depth 1 is pressed', await page.locator('button[data-gdepth="1"]').getAttribute('aria-pressed') === 'true');
		check('links are drawn as lines (edges)', await page.locator('#graph-svg line.ge').count() >= 7, String(await page.locator('#graph-svg line.ge').count()));

		// titles only as text
		const texts = await page.$$eval('#graph-svg g.gn text', ts => ts.map(t => t.textContent));
		check('titles that look like HTML/SVG are shown as text, exactly', I.xss.every(x => texts.includes(x)), JSON.stringify(texts.filter(t => /</.test(t))));
		check('no element from a title (img/script/foreign svg)', await page.locator('#graph img, #graph script, #graph-svg svg').count() === 0);
		check('nothing of a title ran', await page.evaluate(() => window.__xss === undefined));

		// colours by notebook
		const fillOf = id => page.locator(`#graph-svg g.gn[data-id="${id}"] circle`).getAttribute('fill');
		check('nodes of "Work" (Multitool blue) are blue', (await fillOf(I.n2) || '').toLowerCase() === '#3e63dd', await fillOf(I.n2));
		check('the legend names the notebook', /Work/.test(await page.locator('#graph .glegend').innerText().catch(() => '')));

		// depth 2
		await page.locator('button[data-gdepth="2"]').click();
		await until(async () => (await nodeIds()).length === I.d2.length);
		const d2 = await nodeIds();
		check('depth 2: also the notes two steps away', JSON.stringify(d2) === JSON.stringify(I.d2), d2.length + ' vs ' + I.d2.length);
		check('a note of "Private" has its own colour (green)', (await fillOf(I.p1) || '').toLowerCase() === '#30a46c', await fillOf(I.p1));

		// hover highlights neighbours
		await page.locator(`#graph-svg g.gn[data-id="${I.n4}"] circle`).hover();
		await sleep(100);
		const dim = await page.$$eval('#graph-svg.hl g.gn:not(.nb)', gs => gs.map(g => g.dataset.id)); // dimmed by CSS
		check('hover: the note and its neighbours stay, the others are dimmed', !dim.includes(I.n4) && !dim.includes(I.p1) && !dim.includes(I.k) && dim.includes(I.n2), JSON.stringify(dim.length));
		check('hover: its edges are highlighted', await page.locator('#graph-svg line.ge.hl').count() === 2, String(await page.locator('#graph-svg line.ge.hl').count()));
		await page.mouse.move(5, 890);
		await sleep(100);
		check('leaving: nothing dimmed', await page.locator('#graph-svg.hl').count() === 0 && Number(await page.$eval('#graph-svg g.gn', g => getComputedStyle(g).opacity)) === 1);

		// zoom
		const tf = () => page.locator('#graph-svg g.vp').getAttribute('transform');
		const t0 = await tf();
		await page.locator('#graph-zoom-in').click();
		const t1 = await tf();
		const sc = t => Number((/scale\(([\d.]+)/.exec(t || '') || [])[1]);
		check('zoom in (+) enlarges', sc(t1) > sc(t0), t0 + ' -> ' + t1);
		const sb = await page.locator('#graph-svg').boundingBox();
		await page.mouse.move(sb.x + 8, sb.y + 8);
		await page.mouse.wheel(0, 400);
		await sleep(150);
		check('the wheel zooms out', sc(await tf()) < sc(t1), await tf());
		const tp = await tf();
		await page.mouse.move(sb.x + 8, sb.y + 8); await page.mouse.down(); await page.mouse.move(sb.x + 88, sb.y + 48, { steps: 4 }); await page.mouse.up();
		check('dragging the background pans', await tf() !== tp, tp + ' -> ' + await tf());
		await page.locator('#graph-fit').click();

		// keyboard
		await page.locator(`#graph-svg g.gn.me`).focus();
		await page.keyboard.press('ArrowRight');
		const fid = await page.evaluate(() => document.activeElement?.closest?.('g.gn')?.dataset.id || '');
		check('arrow keys move the focus between nodes', !!fid && fid !== I.k, fid);
		check('focus highlights the neighbours as hover does', await page.locator('#graph-svg.hl g.gn:not(.nb)').count() > 0 && await page.$eval('#graph-svg.hl g.gn:not(.nb)', g => Number(getComputedStyle(g).opacity) < 0.5));
		check('a focused node has a name for screen readers', /\S/.test(await page.evaluate(() => document.activeElement?.getAttribute('aria-label') || '')));

		// list fallback
		await page.locator('#graph-list-btn').click();
		const items = await page.$$eval('#graph-listv button[data-id]', bs => bs.map(b => b.dataset.id).sort());
		check('"Als Liste": every node as a button', JSON.stringify(items) === JSON.stringify(I.d2), String(items.length));
		check('the list button is pressed', await page.locator('#graph-list-btn').getAttribute('aria-pressed') === 'true');
		const xb = page.locator(`#graph-listv button[data-id="${I.x0}"]`);
		check('the list shows a title as text', (await xb.innerText()).includes(I.xss[0]));
		await page.locator('#graph-list-btn').click();
		check('back to the graph', await page.locator('#graph-svg g.gn').count() === I.d2.length);

		// scope notebook / all
		await page.locator('button[data-gscope="folder"]').click();
		await loaded();
		const fo = await nodeIds();
		check('scope notebook: the top notebook of the note ("Work", with sub-notebooks)', fo.includes(I.m1) && fo.includes(I.k) && !fo.includes(I.p1), String(fo.length));
		check('scope notebook names the notebook', /Work/.test(await page.locator('button[data-gscope="folder"]').innerText()));
		check('depth is only shown for the note scope', await page.locator('button[data-gdepth="1"]').count() === 0);
		await page.locator('button[data-gscope="all"]').click();
		await loaded();
		const al = await nodeIds();
		check('scope all: all notes (1312)', al.length === 1300 + 12, String(al.length));
		const ms = Number(await page.locator('#graph-svg').getAttribute('data-layout-ms'));
		console.log('INFO layout of ' + al.length + ' nodes: ' + ms + ' ms');
		check('layout of ~1300 nodes below ' + MAX_MS + ' ms', ms > 0 && ms < MAX_MS, ms + ' ms');
		check('the status says how many notes and links', /1\.?312/.test(await page.locator('#graph-status').innerText()), await page.locator('#graph-status').innerText());
		await shot('graph-all.png');

		// click opens the note
		await page.locator('button[data-gscope="note"]').click();
		await loaded();
		await page.locator(`#graph-svg g.gn[data-id="${I.n2}"] circle`).click();
		// updated on purpose (B16): the note opens in the editor (its title in the field)
		const noteTitleIs = t => until(async () => (await page.locator('#reader h2').innerText({ timeout: 500 }).catch(() => '')) === t
			|| (await page.locator('#edit-title').inputValue({ timeout: 500 }).catch(() => '')) === t);
		check('a click opens the note', await until(async () => page.url().endsWith('#note=' + I.n2)) && await noteTitleIs('Requirements'));
		check('the network view is closed then', await page.locator('#graph').count() === 0);

		// entry in the menu "⋯" and closing
		await page.locator('#more-btn').click();
		const mi = page.locator('[role=menuitem]', { hasText: 'Netzansicht' });
		check('menu "⋯" has "In der Netzansicht zeigen"', await mi.count() === 1);
		await mi.click();
		await loaded();
		check('… and opens it around this note', await page.locator(`#graph-svg g.gn.me[data-id="${I.n2}"]`).count() === 1);
		await page.keyboard.press('Escape');
		check('Escape closes it, the note is back', await until(async () => await page.locator('#graph').count() === 0 && await page.locator('#reader iframe, #edit-title').count() >= 1));
		// updated on purpose (B16): in the editor the entry is in "⋯", so the focus goes back there
		check('… and the focus is on the button again (the network view button, or "⋯" in the editor)', await until(async () => ['graph-btn', 'more-btn'].includes(await page.evaluate(() => document.activeElement?.id)), 5000),
			await page.evaluate(() => document.activeElement?.id));

		// mind map
		await openAt(I.k);
		await page.locator('#graph-btn').click();
		await loaded();
		await page.locator('button[data-gmode="mind"]').click();
		await loaded();
		await shot('graph-mind.png');
		const mroot = page.locator(`#graph-svg g.mn.root[data-id="${I.W}"]`);
		check('mind map: the top notebook as root', await mroot.count() === 1);
		const mf = id => page.locator(`#graph-svg g.mn[data-id="${id}"]`);
		check('… its sub-notebooks and their notes', await mf(I.P).count() === 1 && await mf(I.Y).count() === 1 && await mf(I.k).count() === 1 && await mf(I.m1).count() === 1);
		check('notebooks have aria-expanded', await mf(I.Y).getAttribute('aria-expanded') === 'true');
		await mf(I.Y).click();
		check('a click on a notebook collapses it', await until(async () => await mf(I.k).count() === 0) && await mf(I.Y).getAttribute('aria-expanded') === 'false');
		await mf(I.Y).focus();
		await page.keyboard.press('ArrowRight');
		check('ArrowRight expands it again', await until(async () => await mf(I.k).count() === 1));
		const mt = await page.$$eval('#graph-svg g.mn text', ts => ts.map(t => t.textContent));
		check('mind map: titles as text', I.xss.every(x => mt.some(t => t.includes(x))));
		await mf(I.n3).click();
		check('a click on a note opens it', await until(async () => page.url().endsWith('#note=' + I.n3)) && await noteTitleIs('Schedule'));

		// dark mode
		await page.emulateMedia({ colorScheme: 'dark' });
		await openAt(I.k);
		await page.locator('#graph-btn').click();
		await loaded();
		const tc = await page.$eval('#graph-svg g.gn text', t => getComputedStyle(t).fill);
		const bg = await page.$eval('#graph', g => getComputedStyle(g).backgroundColor);
		check('dark: light titles on a dark background', lum(tc) > 0.6 && lum(bg) < 0.3, tc + ' on ' + bg);
		await shot('graph-dark.png');
		await page.emulateMedia({ colorScheme: 'light' });

		// phone
		await page.setViewportSize({ width: 390, height: 800 });
		await openAt(I.k);
		const pb = page.locator('#graph-btn');
		if (!(await pb.isVisible())) { await page.locator('#more-btn').click(); await page.locator('[role=menuitem]', { hasText: 'Netzansicht' }).click(); } else await pb.click();
		await loaded();
		const box = await page.locator('#graph-svg').boundingBox();
		check('phone: the graph fills the width', !!box && box.width >= 340 && box.x + box.width <= 391, JSON.stringify(box));
		check('phone: the page does not scroll sideways', await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
		check('phone: the buttons are at least 40 px high', await page.$$eval('#graph .gtool button', bs => bs.every(b => b.getBoundingClientRect().height >= 40)));
		await shot('graph-phone.png');

		// api/prefs: the page's own user settings (the phone's one-time home screen message), never a note
		const writes = posts.filter(u => !/\/online\/api\/prefs$/.test(u));
		check('read only: no write request while using the network view', writes.length === 0, writes.join(' '));
		check('no page errors, no CSP refusals', errors.length === 0, errors.slice(0, 5).join(' | '));
	} catch (e) {
		await shot('fail.png');
		check('no exception (' + at + ')', false, String(e).slice(0, 400) + (errors.length ? ' / page: ' + errors.slice(0, 3).join(' | ') : ''));
	}
	await browser.close();
	console.log(`${n - fails}/${n} passed`);
	process.exit(fails ? 1 : 0);
})();
