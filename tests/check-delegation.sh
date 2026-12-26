#!/bin/bash
# Delegated administration: an account of a group the admin delegated the Note4ALL admin setting to
# (Administration settings > Administration privileges, or `occ admin-delegation:add`) is treated as an admin of
# Note4ALL exactly there: the setup notice links it to the settings, it can open and save them. An account without
# that right sees neither. The opt-in to the Nextcloud address itself (shared origin, weaker isolation) stays with
# the admins: a delegated account sets the notes address, not the opt-in. Only display and rights; no notes data is
# touched.
# Usage: CONTAINER=nc-v33 NC=http://127.0.0.1:8183 ENVFILE=<file with NC_USER/NC_PASS (not an admin)> \
#        ADMINENV=<file with ADMIN_PASS> tests/check-delegation.sh
# The check creates a group and an account of its own (random password, never printed) and removes them at the end;
# the app's config is restored.
# The test containers are shared: this check changes the app's config of the whole instance (and restores it). It
# takes the lock /tmp/note4all-config-test.lock in the container and refuses to start while another check holds it
# (a check that was killed leaves it: docker exec <container> rmdir /tmp/note4all-config-test.lock).
set -u
NC=${NC:?NC missing}; C=${CONTAINER:?CONTAINER missing}
. "${ENVFILE:?ENVFILE missing}"; . "${ADMINENV:?ADMINENV missing}"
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
old_notes=$(get_cfg notes_origin); old_shared=$(get_cfg shared_origin); old_main=$(get_cfg main_origin); old_web=$(get_cfg webapp_enabled)
GW=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$C")
cleanup() {
	if [[ -z ${locked:-} ]]; then rm -rf "$tmp"; return; fi # not ours: touch nothing
	occ admin-delegation:remove "$SETTING" "$G"; occ user:delete "$DU"; occ group:delete "$G"
	set_cfg notes_origin "$old_notes"; set_cfg shared_origin "$old_shared"; set_cfg main_origin "$old_main"; set_cfg webapp_enabled "$old_web"
	occ security:bruteforce:reset "$GW"; rm -rf "$tmp"
	docker exec "$C" rmdir "$LOCK" 2>/dev/null
}
trap cleanup EXIT
LOCK=/tmp/note4all-config-test.lock; locked=
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
# The setup notice belongs to the web app (0.6: off unless the admin switches it on).
set_cfg webapp_enabled yes
# Leftovers of an interrupted run.
occ admin-delegation:remove "$SETTING" "$G"; occ user:delete "$DU"; occ group:delete "$G"
occ group:add "$G"
docker exec -u www-data -e OC_PASS="$DP" "$C" php occ user:add --password-from-env --group="$G" "$DU" >/dev/null 2>&1 \
	|| { no "setup: account $DU"; exit 1; }
occ admin-delegation:add "$SETTING" "$G" && ok "setup: the Note4ALL admin setting can be delegated" || no "setup: the Note4ALL admin setting cannot be delegated"
DEL=(-u "$DU:$DP"); AUTH=(-u "$NC_USER:$NC_PASS"); ADM=(-u "admin:$ADMIN_PASS")
# A second name of this Nextcloud in trusted_domains (tests/check-origin.sh), as an https notes address.
NOTESS="https://notes.n4a.test:${NC##*:}"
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

# 3 Saving: the delegated account may set the notes address, the plain account nothing (config unchanged).
loc=$(post DEL -o /dev/null -D - --data-urlencode "notes_origin=$NOTESS" "$NC/$A/settings" | tr -d '\r' | grep -i '^location:')
sleep 4
[[ $loc == *n4a=saved* && $(get_cfg notes_origin) == "$NOTESS" ]] && ok "delegated: can save the notes address" || no "delegated: save refused (${loc:-no redirect}, notes_origin=$(get_cfg notes_origin))"
set_cfg notes_origin ''; set_cfg main_origin ''; set_cfg shared_origin ''; sleep 4
s=$(post AUTH -o /dev/null -w '%{http_code}' --data-urlencode "notes_origin=" --data-urlencode "shared_origin=yes" "$NC/$A/settings")
sleep 4
[[ $s != 303 && $(get_cfg shared_origin) != yes ]] && ok "plain account: cannot save ($s)" || no "plain account: saved ($s)"
set_cfg shared_origin ''; sleep 4

