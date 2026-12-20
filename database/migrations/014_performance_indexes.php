<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۱۴ — ایندکس‌های کارایی برای کاربران VIP، آمار بازه‌ای، تاریخچه دانلود، کش و رفرال */
return static function (Database $db): void {
    foreach ([
        'CREATE INDEX idx_users_vip_until ON users (vip_until)',
        'CREATE INDEX idx_bundles_created_uploader ON bundles (created_ts, uploader_id)',
        'CREATE INDEX idx_cache_expires ON cache (expires)',
        'CREATE INDEX idx_ref_referrer ON referrals (referrer_id)',
        'CREATE INDEX idx_dl_history_time_user ON download_history (downloaded_at, user_id)',
    ] as $sql) {
        try {
            $db->query($sql);
        } catch (\Throwable) {
        }
    }
};
