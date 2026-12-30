<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

enum SessionKind: string
{
    case Replace = 'context_replace';
    case Invalidate = 'context_invalidate';
    case Clear = 'context_clear';
    case RestoreRequest = 'context_restore_request';
    case Restored = 'context_restored';
    case Unavailable = 'context_unavailable';

    /** @return list<string> */
    public function fields(): array
    {
        return match ($this) {
            self::Replace => ['revision', 'context'],
            self::Invalidate, self::Clear => ['revision'],
            self::RestoreRequest => [],
            self::Restored => ['reply_to', 'revision', 'context'],
            self::Unavailable => ['reply_to'],
        };
    }
}
