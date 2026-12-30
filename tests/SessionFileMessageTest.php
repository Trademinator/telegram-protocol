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
use Trademinator\TelegramProtocol\FileMetadata;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\ProtocolVersion;
use Trademinator\TelegramProtocol\SessionKind;
use Trademinator\TelegramProtocol\SessionMessage;

final class SessionFileMessageTest extends TestCase
{
    public static function fixtures(): iterable
    {
        foreach (['session-v1' => SessionMessage::class, 'file-v1' => FileMessage::class] as $dir => $class) {
            foreach (glob(__DIR__ . '/Fixtures/' . $dir . '/*.json') as $path) {
                yield basename($path) => [$class, json_decode(file_get_contents($path), true)];
            }
        }
    }

    private static function record(string $kind): array
    {
        $dir = str_starts_with($kind, 'file_') ? 'file-v1' : 'session-v1';
        return json_decode(file_get_contents(__DIR__ . '/Fixtures/' . $dir . '/' . $kind . '.json'), true);
    }

    #[DataProvider('fixtures')]
    public function testGoldenRoundTrips(string $class, array $data): void
    {
        $message = $class::fromJson(json_encode($data), negotiatedVersion: ProtocolVersion::V1);
        self::assertSame($data, $message->jsonSerialize());
        self::assertSame($data, $class::fromJson($message->toJson())->jsonSerialize());
    }

    public function testRestoreResultsAndContextFreeReferences(): void
    {
        $request = SessionMessage::fromArray(self::record('context_restore_request'));
        foreach (['context_restored', 'context_unavailable'] as $kind) {
            $reply = SessionMessage::fromArray(self::record($kind));
            $reply->assertReplyTo($request);
            $reply->assertReplyTo($request->reference());
            self::assertSame($request->id, $reply->replyTo);
        }
        $replace = SessionMessage::fromArray(self::record('context_replace'));
        self::assertArrayNotHasKey('context', get_object_vars($replace->reference()));
        self::assertSame(2592000, SessionMessage::IDLE_TTL_SECONDS);
    }

    public function testFileReuseAndUploadScenarios(): void
    {
        $offer = FileMessage::fromArray(self::record('file_offer'));
        $required = FileMessage::fromArray(self::record('file_upload_required'));
        $reuse = FileMessage::fromArray(self::record('file_reuse'));
        $uploaded = FileMessage::fromArray(self::record('file_uploaded'));
        $required->assertReplyTo($offer);
        $reuse->assertReplyTo($offer);
        $uploaded->assertReplyTo($required);
        self::assertSame('9007199254740993', $offer->metadata->contentLength);
        self::assertSame('synthetic-telegram-file-id', $reuse->fileId());
        foreach (['missing', 'expired', 'rejected'] as $reason) {
            $data = self::record('file_upload_required');
            $data['reason'] = $reason;
            FileMessage::fromArray($data)->assertReplyTo($offer);
            self::assertSame($reason, FileMessage::fromArray($data)->reason);
        }
    }

    public function testNonCacheableFilesCanBeUploadedButNeverReused(): void
    {
        $records = [];
        foreach (['file_offer', 'file_upload_required', 'file_uploaded'] as $kind) {
            $data = self::record($kind);
            $data['metadata']['cacheable'] = false;
            $data['metadata']['expires_at'] = null;
            if ($kind === 'file_upload_required') {
                $data['reason'] = 'not_cacheable';
            }
            $records[$kind] = FileMessage::fromArray($data);
            self::assertFalse($records[$kind]->metadata->isCacheEligibleAt(0));
        }
        $records['file_upload_required']->assertReplyTo($records['file_offer']);
        $records['file_uploaded']->assertReplyTo($records['file_upload_required']);
    }

    public function testExpiryBoundaryIsExplicitAndDoesNotReadClock(): void
    {
        $metadata = FileMessage::fromArray(self::record('file_offer'))->metadata;
        self::assertTrue($metadata->isCacheEligibleAt($metadata->expiresAt - 1));
        self::assertFalse($metadata->isCacheEligibleAt($metadata->expiresAt));
        self::assertFalse($metadata->isCacheEligibleAt($metadata->expiresAt + 1));
        $this->expectException(\InvalidArgumentException::class);
        $metadata->isCacheEligibleAt(-1);
    }

