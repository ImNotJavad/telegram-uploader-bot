<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۱۱ — آپلود عمومی، سهمیه روزانه، تایید ادمین و VIP */
return static function (Database $db): void {
    foreach ([
        "ALTER TABLE settings ADD COLUMN public_upload VARCHAR(10) DEFAULT 'off'",
        'ALTER TABLE settings ADD COLUMN daily_quota INT NOT NULL DEFAULT 5',
        'ALTER TABLE settings ADD COLUMN vip_quota INT NOT NULL DEFAULT 50',
        "ALTER TABLE settings ADD COLUMN moderation_active VARCHAR(10) DEFAULT 'off'",
        'ALTER TABLE bundles ADD COLUMN uploader_id BIGINT DEFAULT NULL',
        "ALTER TABLE bundles ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT 'approved'",
        'ALTER TABLE bundles ADD COLUMN created_ts INT NOT NULL DEFAULT 0',
        'ALTER TABLE users ADD COLUMN vip_until INT NOT NULL DEFAULT 0',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
    foreach ([
        'CREATE INDEX idx_bundles_uploader ON bundles (uploader_id, created_ts)',
        'CREATE INDEX idx_bundles_status ON bundles (status)',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
};
