<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trademinator\TelegramProtocol\ControlMessage;
use Trademinator\TelegramProtocol\Decoder;
use Trademinator\TelegramProtocol\DeliveryMessage;
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\ErrorCode;
use Trademinator\TelegramProtocol\FileMessage;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\ProtocolVersion;
use Trademinator\TelegramProtocol\Sender;
use Trademinator\TelegramProtocol\SessionMessage;

final class DecoderTest extends TestCase
{
    public static function directions(): iterable
    {
        $routes = [
            [Envelope::class, 'v1', Sender::Proxy, ['ping']],
            [Envelope::class, 'v1', Sender::Client, ['pong']],
            [ControlMessage::class, 'control-v1', Sender::Client, [
                'publish_pairing_code-request', 'request_pairing-success', 'invalid-pairing-code',
                'approve_pairing-request', 'deny_pairing-request', 'revoke_pairing-request',
            ]],
            [ControlMessage::class, 'control-v1', Sender::Proxy, [
                'publish_pairing_code-success', 'request_pairing-request', 'pairing-conflict',
                'approve_pairing-success', 'deny_pairing-success', 'revoke_pairing-success',
            ]],
            [DeliveryMessage::class, 'delivery-v1', Sender::Proxy, ['request']],
            [DeliveryMessage::class, 'delivery-v1', Sender::Client, [
                'response', 'progress', 'late_response', 'delete_original', 'notification',
            ]],
            [SessionMessage::class, 'session-v1', Sender::Proxy, ['context_restore_request']],
            [SessionMessage::class, 'session-v1', Sender::Client, [
                'context_replace', 'context_invalidate', 'context_clear', 'context_restored', 'context_unavailable',
            ]],
            [FileMessage::class, 'file-v1', Sender::Client, ['file_offer', 'file_invalidate']],
            [FileMessage::class, 'file-v1', Sender::Proxy, ['file_upload_required', 'file_reuse', 'file_uploaded']],
        ];
        foreach ($routes as [$class, $dir, $sender, $names]) {
            foreach ($names as $name) {
                yield "$dir/$name" => [$class, $sender, "$dir/$name"];
            }
        }
    }

    #[DataProvider('directions')]
    public function testAuthenticatedSenderAndUnambiguousDispatch(string $class, Sender $sender, string $fixture): void
    {
        $data = array_reverse(self::fields($fixture), true);
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        $record = Decoder::fromJson($json, $sender, ProtocolVersion::V1);
        self::assertInstanceOf($class, $record);
        self::assertSame($data['id'], $record->id);
        $this->rejected(
            fn () => Decoder::fromJson($json, $sender->opposite(), ProtocolVersion::V1),
            $class === ControlMessage::class ? ErrorCode::InvalidHandshake : ErrorCode::InvalidEnvelope,
        );
    }

    public function testPostLoginChannelExcludesLegacyDataAndManagement(): void
    {
        foreach (['request', 'response', 'event', 'delivered', 'failed'] as $name) {
            $json = self::fixture("v1/$name");
            foreach (Sender::cases() as $sender) {
                $this->rejected(fn () => Decoder::fromJson($json, $sender, ProtocolVersion::V1));
            }
        }
        foreach (['register', 'authenticate', 'rotate_credentials', 'revoke_instance'] as $operation) {
            foreach (['request', 'success'] as $kind) {
                $json = self::fixture("control-v1/$operation-$kind");
                foreach (Sender::cases() as $sender) {
                    $this->rejected(
                        fn () => Decoder::fromJson($json, $sender, ProtocolVersion::V1),
                        ErrorCode::InvalidHandshake,
                    );
                }
            }
        }
    }

    public function testMixedMissingAndUnknownDiscriminatorsNeverFallBack(): void
    {
        $request = self::fields('delivery-v1/request');
        $pairing = self::fields('control-v1/request_pairing-request');
        $this->rejected(
            fn () => Decoder::fromJson(
                json_encode($request + ['operation' => null]),
                Sender::Proxy,
                ProtocolVersion::V1,
            ),
            ErrorCode::InvalidHandshake,
        );
        $this->rejected(
            fn () => Decoder::fromJson(json_encode($pairing + ['type' => 'ping']), Sender::Proxy, ProtocolVersion::V1),
            ErrorCode::InvalidHandshake,
        );
        foreach (
            [$request + ['type' => null], ['protocol_version' => '1'], ['kind' => 'other'] + $request,
            ['kind' => []] + $request, ['kind' => 'context_replace'] + $request] as $invalid
        ) {
            $this->rejected(fn () => Decoder::fromJson(json_encode($invalid), Sender::Proxy, ProtocolVersion::V1));
        }
        $this->rejected(
            fn () => Decoder::fromJson('{"protocol_version":"2","future":1}', Sender::Client, ProtocolVersion::V1),
            ErrorCode::UnsupportedProtocol,
        );
        $this->rejected(
            fn () => Decoder::fromJson(
                '{"protocol_version":"1","kind":"request","k\u0069nd":"notification"}',
                Sender::Client,
                ProtocolVersion::V1,
            ),
        );
    }

    public function testLiveInputRequiresIdentifiedTimedTelegramUpdate(): void
    {
        foreach (['user_id', 'update_id', 'telegram_date', 'received_at', 'deadline_at'] as $key) {
            $data = self::fields('delivery-v1/request');
            unset($data[$key], $data['telegram'][$key]);
            $this->rejected(fn () => Decoder::fromJson(json_encode($data), Sender::Proxy, ProtocolVersion::V1));
        }
    }

