<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** The sender is determined by the authenticated adapter, never by the incoming JSON. */
enum Sender
{
    case Client;
    case Proxy;

    public function opposite(): self
    {
        return $this === self::Client ? self::Proxy : self::Client;
    }
}
