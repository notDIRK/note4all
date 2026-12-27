#!/usr/bin/env python3
"""HTTP checks of the network view's endpoint GET /online/api/graph (0.6 B36): login, own header, same origin,
parameters, nothing the lists leave out, never a body, limits, and the server time with ~1300 notes.
Usage: check-graph.py NC_URL ENVFILE MANIFEST (ENVFILE: NC_USER/NC_PASS of a throwaway user; never printed)."""
import base64, json, sys, time, urllib.error, urllib.request

NC, ENV, MAN = sys.argv[1].rstrip('/'), sys.argv[2], sys.argv[3]
env = dict(l.split('=', 1) for l in open(ENV).read().split() if '=' in l)
AUTH = 'Basic ' + base64.b64encode(f"{env['NC_USER']}:{env['NC_PASS']}".encode()).decode()
m = json.load(open(MAN))
URL = NC + '/index.php/apps/note4all/online/api/'
fails = 0
n = 0


def check(name, ok, detail=''):
    global fails, n
    n += 1
    if not ok:
        fails += 1
        print(f'FAIL {name}' + (f': {detail}' if detail else ''))


def parse(s, b):
    try:
        return json.loads(b) if s == 200 else {}
    except ValueError:
        return {}


def get(path, auth=True, header=True, extra=None):
    h = {}
    if auth:
        h['Authorization'] = AUTH
    if header:
        h['X-Note4ALL'] = '1'
    h.update(extra or {})
    req = urllib.request.Request(URL + path, headers=h)
    try:
        with urllib.request.urlopen(req, timeout=60) as r:
            return r.status, dict(r.headers), r.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, dict(e.headers), e.read().decode()


# Index built and complete (the first one takes several steps)
for _ in range(120):
    s, _, b = get('tree')
    j = json.loads(b) if s == 200 else {}
    if s == 200 and 'building' not in j and 'updating' not in j:
        break
    time.sleep(1)
check('index built', s == 200 and 'building' not in j, b[:200])

check('no login: 401', get('graph?all=1', auth=False)[0] == 401)
check('no own header: 412', get('graph?all=1', header=False)[0] == 412)
check('cross-site: 403', get('graph?all=1', extra={'Sec-Fetch-Site': 'cross-site'})[0] == 403)
check('same-site: 403', get('graph?all=1', extra={'Sec-Fetch-Site': 'same-site'})[0] == 403)
for bad in ['graph', 'graph?all=1&folder=' + m['A'], 'graph?note=' + m['a1'] + '&depth=3', 'graph?note=' + m['a1'] + '&depth=0',
            'graph?note=xyz', 'graph?folder=../x', 'graph?all=2', 'graph?note=' + m['a1'] + '&all=1']:
    check(f'bad request {bad}: 400', get(bad)[0] == 400)
for what in ['h1', 'hs1', 'enc', 'trash', 'conf', 'hidn', 'H']:
    check(f'note={what}: 404', get('graph?note=' + m[what])[0] == 404)
for what in ['H', 'HS', 'a1']:
    check(f'folder={what}: 404', get('graph?folder=' + m[what])[0] == 404)

LEFT_OUT = ['SECRETBODY', 'Hidden one', 'Hidden sub one', 'Trashed one', 'Conflict one', 'Hidden note', 'Hidden notebook', 'Hidden sub']
LEFT_OUT += [m[k] for k in ('H', 'HS', 'h1', 'hs1', 'enc', 'trash', 'conf', 'hidn')]  # their ids neither

s, h, b = get('graph?note=' + m['a1'] + '&depth=1')
j = parse(s, b)
check('note a1: 200', s == 200)
check('note a1: no-store', 'no-store' in h.get('Cache-Control', ''))
check('note a1: JSON', h.get('Content-Type', '').startswith('application/json'))
check('note a1: CSP sandbox', 'sandbox' in h.get('Content-Security-Policy', ''))
check('note a1: nodes a1, a2 only', sorted(x['id'] for x in j.get('nodes', [])) == sorted([m['a1'], m['a2']]), b[:300])
check('note a1: edges both ways', sorted(map(tuple, j.get('edges', []))) == sorted([(m['a1'], m['a2']), (m['a2'], m['a1'])]))
check('note a1: encrypted neighbour counted', j.get('encrypted') == 1)
check('note a1: notebook colour', j.get('folders') == [{'id': m['A'], 'title': 'Alpha', 'parent': '', 'enc': False, 'color': 'red', 'hex': '#e5484d'}], str(j.get('folders')))
check('note a1: nothing left out leaks', not any(t in b for t in LEFT_OUT))

timings = {}
for name, q in [('all', 'graph?all=1'), ('folder Mass', 'graph?folder=' + m['Mass']), ('note depth 2', 'graph?note=' + m['mass0'] + '&depth=2')]:
    best = None
    for _ in range(3):
        t0 = time.monotonic()
        s, h, b = get(q)
        wall = (time.monotonic() - t0) * 1000
        st = h.get('Server-Timing', '')
        srv = float(st.split('total;dur=')[1]) if 'total;dur=' in st else -1
        best = (srv, wall) if best is None or srv < best[0] else best
    timings[name] = best
    j = parse(s, b)
    check(f'{name}: 200', s == 200)
    if s != 200:
        continue
    check(f'{name}: nothing left out leaks', not any(t in b for t in LEFT_OUT))
    check(f'{name}: within limits', len(j['nodes']) <= 2000 and len(j['edges']) <= 10000 and len(j['folders']) <= 2000)
    check(f'{name}: no body/text keys', all(set(x) <= {'id', 'title', 'folder', 'updated', 'todo', 'done', 'parent'} for x in j['nodes']))
    if name == 'all':
        check('all: truncated at 2000 nodes', j['truncated'] is True and len(j['nodes']) == 2000 and j['total']['nodes'] == 2202, str(j['total']))
        check('all: hidden notebooks not in tree', not {m['H'], m['HS']} & {e['id'] for e in j['tree']})
        check('all: tree entries are nodes or notebooks', {e['id'] for e in j['tree']} <= {x['id'] for x in j['nodes']} | {f['id'] for f in j['folders']})
    if name == 'folder Mass':
        check('folder Mass: 1300 nodes, not truncated', len(j['nodes']) == 1300 and j['truncated'] is False, str(j.get('total')))
        check('folder Mass: 3894 links (each once, none to itself)', len(j['edges']) == j['total']['edges'] == 3894 and len(j['edges']) == len({tuple(e) for e in j['edges']}), str(len(j['edges'])))
        check('folder Mass: tree = notebook + 1300 notes', len(j['tree']) == 1301 and j['tree'][0] == {'type': 'folder', 'id': m['Mass'], 'parent': '', 'depth': 0})
    if name == 'note depth 2':
        check('note depth 2: center first', j['nodes'][0]['id'] == m['mass0'] and j['depth'] == 2)
for k, (srv, wall) in timings.items():
    print(f'graph {k}: server {srv} ms, request {wall:.0f} ms')
print(f'check-graph.py: {n} checks, {fails} failed')
sys.exit(1 if fails else 0)
