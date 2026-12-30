# Changelog

## Unreleased — P2 (2026-12-30)

- Add separate version-1 control contracts for registration, authentication,
  credential rotation/revocation and pairing-code publication/approval/denial/revocation.
- Add bounded strict JSON decoding, fixed failures, scoped reply correlation,
  secret/code debug redaction and blocked native serialization.
- Document the Client-generated secret/code workflow, ten-minute single-use codes,
  explicit WebUI approval and five-second duplicate-connection policy.
- Add golden exchanges and malformed-input tests without changing P1 wire formats,
  runtime dependencies, or Client/Server/Proxy application code.

## P1 — 2026-12-30

- Implement transport protocol 1, immutable envelopes and strict JSON validation.
- Preserve scoped Telegram identifiers and opaque UTF-8 payload strings.
- Add delivery statuses, transport errors, priorities and protocol negotiation.
- Add golden wire fixtures, malformed-input and compatibility tests.
- Document application integration responsibilities; no runtime dependencies added.

## Unreleased — P0 (2026-12-30)

- Public MIT Composer library foundation with PHP 8.3+ and PSR-4 configuration.
- PHPUnit foundation checks, PSR-12 tooling and GitHub Actions matrix.
- Architecture, permanent requirements, versioning policy and import guide.
- No wire contracts, Proxy runtime or Client/Server changes in this milestone.
