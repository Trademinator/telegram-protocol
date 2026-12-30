# Package milestones

## P0 — Repository foundation

Deliverables:

- Composer library, PHP 8.3+ floor, PSR-4 namespace, MIT license.
- Framework-free runtime with no application dependencies.
- PHPUnit, PSR-12 checks, syntax checks and GitHub Actions.
- README, architecture, permanent requirements and version policy.
- Repository import instructions and validation record.

Acceptance: the package installs standalone and initial checks pass. The local
validation record states what was actually executed; remote GitHub CI remains
pending until the repository is created and uploaded.

## P1 — Transport protocol foundation (implemented)

Implemented protocol `1`, message types, delivery statuses, errors and priorities;
immutable validated envelopes; Telegram-native identifier handling and opaque
payload carriage; protocol negotiation, golden fixtures and negative tests.
The normative contract is [PROTOCOL-V1.md](PROTOCOL-V1.md).

Acceptance: `composer check`, platform checks and a clean runtime-only install.
See [VALIDATION.md](VALIDATION.md) for executed checks and remaining CI coverage.

P1 must preserve the immediate-delivery contract and all permanent requirements.
Do not infer command permissions or financial semantics from payload content.

## P2 — Authentication and registration contracts (implemented)

Implemented pure control records for instance registration/authentication,
credential rotation, registration revocation, pairing codes and requests,
approval/denial/revocation, duplicate connections and authentication failures.
The normative contract is [CONTROL-V1.md](CONTROL-V1.md).

Acceptance: simulate complete registration/authentication/pairing exchanges with
fixtures, preserve P1 compatibility, reject malformed control records and run
`composer check`. Application storage, authentication and authorization remain
out of scope; tests do not claim to enforce application state or live pairing.

Planning order: T1 storage/configuration → P2 contracts → T2 WebSocket daemon →
T3 Proxy registration/authentication. P2 can be validated standalone; it does not
claim T1, T2 or T3 are implemented.

## P3 — Delivery and response contracts (implemented)

Implemented separately decoded delivery records for incoming Telegram input,
outgoing responses, multi-instance attribution, acknowledgements, progress,
late output, offline failures, uncertain outcomes, original-message deletion,
rate-limit responses and one-way notifications. Payload-free references support
correlation after immediate forwarding/disposal of the original body.
The normative contract is [DELIVERY-V1.md](DELIVERY-V1.md).

Acceptance: validated TP9/TP10/TP17 transport representations, golden scenarios,
negative validation/correlation tests, P1/P2 compatibility and `composer check`.
No Proxy queues, command interpretation, TOTP checks or Client/Server code.

Planning order: T4 delivery/routing → P3 contracts → P4. These contracts can be
validated standalone; P3 does not claim T4 or live Client integration is complete.

## P4 — Session and file-transfer contracts (implemented)

P4A defines opaque committed-context replacement, invalidation, clearing and
Client-authoritative restoration, with context-free correlation references.
P4B defines file format/content length/ETag metadata, cache eligibility/expiry,
authorization scope/version, upload-required/reuse/upload-result responses and
exact-key invalidation. See [SESSION-V1.md](SESSION-V1.md) and
[FILES-V1.md](FILES-V1.md).

Acceptance: standalone consumers validate these transport operations without
interpreting application payloads; golden exchanges, negative/cross-scope tests,
P1–P3 compatibility and `composer check` pass. No Client/Server/Proxy runtime,
Redis/MariaDB storage, file transfer, queue, offline snapshot or permission logic.

Planning order: P3 → P4 alongside Proxy T5 session integration and T6/T7
routing/file caching → P5 stabilization. Package completion does not claim
those Proxy milestones or live integration are complete.

## Integration sequence

Build the shared package and private Telegram Proxy in their respective projects.
Client M6.3A–C precede the integration handoff; return to the Client project for
M6.3D after the needed Proxy/protocol work. Server announcement work belongs in
the Server project. This file does not replace or renumber later project plans.
