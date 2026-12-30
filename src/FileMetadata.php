<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Reference metadata only, never bytes, paths, URLs, captions or cached text. */
final readonly class FileMetadata implements \JsonSerializable
{
    use RejectsNativeRestore;

    private function __construct(
        public string $format,
        public string $contentType,
        public string $contentLength,
        public string $etag,
        public bool $cacheable,
        public ?int $expiresAt,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        Wire::keys($data, ['format', 'content_type', 'content_length', 'etag', 'cacheable', 'expires_at']);
        if (
            !Wire::token($data['format']) || !Wire::text($data['content_type'], 255)
            || preg_match('~\A[a-zA-Z0-9!#$&^_.+-]+/[a-zA-Z0-9!#$&^_.+-]+\z~D', $data['content_type']) !== 1
            || !Wire::decimal($data['content_length'], zero: true) || !Wire::text($data['etag'], 512)
            || !is_bool($data['cacheable'])
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        if (
            ($data['cacheable'] && (!is_int($data['expires_at']) || $data['expires_at'] < 1))
            || (!$data['cacheable'] && $data['expires_at'] !== null)
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        return new self(
            $data['format'],
            $data['content_type'],
            $data['content_length'],
            $data['etag'],
            $data['cacheable'],
            $data['expires_at'],
        );
    }

    /** Pure time/eligibility predicate, not permission to reuse or a freshness assertion. */
    public function isCacheEligibleAt(int $now): bool
    {
        if ($now < 0) {
            throw new \InvalidArgumentException('now must be non-negative');
        }
        return $this->cacheable && $now < $this->expiresAt;
    }

    /** @return array<string, string|bool|int|null> */
    public function toWireArray(): array
    {
        return [
            'format' => $this->format,
            'content_type' => $this->contentType,
            'content_length' => $this->contentLength,
            'etag' => $this->etag,
            'cacheable' => $this->cacheable,
            'expires_at' => $this->expiresAt,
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
        return ['metadata' => '[redacted]'];
    }
}
