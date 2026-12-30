<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Control outcomes only; never command/trading errors or permission grants. */
enum ControlFailure: string
{
    case Unauthenticated = 'unauthenticated';
    case ConnectionConflict = 'connection_conflict';
    case RegistrationConflict = 'registration_conflict';
    case InvalidPairingCode = 'invalid_pairing_code';
    case PairingConflict = 'pairing_conflict';
    case ClientUnavailable = 'client_unavailable';
    case RateLimited = 'rate_limited';
    case InternalError = 'internal_error';
    case OperationFailed = 'operation_failed';

    public function appliesTo(ControlOperation $operation): bool
    {
        return match ($this) {
            self::ConnectionConflict => $operation === ControlOperation::Authenticate,
            self::RegistrationConflict => $operation === ControlOperation::Register,
            self::InvalidPairingCode => $operation === ControlOperation::RequestPairing,
            self::PairingConflict => in_array($operation, [
                ControlOperation::PublishPairingCode, ControlOperation::RequestPairing,
                ControlOperation::ApprovePairing, ControlOperation::DenyPairing, ControlOperation::RevokePairing,
            ], true),
            default => true,
        };
    }
}
