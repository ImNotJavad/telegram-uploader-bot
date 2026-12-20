<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Media;

use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * قالب‌های متنی و کیبوردهای ماژول مدیریت رسانه (دوزبانه FA + EN)
 */
final class MediaView
{
    public static function deleteChoice(string $lang = 'fa'): string
    {
        return Keyboard::inline([[
            ['text' => Lang::t('media_del_single_btn', $lang), 'callback_data' => 'takdelete'],
            ['text' => Lang::t('media_del_all_btn', $lang), 'callback_data' => 'alldelete'],
        ]]);
    }

    /** @param array<string, mixed> $file */
    public static function mediaInfoText(string $code, int $count, array $file, string $link, string $lang = 'fa'): string
    {
        $rawPass = (string)($file['password'] ?? '');
        $pass = Lang::t($rawPass !== '' ? 'media_info_pass_set' : 'media_info_pass_none', $lang);
        $expTs = (int)($file['expires_at'] ?? 0);
        $expLine = $expTs > 0
            ? Lang::t('media_info_exp_line', $lang, [
                'DATE' => date('Y-m-d H:i', $expTs),
                'TAG'  => $expTs <= time() ? Lang::t('media_info_expired_tag', $lang) : '',
            ])
            : '';
        $slugLine = !empty($file['slug'])
            ? Lang::t('media_info_slug_line', $lang, ['SLUG' => (string)$file['slug']])
            : '';

        return Lang::t('media_info_text', $lang, [
            'CODE'      => $code,
            'SLUG'      => $slugLine,
            'COUNT'     => $count,
            'DOWNLOADS' => (int)($file['downloads'] ?? 0),
            'LIKES'     => (int)($file['likes'] ?? 0),
            'DISLIKES'  => (int)($file['dislikes'] ?? 0),
            'PASS'      => $pass,
            'EXP'       => $expLine,
            'CREATED'   => (string)($file['created'] ?? ''),
            'LINK'      => $link,
        ]);
    }

    public static function mediaInfoKeyboard(string $code, bool $hasPassword, string $lang = 'fa'): string
    {
        $rows = [
            [
                ['text' => Lang::t('media_btn_thumb', $lang), 'callback_data' => "thumb|{$code}"],
                ['text' => Lang::t('media_btn_editcap', $lang), 'callback_data' => "editcap|{$code}"],
            ],
            [
                ['text' => Lang::t('media_btn_expiry', $lang), 'callback_data' => "setexp|{$code}"],
                ['text' => Lang::t('btn_inline_slug', $lang), 'callback_data' => "setslug|{$code}"],
            ],
            [
                ['text' => Lang::t('btn_send_channel', $lang), 'callback_data' => "send|{$code}"],
                ['text' => Lang::t('btn_adv_send', $lang), 'callback_data' => "advsend|{$code}"],
            ],
            [
                ['text' => Lang::t('btn_inline_sched', $lang), 'callback_data' => 'sched_ch_ask'],
            ],
        ];
        if ($hasPassword) {
            $rows[] = [['text' => Lang::t('media_btn_delpass', $lang), 'callback_data' => "delpass|{$code}"]];
        }
        return Keyboard::inline($rows);
    }

    /** @param array<int, array<string, mixed>> $rows */
    public static function mediaListText(array $rows, string $lang = 'fa'): string
    {
        $out = Lang::t('media_list_header', $lang);
        foreach ($rows as $r) {
            $filesCount = (int)$r['files'];
            $filesTag = $filesCount > 1 ? Lang::t('media_list_files_tag', $lang, ['COUNT' => $filesCount]) : '';
            $out .= Lang::t('media_list_item', $lang, [
                'CODE'      => (string)$r['code'],
                'FILES'     => $filesTag,
                'DOWNLOADS' => (int)$r['downloads'],
                'CREATED'   => (string)($r['created'] ?? ''),
            ]);
        }
        return $out;
    }
}
