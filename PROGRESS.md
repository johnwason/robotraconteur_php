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

## Known limits and ideas

- Generated thunks are needed for every type sent or received, including types from imported definitions. The
  generated `autoload.php` registers only the definitions given on the command line.
- The test-environment mu-plugin `test/wordpress/no-updates.php` stubs WordPress's own update checks, which
  otherwise log warnings in a container with no network.
- Not tested: PHP 8.1 and 8.2 (no 8.2+ syntax is used), 32-bit PHP and big-endian hosts (both refused with an error at first use).
