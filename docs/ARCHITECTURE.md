# Architecture

## Package boundary

This package supplies shared transport contracts for the Client and Proxy.
Runtime code uses PHP only. It does not boot Laravel, open sockets, contact
Telegram, manage Redis sessions, persist records or execute commands.

P0 defines the repository. P1 implements transport protocol `1`, message types,
statuses, errors, priorities, envelopes, validators and compatibility tests.
Transport metadata can be validated; payload contents remain opaque.

## Application ownership

The proprietary Proxy has public source and uses Laravel 13 / PHP 8.5 with a
ReactPHP daemon, `irazasyed/telegram-bot-sdk` and `okayinc/stateless-session`.
These are application choices, not package dependencies. The Proxy uses HTTPS
and WebSockets. HTTP/3 and multiple WebSocket workers are deferred. A Unix
socket is preferred for internal communication on one host, with internal TCP
as an alternative.

The Client daemon remains authoritative for permissions, TOTP, command meaning,
exchange access, fresh market rules, allocations, reconciliation and execution.
Telegram is an optional frontend. Its absence must not stop the Client.
Capabilities follow Telegram ⊂ WebUI ⊂ Text UI. The shared package cannot grant
capabilities or bypass daemon checks.

## Delivery and storage

The Proxy attempts immediate delivery to the connected Client or returns an
explicit error. It cannot retain commands or payloads for later delivery, retry
them automatically, replay them, or serve an offline snapshot. Connection
re-establishment is distinct from message retry: reconnecting must not resend
previous command payloads.

MariaDB owns registrations and permitted message/file references. Redis owns
transient session state. Neither is a command backlog. Remembered context is
metadata, not cached output or command text. Client-committed context is the
recovery authority. Sessions last 30 days; paired registrations are indefinite.
Sensitive data stays out of persistent storage and logs.

## Announcements are a separate path

The Server owns one-way announcements. Each Client retrieves them from the
Server, including when reconnecting, then displays them through its frontends.
This Server retrieval is not a Proxy offline-delivery queue. The announcement
body remains opaque to the Proxy. Severity can guide frontend presentation;
announcements cannot execute trades or change daemon policy.

## P1 boundary

`docs/PROTOCOL-V1.md` defines the wire contract. Pure value objects and validators
have no network, storage, retry or queue side effects. Bootstrap selects a common
implemented protocol; it never authenticates or grants application permissions.
The Proxy/Client must bind the negotiated version and routing metadata to their
authenticated connection and perform immediate delivery or return an error.

P1 tests exercise the contract in isolation. Live Telegram, Proxy, Client and
Server integration belongs to their respective later milestones.

## P2 boundary

`ControlMessage` and its enums define separate version-1 registration,
authentication and pairing management records. See `CONTROL-V1.md`. The package
validates shape, representation and correlation only. Applications generate and
verify secrets/codes, bind identities, enforce expiry/single use, persist approved
metadata, assign permissions, revoke authority and manage connection replacement.
P1 envelope and negotiation formats remain unchanged.

## P3 boundary

`DeliveryMessage` defines a separate delivery format in `DELIVERY-V1.md`.
`DeliveryReference` preserves only correlation metadata after the body is dropped.
The package validates attribution and reply relationships; applications still
bind authenticated identity, outstanding state, deadlines, connection freshness
and actual Telegram delivery/deletion. Notifications remain one-way and immediate.
No transport service, queue, timer, replay, financial semantics or new runtime
dependency is introduced. P1 and P2 contracts remain unchanged.

## P4 boundary

`SessionMessage` carries only opaque Client-committed context and scoped restore
correlation; `SessionReference` drops context. `FileMessage`, `FileScope` and
`FileMetadata` describe file references and immediate upload/reuse/invalidation.
See `SESSION-V1.md` and `FILES-V1.md`. Pure validation/time predicates do not
implement sessions, cache persistence, authorization or file transfer. The
application enforces current identity, pending state, revocation, fresh online
Client authorization, expiry and cleanup. Only file references may be cached
in MariaDB; no text or offline snapshot. P1–P3 contracts stay unchanged.
