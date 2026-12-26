#!/bin/bash
# Update test: an app update must not change, lose or add notes. In a Nextcloud test container:
#  1 the old app (OLD_APP, e.g. app/note4all of the previous release with its web app) is installed;
#  2 an account of its own (created here, removed at the end) syncs once in the browser (creates the sync target),
#    then a test collection is put into its sync folder (over 120 items, i.e. several delta pages of 50: nested
#    notebooks, notes, three notes with an attachment each, a tag on three notes) and the browser syncs it in
#    (tests/check-update-browser.js; the browser profile is kept from here on); then, with every sync request
#    blocked, one note is changed in the browser: a local change that is not synced before the update;
#  3 snapshot of the sync folder (every item and attachment: name and SHA-256, i.e. content and updated_time);
#  4 update to this repository's app (app/note4all, version NEW_VERSION set in a copy only) with `occ upgrade`;
#  5 the same browser profile opens the web app again, reloads, syncs;
#  4b the update alone (0.6: one menu entry, the web app behind an admin switch, off by default): the sync folder is
#    byte for byte the same (SHA-256 of every file); the Nextcloud menu has exactly one Note4ALL entry, the online
#    view; the web app is off (entry page: a notice with the way to the online view, no web app files, the sync
#    passthrough refuses); an admin sees the hint how to switch it on once (closed, it does not come back; a user who is
#    no admin never sees it); the admin switches it on in the admin settings (tests/check-update-admin.js): the menu
#    gets the web app entry and the entry page opens the web app again;
#  6 checks: the same items with the same content on the server (nothing deleted, nothing new, so no new welcome
#    items; nothing changed but the note changed locally, which now holds that change), no conflict items, the sync
#    ends without error and deletes nothing, the app shows the same notebooks and notes and the changed note's text;
#  7 a new installation (no earlier version) shows no hint.
# PROBE=delete-note (calibration): deletes a note on the server after the update; the check must then fail.
# Usage: CONTAINER=nc-v35 NC=http://127.0.0.1:8185 [NOTES=http://notes.n4a.test:8185] PW=<playwright-core> \
#        CHROME=<chrome binary> OLD_APP=<old app folder with webapp/> [NEW_VERSION=0.1.3] [KEEP=1] tests/check-update.sh
# Without NOTES the web app runs on the Nextcloud address (shared origin opt-in). The app's config is restored at the
# end; the app stays at the new version (deploy the one you want afterwards). Passwords are generated, never printed.
# The test containers are shared: this check changes the app's config of the whole instance (and restores it). It
# takes the lock /tmp/note4all-config-test.lock in the container and refuses to start while another check holds it
# (a check that was killed leaves it: docker exec <container> rmdir /tmp/note4all-config-test.lock).
set -u
REPO=$(cd "$(dirname "$0")/.." && pwd)
C=${CONTAINER:?CONTAINER missing}; NC=${NC:?NC missing}; NOTES=${NOTES:-}
: "${PW:?PW missing}" "${CHROME:?CHROME missing}" "${OLD_APP:?OLD_APP missing}"
[[ -f $OLD_APP/appinfo/info.xml && -d $OLD_APP/webapp ]] || { echo "OLD_APP: no app with webapp/ in $OLD_APP" >&2; exit 1; }
[[ -d $REPO/app/note4all/webapp ]] || { echo "app/note4all/webapp missing: run ./fetch-webapp.sh" >&2; exit 1; }
fail=0
ok() { echo "PASS $1"; }
no() { echo "FAIL $1"; fail=1; }
tmp=$(mktemp -d)
occ() { docker exec -u www-data "$C" php occ "$@"; }
get_cfg() { occ config:app:get note4all "$1" 2>/dev/null; }
set_cfg() { if [[ -n $2 ]]; then occ config:app:set note4all "$1" --value="$2" >/dev/null; else occ config:app:delete note4all "$1" >/dev/null; fi; }
U=n4a-upd-$(head -c 4 /dev/urandom | od -An -tx1 | tr -d ' \n'); P="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
AU=$U-adm; AP="N4a-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')" # an admin of its own (the hint is for admins)
old_cfg=(); for k in notes_origin shared_origin main_origin test_insecure webapp_enabled webapp_notice; do old_cfg+=("$k=$(get_cfg $k)"); done
cleanup() {
	if [[ -z ${locked:-} ]]; then rm -rf "$tmp"; return; fi # not ours: touch nothing
	for kv in "${old_cfg[@]}"; do set_cfg "${kv%%=*}" "${kv#*=}"; done
	[[ ${KEEP:-} == 1 ]] || { occ user:delete "$U" >/dev/null 2>&1; occ user:delete "$AU" >/dev/null 2>&1; }
	[[ ${KEEP:-} == 1 ]] && echo "INFO kept: account $U, profile and snapshots in $tmp" || rm -rf "$tmp"
	docker exec "$C" rmdir "$LOCK" 2>/dev/null
}
trap cleanup EXIT
LOCK=/tmp/note4all-config-test.lock; locked=
docker exec "$C" mkdir "$LOCK" 2>/dev/null && locked=1 \
	|| { echo "refused: another Note4ALL check is changing the app config in $C (lock $LOCK)" >&2; exit 3; }
