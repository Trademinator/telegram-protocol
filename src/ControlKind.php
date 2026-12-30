<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

enum ControlKind: string
{
    case Request = 'request';
    case Success = 'success';
    case Failure = 'failure';
}
