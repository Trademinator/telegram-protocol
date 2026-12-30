# Transport protocol 1

P1 implements this contract in the framework-free package. It does not implement
sockets, authentication, registration, delivery, sessions or a running Proxy.
Only wire version `"1"` is implemented. Package releases and Client software
versions are independent. Protocol metadata is validated; application payloads
are opaque. All examples use synthetic data.

## Bootstrap negotiation

After the application authenticates its transport, the Client offers an object:

```json
{"protocol_versions":["1"],"client_version":"0.1.0"}
```

`protocol_versions` is mandatory: a nonempty JSON array of 1–32 unique canonical
positive decimal strings, each at most nine digits. `client_version` is optional
informational text (1–128 UTF-8 bytes, no control characters). Null is not the
same as omission. No capability or permission fields are allowed.

`Negotiator::select()` selects the first locally supported version offered by
the peer, in local preference order. Local support uses `ProtocolVersion` enum
values so unimplemented contracts cannot accidentally be enabled. A future peer
may advertise `["2","1"]`; this implementation selects `"1"`. `["2"]` fails
with `incompatible_protocol`. This is not a claim that version 2 exists.

The successful selection object is exactly:

```json
{"protocol_version":"1"}
```

The Client validates it using `Negotiator::acceptSelection()`: it must be both
implemented and present in the original offer. Bind the selected version to the
connection and use [the shared live decoder](INTEGRATION.md) for all later frames.
Reject application traffic before negotiation and never reinterpret a message
under a different version. Bootstrap JSON is limited to 4 KiB by default.
A bootstrap failure raises a fixed-code `ProtocolException`; the application
must report that transport failure and close/reject the attempt. Do not fabricate
a versioned envelope when no version has been agreed. HTTP/WebSocket failure
mapping belongs to the Proxy integration, not this package.

Older implemented versions remain supported until explicitly retired. Selection
uses no wall clock, software-version comparison, automatic retirement or feature
negotiation. Explicit local support lists represent deployment support policy;
removing a version still requires the documented retirement decision.

## Envelope

The live decoder permits only `ping` and `pong` from this table. Other types
remain available in the standalone historical codec. Use `DeliveryMessage`
for live application traffic. Every envelope is one UTF-8 JSON object with
the following fields.

| Field | Representation |
| --- | --- |
| `protocol_version` | Exact string `"1"` |
| `type` | One of the message types below |
| `id` | Transport correlation token, 1–128 ASCII characters |
| `instance_id` | Destination/associated Client instance token, same syntax |
| `priority` | `low`, `normal`, `high`, or `critical` |

Tokens begin with an alphanumeric character; remaining characters may also be
`.`, `_`, `:`, or `-`. Transport `id` is separate from Telegram `message_id`.
The sender must supply an ID unique within the authenticated connection;
the application correlates replies only in the same instance/connection.
These identifiers are not credentials or proof of authorization. Applications
must bind `instance_id` and Telegram routing context to authenticated ownership.

| Type | Additional required fields | Meaning |
| --- | --- | --- |
| `request` | `telegram`, `payload` | Opaque application input |
| `response` | `reply_to`, `telegram`, `payload` | Opaque application output related to a request |
| `event` | `telegram`, `payload` | One-way opaque output; no response/receipt required |
| `receipt` | `reply_to`, `status`; `error` only when failed | Immediate transport delivery outcome |
| `ping` | None | Connection probe |
| `pong` | `reply_to` | Probe response |

All other fields are rejected. Required fields cannot be null. `reply_to` follows
the token syntax and cannot equal the envelope's own `id`. Application integration
must check that it actually references the expected message on this connection;
this stateless package cannot verify outstanding requests or duplicates over time.
A receipt must refer to application delivery, never another receipt, ping/pong,
or a one-way event. Do not acknowledge acknowledgements.

Priority is descriptive transport metadata. It never authorizes a queue,
automatic retry, pre-emption of Client checks or priority-based permissions.
It is independent of announcement severity (0–7) and is not inferred from content.

`payload` is a UTF-8 string. It may be empty and may contain JSON text, Markdown,
Unicode or escaped controls. After outer JSON decoding, its exact string bytes
are preserved. The package does not parse, normalize, validate or execute it.
If an application transports structured data, serialize it into this string.
Binary media and file transfers belong to later adapters; this contract does
not claim an attachment upload API or apply Telegram upload limits.

## Telegram context

`telegram` is an object with required `bot_id` and at least one other reference.
It carries native Telegram identifiers, not rewritten/globalized message IDs.
Only the following fields are accepted:

| Field | Representation / context |
| --- | --- |
| `bot_id` | Positive decimal string; always required |
| `user_id` | Positive decimal string; session identity is scoped by bot + user |
| `chat_id` | Nonzero signed decimal string; preserves negative group/channel IDs |
| `message_id` | Nonnegative decimal string; requires `chat_id` |
| `message_thread_id` | Positive decimal string; requires `chat_id` |
| `update_id` | Nonnegative decimal string, scoped to the bot |
| `callback_query_id` | Opaque nonempty UTF-8 identifier |
| `inline_message_id` | Opaque identifier; cannot accompany chat/message/thread context |
| `business_connection_id` | Opaque business-connection context, preserved when present |

Decimal strings must be canonical (no leading zeros, `+`, exponent, whitespace
or decimal point), within signed 64-bit range. This is a carriage bound, not a
claim that Telegram issues every value in that range. No numeric casting occurs.
JSON numbers/floats are rejected to avoid upstream precision loss. Opaque
identifiers have a 256-byte limit and cannot contain control characters.

