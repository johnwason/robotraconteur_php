# Robot Raconteur client for PHP (experimental)

> **Experimental, client only.** A pure-PHP, synchronous Robot Raconteur client for short-lived connections, such as
> a WordPress plugin reading robot telemetry on each request. It is not a node: it does not host services and does
> not discover nodes, and it supports only the members listed below. Tested against the C++ core v1.4.0 test server.

No extensions beyond what every PHP build has (no FFI, no sockets extension; `rr+wss` needs PHP's usual OpenSSL
support). It needs a 64-bit, little-endian PHP 8.1 or newer, and has been tested with PHP 8.3. It connects with
`stream_socket_client`, so it works on ordinary shared hosting that allows outbound connections.

## Transports

| URL | Connection |
|---|---|
| `rr+tcp://host:port?service=name` | Robot Raconteur's TCP transport (default port 48653) |
| `rr+ws://host[:port]/path?service=name` | WebSocket (default port 80) |
| `rr+wss://host[:port]/path?service=name` | WebSocket over TLS (default port 443); the server certificate and host name are verified |

WebSocket lets PHP reach a Robot Raconteur service hosted inside an ordinary web server at a path, such as an
ASP.NET site, over port 443 through proxies and firewalls that only pass HTTPS. For example
`rr+wss://wstest2.wasontech.com/robotraconteur?service=testobj`. The core's own TCP port also accepts WebSocket
connections, at path `/` only.

For a server whose certificate is not from a public CA, pass PHP's TLS options:
`['ssl' => ['cafile' => '/path/ca.pem']]`. Turning verification off (`verify_peer => false`) is possible but
explicit. Robot Raconteur's own TLS (`rrs+tcp`, `rrs+ws`, `rrs+wss`) is not supported.

## How it works

Service definitions (`.robdef`) are turned into PHP classes ahead of time by the generator `rrphpgen`. Then the
runtime needs no parser and does not download definitions: each connection is one `CreateConnection` and one
`ConnectClientCombined` with `returnservicedefs = "false"`, followed by the requests you make, then a disconnect.

## Supported

| Member | Support |
|---|---|
| property | get and set (`$robot->speed`, `$robot->speed = 1.0`) |
| function | calls (`$robot->add(1, 2)`); generator functions return a `GeneratorClient` (`next`, `nextAll`, `close`, `abort`) |
| objref | `$robot->get_tool()`, `$robot->get_joints($index)`, for indexed objrefs |
| wire | snapshot only: `$robot->state->peekInValue()`, `peekOutValue()`, `pokeOutValue($v)` |
| event, callback, pipe, memory | not supported: throws `NotImplementedException` |

Also supported: every value type (numbers, strings, structs, pods, namedarrays, enums, lists, maps, multidimensional
arrays, `varvalue`), username and password authentication, object and monitor locks, errors as typed exceptions
(including exception types from your service definition), `rr+tcp://` URLs (and the old
`tcp://host:port/node/service` form).

Not supported: Robot Raconteur TLS (`rrs+…`; use `rr+wss`), local transports, discovery, and subscriptions.

## Value mapping

| Robot Raconteur | PHP |
|---|---|
| `double`, `single` | `float` |
| `int8` … `int64`, `uint8` … `uint32` | `int` (range checked when sent) |
| `uint64` | `int`, or a decimal `string` above `PHP_INT_MAX` |
| `bool`, `cdouble`/`csingle` | `bool`, `RobotRaconteur\Complex` |
| `T[]`, `T[n]`, `T[n-]` | list `array` (lengths checked) |
| `T[*]`, `T[m,n]` | `RobotRaconteur\MultiDimArray(dims, data)`, data in column-major order |
| `string` | `string` |
| struct, pod, namedarray | the generated class; any object with the fields (such as `stdClass`) can be sent |
| enum | `int` (constants in the generated class); a value name is also accepted when sending |
| `T{list}`, `T{int32}`, `T{string}` | list, int-keyed or string-keyed `array` |
| `varvalue` | `RobotRaconteur\VarValue(data, type)`; when sending, a plain PHP value is wrapped with a guessed type |

