#!/usr/bin/env bash
# Runs the PHP tests in the dev container (scripts/podman.sh test).
#   scripts/test.sh [--repeat N] [test files...]   default: test/unit, test/interop and test/examples
# Every file runs in its own php process. Leftover C++ test servers (after a timeout) are killed by pid.
set -euo pipefail
cd "$(dirname "$0")/.."
repeat=${REPEAT:-1}
files=()
while [ $# -gt 0 ]; do
  case "$1" in
    --repeat) repeat=$2; shift 2 ;;
    *) files+=("$1"); shift ;;
  esac
done
if [ ${#files[@]} -eq 0 ]; then
  shopt -s nullglob
  files=(test/unit/*.php test/interop/*.php test/examples/*.php)
fi
php --version | head -1
pass=0; fail=0
for r in $(seq 1 "$repeat"); do
  for f in "${files[@]}"; do
    echo "== run $r/$repeat: $f"
    pidfile=$(mktemp)
    if RRPHP_TEST_PIDFILE="$pidfile" timeout 600 php -d zend.assertions=1 -d memory_limit=1G "$f"; then
      pass=$((pass + 1))
    else
      echo "FAILED: run $r $f"
      fail=$((fail + 1))
    fi
    while read -r pid; do
      kill -0 "$pid" 2>/dev/null && { echo "killing leftover test server $pid"; kill -9 "$pid"; }
    done < "$pidfile"
    rm -f "$pidfile"
  done
done
echo "test.sh: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
