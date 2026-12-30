<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** @internal Shared validation for versioned message records. */
final class CompanionWire
{
    public static function version(
        #[\SensitiveParameter] mixed $value,
        ErrorCode $invalid = ErrorCode::InvalidEnvelope,
    ): ProtocolVersion {
        if (!is_string($value) || preg_match('/\A[1-9][0-9]{0,8}\z/D', $value) !== 1) {
            throw new ProtocolException($invalid);
        }
        return ProtocolVersion::tryFrom($value) ?? throw new ProtocolException(ErrorCode::UnsupportedProtocol);
    }

    /** Limit session and file failures to fixed transport errors. */
    public static function failure(#[\SensitiveParameter] mixed $value): ErrorCode
    {
        $error = is_string($value) ? ErrorCode::tryFrom($value) : null;
        return match ($error) {
            ErrorCode::DeliveryFailed, ErrorCode::DeliveryTimeout, ErrorCode::Unauthenticated,
            ErrorCode::RateLimited, ErrorCode::InternalError, ErrorCode::PayloadTooLarge => $error,
            default => throw new ProtocolException(ErrorCode::InvalidEnvelope),
        };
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
