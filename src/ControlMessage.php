<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Pure registration/authentication/pairing metadata. Validation is not authorization. */
final readonly class ControlMessage
{
    public const DEFAULT_MAX_BYTES = 4096;
    public const PAIRING_CODE_TTL_SECONDS = 600;

    /** @param array<string, string|int> $details */
    private function __construct(
        public ProtocolVersion $protocolVersion,
        public ControlOperation $operation,
        public ControlKind $kind,
        public string $id,
        public string $instanceId,
        public ?string $replyTo,
        #[\SensitiveParameter] private array $details,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        $invalid = ErrorCode::InvalidHandshake;
        $version = CompanionWire::version($data['protocol_version'] ?? null, $invalid);
        $base = ['protocol_version', 'operation', 'kind', 'id', 'instance_id'];
        foreach ($base as $key) {
            if (!isset($data[$key]) || !is_string($data[$key])) {
                throw new ProtocolException($invalid);
            }
        }
        $operation = ControlOperation::tryFrom($data['operation']);
        $kind = ControlKind::tryFrom($data['kind']);
        if ($operation === null || $kind === null || !Wire::token($data['id']) || !Wire::token($data['instance_id'])) {
            throw new ProtocolException($invalid);
        }
        $fields = $operation->fields($kind);
        $reply = $kind === ControlKind::Request ? [] : ['reply_to'];
        Wire::keys($data, [...$base, ...$reply, ...$fields], error: $invalid);
        $replyTo = $data['reply_to'] ?? null;
        if ($reply !== [] && (!Wire::token($replyTo) || $replyTo === $data['id'])) {
            throw new ProtocolException($invalid);
        }
        $details = [];
        foreach ($fields as $key) {
            $value = $data[$key];
            $valid = match ($key) {
                'secret', 'new_secret' => is_string($value) && preg_match('/\A[0-9a-f]{64}\z/D', $value) === 1,
                'pairing_code' => is_string($value) && preg_match('/\A[A-Za-z0-9_-]{8,128}\z/D', $value) === 1,
                'bot_id', 'user_id' => Wire::decimal($value),
                'pairing_id' => Wire::token($value),
                'issued_at', 'expires_at' => is_int($value) && $value >= 0,
                'error' => is_string($value)
                    && (ControlFailure::tryFrom($value)?->appliesTo($operation) ?? false),
                default => false,
            };
            if (!$valid) {
                throw new ProtocolException($invalid);
            }
            $details[$key] = $value;
        }
        if (isset($details['issued_at'])) {
            $issued = $details['issued_at'];
            if (
                $issued > PHP_INT_MAX - self::PAIRING_CODE_TTL_SECONDS
                || $details['expires_at'] !== $issued + self::PAIRING_CODE_TTL_SECONDS
            ) {
                throw new ProtocolException($invalid);
            }
        }
        return new self($version, $operation, $kind, $data['id'], $data['instance_id'], $replyTo, $details);
    }

    public static function fromJson(
        #[\SensitiveParameter] string $json,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        ?ProtocolVersion $negotiatedVersion = null,
    ): self {
        $message = self::fromArray(Json::decode($json, $maxBytes, ErrorCode::InvalidHandshake));
        if ($negotiatedVersion !== null && $message->protocolVersion !== $negotiatedVersion) {
            throw new ProtocolException(ErrorCode::IncompatibleProtocol);
        }
        return $message;
    }

    /** Public routing namespace only. The Client appends 10 fresh random bytes in lower-case hex. */
    public static function pairingPrefix(string $instanceId): string
    {
        if (!Wire::token($instanceId)) {
            throw new \InvalidArgumentException('Invalid instance identifier');
        }
        return substr(hash('sha256', $instanceId), 0, 32) . '_';
    }

    public function assertPairingScope(): void
    {
        $code = $this->details['pairing_code'] ?? null;
        if (
            $code !== null && (
                !str_starts_with($code, self::pairingPrefix($this->instanceId))
                || preg_match('/\A[0-9a-f]{32}_[0-9a-f]{20}\z/D', $code) !== 1
            )
        ) {
            throw new ProtocolException(ErrorCode::InvalidHandshake);
        }
        if (
            $this->operation === ControlOperation::PublishPairingCode
            && ($this->details['error'] ?? null) === ControlFailure::PairingConflict->value
        ) {
            throw new ProtocolException(ErrorCode::InvalidHandshake);
        }
    }

    /** Correlate metadata only; caller must bind both records to the same authenticated exchange. */
    public function assertReplyTo(#[\SensitiveParameter] self $request): void
    {
        if (
            $request->kind !== ControlKind::Request || $this->kind === ControlKind::Request
            || $this->replyTo !== $request->id || $this->operation !== $request->operation
            || $this->instanceId !== $request->instanceId || $this->protocolVersion !== $request->protocolVersion
        ) {
            throw new ProtocolException(ErrorCode::InvalidHandshake);
        }
        foreach (['pairing_id', 'bot_id', 'user_id'] as $key) {
            if (isset($this->details[$key]) && $this->details[$key] !== ($request->details[$key] ?? null)) {
                throw new ProtocolException(ErrorCode::InvalidHandshake);
            }
        }
    }

    /** Explicit wire export includes secrets. Never log, cache or persist this array. @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = [
            'protocol_version' => $this->protocolVersion->value,
            'operation' => $this->operation->value,
            'kind' => $this->kind->value,
            'id' => $this->id,
            'instance_id' => $this->instanceId,
        ];
        if ($this->replyTo !== null) {
            $data['reply_to'] = $this->replyTo;
        }
        return [...$data, ...$this->details];
    }

    public function toJson(int $maxBytes = self::DEFAULT_MAX_BYTES): string
    {
        return Json::encode($this->jsonSerialize(), $maxBytes);
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['operation' => $this->operation->value, 'kind' => $this->kind->value, 'details' => '[redacted]'];
    }

    /** Prevent accidental native persistence of credentials/codes. Use explicit JSON only for wire delivery. */
    public function __serialize(): array
    {
        throw new \LogicException('Control messages cannot be persisted');
    }

    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new \LogicException('Control messages cannot be restored');
    }
}
