# rr-telemetry: example WordPress plugin

Shows robot telemetry on a WordPress page, read with the experimental pure-PHP Robot Raconteur client.

- **Settings › Robot telemetry**: the robot URL (`rr+tcp://host:port?service=name`, or
  `rr+wss://example.com/robotraconteur?service=name` for a service hosted in a web server), the members to read (properties,
  or wires, whose in value is peeked), the cache time, a timeout, optional username and password, and whether
  visitors may read the values.
- **REST route** `GET /wp-json/rr-telemetry/v1/read` returns `{"time_ms": …, "values": {"member": value, …},
  "cached": bool}`. A read connects, reads each member, and disconnects. The result is cached in a transient for the
  cache time, and while one request refreshes it, others get the previous value, so the robot sees about one
  connection per cache period, however many visitors there are. A failed read returns HTTP 502 and is logged
  with `error_log` (the robot's error text is not shown to visitors).
- **Shortcode** `[rr_telemetry interval="1000"]` renders a table of the members and polls the route (slower while
  the tab is hidden).

## Bundle before installing

The plugin does not include the client or the thunks for your robot. Add them:

```sh
cp -r robotraconteur_php/src rr-telemetry/lib/robotraconteur
node --experimental-transform-types --no-warnings --import robotraconteur_php/gen/ts-resolve.mjs \
  robotraconteur_php/gen/rrphpgen.ts --outdir rr-telemetry/generated your.robot.robdef its-imports.robdef
```

Then zip `rr-telemetry/` and install it. If another plugin bundles the client too, the first copy loaded is used.

## Notes

- The password is stored in the WordPress options table like other plugin settings. Use a robot account that can
  only read.
- The web server must be able to reach the robot. Many shared hosts block outbound connections to arbitrary ports
  but allow 443, so `rr+wss` to a service behind an HTTPS server is the most likely to work.
- Values are converted to JSON: complex numbers as `{"real", "imag"}`, multidimensional arrays as
  `{"dims", "data"}`, and structs, pods and namedarrays as objects.
- Tested by `scripts/podman.sh wptest` in this repo (WordPress 7.2, nginx, php-fpm 8.3).
