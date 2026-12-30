# Registration, authentication and pairing control contract 1

P2 supplies immutable `ControlMessage` records, enums, strict decoding and reply
correlation. These are structures, not an authentication service. No random
generation, hashing, credential verification, network access, storage, timers,
sessions, authorization or command execution occurs in this package.

## Relationship to P1

The mandatory `protocol_version` is the string `"1"`. Control records are a
separate format for registration/authentication and pairing management. They are
not P1 `Envelope` messages, opaque application payloads, delivery receipts or
additional P1 message types. Neither parser accepts the other's records. Existing
P1 envelopes, handshake offers, selection objects, error enums and fixtures are
unchanged. P1-only applications do not thereby implement these new operations.

Registration and authentication use this known control contract over protected
HTTPS/WSS. WSS authentication succeeds **before** the existing P1 offer/selection
exchange. Only after both authentication and negotiation may application
envelopes flow. Later control messages must match the connection's negotiated
version. Use the [shared live decoder](INTEGRATION.md). Before negotiation,
the parser only accepts explicitly implemented control version `1`; it does not
select or downgrade a version. An unknown version raises `unsupported_protocol`.
No capability negotiation or automatic protocol retirement is introduced.

After negotiation, only pairing controls can use the socket. The receiver
binds sender direction to the authenticated transport. The current HTTPS API
and WSS login use a fixed version-1 bootstrap independent of later negotiation.
An incompatible future login requires a different endpoint.

## Common fields

Each record is one UTF-8 JSON object, with exactly its prescribed fields.

| Field | Representation |
| --- | --- |
| `protocol_version` | Exact string `"1"` |
| `operation` | One operation in the table below |
| `kind` | `request`, `success` or `failure` |
| `id` | Unique correlation token for this exchange |
| `instance_id` | Permanent Client-generated instance token; included during registration |
| `reply_to` | Required on success/failure only, naming the request's `id` |

Tokens follow P1: 1–128 ASCII characters, first alphanumeric, then alphanumerics
or `.`, `_`, `:`, `-`. A response's own ID must differ from `reply_to`. A permanent
instance ID identifies one daemon registration, not an account, a session, or a
credential. The Proxy must atomically reject an existing ID during open
registration; registration is never an overwrite, credential reset or takeover.

These field names and encodings are the P2 wire specification. The earlier
planning decisions described the workflow; they did not prescribe these JSON
names. All fixtures use synthetic IDs, codes and obviously patterned secrets.

## Operation fields

The table lists additional fields. All are required for that combination, and
no others are allowed. Every `failure`, regardless of operation, has only the
common fields, `reply_to`, and `error`; it never echoes credentials or codes.

| Operation | Request fields | Success fields | Meaning of success |
| --- | --- | --- | --- |
| `register` | `secret` | None | New registration stored by Proxy |
| `authenticate` | `secret` | None | Application authenticated this transport; WSS ownership resolved |
| `rotate_credentials` | `new_secret` | None | Application committed replacement credential |
| `revoke_instance` | None | None | Application revoked the registration |
| `publish_pairing_code` | `bot_id`, `pairing_code`, `issued_at`, `expires_at` | `bot_id` | Application registered the Client-generated code |
| `request_pairing` | `pairing_id`, `bot_id`, `user_id`, `pairing_code` | `pairing_id`, `bot_id`, `user_id` | Client received the pairing proposal; approval is still pending |
| `approve_pairing` | `pairing_id`, `bot_id`, `user_id` | Same three fields | Proxy recorded the Client's explicit approval/confirmation |
| `deny_pairing` | `pairing_id`, `bot_id`, `user_id` | Same three fields | Proxy recorded the Client's denial |
| `revoke_pairing` | `pairing_id`, `bot_id`, `user_id` | Same three fields | Proxy recorded the Client's revocation |

`success` is an operation result, not a P1 delivery status or proof of trading
permission. In particular, `request_pairing` success must never activate a
pairing. Pending approval is pairing metadata, not a stored command or text
payload and not an exception to immediate-delivery policy.

`bot_id` and `user_id` are canonical positive decimal strings, bounded to signed
64-bit range using P1 rules. They are never converted to numbers. Pairing identity
is scoped by **instance + bot + user**, with a separate `pairing_id` token for
the particular proposal/registration. The application must associate that ID
with the original pending proposal and reject mismatched, stale or revoked
approvals. Multiple users per instance and multiple instances per user remain
possible. A session ID is only a lookup mechanism, never proof of identity.
No chat ID, permissions, TOTP, session token or application payload is carried in
these records. Permissions are assigned and retained by the Client.

