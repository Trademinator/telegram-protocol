<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Transport-only delivery records. Parsing and correlation never authorize delivery. */
final readonly class DeliveryMessage implements \JsonSerializable
{
    private const FAILURES = [
        ErrorCode::ClientUnavailable, ErrorCode::DeliveryFailed, ErrorCode::DeliveryTimeout,
        ErrorCode::RateLimited, ErrorCode::Unauthenticated, ErrorCode::InternalError,
        ErrorCode::PayloadTooLarge,
    ];

    private function __construct(
        public ProtocolVersion $protocolVersion,
        public DeliveryKind $kind,
        public string $id,
        public string $instanceId,
        public Priority $priority,
        public ?string $replyTo,
        public ?TelegramContext $telegram,
        #[\SensitiveParameter] private ?string $payload,
        public ?DeliveryStatus $status,
        public ?ErrorCode $error,
        public ?int $retryAfterSeconds,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        $base = ['protocol_version', 'kind', 'id', 'instance_id', 'priority'];
        Wire::keys($data, $base, ['telegram', 'payload', 'reply_to', 'status', 'error', 'retry_after_seconds']);
        $versionValue = $data['protocol_version'];
        if (!is_string($versionValue) || preg_match('/\A[1-9][0-9]{0,8}\z/D', $versionValue) !== 1) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $version = ProtocolVersion::tryFrom($versionValue);
        if ($version === null) {
            throw new ProtocolException(ErrorCode::UnsupportedProtocol);
        }
        $kind = is_string($data['kind']) ? DeliveryKind::tryFrom($data['kind']) : null;
        $priority = is_string($data['priority']) ? Priority::tryFrom($data['priority']) : null;
        if ($kind === null || $priority === null || !Wire::token($data['id']) || !Wire::token($data['instance_id'])) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $fields = $kind->fields();
        $optional = [];
        if ($kind === DeliveryKind::Receipt && ($data['status'] ?? null) === DeliveryStatus::Failed->value) {
            $fields[] = 'error';
            if (($data['error'] ?? null) === ErrorCode::RateLimited->value) {
                $optional[] = 'retry_after_seconds';
            }
        }
        Wire::keys($data, [...$base, ...$fields], $optional);
        $replyTo = $data['reply_to'] ?? null;
        if (in_array('reply_to', $fields, true) && (!Wire::token($replyTo) || $replyTo === $data['id'])) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $telegram = null;
        if (in_array('telegram', $fields, true)) {
            $context = $data['telegram'];
            if ($context instanceof \stdClass) {
                $context = get_object_vars($context);
            }
            if (!is_array($context) || array_is_list($context)) {
                throw new ProtocolException(ErrorCode::InvalidEnvelope);
            }
            $telegram = TelegramContext::fromArray($context);
            if (
                $kind === DeliveryKind::DeleteOriginal
                && (!isset($context['chat_id'], $context['message_id']) || $context['message_id'] === '0')
            ) {
                throw new ProtocolException(ErrorCode::InvalidEnvelope);
            }
        }
        $payload = $data['payload'] ?? null;
        if (in_array('payload', $fields, true) && (!is_string($payload) || preg_match('//u', $payload) !== 1)) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $status = isset($data['status']) && is_string($data['status'])
            ? DeliveryStatus::tryFrom($data['status']) : null;
        $error = isset($data['error']) && is_string($data['error']) ? ErrorCode::tryFrom($data['error']) : null;
        if (
            $kind === DeliveryKind::Receipt
            && ($status === null || ($status === DeliveryStatus::Failed && !in_array($error, self::FAILURES, true)))
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $retryAfter = $data['retry_after_seconds'] ?? null;
        if (array_key_exists('retry_after_seconds', $data) && (!is_int($retryAfter) || $retryAfter < 1)) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        return new self(
            $version,
            $kind,
            $data['id'],
            $data['instance_id'],
            $priority,
            $replyTo,
            $telegram,
            $payload,
            $status,
            $error,
            $retryAfter,
        );
    }

    public static function fromJson(
        #[\SensitiveParameter] string $json,
        int $maxBytes = Json::DEFAULT_MAX_BYTES,
        ?ProtocolVersion $negotiatedVersion = null,
    ): self {
        $message = self::fromArray(Json::decode($json, $maxBytes));
        if ($negotiatedVersion !== null && $message->protocolVersion !== $negotiatedVersion) {
            throw new ProtocolException(ErrorCode::IncompatibleProtocol);
        }
        return $message;
    }

    /** Caller must also bind to the authenticated connection and its live outstanding metadata. */
    public function assertReplyTo(#[\SensitiveParameter] self|DeliveryReference $original): void
    {
        if (
            $this->replyTo === null || $this->replyTo !== $original->id
            || $this->instanceId !== $original->instanceId || $this->protocolVersion !== $original->protocolVersion
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        if ($this->kind === DeliveryKind::Receipt) {
            if (in_array($original->kind, [DeliveryKind::Receipt, DeliveryKind::Notification], true)) {
                throw new ProtocolException(ErrorCode::InvalidEnvelope);
            }
            return;
        }
        if (
            $original->kind !== DeliveryKind::Request
            || $this->telegram?->jsonSerialize() != $original->telegram?->jsonSerialize()
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
    }

    public function payload(): ?string
    {
        return $this->payload;
    }

    public function reference(): DeliveryReference
    {
        return DeliveryReference::fromMessage($this);
    }

    /** A timeout never proves that the destination did not receive or execute an operation. */
    public function hasUncertainOutcome(): bool
    {
        return $this->error === ErrorCode::DeliveryTimeout;
    }

    /** Explicit wire export; never log or persist. @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = [
            'protocol_version' => $this->protocolVersion->value,
            'kind' => $this->kind->value,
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
            'retry_after_seconds' => $this->retryAfterSeconds,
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
        return ['kind' => $this->kind->value, 'payload' => '[redacted]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Delivery messages cannot be persisted');
    }

    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new \LogicException('Delivery messages cannot be restored');
    }
}
