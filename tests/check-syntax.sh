#!/bin/bash
# Syntax check (bash -n) of shell scripts, each file on its own (bash -n a b only checks a).
# Usage: tests/check-syntax.sh <file>...
set -uo pipefail
rc=0
for f in "$@"; do bash -n "$f" || { echo "check-syntax: $f" >&2; rc=1; }; done
exit $rc