## Credentials and registration

The Client generates a random 256-bit secret using an established secure random
source, keeps it protected locally, and sends it in the registration request.
`secret` and `new_secret` are exactly 64 lowercase hexadecimal characters (32
bytes encoded). This package checks representation only; it cannot prove entropy
or uniqueness. Do not use the fixture patterns as real credentials.

For new registrations, generate instance IDs with at least 128 random bits
using a secure random source. The token syntax alone cannot guarantee this.
Enforce configurable global registration limits before expensive credential
work, without IP-based restrictions. These are application responsibilities.

Generate new instance IDs with `bin2hex(random_bytes(16))`. Never use a
guessable public name. The token parser preserves existing IDs. Registration
conflicts reveal that a chosen ID is reserved. Rate-limit attempts globally
before hashing without tracking IP addresses.

Registration is open over HTTPS. The Proxy stores only a secure hash using an
established implementation. The same instance ID/secret authenticates HTTPS and
WSS connections. Credentials are sent through protected request data, never URL
parameters, logs, Telegram messages, sessions or traces. Success records never
return secrets. Do not place bearer credentials inside P1 application envelopes.

Rotation and registration revocation require existing authentication and explicit
local administrator authorization. Rotation sends the Client-generated replacement
as `new_secret`; the current credential belongs to the established authentication
context, not an additional record field. The Proxy atomically replaces the hash,
invalidates the old credential, and preserves existing pairings. It must verify
the authenticated instance and current credential/session freshness at commit.

The T3 Proxy requires the current secret in the HTTPS `Authorization: Bearer`
header for both rotation and revocation on `/api/v1/control`. It checks the
credential generation again at write time. An open socket alone cannot perform
either operation. Keep the header out of logs and traces.

Registration revocation removes access and invalidates its pairings, codes and
active transport/session authority. Existing sockets must not retain authority
after revocation or credential invalidation. Enforcement belongs to applications.

Loss of the secret requires a new instance registration and re-pairing. A session
identifier cannot recover credentials. A timeout or lost response leaves an
uncertain operation outcome: no automatic resend, retry queue or backlog is
authorized by these contracts. Applications reconcile registration/rotation
outcomes through their authenticated management workflow.

## Pairing sequence

1. Authenticated Client generates a temporary code and publishes it to the Proxy,
   then displays it locally after publication succeeds. `pairing_code` is an
   opaque, case-sensitive 8–128 character ASCII token using letters, digits,
   `_` and `-` in historical records. Live pairing uses an instance prefix
   and exactly 80 fresh random bits. Generate the code on the Client with
   `ControlMessage::pairingPrefix($instanceId) . bin2hex(random_bytes(10))`.
   The prefix is the first 32 lowercase hexadecimal characters of SHA-256
   of the exact instance ID, followed by an underscore. It is public routing
   data. The decoder checks the syntax and prefix. Only the generator can
   ensure randomness. Check authenticated ownership before any lookup.
   Reject publication outside that namespace without consulting other instances.
   Never overwrite a live code. Use the same generic `operation_failed` response
   for collisions and other publication refusals that could expose another
   registration. Limit publication attempts per instance and bot.
2. `issued_at` and `expires_at` are nonnegative integer Unix seconds in the runtime
   integer range, with `expires_at = issued_at + 600` exactly. The package checks
   the interval without a clock. Applications must use trusted time, reject
   future-dated/stale publication, avoid extending expiry on receipt, and enforce
   expiration at `now >= expires_at`. These timestamps are not announcement fields.
3. Telegram user sends `/pair CODE`. The Telegram adapter verifies webhook/session
   identity, derives bot/user IDs from Telegram, and routes `request_pairing` to
   the connected Client using a new `pairing_id`. User-supplied bot/user IDs are
   never trusted. Apply configurable limits per Telegram user and per bot before
   lookup. The command supplies no separate instance ID. Resolve the code within
   the verified bot and atomically consume the unexpired record bound to its
   publishing instance. Never let the caller choose a different destination.
   Return a uniform rejection for an unknown, expired, used or wrong-scope code.
   Do not retain raw command text.
