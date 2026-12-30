<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\ErrorCode;
use Trademinator\TelegramProtocol\Json;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\ProtocolVersion;
use Trademinator\TelegramProtocol\TelegramContext;

final class EnvelopeTest extends TestCase
{
    public static function fixtures(): iterable
    {
        foreach (glob(__DIR__ . '/Fixtures/v1/*.json') as $path) {
            yield basename($path) => [file_get_contents($path)];
        }
    }

    #[DataProvider('fixtures')]
    public function testGoldenV1FixturesRoundTrip(string $json): void
    {
        $envelope = Envelope::fromJson($json, negotiatedVersion: ProtocolVersion::V1);
        self::assertSame(json_decode($json, true), json_decode($envelope->toJson(), true));
        self::assertSame($envelope->jsonSerialize(), Envelope::fromJson($envelope->toJson())->jsonSerialize());
    }

    public static function invalidEnvelopes(): iterable
    {
        $base = self::request();
        foreach (['protocol_version', 'type', 'id', 'instance_id', 'priority', 'payload', 'telegram'] as $key) {
            $data = $base;
            unset($data[$key]);
            yield 'missing ' . $key => [$data, ErrorCode::InvalidEnvelope];
            $data[$key] = null;
            yield 'null ' . $key => [$data, ErrorCode::InvalidEnvelope];
        }
        foreach ([0, 1, 1.0, true, [], '01', '1.0', ' 1', ''] as $index => $version) {
            yield 'version ' . $index => [
                array_replace($base, ['protocol_version' => $version]), ErrorCode::InvalidEnvelope,
            ];
        }
        yield 'unsupported version' => [
            array_replace($base, ['protocol_version' => '2']), ErrorCode::UnsupportedProtocol,
        ];
        foreach (
            [
            ['type' => 'buy'], ['type' => true], ['priority' => 0], ['priority' => 'urgent'],
            ['id' => ''], ['id' => "bad\n"], ['id' => str_repeat('a', 129)], ['instance_id' => false],
            ['payload' => []], ['payload' => ['command' => 'fixture']], ['payload' => "\xff"],
            ['status' => 'queued'], ['retry_after' => 1], ['reply_to' => 'another'], ['error' => 'internal_error'],
            ['telegram' => []], ['telegram' => '123'], ['telegram' => ['bot_id' => '123']],
            ] as $index => $patch
        ) {
            yield 'invalid metadata ' . $index => [array_replace($base, $patch), ErrorCode::InvalidEnvelope];
        }
        $receipt = json_decode(file_get_contents(__DIR__ . '/Fixtures/v1/failed.json'), true);
        $invalidReceipts = [
            ['status' => 'queued'], ['status' => 'delivered'], ['error' => 'bad'],
            ['error' => null], ['reply_to' => 'receipt-1'],
        ];
        foreach ($invalidReceipts as $index => $patch) {
            yield 'invalid receipt ' . $index => [array_replace($receipt, $patch), ErrorCode::InvalidEnvelope];
        }
        unset($receipt['error']);
        yield 'failure needs error' => [$receipt, ErrorCode::InvalidEnvelope];
        $response = array_replace($base, ['type' => 'response']);
        yield 'response needs correlation' => [$response, ErrorCode::InvalidEnvelope];
        yield 'response cannot refer to itself' => [
            array_replace($response, ['reply_to' => $base['id']]), ErrorCode::InvalidEnvelope,
        ];
        yield 'ping cannot carry content' => [array_replace($base, ['type' => 'ping']), ErrorCode::InvalidEnvelope];
    }

