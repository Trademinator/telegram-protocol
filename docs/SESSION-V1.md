# Session/context companion contract — protocol 1

P4A supplies immutable `SessionMessage`, `SessionKind` and `SessionReference`.
These are framework-free wire contracts, not a Redis/StatelessSession adapter.
The encodings below specify P4; planning established responsibilities and scope,
not a pre-existing JSON representation.

## Common fields

Every record has exactly these fields plus the kind-specific fields below:

| Field | Representation |
| --- | --- |
| protocol_version | String `1`; unknown versions fail explicitly |
| kind | One of the eight values below |
| id | Correlation token, distinct from reply_to |
| instance_id | Authenticated Client instance routing token |
| bot_id, user_id | Positive canonical decimal strings, signed 64-bit maximum |
| session_id | Opaque lookup token within the instance/bot/user scope |

Tokens use the P1 alphabet: 1–128 ASCII characters, starting alphanumeric,
followed by alphanumeric, period, underscore, colon or hyphen. Session identity
is scoped by bot/user; the instance and session ID additionally isolate that
Client's context. IDs are not authentication credentials.

## Records and direction

| kind | Extra required fields | Direction / meaning |
| --- | --- | --- |
| context_replace | revision, context | Client → Proxy: replace the entire committed context |
| context_invalidate | revision | Client → Proxy: discard the specified committed revision |
| context_clear | revision | Client → Proxy: commit an empty-state generation and remove context |
| context_applied | reply_to, revision | Proxy → Client confirms a committed replace, invalidation or clear |
| context_failed | reply_to, revision, error | Proxy → Client reports a failure or uncertain outcome for a mutation |
| context_restore_request | none | Proxy → Client: request the Client's current committed context |
| context_restored | reply_to, revision, context | Client → Proxy: authoritative replacement for that request |
| context_unavailable | reply_to | Client → Proxy: no restorable committed context; remove stale local context |

`revision` is an opaque token minted by the Client. It is neither a timestamp
nor a sortable sequence. Applications bind records to the authenticated current
connection, serialize context operations for a session, and prevent stale/in-flight
restores from undoing newer replacement, clearing, invalidation or revocation.
An invalidation targets a matching revision; clearing establishes a new empty
generation. This package does not maintain a revision ledger or decide freshness.

`context` is an opaque UTF-8 string, including empty strings. It is never
decoded, merged, classified or interpreted here. An empty replacement remains
a replacement; only the explicit clear kind means clearing. Context may contain
Client-approved navigation metadata only, never commands, credentials, TOTP,
pending confirmations, cached output or financial authority. The Client decides
which context is safe; opacity means the package cannot establish that safety.

A restore result or mutation outcome must match the original protocol, id,
instance, bot, user and session. Mutation outcomes also echo the exact revision.
Call `assertReplyTo()` with the original or its context-free `reference()`.
The application must check outstanding state, ownership and freshness.
Only send `context_applied` after committing the requested change. A stale or
rejected change must never receive a success response. No outcome carries
context or receives a further acknowledgement.

Use `context_failed` only for a replace, invalidate or clear request. Its
`error` must be `delivery_failed`, `delivery_timeout`, `unauthenticated`,
`rate_limited`, `internal_error` or `payload_too_large`. Use `delivery_timeout`
for an uncertain result. Never infer rollback or automatically replay a
mutation. Reconcile against current authoritative state on a fresh exchange.
The Client uses `context_unavailable` for an unavailable restore result.

## Session lifecycle

Redis sessions expire after 30 days of inactivity
(`SessionMessage::IDLE_TTL_SECONDS = 2592000`). Applications own clocks,
activity updates, locks, expiry and storage. Paired registrations remain
indefinite and are separate from session expiry. Restoration obtains the current
Client-committed state; it cannot extend authentication/TOTP validity, restore
confirmations, bypass revocation, replay commands or change daemon policy.
If the Client is offline, fail the transport immediately. Never substitute a
Proxy snapshot. Expired sessions cannot be resurrected from stale local
records; an application must establish a valid session and current identity.

## Codec, privacy and compatibility

Use the shared decoder for live traffic and the dedicated parser for isolated
contract checks. Historical session fixtures retain their original encoding.

`fromJson()` and `toJson()` default to a 1 MiB bound; callers may set a
positive bound. Direct `fromArray()` validates shape but is not a byte-size
boundary. Unknown/missing/null/extra fields, invalid types, duplicate JSON keys,
invalid UTF-8, malformed versions and self-replies fail with fixed errors.
Debug output redacts context; native message serialization/unserialization is
blocked. Explicit JSON export contains context and is for transport only.
Persist permitted context separately under the application session policy,
never entire request/response records or bodies in diagnostic logs.
