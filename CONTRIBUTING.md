# Contributing

Use PHP 8.3-compatible syntax, `declare(strict_types=1)`, PSR-4 namespaces and
PSR-12 formatting. Keep objects small and transport-focused. Public APIs must
have documented inputs, outputs and failure behavior.

Run `composer install` and `composer check`. Tests use synthetic identifiers
and payloads and require no Telegram token, Redis, database or running Client.
Add tests for meaningful behavior, particularly cross-version compatibility
and rejection of malformed input, as P1 introduces that behavior.

Update development dependencies deliberately with `composer update`, review
`composer.lock`, and run checks. The package's PHP 8.3 platform constraint is
intentional. Do not bypass platform requirements to obtain a green build.
No automatic publishing is configured. A repository upload is not a release.
