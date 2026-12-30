<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

enum ErrorCode: string
{
    case InvalidEnvelope = 'invalid_envelope';
    case UnsupportedProtocol = 'unsupported_protocol';
    case IncompatibleProtocol = 'incompatible_protocol';
    case InvalidHandshake = 'invalid_handshake';
    case PayloadTooLarge = 'payload_too_large';
    case ClientUnavailable = 'client_unavailable';
    case DeliveryFailed = 'delivery_failed';
    case DeliveryTimeout = 'delivery_timeout';
    case ConnectionConflict = 'connection_conflict';
    case Unauthenticated = 'unauthenticated';
    case RateLimited = 'rate_limited';
    case InternalError = 'internal_error';
}
