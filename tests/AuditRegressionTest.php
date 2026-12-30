<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use PHPUnit\Framework\TestCase;
use Trademinator\TelegramProtocol\ControlMessage;
use Trademinator\TelegramProtocol\DeliveryMessage;
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\ErrorCode;
use Trademinator\TelegramProtocol\FileMessage;
use Trademinator\TelegramProtocol\HandshakeOffer;
use Trademinator\TelegramProtocol\Json;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\SessionMessage;

final class AuditRegressionTest extends TestCase
{
    private function rejected(callable $operation, ErrorCode $expected = ErrorCode::InvalidEnvelope): void
    {
        try {
            $operation();
            self::fail('Accepted invalid record');
        } catch (ProtocolException $error) {
            self::assertSame($expected, $error->errorCode);
            self::assertNotInstanceOf(\InvalidArgumentException::class, $error);
        }
    }

    private function sample(string $name = 'request'): array
    {
        $path = __DIR__ . '/Fixtures/delivery-v1/' . $name . '.json';
        return json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    }

    public function testBoundedJsonAndEscapedKeys(): void
    {
        $fields = array_fill_keys(array_map(fn ($i) => 'k' . $i, range(1, 64)), 0);
        self::assertSame($fields, Json::decode(Json::encode($fields)));
        $this->rejected(fn () => Json::decode(Json::encode($fields + ['extra' => 0])));
        $items = range(1, 64);
        self::assertSame($items, Json::decode(Json::encode(['v' => $items]))['v']);
        $this->rejected(fn () => Json::decode(Json::encode(['v' => [...$items, 0]])));
        $children = array_fill(0, 62, []);
        self::assertSame($children, Json::decode(Json::encode(['v' => $children]))['v']);
        $this->rejected(fn () => Json::decode(Json::encode(['v' => [...$children, []]])));
        $this->rejected(fn () => Json::decode('{"v":[{"\\u0061":1,"a":2}]}'));
        $this->rejected(fn () => Json::decode('{"v":1,"v":2}'));
        $this->rejected(
            fn () => HandshakeOffer::fromJson(Json::encode($fields + ['extra' => 0])),
            ErrorCode::InvalidHandshake,
        );
        $data = ['quoted"key\\' => str_repeat('{"x":["\\",0]},', 128), 'b' => ['a' => 1], 'c' => ['a' => 2]];
        $result = Json::decode(Json::encode($data));
        self::assertSame($data['quoted"key\\'], $result['quoted"key\\']);
        self::assertSame(1, $result['b']->a);
        self::assertSame(2, $result['c']->a);
    }

    public function testUnknownVersionPrecedesVersionSpecificSchema(): void
    {
        foreach (
            [ControlMessage::class, DeliveryMessage::class, Envelope::class, FileMessage::class,
            SessionMessage::class] as $class
        ) {
            $this->rejected(
                fn () => $class::fromJson('{"protocol_version":"2","introduced_later":true}'),
                ErrorCode::UnsupportedProtocol,
            );
            $this->rejected(
                fn () => $class::fromArray(['protocol_version' => '02', 'introduced_later' => true]),
                $class === ControlMessage::class ? ErrorCode::InvalidHandshake : ErrorCode::InvalidEnvelope,
            );
        }
    }

    public function testStrictContextForMessagesAndReferences(): void
    {
        foreach (['callback_query_id', 'inline_message_id', 'business_connection_id'] as $key) {
            $data = $this->sample();
            $data['telegram'] = ['bot_id' => '1', 'user_id' => '2', $key => '1000'];
            $request = DeliveryMessage::fromArray($data);
            $reply = $this->sample('response');
            $reply['telegram'] = array_reverse($data['telegram'], true);
            foreach ([$request, $request->reference()] as $original) {
                DeliveryMessage::fromArray($reply)->assertReplyTo($original);
                foreach (['1e3', '01000', ' 1000', '1000.0'] as $different) {
                    $other = $reply;
                    $other['telegram'][$key] = $different;
                    $this->rejected(fn () => DeliveryMessage::fromArray($other)->assertReplyTo($original));
                }
            }
        }
    }

    public function testMetadataAndOpaquePayloadHaveDifferentUnicodeRules(): void
    {
        foreach (["\u{85}", "\u{2028}", "\u{2029}", "\u{202E}", "\u{2069}"] as $char) {
            $input = $this->sample();
            $input['payload'] = $char;
            self::assertSame($char, DeliveryMessage::fromJson(DeliveryMessage::fromArray($input)->toJson())->payload());
            $input['telegram']['business_connection_id'] .= $char;
            $this->rejected(fn () => DeliveryMessage::fromArray($input));
        }
    }

    public function testLiveRequestTimeAndIdentity(): void
    {
        $data = $this->sample() + ['telegram_date' => 100, 'received_at' => 110, 'deadline_at' => 140];
        $request = DeliveryMessage::fromJson(DeliveryMessage::fromArray($data)->toJson());
        self::assertSame(140, $request->deadlineAt);
        $request->assertFreshAt(129, 30);
        $this->rejected(fn () => $request->assertFreshAt(130, 30), ErrorCode::DeliveryTimeout);
        $this->rejected(fn () => $request->assertFreshAt(140, 60), ErrorCode::DeliveryTimeout);
        $this->rejected(fn () => $request->assertFreshAt(109, 60), ErrorCode::DeliveryTimeout);
        $request->assertFreshAt(109, 60, 1);
        foreach (['user_id', 'update_id'] as $field) {
            $bad = $data;
            unset($bad['telegram'][$field]);
            $this->rejected(fn () => DeliveryMessage::fromArray($bad));
        }
        foreach (['telegram_date', 'received_at', 'deadline_at'] as $field) {
            $bad = $data;
            unset($bad[$field]);
            $this->rejected(fn () => DeliveryMessage::fromArray($bad));
            foreach ([0, -1, null, '100', 1.0, false] as $value) {
                $bad[$field] = $value;
                $this->rejected(fn () => DeliveryMessage::fromArray($bad));
            }
        }
        $this->rejected(fn () => DeliveryMessage::fromArray(array_replace($data, ['deadline_at' => 110])));
        $this->rejected(fn () => DeliveryMessage::fromArray($this->sample('response') + ['received_at' => 110]));
        $data['telegram']['callback_query_id'] = 'fixture';
        $this->rejected(fn () => DeliveryMessage::fromArray($data));
        unset($data['telegram_date']);
        $callback = DeliveryMessage::fromArray($data);
        $callback->assertFreshAt(139, 30);
        $this->rejected(fn () => $callback->assertFreshAt(140, 30), ErrorCode::DeliveryTimeout);
    }
}
