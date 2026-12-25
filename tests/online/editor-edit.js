// Edits a note's Markdown with the formatted editor (the built bundle, safe mode) as a user would, for
// check-joplin-sync.py: opens the text, checks that saving it unedited gives the same bytes, then appends text to
// the paragraph that starts with `find` and checks/unchecks the task number `task` (0-based; -1 = none).
// stdin: {"body": "...", "find": "...", "append": "...", "task": 0}  stdout: {"unedited": bool, "body": "...", "raw": n}
// env: PW (playwright-core), CHROME.
const { chromium } = require(process.env.PW);
const { serve } = require('./editor-page.js');
(async () => {
	const job = JSON.parse(require('fs').readFileSync(0, 'utf8'));
	const { base, server } = await serve();
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const page = await browser.newPage();
	await page.goto(base + '/harness.html');
	await page.waitForFunction(() => window.Note4ALLEditor, null, { timeout: 20000 });
	const out = await page.evaluate(async job => {
		const api = await Note4ALLEditor.mount(document.getElementById('host'), { body: job.body, L: {}, resUrl: id => '/res/' + id, onChange: () => {} });
		const r = { info: api.info, unedited: api.getBody() === job.body };
		const v = api.core.view;
		let pos = -1, k = 0;
		v.state.doc.descendants((n, p) => {
			if (pos < 0 && n.type.name === 'paragraph' && n.textContent.startsWith(job.find)) pos = p + 1 + n.content.size;
			if (n.type.name === 'list_item' && n.attrs.checked != null) { if (k === job.task) v.dispatch(v.state.tr.setNodeAttribute(p, 'checked', !n.attrs.checked)); k++; }
		});
		if (pos >= 0) v.dispatch(v.state.tr.insertText(job.append, pos));
		r.found = pos >= 0;
		r.body = api.getBody();
		return r;
	}, job);
	await browser.close(); server.close();
	process.stdout.write(JSON.stringify(out));
})().catch(e => { console.error(e); process.exit(2); });
