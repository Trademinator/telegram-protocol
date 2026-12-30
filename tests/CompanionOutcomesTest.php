<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use PHPUnit\Framework\TestCase;
use Trademinator\TelegramProtocol\ErrorCode;
use Trademinator\TelegramProtocol\FileMessage;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\SessionMessage;

final class CompanionOutcomesTest extends TestCase
{
    private static function fixture(string $kind): array
    {
        $dir = str_starts_with($kind, 'file_') ? 'file-v1' : 'session-v1';
        $path = __DIR__ . '/Fixtures/' . $dir . '/' . $kind . '.json';
        return json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    }

    private function reject(callable $call): void
    {
        try {
            $call();
            self::fail('Invalid outcome or transfer accepted');
        } catch (ProtocolException $e) {
            self::assertSame(ErrorCode::InvalidEnvelope, $e->errorCode);
        }
    }

    public function testSessionMutationOutcomesBindOriginalRevisionAndScope(): void
    {
        foreach (['context_replace', 'context_invalidate', 'context_clear'] as $operation) {
            $data = self::fixture($operation);
            $original = SessionMessage::fromArray($data);
            unset($data['context']);
            $data['reply_to'] = $data['id'];
            $data['id'] = 'result';
            foreach (['context_applied', 'context_failed'] as $kind) {
                $data['kind'] = $kind;
                if ($kind === 'context_failed') {
                    $data['error'] = 'delivery_failed';
                }
                $reply = SessionMessage::fromJson(SessionMessage::fromArray($data)->toJson());
                self::assertSame($data['error'] ?? null, $reply->error?->value);
                self::assertNull($reply->context());
                $reply->assertReplyTo($original);
                $reply->assertReplyTo($original->reference());
                foreach (['session_id', 'revision', 'reply_to', 'instance_id', 'bot_id', 'user_id'] as $key) {
                    $other = SessionMessage::fromArray(array_replace($data, [$key => '888']));
                    $this->reject(fn () => $other->assertReplyTo($original->reference()));
                }
                $this->reject(fn () => SessionMessage::fromArray($data + ['context' => '']));
                $this->reject(fn () => SessionMessage::fromArray(array_diff_key($data, ['revision' => 1])));
            }
        }
        $restore = SessionMessage::fromArray(self::fixture('context_restore_request'));
        $data['reply_to'] = $restore->id;
        $this->reject(fn () => SessionMessage::fromArray($data)->assertReplyTo($restore));
    }

    public function testFileOutcomesAndTransferIntegrity(): void
    {
        $records = [];
        foreach (['file_offer', 'file_upload_required', 'file_reuse', 'file_uploaded'] as $kind) {
            $data = self::fixture($kind);
            $this->reject(fn () => FileMessage::fromArray($data)->assertTransferMetadata());
            $data['sha256'] = str_repeat('b', 64);
            if ($kind === 'file_upload_required') {
                $data['upload_token'] = str_repeat('a', 64);
            }
            $record = FileMessage::fromJson(FileMessage::fromArray($data)->toJson());
            $record->assertTransferMetadata();
            self::assertSame($data['sha256'], $record->sha256());
            self::assertSame($data['upload_token'] ?? null, $record->uploadToken());
            foreach (['sha256', 'upload_token'] as $field) {
                $marker = $field === 'sha256' ? 'b' : 'a';
                self::assertStringNotContainsString(str_repeat($marker, 64), json_encode($record, JSON_THROW_ON_ERROR));
                self::assertStringNotContainsString(str_repeat($marker, 64), print_r($record, true));
            }
            if ($kind !== 'file_offer') {
                $request = $records[$record->replyTo];
                $record->assertReplyTo($request);
                $data['sha256'] = str_repeat('c', 64);
                $this->reject(fn () => FileMessage::fromArray($data)->assertReplyTo($request));
            }
            $records[$record->id] = $record;
        }
        $invalidate = FileMessage::fromArray(self::fixture('file_invalidate'));
        $result = $invalidate->jsonSerialize();
        $result['id'] = 'result';
        $result['reply_to'] = $invalidate->id;
        $result['kind'] = 'file_invalidated';
        $confirmed = FileMessage::fromJson(FileMessage::fromArray($result)->toJson());
        $confirmed->assertTransferMetadata();
        $confirmed->assertReplyTo($invalidate);
        $this->reject(fn () => $confirmed->assertReplyTo($records['file_offer']));
        $this->reject(fn () => FileMessage::fromArray($result + ['error' => 'delivery_failed']));
        $result['kind'] = 'file_failed';
        $result['error'] = 'delivery_timeout';
        foreach ([$invalidate, $records['file_offer'], $records['file_upload_required']] as $request) {
            $result['reply_to'] = $request->id;
            if ($request->sha256() !== null) {
                $result['sha256'] = $request->sha256();
            }
            $failed = FileMessage::fromJson(FileMessage::fromArray($result)->toJson());
            $failed->assertTransferMetadata();
            $failed->assertReplyTo($request);
            self::assertSame(ErrorCode::DeliveryTimeout, $failed->error);
            $changed = $result;
            $changed['scope']['user_id'] = '888';
            $this->reject(fn () => FileMessage::fromArray($changed)->assertReplyTo($request));
        }
        $result['reply_to'] = $records['file_reuse']->id;
        $this->reject(fn () => FileMessage::fromArray($result)->assertReplyTo($records['file_reuse']));
        $result['reply_to'] = $records['file_offer']->id;
        unset($result['sha256']);
        $this->reject(fn () => FileMessage::fromArray($result)->assertReplyTo($records['file_offer']));
    }

    public function testOnlyFixedOperationalErrorsAreAccepted(): void
    {
        foreach (['file_failed' => FileMessage::class, 'context_failed' => SessionMessage::class] as $kind => $class) {
            $data = self::fixture($class === FileMessage::class ? 'file_invalidate' : 'context_clear');
            $data['kind'] = $kind;
            $data['reply_to'] = 'original';
            $this->reject(fn () => $class::fromArray($data));
            foreach ([null, [], 1, '', 'invalid_handshake', 'arbitrary text'] as $bad) {
                $this->reject(fn () => $class::fromArray($data + ['error' => $bad]));
            }
        }
    }

    public function testTransferFieldsRejectWrongShapeAndWrongKind(): void
    {
        $data = self::fixture('file_upload_required');
        $data['upload_token'] = str_repeat('a', 64);
        $data['sha256'] = str_repeat('b', 64);
        foreach (['sha256', 'upload_token'] as $field) {
            $this->reject(fn () => FileMessage::fromArray(array_diff_key($data, [$field => 1])));
            foreach ([null, [], 1, '', str_repeat('a', 63), str_repeat('A', 64), str_repeat('0', 65)] as $bad) {
                $this->reject(fn () => FileMessage::fromArray(array_replace($data, [$field => $bad])));
            }
        }
        foreach (['file_offer', 'file_reuse', 'file_uploaded', 'file_invalidate'] as $kind) {
            $wrong = self::fixture($kind) + ['upload_token' => $data['upload_token']];
            $this->reject(fn () => FileMessage::fromArray($wrong));
        }
    }
}