## Use

1. Get the robot's service definitions. If you do not have the `.robdef` files, pull them from the running
   service with the core's generator:

   ```sh
   RobotRaconteurGen --pullservicedef 'rr+wss://example.com/robotraconteur?service=robot' --output-dir robdefs
   ```

2. Generate thunks for the definitions and everything they import. This needs Node 22.18 or newer and a checkout of
   `robotraconteur_typescript` next to this repo (the generator uses its parser):

   ```sh
   node --experimental-transform-types --no-warnings --import ./gen/ts-resolve.mjs gen/rrphpgen.ts \
     --outdir generated [--namespace-prefix Vendor\\Robots] [--include-path dir-of-imported-robdefs] \
     experimental.myrobot.robdef
   ```

   Commit the generated directory with your code. Imports found through `--include-path` are read but not generated:
   to send or receive their types, generate them too (list them on the command line).

3. Load the runtime, then the generated thunks, and connect:

   ```php
   require __DIR__ . '/robotraconteur_php/src/autoload.php';
   require __DIR__ . '/generated/autoload.php';

   use RobotRaconteur\RobotRaconteur;

   $robot = RobotRaconteur::connect('rr+tcp://192.168.1.10:2354?service=robot', [
       'timeout' => 3,            // connect timeout, seconds
       'requestTimeout' => 3,     // per request, seconds
       // 'ssl' => ['cafile' => '/path/ca.pem'],   // rr+wss with a private CA
       // 'username' => 'user', 'credentials' => ['password' => new RobotRaconteur\VarValue('pass', 'string')],
   ]);
   try {
       $position = $robot->joint_position;
       $state = $robot->robot_state->peekInValue()->value;
   } finally {
       RobotRaconteur::disconnect($robot);
   }
   ```

   Errors are thrown as subclasses of `RobotRaconteur\RobotRaconteurException` (for example
   `ConnectionException`, `ServiceNotFoundException`, `ObjectLockedException`, or a generated exception class).

The connection also closes when the last stub of it is freed, so a stub kept past the end of a request still does
not leak a socket. Keep connections short: open, read, close.

## WordPress

`examples/wordpress/rr-telemetry` is an example plugin with a settings page, a REST route that reads the configured
members (cached in a transient, so many visitors share one connection per cache period), and an `[rr_telemetry]`
shortcode that polls it. See its [README](examples/wordpress/rr-telemetry/README.md).

If the visitor's browser can reach the robot directly, the TypeScript client (`robotraconteur_typescript`) over
`rr+ws://` avoids the PHP server in the middle and can use events, pipes and streaming wires.

## Development

Everything builds and runs in podman (`--network=none` except image builds):

```sh
scripts/podman.sh image          # dev image (core build deps, PHP 8.3 CLI)
scripts/podman.sh build          # the core's C++ test server, -j2
scripts/podman.sh gen            # generate thunks for the core's test robdefs; generator tests
scripts/podman.sh test           # message unit tests, php -n check, interop tests against the test server
scripts/podman.sh image-wp       # WordPress image (nginx, php-fpm, SQLite, pinned WordPress and wp-cli)
scripts/podman.sh wptest         # WordPress final check: both plugins on a real WordPress
scripts/podman.sh online         # opt-in, uses the network: tests against wstest2.wasontech.com (ASP.NET)
```

GitHub Actions (`.github/workflows/ci.yml`) runs the same scripts without podman: the generator and its tests,
lint and unit tests on PHP 8.1–8.5, interop tests on PHP 8.1, 8.3 and 8.5, and the WordPress final check. The
online test runs only when started by hand (workflow_dispatch with `online`).

The interop tests run every client test over `rr+tcp`, `rr+ws` to the core, and `rr+ws`/`rr+wss` through nginx at a
path with a test CA.

See `PROGRESS.md` for the state of the work and `docs/spec-discrepancies.md` for notes on the draft standards.

## License

Apache-2.0.
