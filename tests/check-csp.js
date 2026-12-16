// Script policy check (second layer): the web app's own document allows no inline script, no eval and no blob:/data:
// script, so a script injected into it does not run at all; the app still works, because its sandboxed frames
// (note viewer, editor) load the frame document sandbox-frame.html, which has its own policy and an opaque origin.
// Usage: PW=<path to playwright-core> CHROME=<chrome binary> NC=http://127.0.0.1:8183 NC_USER=.. NC_PASS=.. \
//        PROFILE=<fresh dir> node tests/check-csp.js
// The password comes from the environment and is never printed. The test items are deleted at the end.
//
// Note: code that Playwright evaluates in a page is not checked against the page's policy (devtools). The checks
// therefore only plant the code there and let the page itself run it later (script element, timer, event handler).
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
const T = 'Note4ALL policy check ' + Date.now();
const iso = new Date().toISOString();
const common = `created_time: ${iso}\nupdated_time: ${iso}\nuser_created_time: ${iso}\nuser_updated_time: ${iso}\nencryption_cipher_text: \nencryption_applied: 0\nis_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: `;
// Rendering that needs the frame's scripts: KaTeX, Mermaid (plugin asset script), checkboxes, code highlighting.
const BODY = 'Formel $x^2$ und\n\n$$\\sum_i i$$\n\n- [ ] offen\n- [x] erledigt\n\n```mermaid\ngraph TD; A-->B;\n```\n\n```js\nconst a = 1;\n```\n';
const items = {
	[`${FOLDER}.md`]: `${T} folder\n\nid: ${FOLDER}\n${common}\nparent_id: \nicon: \ndeleted_time: 0\ntype_: 2`,
	[`${NOTE}.md`]: `${T}\n\n${BODY}\nid: ${NOTE}\nparent_id: ${FOLDER}\n${common}\nis_conflict: 0\nlatitude: 0.00000000\nlongitude: 0.00000000\naltitude: 0.0000\nauthor: \nsource_url: \nis_todo: 0\ntodo_due: 0\ntodo_completed: 0\nsource: joplin-desktop\nsource_application: net.cozic.joplin-desktop\napplication_data: \norder: 0\nmarkup_language: 1\nconflict_original_id: \ndeleted_time: 0\ntype_: 1`,
};
const NEW_TITLE = 'Note4ALL policy edit ' + Date.now();
const NEW_BODY = 'Getippt im Editor ' + Date.now();

