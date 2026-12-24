#!/usr/bin/env python3
"""Rules for the GitHub workflows (release + CI).
Usage: check-workflows.py <release.yml> <ci.yml> [<required CI jobs, default release/ci-required.txt>]

Both: every action pinned to a commit SHA, no `${{ }}` expression at all inside a `run:` script (secrets, github.*,
vars.* and inputs only through `env:`, so nothing from outside is pasted into a script; matrix.* is allowed), no
pull_request_target, checkout without persisted credentials, top-level permissions contents: read, job permissions
at most contents: write (and checks: read).
release.yml: runs only on tags v*, every job in the environment `appstore`, a step that always runs
(`if: always()`) removes the signing key, the web app is fetched by fetch-webapp.sh (hash-checked), the build is
release/build-release.sh, the tag is checked by release/check-tag.sh against origin/main (full history checked out),
the GitHub release is made by release/publish-github.sh; the CI gate release/check-ci.sh "$GITHUB_SHA" (job
permission checks: read) runs before the web app is fetched, the key is written, anything is built or published,
and its list of required jobs is exactly the jobs of ci.yml (matrix spelled out).
ci.yml: runs on branch pushes only, never on a tag push (D-c6b); no secrets at all; the web app download URL comes from the repository variable WEBAPP_URL.
"""
import os, re, sys
import yaml

PIN = re.compile(r'^[\w.-]+/[\w./-]+@[0-9a-f]{40}$')


def steps(wf):
    for jn, job in (wf.get('jobs') or {}).items():
        for st in job.get('steps') or []:
            yield jn, job, st


def common(name, wf, text, errs):
    on = wf.get('on', wf.get(True))
    if 'pull_request_target' in (on or {}):
        errs.append(f'{name}: pull_request_target')
    if wf.get('permissions') != {'contents': 'read'}:
        errs.append(f'{name}: top-level permissions must be contents: read')
    for jn, job, st in steps(wf):
        u = st.get('uses')
        if u and not PIN.match(u):
            errs.append(f'{name}/{jn}: action not pinned to a commit SHA: {u}')
        if u and u.startswith('actions/checkout@') and (st.get('with') or {}).get('persist-credentials') is not False:
            errs.append(f'{name}/{jn}: checkout without persist-credentials: false')
        if 'secrets.' in str(st.get('run', '')):
            errs.append(f'{name}/{jn}: secret expression inside run: {st.get("name")}')
        for ex in re.findall(r'\$\{\{(.*?)\}\}', str(st.get('run', ''))):
            if not ex.strip().startswith('matrix.'):
                errs.append(f'{name}/{jn}: expression ${{{{{ex}}}}} inside run (pass it through env): {st.get("name")}')
    for jn, job in (wf.get('jobs') or {}).items():
        p = job.get('permissions', {})
        ok = {'contents': ('read', 'write', 'none'), 'checks': ('read', 'none')}
        if not isinstance(p, dict) or any(v not in ok.get(k, ()) for k, v in p.items()):
            errs.append(f'{name}/{jn}: job permissions beyond contents: {p}')
    return on


def ci_jobs(ci):
    """Display names of the jobs of ci.yml as their check runs are named (matrix values put in)."""
    names = []
    for jn, job in (ci.get('jobs') or {}).items():
        name = str(job.get('name', jn))
        matrix = (job.get('strategy') or {}).get('matrix') or {}
        keys = [k for k in matrix if k not in ('include', 'exclude')]
        if len(keys) > 1 or 'include' in matrix or 'exclude' in matrix:
            names.append(f'<matrix of {jn} not understood>')
        elif keys:
            names += [re.sub(r'\$\{\{\s*matrix\.' + keys[0] + r'\s*\}\}', str(v), name) for v in matrix[keys[0]]]
        else:
            names.append(name)
    return names


