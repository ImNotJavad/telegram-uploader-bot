<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Settings;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * View پنل ادمین — ساختار صفحات و کیبوردهای پنل (دوزبانه کامل FA + EN)
 */
final class PanelView
{
    public const string HOME_TEXT             = '💎 ادمین عزیز به پنل ربات خوش اومدید';
    public const string OWNER_ONLY_MSG        = 'این بخش فقط مخصوص ادمین‌های اصلی است.';
    public const string OWNER_ONLY_MSG_ADMIN  = 'ادمین عزیز؛ این بخش فقط مخصوص ادمین‌های اصلی است.';
    public const string OWNER_ONLY_DENY       = '❌ این بخش فقط مخصوص ادمین‌های اصلی است.';
    public const string BACK_LABEL            = '🔙 بازگشت';

    public const array HOME_ROWS = [
        ['📊 آمار ربات'],
        ['📥 رسانه‌ها', '📝 متن‌ها'],
        ['🔐 قفل‌ها', '⚙️ تنظیمات'],
        ['📣 چنل رسانه'],
        ['📢 ارسال همگانی', '👥 ادمین‌ها'],
        ['🚪 خروج از پنل'],
    ];

    public const array HOME_ROW_KEYS = [
        ['btn_stats'],
        ['btn_media', 'btn_texts'],
        ['btn_locks', 'btn_settings'],
        ['btn_channel'],
        ['btn_broadcast', 'btn_admins'],
        ['btn_exit_panel'],
    ];

    public const array HOME_OWNER_ROWS = ['📢 ارسال همگانی', '👥 ادمین‌ها'];
    public const array HOME_OWNER_KEYS = ['btn_broadcast', 'btn_admins'];

    public const array PAGE_LABELS = [
        'media'     => '📥 رسانه‌ها',
        'texts'     => '📝 متن‌ها',
        'locks'     => '🔐 قفل‌ها',
        'settings'  => '⚙️ تنظیمات',
        'channel'   => '📣 چنل رسانه',
        'broadcast' => '📢 ارسال همگانی',
        'admins'    => '👥 ادمین‌ها',
    ];

    public const array PAGE_LABEL_KEYS = [
        'media'     => 'btn_media',
        'texts'     => 'btn_texts',
        'locks'     => 'btn_locks',
        'settings'  => 'btn_settings',
        'channel'   => 'btn_channel',
        'broadcast' => 'btn_broadcast',
        'admins'    => 'btn_admins',
    ];

    public const array OWNER_ONLY_PAGES = ['broadcast', 'admins'];

    public const array PAGES = [
        'media' => [
            'title' => '📥 مدیریت رسانه‌ها',
            'rows' => [
                ['📤 آپلود رسانه', '📂 آپلود گروهی', '📦 آپلود دسته‌جمعی'],
                ['🗂 همه رسانه‌ها', '📖 اطلاعات رسانه'],
                ['✏️ ویرایش بسته', '❌ حذف رسانه'],
                ['🔒 تنظیم پسورد', '🔖 محدودیت دانلود'],
            ],
        ],
        'locks' => [
            'title' => '🔐 مدیریت قفل‌ها',
            'rows' => [
                ['🔐 قفل عضویت چنل'],
                ['👁 قفل سین پست'],
                ['🤝 قفل رفرال', '📴 پیام لفت'],
            ],
            'ownerLabels' => ['📴 پیام لفت'],
        ],
        'settings' => [
            'title' => '⚙️ تنظیمات ربات',
            'rows' => [
                ['♻️ حذف خودکار', '🛡 آنتی‌اسپم'],
                ['🏆 پر دانلودترین‌ها', '👍 مدیریت لایک'],
                ['🔗 لینک کوتاه', '🧹 پاک‌سازی کپشن'],
                ['📑 تنظیمات تبلیغ', '🔗 لینک‌های UTM'],
                ['💬 ارتباط با ما', '🎫 تیکت‌ها'],
                ['📤 آپلود عمومی'],
                ['🔺 روشن کردن', '🔻 خاموش کردن'],
            ],
            'ownerLabels' => ['🔺 روشن کردن', '🔻 خاموش کردن'],
        ],
        'broadcast' => [
            'title' => '📢 ارسال همگانی به کاربران',
            'rows' => [
                ['✏️ ارسال به کاربران', '🖌 فروارد به کاربران'],
                ['♻️ لغو عملیات ارسال'],
            ],
        ],
        'admins' => [
            'title' => '👥 مدیریت ادمین‌ها',
            'rows' => [
                ['🧑‍🔧 تنظیمات ادمین'],
                ['🛡 دسترسی ادمین‌ها', '📋 گزارش فعالیت‌ها'],
                ['🤝 مدیریت نمایندگان', '💎 مدیریت VIP'],
                ['❌ مسدود کردن', '✅ آزادسازی'],
            ],
        ],
    ];

