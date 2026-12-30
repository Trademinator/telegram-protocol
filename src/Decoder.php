<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Protocol-1 traffic after authentication and negotiation. Never retry another parser on rejection. */
final class Decoder
{
    /** Validate the sender and record shape. The adapter must still check ownership and outstanding replies. */
    public static function fromJson(
        #[\SensitiveParameter] string $json,
        Sender $sender,
        ProtocolVersion $negotiatedVersion,
        int $maxBytes = Json::DEFAULT_MAX_BYTES,
        int $controlMaxBytes = ControlMessage::DEFAULT_MAX_BYTES,
        int $fileMaxBytes = FileMessage::DEFAULT_MAX_BYTES,
    ): Envelope|ControlMessage|DeliveryMessage|SessionMessage|FileMessage {
        if ($controlMaxBytes < 1 || $fileMaxBytes < 1) {
            throw new \InvalidArgumentException('Control and file limits must be positive');
        }
        $data = Json::decode($json, $maxBytes);
        $control = array_key_exists('operation', $data);
        $kind = $data['kind'] ?? null;
        $file = is_string($kind) && FileKind::tryFrom($kind) !== null;
        if (($control && strlen($json) > $controlMaxBytes) || ($file && strlen($json) > $fileMaxBytes)) {
            throw new ProtocolException(ErrorCode::PayloadTooLarge);
        }
        // Even a future kind or discriminator must report an unsupported version before v1 shape errors.
        $invalid = $control ? ErrorCode::InvalidHandshake : ErrorCode::InvalidEnvelope;
        if (CompanionWire::version($data['protocol_version'] ?? null, $invalid) !== $negotiatedVersion) {
            throw new ProtocolException(ErrorCode::IncompatibleProtocol);
        }
        // Each selected schema rejects foreign fields, including mixed discriminators.
        $record = match (true) {
            $control => ControlMessage::fromArray($data),
            array_key_exists('type', $data) => Envelope::fromArray($data),
            $file => FileMessage::fromArray($data),
            is_string($kind) && SessionKind::tryFrom($kind) !== null => SessionMessage::fromArray($data),
            is_string($kind) && DeliveryKind::tryFrom($kind) !== null => DeliveryMessage::fromArray($data),
            default => throw new ProtocolException(ErrorCode::InvalidEnvelope),
        };
        if ($record instanceof DeliveryMessage && $record->kind === DeliveryKind::Request) {
            $record->assertRequestMetadata();
        }
        if ($record instanceof FileMessage) {
            $record->assertTransferMetadata();
        }
        if ($record instanceof ControlMessage) {
            $record->assertPairingScope();
        }
        $expected = match (true) {
            $record instanceof Envelope => match ($record->type) {
                MessageType::Ping => Sender::Proxy,
                MessageType::Pong => Sender::Client,
                default => throw new ProtocolException(ErrorCode::InvalidEnvelope),
            },
            $record instanceof ControlMessage => self::pairingSender($record),
            $record instanceof DeliveryMessage => self::deliverySender($record->kind),
            $record instanceof SessionMessage => match ($record->kind) {
                SessionKind::RestoreRequest, SessionKind::Applied, SessionKind::Failed => Sender::Proxy,
                SessionKind::Replace, SessionKind::Invalidate, SessionKind::Clear,
                SessionKind::Restored, SessionKind::Unavailable => Sender::Client,
            },
            $record instanceof FileMessage => match ($record->kind) {
                FileKind::Offer, FileKind::Invalidate => Sender::Client,
                FileKind::UploadRequired, FileKind::Reuse, FileKind::Uploaded,
                FileKind::Failed, FileKind::Invalidated => Sender::Proxy,
            },
        };
        if ($expected !== null && $expected !== $sender) {
            throw new ProtocolException($invalid);
        }
        return $record;
    }

    /** Receipts are bidirectional. Before accepting one, resolve its reference on this live connection. */
    public static function assertReceiptTo(
        #[\SensitiveParameter] DeliveryMessage $receipt,
        Sender $sender,
        #[\SensitiveParameter] DeliveryReference $original,
    ): void {
        if ($receipt->kind !== DeliveryKind::Receipt || self::deliverySender($original->kind) === $sender) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        $receipt->assertReplyTo($original);
    }

    private static function deliverySender(DeliveryKind $kind): ?Sender
    {
        return match ($kind) {
            DeliveryKind::Request => Sender::Proxy,
            DeliveryKind::Response, DeliveryKind::Progress, DeliveryKind::LateResponse,
            DeliveryKind::DeleteOriginal, DeliveryKind::Notification => Sender::Client,
            DeliveryKind::Receipt => null,
        };
    }

    private static function pairingSender(#[\SensitiveParameter] ControlMessage $record): Sender
    {
        $initiator = match ($record->operation) {
            ControlOperation::RequestPairing => Sender::Proxy,
            ControlOperation::PublishPairingCode, ControlOperation::ApprovePairing,
            ControlOperation::DenyPairing, ControlOperation::RevokePairing => Sender::Client,
            default => throw new ProtocolException(ErrorCode::InvalidHandshake),
        };
        return $record->kind === ControlKind::Request ? $initiator : $initiator->opposite();
    }
}
