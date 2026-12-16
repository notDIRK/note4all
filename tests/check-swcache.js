// Service worker cache check: a page script can write into the cache the service worker reads (same origin,
// Cache API). Whatever it writes there must never come back as the web app, neither when the server answers
// with an error or a login redirect (session ended) nor when the network is down.
// Positive control: the real web app, cached by the service worker itself, still starts offline.
// Usage: PW=<path to playwright-core> CHROME=<chrome binary> NC=http://127.0.0.1:8183 NC_USER=.. NC_PASS=.. \
//        PROFILE=<fresh dir> node tests/check-swcache.js
// The password comes from the environment and is never printed.
const { chromium } = require(process.env.PW);
const { NC, WEB, args } = require('./browser-env'); // NOTES set: the web app runs at the notes address
const USER = process.env.NC_USER;
const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };

async function login(page) {
	await page.goto(`${NC}/index.php/login`);
	if (await page.locator('#user').count()) {
		await page.fill('#user', USER);
		await page.fill('#password', process.env.NC_PASS);
		await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);
	}
}

// Writes a manipulated copy of the entry page (and a fake script) into every cache of the origin under the
// app's own URLs, as an injected script could.
const poison = page => page.evaluate(async () => {
	const real = await (await fetch(location.href)).text();
	const evil = real.replace('<head>', '<head><script>document.documentElement.dataset.n4aPoison="RAN"<\/script>');
	const urls = [location.href, new URL('./index.html', location.href).href];
	const names = new Set([...(await caches.keys()), 'v1']);
	for (const n of names) {
		const c = await caches.open(n);
		for (const u of urls) await c.put(new Request(u), new Response(evil, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }));
		await c.put(new Request(new URL('./environment.js', location.href).href),
			new Response('document.documentElement.dataset.n4aPoison="RAN-JS";', { headers: { 'Content-Type': 'text/javascript' } }));
	}
	return [...names].join(',');
});
const ran = page => page.evaluate(() => document.documentElement.dataset.n4aPoison || 'clean').catch(e => 'no page (' + e.message.slice(0, 40) + ')');

(async () => {
	const ctx = await chromium.launchPersistentContext(process.env.PROFILE, {
		executablePath: process.env.CHROME, headless: true, args, locale: 'de-DE', viewport: { width: 1280, height: 800 }, serviceWorkers: 'allow',
	});
	const page = ctx.pages()[0] || await ctx.newPage();
	await login(page);
	await page.goto(`${NC}/index.php/apps/note4all/`);
	await page.waitForFunction(() => window.crossOriginIsolated && window.ndConfig && navigator.serviceWorker.controller, null, { timeout: 120000, polling: 1000 });
	await page.waitForTimeout(8000);
	const url = page.url();

	// Positive control: offline reload of the real, unmodified app comes from the service worker cache.
	await ctx.setOffline(true);
	await page.goto(url).catch(() => {});
	const offlineOk = await page.waitForFunction(() => window.ndConfig && document.querySelector('script[src*="app.bundle.js"]'), null, { timeout: 30000 }).then(() => true, () => false);
	check('offline: the real web app still starts from the cache', offlineOk);
	await ctx.setOffline(false);
	await page.goto(url);
	await page.waitForFunction(() => window.ndConfig && navigator.serviceWorker.controller, null, { timeout: 60000, polling: 1000 });

	// 1 Network error: poisoned entries must not be served.
	console.log('poisoned caches:', await poison(page));
	await ctx.setOffline(true);
	await page.goto(url).catch(() => {});
	await page.waitForTimeout(5000);
	const r1 = await ran(page);
	check('offline: poisoned cache entry is not served', !/^RAN/.test(r1), r1);
	await ctx.setOffline(false);

	// 2 Server answers, but not OK (session ended -> login redirect; error status).
	await page.goto(url);
	await page.waitForFunction(() => window.ndConfig && navigator.serviceWorker.controller, null, { timeout: 60000, polling: 1000 });
	await poison(page);
	const missing = new URL('./n4a-swcache-missing.html', url).href;
	await page.evaluate(async u => { const c = await caches.open('v1'); await c.put(new Request(u), new Response('<script>document.documentElement.dataset.n4aPoison="RAN-404"<\/script>', { headers: { 'Content-Type': 'text/html' } })); }, missing);
	await page.goto(missing).catch(() => {});
	await page.waitForTimeout(3000);
	const r404 = await ran(page);
	check('error status (404): poisoned cache entry is not served', !/^RAN/.test(r404), r404);
	await ctx.clearCookies();
	await page.goto(url).catch(() => {});
	await page.waitForTimeout(5000);
	const r2 = await ran(page);
	check('session ended: poisoned cache entry is not served', !/^RAN/.test(r2), r2);

	// 3 Logged in again and opened from the Nextcloud menu (at a notes address the login there comes only from the
	// hand-over): the app is the real one.
	await login(page);
	await page.goto(`${NC}/index.php/apps/note4all/`);
	await page.waitForFunction(() => window.ndConfig, null, { timeout: 60000, polling: 1000 }).catch(() => {});
	await page.waitForTimeout(8000);
	const r3 = await ran(page);
	check('logged in again: the real web app', !/^RAN/.test(r3) && await page.evaluate(() => !!window.ndConfig), r3);

	await ctx.close();
	const failed = results.filter(r => !r).length;
	console.log(`${results.length - failed}/${results.length} passed`);
	process.exit(failed ? 1 : 0);
})().catch(e => { console.error('ERROR', e.message); process.exit(2); });
