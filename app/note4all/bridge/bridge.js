// notDIRK bridge: lets the web app sync with the Nextcloud it is served from, using the Nextcloud login.
// The web app keeps Nextcloud's usual WebDAV URL of the sync folder as its sync target; the bridge sends those
// requests to the app's sync passthrough instead (same paths below the folder), which serves only that folder
// and only the methods Joplin's WebDAV sync uses. The page's Content Security Policy allows no other WebDAV, so
// this is also the only way. The passthrough wants the header "X-Note4ALL: 1" (its CSRF protection); the
// Basic-Auth header is dropped, the session is the login. Uploads go as raw bytes (application/octet-stream,
// the only type the passthrough takes). Any other WebDAV request is refused here already.
(() => {
	'use strict';
	// Only in the app's own top window (the app cannot be framed): a same-origin frame that loads the app's scripts
	// again (an injected page reusing them) gets no config and no access to the passthrough.
	if (window.top !== window) return;
	const meta = document.querySelector('meta[name="nd-config"]');
	if (!meta) return;
	const cfg = JSON.parse(meta.content);
	meta.remove();
	window.ndConfig = Object.freeze({ user: cfg.user, davUrl: cfg.davUrl });
	const davPath = new URL(cfg.davRoot, location.href).pathname;
	const folder = new URL(cfg.davUrl, location.href).pathname.replace(/\/+$/, '');
	const pass = new URL(cfg.passUrl, location.href).href.replace(/\/*$/, '/');
	const METHODS = ['GET', 'HEAD', 'PUT', 'DELETE', 'MKCOL', 'PROPFIND'];
	// null: not WebDAV, untouched. Otherwise the passthrough URL, or false (refused) for any other WebDAV
	// request. The URL parser resolves ../ and %2e%2e; encoded slashes or backslashes would hide a path.
	const route = (url, method) => {
		let u;
		try { u = new URL(url, location.href); } catch (e) { return null; }
		if (u.origin !== location.origin || !u.pathname.startsWith(davPath)) return null;
		const inFolder = (u.pathname === folder || u.pathname.startsWith(folder + '/')) && !/%2f|%5c/i.test(u.pathname);
		if (!inFolder || !METHODS.includes(String(method || 'GET').toUpperCase())) return false;
		return pass + u.pathname.slice(folder.length).replace(/^\/+/, '') + u.search;
	};
	const refused = () => new TypeError('Note4ALL: request outside the Joplin sync folder refused');
	const nativeFetch = window.fetch.bind(window);
	// Notes address: every online start goes through the hand-over from Nextcloud (it sets the login cookie again),
	// so a login cookie that a script planted (after pushing the real one out of the cookie jar) never outlives the
	// tab. The hand-over page leaves a mark for this tab, taken once. Without it: online -> to the Nextcloud entry;
	// offline -> the app starts from its cache, and its first sync request checks again. The sync waits until then.
	let fresh = true;
	if (cfg.shared !== true && typeof cfg.entry === 'string') {
		try { fresh = sessionStorage.getItem('n4a-fresh') === '1'; sessionStorage.removeItem('n4a-fresh'); } catch (e) { fresh = false; }
	}
	const reachable = () => {
		const ctl = new AbortController();
		const t = setTimeout(() => ctl.abort(), 5000);
		return nativeFetch(pass, { method: 'HEAD', cache: 'no-store', credentials: 'omit', signal: ctl.signal })
			// (502/503/504: Nextcloud down behind its proxy or in maintenance, as good as offline.)
			.then(r => ![502, 503, 504].includes(r.status), () => false).finally(() => clearTimeout(t));
	};
	// Resolves when sync may go on (fresh, or offline: the request then fails as offline requests do); never when the
	// page leaves for the hand-over.
	const ensure = () => fresh ? Promise.resolve() : reachable().then(on => {
		if (on) { location.replace(cfg.entry); return new Promise(() => {}); }
	});
	if (!fresh) ensure();
	// The passthrough refuses for a reason the app cannot fix (the notes address's token ended or was revoked, or a
	// Nextcloud login exists on the notes address): reload once, the server then shows its notice instead of the app.
	let reloading = false;
	const checkRefused = status => {
		if (!reloading && status) { reloading = true; location.reload(); }
	};

	// Notes address: the origin belongs to the web app alone. Service workers that are not the web app's own
	// (e.g. registered by other Nextcloud apps before the notes address was set up) are removed. The page's
	// policy (worker-src) keeps scripts from registering them again. On the shared origin they belong to
	// Nextcloud and stay.
	if (cfg.shared !== true && window.navigator && navigator.serviceWorker) {
		const own = new URL('./', location.href).href;
		navigator.serviceWorker.getRegistrations().then(regs => {
			for (const r of regs) if (!String(r.scope).startsWith(own)) r.unregister();
		}).catch(() => {});
	}

	// Shared origin (admin opt-in, no notes address): a warning in the app that the app's page CSS (e.g. a plugin's
	// chrome CSS) cannot hide or cover: its own frame (page CSS does not reach into it, and a frame has no pseudo-
	// elements), shown in the top layer (above anything the page can place with CSS), every property set inline with
	// !important (beats any stylesheet). Plugins' scripts run in their own frames and workers, not in this page. It
	// lets clicks through to the app below it, so it needs no close button (and has none: it stays).
	if (cfg.shared === true) {
		// The server passes the text in the user's language; English if it does not.
		const TEXT = typeof cfg.warning === 'string' && cfg.warning ? cfg.warning
			: 'Note4ALL runs on the Nextcloud address itself (set by your admin). Weaker isolation: ' +
			'a flaw in the notes app could reach your whole Nextcloud account. Ask your admin for a notes address.';
		const lock = height => 'all: initial !important; display: block !important; position: fixed !important; ' +
			'inset: auto 0 0 0 !important; width: 100% !important; height: ' + height + 'px !important; margin: 0 !important; ' +
			'padding: 0 !important; border: 0 !important; z-index: 2147483647 !important; pointer-events: none !important; ' +
			'background: #b45309 !important; opacity: 1 !important; visibility: visible !important; color-scheme: light !important; ' +
			'overflow: hidden !important; box-sizing: border-box !important';
		const show = () => {
			const frame = document.createElement('iframe');
			frame.setAttribute('id', 'n4a-shared-warning');
			frame.setAttribute('title', TEXT);
			frame.setAttribute('aria-live', 'polite');
			frame.setAttribute('popover', 'manual');
			frame.style.cssText = lock(34);
			document.body.appendChild(frame);
			try { if (frame.showPopover) frame.showPopover(); } catch (e) { /* no popover support: fixed, highest z-index */ }
			const doc = frame.contentDocument;
			if (!doc || !doc.body) return;
			const text = doc.createElement('div');
			text.textContent = TEXT;
			text.setAttribute('role', 'alert');
			doc.body.style.cssText = 'margin: 0; padding: 6px 12px; background: #b45309; color: #fff; font: 13px/1.4 system-ui, sans-serif';
			doc.body.appendChild(text);
			const fit = () => { frame.style.cssText = lock(Math.max(24, Math.ceil(doc.documentElement.scrollHeight))); };
			fit();
			window.addEventListener('resize', fit);
		};
		if (document.body) show(); else document.addEventListener('DOMContentLoaded', show);
	}

	window.fetch = async (input, init) => {
		const isReq = input instanceof Request;
		const url = isReq ? input.url : String(input);
		const method = (init && init.method) || (isReq ? input.method : 'GET');
		const target = route(url, method);
		if (target === null) return nativeFetch(input, init);
		if (target === false) throw refused();
		const req = new Request(input, init);
		const headers = new Headers(req.headers);
		headers.delete('Authorization');
		headers.set('X-Note4ALL', '1');
		headers.set('X-Note4ALL-User', cfg.user);
		if (req.method === 'PUT') headers.set('Content-Type', 'application/octet-stream');
		const body = ['GET', 'HEAD'].includes(req.method) ? undefined : await req.arrayBuffer();
		await ensure();
		const res = await nativeFetch(new Request(target, { method: req.method, headers, body, credentials: 'same-origin', signal: req.signal }));
		checkRefused(res.headers.get('X-Note4ALL-Refused'));
		return res;
	};

	const open = XMLHttpRequest.prototype.open;
	const send = XMLHttpRequest.prototype.send;
	const setHeader = XMLHttpRequest.prototype.setRequestHeader;
	XMLHttpRequest.prototype.open = function (method, url, ...rest) {
		const target = route(url, method);
		if (target === false) throw refused();
		this.ndDav = target !== null;
		this.ndPut = this.ndDav && String(method).toUpperCase() === 'PUT';
		return open.call(this, method, target === null ? url : target, ...rest);
	};
	XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
		const n = String(name).toLowerCase();
		if (this.ndDav && (n === 'authorization' || (this.ndPut && n === 'content-type'))) return;
		return setHeader.call(this, name, value);
	};
	XMLHttpRequest.prototype.send = function (body) {
		if (this.ndDav) {
			this.withCredentials = true;
			setHeader.call(this, 'X-Note4ALL', '1');
			setHeader.call(this, 'X-Note4ALL-User', cfg.user);
			if (this.addEventListener) this.addEventListener('load', () => checkRefused(this.getResponseHeader('X-Note4ALL-Refused')));
		}
		if (this.ndPut) setHeader.call(this, 'Content-Type', 'application/octet-stream');
		if (this.ndDav && !fresh) { ensure().then(() => send.call(this, body)); return undefined; }
		return send.call(this, body);
	};
})();
