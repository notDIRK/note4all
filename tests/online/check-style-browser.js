// Browser check of the notDIRK style and the help popovers (0.5, stage E1). Run by tests/online/check-style-browser.sh.
// env: PW, CHROME, NC, MANIFEST, USER_1, PASS_1, OUT (screenshots, optional). Passwords are never printed.
// Per colour scheme (light, dark): header #0D0D0D with logo, cyan buttons with dark text, links #00636B (light) / cyan
// (dark), Montserrat and Roboto Mono loaded from the app, every request to the Nextcloud origin only, WCAG AA contrast
// of every visible text of the page and the note frame (computed in the browser); help: an (i) next to edit, history,
// view, "More", links, autosave, move, trash, tags, attachments, map service, share; it opens a dialog with the text and a
// link to the German guide, Escape / ✕ / a click outside / Tab out close it, the focus goes back; in a dialog Escape
// closes only the help; on a phone (390 px) the popover fits the screen and the buttons are 44 px. The shared page of
// a link in the same style. With OUT: one screenshot per main state, light and dark, desktop and phone.
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PW);
const NC = process.env.NC;
const I = JSON.parse(fs.readFileSync(process.env.MANIFEST, 'utf8'));
const OUT = process.env.OUT || '';
const ONLINE = NC + '/index.php/apps/note4all/online/';
const GUIDE = 'https://github.com/notDIRK/note4all/blob/main/docs/guide.de.md#';
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; console.log((ok ? 'PASS ' : 'FAIL ') + name + (!ok && detail ? ': ' + detail : '')); if (!ok) fails++; };
const sleep = ms => new Promise(r => setTimeout(r, ms));

// In the page: every visible element with own text, its colour against the first opaque background behind it
// (WCAG 2.2: 4.5:1, large text 3:1; disabled controls are exempt). Elements under opacity < 1 are reported apart.
const CONTRAST = () => {
	const rgb = s => { const m = s.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,/]+/).filter(Boolean).map(Number); return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 }; };
	const lin = c => { c /= 255; return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; };
	const L = c => 0.2126 * lin(c.r) + 0.7152 * lin(c.g) + 0.0722 * lin(c.b);
	const mix = (f, b) => ({ r: f.r * f.a + b.r * (1 - f.a), g: f.g * f.a + b.g * (1 - f.a), b: f.b * f.a + b.b * (1 - f.a), a: 1 });
	const bgOf = e => {
		const stack = [];
		for (let x = e; x; x = x.parentElement) {
			const cs = getComputedStyle(x);
			if (cs.backgroundImage !== 'none' && !/gradient/.test(cs.backgroundImage)) return null; // picture behind: not judged
			const c = rgb(cs.backgroundColor);
			if (c && c.a > 0) { stack.push(c); if (c.a >= 1) break; }
		}
		let b = { r: 255, g: 255, b: 255, a: 1 };
		if (stack.length && stack[stack.length - 1].a >= 1) b = stack.pop();
		while (stack.length) b = mix(stack.pop(), b);
		return b;
	};
	const bad = [];
	let count = 0;
	for (const e of document.querySelectorAll('body *')) {
		if (!e.getClientRects().length || ['SCRIPT', 'STYLE', 'svg', 'OPTION'].includes(e.tagName)) continue;
		const own = [...e.childNodes].some(t => t.nodeType === 3 && t.textContent.trim());
		const field = ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.tagName) && (e.value || e.placeholder);
		if (!own && !field) continue;
		if (e.closest('[disabled],[aria-disabled="true"],.ghost,.vh,.sprite')) continue;
		const cs = getComputedStyle(e);
		if (cs.visibility === 'hidden') continue;
		let op = 1; for (let x = e; x; x = x.parentElement) op *= Number(getComputedStyle(x).opacity);
		if (op < 1) continue;
		const fg = rgb(cs.color), bg = bgOf(e);
		if (!fg || !bg) continue;
		const f = mix(fg, bg);
		const hi = Math.max(L(f), L(bg)), lo = Math.min(L(f), L(bg));
		const ratio = (hi + 0.05) / (lo + 0.05);
		const px = parseFloat(cs.fontSize), large = px >= 24 || (px >= 18.66 && Number(cs.fontWeight) >= 700);
		count++;
		if (ratio < (large ? 3 : 4.5)) bad.push(`${e.tagName.toLowerCase()}${e.id ? '#' + e.id : ''}.${[...e.classList].join('.')} "${(e.innerText || e.value || e.placeholder || '').trim().slice(0, 24)}" ${cs.color} on rgb(${bg.r},${bg.g},${bg.b}) ${ratio.toFixed(2)}`);
	}
	return { count, bad };
};

