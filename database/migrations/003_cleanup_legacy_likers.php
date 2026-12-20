<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۳ — ایندکس‌های صف و پاک‌سازی ستون قدیمی likers */
return static function (Database $db): void {
    foreach ([
        'CREATE INDEX idx_jobs_due ON jobs (status, due_at)',
        'CREATE INDEX idx_jobs_type_status ON jobs (type, status, id)',
    ] as $ddl) {
        try {
            $db->query($ddl);
        } catch (\Throwable) {
        }
    }
    try {
        $db->query('SELECT 1 FROM files LIMIT 1');
        $db->query('CREATE INDEX idx_files_code_id ON files (code, id)');
        $db->query('UPDATE files SET likers = NULL WHERE likers IS NOT NULL');
    } catch (\Throwable) {
    }
};
