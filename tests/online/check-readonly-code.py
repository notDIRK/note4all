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
  root folder, view or storage, and only the app data of this app (`get('note4all')`), no other OCP\\Files class
  (besides the exceptions NotFound/NotPermitted/GenericFile).
- All online view routes are GET, except the one POST that stores the page's settings (online#savePrefs): that
  method touches nothing but the user's settings (no file); its one read is the check of the default notebook for
  new notes (0.6 B11, usableFolder: only load() of the index, as every GET, and the id/notebook test).
- Editing (0.4): NoteWriter is the ONLY class that writes users' files. It may call exactly one putContent (the
  note) and one newFile (the conflict copy), one shared lock/unlock of the note file (Nextcloud's file lock from the
  read to the write, stage B), and its own lock (`$this->locks->acquireLock/releaseLock`, key prefix
  n4a-edit/, and n4a-copies/ per user for the copy limit), nothing else of the write list, no PHP file function, no storage/view/cache, and reaches the files only
  through the sync folder Index::syncFolder() gives (no root folder of its own). EditController only reads the request
  and calls NoteWriter (no file API, no Index); the two edit routes are exactly GET .../source and POST .../{id} below
  online/api/note/ (0.5: and POST .../{id}/restore), and no other class (shared links, online view, background job)
  uses NoteWriter.
- Version history (0.5 B1): Versions is the only class that uses Nextcloud's version manager, and only to list and
  read (getVersionsForFile, read): no rollback, no new, deleted or labelled version; a restore is a save by NoteWriter.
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
           'lib/Online/ShareScope.php', 'lib/Controller/ShareController.php', 'lib/Controller/SharingController.php',
           'lib/Online/JoplinFormat.php', 'lib/Controller/EditController.php', 'lib/Online/Links.php', 'lib/Online/Versions.php',
           'lib/Online/Upload.php', 'lib/Online/ImageMeta.php', 'lib/Online/Export.php', 'lib/Online/TrashGroups.php']
WRITE = re.compile(r'(->|::)\s*(newFile|newFolder|putContent|delete|move|copy|rename|touch|lock|unlock|changeLock|acquireLock|releaseLock|unlink|mkdir|rmdir|file_put_contents|writeStream|scan|getScanner|getPropagator|getUpdater|getWatcher|insert|update|put|remove|truncate|setMTime|setEtag|propagateChange|correctFolderSize|moveFromCache|copyFromCache|writeBack|hash_update_stream|setContent|newVersion|restore|emptyTrash|setPermissions|setTags)\s*\(', re.I)
FUNCS = re.compile(r'(?<![>:$\w])(file_put_contents|file_get_contents|fopen|file|readfile|opendir|scandir|glob|unlink|rename|touch|mkdir|rmdir|copy|fputs|fwrite|ftruncate|flock|tempnam|chmod|chown|symlink|link)\s*\(')
# Allowed exceptions of FUNCS: the page script and the web app icons (PWA, names from a fixed list), read from the
# app's own folder (OnlineController::script, ::icon).
APP_FILE = re.compile(r"file_get_contents\(\s*__DIR__\s*\.\s*'/\.\./\.\./(online/online\.js'|online/nav\.js'|img/pwa/'\s*\.\s*\$name)\s*\)")
# Calls on the IndexStore (app data only; checked below that it cannot reach users' files).
STORE_CALL = re.compile(r'\$this->store->\w+\s*\(')
# Calls on the share service (its table only; checked below that it cannot reach users' files).
SHARES_CALL = re.compile(r'\$this->shares->\w+\s*\(')
# Calls on the cache of cleaned pictures of shared links (app data only; checked below as the IndexStore).
CACHE_CALL = re.compile(r'\$this->cache->\w+\s*\(')
for rel in READERS:
    f = os.path.join(A, rel)
    if not os.path.isfile(f):
        fail.append(f'missing {rel}'); continue
    c = code(f)
    if re.search(r'\bIndexStore\s+\$store\b', c):  # only where $store is declared as the IndexStore
        c = STORE_CALL.sub('STORECALL(', c)
    if re.search(r'\bShares\s+\$shares\b', c):  # the share table only (Shares reaches no files: checked below)
        c = SHARES_CALL.sub('SHARESCALL(', c)
    if re.search(r'\bShareCache\s+\$cache\b', c):  # app data only (ShareCache reaches no users' files: checked below)
        c = CACHE_CALL.sub('CACHECALL(', c)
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
if re.search(r'IRootFolder|ILazyRootFolder|IMountManager|IMountProvider|getUserFolder|IUserSession|IStorage|Filesystem|\bView\b|IUserMountCache|\\OC\\|\bServer\s*::|\\OCP\\Server\b', store) \
        or re.search(r'^use\s+OCA\\Note4All\\(?!Service\\OnlineSettings;)', store, re.M):
    fail.append("IndexStore can reach users' files")
