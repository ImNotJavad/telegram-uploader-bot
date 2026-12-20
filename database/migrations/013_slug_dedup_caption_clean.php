<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۱۳ — نام‌گذاری سفارشی (slug)، تشخیص فایل تکراری و پاک‌سازی کپشن */
return static function (Database $db): void {
    foreach ([
        'ALTER TABLE bundles ADD COLUMN slug VARCHAR(64) DEFAULT NULL',
        'ALTER TABLE bundle_items ADD COLUMN file_unique_id VARCHAR(128) DEFAULT NULL',
        "ALTER TABLE settings ADD COLUMN caption_clean VARCHAR(10) DEFAULT 'off'",
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
    foreach ([
        'CREATE UNIQUE INDEX idx_bundles_slug ON bundles (slug)',
        'CREATE INDEX idx_items_unique_id ON bundle_items (file_unique_id)',
        'CREATE INDEX idx_dl_history_time_user ON download_history (downloaded_at, user_id)',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
};
