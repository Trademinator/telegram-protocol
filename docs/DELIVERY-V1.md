# Delivery and response contract 1

P3 implements `DeliveryMessage`, `DeliveryKind` and payload-free
`DeliveryReference` values. They represent TP9/TP10/TP17 delivery scenarios;
they do not implement Telegram calls, sockets, timers, storage, authentication,
permissions, command execution or a running Proxy.

## Compatibility and dispatch

This is a separately decoded delivery format with mandatory `protocol_version`
`"1"` and a `kind` discriminator. P1 `Envelope` uses `type`; P2 `ControlMessage`
uses `operation` and `kind`. Their formats, enums, fixtures and negotiation are
unchanged. The three parsers reject each other's records. The field names below
are the P3 specification, not a claim that planning prescribed a JSON encoding.

Use [the shared decoder](INTEGRATION.md) after authentication and negotiation.
Only delivery records carry application input and output on the live socket.
Historical standalone records remain readable for compatibility.

## Records

Every record requires `protocol_version`, `kind`, `id`, `instance_id`, `priority`.
Version, tokens and priority follow P1 exactly. IDs are unique within the
authenticated connection and instance. `instance_id` always attributes output
to a single Client, including notifications and failures. Names are resolved
from trusted registration metadata for display; user text cannot select identity.

| `kind` | Additional required fields | Meaning |
| --- | --- | --- |
| `request` | `telegram`, `payload`, `received_at`, `deadline_at`, `telegram_date` except on callbacks | Incoming opaque Telegram input, Proxy → Client |
| `response` | `reply_to`, `telegram`, `payload` | Client's opaque final response |
| `progress` | `reply_to`, `telegram`, `payload` | Client's intermediate output; not completion or delivery acknowledgement |
| `late_response` | `reply_to`, `telegram`, `payload` | Client output arriving after the application's response deadline |
| `receipt` | `reply_to`, `status`; `error` on failure | Immediate delivery outcome |
| `delete_original` | `reply_to`, `telegram` | Client instruction to delete the original Telegram input |
| `notification` | `telegram`, `payload` | One-way Client output without a request or acknowledgement |

No other fields are permitted except optional `retry_after_seconds` on a failed
`rate_limited` receipt. Missing fields and explicit nulls are rejected. `reply_to`
uses token syntax and differs from the current record's `id`. Each progress or
late record has its own ID; `reply_to` identifies the original request, not the
last progress message. Payloads remain exact opaque UTF-8 strings, including
empty strings, Markdown, Unicode or serialized application data. Never parse
their meaning to choose routing, priority, permissions or deletion behavior.

The Telegram object follows P1, preserving native decimal strings, bot, user,
chat, message, thread, update, callback, inline and business connection context.
Requests, responses and notifications support inline contexts and zero message
IDs exactly as P1 does. Adapters must still verify that a usable destination
exists; syntactically valid metadata does not guarantee Telegram access.

## Live request identity, age and replay

A live request requires Telegram `bot_id`, `user_id` and `update_id`, even
for inline callbacks. Obtain them from the verified update. Never substitute
a chat ID for an absent sender. Record times as positive integer Unix seconds.

- `telegram_date` is Telegram's original message date. Do not replace it with
  webhook arrival time or reuse a keyboard message's date as a button press.
- `received_at` is the first receipt at the Proxy. `deadline_at` must be later.
  Use the configured response interval (default 30 seconds). The Client marks
  output at or after this deadline as late. Progress does not reset it.
- For `callback_query_id`, omit `telegram_date`. The Client must also bind any
  actionable callback to a current, unexpired, single-use action for the
  correct instance, bot, user and context. Reject missing or reused actions.
  Receipt time alone cannot prove when the button was pressed.

Call `assertFreshAt($now, $maxAge, $skew)` at ingress and before Client use.
The Proxy defaults to a maximum age of 60 seconds and a future clock tolerance
of 5 seconds. Reject at the age or deadline boundary. Apply an independent
local maximum even if a peer supplies a distant deadline. Consume a given
instance/bot/update tuple atomically at most once across reconnects. Retain
only duplicate markers for 24 hours, never payloads. The Client needs its own
duplicate protection before dispatch. A duplicate, timeout or failure never
permits an automatic resend. The same update can reach multiple intended
instances once each. A late response does not authorize a late request.

