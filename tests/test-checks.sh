#!/bin/bash
# Self-tests of the check scripts (no network, no container): each case builds a throwaway input in a temp dir.
# Usage: tests/test-checks.sh
set -uo pipefail
# Git hooks run with GIT_DIR etc. set; throwaway repos below must not reach the real repository.
unset $(git rev-parse --local-env-vars)
here=$(cd "$(dirname "$0")" && pwd)
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
fails=0
ok()   { echo "PASS $1"; }
bad()  { echo "FAIL $1"; fails=1; }

# check-syntax.sh must check every file, not just the first one.
printf '#!/bin/bash\necho ok\n' > "$tmp/good.sh"
printf '#!/bin/bash\nif then fi (\n' > "$tmp/broken.sh"
if "$here/check-syntax.sh" "$tmp/good.sh" >/dev/null 2>&1; then ok "syntax: good file passes"; else bad "syntax: good file passes"; fi
if "$here/check-syntax.sh" "$tmp/good.sh" "$tmp/broken.sh" >/dev/null 2>&1; then bad "syntax: broken second file fails"; else ok "syntax: broken second file fails"; fi
if "$here/check-syntax.sh" "$tmp/broken.sh" "$tmp/good.sh" >/dev/null 2>&1; then bad "syntax: broken first file fails"; else ok "syntax: broken first file fails"; fi

# check-private.sh must scan every commit message line, including lines starting with "-", " " or "d".
# The private address is put together at run time, so this file does not match itself.
ip="19""2.16""8.1.2"
mkrepo() {
	local d=$tmp/repo-$1; git init -q "$d"
	git -C "$d" -c user.name=t -c user.email=t@example.com commit -q --allow-empty -m "subject" -m "$2"
	echo "$d"
}
if "$here/check-private.sh" "$(mkrepo clean 'nothing private here')" >/dev/null; then ok "private: clean repo passes"; else bad "private: clean repo passes"; fi
i=0
for line in "- deploy to $ip" " indented $ip" "deploy to $ip" "plain $ip"; do
	i=$((i+1))
	if "$here/check-private.sh" "$(mkrepo "m$i" "$line")" >/dev/null; then bad "private: message line '${line:0:8}…' is caught"; else ok "private: message line '${line:0:8}…' is caught"; fi
done
# Added lines in the diff are scanned.
d=$tmp/repo-rm; git init -q "$d"
echo "$ip" > "$d/f"; git -C "$d" add f; git -C "$d" -c user.name=t -c user.email=t@example.com commit -qm add
if "$here/check-private.sh" "$d" >/dev/null; then bad "private: added line is caught"; else ok "private: added line is caught"; fi