`message_id` is unique only inside its chat; retain bot + chat + message, and
business connection context when applicable. Inline callbacks need not have a
chat/message pair; preserve their native inline/callback IDs. Zero message IDs
are preserved as supplied by Telegram, but must not be treated by an adapter as
a usable persistent message reference. A new outbound event need not already
have a Telegram message ID. Authentication and required route checks remain the
application's job; validation cannot prove that a bot can access a chat.

Reference: [Telegram Bot API](https://core.telegram.org/bots/api#message) and
[Bot API dialog IDs](https://core.telegram.org/api/bots/ids), consulted 2026-12-30.

## Delivery statuses and errors

`delivered` means the transport handed the message to the connected destination;
it does **not** mean a command succeeded, a trade executed, or a payment happened.
`failed` requires exactly one registered transport error code. Successful receipts
must omit `error`. No pending/accepted/queued/retrying status exists.

| Error | Meaning |
| --- | --- |
| `invalid_envelope` | Invalid JSON, metadata, field combinations or identifiers |
| `unsupported_protocol` | Well-formed envelope version has no implemented decoder |
| `incompatible_protocol` | No common protocol, unoffered selection or connection version mismatch |
| `invalid_handshake` | Invalid bootstrap JSON/metadata |
| `payload_too_large` | Encoded envelope or handshake exceeds the configured byte limit |
| `client_unavailable` | No connected Client destination |
| `delivery_failed` | Transport could not deliver |
| `delivery_timeout` | Delivery outcome is uncertain after timeout |
| `connection_conflict` | Application rejected a competing connection |
| `unauthenticated` | Application transport authentication failed |
| `rate_limited` | Immediate delivery rejected by an operational limit |
| `internal_error` | Generic internal transport failure |

An error code describes an outcome; the package does not enforce authentication,
limits or connection ownership. A timeout must not trigger automatic resend:
the original operation may already have reached its destination. None of these
codes grants permission to retain or replay content. Business/command failures
belong inside the opaque Client response, not in transport error vocabulary.

## Parsing, limits and privacy

`Envelope::fromJson()` and `toJson()` default to a 1 MiB encoded-envelope limit,
configurable by the caller. This is a transport guard, not a fixed upload limit.
Check the frame limit before accumulating a frame in a running application.
`fromArray()` validates structure only; `toJson()` enforces the encoded byte cap.
The codec checks syntax with depth 32 and scans before materializing the JSON
tree. Allow up to 64 total containers including the root and 64 members per
object or array. Strings do not count as nested structures. Metadata text
excludes Unicode Cc, Zl, Zp, U+202A–U+202E and U+2066–U+2069. Opaque strings
remain unchanged. The encoder preserves literal U+2028 and U+2029. Duplicate object keys (including escaped equivalent
keys), invalid UTF-8, non-object roots, unexpected fields and wrong types fail.
The duplicate-key scan skips string contents, including the opaque payload.

Exceptions expose only fixed error codes and do not chain parser exceptions.
Raw input parameters use PHP `SensitiveParameter`; envelope debug output redacts
payloads. Explicit `toJson()` returns the wire content, so never log or
persist envelopes, payloads, traces containing object state, or serialized DTOs.
These safeguards do not make arbitrary application logging safe.

## Historical envelope example

Use the live example in [DELIVERY-V1.md](DELIVERY-V1.md) for actual requests.

```php
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\HandshakeOffer;
use Trademinator\TelegramProtocol\Negotiator;

$offer = HandshakeOffer::fromJson('{"protocol_versions":["1"]}');
$version = Negotiator::select($offer);
$selection = Negotiator::selectionJson($version);

$message = Envelope::fromArray([
    'protocol_version' => $version->value,
    'type' => 'request',
    'id' => 'transport-1',
    'instance_id' => 'instance-fixture',
    'priority' => 'normal',
    'telegram' => [
        'bot_id' => '123456789',
        'user_id' => '987654321',
        'chat_id' => '-1001234567890',
        'message_id' => '42',
    ],
    'payload' => 'synthetic fixture text',
]);
$decoded = Envelope::fromJson($message->toJson(), negotiatedVersion: $version);
// Standalone fixture only. This request cannot be forwarded on a live socket.
```

One-way Server announcements remain Server → Client → frontends. Their exact
six-field schema and syslog severity are owned by the later announcement contract;
P1 does not add fields to it or require acknowledgements. A Client may carry its
rendered frontend output as a P3 `notification`. Proxy reconnects cannot replay it.

## P2 companion contract

Registration, authentication and pairing records are documented separately in
[CONTROL-V1.md](CONTROL-V1.md). They are decoded by `ControlMessage`, not by this
envelope parser. The P1 formats above remain unchanged. Applications authenticate
using the control contract before this document's bootstrap negotiation.

## P3 companion contract

[DELIVERY-V1.md](DELIVERY-V1.md) supplies separate `DeliveryMessage` records for
progress, late responses, original deletion and the complete delivery workflow.
It does not add fields, types, statuses or errors to P1 `Envelope`. Existing
P1 wire fixtures remain valid. The live decoder selects P3 for application data.

### P5 native persistence guard

`Envelope` now rejects PHP `serialize()` and `unserialize()`, matching the
companion message objects. Only explicit `toJson()` / `fromJson()` exports are
supported for immediate wire delivery. This enforces the existing no-persistence
requirement; it does not change protocol-1 JSON. Integrations that attempted native
DTO persistence must remove it, not replace it with stored JSON payloads.
