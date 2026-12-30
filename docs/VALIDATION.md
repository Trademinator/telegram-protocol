# Validation records

## Protocol audit follow-up — 2026-12-30

The supplied three-file fix applied to P5 passed 2,518 tests with 6,512
assertions. With live dispatch, privacy, timing and companion outcome checks,
PHP 8.5.13 passed 2,578 tests with 7,014 assertions. Both the source and
runtime-only consumer passed the expanded 64 MiB probes with 8 MiB peak
in the local run. All 59 historical fixtures and negotiation still pass.
These measurements describe standalone probes. They do not measure network
latency or a running event loop.

The Proxy's installed Monolog line, JSON and normalization formatters were
checked on seven synthetic records. None emitted the protected test values
after the change. Explicit transport exports and arbitrary object inspection
remain sensitive. Live Telegram, Client authorization and file transfer
require separate application validation.

## P5 — 2026-12-30

Implemented against clean P4 commit
`8b6b468f498c796224f588d3ae9f3e6f98d43a1b`. The unchanged baseline passed
2,365 tests / 5,745 assertions before edits; modified preimages were checked.

| Check | Result |
| --- | --- |
| `composer check` on PHP 8.5.13 | Passed |
| Strict manifest/lock validation, optimized PSR-4, syntax, PSR-12 | Passed; 39 PHP files, no style warnings |
| PHPUnit 12.5.52 | Passed: 2,518 tests / 6,512 assertions |
| Runtime boundary probe under 64 MiB cap | Passed; peak 15.0 MiB |
| `composer dist:check` | Passed: Composer TAR plus isolated non-symlinked consumer |
| Runtime-only consumer | Passed: all 59 historical records and negotiation; no development autoload |
| Installed consumer dependencies | Only `trademinator/telegram-protocol`; zero third-party runtime packages |
| Consumer boundary probe under 64 MiB cap | Passed; peak 15.0 MiB |
| `composer check-platform-reqs` / `git diff --check` | Passed |
| Historical P1–P4 fixtures / dependency lockfile | Unchanged |

P5 adds three cross-contract transcripts, a six-parser malformed JSON corpus,
stable serialization/escaping/member-order checks and precise encoded byte limits.
Payload probes include escape expansion, repeated decoding/release and broad
objects. The memory numbers describe standalone probes, not live Proxy capacity.

Two stabilization fixes were verified: legacy envelopes now reject unsupported
native PHP persistence, and archive exports exclude vendor/caches/local artifacts.
Distribution validation also retains the linked validation document in the archive.
Protocol-1 JSON and existing parsing APIs remain unchanged.

Local execution used PHP 8.5.13. The updated CI runs full checks and distribution
validation on real PHP 8.3/8.4/8.5 locked, PHP 8.3 lowest and PHP 8.5 latest.
Results for the pushed candidate are reported separately; this record does not
claim local execution of PHP 8.3/8.4. No tag or Packagist publication was performed.
Live Proxy T5–T7 integration, Client M6.3D and Server implementation remain separate.
See [RELEASE.md](RELEASE.md) for the stable 1.0.0 release gates.


## P4 — 2026-12-30

Implemented against clean P3 commit
`b9764303f093405f7411464a21fc2d6f03f370ae`, matching remote main before changes.
Baseline `composer check` and platform requirements passed (1,173 tests /
4,445 assertions). P1–P3 source, fixtures, tests, dependency manifest/lockfile and
CI configuration remain unchanged.

| Check | Result |
| --- | --- |
| `composer check` | Passed on PHP 8.5.13 |
| Strict Composer validation / optimized PSR-4 | Passed |
| PHP syntax / PSR-12 | Passed: 35 PHP files, no warnings |
| PHPUnit 12.5.52 | Passed: 2,365 tests, 5,745 assertions |
| `composer check-platform-reqs` | Passed |
| `git diff --check` | Passed |

Eleven synthetic golden records cover six session kinds and five file kinds.
Tests cover opaque/empty context preservation, context-free references, restore
correlation, upload/reuse scenarios, non-cacheable uploads, exact expiry boundary,
all scope/metadata correlation dimensions, decimal precision, invalid and extra
fields, duplicate/deep/malformed JSON, byte limits, redacted debug output, blocked
native message persistence and cross-parser P1–P4 rejection.

