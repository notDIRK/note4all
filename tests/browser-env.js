// Addresses and browser options shared by the browser checks.
// NC: the Nextcloud address users log in at. NOTES (optional): the notes address of the web app; without it
// the checks expect the shared origin (admin opt-in). Test names below .test resolve to 127.0.0.1 inside the
// browser (no change to /etc/hosts); such http addresses count as secure contexts there, as https would in real use
// (service worker, cross-origin isolation). https test addresses go to tests/tls-proxy.js, whose certificate is
// self-signed: only then the browser ignores certificate errors.
const http = require('http');
const https = require('https');
const NC = process.env.NC || 'http://127.0.0.1:8183';
const NOTES = process.env.NOTES || '';
const urls = [NC, NOTES].filter(Boolean).map(u => new URL(u));
const args = ['--host-resolver-rules=MAP *.n4a.test 127.0.0.1, MAP *.n4a-other.test 127.0.0.1'];
const insecure = urls.filter(u => u.protocol === 'http:' && !['127.0.0.1', 'localhost'].includes(u.hostname)).map(u => u.origin);
if (insecure.length) args.push('--unsafely-treat-insecure-origin-as-secure=' + [...new Set(insecure)].join(','));
if (urls.some(u => u.protocol === 'https:')) args.push('--ignore-certificate-errors');
const APP = NOTES || NC;
/** Another host of the notes address's site (same registrable domain), for cookie checks. */
const sibling = u => { const x = new URL(u); x.hostname = 'other.' + x.hostname.split('.').slice(-2).join('.'); return x.origin; };
/**
 * A request from Node with exactly the given headers (Node's fetch cannot set Host): test names go to 127.0.0.1.
 * Resolves to { status, headers, body }.
 */
const raw = (url, method = 'GET', headers = {}) => new Promise((resolve, reject) => {
	const u = new URL(url);
	const lib = u.protocol === 'https:' ? https : http;
	lib.request({ host: '127.0.0.1', port: u.port || (u.protocol === 'https:' ? 443 : 80), path: u.pathname + u.search, method,
		servername: u.hostname, rejectUnauthorized: false, headers: { host: u.host, ...headers } }, r => {
		let body = ''; r.setEncoding('utf8'); r.on('data', d => { body += d; }); r.on('end', () => resolve({ status: r.statusCode, headers: r.headers, body }));
	}).on('error', reject).end();
});
/**
 * A throwaway account of the check's own in the test container (occ): a sync folder with nothing of earlier runs,
 * so what the web app shows does not depend on leftovers. Language de_DE (the checks match German strings), random
 * password (never printed); accounts with the same prefix left by an interrupted run go first; deleted on exit.
 * Sets NC_USER / NC_PASS of this process. Returns the user name.
 */
const ownAccount = (container, prefix) => {
	const { execFileSync } = require('child_process');
	const occ = (a, env = []) => execFileSync('docker', ['exec', '-u', 'www-data', ...env.flatMap(e => ['-e', e]), container, 'php', 'occ', ...a], { stdio: 'pipe' }).toString();
	for (const u of Object.keys(JSON.parse(occ(['user:list', '--output=json'])))) if (u.startsWith(prefix)) occ(['user:delete', u]);
	const user = `${prefix}${Date.now().toString(36)}`;
	process.env.NC_USER = user;
	process.env.NC_PASS = 'N4a-' + require('crypto').randomBytes(18).toString('base64url');
	occ(['user:add', '--password-from-env', user], ['OC_PASS=' + process.env.NC_PASS]);
	occ(['user:setting', user, 'core', 'lang', 'de_DE']);
	process.on('exit', () => { try { occ(['user:delete', user]); } catch (e) { /* best effort */ } });
	return user;
};
module.exports = {
	NC, NOTES, APP, args, raw, sibling, ownAccount,
	/** The web app's address (where the app's pages and its service worker live). */
	WEB: `${APP}/index.php/apps/note4all/web/`,
	/** Entry from the Nextcloud navigation (hands over to the notes address, if there is one). */
	ENTRY: `${NC}/index.php/apps/note4all/`,
	/** For requests from Node (WebDAV with Basic auth): test names below .test go to 127.0.0.1 directly. */
	local: u => { const x = new URL(u); if (x.hostname.endsWith('.test')) x.hostname = '127.0.0.1'; return x.href; },
};
