#!/usr/bin/env python3
"""Static check (spike D-bb9): the online view's code that can reach users' files only reads.
- Classes with access to users' files (Index, OnlineController; parser, sanitizer, renderer, response have none) contain
  no write, delete, move, lock, scan or create call and no fopen in a writing mode; every fopen in Index is mode 'r'.
- The only class that writes (IndexStore: the index in app data) has no access to users' files.
- All online routes are GET.
Usage: check-readonly-code.py [APP_DIR]   (exit 0 = ok). Comments are removed before checking (PHP tokenizer).
"""
import os, re, subprocess, sys
A = sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(__file__), '../../app/note4all')
fail = []
def code(f):
    return subprocess.run(['php', '-r', 'foreach (token_get_all(file_get_contents($argv[1])) as $t) { if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) continue; echo is_array($t) ? $t[1] : $t; }', f], capture_output=True, text=True, check=True).stdout
READERS = ['lib/Online/Index.php', 'lib/Online/SyncItem.php', 'lib/Online/Sanitizer.php', 'lib/Online/Renderer.php', 'lib/Controller/OnlineController.php', 'lib/Http/OnlineResponse.php']
WRITE = re.compile(r'(->|::)\s*(newFile|newFolder|putContent|delete|move|copy|rename|touch|lock|unlock|changeLock|acquireLock|releaseLock|unlink|mkdir|rmdir|file_put_contents|writeStream|scan|getScanner|getPropagator|getUpdater|getWatcher|insert|update|put|remove|truncate|setMTime|setEtag|propagateChange|correctFolderSize|moveFromCache|copyFromCache|writeBack|hash_update_stream)\s*\(', re.I)
FUNCS = re.compile(r'(?<![>:$\w])(file_put_contents|unlink|rename|touch|mkdir|rmdir|copy|fputs|fwrite|ftruncate|flock|tempnam|chmod|chown|symlink|link)\s*\(')
FOPEN = re.compile(r'fopen\s*\(([^;]*?),\s*([\'"][^\'"]*[\'"])\s*\)')
for rel in READERS:
    f = os.path.join(A, rel)
    if not os.path.isfile(f):
        fail.append(f'missing {rel}'); continue
    c = code(f)
    for rx, what in ((WRITE, 'write call'), (FUNCS, 'file-changing function')):
        for m in rx.finditer(c):
            fail.append(f'{what} in {rel}: {m.group(0)}')
    for m in FOPEN.finditer(c):
        if m.group(2) not in ("'r'", "'rb'", '"r"', '"rb"'):
            fail.append(f'fopen not read-only in {rel}: {m.group(0)}')
    if re.search(r'fopen\s*\(', c) and not FOPEN.search(c):
        fail.append(f'fopen without literal mode in {rel}')
store = code(os.path.join(A, 'lib/Online/IndexStore.php'))
if re.search(r'IRootFolder|getUserFolder|IUserSession|IStorage|Filesystem|\\OC\\', store):
    fail.append("IndexStore can reach users' files")
ctl = code(os.path.join(A, 'lib/Controller/OnlineController.php'))
if re.search(r'IRootFolder|getUserFolder|IStorage|Filesystem|IndexStore', ctl):
    fail.append('OnlineController reaches files or the store directly')
routes = open(os.path.join(A, 'appinfo/routes.php')).read()
online = [l for l in routes.splitlines() if "'online#" in l]
if len(online) < 6: fail.append('online routes missing')
fail += [f'online route not GET: {l.strip()}' for l in online if "'verb' => 'GET'" not in l]
for x in fail: print('FAIL', x)
print('read-only code check:', 'ok' if not fail else f'{len(fail)} problems')
sys.exit(1 if fail else 0)
