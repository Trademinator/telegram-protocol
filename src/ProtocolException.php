<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

final class ProtocolException extends \InvalidArgumentException
{
    public function __construct(public readonly ErrorCode $errorCode)
    {
        // Fixed messages only: never include input, payloads or chained parser exceptions.
        parent::__construct($errorCode->value);
    }
}