(async () => {
	const st = [];
	for (const [p, b] of Object.entries(items)) st.push(await put(p, b));
	check('test note written to the sync folder', st.every(s => s === 201), st.join(','));
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, args, locale: 'de-DE', viewport: { width: 1280, height: 800 },
	});
	// Every enforced script/style violation in every frame of the app (not the planted probes below).
	await ctx.addInitScript(() => document.addEventListener('securitypolicyviolation', e => {
		if (e.disposition === 'enforce') console.log('N4A-VIOLATION ' + e.effectiveDirective + ' ' + e.blockedURI + ' ' + (e.sample || '').slice(0, 60).replace(/\s+/g, ' ') + ' @' + String(location.href).slice(0, 60));
	}, true));
	const page = ctx.pages()[0] || await ctx.newPage();
	const violations = []; let probing = false;
	ctx.on('console', m => { if (m.text().startsWith('N4A-VIOLATION ') && !probing && !/connection_check/.test(m.text())) violations.push(m.text().slice(14)); });
	const docPolicies = [];
	page.on('response', r => { if (r.request().resourceType() === 'document' && /\/apps\/note4all\/web\/$/.test(r.url())) r.allHeaders().then(h => docPolicies.push(h['content-security-policy'] || '')).catch(() => {}); });

	await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
	await page.goto(`${NC}/index.php/apps/note4all/`);
	const started = await page.waitForFunction(() => window.crossOriginIsolated && window.ndConfig, null, { timeout: 120000, polling: 1000 }).then(() => true, () => false);
	check('web app started (isolated, config present)', started);

	// 1 The main document's policy (as served and as the service worker stamps it).
	const scriptSrc = docPolicies.flatMap(p => p.split(/,\s*(?=default-src)/)).map(p => (p.match(/script-src ([^;]*)/) || [, ''])[1]);
	check('main document: policy seen', scriptSrc.length > 0, String(scriptSrc.length));
	check("main document: script-src without 'unsafe-inline', 'unsafe-eval', blob:, data:", scriptSrc.length > 0 && scriptSrc.every(s => !/'unsafe-inline'|'unsafe-eval'|blob:|data:/.test(s)), scriptSrc[0]);

	// 2 Planted script in the main document: inline element, event handler, string timer, eval/Function later, blob: script.
	probing = true;
	await page.evaluate(() => {
		window.__n4a = {};
		const s = document.createElement('script'); s.textContent = 'window.__n4a.inline = 1'; document.head.appendChild(s);
		const i = document.createElement('img'); i.setAttribute('onerror', 'window.__n4a.handler = 1'); i.src = 'data:,x'; document.body.appendChild(i);
		setTimeout('window.__n4a.stringTimer = 1', 0);
		setTimeout(() => { try { eval('window.__n4a.eval = 1'); } catch (e) { window.__n4a.evalError = e.name; } }, 0);
		setTimeout(() => { try { new Function('window.__n4a.fn = 1')(); } catch (e) { window.__n4a.fnError = e.name; } }, 0);
		const b = document.createElement('script'); b.src = URL.createObjectURL(new Blob(['window.__n4a.blob = 1'], { type: 'text/javascript' })); document.head.appendChild(b);
		const d = document.createElement('script'); d.src = 'data:text/javascript,window.__n4a.data=1'; document.head.appendChild(d);
	});
	await page.waitForTimeout(2000);
	const p = await page.evaluate(() => window.__n4a);
	probing = false;
	check('planted inline script does not run', !p.inline, JSON.stringify(p));
	check('planted event handler attribute does not run', !p.handler);
	check('planted string timer does not run', !p.stringTimer);
	check('eval refused (EvalError)', !p.eval && p.evalError === 'EvalError', String(p.evalError));
	check('new Function refused (EvalError)', !p.fn && p.fnError === 'EvalError', String(p.fnError));
	check('blob: script does not run', !p.blob);
	check('data: script does not run', !p.data);
	// Positive control: the same probe through a script file of the web app is allowed (the instrument can see success).
	const ctl = await page.evaluate(() => new Promise(r => { const s = document.createElement('script'); s.src = './environment.js'; s.onload = () => r('loaded'); s.onerror = () => r('blocked'); document.head.appendChild(s); }));
	check('control: a script file of the web app loads', ctl === 'loaded', ctl);

	// 2b The frame document itself (it allows inline script and eval, so its own limits must hold without the app's
	//    help): opaque when opened by itself and when framed without a sandbox attribute (only the policy's sandbox),
	//    not embeddable by another site, HTML taken only from its creator and only with the frame's token.
	const FR = new URL('sandbox-frame.html', page.url()).href;
	const top = await ctx.newPage();
	await top.goto(FR + '#' + 'a'.repeat(32)).catch(() => {});
	check('frame document opened by itself: opaque origin', await top.evaluate(() => origin).catch(e => 'ERR ' + e.message.slice(0, 40)) === 'null');
	await top.close();
	const PAY = '<script>document.title = "N4A-RAN"<\/script>';
	const TOK = 'b'.repeat(32);
	await page.evaluate(([u, tok]) => {
		for (const [id, sandbox] of [['n4aNoSandbox', null], ['n4aOk', 'allow-scripts'], ['n4aWrongTok', 'allow-scripts'], ['n4aOther', 'allow-scripts']]) {
			const f = document.createElement('iframe'); f.id = id; if (sandbox) f.setAttribute('sandbox', sandbox); f.src = u + '#' + tok; document.body.appendChild(f);
		}
		const s = document.createElement('iframe'); s.id = 'n4aSibling'; document.body.appendChild(s); // same origin, not the creator
	}, [FR, TOK]);
	await page.waitForTimeout(4000);
	const fr = async id => { const h = await page.$('#' + id); return h && h.contentFrame(); };
	const noSb = await fr('n4aNoSandbox');
	check('frame document framed without sandbox attribute: opaque origin (its own policy)', !!noSb && await noSb.evaluate(() => origin).catch(() => '?') === 'null');
	await page.evaluate(([pay, tok]) => {
		const w = id => document.getElementById(id).contentWindow;
		w('n4aOk').postMessage({ kind: 'sandbox-frame-init', token: tok, html: pay }, '*');
		w('n4aWrongTok').postMessage({ kind: 'sandbox-frame-init', token: 'c'.repeat(32), html: pay }, '*');
	}, [PAY, TOK]);
	const sib = await fr('n4aSibling');
	if (sib) await sib.evaluate(([pay, tok]) => parent.document.getElementById('n4aOther').contentWindow.postMessage({ kind: 'sandbox-frame-init', token: tok, html: pay }, '*'), [PAY, TOK]).catch(() => {});
	await page.waitForTimeout(3000);
	const title = async id => { const f = await fr(id); return f ? f.evaluate(() => document.title).catch(() => '?') : 'no frame'; };
	check('control: HTML from the creator with the token is written', await title('n4aOk') === 'N4A-RAN', await title('n4aOk'));
	check('HTML with a wrong token is ignored', await title('n4aWrongTok') === '', await title('n4aWrongTok'));
	check('HTML from a window that did not create the frame is ignored', await title('n4aOther') === '', await title('n4aOther'));
	await page.evaluate(() => ['n4aNoSandbox', 'n4aOk', 'n4aWrongTok', 'n4aOther', 'n4aSibling'].forEach(id => document.getElementById(id).remove()));
	// Another site frames the frame document; control: the same site can frame a page of this host without limits
	// (served by the test itself), so "blocked" is not just "cannot frame this host at all".
	await ctx.route('http://n4a-foreign.test/**', r => r.fulfill({ status: 200, contentType: 'text/html', body: '<!DOCTYPE html><title>foreign</title>' }));
	const CTL = new URL('/n4a-frame-control.html', NC).href;
	await ctx.route(CTL, r => r.fulfill({ status: 200, contentType: 'text/html', body: '<!DOCTYPE html><p id=ctl>control</p>' }));
	const foreign = await ctx.newPage();
	await foreign.goto('http://n4a-foreign.test/');
	await foreign.evaluate(([u, c]) => { for (const x of [u, c]) { const f = document.createElement('iframe'); f.src = x; document.body.appendChild(f); } }, [FR, CTL]);
	await foreign.waitForTimeout(4000);
	const inner = foreign.frames().filter(f => f !== foreign.mainFrame());
	const has = async (f, t) => f.evaluate(t => document.documentElement.outerHTML.includes(t), t).catch(() => false);
	let ffDoc = false, ffCtl = false;
	for (const f of inner) { ffDoc = ffDoc || await has(f, 'sandbox-frame-init'); ffCtl = ffCtl || await has(f, 'id="ctl"'); }
	check('control: another site can frame a page of this host without limits', ffCtl);
	check('another site cannot embed the frame document', !ffDoc, inner.map(f => f.url().slice(0, 50)).join(' '));
	await foreign.close();

	// 3 The note viewer: own frame document, opaque origin, renders with its scripts.
	const arrived = await page.waitForFunction(t => document.body.innerText.includes(t), T, { timeout: 300000, polling: 2000 }).then(() => true, () => false);
	check('test note arrived in the web app', arrived);
	const folderEntry = page.getByText(T + ' folder', { exact: true });
	for (let i = 0; i < 4 && !(await folderEntry.click({ timeout: 5000 }).then(() => true, () => false)); i++) { await page.mouse.click(31, 26); await page.waitForTimeout(3000); }
	await page.waitForTimeout(3000);
	await page.getByText(T, { exact: true }).first().click({ timeout: 30000 }).catch(e => console.log('INFO open note: ' + e.message.slice(0, 80)));
	let viewer = null, render = null;
	for (let i = 0; i < 20 && !(render && render.katex && render.mermaid); i++) {
		await page.waitForTimeout(3000);
		for (const f of page.frames()) {
			const r = await f.evaluate(() => ({ katex: document.querySelectorAll('.katex').length, mermaid: document.querySelectorAll('.mermaid svg, svg[id^="mermaid"]').length,
				checkboxes: document.querySelectorAll('input[type=checkbox]').length, origin: origin, href: location.href })).catch(() => null);
			if (r && (r.katex || r.checkboxes)) { viewer = f; render = r; }
		}
	}
	check('viewer: frame is the frame document', !!render && /\/apps\/note4all\/web\/sandbox-frame\.html\?v=[0-9a-f]{16}#[0-9a-f]{32}$/.test(render.href), render && render.href);
	check('viewer: opaque origin', !!render && render.origin === 'null', render && render.origin);
	check('viewer: KaTeX, Mermaid and checkboxes rendered', !!render && render.katex > 0 && render.mermaid > 0 && render.checkboxes >= 2, JSON.stringify(render));
	// A click in the viewer reaches the app (message from the frame): the open checkbox gets ticked in the note.
	const ticked = viewer ? await viewer.locator('input[type=checkbox]').first().click({ timeout: 5000 }).then(() => true, e => e.message.slice(0, 60)) : 'no viewer';
	await page.waitForTimeout(5000);

	// 4 The editor (a frame as well): new note, title and body typed; arrives in the sync folder. Through the app's
	//    entry (redirect to the path the service worker controls), as users open it.
	await page.goto(`${NC}/index.php/apps/note4all/`);
	await page.waitForFunction(() => window.crossOriginIsolated && window.ndConfig, null, { timeout: 120000, polling: 1000 }).catch(() => {});
	await page.waitForTimeout(15000);
	check('editor page under the service worker (isolated)', await page.evaluate(() => window.crossOriginIsolated && !!navigator.serviceWorker.controller));
	await page.getByRole('button', { name: 'Neu hinzufügen' }).click().catch(() => {}); await page.waitForTimeout(1500);
	await page.getByText('Neue Notiz', { exact: false }).last().click().catch(() => {}); await page.waitForTimeout(4000);
	await page.getByPlaceholder('Titel hinzufügen').fill(NEW_TITLE).catch(() => {}); await page.waitForTimeout(2000);
	let editor = null;
	for (let i = 0; i < 10 && !editor; i++) {
		for (const f of page.frames()) if (await f.locator('.cm-content').count().catch(() => 0)) editor = f;
		if (!editor) await page.waitForTimeout(2000);
	}
	check('editor: frame is the frame document', !!editor && /\/apps\/note4all\/web\/sandbox-frame\.html\?v=[0-9a-f]{16}#[0-9a-f]{32}$/.test(editor.url()), editor ? editor.url() : 'no editor frame');
	if (editor) { await editor.locator('.cm-content').click(); await page.keyboard.type(NEW_BODY, { delay: 10 }); }
	await page.waitForTimeout(5000);
	const typed = editor ? await editor.evaluate(() => document.querySelector('.cm-content').innerText).catch(() => '') : '';
	check('editor: typed text in the editor', typed.includes(NEW_BODY), typed.slice(0, 60));
	await page.goto(`${WEB}`); await page.waitForTimeout(30000);
	const syncButton = page.getByText('Synchronisieren', { exact: true });
	for (let i = 0; i < 4; i++) {
		await page.mouse.click(31, 26); await page.waitForTimeout(3000);
		if (await syncButton.click({ timeout: 5000 }).then(() => true, () => false)) break;
	}
	await page.waitForFunction(() => /Abgeschlossen|Letzte Fehlermeldung|Last error/.test(document.body.innerText), null, { timeout: 120000, polling: 2000 }).catch(() => {});
	await page.waitForTimeout(10000);
	check('no script or style of the app blocked by the policy (all frames)', violations.length === 0, violations.slice(0, 5).join(' || '));
	await ctx.close();

	const list = await (await fetch(D, { method: 'PROPFIND', headers: { ...auth, Depth: '1' } })).text();
	const hrefs = [...list.matchAll(/<d:response>([\s\S]*?)<\/d:response>/g)].map(m => ({
		h: (m[1].match(/<d:href>([^<]*)<\/d:href>/) || [])[1] || '', mod: Date.parse((m[1].match(/<d:getlastmodified>([^<]*)</) || [])[1] || 0),
	})).filter(i => i.h.endsWith('.md')).sort((a, b) => b.mod - a.mod).map(i => i.h);
	let found = null;
	for (const h of hrefs.slice(0, 30)) {
		const body = await (await fetch(new URL(h, NC), { headers: auth })).text();
		if (body.startsWith(NEW_TITLE + '\n')) { found = { h, body }; break; }
	}
	check('edited note with the typed text in the sync folder', !!found && found.body.includes(NEW_BODY), found ? found.h : 'not found');
	const seeded = await (await fetch(D + `${NOTE}.md`, { headers: auth })).text();
	check('checkbox ticked in the viewer arrives in the sync folder', ticked === true && seeded.includes('- [x] offen'), String(ticked) + ' ' + (seeded.match(/- \[.\] offen/) || ['?'])[0]);
	if (found) await fetch(new URL(found.h, NC), { method: 'DELETE', headers: auth });
	for (const p of Object.keys(items)) await del(p);
	console.log(`${results.filter(Boolean).length}/${results.length} passed`);
	process.exit(results.every(Boolean) ? 0 : 1);
})().catch(async e => { console.error('ERROR', e.message.slice(0, 300)); for (const p of Object.keys(items)) await del(p); process.exit(2); });
