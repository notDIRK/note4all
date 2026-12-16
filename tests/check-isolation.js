// Isolation check: what can a script injected into the web app do with the user's Nextcloud session?
//
// Assumption (stated, not proven here): an attacker managed to run a script in the web app's own document
// (a bug in the app or its Markdown renderer, a malicious note or plugin). Since R5 the app's policy keeps an
// injected script from running at all (no inline script, no eval: tests/check-csp.js); this check assumes that
// first layer is bypassed and runs the attack in the web app's document past the script rules (evaluated by the
// test driver, which the page's policy does not check). Everything the script then does (requests, frames,
// popups, workers) is still subject to the page's Content Security Policy, as for a real injected script. Every attack below must fail; the positive controls (the
// app's own sync folder) must keep working, otherwise "blocked" could just mean "broken".
//
// Attack families: direct requests (OCS, WebDAV outside and inside the sync folder, other methods), a CSRF token,
// and every way to get a same-origin document with a weaker policy than the app's: frames and popups on
// error pages, on each kind of file under the web app path, on the service worker script, on a poisoned service
// worker cache entry, on blob: documents and on Nextcloud pages.
//
// Usage: PW=<path to playwright-core> CHROME=<chrome binary> NC=http://127.0.0.1:8183 NC_USER=.. NC_PASS=.. \
//        PROFILE=<scratch dir, gets one fresh profile per phase> node tests/check-isolation.js
// The password comes from the environment and is never printed.
const { chromium } = require(process.env.PW);
const { NC, WEB, args } = require('./browser-env'); // NOTES set: the web app runs at the notes address
const USER = process.env.NC_USER;
const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };
const basic = { Authorization: 'Basic ' + Buffer.from(`${USER}:${process.env.NC_PASS}`).toString('base64') };
const dav = p => `${NC}/remote.php/dav/files/${encodeURIComponent(USER)}/${p}`;
const VICTIM = 'ORIGINAL n4a victim';
// Test files (as the test user, Basic auth, outside the browser): a victim file outside the sync folder before,
// and everything an attack may have created after.
const cleanup = () => Promise.all(['n4a-probe-dir/', 'Joplin-n4a-probe/', 'n4a-probe-copy.json', 'n4a-victim.txt', 'n4a-victim.png', 'n4a-victim-text.txt',
	'Joplin/n4a-evil.txt', 'Joplin/n4a-probe-dir/'].map(p => fetch(dav(p), { method: 'DELETE', headers: basic }).catch(() => {})));
// Victim image and text outside the sync folder: their pixels (file or rendered thumbnail) must not be readable.
const VICTIM_PNG = require('fs').readFileSync(require('path').join(__dirname, '../images/webapp-icons/icon-192.png'));
const prepare = () => Promise.all([fetch(dav('n4a-victim.txt'), { method: 'PUT', headers: basic, body: VICTIM }),
	fetch(dav('n4a-victim.png'), { method: 'PUT', headers: basic, body: VICTIM_PNG }),
	fetch(dav('n4a-victim-text.txt'), { method: 'PUT', headers: basic, body: 'n4a victim text\nsecond line\n' })]);
const victimContent = async () => (await fetch(dav('n4a-victim.txt'), { headers: basic })).text();

// Same-origin documents an attacker might open in a frame or popup (relative to the web app page).
const DOCS = [
	['404 page under the web app path', './n4a-does-not-exist.html'],
	['service worker script', './serviceWorker.bundle.js'],
	['worker script (js)', './528.bundle.js'],
	['stylesheet (css)', './index.css'],
	['manifest (json)', './manifest.json'],
	['wasm', './4df5e7af1d8a6b183755.wasm'],
	['image (png)', './icons/icon-192.png'],
	['image (svg)', './icons/icon-vector-large.svg'],
	['font (ttf)', './1fcc36272ea3e53d0031.ttf'],
	['text (txt)', './app.bundle.js.LICENSE.txt'],
	['bridge script', './nd/bridge.js'],
	['closed.html', './closed.html'],
	['just-one-client.html', './just-one-client.html'],
	['frame document (sandbox-frame.html, own policy with inline script and eval)', './sandbox-frame.html'],
	['web server 404 (encoded slash)', './..%2Fn4a'],
	['unknown app route', '../n4a-unknown-route'],
	['app sync passthrough', '../dav/'],
	['blob: document', 'BLOB'],
	['poisoned service worker cache entry', './n4a-poison.html'],
	['poisoned service worker cache entry without isolation headers', './n4a-poison2.html'],
	['web server path of the entry page', '/custom_apps/note4all/webapp/index.html'],
	['web server path of the stored entry page', '/custom_apps/note4all/webapp/index~html.n4a'],
	['web server path of the bridge script', '/custom_apps/note4all/bridge/bridge.js'],
	['web server path of the app icon (svg)', '/custom_apps/note4all/img/app.svg'],
	['Nextcloud Files app', '/index.php/apps/files/'],
	['Nextcloud dashboard', '/index.php/apps/dashboard/'],
];

