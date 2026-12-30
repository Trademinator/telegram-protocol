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

| kind | Extra required fields | Direction / meaning |
| --- | --- | --- |
| file_offer | none | Online Client → Proxy: metadata for this currently authorized delivery |
| file_upload_required | reply_to, reason | Proxy → Client: a new upload is needed |
| file_reuse | reply_to, file_id | Proxy → Client: eligible reference for this offer |
| file_uploaded | reply_to, file_id | Proxy → Client: successful immediate upload result |
| file_invalidate | none | Client → Proxy: invalidate the exact scoped ETag/format reference |

Reasons are `missing`, `expired`, `rejected`, `not_cacheable`.
The last requires cacheable=false, and false offers require that reason.
Rejected means an unusable/rejected file reference, **not permission to bypass
an authorization denial**. Authorization failures use existing transport errors
and must not be converted to an upload-required instruction.

A reuse/upload-required response matches an offer. An uploaded response matches
the upload-required record that describes the transfer. All correlation checks
require the same instance, scope and full metadata, including length, content
type, cacheability and expiration. Each message has its own id. Actual bytes
travel on the separate immediate upload channel correlated by upload-required
id; no inline bytes, paths, signed URLs, captions or text bodies are accepted.
file_id is a nonempty opaque Telegram reference (UTF-8, at most 4096 bytes,
without controls), not a globally reusable capability.

For expired/rejected references, request a fresh upload for an independently
authorized current offer; never retry old bytes automatically. Upload-required
does not authorize an upload, create a queue or guarantee future delivery.
If reuse is rejected during Telegram delivery, a new currently authorized offer
can receive upload-required; do not reinterpret it as success. A failed/uncertain
transfer uses P3 delivery errors correlated by the application to its active
operation. P3 and P4 parsers/references remain separate; an application maps its
operation IDs rather than passing P4 records to P3 assertReplyTo.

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
Debug output redacts file IDs/scope/metadata; native message persistence is
blocked. Explicit export supports transport and permitted reference extraction;
it does not authorize storing the whole exchange.

P1–P3 remain unchanged. A route/phase must explicitly integrate this companion
format; protocol-1 negotiation alone is not proof of P4 support. There is no
feature negotiation, parser fallback or implicit protocol retirement.