    #[DataProvider('invalidRecords')]
    public function testStrictValidation(string $class, array $data): void
    {
        $this->expectException(ProtocolException::class);
        $class::fromArray($data);
    }

    public static function invalidRecords(): iterable
    {
        foreach (self::fixtures() as $name => [$class, $data]) {
            foreach (array_keys($data) as $key) {
                $changed = $data;
                unset($changed[$key]);
                yield $name . '-missing-' . $key => [$class, $changed];
                foreach ([null, false, 1, [], new \stdClass()] as $index => $bad) {
                    yield $name . '-type-' . $key . '-' . $index => [$class, array_replace($data, [$key => $bad])];
                }
            }
            foreach (['unexpected', 'secret', 'payload', 'permissions', 'totp', 'queue', 'url', 'bytes'] as $key) {
                yield $name . '-extra-' . $key => [$class, $data + [$key => 'synthetic']];
            }
            $optional = $class === SessionMessage::class
                ? ['reply_to', 'revision', 'context'] : ['reply_to', 'reason', 'file_id'];
            foreach ($optional as $key) {
                if (!array_key_exists($key, $data)) {
                    yield $name . '-forbidden-' . $key => [$class, $data + [$key => 'synthetic']];
                }
            }
            yield $name . '-unknown-kind' => [$class, array_replace($data, ['kind' => 'unknown'])];
            foreach (['', '01', '-1', '1.0'] as $bad) {
                yield $name . '-version-' . $bad => [$class, array_replace($data, ['protocol_version' => $bad])];
            }
            foreach (['id', 'instance_id', 'session_id', 'revision', 'reply_to'] as $key) {
                if (!array_key_exists($key, $data)) {
                    continue;
                }
                foreach (['', "bad\n", str_repeat('x', 129)] as $index => $bad) {
                    yield $name . '-' . $key . '-' . $index => [$class, array_replace($data, [$key => $bad])];
                }
            }
            if (isset($data['reply_to'])) {
                yield $name . '-self-reply' => [$class, array_replace($data, ['reply_to' => $data['id']])];
            }
        }
        $session = self::record('context_replace');
        foreach (['bot_id', 'user_id'] as $key) {
            foreach (['', '0', '-1', '01', '9223372036854775808', '1.0'] as $bad) {
                yield 'session-' . $key . '-' . $bad => [
                    SessionMessage::class, array_replace($session, [$key => $bad]),
                ];
            }
        }
        yield 'context-utf8' => [SessionMessage::class, array_replace($session, ['context' => "\xff"])];
        $file = self::record('file_offer');
        foreach (['scope', 'metadata'] as $object) {
            foreach (array_keys($file[$object]) as $key) {
                $data = $file;
                unset($data[$object][$key]);
                yield $object . '-missing-' . $key => [FileMessage::class, $data];
                foreach ([null, [], new \stdClass()] as $index => $bad) {
                    $data = $file;
                    $data[$object][$key] = $bad;
                    yield $object . '-bad-' . $key . '-' . $index => [FileMessage::class, $data];
                }
            }
            $data = $file;
            $data[$object]['body'] = 'not-permitted';
            yield $object . '-extra' => [FileMessage::class, $data];
        }
        $badFields = [
            'scope' => [
                'bot_id' => ['0', '-1', 42, '01', '9223372036854775808'],
                'user_id' => ['0', '-1', 42, '01', '9223372036854775808'],
                'chat_id' => ['0', '-0', '-01', 42, '-9223372036854775809'],
                'authorization_scope' => ['', "\0", "\xff", str_repeat('x', 513)],
                'authorization_version' => ['', "bad\n", str_repeat('x', 129)],
            ],
            'metadata' => [
                'format' => ['', "bad\n", str_repeat('x', 129)],
                'content_type' => ['', 'pdf', 'application/pdf; charset=utf-8', "text/\nplain"],
                'content_length' => ['-1', '01', 42, 1.2, '9223372036854775808'],
                'etag' => ['', "\0", "\xff", str_repeat('x', 513)],
                'cacheable' => [0, 1, 'true', 'false'],
                'expires_at' => [0, -1, 1.5, '2000000000'],
            ],
        ];
        foreach ($badFields as $object => $fields) {
            foreach ($fields as $key => $values) {
                foreach ($values as $index => $bad) {
                    $data = $file;
                    $data[$object][$key] = $bad;
                    yield $object . '-' . $key . '-' . $index => [FileMessage::class, $data];
                }
            }
        }
        foreach (['file_reuse', 'file_invalidate'] as $kind) {
            $data = self::record($kind);
            $data['metadata']['cacheable'] = false;
            $data['metadata']['expires_at'] = null;
            yield 'uncacheable-' . $kind => [FileMessage::class, $data];
        }
        $data = $file;
        $data['metadata']['cacheable'] = false;
        yield 'uncacheable-with-expiry' => [FileMessage::class, $data];
        foreach (['', 'unknown', 'not_cacheable'] as $reason) {
            $data = self::record('file_upload_required');
            $data['reason'] = $reason;
            yield 'bad-reason-' . $reason => [FileMessage::class, $data];
        }
        foreach (['', "\n", "\xff", str_repeat('x', 4097)] as $index => $fileId) {
            $data = self::record('file_reuse');
            $data['file_id'] = $fileId;
            yield 'bad-file-id-' . $index => [FileMessage::class, $data];
        }
    }