install_app() { # <app dir> [version]: like an admin's update: files replaced, then occ upgrade
	rm -rf "$tmp/app"; cp -r "$1" "$tmp/app"
	[[ -z ${2:-} ]] || sed -i "s|<version>[^<]*</version>|<version>$2</version>|" "$tmp/app/appinfo/info.xml"
	docker exec "$C" rm -rf /var/www/html/custom_apps/note4all
	docker cp "$tmp/app" "$C":/var/www/html/custom_apps/note4all
	docker exec "$C" chown -R www-data:www-data /var/www/html/custom_apps/note4all
	occ upgrade >/dev/null 2>&1; occ app:enable note4all >/dev/null 2>&1
	docker exec "$C" apachectl -k graceful 2>/dev/null; sleep 4
}
installed() { occ config:app:get note4all installed_version 2>/dev/null; }
browser() { # <name>: one browser run with the kept profile
	TRACE=${TRACE:-} PW=$PW CHROME=$CHROME NC=$NC NOTES=$NOTES NC_USER=$U NC_PASS=$P PROFILE=$tmp/profile OUT=$tmp/$1.json SHOTS=$tmp \
		node "$REPO/tests/check-update-browser.js" >"$tmp/$1.log" 2>&1
}
B="$NC/remote.php/dav/files/$U/Joplin"
dav() { curl -s -u "$U:$P" "$@"; }
snapshot() { # <file>: name and SHA-256 of every item and attachment of the sync folder (not locks/temp)
	python3 -I - "$B" "$U" "$P" >"$1" <<'PY'
import sys, hashlib, urllib.request, re, base64
base, u, p = sys.argv[1:4]
auth = 'Basic ' + base64.b64encode(f'{u}:{p}'.encode()).decode()
def req(url, method='GET', depth=None):
    r = urllib.request.Request(url, method=method, headers={'Authorization': auth, **({'Depth': depth} if depth else {})})
    return urllib.request.urlopen(r, timeout=60).read()
for sub in ('', '.resource/'):
    listing = req(base + '/' + sub, 'PROPFIND', '1').decode()
    for href in sorted(set(re.findall(r'<d:href>([^<]+)</d:href>', listing))):
        name = href.rstrip('/').split('/')[-1]
        if href.endswith('/') or (sub == '' and not name.endswith('.md')):
            continue
        body = req(base + '/' + sub + name)
        print(f'{sub}{name} {hashlib.sha256(body).hexdigest()} {len(body)}')
PY
}

