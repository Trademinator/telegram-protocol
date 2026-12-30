<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trademinator\TelegramProtocol\ControlMessage;
use Trademinator\TelegramProtocol\DeliveryKind;
use Trademinator\TelegramProtocol\DeliveryMessage;
use Trademinator\TelegramProtocol\DeliveryStatus;
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\ErrorCode;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\ProtocolVersion;

final class DeliveryMessageTest extends TestCase
{
    public static function fixtures(): iterable
    {
        foreach (glob(__DIR__ . '/Fixtures/delivery-v1/*.json') as $path) {
            yield basename($path) => [file_get_contents($path)];
        }
    }

    #[DataProvider('fixtures')]
    public function testGoldenFixturesRoundTrip(string $json): void
    {
        $message = DeliveryMessage::fromJson($json, negotiatedVersion: ProtocolVersion::V1);
        self::assertEquals(json_decode($json, true), $message->jsonSerialize());
        self::assertSame($message->toJson(), DeliveryMessage::fromJson($message->toJson())->toJson());
        if ($message->replyTo !== null) {
            $message->assertReplyTo(self::message('request')->reference());
        }
    }

    public function testAllKindsAndTransportOutcomesAreRepresented(): void
    {
        $kinds = $errors = [];
        foreach (self::fixtures() as [$json]) {
            $record = DeliveryMessage::fromJson($json);
            $kinds[] = $record->kind;
            $errors[] = $record->error;
        }
        foreach (DeliveryKind::cases() as $kind) {
            self::assertContains($kind, $kinds);
        }
        foreach (
            [ErrorCode::ClientUnavailable, ErrorCode::DeliveryFailed, ErrorCode::DeliveryTimeout,
            ErrorCode::RateLimited, ErrorCode::Unauthenticated, ErrorCode::InternalError, ErrorCode::PayloadTooLarge,
            ] as $error
        ) {
            self::assertContains($error, $errors);
        }
    }

    public function testDeliveryProgressTimeoutAndLateResponseSequence(): void
    {
        $request = self::message('request');
        $reference = $request->reference();
        unset($request);
        foreach (['delivered', 'progress', 'delivery_timeout', 'late_response', 'delete_original'] as $name) {
            self::message($name)->assertReplyTo($reference);
        }
        self::assertSame(DeliveryStatus::Delivered, self::message('delivered')->status);
        self::assertNull(self::message('delivered')->payload());
        self::assertTrue(self::message('delivery_timeout')->hasUncertainOutcome());
        self::assertFalse(self::message('client_unavailable')->hasUncertainOutcome());
        self::assertFalse(self::message('response')->hasUncertainOutcome());
        self::assertSame(30, self::message('rate_limited')->retryAfterSeconds);
        self::assertNull(self::message('notification')->replyTo);
        self::assertStringNotContainsString('Synthetic opaque input', serialize($reference));
        self::assertSame(
            ['protocolVersion', 'kind', 'id', 'instanceId', 'telegram'],
            array_keys(get_object_vars($reference)),
        );
    }

    public static function invalidRecords(): iterable
    {
        foreach (self::fixtures() as $name => [$json]) {
            $base = json_decode($json, true);
            foreach (array_keys($base) as $key) {
                if ($key !== 'retry_after_seconds') {
                    $data = $base;
                    unset($data[$key]);
                    yield $name . ' missing ' . $key => [$data];
                }
                yield $name . ' null ' . $key => [array_replace($base, [$key => null])];
            }
            foreach (['type', 'operation', 'permissions', 'session_id', 'queued', 'retry', 'instance_name'] as $key) {
                yield $name . ' unexpected ' . $key => [array_replace($base, [$key => 'fixture'])];
            }
        }
        foreach (
            [['kind' => 'queued'], ['kind' => 'retrying'], ['kind' => 'buy'], ['kind' => 1],
            ['priority' => 'urgent'], ['id' => ''], ['id' => str_repeat('a', 129)], ['id' => "fixture\n"],
            ['instance_id' => false], ['payload' => []], ['payload' => "\xff"], ['payload' => 1],
            ['telegram' => []], ['telegram' => 'fixture'], ['telegram' => ['bot_id' => '123']],
            ['reply_to' => 'other'], ['status' => 'delivered'], ['retry_after_seconds' => 1],
            ] as $i => $patch
        ) {
            yield 'request ' . $i => [array_replace(self::fixture('request'), $patch)];
        }
        foreach ([1, 1.0, false, [], '', '01', '1.0', ' 1'] as $i => $version) {
            yield 'version ' . $i => [array_replace(self::fixture('request'), ['protocol_version' => $version])];
        }
        foreach (['queued', 'pending', 'accepted', 'retrying', 'executed', 1] as $i => $status) {
            yield 'status ' . $i => [array_replace(self::fixture('delivered'), ['status' => $status])];
        }
        foreach (['permission_denied', 'invalid_handshake', 'connection_conflict', 'invalid_envelope', 1] as $error) {
            yield 'error ' . $error => [array_replace(self::fixture('delivery_failed'), ['error' => $error])];
        }
        foreach ([0, -1, '30', 30.0, true, []] as $i => $seconds) {
            yield 'retry ' . $i => [array_replace(self::fixture('rate_limited'), ['retry_after_seconds' => $seconds])];
        }
        foreach (['delivered', 'delivery_timeout', 'notification', 'progress'] as $name) {
            yield 'retry on ' . $name => [array_replace(self::fixture($name), ['retry_after_seconds' => 1])];
        }
        yield 'success with error' => [array_replace(self::fixture('delivered'), ['error' => 'delivery_failed'])];
        yield 'receipt with body' => [array_replace(self::fixture('delivered'), ['payload' => 'fixture'])];
        yield 'receipt with route' => [array_replace(self::fixture('delivered'), ['telegram' => ['bot_id' => '1']])];
        yield 'deletion with body' => [array_replace(self::fixture('delete_original'), ['payload' => 'fixture'])];
        yield 'notification with reply' => [array_replace(self::fixture('notification'), ['reply_to' => 'request-1'])];
        foreach (['response', 'progress', 'late_response', 'delete_original', 'delivered'] as $name) {
            $data = self::fixture($name);
            yield 'self reply ' . $name => [array_replace($data, ['reply_to' => $data['id']])];
        }
        foreach (
            [
            ['bot_id' => '1', 'chat_id' => '-2', 'message_id' => '0'],
            ['bot_id' => '1', 'chat_id' => '-2'],
            ['bot_id' => '1', 'inline_message_id' => 'fixture'],
            ['bot_id' => '1', 'message_id' => '42'],
            ['bot_id' => 1, 'chat_id' => '-2', 'message_id' => '42'],
            ['bot_id' => '1', 'chat_id' => '-2', 'message_id' => '042'],
            ] as $i => $context
        ) {
            yield 'deletion target ' . $i => [
                array_replace(self::fixture('delete_original'), ['telegram' => $context]),
            ];
        }
    }

