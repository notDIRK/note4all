#!/bin/bash
# Scans the whole git history (added lines, commit messages, author/committer mails, file names) for private
# network data: RFC1918/CGNAT addresses, internal host names, the private mail domain, home paths.
# Second line behind the pre-push hook. Usage: tests/check-private.sh [repo dir]
# The patterns are put together at run time, so this file does not match itself.
set -uo pipefail
cd "${1:-$(dirname "$0")/..}"
o='[0-9]{1,3}'
pats=(
	"\\b1""0\\.$o\\.$o\\.$o\\b"                          # 10/8
	"\\b17""2\\.(1[6-9]|2[0-9]|3[01])\\.$o\\.$o\\b"      # 172.16/12
	"\\b19""2\\.16""8\\.$o\\.$o\\b"                       # 192.168/16
	"\\b10""0\\.(6[4-9]|[7-9][0-9]|1[01][0-9]|12[0-7])\\.$o\\.$o\\b"   # 100.64/10
	"[a-z0-9-]+\\.intra""net\\.[a-z]"
	"[a-z0-9-]+\\.inter""nal\\b"
	"wol""beck\\.net"
	"/ho""me/[a-z][a-z0-9_-]*/"
)
# Commit messages, author/committer mails unfiltered; from the diffs only added lines; plus file names.
text=$(git log --all --format='commit %H%n%ae%n%ce%n%B'
	git log --all -p --no-ext-diff --no-textconv --format= | grep -E '^\+' | grep -Ev '^\+\+\+ '
	git log --all --name-only --format=)
text=${text//host.docker.internal/}   # allowed (Docker's own name)
hits=0
for i in "${!pats[@]}"; do
	m=$(grep -nEio "${pats[$i]}" <<<"$text" | sort -u)
	if [[ -n $m ]]; then hits=1; echo "FAIL private data, pattern #$i: $(wc -l <<<"$m") hit(s)"; sed 's/^/  /' <<<"$m" | head -20; fi
done
[[ $hits == 0 ]] && echo "private scan: clean ($(wc -l <<<"$text") lines)"
exit $hits
