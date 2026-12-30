# File-transfer companion contract — protocol 1

P4B supplies `FileMessage`, `FileKind`, `FileScope` and `FileMetadata`.
It describes upload metadata, Client-controlled cacheability, file references,
reuse decisions and invalidation. It does not transfer bytes, call Telegram,
store references, generate ETags, authorize users or cache text. These wire
encodings are P4 specifications, not claims that planning prescribed JSON fields.

## Common fields

Every record contains exactly `protocol_version`, `kind`, `id`, `instance_id`, `scope`, `metadata`,
plus the kind-specific fields. Protocol is string `1`; IDs use P1 tokens.
The current authenticated connection must own instance_id. All nested objects
have exact schemas; arrays, extra fields and explicit nulls are rejected except
for the defined non-cacheable expires_at value.

| scope field | Representation |
| --- | --- |
| bot_id, user_id | Positive canonical decimal strings |
| chat_id | Nonzero signed canonical decimal string |
| authorization_scope | Opaque nonempty UTF-8 string, at most 512 bytes, no control characters |
| authorization_version | Opaque P1 token identifying the Client's authorization generation |

Telegram IDs use the signed 64-bit range without numeric coercion. File reuse
is isolated by **instance, bot, user, chat, authorization scope/version, ETag and
format**. Never key a cache by file_id, ETag or user alone. Different instances
and authorization generations cannot share an authorization decision.

| metadata field | Representation |
| --- | --- |
| format | P1 token identifying the opaque output format, e.g. pdf |
| content_type | ASCII type/subtype, up to 255 bytes; letters/digits and !#$&^_.+- in each component; no parameters |
| content_length | Canonical decimal string, zero through 9223372036854775807; never float |
| etag | Opaque nonempty UTF-8 string, up to 512 bytes, no control characters |
| cacheable | Strict boolean chosen by the Client |
| expires_at | Positive integer Unix UTC seconds if cacheable; explicit null otherwise |

ETags are not parsed, normalized or treated as proof of file contents or
authorization. Format and content type do not interpret command semantics.
Content length is metadata, not an enforced upload limit: Proxy administrators
configure upload limits within actual Telegram transport capabilities. There is
no hard-coded 20 MiB limit. The upload adapter must validate actual received
length/format and bounded cleanup independently.

## Records and immediate flow

The table shows required fields for live transfers.

| kind | Extra required fields | Direction / meaning |
| --- | --- | --- |
| file_offer | sha256 | Online Client → Proxy: metadata for this currently authorized delivery |
| file_upload_required | reply_to, reason, sha256, upload_token | Proxy → Client: a new upload is needed |
| file_reuse | reply_to, file_id, sha256 | Proxy → Client: eligible reference for this offer |
| file_uploaded | reply_to, file_id, sha256 | Proxy → Client: successful immediate upload result |
| file_invalidate | none | Client → Proxy: invalidate the exact scoped ETag/format reference |
| file_invalidated | reply_to | Proxy → Client confirms removal of the scoped reference |
| file_failed | reply_to, error, sha256 when present on the original | Proxy → Client reports failure or uncertainty |

Reasons are `missing`, `expired`, `rejected`, `not_cacheable`.
The last requires cacheable=false, and false offers require that reason.
Rejected means an unusable/rejected file reference, **not permission to bypass
an authorization denial**. Report authorization refusal through a fixed failure.
Never convert it into an upload-required instruction.

A reuse/upload-required response matches an offer. An uploaded response matches
the upload-required record that describes the transfer. All correlation checks
require the same instance, scope and full metadata, including length, content
type, cacheability and expiration. Match the top-level `sha256` field exactly,
including absence. Each message has its own id. Actual bytes travel on the
separate immediate upload channel. No inline bytes, paths, signed URLs,
captions or text bodies are accepted.
file_id is a nonempty opaque Telegram reference (UTF-8, at most 4096 bytes,
without controls), not a globally reusable capability.

For expired/rejected references, request a fresh upload for an independently
authorized current offer; never retry old bytes automatically. Upload-required
does not authorize an upload, create a queue or guarantee future delivery.
If reuse is rejected during Telegram delivery, a new currently authorized offer
can receive upload-required; do not reinterpret it as success.

