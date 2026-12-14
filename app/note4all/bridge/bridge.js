// notDIRK bridge: lets the web app sync with the Nextcloud it is served from, using the Nextcloud login.
// Nextcloud accepts cookie-authenticated WebDAV only with its CSRF token ("requesttoken" header), so every
// same-origin WebDAV request gets the token; the Basic-Auth header is dropped, the session is the login.
(() => {
	'use strict';
	const meta = document.querySelector('meta[name="nd-config"]');
	if (!meta) return;
	const cfg = JSON.parse(meta.content);
	window.ndConfig = Object.freeze({ user: cfg.user, davUrl: cfg.davUrl });
	let token = cfg.token;
	const davPath = new URL(cfg.davRoot, location.href).pathname;
	const isDav = url => {
		try {
			const u = new URL(url, location.href);
			return u.origin === location.origin && u.pathname.startsWith(davPath);
		} catch (e) { return false; }
	};

	const nativeFetch = window.fetch.bind(window);
	const refreshToken = async () => {
		const r = await nativeFetch(cfg.tokenUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
		if (r.ok) token = (await r.json()).token;
	};
	window.fetch = async (input, init) => {
		const url = input instanceof Request ? input.url : String(input);
		if (!isDav(url)) return nativeFetch(input, init);
		const base = new Request(input, init);
		const attempt = () => {
			const req = base.clone();
			const headers = new Headers(req.headers);
			headers.delete('Authorization');
			headers.set('requesttoken', token);
			return nativeFetch(new Request(req, { headers, credentials: 'same-origin' }));
		};
		let res = await attempt();
		if (res.status === 401) { await refreshToken(); res = await attempt(); }
		return res;
	};

	const open = XMLHttpRequest.prototype.open;
	const send = XMLHttpRequest.prototype.send;
	const setHeader = XMLHttpRequest.prototype.setRequestHeader;
	XMLHttpRequest.prototype.open = function (method, url, ...rest) {
		this.ndDav = isDav(url);
		return open.call(this, method, url, ...rest);
	};
	XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
		if (this.ndDav && String(name).toLowerCase() === 'authorization') return;
		return setHeader.call(this, name, value);
	};
	XMLHttpRequest.prototype.send = function (body) {
		if (this.ndDav) { this.withCredentials = true; setHeader.call(this, 'requesttoken', token); }
		return send.call(this, body);
	};
})();