(async () => {
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const shot = async (page, name) => { if (OUT) { fs.mkdirSync(OUT, { recursive: true }); await page.screenshot({ path: path.join(OUT, name + '.png') }); } };
	let shareUrl = '', sharePw = '';
	for (const scheme of ['light', 'dark']) {
		const ctx = await browser.newContext({ locale: 'de-DE', colorScheme: scheme, viewport: { width: 1366, height: 820 } });
		const search = async q => { await page.locator('#q').fill(q); await page.locator('#list .row[data-note="' + I.K + '"]').waitFor({ timeout: 20000 }); };
		const foreign = [];
		ctx.on('request', r => { if (!r.url().startsWith(NC + '/') && !r.url().startsWith('data:') && !r.url().startsWith('blob:')) foreign.push(r.url()); });
		const fonts = new Set();
		ctx.on('response', r => { if (/\/apps\/note4all\/font\/(Montserrat|RobotoMono)\.woff2$/.test(r.url()) && r.status() === 200) fonts.add(r.url().split('/').pop()); });
		const page = await ctx.newPage();
		await page.goto(NC + '/index.php/login');
		await page.fill('#user', process.env.USER_1);
		await page.fill('#password', process.env['PASS_' + '1']);
		await Promise.all([page.waitForURL(x => !x.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
		foreign.length = 0;
		// B16: "⋯ › Leseansicht" / "⋯ › Im Editor öffnen"
		const menuItem = async label => {
			await page.locator('#more-btn').click();
			const it = page.locator('.cmenu [role=menuitem]', { hasText: label });
			const has = await it.count() > 0;
			if (has) await it.first().click(); else await page.keyboard.press('Escape');
			return has;
		};
		await page.goto(ONLINE + '#note=' + I.K);
		// updated on purpose (B16): the note opens in the editor; the reading view (checked below) by "⋯ › Leseansicht"
		await page.locator('#reader .edit #edit-title').waitFor({ timeout: 60000 });
		await menuItem('Leseansicht');
		await page.locator('#reader h2').waitFor({ timeout: 20000 });
		await search('Nordlicht');
		await page.locator('#reader iframe').waitFor();
		await page.evaluate(() => document.fonts.ready);
		await sleep(400);
		const S = sel => page.evaluate(s => { const e = document.querySelector(s); if (!e) return null; const c = getComputedStyle(e); return { bg: c.backgroundColor, fg: c.color, font: c.fontFamily, border: c.borderTopColor }; }, sel);
		const hdr = await S('header');
		// updated on purpose (B23 0.6): the way back to Nextcloud comes first, the logo right after it
		const backBox = await page.locator('header a#nc-back').boundingBox().catch(() => null), brandBox = await page.locator('header h1.brand').boundingBox().catch(() => null);
		check(`${scheme}: header #0D0D0D with the logo top left (after the way back to Nextcloud)`, hdr?.bg === 'rgb(13, 13, 13)' && await page.locator('header h1.brand svg.logo').count() === 1
			&& !!backBox && !!brandBox && backBox.x < 40 && brandBox.x >= backBox.x + backBox.width - 1 && brandBox.x < backBox.x + backBox.width + 40, JSON.stringify({ hdr, backBox, brandBox }));
		const pri = await S('#open-joplin');
		check(`${scheme}: main button cyan with dark text, Montserrat`, pri?.bg === 'rgb(0, 242, 255)' && pri.fg === 'rgb(26, 26, 26)' && /Montserrat/.test(pri.font), JSON.stringify(pri));
		// updated on purpose (B22): before, the note's head line ".head .m" (gone; the new head line #note-meta is in the
		// quiet system font of the mockup); the dates of the list are still in Roboto Mono
		const meta = await S('#list .row .m');
		check(`${scheme}: dates in Roboto Mono, body text in the system font`, /Roboto Mono/.test(meta?.font) && !/Montserrat|Roboto Mono/.test((await S('body')).font), JSON.stringify(meta));
		check(`${scheme}: both fonts loaded from the app`, fonts.size === 2 && await page.evaluate(() => document.fonts.check('700 16px Montserrat') && document.fonts.check('12px "Roboto Mono"')), [...fonts].join(','));
		const fr = page.frameLocator('#reader iframe');
		await fr.locator('a').first().waitFor({ timeout: 10000 });
		const link = await fr.locator('a').first().evaluate(a => getComputedStyle(a).color);
		check(`${scheme}: links ${scheme === 'light' ? '#00636B' : 'cyan'} in the note`, link === (scheme === 'light' ? 'rgb(0, 99, 107)' : 'rgb(0, 242, 255)'), link);
		const h2font = await fr.locator('h2').first().evaluate(h => getComputedStyle(h).fontFamily);
		check(`${scheme}: headings of the note in Montserrat`, /Montserrat/.test(h2font), h2font);
		const c1 = await page.evaluate(CONTRAST);
		check(`${scheme}: WCAG AA contrast of every visible text of the page (${c1.count})`, c1.count > 30 && !c1.bad.length, c1.bad.slice(0, 6).join(' | '));
		const fh = await page.locator('#reader iframe').elementHandle();
		const c2 = await (await fh.contentFrame()).evaluate(CONTRAST);
		check(`${scheme}: WCAG AA contrast of the note (${c2.count})`, c2.count > 8 && !c2.bad.length, c2.bad.slice(0, 6).join(' | '));
		await shot(page, `1-lesen-${scheme}`);

		// ---- help next to the note's functions ----
		const keys = await page.locator('#reader .btns .hlp').evaluateAll(b => b.map(x => x.dataset.help));
		// updated on purpose (B16): before, also next to "Bearbeiten" (gone)
		check(`${scheme}: help next to history, view and "More", none for the removed "Bearbeiten"`, ['hist', 'view', 'menu'].every(k => keys.includes(k)) && !keys.includes('edit'), keys.join(','));
		check(`${scheme}: the help of "Ansicht" no longer names the removed switch "Notizen direkt im Editor öffnen"`, await (async () => {
			await page.locator('#reader .hlp[data-help="view"]').click();
			const tx = await page.locator('#help-pop').innerText({ timeout: 5000 }).catch(() => 'no popover');
			await page.keyboard.press('Escape');
			return tx !== 'no popover' && !/direkt im Editor/.test(tx);
		})());
		check(`${scheme}: help next to the links of the note in the tree`, await page.locator('#linked-with .hlp[data-help="linked"]').count() === 1);
		// updated on purpose (B16): before, the (i) of "Bearbeiten" (gone); now the (i) of "Seitenverlauf" (its title and guide section)
		const hb = page.locator('#reader .hlp[data-help="hist"]');
		check(`${scheme}: (i) has a name, aria-haspopup and aria-expanded=false`, /^Hilfe: /.test(await hb.getAttribute('aria-label')) && await hb.getAttribute('aria-haspopup') === 'dialog'
			&& await hb.getAttribute('aria-expanded') === 'false', await hb.getAttribute('aria-label'));
		await hb.click();
		const pop = page.locator('#help-pop');
		await pop.waitFor({ timeout: 5000 });
		const more = pop.locator('#help-more');
		check(`${scheme}: popover: dialog with title, text, focus inside, expanded`, await pop.getAttribute('role') === 'dialog' && await pop.locator('#help-t').innerText() === 'Seitenverlauf'
			&& (await pop.locator('#help-b').innerText()).length > 60 && await page.evaluate(() => document.activeElement?.id) === 'help-pop' && await hb.getAttribute('aria-expanded') === 'true');
		check(`${scheme}: link "Mehr in der Anleitung" to the German guide, new tab without opener and referrer`, (await more.innerText()).startsWith('Mehr in der Anleitung')
			&& await more.getAttribute('href') === GUIDE + 'history' && await more.getAttribute('target') === '_blank' && await more.getAttribute('rel') === 'noopener noreferrer', await more.getAttribute('href'));
		const cp = await page.evaluate(CONTRAST);
		check(`${scheme}: contrast inside the popover`, !cp.bad.some(b => /help/.test(b)), cp.bad.filter(b => /help/.test(b)).join(' | '));
		await shot(page, `6-hilfe-${scheme}`);
		await page.keyboard.press('Escape');
		check(`${scheme}: Escape closes the help, focus back on (i)`, await pop.count() === 0 && await hb.getAttribute('aria-expanded') === 'false'
			&& await page.evaluate(() => document.activeElement?.dataset.help) === 'hist');
		await page.keyboard.press('Enter');
		await pop.waitFor({ timeout: 5000 });
		await page.keyboard.press('Tab'); await page.keyboard.press('Tab');
		check(`${scheme}: keyboard: Enter opens, Tab reaches ✕ and the guide link`, await page.evaluate(() => document.activeElement?.id) === 'help-more');
		await page.keyboard.press('Tab');
		check(`${scheme}: Tab: then the link to the keyboard shortcuts (0.5)`, await page.evaluate(() => document.activeElement?.id) === 'help-keys');
		await page.keyboard.press('Tab');
		check(`${scheme}: Tab out of the popover closes it`, await pop.count() === 0 && await hb.getAttribute('aria-expanded') === 'false');
		await page.locator('#reader .hlp[data-help="hist"]').click();
		await pop.waitFor();
		check(`${scheme}: history help links its section`, (await more.getAttribute('href')) === GUIDE + 'history');
		await page.locator('#reader h2').click();
		check(`${scheme}: a click outside closes the help`, await pop.count() === 0);
		await page.locator('#reader .hlp[data-help="view"]').click();
		await pop.locator('.x').click();
		check(`${scheme}: ✕ closes, focus back`, await pop.count() === 0 && await page.evaluate(() => document.activeElement?.dataset.help) === 'view');

		// ---- help in dialogs: move, trash, attachments, share; Escape closes only the help ----
		const inDialog = async (open, dlgSel, key, label) => {
			await open();
			const d = page.locator(dlgSel);
			await d.waitFor({ timeout: 10000 });
			const b = d.locator(`.hlp[data-help="${key}"]`);
			const has = await b.count() === 1;
			if (has) {
				await b.click();
				await pop.waitFor({ timeout: 5000 });
				const inside = await page.evaluate(s => !!document.querySelector(s + ' #help-pop'), dlgSel);
				// The dialog's focus trap does not jump past the help: Tab goes to its ✕, Shift+Tab back to the (i).
				await page.keyboard.press('Tab');
				const toX = await page.evaluate(() => document.activeElement?.closest('#help-pop') && document.activeElement.classList.contains('x'));
				await page.keyboard.press('Shift+Tab');
				const back = await page.evaluate(k => document.activeElement?.dataset.help === k, key) && await pop.count() === 1;
				check(`${scheme}: ${label}: Tab inside the help in the dialog (✕), Shift+Tab back to (i)`, toX && back, `${toX} ${back}`);
				await page.keyboard.press('Escape');
				const onlyHelp = await pop.count() === 0 && await d.count() === 1 && await page.evaluate(k => document.activeElement?.dataset.help === k, key);
				check(`${scheme}: ${label}: help in the dialog, Escape closes only the help`, inside && onlyHelp);
			} else check(`${scheme}: ${label}: help in the dialog`, false);
			if (scheme === 'light' && key === 'share') await shot(page, '3-teilen-light');
			if (scheme === 'dark' && key === 'share') await shot(page, '3-teilen-dark');
			await page.keyboard.press('Escape');
			await d.waitFor({ state: 'detached', timeout: 5000 }).catch(() => {});
			check(`${scheme}: ${label}: second Escape closes the dialog`, await d.count() === 0);
		};
		const moreItem = async text => { await page.locator('#more-btn').click(); await page.locator('.cmenu button', { hasText: text }).first().click(); };
		await inDialog(() => moreItem('Verschieben'), '#mv-dlg', 'move', 'move');
		await inDialog(() => moreItem('In den Papierkorb'), '#del-dlg', 'trash', 'trash');
		await inDialog(() => page.locator('#attach-btn').click(), '#up-dlg', 'attach', 'attachments and photo data');
		await inDialog(async () => { await page.locator('#list .row[data-note="' + I.K + '"] button.go').click({ button: 'right' }); await page.locator('.cmenu button', { hasText: /^(Teilen|Freigabe verwalten) …$/ }).first().click(); },
			'#share-dlg', 'share', 'share');
		// tags popover
		await page.locator('#tag-add').click();
		await page.locator('#tag-pop').waitFor();
		check(`${scheme}: tags: help in the tag popover`, await page.locator('#tag-pop .hlp[data-help="tags"]').count() === 1);
		await page.keyboard.press('Escape');
		// map service dialog (opened by the note's map links: #maps)
		await page.evaluate(() => { location.hash = '#maps'; });
		const md = page.locator('#maps-dlg');
		await md.waitFor({ timeout: 5000 }).catch(() => {});
		check(`${scheme}: map links: help in the map service dialog`, await md.locator('.hlp[data-help="maps"]').count() === 1);
		await page.keyboard.press('Escape');
		// updated on purpose (B16): before, "Bearbeiten"; now back from the reading view by "⋯ › Im Editor öffnen"
		if (!(await menuItem('Im Editor öffnen'))) await page.goto(ONLINE + '?editor=1#note=' + I.K);

		// ---- editor: autosave help, style of the editor ----
		await page.locator('#edit-auto').waitFor({ timeout: 20000 });
		await page.locator('.n4a-pm, textarea.md').first().waitFor({ timeout: 20000 });
		await sleep(500);
		check(`${scheme}: editor: help next to "Automatisch speichern" and view settings`, await page.locator('.edit .bar .hlp[data-help="auto"]').count() === 1 && await page.locator('.edit .modes .hlp[data-help="view"]').count() === 1);
		const sw = await page.locator('#edit-auto').evaluate(b => { const c = getComputedStyle(b, '::before'); return c.backgroundColor + ' ' + c.borderTopColor; });
		check(`${scheme}: autosave switch on: cyan track`, sw.startsWith('rgb(0, 242, 255)'), sw);
		const ce = await page.evaluate(CONTRAST);
		check(`${scheme}: WCAG AA contrast in the editor (${ce.count})`, !ce.bad.length, ce.bad.slice(0, 6).join(' | '));
		await shot(page, `2-editor-${scheme}`);
		await menuItem('Leseansicht').catch(() => {}); // updated on purpose (B16): before, "Fertig" (gone)
		await sleep(800);

		// ---- phone 390 px ----
		await page.setViewportSize({ width: 390, height: 844 });
		await page.goto(ONLINE);
		await page.locator('#tree button.go').first().waitFor({ timeout: 20000 });
		await search('Nordlicht');
		await sleep(300);
		const hint = page.locator('#pwa-hint button.x');
		if (await hint.count()) await hint.click(); // the home screen hint ("not again") would cover the screenshots
		await shot(page, `5-handy-liste-${scheme}`);
		await page.locator('#list .row[data-note="' + I.K + '"] button.go').first().click();
		// updated on purpose (B16): the note opens in the editor; the help row below is the reading view's ("⋯ › Leseansicht")
		await page.locator('#reader .edit #edit-title').waitFor({ timeout: 20000 });
		await sleep(600);
		await shot(page, `5-handy-editor-${scheme}`);
		await menuItem('Leseansicht');
		await page.locator('#reader iframe').waitFor();
		await sleep(600);
		await shot(page, `5-handy-notiz-${scheme}`);
		const ph = page.locator('#reader .hlp[data-help="menu"]'); // updated on purpose (B16): before, the (i) of "Bearbeiten"
		const box = await ph.boundingBox();
		check(`${scheme}: phone: (i) is a 44 px target`, box && box.width >= 44 && box.height >= 44, JSON.stringify(box));
		await ph.click();
		await pop.waitFor();
		await shot(page, `6-hilfe-handy-${scheme}`);
		const pb = await pop.boundingBox();
		check(`${scheme}: phone: the popover fits the screen`, pb && pb.x >= 0 && pb.x + pb.width <= 390 && pb.y >= 0 && pb.y + pb.height <= 844, JSON.stringify(pb));
		await page.setViewportSize({ width: 844, height: 390 });
		await sleep(300);
		check(`${scheme}: phone turned: the help closes (its place would be wrong)`, await pop.count() === 0 && await ph.getAttribute('aria-expanded') === 'false');
		await page.setViewportSize({ width: 390, height: 844 });
		await sleep(300);
		// Each (i) stays on the line of its button when the row wraps.
		const apart = await page.locator('#reader .btns .hw').evaluateAll(ws => ws.map(w => {
			const [a, i] = [w.firstElementChild.getBoundingClientRect(), w.querySelector('.hlp').getBoundingClientRect()];
			return Math.abs((a.top + a.bottom) / 2 - (i.top + i.bottom) / 2) > 4 || i.left < a.right - 1 ? w.querySelector('.hlp').dataset.help : null;
		}).filter(Boolean));
		// updated on purpose (B16): before, at least 4 pairs (with "Bearbeiten", gone): now history, view, "⋯"
		check(`${scheme}: phone: every (i) next to its button (${await page.locator('#reader .btns .hw').count()} pairs)`, !apart.length && await page.locator('#reader .btns .hw').count() >= 3, apart.join(','));
		check(`${scheme}: no request went anywhere but this Nextcloud`, !foreign.length, foreign.slice(0, 5).join(' '));

		// ---- the page of a shared link (created through the dialog once, then opened without login) ----
		if (!shareUrl) {
			await page.setViewportSize({ width: 1366, height: 820 });
			await page.goto(ONLINE + '#note=' + I.K);
			await page.locator('#reader .head').waitFor({ timeout: 20000 }); // updated on purpose (B16): the editor has no h2
			await search('Nordlicht');
			await page.locator('#list .row[data-note="' + I.K + '"] button.go').click({ button: 'right' });
			await page.locator('.cmenu button', { hasText: 'Teilen …' }).first().click();
			await page.locator('#share-dlg').waitFor();
			const pw = page.locator('#sh-pw');
			if (await pw.count()) { await page.locator('#sh-gen').click(); sharePw = await pw.inputValue(); }
			await page.locator('#share-dlg .ft .btn.pri').click();
			await page.locator('#share-dlg .link input').waitFor({ timeout: 10000 }).catch(async () => { throw new Error('no link: ' + await page.locator('#share-dlg').innerText()); });
			shareUrl = await page.locator('#share-dlg .link input').inputValue();
			await page.keyboard.press('Escape');
		}
		await ctx.close();
		const pub = await browser.newContext({ locale: 'de-DE', colorScheme: scheme, viewport: { width: 1366, height: 820 } });
		const pforeign = [];
		pub.on('request', r => { const o = new URL(shareUrl).origin; if (!r.url().startsWith(o + '/')) pforeign.push(r.url()); });
		const sp = await pub.newPage();
		await sp.goto(shareUrl);
		if (sharePw) {
			await sp.locator('#n4a-password').waitFor();
			const cp = await sp.evaluate(CONTRAST);
			check(`${scheme}: password page of the link: logo, contrast`, await sp.locator('header h1.brand svg.logo').count() === 1 && !cp.bad.length, cp.bad.join(' | '));
			await shot(sp, `4-passwort-${scheme}`);
			await sp.fill('#n4a-password input[type=password]', sharePw);
			await Promise.all([sp.waitForNavigation(), sp.locator('#n4a-password button[type=submit]').click()]);
		}
		await sp.locator('article h2').first().waitFor();
		await sp.evaluate(() => document.fonts.ready);
		const sh = await sp.evaluate(() => { const c = getComputedStyle(document.querySelector('header')); return { bg: c.backgroundColor, logo: !!document.querySelector('header h1.brand svg.logo'), h: getComputedStyle(document.querySelector('article h2')).fontFamily }; });
		check(`${scheme}: shared page: dark header with logo, Montserrat headings`, sh.bg === 'rgb(13, 13, 13)' && sh.logo && /Montserrat/.test(sh.h), JSON.stringify(sh));
		const cs = await sp.evaluate(CONTRAST);
		check(`${scheme}: shared page: WCAG AA contrast (${cs.count})`, cs.count > 8 && !cs.bad.length, cs.bad.slice(0, 6).join(' | '));
		check(`${scheme}: shared page: nothing from elsewhere`, !pforeign.length, pforeign.join(' '));
		await shot(sp, `4-geteilt-${scheme}`);
		await sp.setViewportSize({ width: 390, height: 844 });
		await shot(sp, `4-geteilt-handy-${scheme}`);
		await pub.close();
	}
	await browser.close();
	console.log(`${n - fails}/${n} passed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL exception: ' + e.message); console.log(`${n - fails}/${n + 1} passed`); process.exit(1); });
