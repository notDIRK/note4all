#!/bin/bash
# Joplin-Web-App aus dem Quelltext bauen, mit notDIRK-Patches (Note4ALL).
# Aufruf:  ./build.sh <upstream-ref> [ausgabeverzeichnis]
#          ./build.sh --list-patches   (nennt die Quell-Patches, die angewendet wuerden, und endet)
#   upstream-ref: Tag/Branch/Commit von github.com/laurent22/joplin, z. B. v3.7.24
# Quell-Patches: patches/NNNN-*.py (Repository) oder NNNN-*.py neben build.sh (Dateien des Web-App-Releases).
# Laeuft NUR in einer abgeschotteten Wegwerf-Umgebung (Installationsskripte der Pakete laufen!),
# nie auf einem Arbeitsrechner. Benoetigt: git, python3, build-essential, rsync, Node >= engines.node aus package.json.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
shopt -s nullglob
PATCHES=("$HERE"/patches/[0-9][0-9][0-9][0-9]-*.py)
(( ${#PATCHES[@]} )) || PATCHES=("$HERE"/[0-9][0-9][0-9][0-9]-*.py)
shopt -u nullglob
(( ${#PATCHES[@]} )) || { echo "FEHLER: no source patch (patches/NNNN-*.py or NNNN-*.py next to build.sh)" >&2; exit 1; }
if [[ ${1:-} == --list-patches ]]; then for p in "${PATCHES[@]}"; do basename "$p"; done; exit 0; fi
REF="${1:?upstream-ref fehlt}"
[[ $REF != -* ]] || { echo "FEHLER: unbekannte Option $REF" >&2; exit 1; }
OUT="${2:-$PWD/out}"
WORK="${WORK:-$PWD/joplin}"
mkdir -p "$OUT"
LOG="$OUT/build.log"
exec > >(tee -a "$LOG") 2>&1
echo "== $(date -Is) build $REF"
if [ ! -d "$WORK/.git" ]; then git clone --filter=blob:none https://github.com/laurent22/joplin.git "$WORK"; fi
cd "$WORK"
git fetch --tags origin
git checkout -q --force "$REF"
git clean -fdxq -e node_modules
COMMIT="$(git rev-parse HEAD)"
echo "upstream commit: $COMMIT"
for p in "${PATCHES[@]}"; do echo "patch: $(basename "$p")"; python3 "$p"; done
git diff > "$OUT/notdirk.patch"
echo "node $(node --version)"
corepack enable
yarn --version
yarn install --immutable
cd packages/app-mobile
yarn web
DIST="$WORK/packages/app-mobile/web/dist"
grep -rlq "preset Nextcloud sync target" "$DIST" || { echo "FEHLER: Patch nicht im Bundle"; exit 1; }
NAME="joplin-web-${REF}-notdirk"
tar -C "$DIST" --sort=name --owner=0 --group=0 --numeric-owner --mtime="@$(git log -1 --format=%ct)" -czf "$OUT/$NAME.tar.gz" .
( cd "$OUT" && sha256sum "$NAME.tar.gz" > "$NAME.tar.gz.sha256" )
printf 'ref=%s\ncommit=%s\nnode=%s\nyarn=%s\nfiles=%s\nbytes=%s\n' "$REF" "$COMMIT" "$(node --version)" "$(yarn --version)" \
  "$(find "$DIST" -type f | wc -l)" "$(du -sb "$DIST" | cut -f1)" > "$OUT/BUILDINFO.txt"
cat "$OUT/BUILDINFO.txt" "$OUT/$NAME.tar.gz.sha256"
echo "== $(date -Is) fertig"