    #[DataProvider('invalidRecords')]
    public function testRejectsInvalidRecords(array $data): void
    {
        $this->assertInvalid(fn () => DeliveryMessage::fromArray($data));
    }

    public function testCorrelationRejectsCrossInstanceCrossRouteAndUnrelatedReplies(): void
    {
        foreach (['response', 'progress', 'late_response', 'delete_original', 'delivered'] as $name) {
            foreach (['instance_id' => 'instance-beta', 'reply_to' => 'other-request'] as $key => $value) {
                $this->assertInvalid(fn () => DeliveryMessage::fromArray(
                    array_replace(self::fixture($name), [$key => $value]),
                )->assertReplyTo(self::message('request')->reference()));
            }
        }
        foreach (['response', 'progress', 'late_response', 'delete_original'] as $name) {
            foreach (self::fixture('request')['telegram'] as $key => $value) {
                $data = self::fixture($name);
                $data['telegram'][$key] = $key === 'business_connection_id' ? 'other' : '9';
                $this->assertInvalid(fn () => DeliveryMessage::fromArray($data)
                    ->assertReplyTo(self::message('request')));
                unset($data['telegram'][$key]);
                if (!in_array($key, ['bot_id', 'chat_id', 'message_id'], true)) {
                    $this->assertInvalid(fn () => DeliveryMessage::fromArray($data)
                        ->assertReplyTo(self::message('request')));
                }
            }
        }
        // JSON object field order is immaterial; values and optional context must match exactly.
        $data = self::fixture('response');
        $data['telegram'] = array_reverse($data['telegram'], true);
        DeliveryMessage::fromArray($data)->assertReplyTo(self::message('request'));
        self::assertTrue(true);
    }

    public function testReplyKindMatrixAndNoAcknowledgementLoops(): void
    {
        $fixtures = [
            'request', 'response', 'progress', 'late_response', 'delete_original', 'delivered', 'notification',
        ];
        foreach ($fixtures as $originalName) {
            $original = self::message($originalName);
            foreach ($fixtures as $replyName) {
                $data = self::fixture($replyName);
                $data['id'] = 'matrix-reply';
                if (isset($data['reply_to'])) {
                    $data['reply_to'] = $original->id;
                }
                $reply = DeliveryMessage::fromArray($data);
                $valid = $reply->kind === DeliveryKind::Receipt
                    ? !in_array($original->kind, [DeliveryKind::Receipt, DeliveryKind::Notification], true)
                    : $original->kind === DeliveryKind::Request && in_array($reply->kind, [
                        DeliveryKind::Response, DeliveryKind::Progress,
                        DeliveryKind::LateResponse, DeliveryKind::DeleteOriginal,
                    ], true);
                if ($valid) {
                    $reply->assertReplyTo($original->reference());
                    self::assertTrue(true);
                } else {
                    $this->assertInvalid(fn () => $reply->assertReplyTo($original->reference()));
                }
            }
        }
    }