# Its only storage: this app's own app data.
if re.findall(r"IAppDataFactory\s*->\s*get\(|->get\(\s*'[^']*'\s*\)", store) != ["->get('note4all')"] \
        or re.search(r'\buse\s+OCP\\Files\\(?!AppData\\IAppDataFactory|IAppData|NotFoundException|NotPermittedException|GenericFileException|SimpleFS\\ISimpleFolder)', store):
    fail.append("IndexStore uses more than this app's app data")
# The cleaned copies of shared links' pictures (critic 0.5 E3 L2): the same limits as the IndexStore.
# Exactly these imports, no service locator, no other class of the app (critic 0.5 E3b L7), one ->get (the app data).
cache = code(os.path.join(A, 'lib/Service/ShareCache.php'))
CACHE_USES = ['OCA\\Note4All\\Online\\ImageMeta', 'OCP\\Files\\AppData\\IAppDataFactory', 'OCP\\Files\\IAppData', 'OCP\\Files\\NotFoundException',
              'OCP\\Files\\SimpleFS\\ISimpleFolder', 'OCP\\IAppConfig', 'Psr\\Log\\LoggerInterface']
if re.findall(r'^use\s+([^;]+);', cache, re.M) != CACHE_USES \
        or re.search(r'IRootFolder|ILazyRootFolder|IMountManager|IMountProvider|getUserFolder|IUserSession|IStorage|Filesystem|\bView\b|IUserMountCache|\\OC\\|\bServer\s*::|\\OCP\\|\\OCA\\|\bnew\s+(?!\w*Exception\b)\w', cache) \
        or re.findall(r'->\s*get\s*\(', cache) != ['->get('] or "->get('note4all')" not in cache \
        or re.search(r'(?<!ImageMeta)::\s*\w+\s*\(', cache) \
        or [m.group(0) for m in FUNCS.finditer(cache)]:
    fail.append("ShareCache can reach more than this app's app data")
# Shared links (0.3): the public controller never uses the Nextcloud session; the share service and its settings
# reach no files (they write only the app's table).
share = code(os.path.join(A, 'lib/Controller/ShareController.php'))
if re.search(r'IUserSession|getUser\s*\(|\\OC\\|ISession\b', share):
    fail.append('ShareController uses the Nextcloud session')
for rel in ('lib/Service/Shares.php', 'lib/Service/ShareSettings.php', 'lib/Listener/ShareCleanupListener.php'):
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
    if not calls <= {'apiUser', 'request', 'settings', 'usableFolder'} or 'setFolder' in m.group(1) or re.search(r'->(index|jobs)\b', m.group(1)):
        fail.append(f'savePrefs does more than storing the settings: {sorted(calls)}')
    # 0.6 B11: the default notebook for new notes is checked before it is stored (usableFolder: an id of 32 hex digits
    # that is a notebook in the index, not trashed, not encrypted). That is a read of the index through load(), as every
    # GET of the online view (it may bring the index in the app data up to date, never a user's file); nothing else.
    u = re.search(r'function usableFolder\(string \$uid, string \$id\): bool \{(.*?)\n\t\}', ctl, re.S)
    if 'usableFolder' in calls and (not u or set(re.findall(r'\$this->(\w+)', u.group(1))) != {'load'}
                                     or not re.search(r"preg_match\('/\^\[0-9a-f\]\{32\}\\z/', \$id\)", u.group(1))
                                     or not re.search(r'self::usable\(\$idx\[\'items\'\], \$id\)', u.group(1))):
        fail.append('savePrefs: usableFolder() does more than checking the notebook id in the index')