    public const array PAGE_KEYS = [
        'media' => [
            'title' => 'page_title_media',
            'rows' => [
                ['btn_upload_single', 'btn_upload_group', 'btn_upload_bulk'],
                ['btn_list_media', 'btn_media_info'],
                ['btn_edit_bundle', 'btn_delete_media'],
                ['btn_set_password', 'btn_max_dl'],
            ],
        ],
        'locks' => [
            'title' => 'page_title_locks',
            'rows' => [
                ['btn_lock_channel'],
                ['btn_lock_seen'],
                ['btn_lock_ref', 'btn_left_msg'],
            ],
            'ownerKeys' => ['btn_left_msg'],
        ],
        'settings' => [
            'title' => 'page_title_settings',
            'rows' => [
                ['btn_auto_del', 'btn_antispam'],
                ['btn_top_settings', 'btn_like_settings'],
                ['btn_shortlink', 'btn_caption_clean'],
                ['btn_ads_settings', 'btn_utm_links'],
                ['btn_contact', 'btn_tickets'],
                ['btn_pub_settings'],
                ['btn_bot_on', 'btn_bot_off'],
            ],
            'ownerKeys' => ['btn_bot_on', 'btn_bot_off'],
        ],
        'broadcast' => [
            'title' => 'page_title_broadcast',
            'rows' => [
                ['btn_bc_copy', 'btn_bc_forward'],
                ['btn_bc_cancel'],
            ],
        ],
        'admins' => [
            'title' => 'page_title_admins',
            'rows' => [
                ['btn_admin_settings'],
                ['btn_rbac', 'btn_audit_log'],
                ['btn_resellers', 'btn_vip'],
                ['btn_ban', 'btn_unban'],
            ],
        ],
    ];

    public const string CONTACT_PM_ASK        = '👤 لطفا آیدی عددی کاربر را ارسال کنید.';
    public const string CONTACT_PM_INVALID_ID = '❌ لطفا فقط اعداد لاتین بفرستید.';
    public const string CONTACT_PM_NO_USER    = '❌ این کاربر ربات را استارت نکرده است.';
    public const string CONTACT_PM_TEXT_ASK   = '💬 لطفا پیام خود را بفرستید (متن یا رسانه).';
    public const string CONTACT_PM_FAILED     = '❌ ارسال ناموفق بود (احتمالا کاربر ربات را بلاک کرده).';

    /** @return array<int, string> */
    public static function allLabels(string $lang = 'fa'): array
    {
        $labels = [];
        foreach (self::HOME_ROW_KEYS as $row) {
            foreach ($row as $k) {
                $labels[] = Lang::t($k, $lang);
            }
        }
        foreach (self::PAGE_KEYS as $page) {
            foreach ($page['rows'] as $row) {
                foreach ($row as $k) {
                    $labels[] = Lang::t($k, $lang);
                }
            }
        }
        foreach (self::PAGE_LABEL_KEYS as $k) {
            $labels[] = Lang::t($k, $lang);
        }
        return array_values(array_unique($labels));
    }

