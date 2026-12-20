<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۹ — قفل رفرال سراسری و ایندکس‌های کارایی */
return static function (Database $db): void {
    try {
        $db->query('ALTER TABLE settings ADD COLUMN ref_lock_min INT NOT NULL DEFAULT 0');
    } catch (\Throwable) {
    }
    foreach ([
        'CREATE INDEX idx_jobs_status_created ON jobs (status, created)',
        'CREATE INDEX idx_users_created ON users (created)',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
};
