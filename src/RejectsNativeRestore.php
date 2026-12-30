<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** @internal Every imported value must go through the corresponding validating factory. */
trait RejectsNativeRestore
{
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new \LogicException('Protocol values cannot be restored through native PHP serialization');
    }
}
