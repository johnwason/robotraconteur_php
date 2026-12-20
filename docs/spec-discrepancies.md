# Spec discrepancies

Differences found while implementing this client between the draft standards
(`robotraconteur_standards/draft`), the C++ core (v1.4.0, `e1e423a4`), and the TypeScript port. The core wins every
disagreement. The standards repo is not edited here: these are notes to fix it later.

| # | Spec file, section | What the spec says | What the core does | Evidence |
|---|---|---|---|---|
| 1 | `object_protocol.md`, ConnectClientCombined, Response, element 3 | The `servicedefs` element is "returned if `requestservicedefs` is `true`" | The request element is named `returnservicedefs`, as in the request section of the same file (line 506). There is no `requestservicedefs` | `RobotRaconteurCore/src/RobotRaconteurNode.cpp:1462` reads `returnservicedefs`; `Client.cpp:1771` sends it |
| 2 | `object_protocol.md`, ConnectClientCombined, Request | Lists `returnservicedefs` as "true" or "false" | Also accepts `"0"` for false, with surrounding whitespace trimmed and any case (`FALSE`). Any other value, or no element, means true | `RobotRaconteurNode.cpp:1464-1468` |

| 3 | `tcp_transport.md`, URL, path | For WebSockets "Robot Raconteur ignores the path"; to a TCP transport in WebSocket mode the path "should be empty or a single slash" | The core's WebSocket server answers `404 File not found` to any path other than `/` or `*`. A web server hosting Robot Raconteur at a path (or a proxy) must forward it as `/` | `websocket_stream.hpp:321` |
| 4 | `tcp_transport.md`, WebSocket framing | "Each frame must contain no more than 64 KB of data" | The core sends complete binary frames of at most 65535 bytes (clipped at the 16-bit length), and accepts larger received frames. This client sends the same way | `websocket_stream.hpp:1120` (`async_write_message`) |

This client sends `returnservicedefs = "false"` and never reads `servicedefs`, because the generated thunks carry
the types.

## Notes on the TypeScript port (used as the generator's parser)

The generator imports `robotraconteur_typescript/src/ServiceDefinition.ts` and `ServiceDefinitionValidators.ts`
in place. Two things in those files stop Node's default type stripping, so `gen/` works around them:

- `ServiceDefinitionParseError` uses a TypeScript parameter property, which strip-only mode rejects. The generator
  runs with `--experimental-transform-types`.
- `ServiceDefinitionValidators.ts` imports type-only names (`EntryDefinition` and others) in value imports
  (`import { X } from ...` with no `type` modifier). Without a bundler these fail at link time ("does not provide an
  export named"). The loader `gen/ts-resolve.mjs` rewrites those imports to namespace imports. Fixing them in the
  TypeScript repo (`import type`, or the `type` modifier) would let the loader shrink to its `.js` → `.ts` mapping.

The TypeScript parser accepted all of the core's test robdefs (`test/robdef/*.robdef`) and
`RobotRaconteurServiceIndex.robdef`, and its validator found no errors in them. No case was found where it and the
core disagree.

## Scope decisions (not discrepancies)

- Memories are not supported: the user dropped the requirement on 2026-12-20. Memory members on a stub throw
  `NotImplementedException`.
- Events, callbacks, pipes and streaming wire connections are out of scope for a short-lived, synchronous client.
  Events that arrive while waiting for a reply are dropped. A callback request from the service gets an error reply
  (`RobotRaconteur.InvalidOperation`).
