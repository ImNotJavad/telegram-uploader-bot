<?php
declare(strict_types=1);

namespace Uploderbot\Shared\Enums;

/**
 * انواع رسانه‌های پشتیبانی‌شده تلگرام
 */
enum MediaType: string
{
    case Photo    = 'photo';
    case Video    = 'video';
    case Document = 'document';
    case Voice    = 'voice';
    case Audio    = 'audio';
    case Sticker  = 'sticker';

    public function sendMethod(): string
    {
        return match ($this) {
            self::Photo    => 'sendPhoto',
            self::Video    => 'sendVideo',
            self::Document => 'sendDocument',
            self::Voice    => 'sendVoice',
            self::Audio    => 'sendAudio',
            self::Sticker  => 'sendSticker',
        };
    }

    public function labelFa(): string
    {
        return $this->label('fa');
    }

    public function label(string $lang = 'fa'): string
    {
        if ($lang === 'en') {
            return match ($this) {
                self::Document => 'Document',
                self::Video    => 'Video',
                self::Photo    => 'Photo',
                self::Voice    => 'Voice',
                self::Audio    => 'Audio',
                self::Sticker  => 'Sticker',
            };
        }
        return match ($this) {
            self::Document => 'فایل',
            self::Video    => 'ویدیو',
            self::Photo    => 'عکس',
            self::Voice    => 'ویس',
            self::Audio    => 'موزیک',
            self::Sticker  => 'استیکر',
        };
    }
}