# 1 Old app, account, mode. An installation of 0.5 knows neither the web app switch nor the hint.
set_cfg webapp_enabled ''; set_cfg webapp_notice ''
install_app "$OLD_APP"
old_v=$(installed); echo "INFO old app version installed: $old_v"
docker exec -u www-data -e OC_PASS="$P" "$C" php occ user:add --password-from-env "$U" >/dev/null 2>&1 || { no "setup: account"; exit 1; }
docker exec -u www-data -e OC_PASS="$AP" "$C" php occ user:add --password-from-env --group=admin "$AU" >/dev/null 2>&1 || { no "setup: admin account"; exit 1; }
occ user:setting "$AU" firstrunwizard show 99.0.0 >/dev/null 2>&1 # no first-run wizard over the admin page
if [[ -n $NOTES ]]; then
	set_cfg notes_origin "$NOTES"; set_cfg main_origin "$NC"; set_cfg shared_origin ''
	[[ $NOTES == https://* ]] || set_cfg test_insecure yes
else
	set_cfg notes_origin ''; set_cfg shared_origin yes
fi
sleep 4
dav -o /dev/null -X MKCOL "$B/"

# 2 First sync (creates the sync target), then the test collection, then the sync that fetches it.
browser run1-empty || no "setup: first sync ($(tail -c 300 "$tmp/run1-empty.log"))"
[[ $(dav -o /dev/null -w '%{http_code}' "$B/info.json") == 200 ]] && ok "setup: sync target created by the old app" || { no "setup: no info.json"; exit 1; }
python3 -I - "$tmp/seed" <<'PY'
import os, sys, uuid, base64, json
out = sys.argv[1]; os.makedirs(out + '/.resource')
T = lambda i: f'2026-01-01T{10 + i // 3600:02d}:{i // 60 % 60:02d}:{i % 60:02d}.000Z'
n = 0
def write(iid, text): open(f'{out}/{iid}.md', 'w').write(text)
def props(d): return '\n'.join(f'{k}: {v}' for k, v in d.items())
def common(iid, ts):
    return {'id': iid, 'created_time': ts, 'updated_time': ts, 'user_created_time': ts, 'user_updated_time': ts,
            'encryption_cipher_text': '', 'encryption_applied': '0', 'is_shared': '0'}
def folder(t, parent=''):
    global n; n += 1; iid = uuid.uuid4().hex
    write(iid, t + '\n\n' + props({**common(iid, T(n)), 'parent_id': parent, 'share_id': '', 'master_key_id': '',
        'icon': '', 'user_data': '', 'deleted_time': '0', 'type_': '2'})); return iid
def note(t, parent, body):
    global n; n += 1; iid = uuid.uuid4().hex
    write(iid, t + '\n\n' + body + '\n\n' + props({**common(iid, T(n)), 'parent_id': parent, 'is_conflict': '0',
        'latitude': '0.00000000', 'longitude': '0.00000000', 'altitude': '0.0000', 'author': '', 'source_url': '',
        'is_todo': '0', 'todo_due': '0', 'todo_completed': '0', 'source': 'joplin-desktop',
        'source_application': 'net.cozic.joplin-desktop', 'application_data': '', 'order': '0', 'markup_language': '1',
        'share_id': '', 'conflict_original_id': '', 'master_key_id': '', 'user_data': '', 'deleted_time': '0', 'type_': '1'}))
    return iid
def resource(name, data):
    global n; n += 1; iid = uuid.uuid4().hex
    open(f'{out}/.resource/{iid}', 'wb').write(data)
    write(iid, name + '\n\n' + props({**common(iid, T(n)), 'mime': 'image/png', 'filename': '', 'file_extension': 'png',
        'encryption_blob_encrypted': '0', 'size': str(len(data)), 'share_id': '', 'master_key_id': '', 'user_data': '',
        'blob_updated_time': T(n), 'ocr_text': '', 'ocr_details': '', 'ocr_status': '0', 'ocr_error': '', 'type_': '4'}))
    return iid
top = folder('UpdTest Arbeit'); sub = folder('UpdTest Projekte', top); subsub = folder('UpdTest Garten', sub)
folders = [top, sub, subsub, folder('UpdTest Privat'), folder('UpdTest Rezepte'), folder('UpdTest Reisen', top)]
notes = {}
for k in range(110):
    t = f'UpdTest Notiz {k:03d}'; notes[t] = note(t, folders[k % len(folders)], f'Text {k}, äöü ß.')
png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
for k in range(3):
    rid = resource(f'pixel{k}.png', png + bytes([k]))
    t = f'UpdTest Anhang {k}'; notes[t] = note(t, folders[k], f'![pixel{k}.png](:/{rid})')
n += 1; tag = uuid.uuid4().hex
write(tag, 'updtest-tag\n\n' + props({**common(tag, T(n)), 'parent_id': '', 'user_data': '', 'type_': '5'}))
for t in ('UpdTest Notiz 002', 'UpdTest Notiz 003', 'UpdTest Anhang 0'):
    n += 1; nt = uuid.uuid4().hex
    write(nt, props({**common(nt, T(n)), 'note_id': notes[t], 'tag_id': tag, 'type_': '6'}))
json.dump({'edit_title': 'UpdTest Notiz 000', 'edit_file': notes['UpdTest Notiz 000'] + '.md',
           'probe_file': notes['UpdTest Notiz 001'] + '.md'}, open(out + '.json', 'w'))
PY
bad=0
for f in "$tmp"/seed/.resource/*; do [[ $(dav -o /dev/null -w '%{http_code}' -T "$f" "$B/.resource/$(basename "$f")") == 201 ]] || bad=1; done
for f in "$tmp"/seed/*.md; do [[ $(dav -o /dev/null -w '%{http_code}' -T "$f" "$B/$(basename "$f")") == 201 ]] || bad=1; done
[[ $bad == 0 ]] && ok "setup: test collection uploaded ($(ls "$tmp"/seed/*.md | wc -l) items, 3 attachments)" || no "setup: upload"
EDIT_TEXT="Changed locally before the update $(date +%s)"
EDIT_TITLE=$(python3 -I -c 'import json,sys; print(json.load(open(sys.argv[1]))["edit_title"])' "$tmp/seed.json")
EDIT_FILE=$(python3 -I -c 'import json,sys; print(json.load(open(sys.argv[1]))["edit_file"])' "$tmp/seed.json")
EDIT_NOTE=$EDIT_TITLE EDIT_TEXT=$EDIT_TEXT browser run2-old || no "old app: sync of the test collection ($(tail -c 300 "$tmp/run2-old.log"))"
python3 -I -c 'import json,sys; e=json.load(open(sys.argv[1]))["edited"] or {}; sys.exit(0 if e.get("typed") and e.get("text") and e.get("blockedRequests", 0) >= 0 else 1)' "$tmp/run2-old.json" \
	&& ok "setup: note changed in the browser with sync blocked" || no "setup: local change not made ($(head -c 300 "$tmp/run2-old.json"))"
snapshot "$tmp/s1.txt"
[[ $(grep -c '^\.resource/' "$tmp/s1.txt") -ge 3 && $(grep -c '\.md ' "$tmp/s1.txt") -ge 120 ]] && ok "setup: snapshot before the update ($(wc -l <"$tmp/s1.txt") files)" || no "setup: snapshot $(wc -l <"$tmp/s1.txt")"
dav "$B/$EDIT_FILE" | grep -qF "$EDIT_TEXT" && no "setup: the local change reached the server before the update" || ok "setup: the local change is not on the server before the update"

# 4 Update.
install_app "$REPO/app/note4all" "${NEW_VERSION:-}"
new_v=$(installed)
[[ $new_v != "$old_v" || -z ${NEW_VERSION:-} ]] && ok "update: $old_v -> $new_v (occ upgrade)" || no "update: version still $new_v"

# 4b The update alone: sync folder, menu, web app off, the admin's hint once, switching it on.
snapshot "$tmp/s1u.txt"
cmp -s "$tmp/s1.txt" "$tmp/s1u.txt" && ok "update: sync folder byte for byte unchanged by the update ($(wc -l <"$tmp/s1u.txt") files, SHA-256)" \
	|| no "update: sync folder changed by the update: $(diff "$tmp/s1.txt" "$tmp/s1u.txt" | head -4 | tr '\n' ' ')"
menu() { # <user> <password>: the Note4ALL entries of the Nextcloud menu as "name|href" lines
	curl -s -u "$1:$2" -H 'OCS-APIRequest: true' "$NC/ocs/v2.php/core/navigation/apps?format=json" | python3 -I -c '
import json, sys
for e in json.load(sys.stdin)["ocs"]["data"]:
    if "/apps/note4all/" in e.get("href", "") or e.get("app") == "note4all": print(e["name"] + "|" + e["href"])'
}
m=$(menu "$U" "$P")
[[ $(grep -c . <<<"$m") == 1 && $m == "Note4ALL|"*/apps/note4all/online/ ]] && ok "menu: exactly one entry Note4ALL, the online view" || no "menu: $(tr '\n' ' ' <<<"$m")"
[[ $(get_cfg webapp_enabled) != yes ]] && ok "update: the web app switch stays off" || no "update: web app switch is on"
e=$(curl -s -u "$U:$P" -w '\n%{http_code}' "$NC/index.php/apps/note4all/")
grep -q 'id="n4a-notice-webapp-off"' <<<"$e" && grep -q 'href="[^"]*/apps/note4all/online/"' <<<"$e" && [[ $(tail -1 <<<"$e") == 200 ]] \
	&& ok "web app off: the old entry page explains it and links to the online view" || no "web app off: entry page $(tail -1 <<<"$e"): $(head -c 300 <<<"$e")"
