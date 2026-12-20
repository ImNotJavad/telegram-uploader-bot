<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۱۲ — رصد فعالیت کاربران و پیام ذخیره شده در کانال */
return static function (Database $db): void {
    foreach ([
        'ALTER TABLE users ADD COLUMN first_name VARCHAR(128) DEFAULT NULL',
        'ALTER TABLE users ADD COLUMN username VARCHAR(64) DEFAULT NULL',
        'ALTER TABLE users ADD COLUMN joined_at INT NOT NULL DEFAULT 0',
        'ALTER TABLE users ADD COLUMN last_seen INT NOT NULL DEFAULT 0',
        'ALTER TABLE users ADD COLUMN is_blocked TINYINT(1) NOT NULL DEFAULT 0',
        'ALTER TABLE users ADD COLUMN left_at INT NOT NULL DEFAULT 0',
        'ALTER TABLE bundle_items ADD COLUMN storage_msg_id BIGINT DEFAULT NULL',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
    foreach ([
        'CREATE INDEX idx_users_last_seen ON users (last_seen)',
        'CREATE INDEX idx_users_joined_at ON users (joined_at)',
        'CREATE INDEX idx_users_blocked ON users (is_blocked)',
        'CREATE INDEX idx_users_left_at ON users (left_at)',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
};
