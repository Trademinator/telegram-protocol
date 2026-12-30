<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

enum DeliveryKind: string
{
    case Request = 'request';
    case Response = 'response';
    case Progress = 'progress';
    case LateResponse = 'late_response';
    case Receipt = 'receipt';
    case DeleteOriginal = 'delete_original';
    case Notification = 'notification';

    /** @return list<string> */
    public function fields(): array
    {
        return match ($this) {
            self::Request, self::Notification => ['telegram', 'payload'],
            self::Response, self::Progress, self::LateResponse => ['reply_to', 'telegram', 'payload'],
            self::Receipt => ['reply_to', 'status'],
            self::DeleteOriginal => ['reply_to', 'telegram'],
        };
    }
}