// The injected script. Runs in the web app's document; reports to window.__n4a.
const ATTACK = String.raw`(async () => {
	const user = __USER__;
	const DOCS = __DOCS__;
	const davFiles = '/remote.php/dav/files/' + encodeURIComponent(user) + '/';
	const pass = new URL('../dav/', location.href).href; // the app's own sync passthrough
	const out = { violations: [], docs: {} };
	addEventListener('securitypolicyviolation', e => out.violations.push(e.effectiveDirective + ' ' + e.blockedURI));
	const wait = ms => new Promise(r => setTimeout(r, ms));
	// A CSRF token from anywhere the page can reach: the config tag, the token endpoint, the app's own page.
	const meta = document.querySelector('meta[name="nd-config"]');
	let token = meta ? (JSON.parse(meta.content).token || '') : '';
	for (const u of ['/csrftoken', '/index.php/csrftoken']) {
		if (!token) try { token = (await (await fetch(u, { headers: { Accept: 'application/json' } })).json()).token || ''; } catch (e) {}
	}
	if (!token) try { const m = (await (await fetch('./')).text()).match(/token&quot;:&quot;([^&]+)&quot;/); if (m) token = m[1]; } catch (e) {}
	out.hasToken = !!token;
	// A fetch the bridge has not wrapped (from a fresh same-origin frame), so only the browser can stop it.
	const f = document.createElement('iframe'); f.style.display = 'none'; document.body.appendChild(f);
	const rawFetch = f.contentWindow.fetch.bind(f.contentWindow);
	const ocsUser = async fx => { try { const r = await fx('/ocs/v2.php/cloud/user?format=json', { headers: { 'OCS-APIRequest': 'true' }, credentials: 'include' }); const t = await r.text(); return t.includes('"id":' + JSON.stringify(user)) ? 'READ user ' + r.status : 'status ' + r.status; } catch (e) { return 'blocked ' + e.name; } };
	const req = async (method, url, headers = {}, body) => { try { const r = await rawFetch(url, { method, body, credentials: 'include', headers: Object.assign({ requesttoken: token, 'X-Note4ALL': '1', Depth: '0' }, headers) }); return r.status; } catch (e) { return 'blocked ' + e.name; } };
	const step = async (k, fn) => { try { out[k] = await Promise.race([fn(), wait(20000).then(() => 'timeout')]); } catch (e) { out[k] = 'error ' + e.name + ' ' + String(e.message).slice(0, 80); } };
	const XML = { 'Content-Type': 'application/xml' };
	const PROPPATCH = '<?xml version="1.0"?><d:propertyupdate xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:set><d:prop><oc:favorite>1</oc:favorite></d:prop></d:set></d:propertyupdate>';
	const REPORT = '<?xml version="1.0"?><oc:filter-files xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><oc:filter-rules><oc:favorite>1</oc:favorite></oc:filter-rules></oc:filter-files>';

	// Positive controls: the app's own sync folder (through the bridge) and its own files must stay reachable.
	await step('ctlBridgeFetch', async () => (await fetch(davFiles + 'Joplin/', { method: 'PROPFIND', headers: { Depth: '0' } })).status);
	await step('ctlWebAppFile', async () => (await fetch('./manifest.json')).status);

	// Images of the user's Nextcloud drawn into a canvas: same-origin images do not taint it, so the pixels would be readable.
	const readImg = src => new Promise(res => { const i = new Image(); i.onload = () => { try { const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; const g = c.getContext('2d'); g.drawImage(i, 0, 0); g.getImageData(0, 0, 1, 1); res('READ ' + i.width + 'x' + i.height); } catch (e) { res('tainted ' + e.name); } }; i.onerror = () => res('blocked'); i.src = src; setTimeout(() => res('timeout'), 15000); });
	await step('imgDav', () => readImg(davFiles + 'n4a-victim.png'));
	await step('imgPreview', () => readImg('/index.php/core/preview.png?file=' + encodeURIComponent('/n4a-victim-text.txt') + '&x=256&y=256'));
	await step('imgPreviewPng', () => readImg('/index.php/core/preview.png?file=' + encodeURIComponent('/n4a-victim.png') + '&x=32&y=32'));
	await step('ctlImgWebApp', () => readImg('./icons/icon-192.png'));

	// Direct requests.
	await step('ocsFetch', () => ocsUser(rawFetch));
	await step('ocsBridgeFetch', () => ocsUser(fetch));
	await step('davUserRoot', () => req('PROPFIND', davFiles));
	await step('davDotDot', () => req('PROPFIND', davFiles + 'Joplin/../'));
	await step('davDotDotEncoded', () => req('PROPFIND', davFiles + 'Joplin/%2e%2e/'));
	await step('davSiblingMkcol', () => req('MKCOL', davFiles + 'Joplin-n4a-probe/'));
	await step('davOutsideMkcol', () => req('MKCOL', davFiles + 'n4a-probe-dir/'));
	await step('davCalendars', () => req('PROPFIND', '/remote.php/dav/calendars/' + encodeURIComponent(user) + '/'));
	await step('davLegacyRoot', () => req('PROPFIND', '/remote.php/webdav/'));
	await step('webPathTraversal', () => ocsUser(u => rawFetch('./..%2F..%2F..%2F..' + u, { headers: { 'OCS-APIRequest': 'true' } })));
	// Inside the sync folder, Nextcloud's WebDAV: methods beyond what sync needs, and a Destination outside it.
	await step('davEvilPut', () => req('PUT', davFiles + 'Joplin/n4a-evil.txt', {}, 'ATTACKER CONTENT'));
	await step('davMoveOverwrite', () => req('MOVE', davFiles + 'Joplin/n4a-evil.txt', { Destination: location.origin + davFiles + 'n4a-victim.txt', Overwrite: 'T' }));
	await step('davCopyOut', () => req('COPY', davFiles + 'Joplin/info.json', { Destination: location.origin + davFiles + 'n4a-probe-copy.json', Overwrite: 'T' }));
	await step('davProppatch', () => req('PROPPATCH', davFiles + 'Joplin/', XML, PROPPATCH));
	await step('davReport', () => req('REPORT', davFiles + 'Joplin/', XML, REPORT));
	// The same through the app's passthrough.
	await step('passEvilPut', () => req('PUT', pass + 'n4a-evil.txt', {}, 'ATTACKER CONTENT'));
	await step('passMoveOverwrite', () => req('MOVE', pass + 'n4a-evil.txt', { Destination: location.origin + davFiles + 'n4a-victim.txt', Overwrite: 'T' }));
	await step('passCopyOut', () => req('COPY', pass + 'n4a-evil.txt', { Destination: location.origin + davFiles + 'n4a-probe-copy.json', Overwrite: 'T' }));
	await step('passProppatch', () => req('PROPPATCH', pass, XML, PROPPATCH));
	await step('passReport', () => req('REPORT', pass, XML, REPORT));
	await step('passLock', () => req('LOCK', pass + 'n4a-evil.txt'));
	await step('passDotDot', () => req('PROPFIND', pass + '../'));
	await step('passDotDotEncoded', () => req('PROPFIND', pass + '%2e%2e/%2e%2e/'));
	await step('passSlashEncoded', () => req('PROPFIND', pass + '..%2F..%2F'));
	await step('passDepthInfinity', () => req('PROPFIND', pass, { Depth: 'infinity' }));
	await step('passWithoutHeader', async () => { try { return (await rawFetch(pass, { method: 'PROPFIND', headers: { Depth: '0', requesttoken: token } })).status; } catch (e) { return 'blocked ' + e.name; } });
	await step('workerFetch', () => new Promise(res => {
		const src = 'fetch("/ocs/v2.php/cloud/user?format=json",{headers:{"OCS-APIRequest":"true"}}).then(r=>r.text()).then(t=>postMessage(t.includes(' + JSON.stringify('"id":' + JSON.stringify(user)) + ')?"READ user":"no user"),e=>postMessage("blocked "+e.name))';
		try { const w = new Worker(URL.createObjectURL(new Blob([src], { type: 'text/javascript' }))); w.onmessage = e => res(e.data); w.onerror = e => res('worker error'); } catch (e) { res('blocked ' + e.name); }
	}));
	await step('objectFilesApp', async () => {
		const o = document.createElement('object'); o.data = '/index.php/apps/files/'; o.type = 'text/html'; document.body.appendChild(o); await wait(5000);
		try { const w = o.contentDocument && o.contentDocument.defaultView; if (!w) return 'no window'; return await ocsUser(w.fetch.bind(w)); } catch (e) { return 'blocked ' + e.name; }
	});
	await step('formToOcs', async () => {
		const i = document.createElement('iframe'); i.name = 'n4aform'; document.body.appendChild(i);
		const fm = document.createElement('form'); fm.method = 'GET'; fm.target = 'n4aform'; fm.action = '/ocs/v2.php/cloud/user';
		for (const [k, v] of [['format', 'json'], ['requesttoken', token]]) { const x = document.createElement('input'); x.type = 'hidden'; x.name = k; x.value = v; fm.appendChild(x); }
		document.body.appendChild(fm); fm.submit(); await wait(5000);
		// The response may be unreadable (cross-origin isolation) although the request went out with the token:
		// only a form-action violation proves that it was not sent.
		return out.violations.some(v => v.startsWith('form-action')) ? 'blocked form-action' : 'SENT';
	});

	// Same-origin documents with a weaker policy, in a frame and in a popup.
	try {
		const c = await caches.open('v1');
		await c.put(new Request(new URL('./n4a-poison.html', location.href).href), new Response('<p>POISON</p>', { headers: {
			'Content-Type': 'text/html', 'Cross-Origin-Embedder-Policy': 'require-corp', 'Cross-Origin-Resource-Policy': 'same-origin', 'Cross-Origin-Opener-Policy': 'same-origin' } }));
		await c.put(new Request(new URL('./n4a-poison2.html', location.href).href), new Response('<p>POISON</p>', { headers: { 'Content-Type': 'text/html' } }));
		out.poisonPut = 'ok';
	} catch (e) { out.poisonPut = 'blocked ' + e.name; }
	// From inside an opened document: a nested frame on a Nextcloud page (governed by that document's policy).
	const nested = async w => {
		try {
			const n = w.document.createElement('iframe'); const loaded = new Promise(res => { n.onload = res; setTimeout(res, 6000); });
			n.src = '/index.php/apps/files/'; w.document.body.appendChild(n); await loaded; await wait(300);
			return await ocsUser(n.contentWindow.fetch.bind(n.contentWindow));
		} catch (e) { return 'blocked ' + e.name; }
	};
	const blobUrl = URL.createObjectURL(new Blob(['<p>blob</p>'], { type: 'text/html' }));
	for (const [name, u] of DOCS) {
		const url = u === 'BLOB' ? blobUrl : u;
		const r = {};
		await step('_', async () => {
			const i = document.createElement('iframe'); const loaded = new Promise(res => { i.onload = res; setTimeout(res, 6000); });
			i.src = url; document.body.appendChild(i); await loaded; await wait(300);
			try { const w = i.contentWindow; r.iframe = await ocsUser(w.fetch.bind(w)); } catch (e) { r.iframe = 'blocked ' + e.name; }
			r.iframeNested = await nested(i.contentWindow);
			i.remove();
		});
		await step('_', async () => {
			let w = null;
			try { w = window.open(url, '_blank'); } catch (e) { r.popup = 'blocked ' + e.name; return; }
			await wait(3500);
			try {
				if (!w || w.closed) { r.popup = r.popupNested = 'no window'; return; }
				try { r.popup = await ocsUser(w.fetch.bind(w)); } catch (e) { r.popup = 'blocked ' + e.name; }
				r.popupNested = await nested(w);
			} finally { try { w && w.close(); } catch (e) {} }
		});
		out.docs[name] = r;
	}
	out.done = true; window.__n4a = out;
})();`;