The standalone codec reads untimed P3 fixtures for historical compatibility.
It validates every timed record. The live decoder always requires timing.
See [Telegram updates](https://core.telegram.org/bots/api#getting-updates)
and [callback queries](https://core.telegram.org/bots/api#callbackquery).

## Correlation and multi-instance routing

Call `assertReplyTo()` with the original `DeliveryMessage` or its `reference()`.
A reference carries only protocol version, kind, ID, instance and Telegram
context. It contains no body and can be retained under the application's bounded
metadata policy after forwarding and discarding the input. It is not a command
queue, credential, replay record or authorization proof.

For response/progress/late-response/deletion records, correlation requires a
`request`, identical instance/version, matching request ID, and the **entire**
original Telegram context, including all present optional fields. JSON object
key order is irrelevant. Here `telegram` identifies the original input; it is
not the newly emitted Telegram message ID. Adapters record newly sent message
references separately. This prevents cross-bot/chat/user/thread/business routing
and accidental correlation between instances sharing the same Telegram input.

A receipt can acknowledge immediate handoff of a request, response, progress,
late response or deletion instruction. It cannot acknowledge a receipt or
notification. A deletion receipt only acknowledges delivery of the instruction,
not successful deletion. No acknowledgement loops or business-success inference.

Correlation is stateless. Applications must bind references to the same
authenticated connection, outstanding exchange and verified Telegram identity;
enforce freshness, duplicates, revocation and connection replacement; and reject
unmatched late output. A retained reference alone cannot restore authority on
reconnection. Never retain the original body merely to correlate a reply.

## Delivery failures and uncertain outcomes

`status` is only `delivered` or `failed`. Delivered means immediate handoff to the
connected destination; it does not prove that a command succeeded or was executed.
Failed receipts require exactly one of these errors:

| `error` | Meaning |
| --- | --- |
| `client_unavailable` | No connected Client; reject immediately |
| `delivery_failed` | Known failure to deliver |
| `delivery_timeout` | Delivery/execution outcome uncertain after timeout |
| `rate_limited` | Immediate delivery refused by an operational limit |
| `unauthenticated` | Delivery rejected by the application's authentication binding |
| `internal_error` | Fixed generic internal transport failure |
| `payload_too_large` | Delivery rejected by an encoded size limit |

Only use `delivery_failed` when non-delivery is known. If bytes may have reached
the destination but confirmation was lost, use `delivery_timeout`.
`hasUncertainOutcome()` identifies this explicitly; it never means cancellation,
non-execution or permission to resend. If parsing did not yield trustworthy
correlation metadata, report a connection/route error rather than fabricating a
receipt from untrusted input. Business errors stay inside opaque Client output.

A rate-limit receipt may carry positive integer `retry_after_seconds`, bounded
by the runtime integer range. It is informational guidance for a future fresh
user action, never an automatic resend instruction or permission to keep the
rejected body. Omit it when unknown. No fixed rate policy, paid broadcasts,
IP-based limit, pending/queued status or automatic retry is introduced.

## Progress, late output and original-message deletion

Progress carries Client-authored opaque output. Applications choose when to emit
it. The request specifies the deadline. After it, preserve an explicitly attributed
`late_response` when it can still be correlated to the authenticated original
exchange. It is newly arriving output, not replayed input. Disconnection requires
immediate error/disposal, never caching for later reconnection. The package does
not determine whether a result is complete, suppress other instances' responses,
or implement Client pause/resume behavior.

`delete_original` has no payload and requires a positive nonzero message ID plus
chat ID. Inline-only and zero-ID targets cannot be used. Its Telegram context
must match the original request, preserving bot and business context. Only the
Client decides to request deletion based on its own policy; the Proxy must not
scan for TOTP values or interpret command text. The adapter binds the instruction
to authorized ownership and performs the applicable Telegram deletion operation.
Parsing does not prove Telegram permission, availability, age eligibility or
successful deletion. There is no bulk/delete-arbitrary-message contract.

## Notifications and announcements

Notifications are one-way immediate output, attributed to an instance and native
Telegram destination. They have no `reply_to`, receipt, queue or offline cache.
This can carry Client-rendered informational output, including rendered Server
announcements. It does not define or alter TP19's six-field announcement schema,
severity, recipient encoding or Server retrieval. Those remain later contract
and Server/Client work. Priority is separate from announcement severity.

## Parsing and privacy

`fromArray()` validates shape; `fromJson()` and `toJson()` enforce a configurable
1 MiB encoded limit by default, matching P1. JSON depth is bounded to 32;
duplicate/escaped-equivalent keys, invalid UTF-8, non-object roots, wrong scalar
types and unknown fields fail. Pass `negotiatedVersion` to bind decoding.
Errors use fixed `invalid_envelope`, `unsupported_protocol`,
`incompatible_protocol` or `payload_too_large` exceptions without raw input.

Sensitive parameters are marked, debug output redacts bodies, and native PHP
serialization/restoration of delivery messages is blocked. Explicit JSON export
deliberately contains the wire body: never log or persist it. Reflection/casts
and arbitrary application logging are not made safe by these protections.

```php
use Trademinator\TelegramProtocol\Decoder;
use Trademinator\TelegramProtocol\DeliveryKind;
use Trademinator\TelegramProtocol\DeliveryMessage;
use Trademinator\TelegramProtocol\Sender;

$input = Decoder::fromJson($boundedInputJson, Sender::Proxy, $version);
if ($input instanceof DeliveryMessage && $input->kind === DeliveryKind::Request) {
    $input->assertFreshAt(time(), 60, 5);
    // Check pairing and atomically reserve this update before dispatch.
    // Keep only the scoped reference after immediate forwarding.
    $reference = $input->reference();
}
```

## Acceptance scenarios

Golden fixtures and tests cover all seven kinds, seven failures, immediate
delivery, progress → uncertain timeout → late output, original deletion,
one-way notification, rate-limit guidance, multi-instance/cross-context rejection,
no receipt loops, opaque payloads, metadata-only references, strict decoding and
unchanged P1/P2 fixtures. These tests prove contract representation and validation,
not live Telegram delivery, T4 routing or application policy enforcement.