w=$(curl -s -u "$U:$P" "$NC/index.php/apps/note4all/web/")
! grep -q 'app.bundle.js' <<<"$w" && ok "web app off: no web app at web/" || no "web app off: web/ still serves the web app"
s=$(curl -s -o /dev/null -w '%{http_code}' -u "$U:$P" -X PROPFIND -H 'X-Note4ALL: 1' -H 'Depth: 0' "$NC/index.php/apps/note4all/dav/")
[[ $s == 403 ]] && ok "web app off: the sync passthrough refuses (403)" || no "web app off: sync passthrough answers $s"
[[ $(get_cfg webapp_notice) == pending ]] && ok "update: the hint for admins is pending" || no "update: webapp_notice is '$(get_cfg webapp_notice)'"
hintflag() { curl -s -u "$1:$2" "$NC/index.php/apps/note4all/online/" | grep -o '&quot;webAppHint&quot;:[a-z]*' | sed 's/.*://'; }
[[ $(hintflag "$U" "$P") == false ]] && ok "hint: not for a user who is no admin" || no "hint: user gets '$(hintflag "$U" "$P")'"
[[ $(hintflag "$AU" "$AP") == true ]] && ok "hint: for the admin (online view)" || no "hint: admin gets '$(hintflag "$AU" "$AP")'"
PW=$PW CHROME=$CHROME NC=$NC NC_USER=$AU NC_PASS=$AP OUT=$tmp/admin.json SHOTS=$tmp ENABLE=1 node "$REPO/tests/check-update-admin.js" >"$tmp/admin.log" 2>&1 \
	|| no "admin browser run ($(tail -c 300 "$tmp/admin.log"))"
