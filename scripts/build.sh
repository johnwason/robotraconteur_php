#!/usr/bin/env bash
# Builds the C++ core's robotraconteur_test_server and RobotRaconteurGen (scripts/podman.sh build, and CI).
# Only the targets the PHP tests need; JOBS (default 2) parallel jobs. The core is the sibling checkout
# ../robotraconteur unless RR_SRC is set.
set -euo pipefail
PHP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
RR_SRC=${RR_SRC:-$PHP_DIR/../robotraconteur}
BUILD=$PHP_DIR/build
JOBS=${JOBS:-2}
launcher=()
if command -v ccache > /dev/null; then
  launcher=(-DCMAKE_C_COMPILER_LAUNCHER=ccache -DCMAKE_CXX_COMPILER_LAUNCHER=ccache)
fi
cmake -S "$RR_SRC" -B "$BUILD/rr" -G Ninja "${launcher[@]}" \
  -DCMAKE_BUILD_TYPE=Release -DBUILD_SHARED_LIBS=OFF \
  -DBUILD_GEN=ON -DBUILD_TESTING=ON -DBUILD_DOCUMENTATION=OFF
cmake --build "$BUILD/rr" --target robotraconteur_test_server RobotRaconteurGen -j "$JOBS"
bin=$(find "$BUILD/rr" -name robotraconteur_test_server -type f -perm -u+x | head -1)
echo "build.sh: test server at $bin"
