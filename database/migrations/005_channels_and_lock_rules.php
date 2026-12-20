<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۵ — انقضای بسته، تبلیغ رسانه‌ای قبل/بعد، متن خاموشی، اینلاین ادمین و قفل موقت چنل */
return static function (Database $db): void {
    $isMysql = $db->driver() === 'mysql';
    $pk = $isMysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci' : '';

    foreach ([
        'ALTER TABLE bundles ADD COLUMN expires_at INT DEFAULT NULL',
        'ALTER TABLE settings ADD COLUMN ad_msg_chat BIGINT DEFAULT NULL',
        'ALTER TABLE settings ADD COLUMN ad_msg_id BIGINT DEFAULT NULL',
        "ALTER TABLE settings ADD COLUMN ad_position VARCHAR(10) DEFAULT 'after'",
        'ALTER TABLE settings ADD COLUMN offline_text TEXT',
        "ALTER TABLE settings ADD COLUMN inline_active VARCHAR(10) DEFAULT 'off'",
    ] as $ddl) {
        try {
            $db->query($ddl);
        } catch (\Throwable) {
        }
    }

    $db->query("
        CREATE TABLE IF NOT EXISTS lock_rules (
            id           {$pk},
            channel      VARCHAR(100) NOT NULL,
            kind         VARCHAR(16) NOT NULL,
            expires_at   INT NOT NULL DEFAULT 0,
            target_count INT NOT NULL DEFAULT 0,
            start_joins  INT NOT NULL DEFAULT 0,
            created      INT NOT NULL
        ){$engine}
    ");
    try {
        $db->query('CREATE INDEX idx_lock_rules_kind ON lock_rules (kind, expires_at)');
    } catch (\Throwable) {
    }
};
