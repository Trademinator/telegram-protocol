<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trademinator\TelegramProtocol\ErrorCode;
use Trademinator\TelegramProtocol\HandshakeOffer;
use Trademinator\TelegramProtocol\Negotiator;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\ProtocolVersion;

final class NegotiationTest extends TestCase
{
    public static function compatibleOffers(): iterable
    {
        yield 'v1 only' => [['protocol_versions' => ['1']]];
        yield 'future peer retaining v1' => [['protocol_versions' => ['2', '1']]];
        yield 'reverse preference' => [['protocol_versions' => ['1', '2']]];
        yield 'old software' => [['protocol_versions' => ['1'], 'client_version' => '0.0.1']];
        yield 'future software' => [['protocol_versions' => ['1'], 'client_version' => '9999.0.0']];
    }

    #[DataProvider('compatibleOffers')]
    public function testProtocolCompatibilityDoesNotDependOnSoftwareVersion(array $data): void
    {
        $offer = HandshakeOffer::fromArray($data);
        self::assertSame($data, HandshakeOffer::fromJson($offer->toJson())->jsonSerialize());
        $selected = Negotiator::select($offer);
        self::assertSame(ProtocolVersion::V1, $selected);
        self::assertSame('{"protocol_version":"1"}', Negotiator::selectionJson($selected));
        self::assertSame($selected, Negotiator::acceptSelection(Negotiator::selectionJson($selected), $offer));
    }

    public static function invalidOffers(): iterable
    {
        foreach (
            [
            [], ['protocol_version' => '1'], ['protocol_versions' => null], ['protocol_versions' => '1'],
            ['protocol_versions' => []], ['protocol_versions' => [1]], ['protocol_versions' => [true]],
            ['protocol_versions' => ['01']], ['protocol_versions' => ['1.0']], ['protocol_versions' => ['0']],
            ['protocol_versions' => ['1', '1']], ['protocol_versions' => ['key' => '1']],
            ['protocol_versions' => array_map('strval', range(1, 33))],
            ['protocol_versions' => ['1'], 'client_version' => null],
            ['protocol_versions' => ['1'], 'client_version' => ''],
            ['protocol_versions' => ['1'], 'capabilities' => ['trade']],
            ] as $index => $data
        ) {
            yield (string) $index => [$data];
        }
    }

    #[DataProvider('invalidOffers')]
    public function testMalformedOrFeatureNegotiationIsRejected(array $data): void
    {
        try {
            HandshakeOffer::fromArray($data);
            self::fail('Expected rejection');
        } catch (ProtocolException $error) {
            self::assertSame(ErrorCode::InvalidHandshake, $error->errorCode);
        }
    }

    public function testUnknownVersionCannotBeSelectedOrSilentlyDowngraded(): void
    {
        $this->expectException(ProtocolException::class);
        $this->expectExceptionMessage('incompatible_protocol');
        Negotiator::select(HandshakeOffer::fromArray(['protocol_versions' => ['2']]));
    }

    public static function invalidSelections(): iterable
    {
        $selections = [
            '{}', '{"protocol_version":1}', '{"protocol_version":"2"}',
            '{"protocol_version":"1","capabilities":[]}', '{"protocol_version":"1","protocol_version":"1"}',
        ];
        foreach ($selections as $json) {
            yield [$json];
        }
    }

    #[DataProvider('invalidSelections')]
    public function testInvalidSelectionsAreRejected(string $json): void
    {
        $this->expectException(ProtocolException::class);
        Negotiator::acceptSelection($json, HandshakeOffer::fromArray(['protocol_versions' => ['1']]));
    }

    public function testUnadvertisedSelectionIsRejected(): void
    {
        $this->expectException(ProtocolException::class);
        Negotiator::acceptSelection(
            '{"protocol_version":"1"}',
            HandshakeOffer::fromArray(['protocol_versions' => ['2']]),
        );
    }

    public function testUnimplementedLocalProtocolCannotBeAdvertisedAsSupported(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Negotiator::select(HandshakeOffer::fromArray(['protocol_versions' => ['2']]), ['2']);
    }

    public function testObjectCannotReplaceVersionList(): void
    {
        $this->expectException(ProtocolException::class);
        HandshakeOffer::fromJson('{"protocol_versions":{"0":"1"}}');
    }

    public function testEmptyLocalSupportIsAConfigurationError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Negotiator::select(HandshakeOffer::fromArray(['protocol_versions' => ['1']]), []);
    }
}
