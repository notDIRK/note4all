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
exit $fails
