<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۶ — هش‌کردن پسوردهای اشتراکی رسانه در حالت سکون */
return static function (Database $db): void {
    if ($db->driver() === 'mysql') {
        $db->query('ALTER TABLE bundles MODIFY password VARCHAR(255) DEFAULT NULL');
    }

    $rows = $db->fetchAll("SELECT id, password FROM bundles WHERE password IS NOT NULL AND password != ''");
    foreach ($rows as $row) {
        $stored = (string)($row['password'] ?? '');
        if ($stored === '' || (password_get_info($stored)['algo'] ?? null) !== null) {
            continue;
        }
        $hash = password_hash($stored, PASSWORD_DEFAULT);
        if ($hash === false) {
            throw new \RuntimeException('Unable to hash a legacy media password.');
        }
        $db->update('bundles', ['password' => $hash], ['id' => (int)$row['id']]);
    }
};
