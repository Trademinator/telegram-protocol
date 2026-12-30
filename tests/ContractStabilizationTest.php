<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trademinator\TelegramProtocol\ControlMessage;
use Trademinator\TelegramProtocol\DeliveryMessage;
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\ErrorCode;
use Trademinator\TelegramProtocol\FileMessage;
use Trademinator\TelegramProtocol\HandshakeOffer;
use Trademinator\TelegramProtocol\Negotiator;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\ProtocolVersion;
use Trademinator\TelegramProtocol\SessionMessage;

final class ContractStabilizationTest extends TestCase
{
    private const PARSERS = [
        'envelope' => Envelope::class,
        'control' => ControlMessage::class,
        'delivery' => DeliveryMessage::class,
        'session' => SessionMessage::class,
        'file' => FileMessage::class,
    ];

    public static function goldenRecords(): iterable
    {
        $directories = ['v1', 'control-v1', 'delivery-v1', 'session-v1', 'file-v1'];
        foreach (array_combine($directories, self::PARSERS) as $directory => $class) {
            foreach (glob(__DIR__ . '/Fixtures/' . $directory . '/*.json') as $path) {
                yield $directory . '/' . basename($path) => [$class, file_get_contents($path)];
            }
        }
    }

    #[DataProvider('goldenRecords')]
    public function testAllHistoricalRecordsKeepTypesAndStableWireOutput(string $class, string $json): void
    {
        $record = $class::fromJson($json, negotiatedVersion: ProtocolVersion::V1);
        $canonical = $record->toJson();
        self::assertSame($canonical, $class::fromJson($canonical)->toJson());
        self::assertSame($canonical, $class::fromArray($record->jsonSerialize())->toJson());
        // JSON member order and escaping are not wire semantics. Values/types are.
        $reordered = array_reverse(json_decode($json, true, 32, JSON_THROW_ON_ERROR), true);
        $escaped = json_encode($reordered, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP);
        self::assertSame($canonical, $class::fromJson($escaped)->toJson());
        self::assertSame(
            $canonical,
            $class::fromJson($canonical, strlen($canonical))->toJson(strlen($canonical)),
        );
        foreach (
            [fn () => $class::fromJson($canonical, strlen($canonical) - 1),
            fn () => $record->toJson(strlen($canonical) - 1)] as $call
        ) {
            $this->assertProtocolError($call, ErrorCode::PayloadTooLarge);
        }
    }

    public static function malformedRecords(): iterable
    {
        $invalid = [
            'empty' => '', 'array' => '[]', 'null' => 'null', 'string' => '"record"',
            'trailing' => '{}{}', 'comma' => '{"x":1,}', 'nan' => '{"x":NaN}',
            'utf8' => "{\"x\":\"\xff\"}", 'surrogate' => '{"x":"\ud800"}',
            'bom' => "\xef\xbb\xbf{}", 'comment' => '{/* comment */}',
            'duplicate' => '{"protocol_version":"1","protocol_version":"1"}',
            'escaped duplicate' => '{"protocol_version":"1","protocol_versio\u006e":"1"}',
            'nested duplicate' => '{"x":{"a":1,"\u0061":2}}',
            'depth' => '{"x":' . str_repeat('[', 40) . '0' . str_repeat(']', 40) . '}',
        ];
        foreach ([...self::PARSERS, 'handshake' => HandshakeOffer::class] as $name => $class) {
            $error = in_array($name, ['control', 'handshake'], true)
                ? ErrorCode::InvalidHandshake : ErrorCode::InvalidEnvelope;
            foreach ($invalid as $label => $json) {
                yield $name . '/' . $label => [$class, $json, $error];
            }
        }
    }

    #[DataProvider('malformedRecords')]
    public function testMalformedInputHasOnlyTheDocumentedFailure(string $class, string $json, ErrorCode $error): void
    {
        $this->assertProtocolError(fn () => $class::fromJson($json), $error);
    }

    public static function transcripts(): iterable
    {
        foreach (glob(__DIR__ . '/Fixtures/integration-v1/*.json') as $path) {
            yield basename($path) => [json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR)];
        }
    }

    #[DataProvider('transcripts')]
    public function testCrossContractTranscriptAndWrongInstanceRejection(array $transcript): void
    {
        $offer = HandshakeOffer::fromJson('{"protocol_versions":["2","1"]}');
        $version = Negotiator::acceptSelection(Negotiator::selectionJson(Negotiator::select($offer)), $offer);
        self::assertSame(ProtocolVersion::V1, $version);
        $references = [];
        foreach ($transcript['steps'] as $step) {
            $class = self::PARSERS[$step['parser']];
            $message = $class::fromJson(json_encode($step['record'], JSON_THROW_ON_ERROR), negotiatedVersion: $version);
            self::assertSame('instance-integration', $message->instanceId);
            if ($message->replyTo !== null) {
                $request = $references[$step['parser'] . ':' . $message->replyTo];
                $message->assertReplyTo($request);
                $wrongInstance = $message->jsonSerialize();
                $wrongInstance['instance_id'] = 'instance-unrelated';
                $error = $class === ControlMessage::class ? ErrorCode::InvalidHandshake : ErrorCode::InvalidEnvelope;
                $this->assertProtocolError(fn () => $class::fromArray($wrongInstance)->assertReplyTo($request), $error);
            }
            // Exercise context/body disposal before replies arrive, without a queue or application state machine.
            $reference = method_exists($message, 'reference') ? $message->reference() : $message;
            $references[$step['parser'] . ':' . $message->id] = $reference;
            self::assertSame($message->toJson(), $class::fromJson($message->toJson())->toJson());
            unset($message);
        }
    }

    public function testLegacyEnvelopeCannotBeNativelyPersistedOrRestored(): void
    {
        $envelope = Envelope::fromJson(file_get_contents(__DIR__ . '/Fixtures/v1/request.json'));
        $calls = [
            fn () => serialize($envelope),
            fn () => unserialize('O:38:"Trademinator\\TelegramProtocol\\Envelope":0:{}'),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Native persistence accepted');
            } catch (\LogicException $exception) {
                self::assertStringNotContainsString($envelope->payload(), $exception->getMessage());
            }
        }
    }

    private function assertProtocolError(callable $call, ErrorCode $error): void
    {
        try {
            $call();
            self::fail('Malformed input accepted');
        } catch (ProtocolException $exception) {
            self::assertSame($error, $exception->errorCode);
            self::assertSame($error->value, $exception->getMessage());
        }
    }
}