# 3b The opt-in (shared origin) is the admins' decision: a delegated account can neither switch it on nor, by saving
#    the page, off; the page shows it disabled to them. The admin can.
b=$(c "${DEL[@]}" "$NC/index.php/settings/admin/note4all")
grep -q 'id="n4a-shared"[^>]*disabled' <<<"$b" && ok "delegated: opt-in shown disabled" || no "delegated: opt-in checkbox enabled"
grep -q 'id="n4a-shared"[^>]*disabled' <<<"$(c "${ADM[@]}" "$NC/index.php/settings/admin/note4all")" && no "admin: opt-in disabled" || ok "admin: opt-in enabled"
post DEL -o /dev/null --data-urlencode "notes_origin=" --data-urlencode "shared_origin=yes" "$NC/$A/settings"; sleep 4
[[ -z $(get_cfg shared_origin) || $(get_cfg shared_origin) == no ]] && ok "delegated: cannot switch the opt-in on" || no "delegated: switched the opt-in on"
set_cfg shared_origin yes; sleep 4
post DEL -o /dev/null --data-urlencode "notes_origin=" "$NC/$A/settings"; sleep 4
[[ $(get_cfg shared_origin) == yes ]] && ok "delegated: saving the page leaves the admin's opt-in on" || no "delegated: opt-in switched off ($(get_cfg shared_origin))"
set_cfg shared_origin ''; sleep 4
post ADM -o /dev/null --data-urlencode "notes_origin=" --data-urlencode "shared_origin=yes" "$NC/$A/settings"; sleep 4
[[ $(get_cfg shared_origin) == yes ]] && ok "admin: can switch the opt-in on" || no "admin: opt-in not saved"
set_cfg shared_origin ''; sleep 4

# 3c Share by link (0.3): the delegated account sees and saves the share settings and can delete all links; the
#    plain account can do neither. The share settings are restored.
SKEYS=(share_enabled share_groups share_default_days share_max_days share_password_required share_folders share_tags share_max_per_user)
declare -A sold; for k in "${SKEYS[@]}"; do sold[$k]=$(get_cfg "$k"); done
grep -q 'name="share_max_days"' <<<"$(c "${DEL[@]}" "$NC/index.php/settings/admin/note4all")" \
	&& ok "delegated: share settings shown" || no "delegated: share settings missing"
loc=$(post DEL -o /dev/null -D - --data-urlencode share_enabled=no --data-urlencode share_default_days=3 \
	--data-urlencode share_max_days=33 --data-urlencode share_max_per_user=7 "$NC/$A/settings/share" | tr -d '\r' | grep -i '^location:')
sleep 4
[[ $loc == *n4a-share=saved* && $(get_cfg share_max_days) == 33 ]] && ok "delegated: can save the share settings" || no "delegated: share settings not saved (${loc:-no redirect})"
s=$(post AUTH -o /dev/null -w '%{http_code}' --data-urlencode share_default_days=4 --data-urlencode share_max_days=44 \
	--data-urlencode share_max_per_user=7 "$NC/$A/settings/share"); sleep 4
[[ $s == 403 && $(get_cfg share_max_days) == 33 ]] && ok "plain account: cannot save the share settings ($s)" || no "plain account: share settings ($s)"
s=$(post AUTH -o /dev/null -w '%{http_code}' --data-urlencode confirm=yes "$NC/$A/settings/share/delete")
[[ $s == 403 ]] && ok "plain account: cannot delete all links ($s)" || no "plain account: delete all links ($s)"
s=$(post DEL -o /dev/null -w '%{http_code}' --data-urlencode confirm=yes "$NC/$A/settings/share/delete")
[[ $s == 303 ]] && ok "delegated: can delete all links ($s)" || no "delegated: cannot delete all links ($s)"
for k in "${SKEYS[@]}"; do set_cfg "$k" "${sold[$k]}"; done

# 4 The right is exactly this setting: delegation of another admin setting does not count.
occ admin-delegation:remove "$SETTING" "$G"
occ admin-delegation:add 'OCA\Settings\Settings\Admin\Server' "$G"; sleep 1
b=$(c "${DEL[@]}" "$NC/$A/")
grep -q 'n4a-notice-setup' <<<"$b" && ! grep -q 'settings/admin/note4all' <<<"$b" \
	&& ok "other delegation: setup notice without the Note4ALL admin hint" || no "other delegation: Note4ALL admin hint (or no notice)"
s=$(post DEL -o /dev/null -w '%{http_code}' --data-urlencode "notes_origin=" --data-urlencode "shared_origin=yes" "$NC/$A/settings")
sleep 4
[[ $s != 303 && $(get_cfg shared_origin) != yes ]] && ok "other delegation: cannot save ($s)" || no "other delegation: saved ($s)"
occ admin-delegation:remove 'OCA\Settings\Settings\Admin\Server' "$G"

echo "$( [[ $fail == 0 ]] && echo done || echo FAILED )"
exit $fail
