<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** @internal Shared strict metadata validation; never inspect application payloads. */
final class Wire
{
    /** @param array<string, mixed> $data @param list<string> $required @param list<string> $optional */
    public static function keys(
        #[\SensitiveParameter] array $data,
        array $required,
        array $optional = [],
        ErrorCode $error = ErrorCode::InvalidEnvelope,
    ): void {
        if (
            array_diff($required, array_keys($data)) !== []
            || array_diff(array_keys($data), [...$required, ...$optional]) !== []
        ) {
            throw new ProtocolException($error);
        }
    }

    public static function token(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z/D', $value) === 1;
    }

    public static function text(#[\SensitiveParameter] mixed $value, int $max): bool
    {
        return is_string($value) && $value !== '' && strlen($value) <= $max
            && preg_match('/[\p{Cc}\p{Zl}\p{Zp}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $value) === 0;
    }

    /** Canonical decimal strings; never cast identifiers through integer or float. */
    public static function decimal(#[\SensitiveParameter] mixed $value, bool $signed = false, bool $zero = false): bool
    {
        if (!is_string($value)) {
            return false;
        }
        if ($zero && $value === '0') {
            return true;
        }
        $pattern = $signed ? '/\A-?[1-9][0-9]{0,18}\z/D' : '/\A[1-9][0-9]{0,18}\z/D';
        if (preg_match($pattern, $value) !== 1) {
            return false;
        }
        $digits = ltrim($value, '-');
        $max = str_starts_with($value, '-') ? '9223372036854775808' : '9223372036854775807';
        return strlen($digits) < 19 || strcmp($digits, $max) <= 0;
    }
}
