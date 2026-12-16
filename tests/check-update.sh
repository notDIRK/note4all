#!/bin/bash
# Update test: an app update must not change, lose or add notes. In a Nextcloud test container:
#  1 the old app (OLD_APP, e.g. app/note4all of the previous release with its web app) is installed;
#  2 an account of its own (created here, removed at the end) syncs once in the browser (creates the sync target),
#    then a test collection is put into its sync folder (nested notebooks, notes, a note with an attachment) and the
#    browser syncs it in (tests/check-update-browser.js; the browser profile is kept from here on);
#  3 snapshot of the sync folder (every item and attachment: name and SHA-256, i.e. content and updated_time);
#  4 update to this repository's app (app/note4all, version NEW_VERSION set in a copy only) with `occ upgrade`;
#  5 the same browser profile opens the web app again, reloads, syncs;
#  6 checks: the same items with the same content on the server (nothing deleted, nothing changed, nothing new, so
#    no new welcome items), no conflict items, the sync ends without error and deletes nothing, the app shows the
#    same notebooks and notes as before the update.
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
old_cfg=(); for k in notes_origin shared_origin main_origin test_insecure; do old_cfg+=("$k=$(get_cfg $k)"); done
cleanup() {
	if [[ -z ${locked:-} ]]; then rm -rf "$tmp"; return; fi # not ours: touch nothing
	for kv in "${old_cfg[@]}"; do set_cfg "${kv%%=*}" "${kv#*=}"; done
	[[ ${KEEP:-} == 1 ]] || occ user:delete "$U" >/dev/null 2>&1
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
	PW=$PW CHROME=$CHROME NC=$NC NOTES=$NOTES NC_USER=$U NC_PASS=$P PROFILE=$tmp/profile OUT=$tmp/$1.json SHOTS=$tmp \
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

# 1 Old app, account, mode.
install_app "$OLD_APP"
old_v=$(installed); echo "INFO old app version installed: $old_v"
docker exec -u www-data -e OC_PASS="$P" "$C" php occ user:add --password-from-env "$U" >/dev/null 2>&1 || { no "setup: account"; exit 1; }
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
import os, sys, uuid, base64
out = sys.argv[1]; os.makedirs(out + '/.resource')
T = lambda i: f'2026-01-01T10:{i // 60:02d}:{i % 60:02d}.000Z'
def item(title, body, props, i):
    iid = uuid.uuid4().hex; ts = T(i)
    common = {'id': iid, 'created_time': ts, 'updated_time': ts, 'user_created_time': ts, 'user_updated_time': ts,
              'encryption_cipher_text': '', 'encryption_applied': '0', 'is_shared': '0', 'share_id': '',
              'master_key_id': '', 'user_data': ''}
    common.update(props)
    text = title + ('\n\n' + body if body else '') + '\n\n' + '\n'.join(f'{k}: {v}' for k, v in common.items() if k != 'type_') + f"\ntype_: {props['type_']}"
    open(f'{out}/{iid}.md', 'w').write(text); return iid
i = 0
def folder(t, parent=''):
    global i; i += 1; return item(t, '', {'parent_id': parent, 'icon': '', 'deleted_time': '0', 'type_': '2'}, i)
def note(t, parent, body):
    global i; i += 1
    return item(t, body, {'parent_id': parent, 'is_conflict': '0', 'latitude': '0.00000000', 'longitude': '0.00000000',
        'altitude': '0.0000', 'author': '', 'source_url': '', 'is_todo': '0', 'todo_due': '0', 'todo_completed': '0',
        'source': 'joplin-desktop', 'source_application': 'net.cozic.joplin-desktop', 'application_data': '',
        'order': '0', 'markup_language': '1', 'conflict_original_id': '', 'deleted_time': '0', 'type_': '1'}, i)
top = folder('UpdTest Arbeit'); sub = folder('UpdTest Projekte', top); subsub = folder('UpdTest Garten', sub)
other = folder('UpdTest Privat')
for n, f in enumerate([top, sub, subsub, other] * 5):
    note(f'UpdTest Notiz {n:02d}', f, f'Text {n}, äöü ß.')
png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
i += 1; rid = uuid.uuid4().hex; ts = T(i)
open(f'{out}/.resource/{rid}', 'wb').write(png)
open(f'{out}/{rid}.md', 'w').write(f'pixel.png\n\nid: {rid}\nmime: image/png\nfilename: \ncreated_time: {ts}\nupdated_time: {ts}\n'
    f'user_created_time: {ts}\nuser_updated_time: {ts}\nfile_extension: png\nencryption_cipher_text: \nencryption_applied: 0\n'
    f'encryption_blob_encrypted: 0\nsize: {len(png)}\nis_shared: 0\nshare_id: \nmaster_key_id: \nuser_data: \n'
    f'blob_updated_time: {T(i)}\nocr_text: \nocr_details: \nocr_status: 0\nocr_error: \ntype_: 4')
note('UpdTest Notiz mit Anhang', sub, f'![pixel.png](:/{rid})')
PY
bad=0
for f in "$tmp"/seed/.resource/*; do [[ $(dav -o /dev/null -w '%{http_code}' -T "$f" "$B/.resource/$(basename "$f")") == 201 ]] || bad=1; done
for f in "$tmp"/seed/*.md; do [[ $(dav -o /dev/null -w '%{http_code}' -T "$f" "$B/$(basename "$f")") == 201 ]] || bad=1; done
[[ $bad == 0 ]] && ok "setup: test collection uploaded ($(ls "$tmp"/seed/*.md | wc -l) items, 1 attachment)" || no "setup: upload"
browser run2-old || no "old app: sync of the test collection ($(tail -c 300 "$tmp/run2-old.log"))"
snapshot "$tmp/s1.txt"
grep -q '^\.resource/' "$tmp/s1.txt" && [[ $(grep -c '\.md ' "$tmp/s1.txt") -ge 25 ]] && ok "setup: snapshot before the update ($(wc -l <"$tmp/s1.txt") files)" || no "setup: snapshot $(wc -l <"$tmp/s1.txt")"

# 4 Update.
install_app "$REPO/app/note4all" "${NEW_VERSION:-}"
new_v=$(installed)
[[ $new_v != "$old_v" || -z ${NEW_VERSION:-} ]] && ok "update: $old_v -> $new_v (occ upgrade)" || no "update: version still $new_v"

# 5 Same browser profile after the update.
browser run3-new || no "new app: sync after the update ($(tail -c 300 "$tmp/run3-new.log"))"
snapshot "$tmp/s2.txt"

# 6 Checks.
d=$(diff <(cut -d' ' -f1 "$tmp/s1.txt") <(cut -d' ' -f1 "$tmp/s2.txt"))
[[ -z $(grep '^<' <<<"$d") ]] && ok "server: no item or attachment deleted" || no "server: deleted: $(grep '^<' <<<"$d" | head -5 | tr '\n' ' ')"
[[ -z $(grep '^>' <<<"$d") ]] && ok "server: no new item (no welcome notes, no conflict copies)" || no "server: new: $(grep '^>' <<<"$d" | head -5 | tr '\n' ' ')"
ch=$(join <(sort "$tmp/s1.txt") <(sort "$tmp/s2.txt") | awk '$2 != $4 {print $1}')
[[ -z $ch ]] && ok "server: every item and attachment unchanged (SHA-256, so content and updated_time)" || no "server: changed: $(head -5 <<<"$ch" | tr '\n' ' ')"
conf=$(for f in $(cut -d' ' -f1 "$tmp/s2.txt" | grep '\.md$'); do dav "$B/$f" | grep -l '^is_conflict: 1$' >/dev/null && echo "$f"; done)
[[ -z $conf ]] && ok "server: no conflict items" || no "server: conflict items: $conf"
python3 -I - "$tmp/run2-old.json" "$tmp/run3-new.json" "$tmp/seed" <<'PY'
import json, sys, os, re
try:
    a, b = (json.load(open(f)) for f in sys.argv[1:3])
except Exception as e:
    print(f'FAIL app: browser report missing ({e})'); sys.exit(1)
titles = [open(os.path.join(sys.argv[3], f)).read().split('\n', 1)[0] for f in os.listdir(sys.argv[3]) if f.endswith('.md')]
folders = [t for t in titles if t.startswith('UpdTest ') and 'Notiz' not in t]
fails = 0
def check(name, cond, info=''):
    global fails
    print(('PASS ' if cond else 'FAIL ') + name + (f' — {info}' if info and not cond else '')); fails |= not cond
check('app: sync after the update finished without error', b['finished'] and not b['syncError'], b['syncError'])
check('app: the sync after the update deleted nothing', not any(re.match(r'(Gelöscht|Deleted)', r) for r in b['syncReport']), '; '.join(b['syncReport']))
check('app: no conflicts notebook', not b['conflicts'])
check('app: welcome notebook shown after the update only if it was there before', b['welcome'] <= a['welcome'])
seen = lambda r, t: t in r['sideMenu'] or t in r['allNotes']
check('app: the same test notebooks shown before and after', [f for f in folders if seen(a, f)] == [f for f in folders if seen(b, f)],
      f'before {[f for f in folders if seen(a, f)]} after {[f for f in folders if seen(b, f)]}')
notes = [t for t in titles if 'Notiz' in t]
na, nb = [t for t in notes if t in a['allNotes']], [t for t in notes if t in b['allNotes']]
check(f'app: the same test notes listed before and after ({len(nb)} visible)', na == nb and len(nb) > 0, f'before {len(na)} after {len(nb)}')
check('app: no page errors after the update', not b['pageErrors'], ' || '.join(b['pageErrors'])[:300])
sys.exit(fails)
PY
[[ $? == 0 ]] || fail=1
echo "$( [[ $fail == 0 ]] && echo done || echo FAILED )"
exit $fail
