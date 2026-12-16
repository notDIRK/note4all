// Logic checks of the source patches 0002 and 0003 on extracts of the upstream and the patched TypeScript source,
// run with Node's type stripping (no install, no build). Called by tests/check-source-patches.sh:
//   node tests/check-source-patches.mjs <WelcomeUtils.ts> <patched buildStartupTasks.ts> <upstream file-api.ts>
//        <patched file-api.ts> <patched Synchronizer.ts> <temp dir>
// 0002: under Note4ALL (window.ndConfig) the welcome items are not created, outside they are (upstream unchanged);
//       existing items are never touched (the code path has no access to them, checked by the shell part).
// 0003: the basic delta returns exactly the same items, hasMore and context as upstream on every page (sync logic
//       unchanged); only the first page of a fresh listing carries n4aTotal, the number of items all pages return;
//       the progress total is fixed from the first page and never below the processed count.
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import assert from 'node:assert/strict';

const [wuFile, bstFile, faUp, faPatched, syPatched, tmp] = process.argv.slice(2);
let fails = 0;
const check = (name, fn) => {
	try { fn(); console.log(`PASS ${name}`); } catch (e) { fails++; console.log(`FAIL ${name}: ${e.message.split('\n')[0]}`); }
};
const cut = (text, re, what) => {
	const m = text.match(re);
	if (!m) throw new Error(`extract failed: ${what}`);
	return m[1];
};
let n = 0;
const load = async (code) => {
	const f = join(tmp, `extract-${process.pid}-${n++}.ts`);
	writeFileSync(f, code);
	return import(pathToFileURL(f).href);
};

// ---------- 0002
const bst = readFileSync(bstFile, 'utf8');
const wu = readFileSync(wuFile, 'utf8');
const task = cut(bst, /addTask\('buildStartupTasks\/no welcome notes under Note4ALL', (async \(\) => \{[\s\S]*?\n\t\})\);/, 'task of 0002');
const install = cut(wu, /\n\t(public static async install\([\s\S]*?\n\t\})\n/, 'WelcomeUtils.install');
const welcome = await load(`
export const run = async (win: unknown, initial: Record<string, unknown>) => {
	const store: Record<string, unknown> = { 'welcome.enabled': true, 'welcome.wasBuilt': false, ...initial };
	const Setting = { value: (k: string) => store[k], setValue: (k: string, v: unknown) => { store[k] = v; } };
	let created = 0;
	const dispatch = () => {};
	(globalThis as any).window = win;
	class WelcomeUtils {
		static async createWelcomeItems() { created++; return { defaultFolderId: 'welcome-folder' }; }
		static detectPlatform_() { return 'mobile'; }
		${install}
	}
	const task = ${task};
	await task();
	await WelcomeUtils.install('en_GB', dispatch);
	delete (globalThis as any).window;
	return { created, store };
};
`);
const nd = { ndConfig: { user: 'u', davUrl: 'https://example.invalid/remote.php/dav/files/u/Joplin' } };
for (const [what, win, initial, want] of [
	['Note4ALL, first start: no welcome items', nd, {}, 0],
	['Note4ALL, profile that already built them: none again', nd, { 'welcome.wasBuilt': true }, 0],
	['outside Note4ALL (no ndConfig): welcome items as upstream', {}, {}, 1],
	['no window object: welcome items as upstream', undefined, {}, 1],
]) {
	let r = null, err = null;
	try { r = await welcome.run(win, initial); } catch (e) { err = e; }
	check(`0002 ${what}`, () => { if (err) throw err; assert.equal(r.created, want); });
}
check('0002 Note4ALL: marked as built, so a later start without the switch does not add them either',
	() => welcome.run(nd, {}).then(r => assert.equal(r.store['welcome.wasBuilt'], true)));

// ---------- 0003: basic delta, upstream vs patched
const deltaCode = (src) => `
const BaseItem = {
	isSystemPath: (p: string) => /^[0-9a-f]{32}\\.md$/.test(p.split('/').pop() || ''),
	pathToId: (p: string) => (p.split('/').pop() || '').split('.')[0],
	systemPath: (id: string) => id + '.md',
};
class Logger { warn() {} info() {} }
const time = { unixMs: () => 1900000000000 };
let enhanced = false;
export const setEnhanced = (v: boolean) => { enhanced = v; };
const enableEnhancedBasicDeltaAlgorithm = () => enhanced;
const ArrayUtils = { binarySearch: (a: string[], v: string) => a.indexOf(v) };
class JoplinError extends Error { code: string; constructor(m: string, c: string) { super(m); this.code = c; } }
const sprintf = (...a: unknown[]) => a.join(' ');
${cut(src, /\n(interface BasicDeltaContext[\s\S]*?)\nexport \{ FileApi, basicDelta \};/, 'basicDelta')}
export { basicDelta };
`;
const up = await load(deltaCode(readFileSync(faUp, 'utf8')));
const pa = await load(deltaCode(readFileSync(faPatched, 'utf8')));
const sy = readFileSync(syPatched, 'utf8');
const inc = (await load(`${cut(sy, /\n(const n4aFetchingTotalIncrement = [\s\S]*?\n\};)\n/, 'n4aFetchingTotalIncrement')}
export { n4aFetchingTotalIncrement };`)).n4aFetchingTotalIncrement;
check('0003 Synchronizer reports the total through n4aFetchingTotalIncrement',
	() => assert.match(sy, /this\.logSyncOperation\('fetchingTotal', null, null, 'Fetching delta items from sync target', n4aFetchingTotalIncrement\(this\.progressReport_, .*n4aTotal, remotes\.length\)\);/));

