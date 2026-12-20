<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۱۰ — گروه لاگ، کانال ذخیره و سیستم تیکتینگ و گزارش */
return static function (Database $db): void {
    $isMysql = $db->driver() === 'mysql';
    $pk = $isMysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    foreach ([
        'ALTER TABLE settings ADD COLUMN log_group VARCHAR(100) DEFAULT NULL',
        'ALTER TABLE settings ADD COLUMN storage_channel VARCHAR(100) DEFAULT NULL',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }

    $db->query("
        CREATE TABLE IF NOT EXISTS tickets (
            id          {$pk},
            user_id     BIGINT NOT NULL,
            category    VARCHAR(20) NOT NULL DEFAULT 'support',
            target_code VARCHAR(32) DEFAULT NULL,
            status      VARCHAR(20) NOT NULL DEFAULT 'open',
            created_at  INT NOT NULL,
            updated_at  INT NOT NULL
        ){$engine}
    ");
    $db->query("
        CREATE TABLE IF NOT EXISTS ticket_messages (
            id           {$pk},
            ticket_id    INT NOT NULL,
            sender_id    BIGINT NOT NULL,
            sender_role  VARCHAR(10) NOT NULL DEFAULT 'user',
            message_text TEXT DEFAULT NULL,
            file_id      VARCHAR(200) DEFAULT NULL,
            file_type    VARCHAR(20) DEFAULT NULL,
            created_at   INT NOT NULL
        ){$engine}
    ");
    foreach ([
        'CREATE INDEX idx_tickets_user_status ON tickets (user_id, status)',
        'CREATE INDEX idx_tickets_status_updated ON tickets (status, updated_at)',
        'CREATE INDEX idx_ticket_msgs_ticket ON ticket_messages (ticket_id, id)',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
};
