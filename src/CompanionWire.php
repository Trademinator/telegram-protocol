<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** @internal Validation shared by the P4 companion records, with no application state. */
final class CompanionWire
{
    public static function version(#[\SensitiveParameter] mixed $value): ProtocolVersion
    {
        if (!is_string($value) || preg_match('/\A[1-9][0-9]{0,8}\z/D', $value) !== 1) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        return ProtocolVersion::tryFrom($value) ?? throw new ProtocolException(ErrorCode::UnsupportedProtocol);
    }

    /** @return array<string, mixed> */
    public static function object(#[\SensitiveParameter] mixed $value): array
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }
        if (!is_array($value) || array_is_list($value)) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        return $value;
    }
}
