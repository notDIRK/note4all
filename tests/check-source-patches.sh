#!/bin/bash
# Checks the source patches of the web app build (webapp-build/patches/0002-*.py, 0003-*.py) on the upstream source,
# without installing anything: they apply, are idempotent, refuse a missing or doubled anchor without touching the
# file, only add code (0003: plus the one line that reports the total), and their logic does what they say
# (tests/check-source-patches.mjs: no welcome items under Note4ALL; the basic delta returns exactly the same items and
# context as upstream, the progress gets a fixed total).
# Usage: tests/check-source-patches.sh <joplin source at the build's tag, e.g. git clone --depth 1 --branch v3.7.24>
# Needs python3, git, node >= 22.18 (runs TypeScript extracts with type stripping).
set -u
REPO=$(cd "$(dirname "$0")/.." && pwd)
SRC=$(cd "${1:?joplin source dir missing}" && pwd)
P=$REPO/webapp-build/patches
fail=0
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; fail=1; }
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
BST=packages/app-mobile/utils/buildStartupTasks.ts
FA=packages/lib/file-api.ts
SY=packages/lib/Synchronizer.ts
WU=packages/lib/WelcomeUtils.ts
# Fresh copy of the files a patch touches, in their upstream paths (patches run from the source root, as in build.sh).
fresh() { rm -rf "$tmp/w"; mkdir -p "$tmp/w"; for f in "$@"; do mkdir -p "$tmp/w/$(dirname "$f")"; cp "$SRC/$f" "$tmp/w/$f"; done; }
sums() { (cd "$tmp/w" && sha256sum "$@"); }
run() { (cd "$tmp/w" && python3 -I "$1" >"$tmp/out" 2>&1); }
# Lines a patch removed from a file (diff against upstream); the caller says which ones are allowed.
removed() { diff "$SRC/$1" "$tmp/w/$1" | sed -n 's/^< //p'; }
added() { diff "$SRC/$1" "$tmp/w/$1" | sed -n 's/^> //p'; }

check_patch() { # name, patch file, anchor text, file with the anchor, files...
	local name=$1 pf=$2 anchor=$3 af=$4; shift 4
	[[ -f $pf ]] || { no "$name: patch file missing"; return 1; }
	fresh "$@"; run "$pf" && ok "$name: applies" || { no "$name: does not apply: $(cat "$tmp/out")"; return 1; }
	local s1; s1=$(sums "$@"); cp -r "$tmp/w" "$tmp/patched"
	run "$pf" && [[ $(sums "$@") == "$s1" ]] && ok "$name: idempotent (second run changes nothing)" || no "$name: second run changed files or failed"
	# Missing anchor: refused, nothing written.
	fresh "$@"; python3 -I - "$tmp/w/$af" "$anchor" <<<'import sys,pathlib; p=pathlib.Path(sys.argv[1]); s=p.read_text(); assert sys.argv[2] in s; p.write_text(s.replace(sys.argv[2], "/* gone */"))'
	local s0; s0=$(sums "$@")
	! run "$pf" && [[ $(sums "$@") == "$s0" ]] && ok "$name: missing anchor refused, files untouched" || no "$name: missing anchor not refused"
	fresh "$@"; python3 -I - "$tmp/w/$af" "$anchor" <<<'import sys,pathlib; p=pathlib.Path(sys.argv[1]); s=p.read_text(); p.write_text(s.replace(sys.argv[2], sys.argv[2] + "\n" + sys.argv[2], 1))'
	s0=$(sums "$@")
	! run "$pf" && [[ $(sums "$@") == "$s0" ]] && ok "$name: doubled anchor refused, files untouched" || no "$name: doubled anchor not refused"
	rm -rf "$tmp/w"; mv "$tmp/patched" "$tmp/w"
}

