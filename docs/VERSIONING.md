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

## P0 status

P0 publishes no implemented protocol version, envelope, handshake, status or
error code. Those are P1 deliverables. Do not advertise protocol `1` or claim
interoperability just because the Composer scaffold can install.

## Release discipline

Before tagging a package release, run `composer check`, review CI on supported
PHP versions, update the changelog and document any API or wire changes.
Version-retirement policy applies even during pre-1.0 package development.
P0 contains no publishing workflow and is not a Packagist release.
