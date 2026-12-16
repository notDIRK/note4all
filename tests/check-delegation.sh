#!/bin/bash
# Delegated administration (D-bb0): an account of a group the admin delegated the Note4ALL admin setting to
# (Administration settings > Administration privileges, or `occ admin-delegation:add`) is treated as an admin of
# Note4ALL exactly there: the setup notice links it to the settings, it can open and save them. An account without
# that right sees neither. Only display and rights; no notes data is touched.
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 ENVFILE=<file with NC_USER/NC_PASS (not an admin)> tests/check-delegation.sh
# The check creates a group and an account of its own (random password, never printed) and removes them at the end;
# the app's config is restored.
set -u
NC=${NC:?NC missing}; C=${CONTAINER:?CONTAINER missing}
. "${ENVFILE:?ENVFILE missing}"
fail=0
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; fail=1; }
tmp=$(mktemp -d)
c() { curl -s "$@"; }
occ() { docker exec -u www-data "$C" php occ "$@" >/dev/null 2>&1; }
get_cfg() { docker exec -u www-data "$C" php occ config:app:get note4all "$1" 2>/dev/null; }
set_cfg() { if [[ -n $2 ]]; then occ config:app:set note4all "$1" --value="$2"; else occ config:app:delete note4all "$1"; fi; }
A="index.php/apps/note4all"
G=n4a-delegated; DU=n4a-delegate; DP="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
SETTING='OCA\Note4All\Settings\Admin'
old_notes=$(get_cfg notes_origin); old_shared=$(get_cfg shared_origin); old_main=$(get_cfg main_origin)
GW=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$C")
cleanup() {
	occ admin-delegation:remove "$SETTING" "$G"; occ user:delete "$DU"; occ group:delete "$G"
	set_cfg notes_origin "$old_notes"; set_cfg shared_origin "$old_shared"; set_cfg main_origin "$old_main"
	occ security:bruteforce:reset "$GW"; rm -rf "$tmp"
}
trap cleanup EXIT
cleanup; tmp=$(mktemp -d)
occ group:add "$G"
docker exec -u www-data -e OC_PASS="$DP" "$C" php occ user:add --password-from-env --group="$G" "$DU" >/dev/null 2>&1 \
	|| { no "setup: account $DU"; exit 1; }
occ admin-delegation:add "$SETTING" "$G" && ok "setup: the Note4ALL admin setting can be delegated" || no "setup: the Note4ALL admin setting cannot be delegated"
DEL=(-u "$DU:$DP"); AUTH=(-u "$NC_USER:$NC_PASS")
# Mode "off" (no notes address, no opt-in): the entry shows the setup notice.
set_cfg notes_origin ''; set_cfg shared_origin ''; set_cfg main_origin ''; sleep 4
post() { local who=$1 jar="$tmp/csrf-$1"; shift; local -n cred=$who; rm -f "$jar"
	local t; t=$(c "${cred[@]}" -c "$jar" -b "$jar" "$NC/index.php/csrftoken" | sed -n 's/.*"token":"\([^"]*\)".*/\1/p')
	c "${cred[@]}" -c "$jar" -b "$jar" -H "requesttoken: $t" -X POST "$@"; }

# 1 Setup notice: the delegated account gets the admin hint with the settings link, the plain account does not.
b=$(c "${DEL[@]}" "$NC/$A/")
grep -q 'n4a-notice-setup' <<<"$b" && grep -q 'settings/admin/note4all' <<<"$b" && grep -q 'n4a-box' <<<"$b" \
	&& ok "delegated: setup notice links to the Note4ALL settings" || no "delegated: setup notice without the settings link"
grep -q 'Please ask your admin' <<<"$b" && no "delegated: told to ask the admin" || ok "delegated: not told to ask the admin"
b=$(c "${AUTH[@]}" "$NC/$A/")
grep -q 'n4a-notice-setup' <<<"$b" && ! grep -q 'settings/admin/note4all' <<<"$b" && grep -q 'Please ask your admin' <<<"$b" \
	&& ok "plain account: setup notice without settings link" || no "plain account: notice has the admin link or is missing"

# 2 The settings page: open for the delegated account (both fields), not for the plain account.
b=$(c "${DEL[@]}" "$NC/index.php/settings/admin/note4all")
grep -q 'name="notes_origin"' <<<"$b" && grep -q 'name="shared_origin"' <<<"$b" \
	&& ok "delegated: Note4ALL settings page with both fields" || no "delegated: settings page not shown"
b=$(c "${AUTH[@]}" "$NC/index.php/settings/admin/note4all")
grep -q 'name="notes_origin"' <<<"$b" && no "plain account: settings page shown" || ok "plain account: no settings page"

# 3 Saving: the delegated account may, the plain account may not (config unchanged).
loc=$(post DEL -o /dev/null -D - --data-urlencode "notes_origin=" --data-urlencode "shared_origin=yes" "$NC/$A/settings" | tr -d '\r' | grep -i '^location:')
sleep 4
[[ $loc == *n4a=saved* && $(get_cfg shared_origin) == yes ]] && ok "delegated: can save the Note4ALL settings" || no "delegated: save refused (${loc:-no redirect}, shared_origin=$(get_cfg shared_origin))"
set_cfg shared_origin ''; sleep 4
s=$(post AUTH -o /dev/null -w '%{http_code}' --data-urlencode "notes_origin=" --data-urlencode "shared_origin=yes" "$NC/$A/settings")
sleep 4
[[ $s != 303 && -z $(get_cfg shared_origin) ]] && ok "plain account: cannot save ($s)" || no "plain account: saved ($s)"
set_cfg shared_origin ''; sleep 4

# 4 The right is exactly this setting: delegation of another admin setting does not count.
occ admin-delegation:remove "$SETTING" "$G"
occ admin-delegation:add 'OCA\Settings\Settings\Admin\Server' "$G"; sleep 1
b=$(c "${DEL[@]}" "$NC/$A/")
grep -q 'n4a-notice-setup' <<<"$b" && ! grep -q 'settings/admin/note4all' <<<"$b" \
	&& ok "other delegation: setup notice without the Note4ALL admin hint" || no "other delegation: Note4ALL admin hint (or no notice)"
s=$(post DEL -o /dev/null -w '%{http_code}' --data-urlencode "notes_origin=" --data-urlencode "shared_origin=yes" "$NC/$A/settings")
sleep 4
[[ $s != 303 && -z $(get_cfg shared_origin) ]] && ok "other delegation: cannot save ($s)" || no "other delegation: saved ($s)"
occ admin-delegation:remove 'OCA\Settings\Settings\Admin\Server' "$G"

echo "$( [[ $fail == 0 ]] && echo done || echo FAILED )"
exit $fail
