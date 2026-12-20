#!/usr/bin/env bash
# WordPress final check (scripts/podman.sh wptest, image docker/Dockerfile.wp, --network=none): a fresh WordPress
# on nginx + php-fpm + SQLite with the example plugin (examples/wordpress/rr-telemetry) and the test plugin
# (test/wordpress/rr-php-wp-test), both bundling the runtime and the generated thunks, against the core's C++
# test server on localhost. Needs scripts/podman.sh build and gen first. Runs as root (php-fpm -R, nginx); in CI
# with sudo. WP_DIST holds the pinned WordPress, SQLite plugin (wordpress.tar.gz, sqlite.zip) and wp on the PATH.
#   scripts/test_wordpress.sh [--repeat N] [--keep]
set -euo pipefail
cd "$(dirname "$0")/.."
REPO=$PWD
RR_SRC=${RR_SRC:-$REPO/../robotraconteur}
WP_DIST=${WP_DIST:-/opt/wp-dist}
PHP_FPM=${PHP_FPM:-php-fpm8.3}
REPEAT=1
KEEP=0
while [ $# -gt 0 ]; do
  case "$1" in
    --repeat) REPEAT="$2"; shift 2 ;;
    --keep) KEEP=1; shift ;;
    *) echo "test_wordpress.sh: unknown argument $1" >&2; exit 2 ;;
  esac
done

SERVER_BIN=$REPO/build/rr/test/out/bin/robotraconteur_test_server
GENERATED=$REPO/build/generated
[ -x "$SERVER_BIN" ] || { echo "no test server: run scripts/podman.sh build" >&2; exit 1; }
[ -f "$GENERATED/autoload.php" ] || { echo "no generated thunks: run scripts/podman.sh gen" >&2; exit 1; }

BASE=/tmp/wpcheck
W=$BASE/wordpress
URL=http://localhost:8080
S1='rr+tcp://localhost:22222?service=RobotRaconteurTestService'
S2='rr+tcp://localhost:22222?service=RobotRaconteurTestService2'
WP() { wp --allow-root --path="$W" "$@"; }
CHECK() { php "$REPO/test/wordpress/check.php" "$@"; }
log() { echo "== $*"; }

PIDS=()
cleanup() {
  exec 3>&- 2>/dev/null || true
  for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null || true; done
  [ -f $BASE/nginx.pid ] && kill "$(cat $BASE/nginx.pid)" 2>/dev/null || true
  [ -f $BASE/php-fpm.pid ] && kill "$(cat $BASE/php-fpm.pid)" 2>/dev/null || true
  wait 2>/dev/null || true
}
trap cleanup EXIT

bundle() { # plugin source dir, destination
  local dst="$2"
  cp -r "$1" "$dst"
  mkdir -p "$dst/lib"
  cp -r "$REPO/src" "$dst/lib/robotraconteur"
  cp -r "$GENERATED" "$dst/generated"
}

start_server() {
  rm -f $BASE/server.in; mkfifo $BASE/server.in
  ROBOTRACONTEUR_TCP_SERVER_REUSEADDR=true "$SERVER_BIN" --robotraconteur-discovery-listening-enable=false --robotraconteur-discovery-announce-enable=false \
    --robotraconteur-tcp-listen-localhost=true < $BASE/server.in > $BASE/server.log 2>&1 &
  PIDS+=($!)
  exec 3> $BASE/server.in
  for _ in $(seq 100); do grep -q "Server started" $BASE/server.log && return 0; sleep 0.1; done
  cat $BASE/server.log; echo "test server did not start" >&2; exit 1
}

setup_wordpress() {
  tar -xzf "$WP_DIST/wordpress.tar.gz" -C $BASE
  unzip -q "$WP_DIST/sqlite.zip" -d "$W/wp-content/plugins"
  local sq="$W/wp-content/plugins/sqlite-database-integration"
  sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$sq#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
    "$sq/db.copy" > "$W/wp-content/db.php"
  mkdir -p "$W/wp-content/mu-plugins"
  cp "$REPO/test/wordpress/no-updates.php" "$W/wp-content/mu-plugins/"
  bundle "$REPO/examples/wordpress/rr-telemetry" "$W/wp-content/plugins/rr-telemetry"
  bundle "$REPO/test/wordpress/rr-php-wp-test" "$W/wp-content/plugins/rr-php-wp-test"
  mkdir -p "$W/wp-content/plugins/rr-php-wp-test/support"
  cp "$REPO"/test/support/{harness,ClientTests,ServiceTestClient,ServiceTestClient2,ServiceTest2,ServiceTestUtil,TestVectors}.php \
    "$W/wp-content/plugins/rr-php-wp-test/support/"
  cp "$RR_SRC/test/data/test_vectors.bin" "$W/wp-content/plugins/rr-php-wp-test/"

  WP config create --dbname=wp --dbuser=wp --dbpass=wp --dbhost=localhost --skip-check --quiet --extra-php <<PHP
define('DB_DIR', '$BASE/db');
define('DB_FILE', 'wp.sqlite');
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('AUTOMATIC_UPDATER_DISABLED', true);
define('WP_AUTO_UPDATE_CORE', false);
PHP
  mkdir -p $BASE/db
  WP core install --url=$URL --title="RR PHP check" --admin_user=admin --admin_password=admin-pass-not-secret \
    --admin_email=admin@example.invalid --skip-email --quiet
  WP rewrite structure '/%postname%/' --quiet
  WP plugin activate rr-php-wp-test rr-telemetry --quiet
}

