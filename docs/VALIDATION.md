# P1 validation

Performed on 2026-12-30 in an isolated temporary directory on Alma.
P0 source was verified byte for byte against every GitHub blob at commit
`fe5a283e0addbd23ce5a8f8507d916a5d4769d45` before changes.

| Check | Result |
| --- | --- |
| Locked Composer development installation | Passed; existing lockfile unchanged |
| `composer check` | Passed |
| `composer validate --strict` | Passed |
| Optimized PSR-4 autoload generation with `--strict-psr` | Passed |
| PHP syntax checks | Passed for all 17 source/test/tool PHP files |
| PSR-12 (`composer cs`) | Passed, no warnings |
| PHPUnit | Passed: 128 tests, 273 assertions |
| `composer check-platform-reqs` | Passed |
| Separate clean `composer install --no-dev` | Passed; zero third-party runtime packages |
| Runtime-only platform check and autoload/negotiation smoke test | Passed |
| `git diff --check` | Passed |

Execution runtime: PHP 8.5.14. PHPUnit: 12.5.52. PHP_CodeSniffer: 4.0.4.
Dependency resolution still targets PHP 8.3.0 using the existing Composer platform
setting. Real PHP 8.3/8.4 execution and lowest/latest dependency resolution were
not performed for P1. The included GitHub Actions matrix covers those checks
when this change is pushed; remote CI for P1 is not claimed here.

Coverage includes golden fixtures for all six message types and both delivery
outcomes; malformed/missing/unknown fields; identifier scope, negative chats,
large decimal strings, zero message/update identifiers and inline callbacks;
opaque empty/Unicode/control-containing/large payload round trips; escaped
and nested duplicate JSON keys; size/depth bounds; version negotiation, optional
software versions and unsupported/unoffered selections.

No running Trademinator services, production data, live Telegram calls, Client or
Server implementation were changed. The package has no network/storage/retry
implementation. Live integration and authenticated connection/routing enforcement
remain later application work.

The distribution includes all repository dotfiles and test fixtures, and excludes
Git history, vendor dependencies, caches and temporary tooling. The P0-to-P1 patch
is against the verified baseline above. No release was tagged or published.