def main(rel_path, ci_path, req_path=None):
    errs = []
    rel_text = open(rel_path).read()
    rel = yaml.safe_load(rel_text)
    on = common('release.yml', rel, rel_text, errs)
    if on != {'push': {'tags': ['v*']}}:
        errs.append(f'release.yml: must run only on push of tags v*, has {on}')
    for jn, job in rel.get('jobs', {}).items():
        env = job.get('environment')
        env = env.get('name') if isinstance(env, dict) else env
        if env != 'appstore':
            errs.append(f'release.yml/{jn}: environment must be appstore, is {env}')
    runs = [(st, str(st.get('run', ''))) for _, _, st in steps(rel)]
    if not any(str(st.get('if', '')).strip() == 'always()' and re.search(r'\brm\b.*\$RUNNER_TEMP/note4all\.key', r)
               for st, r in runs):
        errs.append('release.yml: no step with if: always() that removes $RUNNER_TEMP/note4all.key')
    alltext = '\n'.join(r for _, r in runs)
    co = [st for _, _, st in steps(rel) if str(st.get('uses', '')).startswith('actions/checkout@')]
    if not co or (co[0].get('with') or {}).get('fetch-depth') != 0:
        errs.append('release.yml: checkout needs fetch-depth: 0 (check-tag.sh compares with origin/main)')
    lines = [l.strip() for l in alltext.splitlines()]
    for need in ('./fetch-webapp.sh', 'release/build-release.sh', 'release/upload-appstore.sh',
                 'MAIN_REF=origin/main release/check-tag.sh "$GITHUB_REF_NAME" "$GITHUB_SHA"', 'release/publish-github.sh',
                 'release/occ-preflight.sh', 'openssl pkey -in "$RUNNER_TEMP/note4all.key" -passin pass: -noout'):
        if not any(l.startswith(need) or l.startswith('NC_SERVER_DIR=$nc ' + need) for l in lines):
            errs.append(f'release.yml: {need} not called at the start of a line')
    allsteps = [st for _, _, st in steps(rel)]
    def first(word):
        return next((i for i, st in enumerate(allsteps)
                     if any(l.strip().startswith(word) for l in str(st.get('run', '')).splitlines())), None)
    gate = first('release/check-ci.sh "$GITHUB_SHA"')
    if gate is None:
        errs.append('release.yml: release/check-ci.sh "$GITHUB_SHA" not called at the start of a line')
    else:
        for later in ('./fetch-webapp.sh', '( umask 077; printf', 'release/build-release.sh', 'release/publish-github.sh',
                      'release/upload-appstore.sh'):
            i = first(later)
            if i is not None and i < gate:
                errs.append(f'release.yml: {later} runs before the CI gate release/check-ci.sh')
    for jn, job in (rel.get('jobs') or {}).items():
        if (job.get('permissions') or {}).get('checks') != 'read':
            errs.append(f'release.yml/{jn}: CI gate needs the job permission checks: read')
    for _, _, st in steps(rel):  # the GitHub token only where the release is published and in the CI gate
        if 'github.token' in str(st.get('env', '')) and not any(
                w in str(st.get('run', '')) for w in ('release/publish-github.sh', 'release/check-ci.sh')):
            errs.append(f'release.yml: github.token in a step that does not publish: {st.get("name")}')
    if 'secrets.' in re.sub(r'\$\{\{\s*secrets\.(APPSTORE_SIGNING_KEY|APPSTORE_TOKEN)\s*\}\}', '', rel_text):
        errs.append('release.yml: secret other than APPSTORE_SIGNING_KEY / APPSTORE_TOKEN')
    ci_text = open(ci_path).read()
    ci = yaml.safe_load(ci_text)
    common('ci.yml', ci, ci_text, errs)
    if 'secrets.' in ci_text:
        errs.append('ci.yml: uses secrets')
    con = ci.get('on', ci.get(True)) or {}
    # D-c6b: the CI of a commit runs once, on the push to main; the release gate reuses it, so a tag push starts no CI
    if not isinstance(con, dict) or not (con.get('push') or {}).get('branches') or 'tags' in (con.get('push') or {}):
        errs.append('ci.yml: push must name its branches and no tags (a tag push starts no second CI run, D-c6b)')
    if 'WEBAPP_URL: ${{ vars.WEBAPP_URL }}' not in ci_text:
        errs.append('ci.yml: web app URL not from vars.WEBAPP_URL')

    req_path = req_path or os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'release', 'ci-required.txt')
    req = [l.strip() for l in open(req_path) if l.strip()]
    jobs = ci_jobs(ci)
    for n in sorted(set(jobs) - set(req)):
        errs.append(f'release/ci-required.txt: CI job missing (the release would not wait for it): {n}')
    for n in sorted(set(req) - set(jobs)):
        errs.append(f'release/ci-required.txt: no such CI job (the gate would never pass): {n}')
    for e in errs:
        print('FAIL', e)
    if not errs:
        print('workflows: ok')
    return 1 if errs else 0


if __name__ == '__main__':
    sys.exit(main(*sys.argv[1:4]))
