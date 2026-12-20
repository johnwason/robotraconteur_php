# Pinned dependency versions. Sourced by the scripts. Keep in sync with CLAUDE.md ("Pinned dependencies").
RR_COMMIT=e1e423a4ccebfba22c4548763ca777ccdda6314e   # core release v1.4.0 (../robotraconteur, read-only)
NODE_IMAGE=docker.io/library/node:22-bookworm-slim   # generator (type stripping needs Node >= 22.18)
# WordPress final check (docker/Dockerfile.wp). sha256 computed from the official HTTPS downloads on 2026-12-20.
WP_VERSION=7.2
WP_SHA256=acacf7a3a824549863e0815ad0f6b2733af8e57483957d44144bf1ba0fa8fc40
WP_SQLITE_VERSION=3.2.1
WP_SQLITE_SHA256=931fb6767b8296e69eb6e681725f4b194cc7faabb9b0976150553d14277bf798
WP_CLI_VERSION=3.0.1
WP_CLI_SHA256=9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161
