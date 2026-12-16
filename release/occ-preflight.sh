#!/bin/bash
# Checks before signing that occ of the given Nextcloud server runs here, with a clear message instead of occ's
# "Environment not properly prepared": PHP 8.2 or newer, the PHP modules Nextcloud needs, a PHP database driver
# (Nextcloud refuses to start without one, even for `integrity:sign-app`), and `occ status` itself.
# Usage: NC_SERVER_DIR=<nextcloud folder> [PHP=php] release/occ-preflight.sh
set -euo pipefail
PHP=${PHP:-php}; NC=${NC_SERVER_DIR:?NC_SERVER_DIR missing}
die() { echo "occ-preflight: $*" >&2; exit 1; }
command -v "$PHP" >/dev/null || die "PHP command '$PHP' not found (install php8.3-cli)"
ver=$("$PHP" -r 'echo PHP_VERSION;')
[[ $(printf '%s\n8.2\n' "${ver%%-*}" | sort -V | head -1) == 8.2 ]] || die "PHP $ver is too old (Nextcloud 33 needs 8.2 or newer)"
ext=,$("$PHP" -r 'echo strtolower(implode(",", get_loaded_extensions()));'),
[[ $ext == *,pdo_sqlite,* || $ext == *,pdo_mysql,* || $ext == *,pdo_pgsql,* ]] \
	|| die "no PHP database driver (pdo_sqlite, pdo_mysql or pdo_pgsql); install php8.3-sqlite3"
miss=()
for m in ctype curl dom gd json mbstring openssl posix simplexml xml xmlreader xmlwriter zip zlib; do
	[[ $ext == *,$m,* ]] || miss+=("$m")
done
(( ${#miss[@]} == 0 )) || die "PHP modules missing: ${miss[*]} (install php8.3-xml php8.3-mbstring php8.3-zip php8.3-gd php8.3-curl)"
out=$("$PHP" "$NC/occ" status --output=json 2>&1) || die "occ does not run: $(tr '\n' ' ' <<<"$out" | cut -c1-500)"
echo "occ-preflight: PHP $ver, occ ok: $(tr -d '\n' <<<"$out" | cut -c1-200)"
