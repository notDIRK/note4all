#!/bin/bash
# Checks the published web app release (webapp-v...) against the pinned manifest asset-manifest.txt (name, size,
# SHA-256 of each of its files: the build, build.sh, the source patch, notdirk.patch, BUILDINFO.txt, README.md,
# LICENSE, THIRD-PARTY-LICENSES.md), so the check stays valid whatever changes later in this folder.
# Prints "asset release: OK" and exits 0, otherwise names what is wrong and exits 1.
# Usage: webapp-build/check-asset-release.sh [base URL]   download every file, check size and SHA-256
#        webapp-build/check-asset-release.sh --api        ask GitHub (gh api): exactly the manifest's assets (name,
#                                                         size, digest), published, pre-release, tag commit on main
#   ASSET_MANIFEST  other manifest (tests)
set -euo pipefail
H=$(cd "$(dirname "$0")" && pwd)
# shellcheck source=webapp.conf
. "$H/webapp.conf"
MAN=${ASSET_MANIFEST:-$H/asset-manifest.txt}
REPO=notDIRK/note4all
if [[ ${1:-} == --api ]]; then
	T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
	gh api "repos/$REPO/releases/tags/$WEBAPP_RELEASE" > "$T/release.json"
	gh api "repos/$REPO/git/ref/tags/$WEBAPP_RELEASE" > "$T/ref.json"
	sha=$(python3 -I -c 'import json,sys; print(json.load(open(sys.argv[1]))["object"]["sha"])' "$T/ref.json")
	gh api "repos/$REPO/compare/$sha...main" > "$T/compare.json"
	exec python3 -I - "$MAN" "$T" "$WEBAPP_RELEASE" <<'PY'
import json, sys
man, t, tag = sys.argv[1:4]
want = {n: (int(s), d) for n, s, d in (l.split() for l in open(man) if l.strip())}
rel = json.load(open(f'{t}/release.json'))
got = {a['name']: (a['size'], a.get('digest')) for a in rel.get('assets', [])}
errs = []
for n in sorted(set(want) - set(got)):
    errs.append(f'asset {n} missing')
for n in sorted(set(got) - set(want)):
    errs.append(f'unexpected asset {n}')
for n in sorted(set(want) & set(got)):
    if got[n] != want[n]:
        errs.append(f'asset {n}: size/digest {got[n]} is not {want[n]}')
if rel.get('draft'):
    errs.append('release is a draft (not published)')
if not rel.get('prerelease'):
    errs.append('release is not marked as pre-release')
if rel.get('tag_name') != tag:
    errs.append(f"tag {rel.get('tag_name')} is not {tag}")
st = json.load(open(f'{t}/compare.json')).get('status')
if st not in ('identical', 'ahead'):
    errs.append(f'tag commit is not on main (compare: {st})')
for e in errs:
    print('asset release API:', e, file=sys.stderr)
if errs:
    sys.exit('asset release API: NOT OK')
print(f"asset release API: OK ({len(got)} assets = manifest, pre-release, tag on main, immutable={rel.get('immutable')})")
PY
fi
BASE=${1:-https://github.com/$REPO/releases/download/$WEBAPP_RELEASE}
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
fail=0; n=0
while read -r name size digest; do
	[[ -n $name ]] || continue
	n=$((n + 1))
	"$H/fetch-asset.sh" "$BASE/$name" "${digest#sha256:}" "$size" "$T/$name" >/dev/null 2>"$T/err" \
		|| { echo "asset release: $name: $(tail -1 "$T/err")" >&2; fail=1; }
done < "$MAN"
(( fail == 0 )) || { echo "asset release: NOT OK ($BASE)" >&2; exit 1; }
echo "asset release: OK ($n files = $(basename "$MAN"), $BASE)"