Local execution used PHP 8.5.13. The existing push workflow runs PHP 8.3/8.4/8.5
locked dependencies, PHP 8.3 lowest and PHP 8.5 latest; remote results are reported
separately after publication. No tag or package release is part of P4. Actual
Proxy/Client/Server integration, Redis sessions, MariaDB caching, authorization,
file upload/delivery and lifecycle cleanup were not implemented or tested here.

## P3 — 2026-12-30

Implemented against clean P2 commit
`3ccd45ed031758421269dc63d4d87974d3ec0d69`, matching `origin/main` before changes.
The unchanged P2 baseline passed 773 tests / 2,264 assertions. P2's GitHub push
workflow `52783877149` was also verified successful before the P3 handoff.

| Check | Result |
| --- | --- |
| `composer check` | Passed on PHP 8.5.13 |
| Strict Composer validation / optimized PSR-4 | Passed |
| PHP syntax / PSR-12 | Passed: 26 PHP files, no warnings |
| PHPUnit 12.5.52 | Passed: 1,173 tests, 4,445 assertions |
| `composer check-platform-reqs` | Passed |
| `git diff --check` | Passed |
| Existing P1/P2 source, tests, fixtures, dependencies | Unchanged |

Fourteen synthetic golden records cover seven delivery kinds and seven failures.
Tests validate immediate delivery, progress, uncertain timeout, late response,
original deletion, notifications, rate-limit guidance, payload-free references,
instance/Telegram correlation, acknowledgement loops, opaque body preservation,
invalid/deep/duplicate JSON, size limits, privacy and native persistence rejection.
The new parser remains distinct from both unchanged P1/P2 formats.

Local execution used PHP 8.5.13 only. The existing GitHub Actions workflow runs
PHP 8.3/8.4/8.5 locked dependencies, PHP 8.3 lowest and PHP 8.5 latest on push;
its result is reported separately after publication. No tag or package release
is part of P3. No Client, Server or Proxy application implementation, live
Telegram delivery, deployment, queues, timers or storage was added or tested.

## P2 — 2026-12-30

Applied against clean P1 commit `75cbe365aca2eddf28f1ef686ae24bdd18d04756`. Every modified file's
preimage was verified before writing; new paths were checked for conflicts.
The P1 baseline passed 128 tests / 273 assertions before P2 was applied.

| Check | Result |
| --- | --- |
| `composer check` | Passed on PHP 8.5.13 |
| Strict manifest/lockfile validation | Passed; dependencies/lockfile unchanged |
| Optimized PSR-4 autoload generation | Passed |
| PHP syntax checks | Passed for all 22 source/test/tool PHP files |
| PSR-12 | Passed without warnings |
| PHPUnit 12.5.52 | Passed: 773 tests, 2,264 assertions |
| `composer check-platform-reqs` | Passed |
| `git diff --check` | Passed |
| P1 runtime code and golden fixtures | Unchanged; original tests still pass |

P2 has 27 synthetic golden control records spanning all nine operations and all
nine control failures. Tests simulate registration/authentication, negotiation,
pairing publication/request/approval/denial, rotation and both revocations.
Negative checks cover missing/null/unexpected fields, malformed JSON, duplicate
keys, version rejection, secret/code representations, scoped identifiers, exact
ten-minute intervals/overflow, size bounds, correlation, redaction and blocked
native serialization. Successful parsing does not prove application authorization
or state changes: no real credentials, Telegram requests or live services are used.

Local P2 checks used PHP 8.5.13. P2 was subsequently pushed as
`3ccd45ed031758421269dc63d4d87974d3ec0d69`. The P3 record above includes
verification of that GitHub Actions run. No Client, Server or Proxy application
implementation changed in P2.

## P1 validation

Performed on 2026-12-30 in an isolated temporary directory.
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
not performed locally for P1. The GitHub Actions matrix covers those checks.
This historical record reports local results only.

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

The original P1 handoff archive included dotfiles and test fixtures. See
[the current release checks](RELEASE.md) for Composer archive contents.
