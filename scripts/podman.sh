#!/usr/bin/env bash
# Build/run helper. All builds and tests run in podman with --network=none; only "image" and "image-wp" use
# the network (apt and pinned downloads).
#   scripts/podman.sh image            build the dev image (core build deps + php8.3-cli)
#   scripts/podman.sh build            build the core's C++ test server (build/rr)
#   scripts/podman.sh gen              generate PHP thunks for the test robdefs (Node image)
#   scripts/podman.sh test [args..]    run the PHP tests (scripts/test.sh)
#   scripts/podman.sh image-wp         build the WordPress test image
#   scripts/podman.sh wptest           run the WordPress final check (scripts/test_wordpress.sh)
#   scripts/podman.sh shell [cmd..]    shell in the dev container
#   scripts/podman.sh online           opt-in tests against public servers (wstest2.wasontech.com); uses the network
# ../robotraconteur (the core) and ../robotraconteur_typescript are mounted read-only.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
RR_SRC_DIR="${RR_SRC_DIR:-$HERE/../robotraconteur}"
TS_SRC_DIR="${TS_SRC_DIR:-$HERE/../robotraconteur_typescript}"
IMAGE="${RRPHP_IMAGE:-localhost/rr-php-dev:latest}"
WP_IMAGE="${RRPHP_WP_IMAGE:-localhost/rr-php-wp:latest}"
# shellcheck source=pins.sh
. "$HERE/scripts/pins.sh"
export JOBS="${JOBS:-2}"

check_core() {
  local head
  head=$(git -C "$RR_SRC_DIR" rev-parse HEAD)
  if [ "$head" != "$RR_COMMIT" ]; then
    echo "podman.sh: core checkout $RR_SRC_DIR is at $head, pinned $RR_COMMIT" >&2
    exit 1
  fi
}

run() {
  local image="$1"; shift
  podman volume exists rr-php-cache || podman volume create rr-php-cache >/dev/null
  podman run --rm -i $( [ -t 0 ] && echo -t ) \
    --network="${RRPHP_NETWORK:-none}" \
    --userns=keep-id ${RRPHP_PODMAN_ARGS:-} \
    -e HOME=/tmp/home -e JOBS="$JOBS" \
    $(for v in REPEAT RRTEST_VERBOSE RRTEST_ONLY RRTEST_TRANSPORT; do [ -n "${!v:-}" ] && echo "-e $v=${!v}"; done) \
    -v "$RR_SRC_DIR:/work/robotraconteur:ro,Z" \
    -v "$TS_SRC_DIR:/work/robotraconteur_typescript:ro,Z" \
    -v "$HERE:/work/robotraconteur_php:Z" \
    -v rr-php-cache:/cache \
    -w /work/robotraconteur_php \
    "$image" bash -c 'mkdir -p $HOME /cache/ccache; '"$*"
}

cmd="${1:-build}"; shift || true
case "$cmd" in
  image)    podman build -t "$IMAGE" -f "$HERE/docker/Dockerfile.dev" "$HERE/docker" ;;
  image-wp) podman build -t "$WP_IMAGE" -f "$HERE/docker/Dockerfile.wp" \
              $(for v in WP_VERSION WP_SHA256 WP_SQLITE_VERSION WP_SQLITE_SHA256 WP_CLI_VERSION WP_CLI_SHA256; do echo "--build-arg $v=${!v}"; done) \
              "$HERE/docker" ;;
  build)    check_core; run "$IMAGE" "scripts/build.sh $*" ;;
  gen)      run "$NODE_IMAGE" "scripts/gen.sh $*" ;;
  test)     run "$IMAGE" "scripts/test.sh $*" ;;
  wptest)   RRPHP_PODMAN_ARGS="--userns= ${RRPHP_PODMAN_ARGS:-}" run "$WP_IMAGE" "scripts/test_wordpress.sh $*" ;;
  shell)    run "$IMAGE" "${*:-bash}" ;;
  online)   RRPHP_NETWORK=pasta run "$IMAGE" "scripts/test_online.sh pull"
            run "$NODE_IMAGE" "node --experimental-transform-types --no-warnings --import ./gen/ts-resolve.mjs gen/rrphpgen.ts --outdir build/online/generated build/online/*.robdef"
            RRPHP_NETWORK=pasta run "$IMAGE" "scripts/test_online.sh test" ;;
  online-shell) RRPHP_NETWORK=pasta run "$IMAGE" "${*:-bash}" ;;
  *) echo "unknown command $cmd" >&2; exit 2 ;;
esac
