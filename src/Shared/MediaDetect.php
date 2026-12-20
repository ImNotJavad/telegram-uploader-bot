<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

use Uploderbot\Shared\Enums\MediaType;

/**
 * شناسایی رسانه ارسالی در پیام
 */
final class MediaDetect
{
    /** @return array{type: string, file_id: string, file_unique_id: string, size: int}|null */
    public static function detect(?object $message): ?array
    {
        if ($message === null) {
            return null;
        }
        $pick = static fn (MediaType $type, object $obj): array => [
            'type'           => $type->value,
            'file_id'        => (string)$obj->file_id,
            'file_unique_id' => (string)($obj->file_unique_id ?? ''),
            'size'           => (int)($obj->file_size ?? 0),
        ];
        if (isset($message->video)) {
            return $pick(MediaType::Video, $message->video);
        }
        if (isset($message->document)) {
            return $pick(MediaType::Document, $message->document);
        }
        if (isset($message->photo) && is_array($message->photo) && $message->photo !== []) {
            $last = $message->photo[count($message->photo) - 1];
            return $pick(MediaType::Photo, $last);
        }
        if (isset($message->voice)) {
            return $pick(MediaType::Voice, $message->voice);
        }
        if (isset($message->audio)) {
            return $pick(MediaType::Audio, $message->audio);
        }
        if (isset($message->sticker)) {
            return $pick(MediaType::Sticker, $message->sticker);
        }
        return null;
    }
}
