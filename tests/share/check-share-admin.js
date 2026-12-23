#!/usr/bin/env node
// Browser check of the admin settings of "share by link" (0.3) on Administration settings > Note4ALL, as the admin
// account of check-share.sh (German): the section and its fields, saving (message, values kept), "Delete all links"
// blocked by the browser without the confirmation, done with it (count 0); a POST of the logged-in session without
// Nextcloud's CSRF token is refused; no CSP error. Screenshots to SHOTS.
// env: PW (playwright-core dir), CHROME (binary), NC, CONTAINER, HELPER, USER_1, ADMIN_USER, ADMIN_PW, SHOTS
'use strict';
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require(process.env.PW);

const NC = process.env.NC, C = process.env.CONTAINER, OUT = process.env.SHOTS || '.';
const PAGE = NC + '/index.php/settings/admin/note4all';
let fails = 0, n = 0;
const check = (name, ok, detail = '') => { n++; console.log((ok ? 'PASS ' : 'FAIL ') + name + (ok || !detail ? '' : ': ' + detail)); if (!ok) fails++; };
const occ = (...a) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', 'occ', ...a]).toString().trim();
const helper = a => JSON.parse(execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', process.env.HELPER, JSON.stringify(a)]).toString().trim().split('\n').pop());
const cfg = k => { try { return occ('config:app:get', 'note4all', k); } catch (e) { return ''; } };
// Playwright's own click finds the settings page's elements "outside of the viewport" (scrolling container): a DOM click.
const press = (page, sel) => page.locator(sel).evaluate(e => e.click());
// Nextcloud's checkboxes (class checkbox) hide the input: click its label.
const setBox = async (page, id, on) => { if (await page.isChecked('#' + id) !== on) await press(page, `label[for="${id}"]`); };
// Nextcloud's welcome dialog of a new account (it opens late) is left out of the screenshots.
const NO_DIALOG = '.modal-mask, .modal-wrapper, .modal-container { display: none !important; }';
const KEYS = ['share_enabled', 'share_groups', 'share_default_days', 'share_max_days', 'share_password_required', 'share_folders', 'share_tags', 'share_max_per_user'];

(async () => {
	const before = Object.fromEntries(KEYS.map(k => [k, cfg(k)]));
	occ('user:setting', process.env.ADMIN_USER, 'core', 'lang', 'de');
	const browser = await chromium.launch({ executablePath: process.env.CHROME, headless: true });
	const ctx = await browser.newContext({ locale: 'de-DE', viewport: { width: 1400, height: 1000 } });
	const page = await ctx.newPage();
	const csp = [];
	page.on('console', m => { if (m.type() === 'error' && /Content Security Policy/.test(m.text())) csp.push(m.text()); });
	await page.goto(NC + '/index.php/login');
	await page.fill('#user', process.env.ADMIN_USER);
	await page.fill('#password', process.env.ADMIN_PW);
	await Promise.all([page.waitForURL(u => !u.toString().includes('/login'), { timeout: 30000 }), page.locator('button[type=submit]').first().click()]);

	for (let i = 0; i < 2; i++) helper({ op: 'create', uid: process.env.USER_1, kind: 'note', item: 'e'.repeat(31) + '1', days: 1 });
	await page.goto(PAGE);
	const sec = page.locator('#n4a-share');
	check('section "Teilen per Link" shown', await sec.locator('h3').innerText() === 'Teilen per Link');
	check('fields: switch, groups, days, password, notebooks, tags, number per user', await sec.locator('#n4a-share-enabled, #n4a-share-groups, #n4a-share-default, #n4a-share-max, #n4a-share-password, #n4a-share-folders, #n4a-share-tags, #n4a-share-peruser').count() === 8);
	const count = Number(await page.locator('#n4a-share-count').innerText());
	check('number of active links shown', count >= 2, String(count));
	await sec.screenshot({ path: path.join(OUT, 'admin-teilen.png'), style: NO_DIALOG });

	// Save: default 10, maximum 20, tags not allowed.
	await page.fill('#n4a-share-default', '10');
	await page.fill('#n4a-share-max', '20');
	await setBox(page, 'n4a-share-tags', false);
	await Promise.all([page.waitForURL(/n4a-share=saved/), press(page, '#n4a-share-save')]);
	check('saved: message "Gespeichert."', (await page.locator('#n4a-share-result').innerText()).trim() === 'Gespeichert.');
	check('saved: values shown again', await page.inputValue('#n4a-share-default') === '10' && await page.inputValue('#n4a-share-max') === '20' && !(await page.isChecked('#n4a-share-tags')));
	check('saved: config', cfg('share_default_days') === '10' && cfg('share_max_days') === '20' && cfg('share_tags') === 'no');

	// A POST of this session without the CSRF token: refused, nothing changed.
	const r = await page.request.post(NC + '/index.php/apps/note4all/settings/share', { form: { share_enabled: 'no', share_default_days: '5', share_max_days: '5', share_max_per_user: '1' }, maxRedirects: 0, failOnStatusCode: false });
	check('session POST without CSRF token: refused', ![200, 303].includes(r.status()) && cfg('share_max_days') === '20', String(r.status()));
	const r2 = await page.request.post(NC + '/index.php/apps/note4all/settings/share/delete', { form: { confirm: 'yes' }, maxRedirects: 0, failOnStatusCode: false });
	check('session delete all without CSRF token: refused', ![200, 303].includes(r2.status()) && helper({ op: 'count' }).ok >= 2, String(r2.status()));

	// Delete all: the browser does not send the form without the confirmation.
	await press(page, '#n4a-share-delete');
	await page.waitForTimeout(1000);
	check('delete all without confirmation: not sent', !page.url().includes('n4a-share=deleted') && helper({ op: 'count' }).ok >= 2, page.url());
	await setBox(page, 'n4a-share-confirm', true);
	await Promise.all([page.waitForURL(/n4a-share=deleted/), press(page, '#n4a-share-delete')]);
	check('delete all: message', (await page.locator('#n4a-share-result').innerText()).trim() === 'Alle geteilten Links wurden gelöscht.');
	check('delete all: count 0 and table empty', await page.locator('#n4a-share-count').innerText() === '0' && helper({ op: 'count' }).ok === 0);
	await page.locator('#n4a-share').screenshot({ path: path.join(OUT, 'admin-teilen-geloescht.png'), style: NO_DIALOG });
	check('no CSP error', csp.length === 0, csp.join(' | ').slice(0, 300));
	await browser.close();
	for (const [k, v] of Object.entries(before)) {
		if (v === '') occ('config:app:delete', 'note4all', k); else occ('config:app:set', 'note4all', k, '--value=' + v);
	}
	console.log(`share admin browser checks: ${n} checks, ${fails} failed`);
	process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
