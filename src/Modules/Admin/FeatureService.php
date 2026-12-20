<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Database;
use Uploderbot\Core\Logger;

/**
 * سرویس امکانات پیشرفته: علاقه‌مندی، تاریخچه، تگ، UTM، رفرال، لاگ ادمین، زبان و RBAC
 */
final class FeatureService
{
    public function __construct(
        private readonly Database $db,
        private readonly ?Logger $logger = null,
    ) {}

    // ---------------- Favorites ----------------

    public function toggleFavorite(int $userId, string $code): bool
    {
        $existing = $this->db->first('user_favorites', 'id', ['user_id' => $userId, 'bundle_code' => $code]);
        if ($existing !== null) {
            $this->db->delete('user_favorites', ['id' => (int)$existing['id']]);
            return false;
        }
        $this->db->insert('user_favorites', [
            'user_id'     => $userId,
            'bundle_code' => $code,
            'created_at'  => time(),
        ]);
        return true;
    }

    /** @return array<int, array<string, mixed>> */
    public function listFavorites(int $userId, int $limit = 15): array
    {
        return $this->db->fetchAll(
            'SELECT uf.bundle_code, uf.created_at, b.downloads
             FROM user_favorites uf
             LEFT JOIN bundles b ON b.code = uf.bundle_code
             WHERE uf.user_id = ?
             ORDER BY uf.created_at DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
    }

    // ---------------- Download History ----------------

    public function recordDownload(int $userId, string $code): void
    {
        try {
            $this->db->insert('download_history', [
                'user_id'       => $userId,
                'bundle_code'   => $code,
                'downloaded_at' => time(),
            ]);
        } catch (\Throwable $e) {
            $this->logger?->warnThrottled('feature_record_dl', 'feature: ثبت تاریخچه دانلود ناموفق بود: ' . $e->getMessage(), 60);
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function listHistory(int $userId, int $limit = 15): array
    {
        return $this->db->fetchAll(
            'SELECT dh.bundle_code, dh.downloaded_at, b.downloads
             FROM download_history dh
             LEFT JOIN bundles b ON b.code = dh.bundle_code
             WHERE dh.user_id = ?
             ORDER BY dh.downloaded_at DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
    }

    // ---------------- Tags / Categories ----------------

    public function addTag(string $code, string $tag): void
    {
        $tag = trim($tag);
        if ($tag === '' || $code === '') {
            return;
        }
        try {
            $this->db->insert('bundle_tags', ['bundle_code' => $code, 'tag' => $tag]);
        } catch (\Throwable $e) {
            $this->logger?->debugThrottled('feature_tag', 'feature: addTag skipped: ' . $e->getMessage(), 60);
        }
    }

    public function removeTag(string $code, string $tag): void
    {
        $this->db->delete('bundle_tags', ['bundle_code' => $code, 'tag' => trim($tag)]);
    }

    /** @return array<int, string> */
    public function allTags(): array
    {
        $rows = $this->db->fetchAll('SELECT DISTINCT tag FROM bundle_tags ORDER BY tag ASC LIMIT 30');
        return array_map(static fn (array $r): string => (string)$r['tag'], $rows);
    }

    /** @return array<int, array<string, mixed>> */
    public function bundlesByTag(string $tag, int $limit = 15): array
    {
        return $this->db->fetchAll(
            'SELECT b.code, b.downloads
             FROM bundle_tags bt
             INNER JOIN bundles b ON b.code = bt.bundle_code
             WHERE bt.tag = ?
             ORDER BY b.id DESC LIMIT ' . max(1, $limit),
            [$tag]
        );
    }

    // ---------------- UTM / Tracking Links ----------------

    public function createUtm(string $slug, string $label, int $adminId): bool
    {
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $slug) ?? '';
        if ($slug === '') {
            return false;
        }
        try {
            $this->db->insert('utm_links', [
                'slug'       => $slug,
                'label'      => $label !== '' ? $label : $slug,
                'clicks'     => 0,
                'created_by' => $adminId,
                'created_at' => time(),
            ]);
            return true;
        } catch (\Throwable $e) {
            $this->logger?->debugThrottled('feature_utm', 'feature: createUtm skipped: ' . $e->getMessage(), 60);
            return false;
        }
    }

    public function trackUtm(string $slug): void
    {
        $this->db->query('UPDATE utm_links SET clicks = clicks + 1 WHERE slug = ?', [$slug]);
    }

    /** @return array<int, array<string, mixed>> */
    public function listUtm(int $limit = 20): array
    {
        return $this->db->fetchAll('SELECT * FROM utm_links ORDER BY clicks DESC, id DESC LIMIT ' . max(1, $limit));
    }

    // ---------------- Referrals ----------------

    public function recordReferral(int $referrerId, int $referredId): bool
    {
        if ($referrerId <= 0 || $referredId <= 0 || $referrerId === $referredId) {
            return false;
        }
        try {
            $this->db->insert('referrals', [
                'referrer_id' => $referrerId,
                'referred_id' => $referredId,
                'created_at'  => time(),
            ]);
            $this->db->update('users', ['ref_by' => $referrerId], ['user_id' => $referredId]);
            return true;
        } catch (\Throwable $e) {
            $this->logger?->debugThrottled('feature_ref', 'feature: recordReferral skipped: ' . $e->getMessage(), 60);
            return false;
        }
    }

    public function referralCount(int $userId): int
    {
        $row = $this->db->fetchOne('SELECT COUNT(*) AS cnt FROM referrals WHERE referrer_id = ?', [$userId]);
        return (int)($row['cnt'] ?? 0);
    }

    // ---------------- Audit Log ----------------

    public function logAdmin(int $adminId, string $action, string $target = '', string $details = ''): void
    {
        try {
            $this->db->insert('audit_logs', [
                'admin_id'   => $adminId,
                'action'     => $action,
                'target'     => $target,
                'details'    => $details,
                'created_at' => time(),
            ]);
        } catch (\Throwable $e) {
            $this->logger?->warnThrottled('feature_audit_log', 'feature: ثبت لاگ ادمین ناموفق بود: ' . $e->getMessage(), 60);
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function recentAuditLogs(int $limit = 20): array
    {
        return $this->db->fetchAll('SELECT * FROM audit_logs ORDER BY id DESC LIMIT ' . max(1, $limit));
    }

    // ---------------- Language ----------------

    public function getUserLang(int $userId): string
    {
        $row = $this->db->first('users', 'lang', ['user_id' => $userId]);
        return ($row['lang'] ?? 'fa') === 'en' ? 'en' : 'fa';
    }

    public function setUserLang(int $userId, string $lang): void
    {
        $lang = $lang === 'en' ? 'en' : 'fa';
        $this->db->update('users', ['lang' => $lang], ['user_id' => $userId]);
    }

    // ---------------- Subadmin RBAC ----------------

    /** @return array<int, string>|null null = هنوز محدود نشده (همه دسترسی‌ها باز) */
    public function getRawPermissions(int $adminId): ?array
    {
        $row = $this->db->first('admins', 'permissions', ['user_id' => $adminId]);
        $raw = $row['permissions'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        $decoded = json_decode((string)$raw, true);
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : null;
    }

    /** @return array<int, string> */
    public function getPermissions(int $adminId): array
    {
        return $this->getRawPermissions($adminId) ?? [];
    }

    /**
     * @param array<int, string> $allPerms
     * @return array<int, string>
     */
    public function getEffectivePermissions(int $adminId, array $allPerms): array
    {
        $raw = $this->getRawPermissions($adminId);
        return $raw === null ? array_values($allPerms) : $raw;
    }

    /** @param array<int, string> $perms */
    public function setPermissions(int $adminId, array $perms): void
    {
        $this->db->update('admins', ['permissions' => json_encode(array_values($perms))], ['user_id' => $adminId]);
    }

    public function hasPermission(int $adminId, string $perm, bool $isOwner): bool
    {
        if ($isOwner) {
            return true;
        }
        $perms = $this->getRawPermissions($adminId);
        // null = هنوز دسترسی اختصاصی تعریف نشده (پیش‌فرض ساب‌ادمین باز است)؛ آرایه ذخیره شده = اعمال دقیق RBAC
        return $perms === null || in_array($perm, $perms, true);
    }
}