4. Client acknowledges receipt of the proposal. This does not approve it. Its
   administrator checks the verified numeric identity and explicitly approves
   and assigns permissions in WebUI. Mark any independently available display
   name as unverified. It cannot prove identity and is absent from P2. Only then
   the Client sends `approve_pairing`, which is its confirmation to the Proxy.
   After recording the confirmed pairing, the Proxy can report success to Telegram.
5. The Client can instead send `deny_pairing`; an existing pairing can be revoked
   through WebUI using `revoke_pairing`. Pending-state checks, single use, stale
   approval rejection, concurrent decisions and revocation enforcement are
   application responsibilities. A denied or consumed code cannot be reused.

Pairing codes and secrets are transient sensitive inputs. Store only the bounded
metadata needed by the workflow and use established mechanisms for code lookup
and verification. No code or credential generation/verification algorithm is
implemented here. A disconnected Client produces an immediate error; no pairing
request payload is queued for reconnection. Session continuity cannot grant
permissions, extend authentication/TOTP validity, restore confirmations,
circumvent revocation or replay operations.

## Failures and duplicate connections

| `error` | Allowed operation / meaning |
| --- | --- |
| `unauthenticated` | Generic authentication/authority failure; do not distinguish unknown, wrong or revoked secrets |
| `connection_conflict` | `authenticate` only; competing live WSS connection rejected |
| `registration_conflict` | `register` only; instance ID already registered |
| `invalid_pairing_code` | `request_pairing` only; unknown, expired, used or wrong-scope code |
| `pairing_conflict` | Incompatible pairing state within the authenticated scope only. Never disclose a cross-instance collision. |
| `client_unavailable` | Required Client is disconnected |
| `rate_limited` | Operation rejected by application operational limits |
| `internal_error` | Fixed generic internal error |
| `operation_failed` | Fixed generic control-operation failure |

Failures carry no free-text details, credentials, retry interval or pending/queued
status. The vocabulary never includes financial or command-level failures.

For competing WSS connections, authenticate the newcomer first. The application
then pings the existing connection and waits up to **five seconds**. If the
existing connection responds, send `connection_conflict` to the newcomer; if it
fails to respond, atomically replace it and send authentication success.
The T3 adapter uses native WebSocket ping/pong frames. The package neither runs
the timer nor selects a connection. A success fixture does not prove this policy was enforced.

## Parsing, privacy and correlation

`ControlMessage::fromArray()` validates exact keys, enum values and scalar types.
`fromJson()`/`toJson()` enforce a configurable 4 KiB encoded-byte default. JSON
depth is bounded to 32 and duplicate keys (including escaped equivalents), invalid
UTF-8, null fields and wrong roots are rejected. Malformed controls use the fixed
P1 `ProtocolException` code `invalid_handshake`; size failures use
`payload_too_large`. Parser errors do not chain raw decoder exceptions. When no
valid request can be parsed, report transport failure without reflecting its data
or fabricating a correlated control response.

Call `assertReplyTo($request)` on decoded success/failure. It checks kind, request
ID, instance, operation, protocol, and any returned pairing/bot/user identifiers.
The caller still binds both messages to the same authenticated exchange and
enforces freshness, duplicate detection and outstanding-request state. Correlation
alone cannot authorize a request or confirm that an operation actually happened.

Sensitive inputs use `SensitiveParameter`; debug output redacts details. Native
PHP serialization/restoration is blocked to discourage accidental persistence.
Explicit `jsonSerialize()` and `toJson()` intentionally export
wire contents, including secrets/codes. Never log or persist them. Debug redaction
does not protect arbitrary reflection, object casts or application logging.

```php
use Trademinator\TelegramProtocol\ControlMessage;

// Transport has already supplied bounded, protected request/response bytes.
$request = ControlMessage::fromJson($requestJson);
$result = ControlMessage::fromJson($responseJson);
$result->assertReplyTo($request);
// The application checks kind, authenticates, enforces state, and handles outcome.
// Successful parsing alone does not change registration, pairing or permissions.
```

Fixture exchanges cover registration, authentication, approval/denial, rotation,
revocations and failures. The Proxy and Client repositories own the application
checks, including live interoperability, code consumption and WebUI approval.
The fixtures exercise wire syntax without proving those application checks.
