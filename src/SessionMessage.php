<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Client-committed context carriage only; no session store or restoration of authority. */
final readonly class SessionMessage
{
    public const IDLE_TTL_SECONDS = 2592000;

    private function __construct(
        public ProtocolVersion $protocolVersion,
        public SessionKind $kind,
        public string $id,
        public string $instanceId,
        public string $botId,
        public string $userId,
        public string $sessionId,
        public ?string $replyTo,
        public ?string $revision,
        #[\SensitiveParameter] private ?string $context,
        public ?ErrorCode $error,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        $version = CompanionWire::version($data['protocol_version'] ?? null);
        $base = ['protocol_version', 'kind', 'id', 'instance_id', 'bot_id', 'user_id', 'session_id'];
        Wire::keys($data, $base, ['reply_to', 'revision', 'context', 'error']);
        $kind = is_string($data['kind']) ? SessionKind::tryFrom($data['kind']) : null;
        if ($kind === null) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        Wire::keys($data, [...$base, ...$kind->fields()]);
        foreach (['id', 'instance_id', 'session_id', 'reply_to', 'revision'] as $field) {
            if (array_key_exists($field, $data) && !Wire::token($data[$field])) {
                throw new ProtocolException(ErrorCode::InvalidEnvelope);
            }
        }
        if (
            !Wire::decimal($data['bot_id']) || !Wire::decimal($data['user_id'])
            || (isset($data['reply_to']) && $data['reply_to'] === $data['id'])
            || (array_key_exists('context', $data)
                && (!is_string($data['context']) || preg_match('//u', $data['context']) !== 1))
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        return new self(
            $version,
            $kind,
            $data['id'],
            $data['instance_id'],
            $data['bot_id'],
            $data['user_id'],
            $data['session_id'],
            $data['reply_to'] ?? null,
            $data['revision'] ?? null,
            $data['context'] ?? null,
            $kind === SessionKind::Failed ? CompanionWire::failure($data['error']) : null,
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

    /** Match a restore request or mutation and its revision; authentication/freshness remain application checks. */
    public function assertReplyTo(#[\SensitiveParameter] self|SessionReference $request): void
    {
        $matches = match ($this->kind) {
            SessionKind::Restored, SessionKind::Unavailable => $request->kind === SessionKind::RestoreRequest,
            SessionKind::Applied, SessionKind::Failed => $this->revision === $request->revision
                && in_array($request->kind, [SessionKind::Replace, SessionKind::Invalidate, SessionKind::Clear], true),
            default => false,
        };
        if (
            !$matches || $this->replyTo !== $request->id || $this->protocolVersion !== $request->protocolVersion
            || $this->instanceId !== $request->instanceId || $this->botId !== $request->botId
            || $this->userId !== $request->userId || $this->sessionId !== $request->sessionId
        ) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
    }

    public function context(): ?string
    {
        return $this->context;
    }

    public function reference(): SessionReference
    {
        return SessionReference::fromMessage($this);
    }

    /** Explicit wire export, not a logging/storage API. @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = [
            'protocol_version' => $this->protocolVersion->value,
            'kind' => $this->kind->value,
            'id' => $this->id,
            'instance_id' => $this->instanceId,
            'bot_id' => $this->botId,
            'user_id' => $this->userId,
            'session_id' => $this->sessionId,
        ];
        $optional = [
            'reply_to' => $this->replyTo, 'revision' => $this->revision,
            'context' => $this->context, 'error' => $this->error?->value,
        ];
        foreach ($optional as $key => $value) {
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
        return ['kind' => $this->kind->value, 'context' => '[redacted]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Session messages cannot be persisted');
    }

    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new \LogicException('Session messages cannot be restored');
    }
}
