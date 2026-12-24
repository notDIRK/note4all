#!/usr/bin/env python3
"""Background job of "share by link" (0.3, entwurf §3): expired links are deleted 30 days after their end, by a daily
job registered in info.xml. Run by check-share.sh (environment: CONTAINER, HELPER, USER_1). Links of user 1 are
created through tests/share/helper.php and their end moved into the past; the job runs through
`occ background-job:execute --force-execute`. The end that counts is the one under the admin's current maximum
(Shares::effectiveExpiry), for the job, the admin page's count of active links and the limit per user.
Exit code 0 = all pass."""
import json, os, subprocess, sys

C, HELPER, U1 = os.environ['CONTAINER'], os.environ['HELPER'], os.environ['USER_1']
JOB = 'OCA\\Note4All\\BackgroundJob\\PurgeShares'
TOMATEN = 'e' * 31 + '1'
fails = checks = 0


def check(name, ok, detail=''):
    global fails, checks
    checks += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok or not detail else f': {detail}'))
    if not ok:
        fails += 1


def occ(*args):
    return subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', 'occ', *args], capture_output=True, text=True)


def helper(**a):
    out = subprocess.run(['docker', 'exec', '-u', 'www-data', C, 'php', HELPER, json.dumps(a)], capture_output=True, text=True)
    try:
        return json.loads(out.stdout.strip().splitlines()[-1])
    except Exception:
        raise SystemExit(f'helper failed: {a.get("op")}: {out.stdout[-500:]} {out.stderr[-500:]}')


def create(days=1):
    r = helper(op='create', uid=U1, kind='note', item=TOMATEN, days=days)
    assert 'ok' in r, r
    return r['ok']['id']


jobs = json.loads(occ('background-job:list', '-c', JOB, '--output=json').stdout or '[]')
check('job registered (info.xml)', len(jobs) == 1, str(jobs)[:200])
live, recent, old = create(), create(), create()
helper(op='endedAgo', id=recent, days=29)
helper(op='endedAgo', id=old, days=31)
# A maximum lowered later by the admin ends links early (their end counts, not the stored one): 30 days, so a link
# changed 70 days ago ended 40 days ago (deleted), one changed 45 days ago ended 15 days ago (stays).
early, early2 = create(60), create(60)
helper(op='age', id=early, days=70)
helper(op='age', id=early2, days=45)
occ('config:app:set', 'note4all', 'share_max_days', '--value=30')
count = helper(op='countAll')['ok']
mine = [x['id'] for x in helper(op='list', uid=U1)['ok']]
check('admin count: links ended under the lowered maximum are not active', count['active'] == 1 and count['all'] == len(mine), str(count))
if jobs:
    r = occ('background-job:execute', '--force-execute', str(jobs[0]['id']))
    check('job runs', r.returncode == 0, (r.stdout + r.stderr)[-300:])
exists = lambda i: helper(op='exists', id=i)['ok']
check('valid link stays', exists(live))
check('ended 29 days ago: stays', exists(recent))
check('ended 31 days ago: deleted', not exists(old))
check('ended under the lowered maximum 40 days ago: deleted', not exists(early))
check('ended under the lowered maximum 15 days ago: stays', exists(early2))
# The limit per user counts links that are still valid by their end under the maximum: only "live" here.
occ('config:app:set', 'note4all', 'share_max_per_user', '--value=2')
extra = helper(op='create', uid=U1, kind='note', item=TOMATEN, days=1)
check('limit per user: links ended under the lowered maximum do not count', 'ok' in extra, str(extra))
third = helper(op='create', uid=U1, kind='note', item=TOMATEN, days=1)
check('limit per user: still enforced', third.get('error') == 'limit', str(third))
occ('config:app:delete', 'note4all', 'share_max_per_user')
occ('config:app:delete', 'note4all', 'share_max_days')
for i in [x['id'] for x in helper(op='list', uid=U1)['ok']]:
    helper(op='revoke', uid=U1, id=i)
print(f'share purge checks: {checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
