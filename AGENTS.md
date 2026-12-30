# Repository instructions

This repository is the public `trademinator/telegram-protocol` package in the
wider Trademinator Telegram Proxy project.

- Read `docs/REQUIREMENTS.md`, `docs/ARCHITECTURE.md` and `docs/VERSIONING.md`
  before changing contracts. Preserve permanent decisions.
- Support PHP 8.3+ using PSR-4 and PSR-12 with strict types.
- Keep runtime code framework-free and without third-party runtime dependencies.
- Never add Client/Server/Proxy application implementation to this repository.
- Keep payload contents opaque. No trading policy, permission decisions, TOTP
  validation, exchange logic, queues, replay or offline response snapshots.
- Do not invent protocol capabilities or compatibility guarantees. P0 has no
  implemented wire version; P1 owns envelopes, validation and negotiation.
- Never commit credentials, message contents, TOTP values or real account data.
- Update documentation and compatibility tests with contract changes.
- Run `composer check` before handoff. Report checks that could not run.
