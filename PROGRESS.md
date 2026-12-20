# Progress

Plan: pure-PHP client with generated thunks (approved 2026-12-20). All milestones are done.

| Milestone | State | Check |
|---|---|---|
| 1. Infrastructure and messages | done | `test/unit/test_message.php`: 410 checks (round trips, layout, limits, 100 LFSR random messages) |
| 2. Generator | done | all 6 robdefs (TestService1–5, service index) generate and pass `php -l`; golden-file test and invalid-robdef test (`node --test`) |
| 3. Connect and basic members | done | interop: properties, functions, errors |
| 4. All values and snapshot members | done | interop: 80,074 checks, 23 client tests (ports of ServiceTestClient, 2, 3 and the ClientTests auth, lock and info tests), minus memories, events, callbacks, pipes, streaming wires |
| 5. WordPress example and README | done | `examples/wordpress/rr-telemetry`, `README.md` |
| 6. WordPress final check | done | `scripts/podman.sh wptest --repeat 3`: 3/3 runs passed on 2026-12-20 |

## Last verification (2026-12-20)

- `scripts/podman.sh test --repeat 3`: 9/9 passed (message unit tests, `php -n` load test, interop).
- `scripts/podman.sh wptest --repeat 3`: 3/3 passed. Each run: fresh WordPress 7.2 on nginx + php-fpm 8.3 + SQLite;
  8 groups of client tests run through REST (all 23 client tests, 0 failures); the example plugin's REST read
  (values, cache, wire peek, unknown member, a failed read gives 502, private mode gives 401), settings page and
  sanitizing, and the shortcode page; 200 sequential and 20×5 concurrent connect/read/disconnect requests and 40
  concurrent example reads; no connections left open to the test server; no PHP notices, warnings or errors in any
  log.

## WebSocket transport (merged into master 2026-12-20)

`rr+ws` and `rr+wss` (`src/WebSocket.php`), so PHP can reach Robot Raconteur hosted in a web server (ASP.NET) at
a path, over port 443.

- `scripts/podman.sh test --repeat 3`: 12/12 passed. Interop runs the 23 client tests over four transports (tcp, ws
  to the core, ws through nginx at `/robotraconteur`, wss through nginx with a test CA): 320,357 checks, plus
  transport tests (certificate and host-name verification, 404, redirect, wss to plain HTTP, 50 short connections).
  WebSocket unit tests: 303 checks (handshake, frame sizes, fragments, ping, close, malformed frames).
- `scripts/podman.sh wptest --repeat 3`: 3/3 passed, now also running every client test group over `rr+ws`
  through WordPress's own nginx at `/robotraconteur`, and the example plugin reading over `rr+ws`.
- `scripts/podman.sh online`: 78/78 against `rr+wss://` and `rr+ws://wstest2.wasontech.com/robotraconteur`
  (ASP.NET): about 0.3–0.5 s to connect, 70–80 ms per call, 0.5–0.6 s per connect, call, disconnect from the test
  machine.
- The core's test server is started with `ROBOTRACONTEUR_TCP_SERVER_REUSEADDR=true`: WebSocket servers close TCP
  first, so the port sits in TIME_WAIT and back-to-back test runs could not bind it.

## CI (2026-12-20)

GitHub Actions, no podman: generator and golden test; lint and unit tests on PHP 8.1, 8.2, 8.3, 8.4, 8.5; interop
(all four transports) on 8.1, 8.3, 8.5; the WordPress final check on the runner's nginx and php-fpm 8.3. The core's
test server is built once per pinned commit and cached. CI found that `str_split('')` is `['']` on PHP 8.1 (fixed).

## Known limits and ideas

- Generated thunks are needed for every type sent or received, including types from imported definitions. The
  generated `autoload.php` registers only the definitions given on the command line.
- The test-environment mu-plugin `test/wordpress/no-updates.php` stubs WordPress's own update checks, which
  otherwise log warnings in a container with no network.
- Not tested: PHP 8.1 and 8.2 (no 8.2+ syntax is used), 32-bit PHP and big-endian hosts (both refused with an error at first use).