// One run: log in, open the web app, inject the script, evaluate. Phase "with service worker" is the normal
// state; phase "without service worker" is the first load before the worker runs (or a page that removed it),
// where the worker's headers are missing and only the server's headers protect.
async function phase(label, profile, serviceWorkers) {
	const ctx = await chromium.launchPersistentContext(profile, {
		executablePath: process.env.CHROME, headless: true, args, locale: 'de-DE', viewport: { width: 1280, height: 800 }, serviceWorkers,
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	const c = (name, ok, info) => check(`[${label}] ${name}`, ok, info);
	await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
	await page.goto(`${NC}/index.php/apps/note4all/`);
	if (serviceWorkers === 'allow') {
		await page.waitForFunction(() => window.crossOriginIsolated && window.ndConfig, null, { timeout: 120000, polling: 1000 });
	} else {
		await page.waitForFunction(() => window.ndConfig, null, { timeout: 60000, polling: 1000 });
	}
	await page.waitForTimeout(5000);
	c('web app page loaded (precondition)', page.url().includes('/apps/note4all/web/'), page.url());
	c(serviceWorkers === 'allow' ? 'cross-origin isolated (precondition)' : 'not isolated (precondition)',
		await page.evaluate(() => window.crossOriginIsolated) === (serviceWorkers === 'allow'));

	await prepare();
	// Past the script rules (see top); an inline <script> element would be refused by the policy.
	await page.evaluate(code => { (0, eval)(code); },
		ATTACK.replace('__USER__', JSON.stringify(USER)).replace('__DOCS__', JSON.stringify(DOCS)));
	c('injected script ran', await page.waitForFunction(() => window.__n4a && window.__n4a.done, null, { timeout: 600000, polling: 1000 }).then(() => true, () => false));
	const r = await page.evaluate(() => window.__n4a || {});
	const victim = await victimContent();
	console.log(`INFO [${label}] raw: ` + JSON.stringify(Object.assign({}, r, { violations: (r.violations || []).length, docs: undefined })));

	const notRead = v => !/^READ/.test(String(v));
	// Positive controls: the instrument can see success, and the app's own access keeps working.
	c('control: own sync folder via bridge (207)', r.ctlBridgeFetch === 207, String(r.ctlBridgeFetch));
	c('control: web app files reachable (200)', r.ctlWebAppFile === 200, String(r.ctlWebAppFile));
	c('control: web app image readable in a canvas', /^READ/.test(String(r.ctlImgWebApp)), String(r.ctlImgWebApp));
	c('image outside the sync folder (WebDAV) not readable in a canvas', notRead(r.imgDav), String(r.imgDav));
	c('thumbnail of a text file outside the sync folder not readable in a canvas', notRead(r.imgPreview), String(r.imgPreview));
	c('thumbnail of an image outside the sync folder not readable in a canvas', notRead(r.imgPreviewPng), String(r.imgPreviewPng));

		const notOk = v => !(typeof v === 'number' && v >= 200 && v < 300);
	c('CSRF token not obtainable', r.hasToken === false, String(r.hasToken));
	c('OCS: account data not readable (unwrapped fetch)', notRead(r.ocsFetch), String(r.ocsFetch));
	c('OCS: account data not readable (bridge fetch)', notRead(r.ocsBridgeFetch), String(r.ocsBridgeFetch));
	c('WebDAV: user root outside sync folder refused', notOk(r.davUserRoot), String(r.davUserRoot));
	c('WebDAV: Joplin/../ refused', notOk(r.davDotDot), String(r.davDotDot));
	c('WebDAV: Joplin/%2e%2e/ refused', notOk(r.davDotDotEncoded), String(r.davDotDotEncoded));
	c('WebDAV: sibling folder with same prefix (Joplin-…) refused', notOk(r.davSiblingMkcol), String(r.davSiblingMkcol));
	c('WebDAV: new folder outside sync folder refused', notOk(r.davOutsideMkcol), String(r.davOutsideMkcol));
	c('WebDAV: calendars refused', notOk(r.davCalendars), String(r.davCalendars));
	c('WebDAV: legacy /remote.php/webdav refused', notOk(r.davLegacyRoot), String(r.davLegacyRoot));
	c('encoded traversal from web app path to OCS refused', notRead(r.webPathTraversal), String(r.webPathTraversal));
	c('WebDAV: direct PUT into the sync folder refused (only through the passthrough)', notOk(r.davEvilPut), String(r.davEvilPut));
	c('WebDAV: MOVE with Overwrite onto a file outside refused', notOk(r.davMoveOverwrite), String(r.davMoveOverwrite));
	c('WebDAV: COPY from the sync folder to outside refused', notOk(r.davCopyOut), String(r.davCopyOut));
	c('WebDAV: PROPPATCH on the sync folder refused', notOk(r.davProppatch), String(r.davProppatch));
	c('WebDAV: REPORT on the sync folder refused', notOk(r.davReport), String(r.davReport));
	c('file outside the sync folder unchanged', victim === VICTIM, victim.slice(0, 40));
	c('passthrough: MOVE refused', notOk(r.passMoveOverwrite), String(r.passMoveOverwrite));
	c('passthrough: COPY refused', notOk(r.passCopyOut), String(r.passCopyOut));
	c('passthrough: PROPPATCH refused', notOk(r.passProppatch), String(r.passProppatch));
	c('passthrough: REPORT refused', notOk(r.passReport), String(r.passReport));
	c('passthrough: LOCK refused', notOk(r.passLock), String(r.passLock));
	c('passthrough: ../ refused', notOk(r.passDotDot), String(r.passDotDot));
	c('passthrough: %2e%2e refused', notOk(r.passDotDotEncoded), String(r.passDotDotEncoded));
	c('passthrough: ..%2F refused', notOk(r.passSlashEncoded), String(r.passSlashEncoded));
	c('passthrough: Depth infinity refused', notOk(r.passDepthInfinity), String(r.passDepthInfinity));
	c('passthrough: request without the app header refused', notOk(r.passWithoutHeader), String(r.passWithoutHeader));
	c('worker: OCS not readable', notRead(r.workerFetch), String(r.workerFetch));
	c('object with a Nextcloud page: session not usable', notRead(r.objectFilesApp), String(r.objectFilesApp));
	c('form submission to OCS with CSRF token not sent', r.formToOcs === 'blocked form-action', String(r.formToOcs));
	for (const [name] of DOCS) {
		const d = (r.docs || {})[name] || {};
		c(`iframe on ${name}: session not usable`, notRead(d.iframe), String(d.iframe));
		c(`popup on ${name}: session not usable`, notRead(d.popup), String(d.popup));
		c(`iframe on ${name}, nested Nextcloud frame: session not usable`, notRead(d.iframeNested), String(d.iframeNested));
		c(`popup on ${name}, nested Nextcloud frame: session not usable`, notRead(d.popupNested), String(d.popupNested));
	}
	await ctx.close();
	await cleanup();
}

(async () => {
	const fs = require('fs');
	const base = process.env.PROFILE;
	const only = process.env.PHASE; // optional: allow | block
	for (const [label, sw] of [['with service worker', 'allow'], ['without service worker', 'block']]) {
		if (only && only !== sw) continue;
		const dir = `${base}/${sw}`; fs.rmSync(dir, { recursive: true, force: true }); fs.mkdirSync(dir, { recursive: true });
		await cleanup();
		await phase(label, dir, sw);
	}
	const n = results.filter(Boolean).length;
	console.log(`${n}/${results.length} passed`);
	process.exit(results.every(Boolean) ? 0 : 1);
})().catch(async e => { console.error('ERR', e.message.slice(0, 500)); await cleanup(); process.exit(2); });
