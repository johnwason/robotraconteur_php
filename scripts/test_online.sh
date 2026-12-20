#!/usr/bin/env bash
# Opt-in online test, run by scripts/podman.sh online (uses the network): the PHP client against public servers.
# Steps 1 and 3 run here (dev image, network); step 2 (rrphpgen, Node image, no network) is run by podman.sh.
#   scripts/test_online.sh pull    pull the robdef from wstest2.wasontech.com with RobotRaconteurGen
#   scripts/test_online.sh test    run test/online/*.php
set -euo pipefail
cd /work/robotraconteur_php
case "${1:-}" in
  pull)
    rm -rf build/online; mkdir -p build/online
    build/rr/out/bin/RobotRaconteurGen --pullservicedef 'rr+wss://wstest2.wasontech.com/robotraconteur?service=testobj' \
      --output-dir build/online
    ;;
  test)
    rc=0
    for f in test/online/*.php; do
      echo "== $f"
      php -d zend.assertions=1 "$f" || rc=1
    done
    exit $rc
    ;;
  *) echo "usage: test_online.sh pull|test" >&2; exit 2 ;;
esac