    #[DataProvider('correlationFailures')]
    public function testRejectsWrongScopeOrReplyRelationship(string $class, array $reply, array $request): void
    {
        $message = $class::fromArray($reply);
        $original = $class::fromArray($request);
        $this->expectException(ProtocolException::class);
        $message->assertReplyTo($original);
    }

    public static function correlationFailures(): iterable
    {
        foreach (['context_restored', 'context_unavailable'] as $kind) {
            $reply = self::record($kind);
            $request = self::record('context_restore_request');
            foreach (['reply_to', 'instance_id', 'bot_id', 'user_id', 'session_id'] as $key) {
                $changed = $reply;
                $changed[$key] = in_array($key, ['bot_id', 'user_id'], true) ? '900000099' : 'different';
                yield $kind . '-' . $key => [SessionMessage::class, $changed, $request];
            }
            $request = self::record('context_replace');
            $reply['reply_to'] = $request['id'];
            yield $kind . '-wrong-original' => [SessionMessage::class, $reply, $request];
        }
        foreach (['context_replace', 'context_clear', 'context_invalidate', 'context_restore_request'] as $kind) {
            yield $kind . '-not-response' => [
                SessionMessage::class, self::record($kind), self::record('context_restore_request'),
            ];
        }
        foreach (['file_reuse', 'file_upload_required', 'file_uploaded'] as $kind) {
            $reply = self::record($kind);
            $request = self::record($kind === 'file_uploaded' ? 'file_upload_required' : 'file_offer');
            foreach (['reply_to', 'instance_id'] as $key) {
                yield $kind . '-' . $key => [
                    FileMessage::class, array_replace($reply, [$key => 'different']), $request,
                ];
            }
            foreach (['scope', 'metadata'] as $object) {
                foreach ($reply[$object] as $key => $value) {
                    $changed = $reply;
                    if ($key === 'cacheable') {
                        continue; // False reuse is already rejected at parse time.
                    }
                    $changed[$object][$key] = match ($key) {
                        'bot_id', 'user_id', 'chat_id', 'content_length' => '900000099',
                        'content_type' => 'image/png',
                        'expires_at' => $value + 1,
                        default => 'different',
                    };
                    yield $kind . '-' . $object . '-' . $key => [FileMessage::class, $changed, $request];
                }
            }
            $wrong = self::record('file_invalidate');
            $reply['reply_to'] = $wrong['id'];
            yield $kind . '-wrong-original' => [FileMessage::class, $reply, $wrong];
        }
        foreach (['file_offer', 'file_invalidate'] as $kind) {
            yield $kind . '-not-response' => [FileMessage::class, self::record($kind), self::record('file_offer')];
        }
    }

    public function testContextIsOpaqueAndEmptyDoesNotMeanClear(): void
    {
        foreach (['', "\0\n", '{"not":valid}', '☃ synthetic'] as $context) {
            $data = self::record('context_replace');
            $data['context'] = $context;
            $message = SessionMessage::fromArray($data);
            self::assertSame($context, SessionMessage::fromJson($message->toJson())->context());
            self::assertSame(SessionKind::Replace, $message->kind);
        }
    }