# --- Editing (0.4): the one writer, its controller, its routes ---
wf = os.path.join(A, 'lib/Online/NoteWriter.php')
if not os.path.isfile(wf):
    fail.append('missing lib/Online/NoteWriter.php')
else:
    w = code(wf)
    calls = [m.group(0) for m in WRITE.finditer(w)]
    # Nextcloud's shared lock of the note file from the read to the write (stage B): one lock, one unlock, shared only;
    # 0.5 stage C: still one putContent (writeFile), one newFile (createFile), and one delete (deleteLink: a note-tag link);
    # 0.5 E: a second delete (deleteBlob: attachment bytes this request wrote whose item was not written)
    allowed = {'->putContent(': 1, '->newFile(': 1, '->lock(': 1, '->unlock(': 1, '->delete(': 2}
    seen = {}
    for c0 in calls:
        k = re.sub(r'\s+', '', c0)
        if k in ('->acquireLock(', '->releaseLock('):
            continue  # checked below: only on the own lock provider
        seen[k] = seen.get(k, 0) + 1
    if seen != allowed:
        fail.append(f'NoteWriter write calls not exactly one putContent, one newFile, two deletes and one shared lock/unlock: {seen}')
    # each of them in its one helper, and only there
    for fn, call in (('writeFile', 'putContent'), ('createFile', 'newFile'), ('deleteLink', 'delete'), ('deleteBlob', 'delete'), ('lockFile', 'lock')):
        mm = re.search(r'function ' + fn + r'\([^)]*\)[^{]*\{(.*?)\n\t\}', w, re.S)
        if not mm or not re.search(r'->\s*' + call + r'\s*\(', mm.group(1)):
            fail.append(f'NoteWriter: {call} not in {fn}()')
    mm = re.search(r'function removeTag\(.*?\n\t\}', w, re.S)
    if not mm or not re.search(r"SyncItem::NOTE_TAG.*?note_id.*?tag_id.*?deleteLink", mm.group(0), re.S) or w.count('deleteLink(') != 2:
        fail.append('NoteWriter: deleteLink() not only for a checked note-tag link in removeTag()')
    mm = re.search(r'function dropPendingBlob\(.*?\n\t\}', w, re.S)
    if not mm or not re.search(r"nodeExists\(\$rid \. '\.md'\).*?getEtag\(\).*?=== \$p\[3\].*?deleteBlob", mm.group(0), re.S) or w.count('deleteBlob(') != 2 \
            or len(re.findall(r'pendingBlob = \[', w)) != 1 or not re.search(r'function attach\(.*?pendingBlob = \[\$res, \$root, \$rid,', w, re.S):
        fail.append('NoteWriter: deleteBlob() not only for the pending attachment bytes of attach() without an item')
    for m in re.finditer(r'->\s*(lock|unlock)\s*\(([^)]*)\)', w):
        if m.group(2).strip() != 'ILockingProvider::LOCK_SHARED':
            fail.append(f'NoteWriter file lock not shared: {m.group(0)}')
    for m in re.finditer(r'(\S{0,20})->\s*(acquireLock|releaseLock)\s*\(', w):
        if m.group(1) != '$this->locks':
            fail.append(f'NoteWriter lock call not on its own lock provider: {m.group(0)}')
    if re.search(r"(acquireLock|releaseLock)\s*\(\s*\$(?!(key|ukey)\b)", w) or "'n4a-edit/'" not in w \
            or ('$ukey' in w and not re.search(r"\$ukey = 'n4a-copies/' \. substr\(hash\('sha256', \$uid\), 0, 40\);", w)):
        fail.append('NoteWriter lock key not the own n4a-edit/ key (or the per-user n4a-copies/ key)')
    for m in FUNCS.finditer(w):
        fail.append(f'PHP file function in NoteWriter: {m.group(0)}')
    for m in re.finditer(r'fopen\s*\(', w):
        if not re.search(r"->\s*fopen\s*\(\s*['\"]rb?['\"]\s*\)", w[max(0, m.start() - 4):m.start() + 16]):
            fail.append('fopen not a read-only node call in NoteWriter')
    for rx in (r'getStorage\s*\(', r'getCache\s*\(', r'getInternalPath\s*\(', r'\\OC\\', r'\bFilesystem\b', r'\bView\b', r'IStorage',
               r'getById\s*\(', r'getMountPoint\s*\(', r'IRootFolder', r'getUserFolder', r'IMountManager'):
        if re.search(rx, w):
            fail.append(f'NoteWriter goes past the sync folder: {rx}')
    if '$this->index->syncFolder(' not in w:
        fail.append('NoteWriter does not take the sync folder from Index::syncFolder()')