# --- 0002: no welcome notebook/notes under Note4ALL (D-bb1)
P2=$(ls "$P"/0002-*.py 2>/dev/null | head -1)
if check_patch 0002 "${P2:-$P/0002-missing.py}" "	addTask('buildStartupTasks/set up welcome utils', async () => {" "$BST" "$BST"; then
	[[ -z $(removed "$BST") ]] && ok "0002: only adds lines" || no "0002: removes lines: $(removed "$BST")"
	a=$(added "$BST")
	grep -qE 'Folder\.|Note\.|Resource\.|delete|\.save\(|batchDelete|permanentlyDelete' <<<"$a" \
		&& no "0002: added code touches notes/notebooks" || ok "0002: added code touches no notes or notebooks (only the setting welcome.enabled)"
	grep -q "Setting.setValue('welcome.enabled', false)" <<<"$a" && grep -q 'ndConfig' <<<"$a" \
		&& ok "0002: switches welcome.enabled off only with window.ndConfig" || no "0002: expected code missing"
	n=$(grep -n "buildStartupTasks/no welcome notes under Note4ALL" "$tmp/w/$BST" | cut -d: -f1)
	w=$(grep -n "buildStartupTasks/set up welcome utils" "$tmp/w/$BST" | cut -d: -f1)
	u=$(grep -n "buildStartupTasks/setUpSettings" "$tmp/w/$BST" | cut -d: -f1)
	[[ -n $n && -n $w && -n $u && $u -lt $n && $n -lt $w ]] && ok "0002: task runs after the settings are loaded and before the welcome items" || no "0002: task order ($u/$n/$w)"
	cp "$tmp/w/$BST" "$tmp/bst-patched.ts"
fi

# --- 0003: fixed total for "Fetched items: x/y" (D-bb2)
P3=$(ls "$P"/0003-*.py 2>/dev/null | head -1)
if check_patch 0003 "${P3:-$P/0003-missing.py}" "		output = output.concat(deletedItems);" "$FA" "$FA" "$SY" \
	&& check_patch 0003 "${P3:-$P/0003-missing.py}" "this.logSyncOperation('fetchingTotal', null, null, 'Fetching delta items from sync target', remotes.length);" "$SY" "$FA" "$SY"; then
	[[ -z $(removed "$FA") ]] && ok "0003: file-api.ts only gains lines" || no "0003: file-api.ts loses lines: $(removed "$FA")"
	r=$(removed "$SY")
	[[ $(wc -l <<<"$r") == 1 && $r == *"logSyncOperation('fetchingTotal'"*"remotes.length);" ]] \
		&& ok "0003: Synchronizer.ts changes only the line that reports the total" || no "0003: Synchronizer.ts removes: $r"
	a=$(added "$FA")
	grep -qE 'newContext\.[a-zA-Z]+ *([-+*/|&]|\?\?)?=[^=]|newContext\.[a-zA-Z]+(\+\+|--)|delete newContext|output\.(push|splice|pop|shift)|output = |hasMore *=' <<<"$a" \
		&& no "0003: added code writes the delta context or the items" || ok "0003: added code writes neither delta context nor items"
	cp "$tmp/w/$FA" "$tmp/fa-patched.ts"; cp "$tmp/w/$SY" "$tmp/sy-patched.ts"
fi

# --- Attachments on demand (D-bb5): upstream itself sets sync.resourceDownloadMode=auto on the web app's first start,
# only there (an existing profile keeps its setting); no patch needed, this guards it against upstream changes.
python3 -I - "$SRC/$BST" <<'PY' && ok "upstream: resourceDownloadMode=auto only on first start on the web" || no "upstream: resourceDownloadMode first-start setting changed"
import sys, re
s = open(sys.argv[1]).read()
i = s.index("if (Setting.value('firstStart')) {"); j = s.index("Setting.skipMigrations();", i)
block = s[i:j]
sys.exit(0 if s.count("'sync.resourceDownloadMode'") == 1 and re.search(r"if \(shim\.mobilePlatform\(\) === 'web'\) \{[^}]*Setting\.setValue\('sync\.resourceDownloadMode', 'auto'\)", block) else 1)
PY

# --- Logic (both patches), on extracts of upstream and patched source.
if [[ -f $tmp/bst-patched.ts && -f $tmp/fa-patched.ts ]]; then
	node "$REPO/tests/check-source-patches.mjs" "$SRC/$WU" "$tmp/bst-patched.ts" "$SRC/$FA" "$tmp/fa-patched.ts" "$tmp/sy-patched.ts" "$tmp" || fail=1
else
	no "logic checks not run (a patch did not apply)"
fi
echo "$( [[ $fail == 0 ]] && echo done || echo FAILED )"
exit $fail