python3 -I - "$tmp/admin.json" <<'PY'
import json, sys
try:
    r = json.load(open(sys.argv[1]))
except Exception as e:
    print(f'FAIL hint: browser report missing ({e})'); sys.exit(1)
fails = 0
def check(name, cond, info=''):
    global fails
    print(('PASS ' if cond else 'FAIL ') + name + (f' — {info}' if info and not cond else '')); fails |= not cond
f = r['first']
check('hint: the admin sees it in the online view, with the link to the admin settings', f['visible'] and f['adminLink'] > 0, json.dumps(f))
check('hint: closed with ✕', r['closed'])
check('hint: not shown again after reloading', not r['again']['visible'], json.dumps(r['again']))
check('admin settings: web app switched on and saved', bool(r['enabled']) and r['enabled']['saved'] and r['enabled']['checked'], json.dumps(r['enabled']))
check('admin browser: no page errors', not r['pageErrors'], ' || '.join(r['pageErrors'])[:300])
sys.exit(fails)
PY
[[ $? == 0 ]] || fail=1
[[ $(get_cfg webapp_enabled) == yes ]] && ok "web app on: switch stored" || no "web app on: switch is '$(get_cfg webapp_enabled)'"
sleep 4 # Nextcloud's local cache of app config
m=$(menu "$U" "$P")
[[ $(grep -c . <<<"$m") == 2 && $(head -1 <<<"$m") == "Note4ALL|"*/apps/note4all/online/ ]] && grep -q '|.*/apps/note4all/$' <<<"$m" \
	&& ok "web app on: the menu has Note4ALL (online view) and the web app" || no "web app on: menu $(tr '\n' ' ' <<<"$m")"
w=$(curl -s -L -u "$U:$P" "$NC/index.php/apps/note4all/")
grep -q 'app.bundle.js' <<<"$w" && ok "web app on: the entry opens the web app again" || no "web app on: entry gives $(head -c 200 <<<"$w")"
[[ $(hintflag "$AU" "$AP") == false ]] && ok "hint: gone once the web app is on" || no "hint: still '$(hintflag "$AU" "$AP")' with the web app on"

# 5 Same browser profile after the update.
if [[ ${PROBE:-} == delete-note ]]; then
	pf=$(python3 -I -c 'import json,sys; print(json.load(open(sys.argv[1]))["probe_file"])' "$tmp/seed.json")
	dav -o /dev/null -X DELETE "$B/$pf"; echo "INFO probe: deleted $pf on the server (the checks below must fail)"
fi
READ_NOTE=$EDIT_TITLE browser run3-new || no "new app: sync after the update ($(tail -c 300 "$tmp/run3-new.log"))"
snapshot "$tmp/s2.txt"

# 6 Checks.
d=$(diff <(cut -d' ' -f1 "$tmp/s1.txt") <(cut -d' ' -f1 "$tmp/s2.txt"))
[[ -z $(grep '^<' <<<"$d") ]] && ok "server: no item or attachment deleted" || no "server: deleted: $(grep '^<' <<<"$d" | head -5 | tr '\n' ' ')"
# New items allowed: only Joplin's note history (revisions, type 13) of the note changed locally.
new=$(grep '^>' <<<"$d" | sed 's/^> //'); other=; revs=0
for f in $new; do
	r=$(dav "$B/$f")
	if grep -qx 'type_: 13' <<<"$r" && grep -qx "item_id: ${EDIT_FILE%.md}" <<<"$r"; then revs=$((revs + 1)); else other="$other $f"; fi
