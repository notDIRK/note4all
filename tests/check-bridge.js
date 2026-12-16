// Unit check of bridge.js (no browser, no network): where do the web app's WebDAV requests go?
// Rule: requests to the user's sync folder (and below), with the methods Joplin's WebDAV sync uses, go to the
// app's sync passthrough (same path below the folder) with the header "X-Note4ALL: 1" and without Basic auth;
// every other WebDAV request is refused; requests outside WebDAV pass through untouched.
// Usage: node tests/check-bridge.js
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const results = [];
const check = (name, ok, info = '') => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${info ? ' — ' + info : ''}`); };
const ORIGIN = 'https://cloud.example.org';
const PASS = `${ORIGIN}/index.php/apps/note4all/dav/`;
const cfg = {
	user: 'alice', davRoot: `${ORIGIN}/remote.php/dav/`, davUrl: `${ORIGIN}/remote.php/dav/files/alice/Joplin`, passUrl: PASS,
};

// A minimal window: the bridge replaces fetch and patches XMLHttpRequest; we record what reaches the network.
function load(framed = false, extra = {}, respHeaders = {}) {
	const sent = [];
	let metaRemoved = false;
	const meta = { content: JSON.stringify({ ...cfg, ...extra }), remove() { metaRemoved = true; } };
	const listeners = {}; const appended = []; let reloads = 0;
	// Service worker registrations of the origin: the web app's own and those of other apps.
	const regs = (extra.regs || []).map(scope => ({ scope, gone: false, unregister() { this.gone = true; return Promise.resolve(true); } }));
	// Markup set through innerHTML/outerHTML/insertAdjacentHTML is recorded (html): the browser would parse it into elements.
	const el = tag => {
		const e = { tagName: tag.toUpperCase(), style: {}, children: [], textContent: '', attrs: {}, html: [],
			setAttribute(n, v) { this.attrs[n] = v; }, appendChild(c) { this.children.push(c); return c; },
			addEventListener() {}, remove() { this.removed = true; }, showPopover() { this.shown = true; },
			insertAdjacentHTML(p, v) { this.html.push(v); },
			set innerHTML(v) { this.html.push(v); }, get innerHTML() { return ''; },
			set outerHTML(v) { this.html.push(v); }, get outerHTML() { return ''; } };
		// An iframe has its own (empty) document, as in the browser.
		if (e.tagName === 'IFRAME') e.contentDocument = { createElement: el, body: el('body'), documentElement: { scrollHeight: 30 } };
		return e;
	};
	class FakeXHR {
		open(method, url) { this.method = method; this.url = url; this.headers = {}; }
		setRequestHeader(n, v) { const k = n.toLowerCase(); this.headers[k] = k in this.headers ? this.headers[k] + ', ' + v : v; } // appends, as XHR does
		send() { sent.push({ via: 'xhr', method: this.method, url: this.url, app: this.headers['x-note4all'] || null, for: this.headers['x-note4all-user'] || null, auth: this.headers.authorization || null, type: this.headers['content-type'] || null }); }
	}
	const href = `${ORIGIN}/index.php/apps/note4all/web/`;
	// Like a browser: relative URLs resolve against the page.
	class PageRequest extends Request {
		constructor(input, init) { super(typeof input === 'string' || input instanceof URL ? new URL(String(input), href).href : input, init); }
	}
	// The tab's sessionStorage (the hand-over page leaves its mark there) and the way to the Nextcloud entry.
	const store = new Map(extra.mark ? [['n4a-fresh', '1']] : []);
	const replaced = [];
	const win = {
		location: { href, origin: ORIGIN, reload() { reloads++; }, replace(u) { replaced.push(u); } },
		sessionStorage: { getItem: k => (store.has(k) ? store.get(k) : null), setItem: (k, v) => store.set(k, String(v)), removeItem: k => store.delete(k) },
		setTimeout, clearTimeout, AbortController, addEventListener() {},
		document: {
			querySelector: s => (s === 'meta[name="nd-config"]' && !metaRemoved ? meta : null),
			createElement: el, body: null, readyState: 'loading',
			addEventListener(t, f) { (listeners[t] = listeners[t] || []).push(f); },
		},
		fetch: async (input, init) => {
			const r = input instanceof Request ? input : new PageRequest(input, init);
			const body = ['GET', 'HEAD'].includes(r.method) ? '' : await r.text();
			if (extra.offline) throw new TypeError('Failed to fetch');
			if (extra.down && r.method === 'HEAD') return new Response('', { status: extra.down });
			sent.push({ via: 'fetch', method: r.method, url: r.url, app: r.headers.get('x-note4all'), for: r.headers.get('x-note4all-user'), auth: r.headers.get('authorization'), type: r.headers.get('content-type'), body });
			return new Response('', { status: respHeaders.status || 207, headers: respHeaders.headers || {} });
		},
		XMLHttpRequest: FakeXHR, Request: PageRequest, Headers, Response, URL, JSON, Object, String, Promise,
		navigator: { serviceWorker: { getRegistrations: () => Promise.resolve(regs) } },
	};
	win.window = win;
	win.top = framed ? {} : win;
	vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../app/note4all/bridge/bridge.js'), 'utf8'), win);
	// The page body appears later (the bridge runs in the head).
	const ready = () => { win.document.body = el('body'); win.document.body.appendChild = c => { appended.push(c); return c; }; (listeners.DOMContentLoaded || []).forEach(f => f()); };
	return { win, sent, metaRemoved: () => metaRemoved, ready, appended, reloads: () => reloads, regs, replaced, store };
}

const folder = '/remote.php/dav/files/alice/Joplin';
// Allowed: the folder itself and everything below it, with Joplin's sync methods -> passthrough URL.
const allowed = [
	['PROPFIND', `${folder}/`, PASS], ['PROPFIND', `${ORIGIN}${folder}`, PASS], ['GET', `${folder}/info.json`, `${PASS}info.json`],
	['PUT', `${folder}/0123456789abcdef0123456789abcdef.md`, `${PASS}0123456789abcdef0123456789abcdef.md`],
	['DELETE', `${folder}/locks/sync_desktop_x.json`, `${PASS}locks/sync_desktop_x.json`],
	['MKCOL', `${folder}/.resource/`, `${PASS}.resource/`], ['HEAD', `${folder}/info.json`, `${PASS}info.json`],
];
// Refused: outside the folder (also hidden by ../, encodings or a name prefix), other DAV roots, and other methods.
const refused = [
	['PROPFIND', '/remote.php/dav/files/alice/', 'user root'],
	['PROPFIND', `${folder}/../`, '../'],
	['PROPFIND', `${folder}/%2e%2e/Documents/`, '%2e%2e'],
	['PROPFIND', `${folder}%2F..%2FDocuments/`, '%2F'],
	['PROPFIND', `${folder}/..%2FDocuments/`, '..%2F'],
	['PROPFIND', `${folder}/..%5CDocuments/`, '..%5C'],
	['MKCOL', '/remote.php/dav/files/alice/Joplin-evil/', 'same-prefix sibling'],
	['PROPFIND', '/remote.php/dav/files/bob/Joplin/', 'other user'],
	['PROPFIND', '/remote.php/dav/calendars/alice/', 'calendars'],
	['GET', '/remote.php/dav/', 'DAV root'],
	['COPY', `${folder}/info.json`, 'COPY'],
	['MOVE', `${folder}/info.json`, 'MOVE'],
	['PROPPATCH', `${folder}/info.json`, 'PROPPATCH'],
	['LOCK', `${folder}/info.json`, 'LOCK'],
	['POST', `${folder}/info.json`, 'POST'],
];

(async () => {
	// fetch
	for (const [method, url, want] of allowed) {
		const { win, sent } = load();
		const res = await win.fetch(url, { method, headers: { Authorization: 'Basic eDp5' } }).catch(e => e);
		const s = sent[0] || {};
		check(`fetch ${method} ${url.replace(ORIGIN, '')} -> passthrough, app header, no Basic auth`,
			res instanceof Response && s.url === want && s.method === method && s.app === '1' && s.auth === null, JSON.stringify(s));
	}
	{
		const { win, sent } = load();
		await win.fetch(`${folder}/x.md`, { method: 'PUT', body: 'note body' });
		check('fetch PUT keeps the body', sent[0] && sent[0].body === 'note body', JSON.stringify(sent[0]));
	}
	// Uploads go as raw bytes: the passthrough takes only application/octet-stream (other bodies Nextcloud would parse).
	for (const type of [null, 'text/plain', 'application/json', 'application/x-www-form-urlencoded']) {
		const { win, sent } = load();
		await win.fetch(`${folder}/x.md`, { method: 'PUT', body: 'a=1', headers: type ? { 'Content-Type': type } : {} });
		check(`fetch PUT (${type || 'no type'}) sent as application/octet-stream`, sent[0] && sent[0].type === 'application/octet-stream' && sent[0].body === 'a=1', JSON.stringify(sent[0]));
		const x = new win.XMLHttpRequest(); x.open('PUT', `${folder}/y.md`); if (type) x.setRequestHeader('Content-Type', type); x.send('a=1');
		check(`xhr PUT (${type || 'no type'}) sent as application/octet-stream`, sent[1] && sent[1].type === 'application/octet-stream', JSON.stringify(sent[1]));
	}
	for (const [method, url, why] of refused) {
		const { win, sent } = load();
		const res = await win.fetch(url, { method }).then(() => 'sent', e => 'refused ' + e.name);
		check(`fetch ${why} refused, nothing sent`, res === 'refused TypeError' && sent.length === 0, `${res}, sent ${sent.length}`);
	}
	{
		const { win, sent } = load();
		await win.fetch('./manifest.json');
		check('fetch outside WebDAV passes through untouched', sent.length === 1 && sent[0].app === null && sent[0].url.endsWith('/web/manifest.json'), JSON.stringify(sent[0]));
	}
	{
		const { win, sent } = load();
		await win.fetch(new win.Request(`${ORIGIN}${folder}/info.json`, { method: 'GET' }));
		check('fetch with a Request object inside the folder -> passthrough', sent[0] && sent[0].url === `${PASS}info.json` && sent[0].app === '1');
		const r2 = await win.fetch(new win.Request(`${ORIGIN}/ocs/v2.php/cloud/user`)).then(() => 'sent', e => 'refused');
		check('fetch with a Request object to OCS: passes through untouched (the page policy blocks it)', r2 === 'sent' && sent[1].app === null);
	}
	// XMLHttpRequest
	for (const [method, url, want] of allowed.slice(0, 3)) {
		const { win, sent } = load();
		const x = new win.XMLHttpRequest(); x.open(method, url); x.setRequestHeader('Authorization', 'Basic eDp5'); x.send();
		check(`xhr ${method} ${url.replace(ORIGIN, '')} -> passthrough, app header, no Basic auth`, sent[0] && sent[0].url === want && sent[0].app === '1' && sent[0].auth === null, JSON.stringify(sent[0]));
	}
	for (const [method, url, why] of refused) {
		const { win, sent } = load();
		let res = 'sent';
		try { const x = new win.XMLHttpRequest(); x.open(method, url); x.send(); } catch (e) { res = 'refused ' + e.name; }
		check(`xhr ${why} refused, nothing sent`, res === 'refused TypeError' && sent.length === 0, `${res}, sent ${sent.length}`);
	}
	// Nothing secret in the page.
	{
		const { win, metaRemoved } = load();
		check('config tag removed from the page after reading', metaRemoved() && win.document.querySelector('meta[name="nd-config"]') === null);
		check('window.ndConfig = user and sync URL only', win.ndConfig && Object.keys(win.ndConfig).sort().join() === 'davUrl,user' && win.ndConfig.davUrl === cfg.davUrl);
	}
	// Only the app's own top window takes the config: a page that loads the bridge in a frame (an injected same-origin
	// frame reusing the app's scripts) gets no ndConfig and no rerouting.
	{
		const { win, sent } = load(true);
		let res = 'sent';
		try { await win.fetch(`${ORIGIN}/remote.php/dav/files/alice/Joplin/x.md`, { method: 'PUT', body: 'x' }); } catch (e) { res = 'refused'; }
		check('in a frame: no config, requests not rerouted to the passthrough', !win.ndConfig && res === 'sent' && sent.length === 1 && !sent[0].url.startsWith(PASS), `${res} ${sent.map(x => x.url).join()}`);
	}
	// Shared origin (admin opt-in, D-b89): a visible warning in the app; not without the flag.
	{
		const { ready, appended } = load(false, { shared: true }); ready();
		const bar = appended[0] || { style: {}, attrs: {} };
		const text = String(bar.attrs.title || '');
		check('shared origin: warning shown in the app', appended.length === 1 && /Nextcloud address/i.test(text) && /less isolat|weaker/i.test(text), text.slice(0, 120));
		// Page CSS (a plugin's) must not hide or cover it: its own frame (no page CSS inside, no pseudo-elements on it),
		// in the top layer (above everything the page can put there with CSS), every property locked inline
		// (all: initial !important beats any stylesheet). It lets clicks through to the app below it.
		const css = String(bar.style.cssText || '');
		check('shared origin: warning in its own frame, top layer, styles locked, clicks pass through',
			bar.tagName === 'IFRAME' && bar.attrs.popover === 'manual' && bar.shown === true && /^all:\s*initial\s*!important/.test(css)
			&& /pointer-events:\s*none\s*!important/.test(css) && /display:\s*block\s*!important/.test(css), css.slice(0, 80));
		const two = load(false, {}); two.ready();
		check('own address: no warning', two.appended.length === 0, String(two.appended.length));
		// The server translates the warning into the user's language and passes it in the config; the bridge shows
		// that text (English stays the fallback for a config without it).
		const de = 'Note4ALL läuft auf der Nextcloud-Adresse selbst.';
		const loc = load(false, { shared: true, warning: de }); loc.ready();
		const ltext = String((loc.appended[0] || { attrs: {} }).attrs.title || '');
		check('shared origin: warning in the language the server passes', ltext === de, ltext.slice(0, 80));
		// The text from the server is shown as text: markup in it creates no element.
		const evil = 'Note4ALL <img src=x onerror="alert(1)"> warning';
		const ev = load(false, { shared: true, warning: evil }); ev.ready();
		const fb = ((ev.appended[0] || {}).contentDocument || {}).body || { children: [], html: [] };
		const all = [fb, ...fb.children];
		check('shared origin: warning text with markup stays text (no element from it)',
			fb.children.length === 1 && fb.children[0].textContent === evil && all.every(e => e.html.length === 0) && fb.children[0].children.length === 0,
			JSON.stringify(all.map(e => [e.tagName, e.textContent, e.html])).slice(0, 160));
		const bad = load(false, { shared: true, warning: 42 }); bad.ready();
		check('shared origin: no text from the server -> English warning', /weaker/i.test(String((bad.appended[0] || { attrs: {} }).attrs.title || '')));
	}
	// The passthrough refuses (token ended, Nextcloud login on the notes address): the bridge reloads the page once,
	// so the server's notice replaces the app.
	for (const why of ['token', 'nextcloud-session']) {
		const { win, reloads } = load(false, {}, { status: why === 'token' ? 401 : 403, headers: { 'X-Note4ALL-Refused': why } });
		await win.fetch(`${folder}/info.json`).catch(() => {});
		await win.fetch(`${folder}/info.json`).catch(() => {});
		check(`passthrough refused (${why}): page reloaded once`, reloads() === 1, String(reloads()));
	}
	{
		const { win, reloads } = load(false, {}, { status: 404 });
		await win.fetch(`${folder}/missing.md`).catch(() => {});
		check('ordinary error (404): no reload', reloads() === 0, String(reloads()));
	}
	// Notes address: the origin belongs to the web app alone; the bridge unregisters every service worker that is
	// not the web app's own. On the shared origin they belong to Nextcloud and stay.
	{
		const web = `${ORIGIN}/index.php/apps/note4all/web/`;
		const { regs } = load(false, { regs: [`${ORIGIN}/`, web, `${ORIGIN}/apps/other/`] });
		await new Promise(r => setTimeout(r, 10));
		check('notes address: other service workers unregistered, the own one kept', regs[0].gone && !regs[1].gone && regs[2].gone, regs.map(r => r.gone).join());
		const sh = load(false, { shared: true, regs: [`${ORIGIN}/`, web] });
		await new Promise(r => setTimeout(r, 10));
		check('shared origin: Nextcloud\'s service workers left alone', !sh.regs[0].gone && !sh.regs[1].gone, sh.regs.map(r => r.gone).join());
	}
	// The app sends the account it was started for (the passthrough refuses another account's login cookie).
	{
		const { win, sent } = load();
		await win.fetch(`${folder}/info.json`);
		const x = new win.XMLHttpRequest(); x.open('GET', `${folder}/info.json`); x.send();
		check('passthrough requests name the app\'s account (fetch and xhr)', sent[0] && sent[0].for === 'alice' && sent[1] && sent[1].for === 'alice', JSON.stringify(sent.map(r => r.for)));
	}
	// Notes address: an online start without the hand-over's mark goes to the Nextcloud entry (the hand-over sets the
	// login cookie again); sync waits and is never sent from that page. With the mark (taken once): normal start.
	// Offline: the app starts from its cache.
	const entry = 'https://cloud.example.org/index.php/apps/note4all/';
	const tick = () => new Promise(r => setTimeout(r, 20));
	{
		const { win, sent, replaced } = load(false, { entry });
		win.fetch(`${folder}/info.json`).catch(() => {});
		const x = new win.XMLHttpRequest(); x.open('GET', `${folder}/info.json`); x.send();
		await tick();
		check('notes address, online start without the hand-over: to the Nextcloud entry, no sync sent',
			replaced.length >= 1 && replaced.every(u => u === entry) && sent.every(r => r.method === 'HEAD' && r.for === null), JSON.stringify({ replaced, sent: sent.map(r => r.method + ' ' + r.url) }));
	}
	{
		const { win, sent, replaced, store } = load(false, { entry, mark: true });
		await win.fetch(`${folder}/info.json`);
		check('notes address, start from the hand-over: no detour, mark taken, sync sent',
			replaced.length === 0 && !store.has('n4a-fresh') && sent.length === 1 && sent[0].url === `${PASS}info.json`, JSON.stringify({ replaced, sent: sent.map(r => r.url) }));
	}
	{
		const { win, replaced } = load(false, { entry, offline: true });
		const r = await win.fetch(`${folder}/info.json`).then(() => 'answered', e => 'failed ' + e.name);
		await tick();
		check('notes address, offline start: the app starts from its cache (no detour), sync fails as offline', replaced.length === 0 && r === 'failed TypeError', `${r} ${JSON.stringify(replaced)}`);
	}
	// Nextcloud down behind its proxy or in maintenance (502/503/504): not "online", no detour to the entry.
	for (const down of [502, 503, 504]) {
		const { replaced } = load(false, { entry, down });
		await tick();
		check(`notes address, server answers ${down}: treated as offline (no detour)`, replaced.length === 0, JSON.stringify(replaced));
	}
	{
		const { win, sent, replaced } = load(false, { entry: undefined, shared: true });
		await win.fetch(`${folder}/info.json`);
		check('shared origin: no hand-over detour', replaced.length === 0 && sent.length === 1, JSON.stringify(replaced));
	}
	const n = results.filter(Boolean).length;
	console.log(`${n}/${results.length} passed`);
	process.exit(results.every(Boolean) ? 0 : 1);
})().catch(e => { console.error('ERR', e.stack); process.exit(2); });
