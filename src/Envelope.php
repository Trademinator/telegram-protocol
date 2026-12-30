<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Immutable validated envelope. Payload is an opaque UTF-8 string. */
final readonly class Envelope implements \JsonSerializable
{
    private function __construct(
        public ProtocolVersion $protocolVersion,
        public MessageType $type,
        public string $id,
        public string $instanceId,
        public Priority $priority,
        public ?string $replyTo,
        public ?TelegramContext $telegram,
        #[\SensitiveParameter] private ?string $payload,
        public ?DeliveryStatus $status,
        public ?ErrorCode $error,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        Wire::keys($data, ['protocol_version', 'type', 'id', 'instance_id', 'priority'], [
            'reply_to', 'telegram', 'payload', 'status', 'error',
        ]);
        $versionValue = $data['protocol_version'];
        if (!is_string($versionValue) || preg_match('/\A[1-9][0-9]{0,8}\z/D', $versionValue) !== 1) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $version = ProtocolVersion::tryFrom($versionValue);
        if ($version === null) {
            throw new ProtocolException(ErrorCode::UnsupportedProtocol);
        }
        $type = is_string($data['type']) ? MessageType::tryFrom($data['type']) : null;
        $priority = is_string($data['priority']) ? Priority::tryFrom($data['priority']) : null;
        if ($type === null || $priority === null || !Wire::token($data['id']) || !Wire::token($data['instance_id'])) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $fields = match ($type) {
            MessageType::Request, MessageType::Event => ['telegram', 'payload'],
            MessageType::Response => ['reply_to', 'telegram', 'payload'],
            MessageType::Receipt => ['reply_to', 'status'],
            MessageType::Ping => [],
            MessageType::Pong => ['reply_to'],
        };
        if ($type === MessageType::Receipt && ($data['status'] ?? null) === DeliveryStatus::Failed->value) {
            $fields[] = 'error';
        }
        Wire::keys($data, ['protocol_version', 'type', 'id', 'instance_id', 'priority', ...$fields]);
        $replyTo = $data['reply_to'] ?? null;
        if (in_array('reply_to', $fields, true) && (!Wire::token($replyTo) || $replyTo === $data['id'])) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $telegram = null;
        if (array_key_exists('telegram', $data)) {
            $context = $data['telegram'];
            if ($context instanceof \stdClass) {
                $context = get_object_vars($context);
            }
            if (!is_array($context) || array_is_list($context)) {
                throw new ProtocolException(ErrorCode::InvalidEnvelope);
            }
            $telegram = TelegramContext::fromArray($context);
        }
        $payload = $data['payload'] ?? null;
        if (in_array('payload', $fields, true) && (!is_string($payload) || preg_match('//u', $payload) !== 1)) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $status = isset($data['status']) && is_string($data['status'])
            ? DeliveryStatus::tryFrom($data['status']) : null;
        $error = isset($data['error']) && is_string($data['error']) ? ErrorCode::tryFrom($data['error']) : null;
        if (
            $type === MessageType::Receipt
            && ($status === null || ($status === DeliveryStatus::Failed && $error === null))
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        return new self(
            $version,
            $type,
            $data['id'],
            $data['instance_id'],
            $priority,
            $replyTo,
            $telegram,
            $payload,
            $status,
            $error,
        );
    }

    public static function fromJson(
        #[\SensitiveParameter] string $json,
        int $maxBytes = Json::DEFAULT_MAX_BYTES,
        ?ProtocolVersion $negotiatedVersion = null,
    ): self {
        $envelope = self::fromArray(Json::decode($json, $maxBytes));
        if ($negotiatedVersion !== null && $envelope->protocolVersion !== $negotiatedVersion) {
            throw new ProtocolException(ErrorCode::IncompatibleProtocol);
        }
        return $envelope;
    }

    public function payload(): ?string
    {
        return $this->payload;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = [
            'protocol_version' => $this->protocolVersion->value,
            'type' => $this->type->value,
            'id' => $this->id,
            'instance_id' => $this->instanceId,
            'priority' => $this->priority->value,
        ];
        foreach (
            [
            'reply_to' => $this->replyTo,
            'telegram' => $this->telegram?->jsonSerialize(),
            'payload' => $this->payload,
            'status' => $this->status?->value,
            'error' => $this->error?->value,
            ] as $key => $value
        ) {
            if ($value !== null) {
                $data[$key] = $value;
            }
        }
        return $data;
    }

    public function toJson(int $maxBytes = Json::DEFAULT_MAX_BYTES): string
    {
        return Json::encode($this->jsonSerialize(), $maxBytes);
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return [
            'protocol_version' => $this->protocolVersion->value,
            'type' => $this->type->value,
            'payload' => '[redacted]',
        ];
    }

    /** JSON is for immediate wire delivery; native persistence is never supported. */
    public function __serialize(): array
    {
        throw new \LogicException('Envelopes cannot be persisted');
    }

    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new \LogicException('Envelopes cannot be restored');
    }
}
