# Versioning and compatibility

## Separate version domains

Composer package releases use semantic versioning and Git tags. Do not add a
hard-coded `version` field to `composer.json`. The Proxy application releases
independently from this package and from Client/Server applications.

A wire protocol version is not a Composer package version or Client software
version. A compatible package release need not change the wire protocol.
A package major bump alone does not authorize retiring a wire protocol.

## Negotiation policy

- A Client must report its protocol version. Client software version reporting
  is optional and must not determine protocol compatibility.
- Negotiate protocol versions only; no feature/capability negotiation.
- Support an older protocol until it is explicitly retired. Wall-clock age or
  a newer package release alone cannot invalidate it.
- An unsupported/missing protocol must produce an explicit transport failure;
  do not silently reinterpret the payload under another version.
- A breaking wire change requires a separately identified protocol contract,
  compatibility fixtures and a documented transition/retirement decision.
- Compatibility tests must cover supported old/new combinations, unsupported
  versions and missing/invalid version metadata.

## P1 status

Protocol `1` is implemented and documented in `PROTOCOL-V1.md`. No other protocol
version is implemented or retired. Compatibility fixtures cover version 1 peers,
a future offer retaining version 1, unknown-only offers, and malformed metadata.
A future version in a test is an advertisement, not an implemented contract.
Live Client/Proxy interoperability remains an integration milestone.

## Release discipline

Before tagging a package release, run `composer check`, review CI on supported
PHP versions, update the changelog and document any API or wire changes.
Version-retirement policy applies even during pre-1.0 package development.
P0 contains no publishing workflow and is not a Packagist release.

## P2 control contracts

`CONTROL-V1.md` adds a separately decoded version-1 management format. Existing
P1 envelopes and negotiation objects are unchanged and all P1 fixtures remain in
the test suite. P1-only peers do not automatically support management operations.
Routes/connection phase select the parser; there is no feature negotiation or
fallback reinterpretation. Authentication precedes P1 bootstrap negotiation.
Unknown control versions fail explicitly; no protocol has been retired.

## P3 delivery contracts

`DELIVERY-V1.md` adds an explicitly decoded delivery companion format. All P1/P2
wire representations and fixtures remain unchanged. Adapters must integrate the
P3 format explicitly on their delivery route/phase; a protocol-1 selection alone
does not establish that a pre-P3 application implements this format. There is no
fallback reinterpretation, capability negotiation or implicit version retirement.

## P4 session and file contracts

`SESSION-V1.md` and `FILES-V1.md` are separately decoded protocol-1 companion
formats. P1–P3 code and fixtures remain intact. Explicit route/phase integration
selects these parsers; protocol-1 negotiation alone does not establish a pre-P4
consumer's support. No feature negotiation, fallback parser or retirement is
introduced. Contract tests exercise all old/new parser boundaries.

## P5 stabilization review

No wire fields, kinds, versions, error vocabulary, negotiation rules or runtime
dependencies change. Historical P1–P4 fixture bytes remain intact. Legacy
`Envelope` native PHP persistence now throws `LogicException`, enforcing the
existing prohibition; this is an intentional PHP API hardening change, not a new
wire version. All explicit JSON construction/export APIs remain supported.

The release target is package 1.0.0 with wire protocol 1. A green contract matrix
is evidence of package interoperability only, not live Proxy/Client deployment.
See [RELEASE.md](RELEASE.md) for the publication and integration gates.
