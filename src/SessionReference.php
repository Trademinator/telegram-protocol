<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Context-free correlation metadata; a session ID is never proof of identity. */
final readonly class SessionReference
{
    use RejectsNativeRestore;

    private function __construct(
        public ProtocolVersion $protocolVersion,
        public SessionKind $kind,
        public string $id,
        public string $instanceId,
        public string $botId,
        public string $userId,
        public string $sessionId,
        public ?string $revision,
    ) {
    }

    public static function fromMessage(#[\SensitiveParameter] SessionMessage $message): self
    {
        return new self(
            $message->protocolVersion,
            $message->kind,
            $message->id,
            $message->instanceId,
            $message->botId,
            $message->userId,
            $message->sessionId,
            $message->revision,
        );
    }
}
