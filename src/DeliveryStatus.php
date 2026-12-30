<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

enum DeliveryStatus: string
{
    case Delivered = 'delivered';
    case Failed = 'failed';
}
