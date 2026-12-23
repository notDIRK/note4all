#!/usr/bin/env python3
"""Static check of the online view: the code that can reach users' files only reads, and only through Nextcloud's
file API (IRootFolder -> user folder -> Node), never past it.

- Classes with access to users' files (Index, OnlineController, the background job, the listener; parser, sanitizer,
  renderer, response have none) contain no write, delete, move, copy, lock, scan or create call, no fopen in a
  writing mode and no PHP file function on paths.
- Index reads through Nodes only: no storage, cache, view or internal path (getStorage, getCache, getInternalPath,
  \\OC\\ classes, Filesystem, View); every fopen is a method call on a node with the literal mode 'r'/'rb'.
- The only class that writes (IndexStore: the index in the app's own app data) has no access to users' files; calls
  on it (`$this->store->…`, e.g. removing the index when the sync folder is gone) are therefore not write calls on
  users' files and are not counted, in classes that declare `IndexStore $store`. The IndexStore uses no mount manager,
  root folder, view or storage, and only the app data of this app (`get('note4all')`), no other OCP\\Files class.
- All online view routes are GET, except the one POST that stores the page's settings (online#savePrefs): that
  method touches nothing but the user's settings (no index, no file).
Usage: check-readonly-code.py [APP_DIR]   (exit 0 = ok). Comments are removed before checking (PHP tokenizer).
"""
import os, re, subprocess, sys
A = sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(__file__), '../../app/note4all')
fail = []


def code(f):
    return subprocess.run(['php', '-r', 'foreach (token_get_all(file_get_contents($argv[1])) as $t) { if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) continue; echo is_array($t) ? $t[1] : $t; }', f], capture_output=True, text=True, check=True).stdout


READERS = ['lib/Online/Index.php', 'lib/Online/SyncItem.php', 'lib/Online/Sanitizer.php', 'lib/Online/Renderer.php',
           'lib/Online/Marks.php', 'lib/Online/Search.php',
           'lib/Controller/OnlineController.php', 'lib/Http/OnlineResponse.php', 'lib/BackgroundJob/BuildOnlineIndex.php',
           'lib/Online/ShareScope.php', 'lib/Controller/ShareController.php', 'lib/Controller/SharingController.php']
WRITE = re.compile(r'(->|::)\s*(newFile|newFolder|putContent|delete|move|copy|rename|touch|lock|unlock|changeLock|acquireLock|releaseLock|unlink|mkdir|rmdir|file_put_contents|writeStream|scan|getScanner|getPropagator|getUpdater|getWatcher|insert|update|put|remove|truncate|setMTime|setEtag|propagateChange|correctFolderSize|moveFromCache|copyFromCache|writeBack|hash_update_stream|setContent|newVersion|restore|emptyTrash|setPermissions|setTags)\s*\(', re.I)
FUNCS = re.compile(r'(?<![>:$\w])(file_put_contents|file_get_contents|fopen|file|readfile|opendir|scandir|glob|unlink|rename|touch|mkdir|rmdir|copy|fputs|fwrite|ftruncate|flock|tempnam|chmod|chown|symlink|link)\s*\(')
# Allowed exceptions of FUNCS: the page script read from the app's own folder (OnlineController::script).
APP_FILE = re.compile(r"file_get_contents\(\s*__DIR__\s*\.\s*'/\.\./\.\./online/online\.js'\s*\)")
# Calls on the IndexStore (app data only; checked below that it cannot reach users' files).
STORE_CALL = re.compile(r'\$this->store->\w+\s*\(')
# Calls on the share service (its table only; checked below that it cannot reach users' files).
SHARES_CALL = re.compile(r'\$this->shares->\w+\s*\(')
for rel in READERS:
    f = os.path.join(A, rel)
    if not os.path.isfile(f):
        fail.append(f'missing {rel}'); continue
    c = code(f)
    if re.search(r'\bIndexStore\s+\$store\b', c):  # only where $store is declared as the IndexStore
        c = STORE_CALL.sub('STORECALL(', c)
    if re.search(r'\bShares\s+\$shares\b', c):  # the share table only (Shares reaches no files: checked below)
        c = SHARES_CALL.sub('SHARESCALL(', c)
    c_funcs = APP_FILE.sub('APPFILE', c)
    for rx, what, src in ((WRITE, 'write call', c), (FUNCS, 'PHP file function', c_funcs)):
        for m in rx.finditer(src):
            fail.append(f'{what} in {rel}: {m.group(0)}')
    for m in re.finditer(r'fopen\s*\(', c):
        tail = c[m.start() - 2:m.start() + 40]
        if not re.search(r"->\s*fopen\s*\(\s*['\"]rb?['\"]\s*\)", c[max(0, m.start() - 4):m.start() + 16]):
            fail.append(f'fopen not a read-only node call in {rel}: {tail.strip()}')
