# Changelog

## Unreleased

### Protocol hardening

- Bound object and array growth before decoding. Compare Telegram context
  exactly, preserving key-order independence. Check versions before v1 fields.
- Add a sender-aware live decoder, time and identity checks, scoped pairing
  codes, session and file results, upload tokens and integrity metadata.
- Restrict metadata controls while preserving opaque payloads and Unicode
  separators. Block native object restoration and implicit secret export.
- Use `toJson()` for transmission and `toWireArray()` for file metadata.
  Catch `ProtocolException` explicitly. See `docs/VERSIONING.md` for migration.

- Pin the CI actions to verified commits.
- Clarify pairing code lookup and administrator approval, credential proof
  during rotation and revocation, and the Proxy's public source license status.
- Retire the initial GitHub import guide and remove local machine details.

### P5 (2026-12-30)

- Add cross-contract transcripts, historical serialization/byte-boundary checks
  and malformed JSON regression coverage.
- Block unsupported native PHP persistence of legacy envelopes; JSON wire APIs
  and all P1–P4 wire formats remain unchanged.
- Add 64 MiB runtime probes and Composer archive/runtime-only consumer validation
  to every supported-PHP CI job.
- Exclude vendor, caches and local artifacts from distribution archives; retain
  the linked validation record.
- Document adapter responsibilities and the separate release/publication gates.

### P4 (2026-12-30)

- Add opaque session replacement, invalidation, clearing and restoration contracts
  with context-free scoped correlation.
- Add file metadata, scoped authorization generations, cache expiry predicates,
  upload-required/reuse/upload-result responses and reference invalidation.
- Add strict golden/negative/interoperability tests and normative contract docs;
  preserve P1–P3 contracts and all application ownership boundaries.

### P3 (2026-12-30)

- Add separate immutable delivery records for input, responses, progress, late
  responses, delivery receipts, original-message deletion and notifications.
- Add payload-free correlation references, strict instance/Telegram attribution,
  uncertain-outcome reporting and optional rate-limit guidance.
- Reject acknowledgement loops, invalid deletion targets and malformed metadata;
  redact debug bodies and block native delivery-message persistence.
- Add golden delivery scenarios and compatibility tests; preserve P1/P2 formats
  and all application ownership boundaries.

### P2 (2026-12-30)

- Add separate version-1 control contracts for registration, authentication,
  credential rotation/revocation and pairing-code publication/approval/denial/revocation.
- Add bounded strict JSON decoding, fixed failures, scoped reply correlation,
  secret/code debug redaction and blocked native serialization.
- Document the Client-generated secret/code workflow, ten-minute single-use codes,
  explicit WebUI approval and five-second duplicate-connection policy.
- Add golden exchanges and malformed-input tests without changing P1 wire formats,
  runtime dependencies, or Client/Server/Proxy application code.

### P1 (2026-12-30)

- Implement transport protocol 1, immutable envelopes and strict JSON validation.
- Preserve scoped Telegram identifiers and opaque UTF-8 payload strings.
- Add delivery statuses, transport errors, priorities and protocol negotiation.
- Add golden wire fixtures, malformed-input and compatibility tests.
- Document application integration responsibilities; no runtime dependencies added.

### P0 (2026-12-30)

- Public MIT Composer library foundation with PHP 8.3+ and PSR-4 configuration.
- PHPUnit foundation checks, PSR-12 tooling and GitHub Actions matrix.
- Architecture, permanent requirements, versioning policy and import guide.
- No wire contracts, Proxy runtime or Client/Server changes in this milestone.