ec = os.path.join(A, 'lib/Controller/EditController.php')
if os.path.isfile(ec):
    e = code(ec)
    if re.search(r'IRootFolder|getUserFolder|IStorage|Filesystem|\\OC\\|\bIndex\b|IndexStore', e):
        fail.append('EditController reaches files other than through NoteWriter')
    if not re.search(r'\bNoteWriter\s+\$writer\b', e):
        fail.append('EditController without its NoteWriter')
for root, _, names in os.walk(os.path.join(A, 'lib')):
    for nm in names:
        rel = os.path.relpath(os.path.join(root, nm), A)
        if nm.endswith('.php') and rel not in ('lib/Online/NoteWriter.php', 'lib/Controller/EditController.php', 'lib/Controller/WriteController.php') \
                and re.search(r'\bNoteWriter\b', code(os.path.join(root, nm))):
            fail.append(f'{rel} uses NoteWriter (only EditController and WriteController may)')
# --- Stage C (0.5): WriteController only reads the request (its one PHP stream: the upload body) and calls NoteWriter
wc = os.path.join(A, 'lib/Controller/WriteController.php')
if not os.path.isfile(wc):
    fail.append('missing lib/Controller/WriteController.php')
else:
    e = code(wc)
    if re.search(r'IRootFolder|getUserFolder|IStorage|Filesystem|\\OC\\|\bIndex\b|IndexStore|OCP\\Files', e):
        fail.append('WriteController reaches files other than through NoteWriter')
    if not re.search(r'\bNoteWriter\s+\$writer\b', e):
        fail.append('WriteController without its NoteWriter')
    for m in WRITE.finditer(e):
        fail.append(f'write call in WriteController: {m.group(0)}')
    funcs = [m.group(0) for m in FUNCS.finditer(e)]
    if funcs != ['fopen('] or "fopen('php://input', 'rb')" not in e:
        fail.append(f'WriteController PHP file functions other than reading the upload body: {funcs}')
    if 'NoCSRFRequired' in e:
        fail.append('WriteController: a route without the CSRF check')
# --- Export (0.5 D1, a test feature): TestController reads only through Index; its one PHP stream is the ZIP it builds
# in php://temp (a temporary stream of PHP, no user file); ZipWriter writes only into the stream it is given.
tc = code(os.path.join(A, 'lib/Controller/TestController.php'))
if re.search(r'IRootFolder|getUserFolder|IStorage|Filesystem|\\OC\\|\bView\b|NoteWriter|OCP\\Files', tc):
    fail.append('TestController reaches files other than through Index')
# 0.5 E: its locks are the per-user export lock on the lock provider (one export at a time) and the slot locks of the
# server (n4a-export-slot/<n>: a few exports at once of all users), no file lock
tc_locks = re.findall(r'(\S{0,20})->\s*(acquireLock|releaseLock)\s*\(\s*(\$\w+|[^$\s][^,]*)', tc)
if sorted(tc_locks) != [('$this->locks', 'acquireLock', '$key'), ('$this->locks', 'acquireLock', '$slotKey')] \
        or not re.search(r"\$key = 'n4a-export/' \. substr\(hash\('sha256', \$uid\), 0, 40\);", tc) \
        or not re.search(r"\$slotKey = 'n4a-export-slot/' \. \$i;", tc):
    fail.append(f'TestController locks other than its per-user n4a-export/ lock and the n4a-export-slot/ locks: {tc_locks}')
