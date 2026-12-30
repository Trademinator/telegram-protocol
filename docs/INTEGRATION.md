# Protocol-1 integration guide

This is the public, dependency-free contract package. It does not run a Proxy,
contact Telegram or implement authentication, authorization, storage or delivery.
The normative wire specifications remain the five version-1 documents below.

## Protocol 1 on a live connection

A peer offering protocol 1 for live use must implement all the formats below
in its assigned role. No feature negotiation is needed. A historical fixture
reader alone cannot advertise support. Upgrade both prerelease adapters before
using the live profile. Pre-upgrade simulations remain readable with the
individual parsers. No deployed version has been retired.

HTTPS `/api/v1/control` handles instance management. The current WSS `/ws/`
bootstrap is fixed at control version 1 for authentication, followed by the
version offer and selection. A future incompatible login must use a separately
versioned endpoint. Reject unknown bootstrap formats without a fallback.

After login and negotiation, route **every** frame through the same decoder.
The receiver supplies the sender from the authenticated connection. Never read
the sender from the message. For example, a Proxy receiving a Client frame uses

```php
use Trademinator\TelegramProtocol\Decoder;
use Trademinator\TelegramProtocol\Sender;

$record = Decoder::fromJson($frame, Sender::Client, $selectedVersion);
```

Decode the JSON object once. An `operation` selects pairing controls. A `type`
selects heartbeat only. Otherwise the exact `kind` selects delivery, session
or file traffic. Strict schemas reject mixed and unknown discriminators.
Legacy P1 application traffic, nested login, registration, rotation and
revocation are forbidden on this channel. Never retry another parser.
The existing per-format codecs remain available for dedicated bootstrap,
trusted construction, compatibility testing and explicit wire export.

| Route / connection phase | Parser | Default encoded input/output bound | Specification |
| --- | --- | --- | --- |
| Bootstrap offer / selection | `HandshakeOffer` / `Negotiator` | 4,096 bytes | [Protocol](PROTOCOL-V1.md) |
| P1 heartbeat (legacy envelope codec) | `Envelope` | 1,048,576 bytes | [Protocol](PROTOCOL-V1.md) |
| Registration, authentication, pairing | `ControlMessage` | 4,096 bytes | [Control](CONTROL-V1.md) |
| Input, response, progress, receipts, notifications | `DeliveryMessage` | 1,048,576 bytes | [Delivery](DELIVERY-V1.md) |
| Committed context / restoration | `SessionMessage` | 1,048,576 bytes | [Sessions](SESSION-V1.md) |
| File offer / upload / reuse / invalidation | `FileMessage` | 16,384 bytes | [Files](FILES-V1.md) |

The frame limit applies to every channel, with additional smaller control and
file limits. Receipts can travel in either direction. Resolve the original
on the same connection and call `Decoder::assertReceiptTo($receipt, $sender,
$originalReference)` before accepting one. Correlate other replies with
`assertReplyTo()`. Enforce matching current identity and outstanding state.
See [Delivery](DELIVERY-V1.md) for freshness and duplicate suppression.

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

The five message classes and Telegram context exclude private fields from
implicit JSON. Use `toJson()` for transmission. Calling a message's
`jsonSerialize()` directly still exports the full fields, including secrets.
File scopes and metadata use `toWireArray()` for full explicit export.
Never log whole objects, arrays, raw frames, exceptions with arguments,
`var_export()` output or transport headers. Public routing metadata may still
be visible. Native restoration cannot bypass validation on message, reference,
offer or metadata objects. `ProtocolException` now extends `RuntimeException`,
so catch it explicitly before generic operational errors.

## Identity and trust

The Proxy sees Telegram inputs, including any TOTP in transit, and attests
the sender to the Client. A compromised Proxy could impersonate a paired user
or relay a fresh code. TLS alone cannot remove this trust. Keep access limited,
disable body tracing and enforce current pairing, permissions and single-use
TOTP where required by the Client daemon. Only the Client authorizes financial
actions. Never use Proxy identity or a session to relax an existing check.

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
