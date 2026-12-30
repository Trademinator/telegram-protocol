<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trademinator\TelegramProtocol\ControlMessage;
use Trademinator\TelegramProtocol\DeliveryMessage;
use Trademinator\TelegramProtocol\DeliveryReference;
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\FileMessage;
use Trademinator\TelegramProtocol\FileMetadata;
use Trademinator\TelegramProtocol\FileScope;
use Trademinator\TelegramProtocol\HandshakeOffer;
use Trademinator\TelegramProtocol\SessionMessage;
use Trademinator\TelegramProtocol\SessionReference;
use Trademinator\TelegramProtocol\TelegramContext;

final class PrivacyTest extends TestCase
{
    public static function sensitiveRecords(): iterable
    {
        yield 'secret' => [ControlMessage::class, 'control-v1/register-request', 'secret'];
        yield 'replacement' => [ControlMessage::class, 'control-v1/rotate_credentials-request', 'new_secret'];
        yield 'pairing' => [ControlMessage::class, 'control-v1/publish_pairing_code-request', 'pairing_code'];
        yield 'envelope' => [Envelope::class, 'v1/request', 'payload'];
        yield 'delivery' => [DeliveryMessage::class, 'delivery-v1/request', 'payload'];
        yield 'session' => [SessionMessage::class, 'session-v1/context_replace', 'context'];
        yield 'file' => [FileMessage::class, 'file-v1/file_reuse', 'file_id'];
    }

    #[DataProvider('sensitiveRecords')]
    public function testOnlyExplicitExportIncludesSensitiveFields(string $class, string $fixture, string $field): void
    {
        $record = $class::fromJson(file_get_contents(__DIR__ . '/Fixtures/' . $fixture . '.json'));
        self::assertNotInstanceOf(\JsonSerializable::class, $record);
        $wire = $record->jsonSerialize();
        self::assertSame($wire, json_decode($record->toJson(), true, 32, JSON_THROW_ON_ERROR));
        $logged = json_encode(['context' => ['message' => $record]], JSON_THROW_ON_ERROR);
        $values = [$wire[$field]];
        if ($record instanceof FileMessage) {
            $values[] = $wire['scope']['authorization_scope'];
            $values[] = $wire['metadata']['etag'];
            self::assertSame($record->scope->__debugInfo(), $record->scope->jsonSerialize());
            self::assertSame($record->metadata->__debugInfo(), $record->metadata->jsonSerialize());
        }
        if (isset($wire['telegram'])) {
            $values[] = $wire['telegram']['bot_id'];
        }
        foreach ($values as $value) {
            self::assertNotEmpty($value);
            self::assertStringNotContainsString(json_encode($value, JSON_THROW_ON_ERROR), $logged);
        }
    }

    public static function valueClasses(): iterable
    {
        foreach (
            [
                TelegramContext::class, FileScope::class, FileMetadata::class,
                HandshakeOffer::class, SessionReference::class, DeliveryReference::class,
            ] as $class
        ) {
            yield $class => [$class];
        }
    }

    #[DataProvider('valueClasses')]
    public function testNativeRestorationCannotBypassValidation(string $class): void
    {
        $this->expectException(\LogicException::class);
        unserialize(sprintf('O:%d:"%s":0:{}', strlen($class), $class));
    }
}
