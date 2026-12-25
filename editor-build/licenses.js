// Licence list of the editor bundle: every npm package that has code in editor.js (from esbuild's metafile),
// with version, licence, copyright lines and the full licence text of the package. Fails if a package has no
// licence file or a licence outside the allowlist (permissive licences compatible with AGPL-3.0-or-later).
// Usage: node licenses.js <metafile.json> <out.txt>
const fs = require('fs'), path = require('path');
const ALLOW = new Set(['MIT', 'ISC', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0', '0BSD', 'Unlicense', 'Python-2.0']);
const [meta, out] = process.argv.slice(2);
const inputs = Object.keys(JSON.parse(fs.readFileSync(meta, 'utf8')).inputs);
const pkgs = new Map();
for (const f of inputs) {
	const m = /^(?:.*\/)?node_modules\/((?:@[^/]+\/)?[^/]+)\//.exec(f);
	if (!m) continue;
	const dir = f.slice(0, m.index + m[0].length);
	pkgs.set(m[1], dir);
}
const errs = [];
const lines = ['Note4ALL online view, editor.js: third-party packages bundled into this file', '',
	'editor.js is built from editor-build/src (Note4ALL, AGPL-3.0-or-later, source in the repository',
	'https://github.com/notDIRK/note4all) and the npm packages below, at the versions of editor-build/package-lock.json.',
	'Build: editor-build/build.sh (reproducible). Each package keeps its own licence:', ''];
const body = [];
for (const name of [...pkgs.keys()].sort()) {
	const dir = path.join(__dirname, pkgs.get(name));
	const pj = JSON.parse(fs.readFileSync(path.join(dir, 'package.json'), 'utf8'));
	const lic = typeof pj.license === 'string' ? pj.license : (pj.license?.type || '');
	if (!ALLOW.has(lic)) errs.push(`${name}: licence "${lic}" not in the allowlist`);
	const lf = fs.readdirSync(dir).find(x => /^(licen[cs]e|copying)(-mit)?(\.(md|txt))?$/i.test(x));
	const text = lf ? fs.readFileSync(path.join(dir, lf), 'utf8').trim() : '';
	if (!text) errs.push(`${name}: no licence file`);
	const copy = [...new Set(text.split('\n').filter(l => /copyright\s*(\(c\)|©|\d{4})/i.test(l)).map(l => l.trim()))].slice(0, 4);
	const repo = typeof pj.repository === 'string' ? pj.repository : (pj.repository?.url || '');
	lines.push(`- ${name}@${pj.version} (${lic})${copy.length ? ' ' + copy.join('; ') : ''}`);
	body.push('='.repeat(78), `${name}@${pj.version}  ${lic}  ${repo.replace(/^git\+/, '')}`, '-'.repeat(78), text, '');
}
if (errs.length) { console.error(errs.join('\n')); process.exit(1); }
fs.writeFileSync(out, lines.join('\n') + '\n\n' + body.join('\n'));
console.log(`licences: ${pkgs.size} packages`);