done
[[ -z $other ]] && ok "server: no new item but $revs revision(s) of the changed note (no welcome notes, no conflict copies)" || no "server: new:$other"
ch=$(join <(sort "$tmp/s1.txt") <(sort "$tmp/s2.txt") | awk '$2 != $4 {print $1}')
[[ -z $(grep -vx "$EDIT_FILE" <<<"$ch" | grep .) ]] && ok "server: every other item and attachment unchanged (SHA-256, so content and updated_time)" || no "server: changed: $(grep -vx "$EDIT_FILE" <<<"$ch" | head -5 | tr '\n' ' ')"
dav "$B/$EDIT_FILE" | grep -qF "$EDIT_TEXT" && ok "server: the note changed locally before the update now holds the change" || no "server: the local change is lost"
conf=$(for f in $(cut -d' ' -f1 "$tmp/s2.txt" | grep '\.md$'); do dav "$B/$f" | grep -l '^is_conflict: 1$' >/dev/null && echo "$f"; done)
[[ -z $conf ]] && ok "server: no conflict items" || no "server: conflict items: $conf"
EDIT_TEXT=$EDIT_TEXT python3 -I - "$tmp/run2-old.json" "$tmp/run3-new.json" "$tmp/seed" <<'PY'
import json, sys, os, re
try:
    a, b = (json.load(open(f)) for f in sys.argv[1:3])
except Exception as e:
    print(f'FAIL app: browser report missing ({e})'); sys.exit(1)
titles = [open(os.path.join(sys.argv[3], f)).read().split('\n', 1)[0] for f in os.listdir(sys.argv[3]) if f.endswith('.md')]
folders = [t for t in titles if t.startswith('UpdTest ') and 'Notiz' not in t and 'Anhang' not in t]
fails = 0
def check(name, cond, info=''):
    global fails
    print(('PASS ' if cond else 'FAIL ') + name + (f' — {info}' if info and not cond else '')); fails |= not cond
check('app: sync after the update finished without error', b['finished'] and not b['syncError'], b['syncError'])
check('app: the sync after the update deleted nothing', not any(re.search(r'gelöscht|deleted', r, re.I) for r in b['syncReport']), '; '.join(b['syncReport']))
check('app: no conflicts notebook', not b['conflicts'])
check('app: welcome notebook shown after the update only if it was there before', b['welcome'] <= a['welcome'])
seen = lambda r, t: t in r['sideMenu'] or t in r['allNotes']
check('app: the same test notebooks shown before and after', [f for f in folders if seen(a, f)] == [f for f in folders if seen(b, f)],
      f'before {[f for f in folders if seen(a, f)]} after {[f for f in folders if seen(b, f)]}')
notes = [t for t in titles if t.startswith('UpdTest ') and ('Notiz' in t or 'Anhang' in t)]
na, nb = [t for t in notes if t in a['allNotes']], [t for t in notes if t in b['allNotes']]
check(f'app: every test note listed before and after the update ({len(na)}/{len(nb)} of {len(notes)})',
      len(na) == len(nb) == len(notes), f'missing after: {sorted(set(notes) - set(nb))[:5]}')
check('app: the note changed before the update shows the change', bool(b.get('noteText')) and os.environ['EDIT_TEXT'] in b['noteText'])
check('app: no page errors after the update', not b['pageErrors'], ' || '.join(b['pageErrors'])[:300])
sys.exit(fails)
PY
[[ $? == 0 ]] || fail=1

# 7 A new installation (no installed version before): no hint, web app off.
set_cfg webapp_notice ''; set_cfg webapp_enabled ''
occ app:disable note4all >/dev/null 2>&1; occ config:app:delete note4all installed_version >/dev/null 2>&1
occ app:enable note4all >/dev/null 2>&1; sleep 4
[[ -z $(get_cfg webapp_notice) && $(hintflag "$AU" "$AP") == false ]] && ok "new installation: no hint for the admin" \
	|| no "new installation: webapp_notice '$(get_cfg webapp_notice)', hint '$(hintflag "$AU" "$AP")'"
echo "$( [[ $fail == 0 ]] && echo done || echo FAILED )"
exit $fail