    #[DataProvider('invalidEnvelopes')]
    public function testRejectsInvalidMetadata(array $data, ErrorCode $error): void
    {
        try {
            Envelope::fromArray($data);
            self::fail('Expected rejection');
        } catch (ProtocolException $exception) {
            self::assertSame($error, $exception->errorCode);
            self::assertSame($error->value, $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    public static function malformedJson(): iterable
    {
        foreach (
            [
            '', '[]', 'null', 'true', '1', '"string"', '{', '{"payload":"fixture",}',
            '{"a":1,"a":2}', '{"a":1,"\\u0061":2}',
            '{"telegram":{"bot_id":"1","bot_id":"2"}}',
            '{"nested":[{"a":1,"a":2}]}', '{"a":"invalid' . "\xff" . '"}',
            ] as $index => $json
        ) {
            yield (string) $index => [$json];
        }
    }

    #[DataProvider('malformedJson')]
    public function testRejectsMalformedAndAmbiguousJson(string $json): void
    {
        $this->expectException(ProtocolException::class);
        Json::decode($json);
    }

    public function testDuplicateDetectionDoesNotConfuseStringsOrSeparateObjects(): void
    {
        $json = '{"a":{"id":1},"b":{"id":2},"c":[{"id":3}],"payload":"{\\"id\\":1,\\"id\\":2}"}';
        self::assertSame('{"id":1,"id":2}', Json::decode($json)['payload']);
    }

    public function testPayloadIsOpaqueAndPreservedByteForByte(): void
    {
        $payload = "  {\"x\": 1.00, \"x\":2, \"large\":92233720368547758099}\n\0☃ 🚀 **fixture**";
        $envelope = Envelope::fromArray(array_replace(self::request(), ['payload' => $payload]));
        self::assertSame($payload, Envelope::fromJson($envelope->toJson())->payload());
        self::assertSame('[redacted]', $envelope->__debugInfo()['payload']);
        self::assertStringNotContainsString('92233720368547758099', print_r($envelope, true));
        $empty = Envelope::fromArray(array_replace(self::request(), ['payload' => '']));
        self::assertSame('', Envelope::fromJson($empty->toJson())->payload());
    }

    public function testEnvelopeSizeBoundaryAppliesOnBothDirections(): void
    {
        $envelope = Envelope::fromArray(self::request());
        $json = $envelope->toJson();
        self::assertSame($json, $envelope->toJson(strlen($json)));
        self::assertSame($json, Envelope::fromJson($json, strlen($json))->toJson());
        $calls = [
            fn () => $envelope->toJson(strlen($json) - 1),
            fn () => Envelope::fromJson($json, strlen($json) - 1),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Oversized input accepted');
            } catch (ProtocolException $error) {
                self::assertSame(ErrorCode::PayloadTooLarge, $error->errorCode);
            }
        }
    }

    public function testInvalidSizeConfigurationIsNotSilentlyIgnored(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Json::decode('{}', 0);
    }

    public function testExcessiveJsonDepthIsRejected(): void
    {
        $this->expectException(ProtocolException::class);
        Json::decode('{"a":' . str_repeat('[', 40) . '0' . str_repeat(']', 40) . '}');
    }

    public function testTelegramScopeAndLargeIdsSurviveWithoutNumericConversion(): void
    {
        $context = [
            'bot_id' => '4503599627370495', 'user_id' => '4503599627370494',
            'chat_id' => '-1001234567890', 'message_id' => '42', 'message_thread_id' => '7', 'update_id' => '0',
        ];
        $envelope = Envelope::fromArray(array_replace(self::request(), ['telegram' => $context]));
        self::assertSame($context, Envelope::fromJson($envelope->toJson())->telegram->jsonSerialize());
        self::assertNotSame(
            $context,
            TelegramContext::fromArray(array_replace($context, ['bot_id' => '1']))->jsonSerialize(),
        );
        self::assertNotSame(
            $context,
            TelegramContext::fromArray(array_replace($context, ['chat_id' => '-2']))->jsonSerialize(),
        );
    }

    public static function invalidContexts(): iterable
    {
        foreach (
            [
            ['bot_id' => '1', 'message_id' => '42'],
            ['bot_id' => '1', 'message_thread_id' => '7'],
            ['bot_id' => '1', 'chat_id' => '-1', 'inline_message_id' => 'opaque'],
            ['bot_id' => 1, 'user_id' => '2'],
            ['bot_id' => '01', 'user_id' => '2'],
            ['bot_id' => '1', 'user_id' => 2.0],
            ['bot_id' => '1', 'chat_id' => '-0'],
            ['bot_id' => '1', 'chat_id' => '0'],
            ['bot_id' => '1', 'chat_id' => '1e10'],
            ['bot_id' => '1', 'user_id' => '9223372036854775808'],
            ['bot_id' => '1', 'chat_id' => '-9223372036854775809'],
            ['bot_id' => '1', 'callback_query_id' => ''],
            ['bot_id' => '1', 'user_id' => '2', 'extra' => true],
            ] as $index => $context
        ) {
            yield (string) $index => [$context];
        }
    }

    #[DataProvider('invalidContexts')]
    public function testInvalidTelegramContextIsRejected(array $context): void
    {
        $this->expectException(ProtocolException::class);
        TelegramContext::fromArray($context);
    }

    public function testInlineAndBusinessReferencesAndZeroMessageIdArePreserved(): void
    {
        foreach (
            [
            [
                'bot_id' => '1', 'user_id' => '2',
                'inline_message_id' => 'inline-fixture', 'callback_query_id' => 'callback-fixture',
            ],
            ['bot_id' => '1', 'chat_id' => '-1', 'message_id' => '0', 'business_connection_id' => 'business-fixture'],
            ] as $context
        ) {
            self::assertSame($context, TelegramContext::fromArray($context)->jsonSerialize());
        }
    }

    public function testLargeOpaquePayloadAndEscapesRoundTrip(): void
    {
        $payload = str_repeat('fixture "\\" {} [] : ☃', 20000);
        $envelope = Envelope::fromArray(array_replace(self::request(), ['payload' => $payload]));
        self::assertSame($payload, Envelope::fromJson($envelope->toJson())->payload());
    }

    private static function request(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/Fixtures/v1/request.json'), true);
    }
}