start_web() {
  cat > $BASE/php-fpm.conf <<CONF
[global]
pid = $BASE/php-fpm.pid
error_log = $BASE/php-fpm.log
daemonize = yes
[www]
user = root
group = root
listen = $BASE/php-fpm.sock
pm = static
pm.max_children = 4
pm.max_requests = 0
catch_workers_output = yes
php_admin_value[error_log] = $BASE/php-errors.log
php_admin_flag[log_errors] = on
php_admin_value[ffi.enable] = false
php_admin_value[memory_limit] = 256M
CONF
  "$PHP_FPM" -R -y $BASE/php-fpm.conf
  cat > $BASE/nginx.conf <<CONF
user root;
worker_processes 2;
pid $BASE/nginx.pid;
error_log $BASE/nginx-error.log;
events { worker_connections 256; }
http {
  include /etc/nginx/mime.types;
  access_log $BASE/nginx-access.log;
  client_body_temp_path $BASE/nginx-tmp/body;
  fastcgi_temp_path $BASE/nginx-tmp/fastcgi;
  proxy_temp_path $BASE/nginx-tmp/proxy;
  uwsgi_temp_path $BASE/nginx-tmp/uwsgi;
  scgi_temp_path $BASE/nginx-tmp/scgi;
  server {
    listen 127.0.0.1:8080;
    root $W;
    index index.php;
    location / { try_files \$uri \$uri/ /index.php?\$args; }
    # Robot Raconteur hosted at a path of the web site, as an ASP.NET site would; the core serves WebSocket at /
    location = /robotraconteur {
      proxy_pass http://127.0.0.1:22222/;
      proxy_http_version 1.1;
      proxy_set_header Upgrade \$http_upgrade;
      proxy_set_header Connection "upgrade";
      proxy_read_timeout 600s;
    }
    location ~ \.php\$ {
      include /etc/nginx/fastcgi_params;
      fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
      fastcgi_read_timeout 600;
      fastcgi_pass unix:$BASE/php-fpm.sock;
    }
  }
}
CONF
  mkdir -p $BASE/nginx-tmp
  nginx -c $BASE/nginx.conf
  for _ in $(seq 50); do curl -fs -o /dev/null $URL/ && return 0; sleep 0.2; done
  echo "WordPress did not answer" >&2; cat $BASE/nginx-error.log $BASE/php-fpm.log >&2; exit 1
}

get() { curl -fsS --max-time 600 "$URL$1"; }

rr_sockets() { ss -Htn state established "( dport = :22222 )" | wc -l; }

