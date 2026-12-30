# Trademinator Telegram Protocol

Public, MIT-licensed Composer package: `trademinator/telegram-protocol`.
[Source repository](https://github.com/Trademinator/telegram-protocol).

**P1–P5: transport contracts and stabilization for the planned 1.0.0 release.** Implements wire protocol `1`, immutable
validated envelopes, Telegram-native identifier context, opaque payloads,
transport statuses/errors/priorities and protocol-only negotiation. Includes
compatibility fixtures and negative validation tests. It does not run a Proxy.
See [the envelope contract](docs/PROTOCOL-V1.md) and
[P2 registration, authentication and pairing contracts](docs/CONTROL-V1.md).
P2 adds strict control records for registration, credential rotation/revocation,
pairing approval/denial/revocation and authentication/connection failures.
It defines structures and correlation only; applications enforce authentication,
expiry, single use, approval and connection ownership.

P3 adds [delivery and response contracts](docs/DELIVERY-V1.md): incoming input,
responses, progress, late output, receipts, original-message deletion and one-way
notifications. Correlation retains instance/native Telegram attribution using
payload-free references. Offline, uncertain and rate-limited outcomes are explicit;
no queues, replay, automatic retry or application semantics are implemented.

P4 adds [opaque committed-session context contracts](docs/SESSION-V1.md) and
[file-transfer/reference contracts](docs/FILES-V1.md), including scoped correlation,
Client-controlled cache eligibility/expiry, fresh-upload responses and invalidation.
Session storage, online authorization and actual file transfer remain application work.

P5 adds cross-contract integration fixtures, malformed-input regressions, bounded
memory/payload probes and an isolated Composer distribution consumer check.
See [integration guidance](docs/INTEGRATION.md) and the [release gate](docs/RELEASE.md).
No release tag or Packagist publication is implied by this milestone.

For live connections, use [the post-login decoder](docs/INTEGRATION.md) and
review [the migration notes](docs/VERSIONING.md). The standalone parsers
also support historical fixtures. Use `toJson()` to transmit records.

## Requirements and checks

PHP 8.3 or later within PHP 8.x and Composer 2. Development checks also need the
extensions required by PHPUnit and PHP_CodeSniffer (including DOM, mbstring,
XML, XMLWriter and tokenizer). Production runtime dependencies: PHP only.

```sh
composer install
composer check
composer dist:check
```

`composer check` validates the manifest/lockfile, checks PSR-4 mappings, lints PHP,
checks PSR-12, runs PHPUnit and tests payload boundaries under a 64 MiB memory cap.
`composer dist:check` builds an archive, installs it in a temporary runtime-only
consumer and repeats compatibility and memory checks without development autoload.
Run development checks from a Git checkout; archives exclude tests/tools. `composer cs:fix` applies formatting fixes.
The committed lockfile records the development tools tested for this baseline.
Composer resolves dependencies against PHP 8.3; CI also executes on real PHP
8.3, 8.4 and 8.5. Lowest/latest dependency jobs check the declared ranges.

## Ownership boundaries

| Repository | Responsibility |
| --- | --- |
| `Trademinator/telegram-protocol` | Framework-free transport contracts and compatibility tests |
| `Trademinator/telegram-proxy` | Proprietary Proxy with public source, Telegram SDK, transport, sessions and administration |
| Trademinator Client | Command interpretation, permissions, TOTP, trading policies and frontend integration |
| Trademinator Server | Server features and announcement authoring/retrieval |

Package and Proxy releases are independent. Laravel, ReactPHP, Redis,
StatelessSession and Telegram SDK dependencies belong in the Proxy application,
not in this package. Client and Server development stays in their repositories.

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Permanent requirements and TP1–TP19 index](docs/REQUIREMENTS.md)
- [Protocol versioning policy](docs/VERSIONING.md)
- [Package milestones](docs/MILESTONES.md)
- [Release checks and publication](docs/RELEASE.md)
- [Validation results](docs/VALIDATION.md)
- [Contributing](CONTRIBUTING.md)

## License

[MIT](LICENSE). This license covers this package, not the separate proprietary
Proxy application or its dependencies.
