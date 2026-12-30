<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** File transport decisions and references; no upload, authorization or cache implementation. */
final readonly class FileMessage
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
        public ?ErrorCode $error,
        #[\SensitiveParameter] private ?string $sha256,
        #[\SensitiveParameter] private ?string $uploadToken,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        $version = CompanionWire::version($data['protocol_version'] ?? null);
        $base = ['protocol_version', 'kind', 'id', 'instance_id', 'scope', 'metadata'];
        Wire::keys($data, $base, ['reply_to', 'file_id', 'reason', 'error', 'sha256', 'upload_token']);
        $kind = is_string($data['kind']) ? FileKind::tryFrom($data['kind']) : null;
        if ($kind === null) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $optional = match ($kind) {
            FileKind::Invalidate, FileKind::Invalidated => [],
            FileKind::UploadRequired => ['sha256', 'upload_token'],
            default => ['sha256'],
        };
        Wire::keys($data, [...$base, ...$kind->fields()], $optional);
        foreach ($optional as $field) {
            if (
                array_key_exists($field, $data)
                && (!is_string($data[$field]) || preg_match('/\A[0-9a-f]{64}\z/D', $data[$field]) !== 1)
            ) {
                throw new ProtocolException(ErrorCode::InvalidEnvelope);
            }
        }
        if ($kind === FileKind::UploadRequired && isset($data['upload_token']) !== isset($data['sha256'])) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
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
            || (!$metadata->cacheable
                && in_array($kind, [FileKind::Reuse, FileKind::Invalidate, FileKind::Invalidated], true))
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
            $kind === FileKind::Failed ? CompanionWire::failure($data['error']) : null,
            $data['sha256'] ?? null,
            $data['upload_token'] ?? null,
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
        $matches = match ($this->kind) {
            FileKind::UploadRequired, FileKind::Reuse => $request->kind === FileKind::Offer,
            FileKind::Uploaded => $request->kind === FileKind::UploadRequired,
            FileKind::Invalidated => $request->kind === FileKind::Invalidate,
            FileKind::Failed => in_array(
                $request->kind,
                [FileKind::Offer, FileKind::UploadRequired, FileKind::Invalidate],
                true,
            ),
            default => false,
        };
        if (
            !$matches || $this->replyTo !== $request->id || $this->sha256 !== $request->sha256
            || $this->instanceId !== $request->instanceId || $this->protocolVersion !== $request->protocolVersion
            || $this->scope->toWireArray() !== $request->scope->toWireArray()
            || $this->metadata->toWireArray() !== $request->metadata->toWireArray()
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
    }

    /** Live transfers require a digest. Failures inherit the original digest via assertReplyTo(). */
    public function assertTransferMetadata(): void
    {
        if (
            ($this->sha256 === null && in_array(
                $this->kind,
                [FileKind::Offer, FileKind::UploadRequired, FileKind::Reuse, FileKind::Uploaded],
                true,
            ))
            || ($this->kind === FileKind::UploadRequired && $this->uploadToken === null)
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
    }

    public function sha256(): ?string
    {
        return $this->sha256;
    }

    public function uploadToken(): ?string
    {
        return $this->uploadToken;
    }

    public function fileId(): ?string
    {
        return $this->fileId;
    }

    /** Sensitive wire export only. Never persist upload tokens. @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = [
            'protocol_version' => $this->protocolVersion->value,
            'kind' => $this->kind->value,
            'id' => $this->id,
            'instance_id' => $this->instanceId,
            'scope' => $this->scope->toWireArray(),
            'metadata' => $this->metadata->toWireArray(),
        ];
        $optional = [
            'reply_to' => $this->replyTo, 'file_id' => $this->fileId, 'reason' => $this->reason,
            'error' => $this->error?->value, 'sha256' => $this->sha256, 'upload_token' => $this->uploadToken,
        ];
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
