<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** File-reference isolation dimensions; opaque scope/version never grant authorization. */
final readonly class FileScope implements \JsonSerializable
{
    use RejectsNativeRestore;

    private function __construct(
        public string $botId,
        public string $userId,
        public string $chatId,
        public string $authorizationScope,
        public string $authorizationVersion,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        Wire::keys($data, ['bot_id', 'user_id', 'chat_id', 'authorization_scope', 'authorization_version']);
        if (
            !Wire::decimal($data['bot_id']) || !Wire::decimal($data['user_id'])
            || !Wire::decimal($data['chat_id'], signed: true)
            || !Wire::text($data['authorization_scope'], 512) || !Wire::token($data['authorization_version'])
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        return new self(
            $data['bot_id'],
            $data['user_id'],
            $data['chat_id'],
            $data['authorization_scope'],
            $data['authorization_version'],
        );
    }

    /** @return array<string, string> */
    public function toWireArray(): array
    {
        return [
            'bot_id' => $this->botId,
            'user_id' => $this->userId,
            'chat_id' => $this->chatId,
            'authorization_scope' => $this->authorizationScope,
            'authorization_version' => $this->authorizationVersion,
        ];
    }

    /** Implicit JSON encoding must never expose reference metadata. @return array<string, string> */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['scope' => '[redacted]'];
    }
}