    /** @param array<int, array<int, string>> $rows */
    private static function keysToReply(array $rows, string $lang): string
    {
        return Keyboard::reply(array_map(
            static fn (array $row): array => array_map(
                static fn (string $key): array => ['text' => Lang::t($key, $lang)],
                $row
            ),
            $rows
        ));
    }

    /**
     * @param array<int, array<int, string>> $rows
     * @param array<int, string> $ownerKeys
     * @return array<int, array<int, string>>
     */
    private static function withoutOwnerKeys(array $rows, array $ownerKeys): array
    {
        $result = [];
        foreach ($rows as $row) {
            $kept = array_values(array_diff($row, $ownerKeys));
            if ($kept !== []) {
                $result[] = $kept;
            }
        }
        return $result;
    }

    public static function homeKeyboard(bool $isOwner, string $lang = 'fa'): string
    {
        $rows = $isOwner ? self::HOME_ROW_KEYS : self::withoutOwnerKeys(self::HOME_ROW_KEYS, self::HOME_OWNER_KEYS);
        return self::keysToReply(array_values($rows), $lang);
    }

    public static function pageTitle(string $page, string $lang = 'fa'): ?string
    {
        return match ($page) {
            'texts'   => Lang::t('page_title_texts', $lang),
            'channel' => Lang::t('page_title_channel', $lang),
            default   => isset(self::PAGE_KEYS[$page]) ? Lang::t((string)self::PAGE_KEYS[$page]['title'], $lang) : null,
        };
    }

    public static function pageKeyboard(string $page, bool $isOwner, string $lang = 'fa'): string
    {
        if ($page === 'texts') {
            return self::textsMenu($lang);
        }
        if ($page === 'channel') {
            return self::mediaChannelMenu($lang);
        }
        $def = self::PAGE_KEYS[$page] ?? null;
        if ($def === null) {
            return self::homeKeyboard($isOwner, $lang);
        }
        $rows = $def['rows'];
        if (!$isOwner && isset($def['ownerKeys'])) {
            $rows = self::withoutOwnerKeys($rows, $def['ownerKeys']);
        }
        $rows[] = ['btn_back'];
        return self::keysToReply($rows, $lang);
    }

    public static function contactPmSent(int $target, string $lang = 'fa'): string
    {
        return Lang::t('contact_pm_sent', $lang, ['UID' => $target]);
    }

    public static function contactReplyKeyboard(int $userId, string $lang = 'fa'): string
    {
        return Keyboard::inline([[['text' => Lang::t('contact_reply_btn', $lang), 'callback_data' => "reply|{$userId}"]]]);
    }

    public static function schemaMenuText(string $kbName, string $lang = 'fa'): string
    {
        $key = match ($kbName) {
            'delTimer' => 'schema_menu_delTimer',
            'spam'     => 'schema_menu_spam',
            'top'      => 'schema_menu_top',
            'seen'     => 'schema_menu_seen',
            'contact'  => 'schema_menu_contact',
            'like'     => 'schema_menu_like',
            'ads'      => 'schema_menu_ads',
            'inline'   => 'schema_menu_inline',
            default    => 'schema_menu_default',
        };
        return Lang::t($key, $lang);
    }

    public static function back(string $lang = 'fa'): string
    {
        return Keyboard::back($lang);
    }

