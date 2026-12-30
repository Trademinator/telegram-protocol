<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** File transport decisions and references; no upload, authorization or cache implementation. */
final readonly class FileMessage implements \JsonSerializable
{
    public const DEFAULT_MAX_BYTES = 16384;

    private function __construct(
        public ProtocolVersion $protocolVersion,
        public FileKind $kind,
        public string $id,
        public string $instanceId,
        public FileScope $scope,
        public FileMetadata $metadata,
        public ?string $replyTo,
        #[\SensitiveParameter] private ?string $fileId,
        public ?string $reason,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        $base = ['protocol_version', 'kind', 'id', 'instance_id', 'scope', 'metadata'];
        Wire::keys($data, $base, ['reply_to', 'file_id', 'reason']);
        $version = CompanionWire::version($data['protocol_version']);
        $kind = is_string($data['kind']) ? FileKind::tryFrom($data['kind']) : null;
        if ($kind === null) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        Wire::keys($data, [...$base, ...$kind->fields()]);
        if (!Wire::token($data['id']) || !Wire::token($data['instance_id'])) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $scope = FileScope::fromArray(CompanionWire::object($data['scope']));
        $metadata = FileMetadata::fromArray(CompanionWire::object($data['metadata']));
        $replyTo = $data['reply_to'] ?? null;
        if (array_key_exists('reply_to', $data) && (!Wire::token($replyTo) || $replyTo === $data['id'])) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $fileId = $data['file_id'] ?? null;
        if (
            (array_key_exists('file_id', $data) && !Wire::text($fileId, 4096))
            || (in_array($kind, [FileKind::Reuse, FileKind::Invalidate], true) && !$metadata->cacheable)
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $reason = $data['reason'] ?? null;
        if ($kind === FileKind::UploadRequired) {
            if (
                !in_array($reason, ['missing', 'expired', 'rejected', 'not_cacheable'], true)
                || (($reason === 'not_cacheable') !== !$metadata->cacheable)
            ) {
                throw new ProtocolException(ErrorCode::InvalidEnvelope);
            }
        }
        return new self(
            $version,
            $kind,
            $data['id'],
            $data['instance_id'],
            $scope,
            $metadata,
            $replyTo,
            $fileId,
            $reason,
        );
    }

    public static function fromJson(
        #[\SensitiveParameter] string $json,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        ?ProtocolVersion $negotiatedVersion = null,
    ): self {
        $message = self::fromArray(Json::decode($json, $maxBytes));
        if ($negotiatedVersion !== null && $message->protocolVersion !== $negotiatedVersion) {
            throw new ProtocolException(ErrorCode::IncompatibleProtocol);
        }
        return $message;
    }

    /** Match current outstanding metadata. Caller still enforces online authorization and expiry. */
    public function assertReplyTo(#[\SensitiveParameter] self $request): void
    {
        $expectedKind = match ($this->kind) {
            FileKind::UploadRequired, FileKind::Reuse => FileKind::Offer,
            FileKind::Uploaded => FileKind::UploadRequired,
            default => null,
        };
        if (
            $expectedKind === null || $request->kind !== $expectedKind || $this->replyTo !== $request->id
            || $this->instanceId !== $request->instanceId || $this->protocolVersion !== $request->protocolVersion
            || $this->scope->jsonSerialize() !== $request->scope->jsonSerialize()
            || $this->metadata->jsonSerialize() !== $request->metadata->jsonSerialize()
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
    }

    public function fileId(): ?string
    {
        return $this->fileId;
    }

    /** Explicit reference export; persist only permitted metadata. @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = [
            'protocol_version' => $this->protocolVersion->value,
            'kind' => $this->kind->value,
            'id' => $this->id,
            'instance_id' => $this->instanceId,
            'scope' => $this->scope->jsonSerialize(),
            'metadata' => $this->metadata->jsonSerialize(),
        ];
        $optional = ['reply_to' => $this->replyTo, 'file_id' => $this->fileId, 'reason' => $this->reason];
        foreach ($optional as $key => $value) {
            if ($value !== null) {
                $data[$key] = $value;
            }
        }
        return $data;
    }

    public function toJson(int $maxBytes = self::DEFAULT_MAX_BYTES): string
    {
        return Json::encode($this->jsonSerialize(), $maxBytes);
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['kind' => $this->kind->value, 'file_id' => '[redacted]', 'metadata' => '[redacted]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('File messages require explicit reference export');
    }

    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new \LogicException('File messages require explicit reference import');
    }
}
