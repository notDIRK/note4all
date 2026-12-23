#!/usr/bin/env python3
"""Background job of "share by link" (0.3, entwurf §3): expired links are deleted 30 days after their end, by a daily
job registered in info.xml. Run by check-share.sh (environment: CONTAINER, HELPER, USER_1). Links of user 1 are
created through tests/share/helper.php and their end moved into the past; the job runs through
`occ background-job:execute --force-execute`. Exit code 0 = all pass."""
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


def create():
    r = helper(op='create', uid=U1, kind='note', item=TOMATEN, days=1)
    assert 'ok' in r, r
    return r['ok']['id']


jobs = json.loads(occ('background-job:list', '-c', JOB, '--output=json').stdout or '[]')
check('job registered (info.xml)', len(jobs) == 1, str(jobs)[:200])
live, recent, old = create(), create(), create()
helper(op='endedAgo', id=recent, days=29)
helper(op='endedAgo', id=old, days=31)
if jobs:
    r = occ('background-job:execute', '--force-execute', str(jobs[0]['id']))
    check('job runs', r.returncode == 0, (r.stdout + r.stderr)[-300:])
exists = lambda i: helper(op='exists', id=i)['ok']
check('valid link stays', exists(live))
check('ended 29 days ago: stays', exists(recent))
check('ended 31 days ago: deleted', not exists(old))
for i in (live, recent):
    helper(op='revoke', uid=U1, id=i)
print(f'share purge checks: {checks} checks, {fails} failed')
sys.exit(1 if fails else 0)
