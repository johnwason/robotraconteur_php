#!/usr/bin/env bash
# Downloads the pinned WordPress, SQLite Database Integration plugin and wp-cli (scripts/pins.sh), checks their
# sha256, and puts them in DIR (wordpress.tar.gz, sqlite.zip, wp). Used by CI; docker/Dockerfile.wp does the same.
#   scripts/fetch_wp.sh DIR
set -euo pipefail
. "$(dirname "$0")/pins.sh"
dir=$1
mkdir -p "$dir"
cd "$dir"
curl -fsSLo wordpress.tar.gz "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz"
echo "${WP_SHA256}  wordpress.tar.gz" | sha256sum -c -
curl -fsSLo sqlite.zip "https://downloads.wordpress.org/plugin/sqlite-database-integration.${WP_SQLITE_VERSION}.zip"
echo "${WP_SQLITE_SHA256}  sqlite.zip" | sha256sum -c -
curl -fsSLo wp "https://github.com/wp-cli/wp-cli/releases/download/v${WP_CLI_VERSION}/wp-cli-${WP_CLI_VERSION}.phar"
echo "${WP_CLI_SHA256}  wp" | sha256sum -c -
chmod 0755 wp
