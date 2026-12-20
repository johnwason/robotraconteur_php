# robotraconteur_php

Experimental pure-PHP Robot Raconteur client: client only, synchronous, short-lived connections (WordPress).
Service definitions are compiled ahead of time to PHP thunks by `gen/rrphpgen.ts`; the runtime has no robdef parser
and connects with `ConnectClientCombined` + `returnservicedefs = "false"`.

## Rules for working here

- Work only in `/home/wasonj/scratch/rr_php`, `/tmp` and the Claude folders. No local network access.
- Every build and test runs in podman with `-j2` and `--network=none` (`scripts/podman.sh`). Only the image builds
  (`image`, `image-wp`) and the opt-in `online` command use the network. The user allowed online tests against
  wstest2.wasontech.com (2026-12-20); no other public host. There is no PHP on the host.
- `../robotraconteur` (core, pinned v1.4.0 `e1e423a4`), `../robotraconteur_typescript`,
  `../robotraconteur_standards` and `../robotraconteur_julia` are read-only references. Do not edit them.
- Authority: C++ core > standards drafts > TypeScript port. Record disagreements in `docs/spec-discrepancies.md`.
- Small commits; remote `origin` is https://github.com/johnwason/robotraconteur_php (public: never commit secrets).
  Push only when the user asks. Commit messages end with the Co-Authored-By line.
- Out of scope, by decision: memories (dropped by the user), events, callbacks, pipes, streaming wires, services,
  discovery, Robot Raconteur TLS (`rrs+…`). WebSockets (`rr+ws`, `rr+wss`) are supported.

## Layout

- `src/`: runtime, namespace `RobotRaconteur` (`autoload.php` loads it). `Message.php` (message v2),
  `Client.php` (URL parsing, `TcpConnection`, `ClientContext`), `WebSocket.php` (handshake and frames), `ServiceStub.php` (stub base, `WireClient`,
  `GeneratorClient`, `RobotRaconteur::connect`), `Pack.php` (values ↔ elements, driven by type strings),
  `Types.php` (`TypeDef` parser for type strings, `TypeRegistry`), `Numeric.php`, `Values.php`, `Errors.php`
  (generated from the core's `Error.h`).
- `gen/rrphpgen.ts`: generator. Imports the TypeScript port's parser and validator in place;
  `gen/ts-resolve.mjs` is the loader that makes that work under Node type stripping. Golden test in `gen/tests/`
  (`scripts/podman.sh gen --update-golden` regenerates it).
- `test/unit`, `test/interop` (client tests in `test/support/ClientTests.php`, against the core's C++
  `robotraconteur_test_server`), `test/wordpress` (test plugin + checks for `scripts/test_wordpress.sh`).
- `examples/wordpress/rr-telemetry`: example plugin.

## Commands

```sh
scripts/podman.sh image | build | gen | test [--repeat N] [files] | image-wp | wptest [--repeat N] | shell [cmd]
scripts/podman.sh online   # opt-in, network: pull wstest2's robdef with RobotRaconteurGen, generate, test
RRTEST_ONLY=TestPods RRTEST_TRANSPORT=wss-proxy scripts/podman.sh test test/interop/test_interop.php   # one test, one transport
```

CI: `.github/workflows/ci.yml` (GitHub Actions, no podman) runs the same scripts with the reference repos checked
out as siblings at the commits in `scripts/pins.sh` (`RR_COMMIT`, `TS_COMMIT`); keep the scripts free of `/work`
paths.

`build` must run before `test`/`wptest` (test server in `build/rr`), and `gen` before both (`build/generated`).
