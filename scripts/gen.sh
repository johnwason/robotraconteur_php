#!/usr/bin/env bash
# Generates PHP thunks for the core's test robdefs into build/generated (scripts/podman.sh gen in the Node image,
# and CI), then runs the generator tests. Needs the sibling checkouts ../robotraconteur and
# ../robotraconteur_typescript.
set -euo pipefail
# --update-golden rewrites gen/tests/golden from the current generator (review the diff before committing)
[ "${1:-}" = "--update-golden" ] && export RRPHPGEN_UPDATE_GOLDEN=1
cd "$(dirname "$0")/.."
RR=${RR_SRC:-../robotraconteur}
rm -rf build/generated
node --experimental-transform-types --no-warnings --import ./gen/ts-resolve.mjs gen/rrphpgen.ts --outdir build/generated \
  "$RR"/test/robdef/*.robdef "$RR"/RobotRaconteurCore/src/RobotRaconteurServiceIndex.robdef
if [ -d gen/tests ] && ls gen/tests/*.test.ts > /dev/null 2>&1; then
  node --experimental-transform-types --no-warnings --import ./gen/ts-resolve.mjs --test gen/tests/*.test.ts
fi