idx = code(os.path.join(A, 'lib/Online/Index.php'))
for rx in (r'getStorage\s*\(', r'getCache\s*\(', r'getInternalPath\s*\(', r'\\OC\\', r'\bFilesystem\b', r'\bView\b', r'IStorage', r'getById\s*\(', r'getMountPoint\s*\('):
    if re.search(rx, idx):
        fail.append(f'Index goes past the Node API: {rx}')
if 'getUserFolder' not in idx:
    fail.append('Index does not use the user folder')
store = code(os.path.join(A, 'lib/Online/IndexStore.php'))
if re.search(r'IRootFolder|ILazyRootFolder|IMountManager|IMountProvider|getUserFolder|IUserSession|IStorage|Filesystem|\bView\b|IUserMountCache|\\OC\\', store):
    fail.append("IndexStore can reach users' files")
# Its only storage: this app's own app data.
if re.findall(r"IAppDataFactory\s*->\s*get\(|->get\(\s*'[^']*'\s*\)", store) != ["->get('note4all')"] \
        or re.search(r'\buse\s+OCP\\Files\\(?!AppData\\IAppDataFactory|IAppData|NotFoundException|NotPermittedException|SimpleFS\\ISimpleFolder)', store):
    fail.append("IndexStore uses more than this app's app data")
# Shared links (0.3): the public controller never uses the Nextcloud session; the share service and its settings
# reach no files (they write only the app's table).
share = code(os.path.join(A, 'lib/Controller/ShareController.php'))
if re.search(r'IUserSession|getUser\s*\(|\\OC\\|ISession\b', share):
    fail.append('ShareController uses the Nextcloud session')
for rel in ('lib/Service/Shares.php', 'lib/Service/ShareSettings.php', 'lib/Listener/ShareCleanupListener.php', 'lib/Migration/RemoveShares.php'):
    f = os.path.join(A, rel)
    if not os.path.isfile(f):
        fail.append(f'missing {rel}')
    elif re.search(r'IRootFolder|ILazyRootFolder|getUserFolder|IStorage|Filesystem|\bView\b|IMountManager|OCP\\Files|\\OC\\', code(f)):
        fail.append(f"{rel} can reach users' files")
shroutes = [l for l in open(os.path.join(A, 'appinfo/routes.php')).read().splitlines() if "'share#" in l]
if len(shroutes) != 4 or [l for l in shroutes if "'verb' => 'GET'" not in l and "'share#unlock'" not in l]:
    fail.append(f'share routes not as expected: {shroutes}')
for rel in ('lib/Controller/OnlineController.php', 'lib/BackgroundJob/BuildOnlineIndex.php', 'lib/Listener/OnlineCleanupListener.php',
            'lib/Controller/ShareController.php', 'lib/Controller/SharingController.php'):
    f = os.path.join(A, rel)
    if os.path.isfile(f) and re.search(r'IRootFolder|getUserFolder|IStorage|Filesystem|\\OC\\', code(f)):
        fail.append(f'{rel} reaches users\' files directly (only through Index)')
routes = open(os.path.join(A, 'appinfo/routes.php')).read()
online = [l for l in routes.splitlines() if "'online#" in l]
if len(online) < 6:
    fail.append('online routes missing')
LAYOUT = "['name' => 'online#savePrefs', 'url' => '/online/api/prefs', 'verb' => 'POST'],"
fail += [f'online route not GET: {l.strip()}' for l in online if "'verb' => 'GET'" not in l and l.strip() != LAYOUT]
ctl = code(os.path.join(A, 'lib/Controller/OnlineController.php'))
m = re.search(r'function savePrefs\(\)[^{]*\{(.*?)\n\t\}', ctl, re.S)
if not m:
    fail.append('savePrefs missing')
else:
    calls = set(re.findall(r'\$this->(\w+)', m.group(1)))
    if not calls <= {'apiUser', 'request', 'settings'} or 'setFolder' in m.group(1) or re.search(r'->(index|jobs)\b', m.group(1)):
        fail.append(f'savePrefs does more than storing the settings: {sorted(calls)}')
for x in fail:
    print('FAIL', x)
print('read-only code check:', 'ok' if not fail else f'{len(fail)} problems')
sys.exit(1 if fail else 0)
