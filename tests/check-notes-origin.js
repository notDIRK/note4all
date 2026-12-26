// Browser check of the notes address and of the modes without one, in a real browser.
// - notes address: opened from the Nextcloud menu the web app lands there, isolated, synced; its login is an
//   HttpOnly cookie of the notes address only; the Nextcloud session cookies never reach the notes address (also
//   when it is a subdomain of the same site); the notes address's cookies open no Nextcloud API; a page cannot plant
//   a login cookie of another account (cookie tossing, from the notes address or from another host of its site);
//   Nextcloud cannot log in on the notes address, also not while the app runs there; a Nextcloud session that
//   reaches it anyway stops the web app with a notice; the Nextcloud logout ends the notes login.
// - shared origin (opt-in): the web app runs on the Nextcloud address with a warning that page CSS (a plugin's)
//   cannot hide.
// - neither: the entry shows the setup notice, no web app.
// The check sets the app's config in the container (CONTAINER, occ) and leaves the notes address set at the end.
// Usage: PW=.. CHROME=.. CONTAINER=nc-v33 NC=http://127.0.0.1:8183 NOTES=http://notes.n4a.test:8183 \
//        NC_USER=.. NC_PASS=.. ADMINENV=<file with ADMIN_PASS> PROFILE=<fresh dir> [EXPECT_NOTE="Project Alpha"] \
//        node tests/check-notes-origin.js
// For the same-site case use NC=http://cloud.n4a.test:8183 (a name in trusted_domains); for https see run-https.sh.
// The admin account stands in for the attacker's account in the cookie checks.
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);
const fs = require('fs');
const { NC, NOTES, args, ENTRY, WEB, sibling, raw } = require('./browser-env');
const ADMIN_PASS = ((fs.readFileSync(process.env.ADMINENV || '/dev/null', 'utf8').match(/^ADMIN_PASS=["']?(.*?)["']?$/m)) || [])[1];
const USER = process.env.NC_USER;
const C = process.env.CONTAINER;
if (!NOTES || !C || !ADMIN_PASS) { console.error('NOTES, CONTAINER and ADMINENV are needed'); process.exit(2); }
// http notes address or Nextcloud on 127.0.0.1: the app's test switch (a real setup uses https).
const INSECURE = NOTES.startsWith('http:') || /^http:\/\/(127\.0\.0\.1|localhost)(:|\/|$)/.test(NC);
const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a], { stdio: 'pipe' });
const sleep = ms => new Promise(r => setTimeout(r, ms));
// Test container (sqlite): earlier runs' notes logins go first (a new login does not push out recent ones).
execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', '-r', '$c=include "/var/www/html/config/config.php"; $p=new PDO("sqlite:".$CONFIG["datadirectory"]."/".$CONFIG["dbname"].".db"); $p->exec("DELETE FROM ".($CONFIG["dbtableprefix"] ?? "oc_")."note4all_tokens");']);
const gw = execFileSync('docker', ['inspect', '-f', '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}', C]).toString().trim();
// The app config as found; restored at the end (also after a failure).
const cfgGet = k => { try { return execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', 'config:app:get', 'note4all', k], { stdio: 'pipe' }).toString().replace(/\n$/, ''); } catch (e) { return null; } };
const found = Object.fromEntries(['notes_origin', 'shared_origin', 'main_origin', 'test_insecure'].map(k => [k, cfgGet(k)]));
process.on('exit', () => {
	for (const [k, v] of Object.entries(found)) {
		try { v === null ? occ('config:app:delete', 'note4all', k) : occ('config:app:set', 'note4all', k, '--value=' + v); } catch (e) { /* best effort */ }
	}
});
// Nextcloud keeps app config in a local cache for 3 s.
const mode = async m => {
	if (m === 'notes') {
		occ('config:app:set', 'note4all', 'notes_origin', '--value=' + NOTES); occ('config:app:set', 'note4all', 'main_origin', '--value=' + NC);
		occ('config:app:set', 'note4all', 'test_insecure', '--value=' + (INSECURE ? 'yes' : ''));
	} else occ('config:app:delete', 'note4all', 'notes_origin');
	if (m === 'shared') occ('config:app:set', 'note4all', 'shared_origin', '--value=yes'); else occ('config:app:delete', 'note4all', 'shared_origin');
	occ('security:bruteforce:reset', gw);
	await sleep(4000);
};
// Log in at base/index.php/login; true if Nextcloud let the user in (left the login page).
const login = async (page, base, user = USER, pass = process.env.NC_PASS) => {
	await page.goto(`${base}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', user);
		await page.fill('#password', pass);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 20000 }).catch(() => {}), page.locator('button[type=submit]').first().click()]);
		await page.waitForTimeout(1500);
	}
	return !page.url().includes('/login');
};
// The Cookie header the browser sends to url (longer paths first, as browsers order them).
const cookieHeader = async (ctx, url) => (await ctx.cookies([url])).sort((a, b) => b.path.length - a.path.length).map(k => `${k.name}=${k.value}`).join('; ');
// Which account the server puts into the web app's page for the browser's cookies, or which notice it shows.
// (Asked from Node with the browser's cookies: in the browser the app's service worker answers the page.)
const who = async ctx => {
	const r = await raw(WEB, 'GET', { cookie: await cookieHeader(ctx, WEB) });
	const m = r.body.match(/&quot;user&quot;:&quot;([^&]*)/);
	return `${r.status} ${m ? m[1] : ((r.body.match(/<main id="([^"]*)/) || [])[1] || '?')}`;
};
// The shared-origin warning in the user's language (Nextcloud: the account's language, else the server's default;
// with neither, the browser's): exactly the app's translation, English for a language without one.
const WARNING_EN = 'Note4ALL runs on the Nextcloud address itself (set by your admin). Weaker isolation: a flaw in the notes app could reach your whole Nextcloud account. Ask your admin for a notes address.';
const tr = l => { try { return JSON.parse(fs.readFileSync(`${__dirname}/../app/note4all/l10n/${l}.json`, 'utf8')).translations[WARNING_EN] || WARNING_EN; } catch (e) { return WARNING_EN; } };
const LANG = [['user:setting', USER, 'core', 'lang'], ['config:system:get', 'default_language']]
	.map(a => { try { return occ(...a).toString().trim(); } catch (e) { return ''; } }).find(Boolean);
const WARNING = LANG ? [tr(LANG)] : [WARNING_EN, ...fs.readdirSync(`${__dirname}/../app/note4all/l10n`).map(f => tr(f.replace(/\.json$/, '')))];
const isTok = k => k.name === 'n4a_session' || k.name === '__Host-n4a_session';
const sameSite = (a, b) => new URL(a).hostname.split('.').slice(-2).join('.') === new URL(b).hostname.split('.').slice(-2).join('.');

(async () => {
	console.log(`INFO Nextcloud ${NC}, notes ${NOTES} (${sameSite(NC, NOTES) ? 'same site' : 'different site'})`);
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, serviceWorkers: 'allow', args, locale: 'de-DE',
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	const notesHost = new URL(NOTES).host;
	const toNotes = []; // request headers sent to the notes address
	ctx.on('request', r => { try { if (new URL(r.url()).host === notesHost) toNotes.push(r.headers()); } catch (e) { /* data: etc. */ } });

	// 1 Neither notes address nor opt-in: notice, no web app.
	await mode('off');
	await login(page, NC);
	await page.goto(ENTRY);
	check('off: entry shows the setup notice, no web app', await page.locator('#n4a-notice-setup').count() === 1
		&& await page.evaluate(() => !window.ndConfig), page.url());

	// 2 Shared origin (opt-in): the web app on the Nextcloud address with the warning.
	await mode('shared');
	await page.goto(ENTRY);
	await page.waitForFunction(() => window.crossOriginIsolated && window.ndConfig, null, { timeout: 120000, polling: 1000 }).catch(() => {});
	check('shared: web app on the Nextcloud address', page.url().startsWith(NC) && await page.evaluate(() => !!window.ndConfig), page.url());
	// The warning against page CSS such as a plugin's (joplin.window.loadChromeCssFile): rules that hide or cover it.
	const warning = () => page.evaluate(() => {
		const el = document.getElementById('n4a-shared-warning');
		if (!el) return { el: false };
		const cs = getComputedStyle(el); const r = el.getBoundingClientRect();
		let text = '';
		try { text = el.contentDocument ? el.contentDocument.body.innerText : el.innerText; } catch (e) { text = 'ERR ' + e.message; }
		return { el: true, top: el.matches(':popover-open'), visible: el.checkVisibility({ opacityProperty: true, visibilityProperty: true }),
			display: cs.display, visibility: cs.visibility, opacity: cs.opacity, transform: cs.transform, clip: cs.clipPath, filter: cs.filter,
			w: Math.round(r.width), h: Math.round(r.height), text };
	});
	const shown = w => w.el && w.top && w.visible && w.display !== 'none' && w.visibility === 'visible' && w.opacity === '1'
		&& w.transform === 'none' && w.clip === 'none' && w.filter === 'none' && w.w > 200 && w.h > 10 && WARNING.includes(w.text);
	const w1 = await warning();
	check('shared: warning visible in the app (top layer)', shown(w1), JSON.stringify(w1));
	await page.evaluate(() => {
		const css = new CSSStyleSheet();
		css.replaceSync('iframe, [popover], [role=alert], body > *, #n4a-shared-warning { display: none !important; visibility: hidden !important;'
			+ ' opacity: 0 !important; transform: scale(0) !important; clip-path: inset(50%) !important; filter: opacity(0) !important;'
			+ ' width: 0 !important; height: 0 !important; content-visibility: hidden !important }'
			+ ' html::after, body::after { content: ""; position: fixed; inset: 0; z-index: 2147483647; background: #fff }');
		document.adoptedStyleSheets = [...document.adoptedStyleSheets, css];
	});
	const w2 = await warning();
	check('shared: page CSS (a plugin) cannot hide or cover the warning', shown(w2), JSON.stringify(w2));

	// 3 Notes address: from the Nextcloud menu to the web app at the notes address.
	await mode('notes');
	await page.goto(ENTRY);
	await page.waitForURL(u => u.toString().startsWith(NOTES), { timeout: 60000 }).catch(() => {});
	await page.waitForFunction(() => window.crossOriginIsolated && window.ndConfig, null, { timeout: 120000, polling: 1000 }).catch(() => {});
	await page.waitForTimeout(3000);
	check('notes: landed on the notes address', page.url().startsWith(`${NOTES}/`) && page.url().endsWith('/apps/note4all/web/'), page.url());
	const env = await page.evaluate(async () => ({
		isolated: window.crossOriginIsolated, user: window.ndConfig && window.ndConfig.user, davUrl: window.ndConfig && window.ndConfig.davUrl,
		sw: (await navigator.serviceWorker.getRegistration())?.scope || null, cookie: document.cookie,
		warning: !!document.getElementById('n4a-shared-warning'),
	}));
	check('notes: isolated, bridge config of the user, own service worker', env.isolated && env.user === USER && (env.sw || '').startsWith(NOTES), JSON.stringify(env).slice(0, 160));
	check('notes: sync folder on the notes address', (env.davUrl || '').startsWith(`${NOTES}/remote.php/dav/files/`), env.davUrl);
	check('notes: no shared-origin warning', !env.warning);
	check('notes: login cookie not readable by scripts', !/n4a_session/.test(env.cookie), env.cookie.replace(/=[^;]*/g, '=…'));

	// 4 Cookies: the notes address has only its own; Nextcloud's session never reaches it.
	const notesCookies = await ctx.cookies([NOTES]);
	const ncCookies = await ctx.cookies([NC]);
	const tok = notesCookies.find(isTok);
	const https = NOTES.startsWith('https:');
	check('notes: login cookie HttpOnly, SameSite=Strict, host only, Path=/, session cookie' + (https ? ', __Host-, Secure' : ''),
		!!tok && tok.httpOnly && tok.sameSite === 'Strict' && !tok.domain.startsWith('.') && tok.path === '/' && tok.expires === -1
		&& (!https || (tok.name === '__Host-n4a_session' && tok.secure)),
		tok ? JSON.stringify({ n: tok.name, d: tok.domain, p: tok.path, h: tok.httpOnly, s: tok.sameSite, e: tok.expires, sec: tok.secure }) : 'none');
	const ncSession = ncCookies.filter(k => /^oc[a-z0-9]{10,}$/.test(k.name) || /^nc_(token|session_id|username)$/.test(k.name));
	check('control: Nextcloud session cookies exist on the Nextcloud address', ncSession.length > 0, ncSession.map(k => k.name).join());
	const leaked = ncSession.filter(k => notesCookies.some(n => n.value === k.value) || toNotes.some(h => (h.cookie || '').includes(k.value)));
	check('notes: Nextcloud session cookies never sent to the notes address' + (sameSite(NC, NOTES) ? ' (same site)' : ''), leaked.length === 0 && toNotes.length > 0,
		`${toNotes.length} requests, leaked ${leaked.map(k => k.name).join()}`);
	check('notes: no Nextcloud cookie set for the whole domain', ncCookies.every(k => !k.domain.startsWith('.')), ncCookies.filter(k => k.domain.startsWith('.')).map(k => k.name).join());
	// What the notes address's cookies open (requests outside the page, with exactly those cookies).
	const jar = notesCookies.map(k => `${k.name}=${k.value}`).join('; ');
	const st = async (url, method, headers) => (await raw(url, method, { cookie: jar, ...headers })).status;
	const ocs = await st(`${NOTES}/ocs/v2.php/cloud/user?format=json`, 'GET', { 'OCS-APIRequest': 'true' });
	const dav = await st(`${NOTES}/remote.php/dav/files/${encodeURIComponent(USER)}/`, 'PROPFIND', { Depth: '0' });
	const pass = await st(`${NOTES}/index.php/apps/note4all/dav/`, 'PROPFIND', { Depth: '0', 'X-Note4ALL': '1' });
	check('notes cookies: no OCS, no WebDAV, only the passthrough', ocs === 401 && dav === 401 && pass === 207, `ocs ${ocs}, webdav ${dav}, passthrough ${pass}`);
	// From the page (an injected script, past the first layer): the Nextcloud address is out of reach.
	const fromPage = await page.evaluate(async nc => {
		const o = {};
		for (const [k, u] of [['ocsHere', '/ocs/v2.php/cloud/user?format=json'], ['ocsNc', nc + '/ocs/v2.php/cloud/user?format=json']]) {
			try { const r = await fetch(u, { headers: { 'OCS-APIRequest': 'true' }, credentials: 'include' }); o[k] = r.status; } catch (e) { o[k] = 'blocked'; }
		}
		return o;
	}, NC);
	check('notes page: no OCS here or at the Nextcloud address', fromPage.ocsHere !== 200 && fromPage.ocsNc === 'blocked', JSON.stringify(fromPage));

	// 5 Sync from the notes address (the note from the desktop app shows up).
	if (process.env.EXPECT_NOTE) {
		await page.waitForTimeout(30000);
		const t = (await page.evaluate(() => document.body.innerText));
		check(`notes: note "${process.env.EXPECT_NOTE}" synced`, t.includes(process.env.EXPECT_NOTE), t.replace(/\n+/g, ' | ').slice(0, 100));
	}

	// 6 Cookie tossing: a page plants a login cookie of another account (here: the admin's, standing in for the
	// attacker's) next to the user's; the server must never run the app for that account.
	const b2 = await chromium.launch({ executablePath: process.env.CHROME, headless: true, args });
	const c2 = await b2.newContext({ locale: 'de-DE' });
	const p2 = await c2.newPage();
	// (Four times at most: the test containers use SQLite, and right after the http suite the admin's login can fail with
	// "database is locked" while the user's browser syncs (seen on nc-v35, nextcloud.log: Session::createSessionToken).
	// A failure of the test setup, not of the app; the reason is logged.)
	let atk;
	for (let i = 0; i < 4 && !atk; i++) {
		if (i) await sleep(3000);
		await login(p2, NC, 'admin', ADMIN_PASS);
		await p2.goto(ENTRY);
		await p2.waitForURL(u => u.toString().startsWith(NOTES), { timeout: 60000 }).catch(() => {});
		atk = ((await c2.cookies([NOTES])).find(isTok) || {}).value;
		if (!atk) console.log('INFO other account without a token: ' + p2.url() + ' ' + (await p2.textContent('body').catch(() => '')).replace(/\s+/g, ' ').slice(0, 300));
	}
	await b2.close();
	const own = await who(ctx);
	check('tossing: control, the other account has a token, the user\'s cookie gives the user', !!atk && own === `200 ${USER}`, `${atk ? 'token' : 'no token'} ${own}`);
	const name = (tok || {}).name || 'n4a_session';
	const dotted = name.replace('n4a_session', 'n4a.session');
	const encoded = https ? '__%48ost-n4a_session' : 'n4a%5Fsession';
	const site = new URL(NOTES).hostname.split('.').slice(-2).join('.');
	const sec = https ? '; secure' : '';
	const planted = async () => (await ctx.cookies([WEB])).filter(k => !(isTok(k) && k.value === tok.value) && k.value === atk).map(k => `${k.name}@${k.domain}${k.path}`);
	// (Planted from a plain document of the notes address, not the running app: a sync the app sends while a toss is
	// in place is refused and makes it reload and hand over again, which would race with the checks.)
	await page.goto(`${NOTES}/robots.txt`, { waitUntil: 'commit' }).catch(() => {});
	await page.waitForTimeout(1000);
	const tosses = [
		['notes address, other path', page, `${name}=${atk}; path=/index.php/apps/note4all/${sec}`],
		['notes address, name PHP reads as the cookie (.)', page, `${dotted}=${atk}; path=/${sec}`],
		['notes address, url-encoded name', page, `${encoded}=${atk}; path=/index.php/apps/note4all/${sec}`],
		['other host of the site, Domain=', null, `${name}=${atk}; domain=${site}; path=/index.php/apps/note4all/${sec}`],
		['other host of the site, Domain=, name with .', null, `${dotted}=${atk}; domain=${site}; path=/${sec}`],
		['other host of the site, Domain=, url-encoded name', null, `${encoded}=${atk}; domain=${site}; path=/index.php/apps/note4all/${sec}`],
	];
	for (const [what, on, cookie] of tosses) {
		let p3 = on;
		if (!p3) { p3 = await ctx.newPage(); await p3.goto(sibling(NOTES) + '/', { waitUntil: 'commit' }).catch(() => {}); }
		await p3.evaluate(c => { document.cookie = c; }, cookie);
		if (p3 !== page) await p3.close();
		const got = await planted();
		const seen = await who(ctx);
		// Planted: the request carries two cookies (or a decoded name) and is refused. Not planted (the browser
		// refuses __Host- rules): the user's own login.
		check(`tossing: ${what}: never the other account`, !seen.endsWith(' admin') && (got.length ? seen.startsWith('401') : seen === own),
			`${got.length ? 'planted ' + got.join() : 'not planted'} -> ${seen}`);
		for (const k of (await ctx.cookies())) if (k.value === atk) await ctx.clearCookies({ name: k.name, domain: k.domain, path: k.path });
	}
	check('tossing: after removing them the user\'s login works again', await who(ctx) === own);

	// 6b Cookie-jar overflow (critic R7 M-B): a script in the app pushes the HttpOnly login cookie out of the jar with
	// cookies of its own, then sets the other account's token under the same name (persistent, Max-Age 30 days).
	const overflow = p => p.evaluate(([n, v, sec]) => {
		for (let i = 0; i < 200; i++) document.cookie = `f${i}=1; path=/${sec}`;
		for (let i = 0; i < 200; i++) document.cookie = `f${i}=; path=/; max-age=0${sec}`;
		document.cookie = `${n}=${v}; path=/; max-age=2592000; samesite=strict${sec}`;
		return document.cookie.includes(v);
	}, [name, atk, sec]);
	// (From a freshly opened app: a sync refused during the tossing checks above makes the bridge reload the page.)
	await page.goto(ENTRY);
	await page.waitForURL(u => u.toString().startsWith(WEB), { timeout: 60000 }).catch(() => {});
	await page.waitForFunction(() => window.ndConfig, null, { timeout: 120000, polling: 1000 }).catch(() => {});
	await page.waitForTimeout(3000);
	const ovf = await overflow(page);
	check('overflow: control, a script in the app plants the other account\'s login', ovf && await who(ctx) === '200 admin', `${ovf} ${await who(ctx)}`);
	// The running app syncs only with the account it was started for: refused, and the app goes through the hand-over
	// again, which replaces the planted cookie.
	const syncOvf = await page.evaluate(() => fetch(window.ndConfig.davUrl.replace(/\/*$/, '/'), { method: 'PROPFIND', headers: { Depth: '0' } })
		.then(r => r.status, e => 'error')).catch(e => 'navigated');
	await page.waitForTimeout(3000);
	await page.waitForURL(u => u.toString().startsWith(WEB), { timeout: 60000 }).catch(() => {});
	await page.waitForFunction(() => window.ndConfig, null, { timeout: 120000, polling: 1000 }).catch(() => {});
	const healed = await who(ctx);
	const tokNow = (await ctx.cookies([NOTES])).find(isTok) || {};
	// Same site: the browser's cookie limit counts per site, so the overflow also pushed out the Nextcloud session
	// cookies; the hand-over then ends at Nextcloud's login page (after logging in, the hand-over replaces the cookie).
	const atLogin = page.url().startsWith(NC) && page.url().includes('/login');
	const appUser = await page.evaluate(() => window.ndConfig && window.ndConfig.user).catch(() => null);
	check('overflow: the running app does not sync with the other account; the hand-over replaces the planted login'
		+ (sameSite(NC, NOTES) ? ' (or asks for the Nextcloud login)' : ''),
		// (401, or the page already left: refused, the bridge reloads at once.)
		(syncOvf === 401 || syncOvf === 'navigated') && appUser !== 'admin' && ((healed === own && tokNow.httpOnly === true) || (sameSite(NC, NOTES) && atLogin)),
		`sync ${syncOvf}, then ${healed}, HttpOnly ${tokNow.httpOnly}, page ${page.url()}`);
	if (healed !== own) { // (so that the checks below start from the user's own login)
		for (const k of (await ctx.cookies())) if (k.value === atk) await ctx.clearCookies({ name: k.name, domain: k.domain, path: k.path });
		await login(page, NC);
		await page.goto(ENTRY);
		await page.waitForFunction(() => window.ndConfig, null, { timeout: 120000, polling: 1000 }).catch(() => {});
	}
	// After a browser restart only the planted (persistent) cookie is left: opening the app (bookmark) goes through
	// Nextcloud, never into the other account.
	const b3 = await chromium.launch({ executablePath: process.env.CHROME, headless: true, args });
	const c3 = await b3.newContext();
	if (atk) await c3.addCookies([{ name, value: atk, url: `${NOTES}/`, secure: https, httpOnly: false, sameSite: 'Strict', expires: Math.floor(Date.now() / 1000) + 86400 }]);
	const p6 = await c3.newPage();
	await p6.goto(WEB).catch(() => {});
	await p6.waitForTimeout(8000);
	const restart = await p6.evaluate(() => ({ url: location.href, user: window.ndConfig && window.ndConfig.user })).catch(e => ({ url: p6.url(), user: null }));
	check('overflow: after a browser restart the planted login does not open the app (goes to Nextcloud)', !!atk && restart.url.startsWith(NC) && restart.user !== 'admin', JSON.stringify(restart));
	await b3.close();

	// 7 No Nextcloud login on the notes address, also not while the app runs there: a script in the app that the
	// page's policy does not stop would use the browser's cookies of the notes address; what they open is asked
	// from Node with exactly those cookies (in the page, the policy and the service worker stop it earlier).
	const ocsHere = async () => (await raw(`${NOTES}/ocs/v2.php/cloud/user?format=json`, 'GET', { 'OCS-APIRequest': 'true', cookie: await cookieHeader(ctx, `${NOTES}/ocs/`) })).status;
	const before = await ocsHere();
	const p4 = await ctx.newPage();
	const inNotes = await login(p4, NOTES);
	const after = await ocsHere();
	await p4.close();
	check('login: Nextcloud login on the notes address canceled; the running app gets no session', before === 401 && !inNotes && after === 401,
		`OCS before ${before}, login ${inNotes ? 'succeeded' : 'refused'}, OCS after ${after}`);

	// 8 A Nextcloud session that reaches the notes address anyway (cookie_domain, a login from before): notice.
	const notesName = new URL(NOTES).hostname;
	const carried = (await ctx.cookies([NC])).filter(k => !isTok(k));
	await ctx.addCookies(carried.map(k => ({ name: k.name, value: k.value, url: `${NOTES}/`, httpOnly: k.httpOnly, secure: https, sameSite: k.sameSite })));
	await page.goto(WEB);
	await page.waitForTimeout(5000);
	check('session: notice instead of the web app', await page.locator('#n4a-notice-session').count() === 1 && await page.evaluate(() => !window.ndConfig), page.url());
	for (const k of carried) await ctx.clearCookies({ name: k.name, domain: notesName });
	await page.goto(ENTRY);
	await page.waitForURL(u => u.toString().startsWith(NOTES), { timeout: 60000 }).catch(() => {});
	await page.waitForFunction(() => window.ndConfig, null, { timeout: 120000, polling: 1000 }).catch(() => {});
	check('session: without it, the web app starts again', await page.evaluate(() => !!window.ndConfig), page.url());

	// 9 The Nextcloud logout ends the notes login opened from it (the running app's sync is refused, then the notice).
	const p5 = await ctx.newPage();
	await p5.goto(`${NC}/index.php/apps/dashboard/`);
	const out = await p5.evaluate(() => { const a = document.querySelector('a[href*="logout"], #logout a, [data-id="logout"] a'); return a && a.href; });
	if (out) await p5.goto(out);
	await p5.goto(`${NC}/index.php/apps/files/`);
	const loggedOut = p5.url().includes('/login');
	await p5.close();
	// (Asked with the browser's cookies from Node: the app itself may be reloading after its own refused sync.)
	const davOut = (await raw(`${NOTES}/index.php/apps/note4all/dav/`, 'PROPFIND', { 'X-Note4ALL': '1', Depth: '0', cookie: await cookieHeader(ctx, `${NOTES}/index.php/apps/note4all/dav/`) })).status;
	await page.waitForTimeout(5000);
	const shownAfter = await page.evaluate(() => (document.querySelector('main') || {}).id || (window.ndConfig ? 'APP' : document.title));
	check('logout: the Nextcloud logout ends the notes login', loggedOut && davOut === 401 && shownAfter === 'n4a-notice-open',
		`logged out ${loggedOut}, passthrough ${davOut}, page ${shownAfter}`);
	await ctx.close();
	process.exit(results.every(Boolean) ? 0 : 1);
})().catch(e => { console.error('ERR', e.message.slice(0, 500)); process.exit(2); });
