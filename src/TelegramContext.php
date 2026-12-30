<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Native Telegram references, scoped to a bot; no synthetic message identifiers. */
final readonly class TelegramContext
{
    use RejectsNativeRestore;

    private const OPTIONAL = [
        'user_id', 'chat_id', 'message_id', 'message_thread_id', 'update_id',
        'callback_query_id', 'inline_message_id', 'business_connection_id',
    ];

    /** @param array<string, string> $fields */
    private function __construct(private array $fields)
    {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        Wire::keys($data, ['bot_id'], self::OPTIONAL);
        foreach ($data as $key => $value) {
            $valid = match ($key) {
                'chat_id' => Wire::decimal($value, signed: true),
                'update_id', 'message_id' => Wire::decimal($value, zero: true),
                'callback_query_id', 'inline_message_id', 'business_connection_id' => Wire::text($value, 256),
                default => Wire::decimal($value),
            };
            if (!$valid) {
                throw new ProtocolException(ErrorCode::InvalidEnvelope);
            }
        }
        if (
            count($data) < 2
            || ((isset($data['message_id']) || isset($data['message_thread_id'])) && !isset($data['chat_id']))
            || (isset($data['inline_message_id']) && (isset($data['chat_id']) || isset($data['message_id'])))
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        return new self($data);
    }

    public function equals(?self $other): bool
    {
        $a = $this->fields;
        $b = $other?->fields ?? [];
        ksort($a);
        ksort($b);
        return $a === $b;
    }

    /** @return array<string, string> */
    public function jsonSerialize(): array
    {
        return $this->fields;
    }
}
