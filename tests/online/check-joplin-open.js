// "Open in Joplin" end to end on the Joplin side: Joplin desktop (Linux, AppImage extracted) syncs the Joplin CLI
// fixtures from a filesystem sync target, another note is selected, then the online view's link
// joplin://x-callback-url/openNote?id=<id> is handed to Joplin the way the desktop does it for a link click
// (xdg-open starts the joplin binary with the URL; the running instance gets it). The selected note must change to
// that note. Local check (needs a display server: run under xvfb-run), not part of run.sh.
// env: PW (playwright-core dir), JOPLIN (path to squashfs-root/joplin), WORK (empty scratch dir)
// Usage: xvfb-run -a env PW=.. JOPLIN=.. WORK=.. node tests/online/check-joplin-open.js
const fs = require('fs');
const path = require('path');
const { spawn } = require('child_process');
const { chromium } = require(process.env.PW);
const JOPLIN = process.env.JOPLIN;
const WORK = process.env.WORK;
const NOTE = process.env.PROBE_ID || '1c1d26a1379141268dd9ec9591f07bab'; // "Echte Notiz Markdown" (fixtures/joplin-cli-3.7.4/plain); PROBE_ID = calibration: another id must fail
const PORT = 9339;
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; console.log((ok ? 'PASS ' : 'FAIL ') + name + (ok || !detail ? '' : ': ' + detail)); if (!ok) fails++; };
const sleep = ms => new Promise(r => setTimeout(r, ms));

(async () => {
	const target = path.join(WORK, 'target');
	const profile = path.join(WORK, 'profile');
	fs.mkdirSync(path.join(target, '.resource'), { recursive: true });
	fs.mkdirSync(profile, { recursive: true });
	const fx = path.join(__dirname, 'fixtures/joplin-cli-3.7.4/plain');
	for (const f of fs.readdirSync(fx)) fs.copyFileSync(path.join(fx, f), path.join(target, f));
	fs.writeFileSync(path.join(target, 'info.json'), JSON.stringify({ version: 3, e2ee: { value: false, updatedTime: 0 }, activeMasterKeyId: { value: '', updatedTime: 0 }, masterKeys: [], ppk: { value: null, updatedTime: 0 }, appMinVersion: '3.0.0' }));
	fs.writeFileSync(path.join(profile, 'settings.json'), JSON.stringify({ 'sync.target': 2, 'sync.2.path': target, 'sync.interval': 300, 'welcome.enabled': false, 'showTrayIcon': false }));
	const args = ['--no-sandbox', '--profile', profile];
	const app = spawn(JOPLIN, [...args, '--remote-debugging-port=' + PORT], { stdio: 'ignore', detached: true });
	let browser;
	try {
		for (let i = 0; i < 60 && !browser; i++) { await sleep(1000); browser = await chromium.connectOverCDP('http://127.0.0.1:' + PORT).catch(() => null); }
		check('Joplin desktop started', !!browser);
		const page = () => browser.contexts().flatMap(c => c.pages()).find(p => !p.url().startsWith('devtools'));
		let win;
		for (let i = 0; i < 60 && !(win = page()); i++) await sleep(1000);
		// Wait for the sync to bring the notes (Joplin syncs on start), then show all notes and select another one.
		let synced = false;
		for (let i = 0; i < 90 && !synced; i++) {
			await win.locator('.all-notes').first().click().catch(() => {});
			synced = await win.getByText('Echte Aufgabe', { exact: true }).count().catch(() => 0) > 0;
			if (!synced) await sleep(1000);
		}
		check('fixtures synced into Joplin desktop', synced);
		await win.getByText('Echte Aufgabe', { exact: true }).first().click();
		await sleep(1500);
		const title = () => win.evaluate(() => document.querySelector('.title-input')?.value ?? null);
		const before = await title();
		check('another note selected before', before !== null && before !== 'Echte Notiz Markdown', String(before));
		// What the desktop does with a clicked joplin: link: start the registered handler with the URL.
		const url = 'joplin://x-callback-url/openNote?id=' + NOTE;
		spawn(JOPLIN, [...args, url], { stdio: 'ignore' });
		let after = before;
		for (let i = 0; i < 30 && after !== 'Echte Notiz Markdown'; i++) { await sleep(1000); after = await title(); }
		check('the link opens exactly that note in Joplin desktop', after === 'Echte Notiz Markdown', String(after));
		const desktop = fs.readFileSync(path.join(path.dirname(JOPLIN), 'appimagekit-joplin.desktop'), 'utf8');
		check('the AppImage registers the joplin: scheme (MimeType x-scheme-handler/joplin)', /MimeType=.*x-scheme-handler\/joplin/.test(desktop));
	} catch (e) {
		check('no error', false, e.stack);
	} finally {
		if (browser) await browser.close().catch(() => {});
		try { process.kill(-app.pid, 'SIGTERM'); } catch (e) {}
	}
	console.log(`${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})();
