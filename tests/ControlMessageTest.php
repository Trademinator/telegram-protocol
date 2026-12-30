<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trademinator\TelegramProtocol\ControlFailure;
use Trademinator\TelegramProtocol\ControlKind;
use Trademinator\TelegramProtocol\ControlMessage;
use Trademinator\TelegramProtocol\ControlOperation;
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\ErrorCode;
use Trademinator\TelegramProtocol\HandshakeOffer;
use Trademinator\TelegramProtocol\Negotiator;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\ProtocolVersion;

final class ControlMessageTest extends TestCase
{
    public static function fixtures(): iterable
    {
        foreach (glob(__DIR__ . '/Fixtures/control-v1/*.json') as $path) {
            yield basename($path) => [file_get_contents($path)];
        }
    }

    #[DataProvider('fixtures')]
    public function testGoldenControlFixturesRoundTrip(string $json): void
    {
        $message = ControlMessage::fromJson($json, negotiatedVersion: ProtocolVersion::V1);
        self::assertEquals(json_decode($json, true), $message->jsonSerialize());
        self::assertSame($message->toJson(), ControlMessage::fromJson($message->toJson())->toJson());
        if ($message->kind !== ControlKind::Request) {
            $message->assertReplyTo(self::message($message->operation->value . '-request'));
        }
    }

    public function testEveryOperationAndFailureHasGoldenCoverage(): void
    {
        $operations = $failures = [];
        foreach (self::fixtures() as [$json]) {
            $data = json_decode($json, true);
            $operations[$data['operation']][$data['kind']] = true;
            if (isset($data['error'])) {
                $failures[$data['error']] = true;
            }
        }
        foreach (ControlOperation::cases() as $operation) {
            self::assertTrue($operations[$operation->value]['request']);
            self::assertTrue($operations[$operation->value]['success']);
        }
        foreach (ControlFailure::cases() as $failure) {
            self::assertArrayHasKey($failure->value, $failures);
        }
    }

    public function testRegistrationAuthenticationPairingAndRevocationExchange(): void
    {
        // Simulate wire exchanges only. These fixtures do not authenticate a real peer.
        foreach (
            [
            'register', 'authenticate', 'publish_pairing_code', 'request_pairing',
            'approve_pairing', 'rotate_credentials', 'revoke_pairing', 'revoke_instance',
            ] as $operation
        ) {
            $request = self::message($operation . '-request');
            $reply = self::message($operation . '-success');
            $reply->assertReplyTo($request);
            self::assertSame(ControlKind::Success, $reply->kind);
            self::assertArrayNotHasKey('secret', $reply->jsonSerialize());
            self::assertArrayNotHasKey('new_secret', $reply->jsonSerialize());
            self::assertArrayNotHasKey('pairing_code', $reply->jsonSerialize());
        }
        self::assertSame(
            self::fixture('register-request')['secret'],
            self::fixture('authenticate-request')['secret'],
        );
        $rotatedAuth = self::fixture('authenticate-request');
        $rotatedAuth['secret'] = self::fixture('rotate_credentials-request')['new_secret'];
        self::assertNotSame(self::fixture('authenticate-request')['secret'], $rotatedAuth['secret']);
        self::message('authenticate-success')->assertReplyTo(ControlMessage::fromArray($rotatedAuth));
        // Application enforces the old credential's invalidation; no secret comparison in DTOs.
        $offer = HandshakeOffer::fromJson('{"protocol_versions":["2","1"]}');
        $version = Negotiator::acceptSelection(Negotiator::selectionJson(Negotiator::select($offer)), $offer);
        self::assertSame(ProtocolVersion::V1, $version);
        self::assertSame('fixture_CODE', self::fixture('request_pairing-request')['pairing_code']);
        self::assertSame(
            self::fixture('request_pairing-request')['pairing_id'],
            self::fixture('approve_pairing-request')['pairing_id'],
        );
        self::message('deny_pairing-success')->assertReplyTo(self::message('deny_pairing-request'));
        self::message('authentication-failure')->assertReplyTo(self::message('authenticate-request'));
        self::message('duplicate-connection')->assertReplyTo(self::message('authenticate-request'));
        self::message('invalid-pairing-code')->assertReplyTo(self::message('request_pairing-request'));
    }

