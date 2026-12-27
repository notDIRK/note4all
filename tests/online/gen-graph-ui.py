#!/usr/bin/env python3
"""Synthetic sync target for the network view in a browser (0.6 B36, tests/online/check-graph-browser.sh):
"Work" (Multitool colour blue) > "Projects" > "2026" with a centre note "Kickoff" and its links, "Work" > "Meetings";
"Private" (green) with a note two link steps away; titles that look like HTML/SVG (must show as text); "Mass" with
1300 linked notes (layout time). Usage: gen-graph-ui.py DIR MANIFEST
"""
import importlib.util, json, os, sys

_spec = importlib.util.spec_from_file_location('gg', os.path.join(os.path.dirname(os.path.abspath(__file__)), 'gen-graph.py'))
gg = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(gg)
hid, note, folder = gg.hid, gg.note, gg.folder

XSS = ['<img src=x onerror="window.__xss=1">', '</text><script>window.__xss=2</script>', '"><svg onload=window.__xss=3>']


def mt(color):
    return json.dumps({'io.github.notdirk.notebook-multitool': {'m': {'v': {'c': color}, 't': 1}}})


def gen(out, manifest):
    os.makedirs(out, exist_ok=True)
    w = lambda i, s: open(f'{out}/{i}.md', 'w', encoding='utf-8').write(s)
    m = {k: hid('ui-' + k) for k in ['W', 'P', 'Y', 'M', 'Pr', 'Mass', 'k', 'n2', 'n3', 'n4', 'n5', 'm1', 'm2', 'p1', 'p2', 'x0', 'x1', 'x2']}
    w(m['W'], folder(m['W'], 'Work', '', mt('blue')))
    w(m['P'], folder(m['P'], 'Projects', m['W']))
    w(m['Y'], folder(m['Y'], '2026', m['P']))
    w(m['M'], folder(m['M'], 'Meetings', m['W']))
    w(m['Pr'], folder(m['Pr'], 'Private', '', mt('green')))
    w(m['Mass'], folder(m['Mass'], 'Mass'))
    L = lambda *ks: ' '.join(f'[l](:/{m[k]})' for k in ks)
    w(m['k'], note(m['k'], 'Kickoff', 'Goals ' + L('n2', 'n3', 'n4', 'x0', 'x1', 'x2'), m['Y'], t='2026-12-20T10:05:00.000Z'))
    w(m['n2'], note(m['n2'], 'Requirements', 'text', m['Y']))
    w(m['n3'], note(m['n3'], 'Schedule', 'text', m['Y']))
    w(m['n4'], note(m['n4'], 'Risks', 'see ' + L('p1'), m['Y']))
    w(m['n5'], note(m['n5'], 'Minutes', 'about ' + L('k'), m['Y']))
    w(m['m1'], note(m['m1'], 'Jour fixe', 'text', m['M']))
    w(m['m2'], note(m['m2'], 'Retreat', L('m1'), m['M']))
    w(m['p1'], note(m['p1'], 'Hosting', 'text', m['Pr']))
    w(m['p2'], note(m['p2'], 'Holiday', 'text', m['Pr']))
    for i, t in enumerate(XSS):
        w(m[f'x{i}'], note(m[f'x{i}'], t, 'harmless', m['Y']))
    mass = [hid(f'ui-mass{i}') for i in range(1300)]
    for i, nid in enumerate(mass):
        links = ' '.join(f'[l](:/{mass[j % 1300]})' for j in (i * 7, i * 13 + 1, i + 1))
        w(nid, note(nid, f'Mass {i}', links, m['Mass']))
    open(f'{out}/info.json', 'w').write('{"version":3,"e2ee":{"value":false,"updatedTime":0}}')
    m['mass0'] = mass[0]
    m['xss'] = XSS
    # expectations: the centre's notes at depth 1 and 2 (either direction)
    m['d1'] = sorted([m[k] for k in ['k', 'n2', 'n3', 'n4', 'n5', 'x0', 'x1', 'x2']])
    m['d2'] = sorted(m['d1'] + [m['p1']])
    json.dump(m, open(manifest, 'w'))


if __name__ == '__main__':
    gen(sys.argv[1], sys.argv[2])
