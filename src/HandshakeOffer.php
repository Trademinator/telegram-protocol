<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Bootstrap offer; protocol versions only, never feature permissions. */
final readonly class HandshakeOffer implements \JsonSerializable
{
    use RejectsNativeRestore;

    /** @param list<string> $protocolVersions */
    private function __construct(public array $protocolVersions, public ?string $clientVersion)
    {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        $error = ErrorCode::InvalidHandshake;
        Wire::keys($data, ['protocol_versions'], ['client_version'], $error);
        $versions = $data['protocol_versions'];
        if (!is_array($versions) || !array_is_list($versions) || count($versions) < 1 || count($versions) > 32) {
            throw new ProtocolException($error);
        }
        foreach ($versions as $version) {
            if (!is_string($version) || preg_match('/\A[1-9][0-9]{0,8}\z/D', $version) !== 1) {
                throw new ProtocolException($error);
            }
        }
        if (
            count(array_unique($versions)) !== count($versions)
            || (array_key_exists('client_version', $data) && !Wire::text($data['client_version'], 128))
        ) {
            throw new ProtocolException($error);
        }
        return new self($versions, $data['client_version'] ?? null);
    }

    public static function fromJson(#[\SensitiveParameter] string $json, int $maxBytes = 4096): self
    {
        return self::fromArray(Json::decode($json, $maxBytes, ErrorCode::InvalidHandshake));
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = ['protocol_versions' => $this->protocolVersions];
        if ($this->clientVersion !== null) {
            $data['client_version'] = $this->clientVersion;
        }
        return $data;
    }

    public function toJson(): string
    {
        return Json::encode($this->jsonSerialize(), 4096);
    }
}
