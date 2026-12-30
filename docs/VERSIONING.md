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

## Live protocol 1 and migration from prerelease simulations

All five formats in [INTEGRATION.md](INTEGRATION.md) are mandatory for a
live version-1 implementation in its assigned role. Use `Decoder` after login.
This defines the previously unspecified shared-socket contract. It preserves
individual historical parser entry points and fixture bytes. Pre-release
P1-only simulators must migrate both ends together before enabling live
traffic. There is no fallback, feature negotiation or implicit retirement.

The live profile requires timed and identified P3 input, scoped pairing codes
and verified file-transfer metadata. Session and file mutation outcomes have
their own records. Applications must explicitly use `toJson()` to send messages,
and `toWireArray()` for file scope and metadata. Catch `ProtocolException`
explicitly. It no longer inherits from `InvalidArgumentException`.

The release target is package 1.0.0 with wire protocol 1. A green contract matrix
is evidence of package interoperability only, not live Proxy/Client deployment.
See [RELEASE.md](RELEASE.md) for the publication and integration gates.
