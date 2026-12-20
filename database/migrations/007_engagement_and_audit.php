<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۷ — علاقه‌مندی‌ها، تاریخچه دانلود، تگ‌ها، UTM، رفرال، لاگ ادمین، زبان و سطح دسترسی ساب‌ادمین */
return static function (Database $db): void {
    $isMysql = $db->driver() === 'mysql';
    $pk = $isMysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $db->query("
        CREATE TABLE IF NOT EXISTS user_favorites (
            id          {$pk},
            user_id     BIGINT NOT NULL,
            bundle_code VARCHAR(32) NOT NULL,
            created_at  INT NOT NULL
        ){$engine}
    ");
    try {
        $db->query('CREATE UNIQUE INDEX idx_fav_user_code ON user_favorites (user_id, bundle_code)');
    } catch (\Throwable) {
    }

    $db->query("
        CREATE TABLE IF NOT EXISTS download_history (
            id            {$pk},
            user_id       BIGINT NOT NULL,
            bundle_code   VARCHAR(32) NOT NULL,
            downloaded_at INT NOT NULL
        ){$engine}
    ");
    try {
        $db->query('CREATE INDEX idx_dl_history_user ON download_history (user_id, downloaded_at)');
    } catch (\Throwable) {
    }

    $db->query("
        CREATE TABLE IF NOT EXISTS bundle_tags (
            id          {$pk},
            bundle_code VARCHAR(32) NOT NULL,
            tag         VARCHAR(64) NOT NULL
        ){$engine}
    ");
    try {
        $db->query('CREATE UNIQUE INDEX idx_bundle_tag ON bundle_tags (bundle_code, tag)');
    } catch (\Throwable) {
    }

    $db->query("
        CREATE TABLE IF NOT EXISTS utm_links (
            id         {$pk},
            slug       VARCHAR(64) NOT NULL,
            label      VARCHAR(128) NOT NULL,
            clicks     INT NOT NULL DEFAULT 0,
            created_by BIGINT NOT NULL,
            created_at INT NOT NULL
        ){$engine}
    ");
    try {
        $db->query('CREATE UNIQUE INDEX idx_utm_slug ON utm_links (slug)');
    } catch (\Throwable) {
    }

    $db->query("
        CREATE TABLE IF NOT EXISTS referrals (
            id          {$pk},
            referrer_id BIGINT NOT NULL,
            referred_id BIGINT NOT NULL,
            created_at  INT NOT NULL
        ){$engine}
    ");
    try {
        $db->query('CREATE UNIQUE INDEX idx_ref_pair ON referrals (referred_id)');
    } catch (\Throwable) {
    }

    $db->query("
        CREATE TABLE IF NOT EXISTS audit_logs (
            id         {$pk},
            admin_id   BIGINT NOT NULL,
            action     VARCHAR(64) NOT NULL,
            target     VARCHAR(128) NOT NULL DEFAULT '',
            details    TEXT NOT NULL DEFAULT '',
            created_at INT NOT NULL
        ){$engine}
    ");
    try {
        $db->query('CREATE INDEX idx_audit_admin ON audit_logs (admin_id, created_at)');
    } catch (\Throwable) {
    }

    foreach (["ALTER TABLE users ADD COLUMN lang VARCHAR(5) DEFAULT 'fa'", 'ALTER TABLE users ADD COLUMN ref_by BIGINT DEFAULT NULL'] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
    try {
        $db->query('ALTER TABLE admins ADD COLUMN permissions TEXT DEFAULT NULL');
    } catch (\Throwable) {
    }
};
