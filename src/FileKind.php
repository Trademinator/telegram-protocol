<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

enum FileKind: string
{
    case Offer = 'file_offer';
    case UploadRequired = 'file_upload_required';
    case Reuse = 'file_reuse';
    case Uploaded = 'file_uploaded';
    case Invalidate = 'file_invalidate';
    case Invalidated = 'file_invalidated';
    case Failed = 'file_failed';

    /** @return list<string> */
    public function fields(): array
    {
        return match ($this) {
            self::Offer, self::Invalidate => [],
            self::UploadRequired => ['reply_to', 'reason'],
            self::Reuse, self::Uploaded => ['reply_to', 'file_id'],
            self::Invalidated => ['reply_to'],
            self::Failed => ['reply_to', 'error'],
        };
    }
}
