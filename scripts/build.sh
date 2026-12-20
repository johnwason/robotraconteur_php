#!/usr/bin/env bash
# Builds the C++ core's robotraconteur_test_server, in the dev container (scripts/podman.sh build).
# Only the targets the PHP tests need; JOBS (default 2) parallel jobs.
set -euo pipefail
PHP_DIR=/work/robotraconteur_php
RR_SRC=${RR_SRC:-/work/robotraconteur}
BUILD=$PHP_DIR/build
JOBS=${JOBS:-2}
cmake -S "$RR_SRC" -B "$BUILD/rr" -G Ninja \
  -DCMAKE_C_COMPILER_LAUNCHER=ccache -DCMAKE_CXX_COMPILER_LAUNCHER=ccache \
  -DCMAKE_BUILD_TYPE=Release -DBUILD_SHARED_LIBS=OFF \
  -DBUILD_GEN=ON -DBUILD_TESTING=ON -DBUILD_DOCUMENTATION=OFF
cmake --build "$BUILD/rr" --target robotraconteur_test_server RobotRaconteurGen -j "$JOBS"
bin=$(find "$BUILD/rr" -name robotraconteur_test_server -type f -perm -u+x | head -1)
echo "build.sh: test server at $bin"
