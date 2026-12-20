<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Upload;

use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\TextHelper;

/**
 * قالب‌های پیام و کیبوردهای نتیجه آپلود (دوزبانه FA + EN)
 */
final class UploadView
{
    public static function uploadDoneText(string $code, string $type, string $date, int $sizeBytes, string $link, string $lang = 'fa'): string
    {
        return Lang::t('upload_done', $lang, [
            'CODE' => $code,
            'TYPE' => TextHelper::typeLabel($type, $lang),
            'DATE' => $date,
            'SIZE' => TextHelper::humanSize($sizeBytes),
            'LINK' => $link,
        ]);
    }

    public static function uploadDoneKeyboard(string $code, string $lang = 'fa'): string
    {
        return Keyboard::inline([
            [
                ['text' => Lang::t('btn_send_channel', $lang), 'callback_data' => "send|{$code}"],
                ['text' => Lang::t('btn_adv_send', $lang), 'callback_data' => "advsend|{$code}"],
            ],
            [
                ['text' => Lang::t('btn_inline_pass', $lang), 'callback_data' => "password|{$code}"],
                ['text' => Lang::t('btn_inline_thumb', $lang), 'callback_data' => "thumb|{$code}"],
            ],
            [
                ['text' => Lang::t('btn_inline_slug', $lang), 'callback_data' => "setslug|{$code}"],
                ['text' => Lang::t('btn_inline_sched', $lang), 'callback_data' => 'sched_ch_ask'],
            ],
        ]);
    }

    public static function groupDoneText(string $code, int $count, string $date, string $link, string $lang = 'fa'): string
    {
        return Lang::t('group_done', $lang, [
            'CODE'  => $code,
            'COUNT' => $count,
            'DATE'  => $date,
            'LINK'  => $link,
        ]);
    }

    public static function groupDoneKeyboard(string $code, string $lang = 'fa'): string
    {
        return Keyboard::inline([
            [
                ['text' => Lang::t('btn_send_channel', $lang), 'callback_data' => "send|{$code}"],
                ['text' => Lang::t('btn_adv_send', $lang), 'callback_data' => "advsend|{$code}"],
            ],
            [
                ['text' => Lang::t('btn_inline_pass', $lang), 'callback_data' => "password|{$code}"],
                ['text' => Lang::t('btn_inline_slug', $lang), 'callback_data' => "setslug|{$code}"],
            ],
            [
                ['text' => Lang::t('btn_inline_sched', $lang), 'callback_data' => 'sched_ch_ask'],
            ],
        ]);
    }
}
