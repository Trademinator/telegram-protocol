# Protocol-1 integration guide

This is the public, dependency-free contract package. It does not run a Proxy,
contact Telegram or implement authentication, authorization, storage or delivery.
The normative wire specifications remain the five version-1 documents below.

## Select a parser explicitly

| Route / connection phase | Parser | Default encoded input/output bound | Specification |
| --- | --- | --- | --- |
| Bootstrap offer / selection | `HandshakeOffer` / `Negotiator` | 4,096 bytes | [Protocol](PROTOCOL-V1.md) |
| Legacy transport envelope | `Envelope` | 1,048,576 bytes | [Protocol](PROTOCOL-V1.md) |
| Registration, authentication, pairing | `ControlMessage` | 4,096 bytes | [Control](CONTROL-V1.md) |
| Input, response, progress, receipts, notifications | `DeliveryMessage` | 1,048,576 bytes | [Delivery](DELIVERY-V1.md) |
| Committed context / restoration | `SessionMessage` | 1,048,576 bytes | [Sessions](SESSION-V1.md) |
| File offer / upload / reuse / invalidation | `FileMessage` | 16,384 bytes | [Files](FILES-V1.md) |

The integration chooses the parser through its explicit route/phase contract.
Never try parsers until one accepts a record. Protocol 1 negotiation alone does
not prove a pre-P2/P3/P4 application implements the corresponding companion
formats. There is no feature negotiation or automatic parser upgrade.

`fromJson()` validates JSON syntax, duplicate keys, bounded depth, field types,
version and shape. `toJson()` validates encoded size; neither inspects opaque
payload/context contents. `fromArray()` is for trusted in-process construction
and validates shape without a serialized byte bound. Use `toJson($maxBytes)` at
the transport boundary. Limits count UTF-8 encoded JSON bytes including escaping,
metadata and whitespace, not characters, decoded payload bytes or file size.

Bounds must also be enforced by the application **before accumulating a frame**.
A parser accepts a complete string; encoding also allocates the JSON before its
size check. These APIs are not streaming memory guards for unbounded application
strings. Increasing configured limits requires application memory/load testing.

## Adapter sequence and authority

1. Bind identity to a verified HTTPS/WSS connection. Validate control structures
   while the application verifies credentials, code expiry/single use, pairing
   approval, revocation and connection ownership. Successful parsing is not login.
2. Negotiate an implemented protocol, retaining older supported protocols until
   explicitly retired. Bind the selected version to the authenticated connection
   and pass it to message `fromJson()` calls.
3. Route an incoming message immediately, or report an explicit error. Keep only
   permitted metadata needed for correlation. `DeliveryReference` and
   `SessionReference` omit the original payload/context; neither authorizes work.
4. For a response, call `assertReplyTo()` where supplied, then separately verify
   authenticated scope, current outstanding state and permitted destination.
   A syntactically matching reply can still be unsolicited, stale or unauthorized.
5. Timeouts are uncertain outcomes; they do not prove that the Client did not
   execute an operation. Late output retains the original correlation. Rate-limit
   guidance does not authorize a Proxy retry. Reconnect never replays payloads.
6. Restore only Client-committed context. Session identity and revisions cannot
   restore permissions, confirmations or TOTP validity. A context-free reference
   is safe correlation metadata, not proof of user identity.
7. Reuse a Telegram file reference only after fresh online Client authorization
   and exact scope/version/ETag/format matching. Enforce expiry and actual upload
   byte limits in the adapter. Authorization denial cannot become upload permission.

The Client retains command interpretation, permissions, TOTP, trading checks and
interface hierarchy. The Server owns announcement retrieval/authoring; its offline
retrieval is not a Proxy queue. TP19 announcement bodies remain opaque here, and
the Server's unspecified recipient/status encodings are not invented by P5.

## Failure and privacy handling

Catch `ProtocolException` and use its fixed `errorCode`; do not echo the input or
log payloads, context, secrets, traces with arguments or serialized DTOs. Malformed
control/bootstrap input reports `invalid_handshake`; malformed message input
reports `invalid_envelope`. Unsupported well-formed message versions report
`unsupported_protocol`, and negotiation failures report `incompatible_protocol`.
Encoded byte overflow reports `payload_too_large`. Invalid caller limits are
programming errors (`InvalidArgumentException`), not peer authentication failures.

PHP native serialization/restoration is blocked on all message classes, including
legacy `Envelope`. Explicit JSON export includes sensitive content and is only for
immediate transport. Debug redaction is not permission to log whole object graphs.
Only permitted metadata/references may be persisted under the documented retention
policy. The package cannot prevent an application from writing exported strings.

## What the integration fixtures prove

`tests/Fixtures/integration-v1/` contains synthetic, explicitly typed transcripts:

| Transcript | Contract coverage |
| --- | --- |
| `upload.json` | Registration/pairing, input/receipt/progress/response/deletion, context commit, upload/invalidation |
| `reuse.json` | Authentication, restored context, response and scoped file reuse |
| `timeout-reconnect.json` | Authentication, uncertain timeout, late output, unavailable context and one-way notification |

Tests negotiate a future offer retaining protocol 1, validate each record, drop
payload/context objects where reference APIs exist, correlate replies and reject
wrong-instance substitutions. Separate historical tests preserve all P1–P4 golden
records, stable serialization, JSON order/escaping independence and exact byte
boundaries. The malformed-input corpus exercises each independent parser.

These are simulated contracts, not live transport or state enforcement. Proxy
acceptance still requires real authentication/revocation, duplicate connections,
network loss, immediate routing, Redis sessions, MariaDB file references, fresh
online authorization, Telegram upload/deletion and cleanup tests in that project.