Use `file_invalidated` only after committing the invalidation. Send `file_failed`
for an offer, upload-required exchange or invalidation that cannot complete.
The `error` must be `delivery_failed`, `delivery_timeout`, `unauthenticated`,
`rate_limited`, `internal_error` or `payload_too_large`. Use `delivery_timeout`
when the result is uncertain. Never infer that a timed-out operation failed
to take effect. Match each outcome against outstanding state with
`assertReplyTo()`. Never acknowledge an outcome or map it onto a P3 receipt.

## Transfer binding

The Client includes the SHA-256 digest of the exact offered bytes in `sha256`
as 64 lowercase hexadecimal characters. All transfer responses echo this
value. Invalidation and its results omit it because they target a scoped
reference. A failed response inherits the original digest requirement through
`assertReplyTo()`. Reuse requires an exact digest match against the stored
reference as well as the existing authorization and metadata checks.

For `file_upload_required`, the Proxy issues a fresh 256-bit single-use
`upload_token`, encoded as 64 lowercase hexadecimal characters. Generate it
with `bin2hex(random_bytes(32))` in the application. Require it on the
authenticated upload channel over TLS. Bind it to the outstanding transfer,
authenticated instance, current connection, scope, digest, size and a short
expiry. Atomically consume it once. Invalidate it on disconnect, cancellation,
revocation or expiry. Never put the token in a URL, log, stored reference or
outcome. The upload-required id serves only for correlation.

Enforce the actual byte limit while receiving the upload. Verify byte count
and SHA-256 against the offer before accepting or forwarding any upload.
Discard failed or abandoned uploads. The application owns token state, expiry,
authorization and verification. The package validates only representation
and correlation.

## Cache safety and expiry

Only cacheable records can represent reuse/invalidation. Non-cacheable offers
can still upload and return a file_id for immediate delivery; do not persist that
reference for reuse. file_uploaded never asserts that a cache write occurred.

`FileMetadata::isCacheEligibleAt($now)` requires a supplied non-negative Unix
time and returns true only for cacheable metadata with now < expires_at.
At the exact expiry second it returns false. It never reads a clock and is
**not authorization**. Parsing expired records is allowed for diagnostics and
invalidation; parsing or correlation alone never makes a reference reusable.

The Proxy must require an online Client's current authorization for every use,
check the cached entry and offer are both unexpired, match the full scope/key and
file metadata, enforce current authorization generation, and honor revocation
and invalidation before using Telegram file_id. A later offer cannot silently
extend an older entry's expiry or rehabilitate an invalidated entry. In-flight
responses must be bound to still-outstanding operations and current connection
ownership. Broad revocation deletes all affected scoped entries in the
application; this contract supplies exact-key invalidation only.

Persist **file references only in MariaDB**, not Redis, bytes, text, command
bodies or offline snapshots. Keep sessions in Redis with 30-day inactivity
expiry; registrations are indefinite. Completed metadata has a 30-day retention
ceiling, security audit metadata 90 days and delivery diagnostics 7 days.
Applications apply the earlier of cache expiry and applicable retention limits.
Temporary uploads must be deleted after delivery; failures/abandonment need
bounded cleanup. No scheduler or persistence behavior exists in this package.

## Codec and compatibility

Dedicated JSON parsing defaults to a configurable 16 KiB bound. Direct array
construction checks shape, not total serialized size. Missing/unknown fields,
wrong types, invalid nested objects, duplicate keys, invalid UTF-8, malformed
versions and self-replies fail explicitly. Unknown protocols are unsupported.
Debug output hides file IDs, scopes, metadata, digests and upload tokens.
Only use explicit wire export for transport. Extract permitted reference
fields separately with `FileScope::toWireArray()` and `FileMetadata::toWireArray()`.
Never persist the whole exchange.

The standalone parser retains historical fixtures without the new transfer
fields. For live traffic use the shared decoder, which calls
`FileMessage::assertTransferMetadata()`. Always correlate outcomes with a
validated outstanding record. A successful standalone parse alone cannot
establish permission to upload or reuse a reference.
