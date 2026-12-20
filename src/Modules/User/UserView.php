<?php
declare(strict_types=1);

namespace Uploderbot\Modules\User;

use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * View سمت کاربر — همه متن‌ها و کیبوردهای سمت کاربر با پشتیبانی کامل دوزبانه (FA/EN)
 */
final class UserView
{
    public const string NOT_FOUND          = '❌ کاربر گرامی این رسانه در ربات موجود نیست.';
    public const string EXPIRED            = '⏳ مهلت دریافت این رسانه به پایان رسیده است.';
    public const string LIMIT_REACHED      = '😕 متاسفم، محدودیت دانلود این رسانه به پایان رسیده است.';
    public const string PASSWORD_PROMPT    = '🔑 لطفا پسورد رسانه را وارد کنید:';
    public const string PASSWORD_WRONG     = '❌ پسورد اشتباه است. لطفا مجدد تلاش کنید یا روی «🔙 بازگشت» بزنید.';
    public const string JOIN_PROMPT        = '👇 لطفا در کانال های پایین عضو شوید و سپس بر روی دکمه «عضو شدم» کلیک کنید.';
    public const string SEEN_WAIT_ALERT    = '⏳ لطفا پست ها را به آرامی مشاهده کنید و تا پایان تایم صبر کنید';
    public const string SEEN_STILL_WAITING = '⏳ لطفا چند لحظه دیگر دکمه را بزنید؛ تایم شما هنوز کامل نشده است.';
    public const string SEEN_CONFIRM_BTN   = '✅ مشاهده کردم';
    public const string SEND_ONE_FAILED    = '⚠️ یک رسانه ارسال نشد؛ لطفا مجدد تلاش کنید.';
    public const string SEND_ERROR         = '❌ خطا در ارسال رسانه. لطفا بعدا تلاش کنید.';
    public const string TOP_EMPTY          = '❌ هنوز رسانه‌ای آپلود نشده است.';
    public const string TOP_HEADER         = '🔰 لیست پر دانلود ترین رسانه ها:' . "\n\n";
    public const string CONTACT_ASK        = '💬 پیام خود را بنویسید تا برای پشتیبانی ارسال شود.';
    public const string CONTACT_SENT       = '✅ پیام شما برای پشتیبانی ارسال شد.';
    public const string FALLBACK_START     = 'سلام 👋';
    public const string JOIN_DEFAULT_START = 'به ربات خوش آمدید.';
    public const string BOT_OFF            = '❌ ربات فعلا خاموش است.';
    public const string BANNED             = '❌ شما از ربات مسدود شده اید.';
    public const string SPAM_TEMP_MUTED    = '⏳ به دلیل ارسال پیام‌های مکرر، به مدت ۵ دقیقه محدود شدید.';
    public const string SPAM_AUTO_BANNED   = '⛔ به دلیل اسپم مکرر، دسترسی شما مسدود شد.';
    public const string LEFT_DEFAULT       = '❗️ کاربر گرامی شما از کانال ما خارج شده اید. برای دریافت فایل‌ها باید مجدد عضو شوید.';
    public const string LEFT_JOIN_BTN      = 'عضویت در کانال';
    public const string CALLBACK_EXPIRED   = '⏳ این دکمه منقضی شده یا معتبر نیست.';
    public const string LIKE_DUPLICATE     = 'شما قبلا به این رسانه واکنش داده اید 😊';
    public const string LIKE_NOT_FOUND     = '❌ رسانه یافت نشد';

    public static function editNotice(int $seconds, string $lang = 'fa'): string
    {
        return Lang::t('edit_notice', $lang, ['SEC' => $seconds]);
    }

    public static function deleteNotice(int $seconds, string $lang = 'fa'): string
    {
        return Lang::t('delete_notice', $lang, ['SEC' => $seconds]);
    }

    public static function seenPrompt(string $link, string $lang = 'fa'): string
    {
        return Lang::t('seen_prompt', $lang, ['LINK' => $link]);
    }

    public static function likeFeedback(bool $isLike, string $lang = 'fa'): string
    {
        return Lang::t($isLike ? 'liked' : 'disliked', $lang);
    }

    public static function contactNotify(int $userId, string $firstName, string $lang = 'fa'): string
    {
        $safeName = htmlspecialchars($firstName, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return Lang::t('contact_notify', $lang, ['UID' => $userId, 'NAME' => $safeName]);
    }

    public static function topItem(int $index, string $link, int $downloads, string $lang = 'fa'): string
    {
        return Lang::t('top_item', $lang, [
            'NUM'       => $index + 1,
            'LINK'      => $link,
            'DOWNLOADS' => $downloads,
        ]);
    }

    /** @param array<int, array<int, string|array<string, string>>> $userButtons */
    public static function mainKeyboard(
        array $userButtons,
        bool $topActive,
        bool $contactActive,
        bool $isAdmin = false,
        bool $publicUpload = false,
        string $lang = 'fa',
    ): string {
        $rows = [];
        $topFa = Lang::t('btn_top_downloads', 'fa');
        $topLoc = Lang::t('btn_top_downloads', $lang);
        foreach ($userButtons as $row) {
            if (in_array($topFa, $row, true)) {
                if (!$topActive) {
                    continue;
                }
                $rows[] = array_map(
                    static fn (string|array $item): string|array => $item === $topFa ? $topLoc : $item,
                    $row
                );
                continue;
            }
            $rows[] = $row;
        }
        if ($publicUpload) {
            $rows[] = [
                ['text' => Lang::t('btn_pub_upload', $lang)],
                ['text' => Lang::t('btn_my_files', $lang)],
            ];
        }
        $rows[] = [
            ['text' => Lang::t('btn_favorites', $lang)],
            ['text' => Lang::t('btn_history', $lang)],
        ];
        $rows[] = [
            ['text' => Lang::t('btn_categories', $lang)],
            ['text' => Lang::t('btn_language', $lang)],
        ];
        if ($contactActive) {
            $rows[] = [
                ['text' => Lang::t('btn_contact', $lang)],
                ['text' => Lang::t('btn_support_menu', $lang)],
            ];
        }
        if ($isAdmin) {
            $rows[] = [['text' => Lang::t('btn_enter_panel', $lang)]];
        }
        if ($rows === []) {
            $rows[] = Keyboard::homeRow();
        }
        return Keyboard::reply($rows);
    }

    public static function seenConfirmKeyboard(string $lang = 'fa'): string
    {
        return Keyboard::reply([[['text' => Lang::t('btn_seen_confirm', $lang)]]]);
    }

    public static function likeKeyboard(int $rowId, int $likes, int $dislikes, string $code = '', string $lang = 'fa'): string
    {
        $rows = [[
            ['text' => "👍 {$likes}", 'callback_data' => "like|{$rowId}"],
            ['text' => "👎 {$dislikes}", 'callback_data' => "dislike|{$rowId}"],
        ]];
        if ($code !== '') {
            $rows[] = [
                ['text' => Lang::t('fav_btn_short', $lang), 'callback_data' => "fav|{$code}"],
                ['text' => Lang::t('report_btn_short', $lang), 'callback_data' => "report|{$code}"],
            ];
        }
        return Keyboard::inline($rows);
    }
}