const id = (i) => i.toString(16).padStart(32, '0');
// A sync target with `remote` items (id index -> updated_time), a dir and non-item files; a client that has synced
// `local` items (id index -> updated_time of its last sync of the item). Runs one delta over all pages like the
// Synchronizer and "downloads" what it gets (local metadata follows), returning every page.
const sync = async (impl, enhanced, remote, local, context) => {
	impl.setEnhanced(enhanced);
	const loc = new Map(local);
	const stats = () => [
		{ path: '.resource', isDir: true, updated_time: 1 }, { path: 'info.json', isDir: false, updated_time: 1 },
		...[...remote].map(([i, t]) => ({ path: `${id(i)}.md`, isDir: false, updated_time: t })),
	];
	const pages = [];
	for (let guard = 0; guard < 100; guard++) {
		const r = await impl.basicDelta('', () => stats(), {
			context,
			allItemIdsHandler: async () => [...loc.keys()].map(id),
			allItemMetadataHandler: async () => new Map([...loc].map(([i, t]) => [id(i), { updated_time: t }])),
			wipeOutFailSafe: false,
		});
		pages.push(JSON.parse(JSON.stringify(r)));
		for (const it of r.items) {
			const i = parseInt(it.path.split('.')[0], 16);
			if (it.isDeleted) loc.delete(i); else loc.set(i, it.updated_time);
		}
		if (!r.hasMore) break;
		context = r.context;
	}
	return pages;
};
const range = (a, b, t) => Array.from({ length: b - a }, (_, k) => [a + k, typeof t === 'function' ? t(a + k) : t]);
const remote = new Map([...range(1, 138, i => 1000 + i)]);
const scenarios = [
	// name, remote, local, context, expected fresh listing
	['first sync of 137 items', remote, [], null, true],
	['incremental: 20 changed, 17 new, 3 deleted on the target, 100 unchanged',
		new Map([...range(1, 101, i => 1000 + i), ...range(101, 121, i => 5000 + i), ...range(200, 217, i => 6000 + i)]),
		[...range(1, 101, i => 1000 + i), ...range(101, 121, i => 1000 + i), ...range(300, 303, 1000)],
		{ timestamp: 1100, filesAtTimestamp: [] }, true],
	['nothing changed', remote, [...remote], { timestamp: 1137, filesAtTimestamp: [`${id(137)}.md`] }, true],
];
for (const enhanced of [false, true]) {
	for (const [name, rem, loc, ctx, fresh] of scenarios) {
		const tag = `0003 ${enhanced ? 'enhanced' : 'basic'} delta, ${name}`;
		const a = await sync(up, enhanced, rem, loc, ctx && JSON.parse(JSON.stringify(ctx)));
		const b = await sync(pa, enhanced, rem, loc, ctx && JSON.parse(JSON.stringify(ctx)));
		const strip = (p) => { const { n4aTotal, ...rest } = p; return rest; };
		check(`${tag}: same items, hasMore and context as upstream on every page (${a.length} pages)`,
			() => assert.deepEqual(b.map(strip), a));
		const all = a.reduce((s, p) => s + p.items.length, 0);
		check(`${tag}: first page reports the total of all pages (${all})`,
			() => assert.equal(b[0].n4aTotal, fresh ? all : undefined));
		check(`${tag}: later pages report no total`, () => assert.ok(b.slice(1).every(p => !('n4aTotal' in p))));
		check(`${tag}: the total is not stored in the delta context`, () => assert.ok(b.every(p => !('n4aTotal' in (p.context || {})))));
		// Progress as the Synchronizer counts it: fetchingTotal per page, fetchingProcessed per item.
		const report = { errors: [] };
		const totals = [];
		for (const p of b) {
			report.fetchingTotal = (report.fetchingTotal || 0) + inc(report, p.n4aTotal, p.items.length);
			for (let k = 0; k < p.items.length; k++) {
				report.fetchingProcessed = (report.fetchingProcessed || 0) + 1;
				assert.ok(report.fetchingProcessed <= report.fetchingTotal, 'processed above total');
			}
			totals.push(report.fetchingTotal);
		}
		check(`${tag}: "Fetched items: x/y" has one fixed y from the first page (${totals.join(',')})`,
			() => assert.ok(totals.every(t => t === all)));
	}
}
// A listing resumed from an interrupted sync (statsCache in the stored context): no total, upstream's per-page sum.
{
	const first = await sync(pa, false, remote, [], null);
	const resumed = first[0].context;
	const b = await sync(pa, false, remote, range(1, 51, i => 1000 + i), resumed);
	check('0003 resumed listing: no total reported', () => assert.ok(b.every(p => !('n4aTotal' in p))));
	const report = { errors: [] }; const totals = []; let sum = 0;
	for (const p of b) {
		report.fetchingTotal = (report.fetchingTotal || 0) + inc(report, p.n4aTotal, p.items.length);
		report.fetchingProcessed = (report.fetchingProcessed || 0) + p.items.length;
		sum += p.items.length; totals.push(report.fetchingTotal === sum);
	}
	check('0003 resumed listing: total grows per page as upstream', () => assert.ok(totals.every(Boolean)));
}
// A total that turns out too small (target changed during the sync): y grows, x never passes it.
{
	const report = { errors: [] };
	report.fetchingTotal = inc(report, 60, 50);
	report.fetchingProcessed = 50;
	report.fetchingTotal += inc(report, undefined, 50);
	check('0003 too small total: raised to the processed count plus the page', () => assert.equal(report.fetchingTotal, 100));
}
process.exit(fails ? 1 : 0);
