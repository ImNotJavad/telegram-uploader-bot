<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۲ — جدول file_likes و انتقال لایک‌های JSON قدیمی */
return static function (Database $db): void {
    $db->query("
        CREATE TABLE IF NOT EXISTS file_likes (
            file_id BIGINT NOT NULL,
            user_id BIGINT NOT NULL,
            created INT NOT NULL,
            PRIMARY KEY (file_id, user_id)
        )
    ");

    $hasFiles = false;
    try {
        $db->query('SELECT 1 FROM files LIMIT 1');
        $hasFiles = true;
    } catch (\Throwable) {
    }

    if ($hasFiles) {
        $rows = $db->select('files', ['id', 'likers'], ['likers[!]' => null]);
        $now = time();
        foreach ($rows as $row) {
            $likerIds = json_decode((string)($row['likers'] ?? ''), true);
            if (!is_array($likerIds)) {
                continue;
            }
            $fileId = (int)$row['id'];
            foreach ($likerIds as $uid) {
                $uid = (int)$uid;
                if ($fileId <= 0 || $uid <= 0) {
                    continue;
                }
                try {
                    $db->insert('file_likes', [
                        'file_id' => $fileId,
                        'user_id' => $uid,
                        'created' => $now,
                    ]);
                } catch (\Throwable) {
                }
            }
        }
    }

    try {
        $db->query('CREATE INDEX idx_users_ban ON users (ban)');
    } catch (\Throwable) {
    }
};