    /** @return array<int, array<int, array<string, mixed>>> */
    private static function stepperRows(int $val, string $decCb, string $incCb, string $caption): array
    {
        return [
            [['text' => '➖', 'callback_data' => $decCb], ['text' => (string)$val, 'callback_data' => 'noop'], ['text' => '➕', 'callback_data' => $incCb]],
            [['text' => $caption . $val, 'callback_data' => 'noop']],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function toggleRow(bool $on, string $cb, string $lang = 'fa'): array
    {
        return [['text' => Lang::t($on ? 'on_label' : 'off_label', $lang), 'callback_data' => $cb]];
    }

    public static function delTimer(Settings $s, string $lang = 'fa'): string
    {
        $mode = (string)$s->get('del_mode', 'off');
        $labels = [
            'off'    => Lang::t('del_mode_off', $lang),
            'delete' => Lang::t('del_mode_delete', $lang),
            'edit'   => Lang::t('del_mode_edit', $lang),
        ];
        $rows = array_merge(
            [[['text' => $labels[$mode] ?? $mode, 'callback_data' => 'delmode']]],
            self::stepperRows($s->int('del_time', 30), 'deldel', 'deladd', Lang::t('del_timer_caption', $lang)),
            [[['text' => Lang::t('del_timer_hint', $lang), 'callback_data' => 'noop']]]
        );
        return Keyboard::inline($rows);
    }

    public static function spam(Settings $s, string $lang = 'fa'): string
    {
        return Keyboard::inline(array_merge(
            [self::toggleRow($s->flag('antispam'), 'spamtoggle', $lang)],
            self::stepperRows($s->int('antispam_time', 1), 'spamdel', 'spamadd', Lang::t('spam_timer_caption', $lang))
        ));
    }

    public static function top(Settings $s, string $lang = 'fa'): string
    {
        return Keyboard::inline(array_merge(
            [self::toggleRow($s->flag('top_active'), 'toptoggle', $lang)],
            self::stepperRows($s->int('top_limit', 20), 'topdel', 'topadd', Lang::t('top_limit_caption', $lang))
        ));
    }

    public static function seen(Settings $s, string $lang = 'fa'): string
    {
        $chRaw = (string)$s->get('seen_channel', '');
        $ch = $chRaw !== '' ? htmlspecialchars($chRaw, ENT_QUOTES | ENT_HTML5, 'UTF-8') : Lang::t('not_set', $lang);
        $rows = array_merge(
            [
                self::toggleRow($s->flag('seen_active'), 'seentoggle', $lang),
                [['text' => Lang::t('seen_ch_btn', $lang, ['CH' => $ch]), 'callback_data' => 'seenchset']],
            ],
            self::stepperRows($s->int('seen_time', 60), 'seentimedel', 'seentimeadd', Lang::t('seen_time_caption', $lang)),
            [[['text' => Lang::t('seen_hint', $lang), 'callback_data' => 'noop']]]
        );
        return Keyboard::inline($rows);
    }

    public static function contact(bool $on, string $lang = 'fa'): string
    {
        return Keyboard::inline([
            self::toggleRow($on, 'contacttoggle', $lang),
            [['text' => Lang::t('contact_pm_btn', $lang), 'callback_data' => 'pmuser']],
        ]);
    }

    public static function like(bool $on, string $lang = 'fa'): string
    {
        return Keyboard::inline([
            self::toggleRow($on, 'liketoggle', $lang),
            [['text' => Lang::t('like_hint', $lang), 'callback_data' => 'noop']],
        ]);
    }

    public static function textsMenu(string $lang = 'fa'): string
    {
        return Keyboard::reply([
            [['text' => Lang::t('btn_text_start', $lang)], ['text' => Lang::t('btn_text_caption', $lang)]],
            [['text' => Lang::t('btn_text_getfile', $lang)], ['text' => Lang::t('btn_text_lefts', $lang)]],
            [['text' => Lang::t('btn_text_offline', $lang)]],
            Keyboard::backRow($lang),
        ]);
    }

    public static function mediaChannelMenu(string $lang = 'fa'): string
    {
        return Keyboard::reply([
            [['text' => Lang::t('btn_ch_get', $lang)]],
            [['text' => Lang::t('btn_ch_set', $lang)], ['text' => Lang::t('btn_ch_del', $lang)]],
            [['text' => Lang::t('btn_ch_list', $lang)]],
            Keyboard::backRow($lang),
        ]);
    }

    public static function lockMenu(string $lang = 'fa'): string
    {
        return Keyboard::inline([
            [
                ['text' => Lang::t('lock_add_ch_btn', $lang), 'callback_data' => 'addchbefor'],
                ['text' => Lang::t('lock_del_ch_btn', $lang), 'callback_data' => 'delchlock'],
            ],
            [['text' => Lang::t('lock_temp_btn', $lang), 'callback_data' => 'templock']],
            [['text' => Lang::t('lock_list_btn', $lang), 'callback_data' => 'listch']],
        ]);
    }

    public static function channelTypeChoice(string $lang = 'fa'): string
    {
        return Keyboard::inline([
            [
                ['text' => Lang::t('lock_public_btn', $lang), 'callback_data' => 'addchlock'],
                ['text' => Lang::t('lock_private_btn', $lang), 'callback_data' => 'privetchannel'],
            ],
            [['text' => Lang::t('btn_back', $lang), 'callback_data' => 'backch']],
        ]);
    }

    public static function tempLockChoice(string $lang = 'fa'): string
    {
        return Keyboard::inline([
            [
                ['text' => Lang::t('lock_timed_btn', $lang), 'callback_data' => 'addtimedlock'],
                ['text' => Lang::t('lock_member_btn', $lang), 'callback_data' => 'addmemberlock'],
            ],
            [['text' => Lang::t('btn_back', $lang), 'callback_data' => 'backch']],
        ]);
    }

    public static function confirmInline(string $noCb, string $yesCb, string $lang = 'fa'): string
    {
        return Keyboard::inline([[
            ['text' => Lang::t('no_btn', $lang), 'callback_data' => $noCb],
            ['text' => Lang::t('yes_btn', $lang), 'callback_data' => $yesCb],
        ]]);
    }

    public static function backInline(string $cb, string $lang = 'fa'): string
    {
        return Keyboard::inline([[['text' => Lang::t('btn_back', $lang), 'callback_data' => $cb]]]);
    }

    public static function adminMenu(string $lang = 'fa'): string
    {
        return Keyboard::inline([
            [['text' => Lang::t('admin_list_btn', $lang), 'callback_data' => 'listadmin']],
            [
                ['text' => Lang::t('admin_add_btn', $lang), 'callback_data' => 'addadmin'],
                ['text' => Lang::t('admin_del_btn', $lang), 'callback_data' => 'deladmin'],
            ],
        ]);
    }

    public static function adsMenu(string $lang = 'fa'): string
    {
        return Keyboard::reply([
            [['text' => Lang::t('btn_ad_enable', $lang)], ['text' => Lang::t('btn_ad_disable', $lang)]],
            [['text' => Lang::t('btn_ad_banner', $lang)], ['text' => Lang::t('btn_ad_delete', $lang)]],
            Keyboard::backRow($lang),
        ]);
    }

    public static function adsPositionInline(string $pos, string $lang = 'fa'): string
    {
        $label = Lang::t($pos === 'before' ? 'ad_pos_btn_before' : 'ad_pos_btn_after', $lang);
        return Keyboard::inline([[['text' => $label, 'callback_data' => 'adpos']]]);
    }

    public static function adsStateText(bool $active, string $banner, bool $hasMedia = false, string $pos = 'after', string $lang = 'fa'): string
    {
        $state = Lang::t($active ? 'active_label' : 'inactive_label', $lang);
        $bannerDisplay = $hasMedia
            ? Lang::t('ad_banner_media', $lang)
            : ($banner !== '' ? htmlspecialchars($banner, ENT_QUOTES | ENT_HTML5, 'UTF-8') : Lang::t('not_set', $lang));
        $posLabel = Lang::t($pos === 'before' ? 'ad_pos_before' : 'ad_pos_after', $lang);
        return Lang::t('ads_state_text', $lang, [
            'STATE'  => $state,
            'POS'    => $posLabel,
            'BANNER' => $bannerDisplay,
        ]);
    }

    public static function inlineToggleKb(bool $on, string $lang = 'fa'): string
    {
        return Keyboard::inline([
            [['text' => Lang::t($on ? 'inline_on_btn' : 'inline_off_btn', $lang), 'callback_data' => 'inlinetoggle']],
        ]);
    }
}
