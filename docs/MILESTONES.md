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

## P1 — Transport protocol foundation (next, not implemented)

Define protocol versions, message types, statuses, errors and priorities;
envelopes and their validation; Telegram-native identifier handling and opaque
payload carriage; version negotiation and compatibility tests.

P1 must preserve the immediate-delivery contract and all permanent requirements.
Do not infer command permissions or financial semantics from payload content.

## Integration sequence

Build the shared package and private Telegram Proxy in their respective projects.
Client M6.3A–C precede the integration handoff; return to the Client project for
M6.3D after the needed Proxy/protocol work. Server announcement work belongs in
the Server project. This file does not replace or renumber later project plans.