    public function testOpaquePayloadPrivacyAndNativePersistenceProtection(): void
    {
        $payload = "  {\"x\":1.00,\"x\":2}\n\0Synthetic secret fixture ☃";
        foreach (['request', 'response', 'progress', 'late_response', 'notification'] as $name) {
            $data = array_replace(self::fixture($name), ['payload' => $payload]);
            $message = DeliveryMessage::fromArray($data);
            self::assertSame($payload, DeliveryMessage::fromJson($message->toJson())->payload());
            self::assertStringNotContainsString('Synthetic secret fixture', print_r($message, true));
            self::assertStringNotContainsString('Synthetic secret fixture', serialize($message->reference()));
            self::assertSame('', DeliveryMessage::fromArray(array_replace($data, ['payload' => '']))->payload());
            foreach ([fn () => serialize($message), fn () => $message->__unserialize([])] as $call) {
                try {
                    $call();
                    self::fail('Native persistence allowed');
                } catch (\LogicException $error) {
                    self::assertStringNotContainsString($payload, $error->getMessage());
                }
            }
            $this->assertInvalid(fn () => DeliveryMessage::fromArray($data + ['unexpected' => $payload]));
        }
    }

    public function testMalformedJsonAndSizeLimits(): void
    {
        foreach (
            ['', '[]', 'null', '{}', '{', '{"a":1,"a":2}', '{"a":1,"\\u0061":2}',
            '{"telegram":{"bot_id":"1","bot_id":"2"}}', '{"a":"' . "\xff" . '"}',
            '{"a":' . str_repeat('[', 40) . '0' . str_repeat(']', 40) . '}',
            ] as $json
        ) {
            $this->assertInvalid(fn () => DeliveryMessage::fromJson($json));
        }
        $json = self::message('request')->toJson();
        $this->assertInvalid(fn () => DeliveryMessage::fromJson(substr($json, 0, -1) . ',"k\\u0069nd":"request"}'));
        $message = DeliveryMessage::fromJson($json, strlen($json));
        self::assertSame($json, $message->toJson(strlen($json)));
        foreach (
            [fn () => DeliveryMessage::fromJson($json, strlen($json) - 1),
            fn () => $message->toJson(strlen($json) - 1),
            ] as $call
        ) {
            $this->assertInvalid($call, ErrorCode::PayloadTooLarge);
        }
        $this->expectException(\InvalidArgumentException::class);
        $message->toJson(0);
    }

    public function testNativeIdentifiersAndInlineMessagesRemainSupported(): void
    {
        foreach (
            [
            ['bot_id' => '9223372036854775807', 'chat_id' => '-9223372036854775808', 'message_id' => '0'],
            ['bot_id' => '1', 'user_id' => '2', 'inline_message_id' => 'inline', 'callback_query_id' => 'callback'],
            ] as $context
        ) {
            $request = DeliveryMessage::fromArray(
                array_replace(self::fixture('request'), ['telegram' => $context]),
            );
            $reply = DeliveryMessage::fromArray(
                array_replace(self::fixture('response'), ['telegram' => $context]),
            );
            $reply->assertReplyTo($request);
            self::assertSame($context, DeliveryMessage::fromJson($request->toJson())->telegram->jsonSerialize());
        }
        $data = self::fixture('rate_limited');
        unset($data['retry_after_seconds']);
        self::assertNull(DeliveryMessage::fromArray($data)->retryAfterSeconds);
        $data['retry_after_seconds'] = PHP_INT_MAX;
        self::assertSame(PHP_INT_MAX, DeliveryMessage::fromArray($data)->retryAfterSeconds);
    }

    public function testP1P2AndP3FormatsRemainDistinctAndUnknownVersionsFail(): void
    {
        $this->assertInvalid(fn () => DeliveryMessage::fromArray(
            array_replace(self::fixture('request'), ['protocol_version' => '2']),
        ), ErrorCode::UnsupportedProtocol);
        $this->assertInvalid(fn () => DeliveryMessage::fromJson(
            file_get_contents(__DIR__ . '/Fixtures/v1/request.json'),
        ));
        $this->assertInvalid(fn () => DeliveryMessage::fromJson(
            file_get_contents(__DIR__ . '/Fixtures/control-v1/authenticate-request.json'),
        ));
        foreach (self::fixtures() as [$json]) {
            $this->assertInvalid(fn () => Envelope::fromJson($json));
            $this->assertInvalid(fn () => ControlMessage::fromJson($json), ErrorCode::InvalidHandshake);
        }
    }

    private function assertInvalid(callable $call, ErrorCode $expected = ErrorCode::InvalidEnvelope): void
    {
        try {
            $call();
            self::fail('Expected rejection');
        } catch (ProtocolException $exception) {
            self::assertSame($expected, $exception->errorCode);
            self::assertSame($expected->value, $exception->getMessage());
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('Synthetic secret fixture', $exception->getTraceAsString());
        }
    }

    private static function message(string $name): DeliveryMessage
    {
        return DeliveryMessage::fromArray(self::fixture($name));
    }

    private static function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__ . '/Fixtures/delivery-v1/' . $name . '.json'), true);
    }
}
