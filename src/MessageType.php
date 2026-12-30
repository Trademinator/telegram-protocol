<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

enum MessageType: string
{
    case Request = 'request';
    case Response = 'response';
    case Event = 'event';
    case Receipt = 'receipt';
    case Ping = 'ping';
    case Pong = 'pong';
}
