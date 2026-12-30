<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Correlation metadata only: no payload, credentials or claim of authenticated ownership. */
final readonly class DeliveryReference
{
    use RejectsNativeRestore;

    private function __construct(
        public ProtocolVersion $protocolVersion,
        public DeliveryKind $kind,
        public string $id,
        public string $instanceId,
        public ?TelegramContext $telegram,
    ) {
    }

    public static function fromMessage(#[\SensitiveParameter] DeliveryMessage $message): self
    {
        return new self(
            $message->protocolVersion,
            $message->kind,
            $message->id,
            $message->instanceId,
            $message->telegram,
        );
    }
}
