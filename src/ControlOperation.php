<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

enum ControlOperation: string
{
    case Register = 'register';
    case Authenticate = 'authenticate';
    case RotateCredentials = 'rotate_credentials';
    case RevokeInstance = 'revoke_instance';
    case PublishPairingCode = 'publish_pairing_code';
    case RequestPairing = 'request_pairing';
    case ApprovePairing = 'approve_pairing';
    case DenyPairing = 'deny_pairing';
    case RevokePairing = 'revoke_pairing';

    /** @return list<string> */
    public function fields(ControlKind $kind): array
    {
        if ($kind === ControlKind::Failure) {
            return ['error'];
        }
        $request = $kind === ControlKind::Request;
        return match ($this) {
            self::Register, self::Authenticate => $request ? ['secret'] : [],
            self::RotateCredentials => $request ? ['new_secret'] : [],
            self::RevokeInstance => [],
            self::PublishPairingCode => $request
                ? ['bot_id', 'pairing_code', 'issued_at', 'expires_at'] : ['bot_id'],
            self::RequestPairing => $request
                ? ['pairing_id', 'bot_id', 'user_id', 'pairing_code'] : ['pairing_id', 'bot_id', 'user_id'],
            self::ApprovePairing, self::DenyPairing, self::RevokePairing => ['pairing_id', 'bot_id', 'user_id'],
        };
    }
}
