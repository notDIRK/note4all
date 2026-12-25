#!/usr/bin/env python3
"""Static check of the test features' gate (D-c8a): every route named test#… is below /online/api/test/ and goes to
TestController; every public method of TestController starts with the gate (`$user = $this->gate->user();` and the
early return of its answer); no other controller uses the URL prefix; TestGate answers 404 for notes address, no
login and test features off. Exit code 0 = ok. (The HTTP side: check-edit.py, section "Test features".)"""
import os, re, sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '../..')
APP = ROOT + '/app/note4all'
fail = []
routes = open(APP + '/appinfo/routes.php').read()
for name, url in re.findall(r"\['name' => '([\w#]+)', 'url' => '([^']+)'", routes):
    if name.startswith('test#') and not url.startswith('/online/api/test/'):
        fail.append(f'{name}: not below /online/api/test/ ({url})')
    if url.startswith('/online/api/test') and not name.startswith('test#'):
        fail.append(f'{url}: a test URL served by {name}')
tc = open(APP + '/lib/Controller/TestController.php').read()
# a test route that is not GET keeps Nextcloud's CSRF check (no #[NoCSRFRequired] on its method; critic 0.5)
verbs = {n.split('#')[1]: v for n, v in re.findall(r"\['name' => '(test#\w+)', 'url' => '[^']+', 'verb' => '(\w+)'", routes)}
for attrs, m in re.findall(r'((?:\t#\[[^\]]*\][^\n]*\n)*)\tpublic function (\w+)\(', tc):
    if verbs.get(m, 'GET') != 'GET' and 'NoCSRFRequired' in attrs:
        fail.append(f'TestController::{m}: a {verbs[m]} route without the CSRF check')
methods = re.findall(r'public function (\w+)\([^)]*\)[^{]*\{(.*?)\n\t\}', tc, re.S)
names = {n.split('#')[1] for n, _ in re.findall(r"\['name' => '(test#\w+)', 'url' => '([^']+)'", routes)}
for m, body in methods:
    if m == '__construct':
        continue
    first = body.strip().splitlines()[:4]
    if len(first) < 3 or first[0].strip() != '$user = $this->gate->user();' or first[1].strip() != 'if ($user instanceof Response) {' \
            or first[2].strip() != 'return $user;':
        fail.append(f'TestController::{m}: does not start with the gate')
    names.discard(m)
for n in names:
    fail.append(f'route test#{n}: no method in TestController')
gate = open(APP + '/lib/Service/TestGate.php').read()
if not re.search(r"onNotes\(\) \|\| \$user === null \|\| !\$this->settings->testFeatures\(\$user->getUID\(\)\)\) \{\s*return OnlineResponse::text\(Http::STATUS_NOT_FOUND", gate):
    fail.append('TestGate: not closed (404) for notes address / no login / test features off')
for f in fail:
    print('FAIL ' + f)
print('test gate check: ' + ('ok' if not fail else f'{len(fail)} problems'))
sys.exit(1 if fail else 0)