for m in WRITE.finditer(re.sub(r'\$this->locks->acquireLock\(\$(key|slotKey),', 'EXPORTLOCK(', tc)):
    fail.append(f'write call in TestController: {m.group(0)}')
if [m.group(0) for m in FUNCS.finditer(tc)] != ['fopen('] or "fopen('php://temp', 'w+b')" not in tc:
    fail.append(f'TestController PHP file functions other than its php://temp stream: {[m.group(0) for m in FUNCS.finditer(tc)]}')
zw = code(os.path.join(A, 'lib/Online/ZipWriter.php'))
if re.search(r'fopen|file_put_contents|IRootFolder|OCP\\Files|\\OC\\|unlink|rename', zw) or len(re.findall(r'\bfwrite\(\$this->out,', zw)) != 1:
    fail.append('ZipWriter does more than writing into its given stream')
wroutes = [l.strip() for l in routes.splitlines() if "'write#" in l]
if len(wroutes) != 16 or [l for l in wroutes if "'verb' => 'POST'" not in l or "'url' => '/online/api/" not in l]:
    fail.append(f'write routes not 16 POST routes below /online/api/: {wroutes}')
EDIT = ["['name' => 'edit#source', 'url' => '/online/api/note/{id}/source', 'verb' => 'GET', 'requirements' => ['id' => '[0-9a-f]{32}']],",
        "['name' => 'edit#save', 'url' => '/online/api/note/{id}', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],",
        "['name' => 'edit#restore', 'url' => '/online/api/note/{id}/restore', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],"]
edit_routes = [l.strip() for l in routes.splitlines() if "'edit#" in l]
if edit_routes != EDIT:
    fail.append(f'edit routes not exactly the three: {edit_routes}')
# --- Version history (0.5 B1): Versions only lists and reads; it reaches the note through Index::syncFolder() and the
# version manager only by getVersionsForFile/read (no rollback, no createVersion, delete, label or metadata change).
vf = os.path.join(A, 'lib/Online/Versions.php')
if os.path.isfile(vf):
    v = code(vf)
    vm_calls = set(re.findall(r'\$vm->\s*(\w+)\s*\(', v))
    if vm_calls != {'getVersionsForFile', 'read'}:
        fail.append(f'Versions calls more than getVersionsForFile/read on the version manager: {sorted(vm_calls)}')
    if re.search(r'rollback|createVersion|deleteVersion|setMetadataValue|setVersionLabel|IVersionBackend|IRootFolder|getUserFolder|IStorage|Filesystem|\\OC\\(?!\w)|\bView\b|getStorage\s*\(', v):
        fail.append('Versions goes past reading versions of the note')
    if '$this->index->syncFolder(' not in v:
        fail.append('Versions does not take the sync folder from Index::syncFolder()')
    for rel in ('lib/Controller/OnlineController.php', 'lib/Controller/EditController.php'):
        m = re.search(r'Versions\s+\$versions', code(os.path.join(A, rel)))
        if not m:
            fail.append(f'{rel} without its Versions reader')
for root, _, names in os.walk(os.path.join(A, 'lib')):
    for nm in names:
        rel = os.path.relpath(os.path.join(root, nm), A)
        if nm.endswith('.php') and rel != 'lib/Online/Versions.php' and re.search(r'Files_Versions|IVersionManager', code(os.path.join(root, nm))):
            fail.append(f'{rel} uses the version manager (only Versions may)')
vroutes = [l.strip() for l in routes.splitlines() if "'online#version" in l]
if len(vroutes) != 2 or [l for l in vroutes if "'verb' => 'GET'" not in l]:
    fail.append(f'version routes not two GET routes: {vroutes}')
for x in fail:
    print('FAIL', x)
print('read-only code check:', 'ok' if not fail else f'{len(fail)} problems')
sys.exit(1 if fail else 0)
