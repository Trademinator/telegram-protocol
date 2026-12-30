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
- Preserve protocol `1` as documented in `docs/PROTOCOL-V1.md`. Do not invent
  capabilities, retire versions implicitly or claim unsupported compatibility.
- Never commit credentials, message contents, TOTP values or real account data.
- Update documentation and compatibility tests with contract changes.
- Run `composer check` before handoff. Report checks that could not run.
