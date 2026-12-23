// Service worker update check: a page that runs under the web app's service worker (controlled, cross-origin
// isolated) must not reload when a new service worker is found ("updatefound"); after an app update that reload
// came while the app was starting or syncing and hung (update test, 0.1.2 -> 0.1.3). The script under test is the
// service worker script the app serves (with the app's guard line); a local server serves it on a page of its own
// and changes its bytes on every request, so registration.update() finds a new worker.
// Checks: the page is controlled and isolated, the new worker is found, the page did not navigate, its state is
// still there. Positive control: the first load without a controlling worker still reloads (Joplin's own code).
// PROBE=no-guard (calibration): drops the guard line; the check must then fail (the page reloads).
// Usage: PW=<path to playwright-core> CHROME=<chrome binary> NC=http://127.0.0.1:8183 NC_USER=.. NC_PASS=.. \
//        [PROBE=no-guard] node tests/check-sw-update.js
// The password comes from the environment and is never printed.
const http = require('http');
const { chromium } = require(process.env.PW);
const NC = process.env.NC;
const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };
const sleep = ms => new Promise(r => setTimeout(r, ms));

(async () => {
	const auth = 'Basic ' + Buffer.from(`${process.env.NC_USER}:${process.env.NC_PASS}`).toString('base64');
	const res = await fetch(`${NC}/index.php/apps/note4all/web/serviceWorker.bundle.js`, { headers: { Authorization: auth } });
	let sw = await res.text();
	check('app serves the service worker script', res.status === 200 && sw.includes('updatefound'), `HTTP ${res.status}`);
	const lines = sw.split('\n');
	const guard = lines.findIndex(l => l.startsWith('if (typeof window') && l.includes("type === 'updatefound'"));
	check('service worker script carries the guard line', guard >= 0);
	if (process.env.PROBE === 'no-guard' && guard >= 0) { lines.splice(guard, 1); sw = lines.join('\n'); }
	let served = 0, local;
	const page = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>sw update</title>'
		+ '<script src="./serviceWorker.bundle.js"></script></head><body>sw update</body></html>';
	const server = http.createServer((req, rsp) => {
		const path = req.url.split('?')[0];
		if (path === '/') { rsp.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' }); return rsp.end(page); }
		if (path === '/serviceWorker.bundle.js') {
			served++;
			rsp.writeHead(200, { 'Content-Type': 'text/javascript; charset=utf-8', 'Cache-Control': 'no-store' });
			return rsp.end(`${local}\n// version ${served}\n`);
		}
		rsp.writeHead(404); rsp.end();
	});
	await new Promise(r => server.listen(0, '127.0.0.1', r));
	const origin = `http://127.0.0.1:${server.address().port}`;
	// The app's policy (first line) names the app's own addresses (worker-src etc.): moved to this page's origin.
	const own = l => l.split(`${NC}/index.php/apps/note4all/web/`).join(`${origin}/`).split(`${NC}/apps/note4all/web/`).join(`${origin}/`).split(NC).join(origin);
	local = sw.split('\n').map((l, i) => i < 3 ? own(l) : l).join('\n');
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	try {
		const ctx = await browser.newContext();
		const p = await ctx.newPage();
		let navigations = 0;
		const cdp = await ctx.newCDPSession(p);
		await cdp.send('ServiceWorker.enable');
		cdp.on('ServiceWorker.workerErrorReported', e => console.log('worker error: ' + e.errorMessage.errorMessage + ' ' + e.errorMessage.sourceURL + ':' + e.errorMessage.lineNumber));
		p.on('framenavigated', f => { if (f === p.mainFrame()) navigations++; });
		await p.goto(origin + '/');
		await p.waitForFunction(() => navigator.serviceWorker.controller && window.crossOriginIsolated, null, { timeout: 30000 }).catch(() => {});
		await sleep(1500);
		const ready = await p.evaluate(() => !!navigator.serviceWorker.controller && window.crossOriginIsolated);
		check('page runs controlled and cross-origin isolated', ready);
		check('positive control: the first load reloaded once to get controlled', navigations >= 2, `${navigations} navigations`);
		const before = navigations;
		await p.evaluate(async () => {
			window.n4aMark = 'still here';
			const reg = await navigator.serviceWorker.getRegistration();
			reg.onupdatefound = () => { window.n4aFound = true; }; // property handler: not the guarded addEventListener
			for (let i = 0; i < 20 && (reg.installing || reg.waiting || reg.active?.state !== 'activated'); i++) await new Promise(r => setTimeout(r, 250));
			let error;
			for (let i = 0; i < 5; i++) {
				try { await reg.update(); return; } catch (e) { error = e; await new Promise(r => setTimeout(r, 1000)); }
			}
			throw error;
		});
		await sleep(5000);
		const after = await Promise.race([p.evaluate(() => ({ mark: window.n4aMark, found: window.n4aFound === true,
			reloaded: sessionStorage.getItem('coiReloadedBySelf') })).catch(e => ({ error: String(e) })),
		sleep(15000).then(() => ({ error: 'the page does not answer (stuck in its reload)' }))]);
		const foundSeen = after.found === true || after.reloaded === 'updatefound';
		check('a new service worker was found', foundSeen, JSON.stringify(after));
		check('the page did not reload for it', navigations === before && after.mark === 'still here',
			`${navigations - before} navigations after update()`);
	} finally {
		await Promise.race([browser.close(), sleep(5000)]); // a page stuck in its reload can keep close() waiting
		server.close();
	}
	const failed = results.filter(r => !r).length;
	console.log(`${results.length - failed}/${results.length} passed`);
	process.exit(failed ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e.message); process.exit(1); });
