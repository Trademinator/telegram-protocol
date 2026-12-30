# Release validation and publication

Target: Composer package **1.0.0**, wire protocol **1**. This document and the
local consumer's synthetic version do not create a release or publish a package.

## Reproducible package checks

From a Git checkout with PHP 8.3+, Composer 2 and the documented test extensions:

```sh
composer install
composer check-platform-reqs
composer check
composer dist:check
git diff --check
```

`composer check` includes a separate PHP process capped at 64 MiB. It verifies
exact input limits, one-byte overflow, escape-expanded opaque payloads, repeated
parse/release cycles, broad malformed objects, arrays of small objects and
scalars, literal Unicode line separators and fixed failures. It reports peak
memory as a diagnostic; it is not a live Proxy performance guarantee.

`composer dist:check` builds a Composer TAR archive, validates required docs/source
and excluded development paths, extracts it and installs it into a fresh consumer
using a non-symlinked local path repository. Packagist is disabled for that consumer.
The synthetic `1.0.0` version exists only in the temporary test repository options.
The consumer must install exactly the protocol package with no third-party runtime
packages and pass all historical fixtures/negotiation without development autoload.
Memory probes run against that installed copy too. Temporary files are cleaned up.
This does not validate Packagist indexing or fetch a published GitHub distribution.

CI executes both commands on actual PHP 8.3, 8.4 and 8.5 with the lockfile, plus
PHP 8.3 lowest and PHP 8.5 latest dependencies. Check the result for the exact
candidate commit, not just an earlier green run. Dependency experiments must not
rewrite the committed baseline lockfile.

## Compatibility review

- Preserve all historical fixtures and test the complete live profile separately.
  Check [migration requirements](VERSIONING.md) before upgrading prerelease peers.
- Verify direction, freshness, duplicate suppression, consent and timeouts in
  the applications. Check log redaction using synthetic inputs. Confirm file
  token consumption, byte integrity and scoped mutation outcomes before rollout.
- The live Proxy T5–T7 integration gate remains separate. Record its acceptance in
  the Proxy repository before claiming end-to-end compatibility.

## Publishing gate

Before authorizing a stable release, review the exact candidate diff, changelog,
validation record, all five green CI jobs and required Proxy integration evidence.
Keep the changelog unreleased while those gates are pending. After release approval,
finalize the 1.0.0 changelog, revalidate the resulting commit, tag that exact commit
and publish the release. Never infer release authorization from a green CI run.

Packagist submission/publication requires explicit authorization. Verify repository
ownership and the intended package name `trademinator/telegram-protocol` before
submission; verify indexed tag/version and an external Composer install afterward.
Do not add a hard-coded `version` to composer.json. No publishing automation or
credentials are added by P5; Proxy application releases remain independent.
