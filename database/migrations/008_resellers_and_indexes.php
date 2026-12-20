<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۸ — وضعیت نماینده (reseller) و ایندکس‌های تکمیلی */
return static function (Database $db): void {
    try {
        $db->query('ALTER TABLE users ADD COLUMN is_reseller TINYINT(1) NOT NULL DEFAULT 0');
    } catch (\Throwable) {
    }
    foreach ([
        'CREATE INDEX idx_jobs_status_created ON jobs (status, created)',
        'CREATE INDEX idx_audit_created ON audit_logs (created_at)',
        'CREATE INDEX idx_users_created ON users (created)',
        'CREATE INDEX idx_users_reseller ON users (is_reseller)',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
};