    public static function invalidRecords(): iterable
    {
        foreach (self::fixtures() as $name => [$json]) {
            $base = json_decode($json, true);
            foreach (array_keys($base) as $key) {
                $data = $base;
                unset($data[$key]);
                yield $name . ' missing ' . $key => [$data];
                $data[$key] = null;
                yield $name . ' null ' . $key => [$data];
            }
            foreach (['permissions', 'payload', 'session_id', 'retry_after', 'status', 'client_version'] as $key) {
                yield $name . ' unexpected ' . $key => [array_replace($base, [$key => 'fixture'])];
            }
        }
        $base = self::fixture('authenticate-request');
        foreach ([1, 1.0, false, [], '', '01', '1.0', ' 1'] as $i => $version) {
            yield 'version ' . $i => [array_replace($base, ['protocol_version' => $version])];
        }
        foreach (
            [null, 1, [], '', str_repeat('a', 63), str_repeat('b', 65), str_repeat('G', 64),
            str_repeat('A', 64), str_repeat('0', 64) . "\n"] as $i => $secret
        ) {
            yield 'secret ' . $i => [array_replace($base, ['secret' => $secret])];
        }
        foreach (
            [['id' => ''], ['id' => "fixture\n"], ['instance_id' => str_repeat('a', 129)],
            ['operation' => 'buy'], ['kind' => 'queued'], ['reply_to' => 'other'],
            ['new_secret' => str_repeat('0', 64)],
            ] as $i => $patch
        ) {
            yield 'base field ' . $i => [array_replace($base, $patch)];
        }
        $pair = self::fixture('publish_pairing_code-request');
        foreach (
            [['pairing_code' => 'short'], ['pairing_code' => str_repeat('a', 129)],
            ['pairing_code' => "fixture\n"], ['pairing_code' => '☃☃☃☃'], ['pairing_code' => 12345678],
            ['issued_at' => '1800000000'], ['expires_at' => 1800000600.0], ['issued_at' => -1],
            ['expires_at' => 1800000599], ['expires_at' => 1800000601], ['expires_at' => 0],
            ['issued_at' => PHP_INT_MAX, 'expires_at' => PHP_INT_MAX],
            ['bot_id' => 123], ['bot_id' => '01'], ['bot_id' => '-1'], ['bot_id' => '9223372036854775808'],
            ] as $i => $patch
        ) {
            yield 'pairing code ' . $i => [array_replace($pair, $patch)];
        }
        $pair = self::fixture('request_pairing-request');
        foreach (
            [['user_id' => 123], ['user_id' => '0'], ['user_id' => '1e3'], ['pairing_id' => 'bad space'],
            ['chat_id' => '-123'], ['session_id' => 'fixture'],
            ] as $i => $patch
        ) {
            yield 'pairing identity ' . $i => [array_replace($pair, $patch)];
        }
        $success = self::fixture('authenticate-success');
        foreach (
            [['reply_to' => $success['id']], ['reply_to' => true], ['secret' => str_repeat('0', 64)],
            ['error' => 'unauthenticated'],
            ] as $i => $patch
        ) {
            yield 'success ' . $i => [array_replace($success, $patch)];
        }
        $failure = self::fixture('authentication-failure');
        $errors = ['permission_denied', 'queued', 'registration_conflict', 'invalid_pairing_code', 'pairing_conflict'];
        foreach ($errors as $error) {
            yield 'failure ' . $error => [array_replace($failure, ['error' => $error])];
        }
        yield 'conflict on wrong operation' => [array_replace($failure, [
            'operation' => 'rotate_credentials', 'error' => 'connection_conflict',
        ])];
    }

