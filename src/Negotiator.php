<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Pure negotiation. Applications authenticate and bind the selected version to a connection. */
final class Negotiator
{
    /** @param non-empty-list<ProtocolVersion> $supported Local preference order; explicit supported contracts only. */
    public static function select(HandshakeOffer $offer, array $supported = [ProtocolVersion::V1]): ProtocolVersion
    {
        if ($supported === [] || !array_is_list($supported)) {
            throw new \InvalidArgumentException('supported must be a non-empty list of ProtocolVersion');
        }
        foreach ($supported as $version) {
            if (!$version instanceof ProtocolVersion) {
                throw new \InvalidArgumentException('supported must contain ProtocolVersion values');
            }
        }
        foreach ($supported as $version) {
            if (in_array($version->value, $offer->protocolVersions, true)) {
                return $version;
            }
        }
        throw new ProtocolException(ErrorCode::IncompatibleProtocol);
    }

    public static function selectionJson(ProtocolVersion $version): string
    {
        return Json::encode(['protocol_version' => $version->value]);
    }

    public static function acceptSelection(#[\SensitiveParameter] string $json, HandshakeOffer $offer): ProtocolVersion
    {
        $data = Json::decode($json, 4096, ErrorCode::InvalidHandshake);
        Wire::keys($data, ['protocol_version'], error: ErrorCode::InvalidHandshake);
        $value = $data['protocol_version'];
        if (!is_string($value) || preg_match('/\A[1-9][0-9]{0,8}\z/D', $value) !== 1) {
            throw new ProtocolException(ErrorCode::InvalidHandshake);
        }
        $version = ProtocolVersion::tryFrom($value);
        if ($version === null || !in_array($value, $offer->protocolVersions, true)) {
            throw new ProtocolException(ErrorCode::IncompatibleProtocol);
        }
        return $version;
    }
}