one_run() {
  rm -rf $BASE; mkdir -p $BASE
  PIDS=()
  start_server
  setup_wordpress
  start_web

  log "client test groups"
  local groups
  groups=$(get /wp-json/rr-php-wp-test/v1/groups | CHECK groups)
  for g in $groups; do get /wp-json/rr-php-wp-test/v1/run/$g | CHECK group "$g"; done
  log "client test groups over rr+ws through this site's nginx"
  for g in $groups; do get "/wp-json/rr-php-wp-test/v1/run/$g?transport=ws" | CHECK group "$g"; done

  log "example plugin: REST read"
  WP --quiet option update rr_telemetry_settings --format=json \
    "{\"url\":\"$S1\",\"members\":\"d1\",\"cache_ms\":60000,\"timeout\":3,\"username\":\"\",\"password\":\"secret-pass\",\"public\":true}"
  [ "$(get /wp-json/rr-telemetry/v1/read | CHECK telemetry '{"d1":12.345}')" = false ] || { echo "first read was cached" >&2; exit 1; }
  [ "$(get /wp-json/rr-telemetry/v1/read | CHECK telemetry '{"d1":12.345}')" = true ] || { echo "second read was not cached" >&2; exit 1; }
  WP transient delete rr_telemetry_cache --quiet
  WP --quiet option patch update rr_telemetry_settings url "$S2"
  WP --quiet option patch update rr_telemetry_settings members "peekwire, testenum1_prop, no_such_member"
  get /wp-json/rr-telemetry/v1/read | CHECK telemetry '{"peekwire":56295674,"testenum1_prop":-1,"no_such_member":null}' > /dev/null
  WP transient delete rr_telemetry_cache --quiet
  WP --quiet option patch update rr_telemetry_settings url 'rr+ws://localhost:8080/robotraconteur?service=RobotRaconteurTestService2'
  get /wp-json/rr-telemetry/v1/read | CHECK telemetry '{"peekwire":56295674,"testenum1_prop":-1}' > /dev/null
  WP transient delete rr_telemetry_cache --quiet
  WP --quiet option patch update rr_telemetry_settings url 'rr+tcp://localhost:22222?service=NoSuchService'
  local code
  code=$(curl -s -o $BASE/err.json -w '%{http_code}' $URL/wp-json/rr-telemetry/v1/read)
  [ "$code" = 502 ] && grep -q rr_telemetry_read_failed $BASE/err.json || { echo "a failed read gave $code" >&2; cat $BASE/err.json; exit 1; }
  WP --quiet option patch update rr_telemetry_settings public false --format=json
  code=$(curl -s -o /dev/null -w '%{http_code}' $URL/wp-json/rr-telemetry/v1/read)
  [ "$code" = 401 ] || { echo "a private read by a visitor gave $code" >&2; exit 1; }
  WP --quiet option patch update rr_telemetry_settings public true --format=json
  WP --quiet option patch update rr_telemetry_settings url "$S1"
  WP --quiet option patch update rr_telemetry_settings members "d1"
  WP transient delete rr_telemetry_cache --quiet
  WP eval-file "$REPO/test/wordpress/check_admin.php"

  log "example plugin: shortcode page"
  local id page
  id=$(WP post create --post_type=page --post_status=publish --post_title=Telemetry --post_name=telemetry \
    --post_content='[rr_telemetry interval="500"]' --porcelain)
  page=$(get /telemetry/)
  for want in 'class="rr-telemetry"' 'data-interval="500"' 'data-member="d1"' 'rr-telemetry/assets/rr-telemetry.js' \
              "data-url=\"$URL/wp-json/rr-telemetry/v1/read\""; do
    grep -qF "$want" <<< "$page" || { echo "page $id lacks $want" >&2; exit 1; }
  done

  log "stress: 200 sequential requests"
  local before after
  before=$(rr_sockets)
  for _ in $(seq 200); do get "/wp-json/rr-php-wp-test/v1/stress?n=1" | CHECK stress 1 > /dev/null; done
  log "stress: 20 concurrent requests of 5 connections"
  seq 20 | xargs -P 20 -I{} sh -c "curl -fsS --max-time 300 '$URL/wp-json/rr-php-wp-test/v1/stress?n=5' | php $REPO/test/wordpress/check.php stress 5 > /dev/null"
  log "concurrent example reads"
  seq 40 | xargs -P 20 -I{} sh -c "curl -fsS --max-time 60 '$URL/wp-json/rr-telemetry/v1/read' | php $REPO/test/wordpress/check.php telemetry '{\"d1\":12.345}' > /dev/null"
  sleep 1
  after=$(rr_sockets)
  [ "$after" -le "$before" ] || { echo "leaked connections to the test server: $before before, $after after" >&2; ss -tnp | grep 22222 >&2; exit 1; }
  echo "connections to the test server: $before before, $after after"

  log "logs"
  if grep -E "PHP (Fatal error|Parse error|Warning|Notice|Deprecated)|Uncaught" "$W/wp-content/debug.log" $BASE/php-errors.log $BASE/php-fpm.log 2>/dev/null; then
    echo "PHP errors in the logs" >&2; exit 1
  fi
  # The only log lines the plugins write are the expected failed read
  if [ -f "$W/wp-content/debug.log" ] && grep -v "rr-telemetry: RobotRaconteur\\\\ServiceNotFoundException: Service not found" "$W/wp-content/debug.log" | grep -q .; then
    echo "unexpected lines in debug.log:" >&2; cat "$W/wp-content/debug.log" >&2; exit 1
  fi
  if grep -E "\[(error|crit|alert|emerg)\]" $BASE/nginx-error.log; then echo "nginx errors" >&2; exit 1; fi
  awk '$9 >= 500 && $7 !~ /rr-telemetry\/v1\/read/' $BASE/nginx-access.log | grep . && { echo "HTTP 5xx in the access log" >&2; exit 1; }

  cleanup
  trap cleanup EXIT
}

for i in $(seq "$REPEAT"); do
  log "WordPress final check: run $i/$REPEAT"
  one_run
  echo "WordPress final check: run $i/$REPEAT passed"
done
[ "$KEEP" = 1 ] || rm -rf $BASE
echo "WordPress final check: $REPEAT/$REPEAT runs passed"
