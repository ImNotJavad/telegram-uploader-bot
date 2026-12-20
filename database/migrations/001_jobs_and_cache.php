<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۱ — جداول jobs و cache و انتقال داده‌های قدیمی senders/deletions */
return static function (Database $db): void {
    $isMysql = $db->driver() === 'mysql';
    $pk = $isMysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';

    $db->query("
        CREATE TABLE IF NOT EXISTS jobs (
            id       {$pk},
            type     VARCHAR(30) NOT NULL,
            payload  TEXT NOT NULL,
            due_at   INT NOT NULL,
            status   VARCHAR(10) NOT NULL DEFAULT 'pending',
            attempts INT NOT NULL DEFAULT 0,
            created  INT NOT NULL
        )
    ");

    $db->query("
        CREATE TABLE IF NOT EXISTS cache (
            `key`   VARCHAR(190) NOT NULL PRIMARY KEY,
            value   TEXT NOT NULL,
            expires INT NOT NULL
        )
    ");

    $tableExists = static function (string $table) use ($db): bool {
        try {
            $db->query("SELECT 1 FROM `{$table}` LIMIT 1");
            return true;
        } catch (\Throwable) {
            return false;
        }
    };

    if ($tableExists('senders')) {
        $row = $db->first('senders', '*', ['id' => 1]);
        if ($row !== null && ($row['active'] ?? '') === 'yes' && !empty($row['mode'])) {
            $offsetCol = isset($row['offset_num']) ? 'offset_num' : 'offset';
            $db->insert('jobs', [
                'type'    => 'broadcast',
                'payload' => json_encode([
                    'mode'       => (string)$row['mode'],
                    'from_chat'  => (int)$row['from_chat'],
                    'message_id' => (int)$row['message_id'],
                    'offset'     => (int)($row[$offsetCol] ?? 0),
                    'ok'         => (int)($row['ok_count'] ?? 0),
                    'fail'       => (int)($row['fail_count'] ?? 0),
                ], JSON_UNESCAPED_UNICODE),
                'due_at'   => time(),
                'status'   => 'pending',
                'attempts' => 0,
                'created'  => time(),
            ]);
        }
        $db->query('DROP TABLE IF EXISTS `senders`');
    }

    if ($tableExists('deletions')) {
        $rows = $db->select('deletions', '*');
        foreach ($rows as $row) {
            $db->insert('jobs', [
                'type'    => ($row['action'] ?? 'delete') === 'edit' ? 'edit_notice' : 'delete_message',
                'payload' => json_encode([
                    'chat_id'    => (int)$row['chat_id'],
                    'message_id' => (int)$row['message_id'],
                ]),
                'due_at'   => (int)$row['due_at'],
                'status'   => 'pending',
                'attempts' => 0,
                'created'  => time(),
            ]);
        }
        $db->query('DROP TABLE IF EXISTS `deletions`');
    }

    $db->query("
        UPDATE settings
        SET ad_active = CASE ad_active WHEN 'yes' THEN 'on' WHEN 'no' THEN 'off' ELSE ad_active END
        WHERE ad_active IN ('yes', 'no')
    ");
};
