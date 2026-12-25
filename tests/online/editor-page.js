// The built editor bundle (app/note4all/online/editor.js, editor.css) on a local page with the online view's strict
// policy (scripts and styles only from these files, images only from /res/, no inline script or style, no eval),
// for the checks that need no Nextcloud (check-editor-corpus.js, editor-edit.js). /res/<id> answers a small PNG.
const http = require('http'), fs = require('fs'), path = require('path'), zlib = require('zlib');
const ROOT = path.join(__dirname, '../..');
const FX = path.join(__dirname, 'fixtures/editor');
/** A 160x90 orange PNG. */
const PNG = (() => {
	const w = 160, h = 90, raw = Buffer.alloc((w * 3 + 1) * h);
	for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) raw.set([230, 120, 30], y * (w * 3 + 1) + 1 + x * 3);
	const t = []; for (let k = 0; k < 256; k++) { let c = k; for (let j = 0; j < 8; j++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; t[k] = c >>> 0; }
	const crc = b => { let c = 0xffffffff; for (const x of b) c = t[(c ^ x) & 255] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; };
	const chunk = (ty, d) => { const l = Buffer.alloc(4); l.writeUInt32BE(d.length); const td = Buffer.concat([Buffer.from(ty), d]); const c = Buffer.alloc(4); c.writeUInt32BE(crc(td)); return Buffer.concat([l, td, c]); };
	const ih = Buffer.alloc(13); ih.writeUInt32BE(w, 0); ih.writeUInt32BE(h, 4); ih[8] = 8; ih[9] = 2;
	return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', ih), chunk('IDAT', zlib.deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]);
})();
const files = { '/harness.html': [path.join(FX, 'harness.html'), 'text/html'], '/harness.js': [path.join(FX, 'harness.js'), 'text/javascript'],
	'/editor.js': [path.join(ROOT, 'app/note4all/online/editor.js'), 'text/javascript'], '/editor.css': [path.join(ROOT, 'app/note4all/online/editor.css'), 'text/css'] };
/** Starts the page server on a free port of 127.0.0.1: {base, server}. */
async function serve() {
	const server = http.createServer((q, r) => {
		const u = q.url.split('?')[0], o = `http://${q.headers.host}`;
		const csp = `default-src 'none'; script-src ${o}/harness.js ${o}/editor.js; style-src ${o}/editor.css; img-src ${o}/res/; form-action 'none'; base-uri 'none'; frame-ancestors 'none'`;
		if (/^\/res\/[0-9a-f]{32}$/.test(u)) { r.writeHead(200, { 'Content-Type': 'image/png' }); return r.end(PNG); }
		const f = files[u];
		if (!f) { r.writeHead(404); return r.end(); }
		r.writeHead(200, { 'Content-Type': f[1] + '; charset=utf-8', 'Content-Security-Policy': csp });
		r.end(fs.readFileSync(f[0]));
	});
	await new Promise(ok => server.listen(0, '127.0.0.1', ok));
	return { base: `http://127.0.0.1:${server.address().port}`, server };
}
module.exports = { serve, PNG };