    public function testReceiptsRequireMatchingReferenceFromOtherSide(): void
    {
        foreach (['request' => Sender::Client, 'response' => Sender::Proxy] as $name => $sender) {
            $original = DeliveryMessage::fromArray(self::fields("delivery-v1/$name"))->reference();
            $fields = self::fields('delivery-v1/delivered');
            $fields['reply_to'] = $original->id;
            $receipt = Decoder::fromJson(json_encode($fields), $sender, ProtocolVersion::V1);
            Decoder::assertReceiptTo($receipt, $sender, $original);
            $this->rejected(fn () => Decoder::assertReceiptTo($receipt, $sender->opposite(), $original));
            $fields['reply_to'] = 'unmatched';
            $wrong = DeliveryMessage::fromArray($fields);
            $this->rejected(fn () => Decoder::assertReceiptTo($wrong, $sender, $original));
            $response = DeliveryMessage::fromArray(self::fields('delivery-v1/response'));
            $this->rejected(fn () => Decoder::assertReceiptTo($response, $sender, $original));
        }
    }

    public function testEachChannelObservesEncodedBytesIncludingWhitespace(): void
    {
        foreach (
            [
                ['file-v1/file_offer', FileMessage::DEFAULT_MAX_BYTES],
                ['control-v1/approve_pairing-request', ControlMessage::DEFAULT_MAX_BYTES],
            ] as [$fixture, $limit]
        ) {
            $json = str_pad(json_encode(self::fields($fixture), JSON_THROW_ON_ERROR), $limit);
            Decoder::fromJson($json, Sender::Client, ProtocolVersion::V1);
            $this->rejected(
                fn () => Decoder::fromJson($json . ' ', Sender::Client, ProtocolVersion::V1),
                ErrorCode::PayloadTooLarge,
            );
            $this->rejected(
                fn () => Decoder::fromJson($json, Sender::Client, ProtocolVersion::V1, 65536, $limit - 1, $limit - 1),
                ErrorCode::PayloadTooLarge,
            );
            $this->rejected(
                fn () => Decoder::fromJson($json, Sender::Client, ProtocolVersion::V1, $limit - 1),
                ErrorCode::PayloadTooLarge,
            );
        }
    }

    public function testPairingScopeCannotBeSubstitutedOrQueriedThroughConflict(): void
    {
        $data = self::fields('control-v1/publish_pairing_code-request');
        $data['instance_id'] = 'other-instance';
        foreach ([json_encode($data), self::fixture('control-v1/publish_pairing_code-request')] as $wire) {
            $this->rejected(
                fn () => Decoder::fromJson($wire, Sender::Client, ProtocolVersion::V1),
                ErrorCode::InvalidHandshake,
            );
        }
        $failure = self::fields('control-v1/pairing-conflict');
        $failure['operation'] = 'publish_pairing_code';
        $this->rejected(
            fn () => Decoder::fromJson(json_encode($failure), Sender::Proxy, ProtocolVersion::V1),
            ErrorCode::InvalidHandshake,
        );
        $failure['error'] = 'operation_failed';
        Decoder::fromJson(json_encode($failure), Sender::Proxy, ProtocolVersion::V1);
    }

    public function testLiveCompanionResultsRequireProxyAndTransferProof(): void
    {
        foreach (['file_offer', 'file_upload_required', 'file_reuse', 'file_uploaded'] as $kind) {
            $sender = $kind === 'file_offer' ? Sender::Client : Sender::Proxy;
            $wire = self::fixture('file-v1/' . $kind);
            $this->rejected(fn () => Decoder::fromJson($wire, $sender, ProtocolVersion::V1));
        }
        foreach (['file_invalidated', 'file_failed', 'context_applied', 'context_failed'] as $kind) {
            $file = str_starts_with($kind, 'file');
            $data = self::fields($file ? 'file-v1/file_invalidate' : 'session-v1/context_clear');
            $data['kind'] = $kind;
            $data['reply_to'] = $data['id'];
            $data['id'] = 'result';
            if (str_ends_with($kind, '_failed')) {
                $data['error'] = 'internal_error';
            }
            $wire = json_encode($data);
            $record = Decoder::fromJson($wire, Sender::Proxy, ProtocolVersion::V1);
            self::assertSame($kind, $record->kind->value);
            $this->rejected(fn () => Decoder::fromJson($wire, Sender::Client, ProtocolVersion::V1));
        }
    }

    private static function fields(string $path): array
    {
        $data = json_decode(self::fixture($path), true, 32, JSON_THROW_ON_ERROR);
        if (isset($data['pairing_code'])) {
            $data['pairing_code'] = ControlMessage::pairingPrefix($data['instance_id']) . str_repeat('a', 20);
        }
        if (str_starts_with($path, 'file-v1/') && $path !== 'file-v1/file_invalidate') {
            $data['sha256'] = str_repeat('a', 64);
            if ($path === 'file-v1/file_upload_required') {
                $data['upload_token'] = str_repeat('b', 64);
            }
        }
        if ($path === 'delivery-v1/request') {
            $data += ['telegram_date' => 100, 'received_at' => 101, 'deadline_at' => 131];
        }
        return $data;
    }

    private static function fixture(string $path): string
    {
        return file_get_contents(__DIR__ . "/Fixtures/$path.json");
    }

    private function rejected(callable $call, ErrorCode $error = ErrorCode::InvalidEnvelope): void
    {
        try {
            $call();
            self::fail('Unexpected record accepted');
        } catch (ProtocolException $e) {
            self::assertSame($error, $e->errorCode);
        }
    }
}