    #[DataProvider('fixtures')]
    public function testUnknownProtocolIsExplicit(string $class, array $data): void
    {
        $data['protocol_version'] = '2';
        try {
            $class::fromArray($data);
            self::fail('Unknown version accepted');
        } catch (ProtocolException $error) {
            self::assertSame(ErrorCode::UnsupportedProtocol, $error->errorCode);
        }
    }

    #[DataProvider('fixtures')]
    public function testBoundsAndDebugRedaction(string $class, array $data): void
    {
        $message = $class::fromArray($data);
        $json = $message->toJson();
        self::assertSame($json, $message->toJson(strlen($json)));
        self::assertSame($data, $class::fromJson($json, strlen($json))->jsonSerialize());
        ob_start();
        var_dump($message);
        $debug = ob_get_clean();
        self::assertStringContainsString('[redacted]', $debug);
        foreach (['instance-example', 'synthetic-telegram-file-id', 'opaque synthetic', 'synthetic-etag'] as $value) {
            self::assertStringNotContainsString($value, $debug);
        }
        $this->expectException(ProtocolException::class);
        $class::fromJson($json, strlen($json) - 1);
    }

    #[DataProvider('fixtures')]
    public function testEncodeBound(string $class, array $data): void
    {
        $message = $class::fromArray($data);
        $this->expectException(ProtocolException::class);
        $message->toJson(strlen($message->toJson()) - 1);
    }

    #[DataProvider('fixtures')]
    public function testNativePersistenceBlocked(string $class, array $data): void
    {
        $this->expectException(\LogicException::class);
        serialize($class::fromArray($data));
    }

    #[DataProvider('badJson')]
    public function testBadJsonIsRejected(string $class, string $json): void
    {
        $this->expectException(ProtocolException::class);
        $class::fromJson($json);
    }

    public static function badJson(): iterable
    {
        foreach ([SessionMessage::class, FileMessage::class] as $class) {
            $malformed = ['[]', 'null', '{', '{}', '{"kind":"a","kind":"b"}'];
            $malformed[] = str_repeat('[', 40) . '0' . str_repeat(']', 40);
            foreach ($malformed as $json) {
                yield [$class, $json];
            }
        }
        foreach (self::fixtures() as [$class, $data]) {
            $json = json_encode($data);
            yield [$class, substr($json, 0, -1) . ',"protocol_\u0076ersion":"1"}'];
        }
        $json = json_encode(self::record('file_offer'));
        yield [FileMessage::class, str_replace('"format":"pdf"', '"format":"pdf","format":"pdf"', $json)];
        yield [
            FileMessage::class,
            str_replace('"bot_id":"900000001"', '"bot_id":"900000001","bot_id":"900000001"', $json),
        ];
    }

    #[DataProvider('formatConfusion')]
    public function testParsersStayDistinct(string $class, array $data): void
    {
        $this->expectException(ProtocolException::class);
        $class::fromJson(json_encode($data));
    }

    public static function formatConfusion(): iterable
    {
        foreach (self::fixtures() as [$source, $data]) {
            $parsers = [SessionMessage::class, FileMessage::class, Envelope::class,
                ControlMessage::class, DeliveryMessage::class];
            foreach ($parsers as $class) {
                if ($class !== $source) {
                    yield [$class, $data];
                }
            }
        }
        foreach (['v1', 'control-v1', 'delivery-v1'] as $dir) {
            foreach (glob(__DIR__ . '/Fixtures/' . $dir . '/*.json') as $path) {
                foreach ([SessionMessage::class, FileMessage::class] as $class) {
                    yield [$class, json_decode(file_get_contents($path), true)];
                }
            }
        }
    }

    public function testMetadataAcceptsZeroLengthAndFullDecimalBounds(): void
    {
        foreach (['0', '9223372036854775807'] as $length) {
            $data = self::record('file_offer')['metadata'];
            $data['content_length'] = $length;
            self::assertSame($length, FileMetadata::fromArray($data)->contentLength);
        }
    }
}
