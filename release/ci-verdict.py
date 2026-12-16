#!/usr/bin/env python3
"""Verdict of the CI gate (release/check-ci.sh) from the GitHub API's check runs of one commit.

Usage: ci-verdict.py <commit SHA> <file with the required job names, one per line>  < answer of
       `gh api --paginate repos/O/R/commits/SHA/check-runs` (one or more JSON pages one after another)
Counts only check runs of GitHub Actions for exactly this commit; per required job the newest run (highest id)
decides. Exit 0 = every required job passed; 2 = none failed but some are queued, running or have no run yet
(wait and ask again); 1 = a job failed (any conclusion but success) or the answer is unreadable.
Prints one line per required job.
"""
import json, sys


def pages(text):
    dec, i, n = json.JSONDecoder(), 0, len(text)
    while True:
        while i < n and text[i].isspace():
            i += 1
        if i >= n:
            return
        obj, i = dec.raw_decode(text, i)
        yield obj


def main(sha, req_file):
    required = [l.strip() for l in open(req_file) if l.strip()]
    try:
        runs = [r for p in pages(sys.stdin.read()) for r in p['check_runs']]
        newest = {}
        for r in runs:
            if r['head_sha'] != sha or (r.get('app') or {}).get('slug') != 'github-actions':
                continue
            if r['name'] not in newest or r['id'] > newest[r['name']]['id']:
                newest[r['name']] = r
    except (ValueError, KeyError, TypeError) as e:
        print(f'check-ci: unreadable answer of the GitHub API ({e})', file=sys.stderr)
        return 1
    if not required:
        print('check-ci: no required jobs listed', file=sys.stderr)
        return 1
    failed = waiting = False
    for name in required:
        r = newest.get(name)
        if r is None:
            state, waiting = 'no run (yet)', True
        elif r['status'] != 'completed':
            state, waiting = r['status'], True
        elif r['conclusion'] != 'success':
            state, failed = str(r['conclusion']), True
        else:
            state = 'success'
        print(f'check-ci: {name}: {state}', file=sys.stderr)
    return 1 if failed else 2 if waiting else 0


if __name__ == '__main__':
    sys.exit(main(*sys.argv[1:3]))
