<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

enum Priority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Critical = 'critical';
}