    #[DataProvider('invalidRecords')]
    public function testRejectsMalformedControlRecords(array $data): void
    {
        try {
            ControlMessage::fromArray($data);
            self::fail('Expected rejection');
        } catch (ProtocolException $exception) {
            self::assertSame(ErrorCode::InvalidHandshake, $exception->errorCode);
            self::assertSame('invalid_handshake', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    public function testUnknownVersionDoesNotDowngrade(): void
    {
        try {
            ControlMessage::fromArray(array_replace(self::fixture('register-request'), ['protocol_version' => '2']));
            self::fail('Unknown version accepted');
        } catch (ProtocolException $exception) {
            self::assertSame(ErrorCode::UnsupportedProtocol, $exception->errorCode);
        }
    }

    public function testCorrelationRejectsWrongRequestInstanceOperationAndPairingIdentity(): void
    {
        $base = self::fixture('approve_pairing-success');
        foreach (
            [['reply_to' => 'other'], ['instance_id' => 'other'], ['operation' => 'deny_pairing'],
            ['pairing_id' => 'other'], ['bot_id' => '2'], ['user_id' => '3'],
            ] as $patch
        ) {
            $this->assertInvalid(fn () => ControlMessage::fromArray(array_replace($base, $patch))
                ->assertReplyTo(self::message('approve_pairing-request')));
        }
        $this->assertInvalid(fn () => self::message('approve_pairing-request')
            ->assertReplyTo(self::message('approve_pairing-request')));
        $this->assertInvalid(fn () => self::message('approve_pairing-success')
            ->assertReplyTo(self::message('approve_pairing-success')));
    }

    public function testJsonBoundariesDuplicateKeysAndWrongRoots(): void
    {
        foreach (
            ['', '[]', 'null', '{}', '{', '{"a":1,"a":2}', '{"a":1,"\\u0061":2}',
            '{"nested":{"a":1,"a":2}}', '{"a":"' . "\xff" . '"}',
            '{"a":' . str_repeat('[', 40) . '0' . str_repeat(']', 40) . '}',
            ] as $json
        ) {
            $this->assertInvalid(fn () => ControlMessage::fromJson($json));
        }
        $json = self::message('register-request')->toJson();
        $duplicate = substr($json, 0, -1) . ',"\\u0073ecret":"' . str_repeat('0', 64) . '"}';
        $this->assertInvalid(fn () => ControlMessage::fromJson($duplicate));
        $message = ControlMessage::fromJson($json, strlen($json));
        self::assertSame($json, $message->toJson(strlen($json)));
        foreach (
            [fn () => ControlMessage::fromJson($json, strlen($json) - 1),
            fn () => $message->toJson(strlen($json) - 1),
            fn () => ControlMessage::fromJson(str_repeat(' ', 4096) . $json),
            ] as $call
        ) {
            try {
                $call();
                self::fail('Oversized control message accepted');
            } catch (ProtocolException $exception) {
                self::assertSame(ErrorCode::PayloadTooLarge, $exception->errorCode);
            }
        }
    }

    public function testDebugAndExceptionsDoNotDiscloseSecretsOrCodes(): void
    {
        foreach (
            ['register-request' => 'secret', 'rotate_credentials-request' => 'new_secret',
            'publish_pairing_code-request' => 'pairing_code',
            ] as $fixture => $field
        ) {
            $message = self::message($fixture);
            $sensitive = self::fixture($fixture)[$field];
            self::assertStringNotContainsString($sensitive, print_r($message, true));
            self::assertStringNotContainsString($sensitive, json_encode($message->__debugInfo()));
            self::assertStringContainsString($sensitive, $message->toJson());
            $bad = self::fixture($fixture);
            $bad['unexpected'] = $sensitive;
            try {
                ControlMessage::fromJson(json_encode($bad));
                self::fail('Malformed message accepted');
            } catch (ProtocolException $exception) {
                self::assertStringNotContainsString($sensitive, $exception->getMessage());
                self::assertStringNotContainsString($sensitive, $exception->getTraceAsString());
                self::assertNull($exception->getPrevious());
            }
        }
    }

    public function testNativeSerializationIsBlocked(): void
    {
        $this->expectException(\LogicException::class);
        serialize(self::message('register-request'));
    }

    public function testNativeRestorationIsBlocked(): void
    {
        $this->expectException(\LogicException::class);
        self::message('register-request')->__unserialize([]);
    }

    public function testPairingTtlValidationHasNoClockOrStateSideEffects(): void
    {
        $data = self::fixture('publish_pairing_code-request');
        $data['issued_at'] = 0;
        $data['expires_at'] = 600;
        self::assertSame(600, ControlMessage::fromArray($data)->jsonSerialize()['expires_at']);
        // Repeated parsing is permitted; expiry and single use require application state.
        self::assertSame(ControlMessage::fromArray($data)->toJson(), ControlMessage::fromArray($data)->toJson());
        $data['issued_at'] = PHP_INT_MAX - 600;
        $data['expires_at'] = PHP_INT_MAX;
        self::assertSame(PHP_INT_MAX, ControlMessage::fromArray($data)->jsonSerialize()['expires_at']);
    }

    public function testP1EnvelopeAndControlFormatsRemainDistinct(): void
    {
        $this->assertInvalid(fn () => ControlMessage::fromJson(
            file_get_contents(__DIR__ . '/Fixtures/v1/request.json'),
        ));
        $this->expectException(ProtocolException::class);
        Envelope::fromJson(self::message('register-request')->toJson());
    }

    private function assertInvalid(callable $call): void
    {
        try {
            $call();
            self::fail('Expected rejection');
        } catch (ProtocolException $exception) {
            self::assertSame(ErrorCode::InvalidHandshake, $exception->errorCode);
        }
    }

    private static function message(string $name): ControlMessage
    {
        return ControlMessage::fromJson(file_get_contents(__DIR__ . '/Fixtures/control-v1/' . $name . '.json'));
    }

    private static function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__ . '/Fixtures/control-v1/' . $name . '.json'), true);
    }
}
