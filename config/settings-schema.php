<?php
declare(strict_types=1);

/**
 * متادیتای تنظیمات — پنل متادیتا-محور (دوزبانه FA + EN)
 */
return [

    'like_active' => [
        'type' => 'toggle', 'label' => 'لایک', 'toggle_cb' => 'liketoggle',
        'kb' => 'like', 'edit_markup' => true,
        'on_msg' => '✅ لایک فعال شد', 'off_msg' => '❌ لایک غیرفعال شد',
        'on_msg_key' => 'schema_like_on', 'off_msg_key' => 'schema_like_off',
    ],
    'antispam' => [
        'type' => 'toggle', 'label' => 'انتی‌اسپم', 'toggle_cb' => 'spamtoggle',
        'kb' => 'spam',
        'on_msg' => '✅ انتی اسپم روشن شد', 'off_msg' => '❌ انتی اسپم خاموش شد',
        'on_msg_key' => 'schema_spam_on', 'off_msg_key' => 'schema_spam_off',
    ],
    'top_active' => [
        'type' => 'toggle', 'label' => 'پر دانلودترین‌ها', 'toggle_cb' => 'toptoggle',
        'kb' => 'top',
        'on_msg' => '✅ فعال شد', 'off_msg' => '❌ غیرفعال شد',
        'on_msg_key' => 'schema_top_on', 'off_msg_key' => 'schema_top_off',
    ],
    'seen_active' => [
        'type' => 'toggle', 'label' => 'قفل سین پست', 'toggle_cb' => 'seentoggle',
        'kb' => 'seen',
        'on_msg' => '✅ قفل سین فعال شد', 'off_msg' => '❌ قفل سین غیرفعال شد',
        'on_msg_key' => 'schema_seen_on', 'off_msg_key' => 'schema_seen_off',
        'require' => 'seen_channel', 'require_msg' => 'ابتدا چنل سین را تنظیم کنید!',
        'require_msg_key' => 'schema_seen_require',
    ],
    'contact_active' => [
        'type' => 'toggle', 'label' => 'ارتباط با ما', 'toggle_cb' => 'contacttoggle',
        'kb' => 'contact',
        'on_msg' => '✅ فعال شد', 'off_msg' => '❌ غیرفعال شد',
        'on_msg_key' => 'schema_contact_on', 'off_msg_key' => 'schema_contact_off',
    ],
    'inline_active' => [
        'type' => 'toggle', 'label' => 'جستجوی اینلاین', 'toggle_cb' => 'inlinetoggle',
        'kb' => 'inline',
        'on_msg' => '✅ جستجوی اینلاین فعال شد', 'off_msg' => '❌ جستجوی اینلاین غیرفعال شد',
        'on_msg_key' => 'schema_inline_on', 'off_msg_key' => 'schema_inline_off',
    ],

    'left_active' => [
        'type' => 'toggle', 'label' => 'پیام لفت', 'toggle_text' => '📴 پیام لفت',
        'toggle_text_key' => 'btn_left_msg',
        'ownerOnly' => true,
        'on_msg' => '✅ ارسال پیام پس از خروج کاربر از چنل فعال شد.',
        'off_msg' => '❌ ارسال پیام پس از خروج کاربر غیرفعال شد.',
        'on_msg_key' => 'schema_left_on', 'off_msg_key' => 'schema_left_off',
    ],
    'shortlink' => [
        'type' => 'toggle', 'label' => 'کوتاه‌کننده لینک', 'toggle_text' => '🔗 لینک کوتاه',
        'toggle_text_key' => 'btn_shortlink',
        'on_msg' => '✅ کوتاه‌کننده لینک (ضد فیلتر) روشن شد.', 'off_msg' => '❌ کوتاه‌کننده لینک خاموش شد.',
        'on_msg_key' => 'schema_shortlink_on', 'off_msg_key' => 'schema_shortlink_off',
    ],
    'caption_clean' => [
        'type' => 'toggle', 'label' => 'پاک‌سازی کپشن', 'toggle_text' => '🧹 پاک‌سازی کپشن',
        'toggle_text_key' => 'btn_caption_clean',
        'on_msg' => '✅ پاک‌سازی خودکار لینک و @ آیدی از کپشن آپلودها فعال شد.',
        'off_msg' => '❌ پاک‌سازی خودکار کپشن غیرفعال شد.',
        'on_msg_key' => 'schema_capclean_on', 'off_msg_key' => 'schema_capclean_off',
    ],

    'del_time' => [
        'type' => 'number', 'label' => 'زمان تایمر حذف (ثانیه)',
        'inc_cb' => 'deladd', 'dec_cb' => 'deldel', 'min' => 1, 'step' => 1,
        'kb' => 'delTimer', 'min_msg' => 'مقدار نمی‌تواند از 1 کمتر باشد',
        'min_msg_key' => 'schema_min_1',
    ],
    'antispam_time' => [
        'type' => 'number', 'label' => 'فاصله انتی‌اسپم (ثانیه)',
        'inc_cb' => 'spamadd', 'dec_cb' => 'spamdel', 'min' => 1, 'step' => 1,
        'kb' => 'spam', 'min_msg' => 'مقدار نمی‌تواند از 1 کمتر باشد',
        'min_msg_key' => 'schema_min_1',
    ],
    'top_limit' => [
        'type' => 'number', 'label' => 'تعداد لیست برترین‌ها',
        'inc_cb' => 'topadd', 'dec_cb' => 'topdel', 'min' => 1, 'step' => 1,
        'kb' => 'top', 'min_msg' => 'مقدار نمی‌تواند از 1 کمتر باشد',
        'min_msg_key' => 'schema_min_1',
    ],
    'seen_time' => [
        'type' => 'number', 'label' => 'تایم سین پست (ثانیه)',
        'inc_cb' => 'seentimeadd', 'dec_cb' => 'seentimedel', 'min' => 10, 'step' => 10,
        'kb' => 'seen', 'min_msg' => 'حداقل مقدار 10 ثانیه است',
        'min_msg_key' => 'schema_min_10_sec',
    ],

    'del_mode' => [
        'type' => 'enum', 'label' => 'حالت تایمر رسانه',
        'values' => ['off', 'delete', 'edit'],
        'labels' => ['off' => '❌ خاموش', 'delete' => '🗑 حذف پیام', 'edit' => '✏️ ویرایش به اطلاعیه'],
        'label_keys' => ['off' => 'del_mode_off', 'delete' => 'del_mode_delete', 'edit' => 'del_mode_edit'],
        'cycle_cb' => 'delmode', 'kb' => 'delTimer',
    ],
    'ad_position' => [
        'type' => 'enum', 'label' => 'جایگاه تبلیغ',
        'values' => ['after', 'before'],
        'labels' => ['after' => 'بعد از فایل', 'before' => 'قبل از فایل'],
        'label_keys' => ['after' => 'ad_pos_after', 'before' => 'ad_pos_before'],
        'cycle_cb' => 'adpos', 'kb' => 'ads', 'edit_markup' => true,
    ],

    'start_text' => [
        'type' => 'text', 'label' => 'متن استارت', 'button' => '📝 تنظیم متن استارت',
        'button_key' => 'btn_text_start',
        'hint' => "\n\n💡 می‌توانید از متغیرها استفاده کنید: {NAME} {DATE} {TIME} {BOTUSER} {ID}",
        'hint_key' => 'schema_start_hint',
    ],
    'caption' => [
        'type' => 'text', 'label' => 'متن کپشن', 'button' => '🔖 تنظیم متن کپشن',
        'button_key' => 'btn_text_caption',
    ],
    'lefts' => [
        'type' => 'text', 'label' => 'متن لفت', 'button' => '🔖 تنظیم متن لفت',
        'button_key' => 'btn_text_lefts',
    ],
    'getfile' => [
        'type' => 'text', 'label' => 'متن دکمه دریافت فایل', 'button' => '📝 تنظیم متن دریافت فایل',
        'button_key' => 'btn_text_getfile',
    ],
    'offline_text' => [
        'type' => 'text', 'label' => 'متن خاموشی ربات', 'button' => '🔕 تنظیم متن خاموشی',
        'button_key' => 'btn_text_offline',
    ],
];
