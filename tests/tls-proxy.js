// Local TLS proxy for the https checks (run-https.sh): https on 127.0.0.1:<listen> to the test container's http
// port, with X-Forwarded-Proto: https (the container trusts the proxy's address as trusted_proxies). Certificate:
// self-signed for *.n4a.test and *.n4a-other.test, made with openssl at start, in a temporary folder.
// Usage: node tests/tls-proxy.js <listen port> <container http port>   (prints "ready" when listening)
const https = require('https');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');
const [listen, target] = process.argv.slice(2).map(Number);
if (!listen || !target) { console.error('usage: tls-proxy.js <listen port> <target port>'); process.exit(2); }
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'n4a-tls-'));
const key = path.join(dir, 'key.pem'); const cert = path.join(dir, 'cert.pem');
execFileSync('openssl', ['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', key, '-out', cert, '-days', '2',
	'-subj', '/CN=n4a-test', '-addext', 'subjectAltName=DNS:*.n4a.test,DNS:*.n4a-other.test'], { stdio: 'ignore' });
const options = { key: fs.readFileSync(key), cert: fs.readFileSync(cert) };
fs.rmSync(dir, { recursive: true, force: true });
https.createServer(options, (req, res) => {
	const headers = { ...req.headers, 'x-forwarded-proto': 'https' };
	delete headers['x-forwarded-host']; delete headers['x-forwarded-for'];
	const up = http.request({ host: '127.0.0.1', port: target, method: req.method, path: req.url, headers }, r => {
		res.writeHead(r.statusCode, r.rawHeaders);
		r.pipe(res);
	});
	up.on('error', e => { res.writeHead(502); res.end(String(e.message)); });
	req.pipe(up);
}).listen(listen, '127.0.0.1', () => console.log('ready'));