# check-browser.js without SHOTS must not write into the current directory (it wrote to ./undefined/ before):
# screenshots go to a fresh temp dir. SHOTS_ONLY=1 prints the screenshot dir and exits before the browser starts.
out=$(cd "$tmp" && SHOTS_ONLY=1 node "$here/check-browser.js" 2>&1)
dir=${out#SHOTS }
if [[ $out == SHOTS\ * && -d $dir && $dir != "$tmp"* && ! -e $tmp/undefined ]]; then ok "check-browser: screenshots to a temp dir by default"; else bad "check-browser: screenshots dir ($out)"; fi
[[ -d $dir && $dir == /tmp/* ]] && rmdir "$dir" 2>/dev/null
out=$(cd "$tmp" && SHOTS="$tmp/s" SHOTS_ONLY=1 node "$here/check-browser.js" 2>&1)
if [[ $out == "SHOTS $tmp/s" && -d $tmp/s ]]; then ok "check-browser: SHOTS is used"; else bad "check-browser: SHOTS ignored ($out)"; fi

# check-readonly-code.py (online view): calls on the IndexStore count as app-data writes only in a class that declares
# `IndexStore $store`; the IndexStore itself may only reach this app's app data.
ro() { # $1 = name, $2 = file below the app, $3 = sed expression; the check must fail on the changed copy
	local d=$tmp/ro-$1; mkdir -p "$d"; cp -r "$here/../app/note4all" "$d/"
	sed -i "$3" "$d/note4all/$2"
	if cmp -s "$here/../app/note4all/$2" "$d/note4all/$2"; then bad "readonly check: $1 (mutation did not apply)"; return; fi
	if python3 "$here/online/check-readonly-code.py" "$d/note4all" >/dev/null; then bad "readonly check: $1"; else ok "readonly check: $1"; fi
}
if python3 "$here/online/check-readonly-code.py" >/dev/null; then ok "readonly check: app passes"; else bad "readonly check: app passes"; fi
ro 'store call without IndexStore $store' lib/Online/Index.php 's/private IndexStore \$store,/private \\OCP\\Files\\Folder $store,/'
ro 'IndexStore with the mount manager' lib/Online/IndexStore.php 's/^use OCP\\Lock\\LockedException;/use OCP\\Lock\\LockedException;\nuse OCP\\Files\\Mount\\IMountManager;/'
ro 'IndexStore with the lazy root folder' lib/Online/IndexStore.php 's/^use OCP\\Lock\\LockedException;/use OCP\\Lock\\LockedException;\nuse OCP\\Files\\ILazyRootFolder;/'
ro 'IndexStore with app data of another app' lib/Online/IndexStore.php "s/->get('note4all')/->get('files')/"
# Editing (0.4): NoteWriter is the only writer, with exactly one putContent and one newFile; the readers stay read only.
ro 'NoteWriter deletes twice' lib/Online/NoteWriter.php 's/\$f = \$dir->newFile(\$name, \$content);/$f = $dir->newFile($name, $content); $f->delete();/'
ro 'NoteWriter writes twice' lib/Online/NoteWriter.php 's/\$file->putContent(\$content);/$file->putContent($content); $file->putContent($content);/'
ro 'NoteWriter with the root folder' lib/Online/NoteWriter.php 's/^use OCP\\Files\\File;/use OCP\\Files\\File;\nuse OCP\\Files\\IRootFolder;/'
ro 'NoteWriter with a PHP file function' lib/Online/NoteWriter.php 's/\$file->putContent(\$content);/file_put_contents(\x27\/tmp\/x\x27, $content); $file->putContent($content);/'
ro 'NoteWriter locks a file twice' lib/Online/NoteWriter.php 's/\$file->putContent(\$content);/$file->lock(2); $file->putContent($content);/'
ro 'NoteWriter deletes outside removeTag' lib/Online/NoteWriter.php 's/\$f = \$dir->newFile(\$name, \$content);/$f = $dir->newFile($name, $content); $this->deleteLink($f);/'
ro 'NoteWriter deletes a blob outside the pending clean-up' lib/Online/NoteWriter.php 's/\$f = \$dir->newFile(\$name, \$content);/$f = $dir->newFile($name, $content); $this->deleteBlob($f);/'
ro 'pending clean-up without the item check' lib/Online/NoteWriter.php '/function dropPendingBlob/,/^\t}$/ s/nodeExists(\$rid \. .\.md.)/nodeExists($rid)/'
ro 'WriteController with a PHP file function' lib/Controller/WriteController.php 's/^use OCP\\IRequest;/use OCP\\IRequest;\nfunction n4aX() { return file_get_contents(\x27\/etc\/passwd\x27); }/'
ro 'TestController writes (export)' lib/Controller/TestController.php 's/\$out = fopen(\x27php:\/\/temp\x27, \x27w+b\x27);/$out = fopen(\x27\/tmp\/n4a.zip\x27, \x27w+b\x27);/'
ro 'ZipWriter opens a file' lib/Online/ZipWriter.php 's/fwrite(\$this->out, \$s);/fwrite($this->out, $s); fopen(\x27\/tmp\/x\x27, \x27a\x27);/'
ro 'reader writes (Index putContent)' lib/Online/Index.php 's/\$h = \$file->fopen(\x27r\x27);/$file->putContent(\x27\x27); $h = $file->fopen(\x27r\x27);/'
ro 'EditController reaches the Index' lib/Controller/EditController.php 's/^use OCA\\Note4All\\Online\\NoteWriter;/use OCA\\Note4All\\Online\\NoteWriter;\nuse OCA\\Note4All\\Online\\Index;/'
ro 'ShareController uses NoteWriter' lib/Controller/ShareController.php 's/^use OCP\\AppFramework\\Controller;/use OCP\\AppFramework\\Controller;\nuse OCA\\Note4All\\Online\\NoteWriter;/'
ro 'edit route on a shared link' appinfo/routes.php "s|\['name' => 'share#note', 'url' => '/s/{token}/n/{ref}', 'verb' => 'GET'\],|['name' => 'share#note', 'url' => '/s/{token}/n/{ref}', 'verb' => 'GET'],\n\t\t['name' => 'edit#save', 'url' => '/s/{token}/n/{id}', 'verb' => 'POST'],|"
ro 'edit route without the id rule' appinfo/routes.php "s|'url' => '/online/api/note/{id}', 'verb' => 'POST', 'requirements' => \['id' => '\[0-9a-f\]{32}'\]\]|'url' => '/online/api/note/{id}', 'verb' => 'POST']|"
ro 'TestController locks a file' lib/Controller/TestController.php 's/\$this->locks->acquireLock(\$key, /$this->locks->acquireLock($uid, /'
ro 'TestController writes through the lock provider' lib/Controller/TestController.php 's/\$idx = \$this->index->load(\$uid);/$this->index->putContent(""); $idx = $this->index->load($uid);/'
# The web app icons (PWA) are read from img/pwa/ only: another path is a file read the check must catch.
ro 'icon read from another path' lib/Controller/OnlineController.php "s|__DIR__ . '/../../img/pwa/' . \$name|__DIR__ . '/../../img/' . \$name|"
# 0.6 B11: savePrefs may check the default notebook (usableFolder), but that check only reads the index.
ro 'usableFolder writes' lib/Controller/OnlineController.php '/function usableFolder/,/^\t}$/ s/\$idx = \$this->load(\$uid);/$this->settings->setLayout($uid, []); $idx = $this->load($uid);/'
ro 'usableFolder without the id rule' lib/Controller/OnlineController.php '/function usableFolder/,/^\t}$/ s/if (!preg_match(.*/if (false) {/'
# CI (tests/ci-integration.sh) runs every unit, static and container check that run.sh runs: a check only in run.sh
# would never guard a push (critic 0.5 merge: unit-struct, unit-export, check-write were left out).
ci_missing() { # $1 = run.sh, $2 = ci-integration.sh
	# Opt-in checks of run.sh are left out: those behind `if [[ -n ${PW:-} && -n ${CHROME:-} ]]` (a browser; CI has no
	# pinned Chromium) and behind JOPLIN_SYNC (a real Joplin client in its own container). They are recognised by that
	# guard on their line in run.sh, not by name, so a new browser check needs no entry here (0.6: quick, robust).
	grep -vE '^[[:space:]]*#|^if \[\[ -n \$\{(PW|JOPLIN_SYNC):-\}' "$1" \
		| grep -oE '(php tests/[a-z/-]+\.php|python3 tests/online/[a-z-]+\.py|tests/(online|share)/[a-z-]+\.sh)' | sort -u | while read -r c; do
		grep -qF -- "$c" "$2" || echo "$c"
	done
}
m=$(ci_missing "$here/run.sh" "$here/ci-integration.sh")
if [[ -z $m ]]; then ok "ci-integration.sh runs every check of run.sh"; else bad "ci-integration.sh runs every check of run.sh, missing: $(tr '\n' ' ' <<<"$m")"; fi
sed '/unit-writer.php/d' "$here/ci-integration.sh" > "$tmp/ci-less.sh"
if ci_missing "$here/run.sh" "$tmp/ci-less.sh" | grep -qx "php tests/online/unit-writer.php"; then ok "ci coverage check catches a left-out check"; else bad "ci coverage check catches a left-out check"; fi
sed 's/^if \[\[ -n \${PW:-} && -n \${CHROME:-} \]\]; then \(CONTAINER=\$C NC=\$NC SHOTS=\${SHOTS:+\$SHOTS\/quick} tests\/online\/check-quick-browser.sh\); fi$/\1/' "$here/run.sh" > "$tmp/run-unguarded.sh"
if ! cmp -s "$here/run.sh" "$tmp/run-unguarded.sh" && ci_missing "$tmp/run-unguarded.sh" "$here/ci-integration.sh" | grep -qx "tests/online/check-quick-browser.sh"; then
	ok "ci coverage check: a browser check without its guard must be in CI"; else bad "ci coverage check: a browser check without its guard must be in CI"; fi
exit $fails
