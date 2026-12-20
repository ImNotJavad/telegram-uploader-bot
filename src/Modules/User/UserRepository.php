<?php
declare(strict_types=1);

namespace Uploderbot\Modules\User;

use Uploderbot\Core\Database;
use Uploderbot\Shared\Lang;

/**
 * ریپازیتوری کاربران (جدول users)
 */
final class UserRepository
{
    public function __construct(
        private readonly Database $db,
    ) {}

    public function db(): Database
    {
        return $this->db;
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        return $this->db->first('users', '*', ['user_id' => $userId]);
    }

    /**
     * واکشی ردیف کاربر به همراه وضعیت ساب‌ادمین در یک کوئری واحد
     * @return array{user: array<string, mixed>|null, is_subadmin: bool}
     */
    public function findWithAdmin(int $userId): array
    {
        if ($userId <= 0) {
            return ['user' => null, 'is_subadmin' => false];
        }
        $row = $this->db->fetchOne(
            'SELECT u.*, CASE WHEN a.user_id IS NOT NULL THEN 1 ELSE 0 END AS _is_subadmin '
            . 'FROM (SELECT :qid AS qid) q '
            . 'LEFT JOIN users u ON u.user_id = q.qid '
            . 'LEFT JOIN admins a ON a.user_id = q.qid LIMIT 1',
            [':qid' => $userId]
        );
        if ($row === null) {
            return ['user' => null, 'is_subadmin' => false];
        }
        $isSubAdmin = !empty($row['_is_subadmin']);
        unset($row['_is_subadmin']);
        $user = isset($row['user_id']) && $row['user_id'] !== null ? $row : null;
        return ['user' => $user, 'is_subadmin' => $isSubAdmin];
    }

    public function exists(int $userId): bool
    {
        return $userId > 0 && $this->db->count('users', ['user_id' => $userId]) > 0;
    }

    /** زبان ذخیره‌شده کاربر (برای اعلان‌های بین‌کاربری مانند پاسخ تیکت یا هشدار خروج) */
    public function langOf(int $userId): string
    {
        if ($userId <= 0) {
            return 'fa';
        }
        $row = $this->db->first('users', ['lang'], ['user_id' => $userId]);
        return Lang::normalize((string)($row['lang'] ?? 'fa'));
    }

    /** @return array<string, mixed> */
    public function ensure(int $userId, string $created, ?string $firstName = null, ?string $username = null): array
    {
        $row = $this->find($userId);
        if ($row !== null) {
            return $row;
        }
        $now = time();
        try {
            $this->db->insert('users', [
                'user_id'    => $userId,
                'created'    => $created,
                'first_name' => $firstName !== null ? mb_substr($firstName, 0, 120) : null,
                'username'   => $username !== null ? mb_substr($username, 0, 64) : null,
                'joined_at'  => $now,
                'last_seen'  => $now,
            ]);
        } catch (\PDOException) {
            // هم‌زمانی ثبت دو درخواست برای کاربر جدید
        }
        return $this->find($userId) ?? [];
    }

    public function touchActivity(int $userId, ?string $firstName = null, ?string $username = null): void
    {
        if ($userId <= 0) {
            return;
        }
        $data = ['last_seen' => time(), 'is_blocked' => 0, 'left_at' => 0];
        if ($firstName !== null) {
            $data['first_name'] = mb_substr($firstName, 0, 120);
        }
        if ($username !== null) {
            $data['username'] = mb_substr($username, 0, 64);
        }
        $this->db->update('users', $data, ['user_id' => $userId]);
    }

    public function clearLeft(int $userId): void
    {
        if ($userId > 0) {
            $this->db->update('users', ['left_at' => 0], ['user_id' => $userId]);
        }
    }

    /** @param array<int, int> $userIds */
    public function markBlocked(array $userIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return;
        }
        $this->db->update('users', ['is_blocked' => 1], ['user_id' => $ids]);
    }

    public function markLeft(int $userId): void
    {
        if ($userId > 0) {
            $this->db->update('users', ['left_at' => time()], ['user_id' => $userId]);
        }
    }

    public function setStep(int $userId, ?string $step): bool
    {
        return $this->db->update('users', ['step' => $step], ['user_id' => $userId]);
    }

    public function setSave(int $userId, ?string $save): bool
    {
        return $this->db->update('users', ['save' => $save], ['user_id' => $userId]);
    }

    public function setStepSave(int $userId, ?string $step, ?string $save): bool
    {
        return $this->db->update('users', ['step' => $step, 'save' => $save], ['user_id' => $userId]);
    }

    public function clearStep(int $userId): bool
    {
        return $this->setStepSave($userId, null, null);
    }

    public function setBan(int $userId, ?string $ban): bool
    {
        return $this->db->update('users', ['ban' => $ban], ['user_id' => $userId]);
    }

    public function setFlood(int $userId, int $until): bool
    {
        return $this->db->update('users', ['flood' => $until], ['user_id' => $userId]);
    }

    public function isVip(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $row = $this->find($userId);
        return $row !== null && (int)($row['vip_until'] ?? 0) > time();
    }

    public function setVipDays(int $userId, int $days): int
    {
        if ($days <= 0) {
            $this->db->update('users', ['vip_until' => 0], ['user_id' => $userId]);
            return 0;
        }
        $row = $this->find($userId);
        $base = max(time(), (int)($row['vip_until'] ?? 0));
        $until = $base + ($days * 86400);
        $this->db->update('users', ['vip_until' => $until], ['user_id' => $userId]);
        return $until;
    }

    /** @return array<int, array<string, mixed>> */
    public function page(int $offset, int $limit): array
    {
        return $this->db->select('users', ['user_id'], [
            'LIMIT' => [$offset, $limit],
            'ORDER' => ['user_id' => 'ASC'],
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function pageAfter(int $lastUserId, int $limit): array
    {
        return $this->db->select('users', ['user_id'], [
            'user_id[>]' => $lastUserId,
            'LIMIT'      => $limit,
            'ORDER'      => ['user_id' => 'ASC'],
        ]);
    }

    public function countAll(): int
    {
        return $this->db->count('users');
    }

    public function countBanned(): int
    {
        return $this->db->count('users', ['ban' => 'yes']);
    }

    /** @return array{total: int, banned: int, blocked: int} */
    public function statsCounts(): array
    {
        $row = $this->db->fetchOne(
            "SELECT COUNT(*) AS total, "
            . "COALESCE(SUM(CASE WHEN ban = 'yes' THEN 1 ELSE 0 END), 0) AS banned, "
            . "COALESCE(SUM(CASE WHEN is_blocked = 1 THEN 1 ELSE 0 END), 0) AS blocked "
            . 'FROM users'
        );
        return [
            'total'   => (int)($row['total'] ?? 0),
            'banned'  => (int)($row['banned'] ?? 0),
            'blocked' => (int)($row['blocked'] ?? 0),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function listActiveVips(int $limit = 20): array
    {
        return $this->db->fetchAll(
            'SELECT user_id, vip_until FROM users WHERE vip_until > ? ORDER BY vip_until DESC LIMIT ' . max(1, $limit),
            [time()]
        );
    }

    /** @return array<int, int> */
    public function resellerIds(): array
    {
        $rows = $this->db->select('users', ['user_id'], ['is_reseller' => 1, 'ORDER' => ['user_id' => 'ASC']]);
        return array_map(static fn (array $r): int => (int)$r['user_id'], $rows);
    }

    public function setReseller(int $userId, bool $enabled): void
    {
        $this->db->update('users', ['is_reseller' => $enabled ? 1 : 0], ['user_id' => $userId]);
    }
}