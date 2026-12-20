<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Database;

/**
 * ریپازیتوری ساب‌ادمین‌های پنل (جدول admins)
 */
final class AdminRepository
{
    public function __construct(
        private readonly Database $db,
    ) {}

    /** @return array<int, int> */
    public function all(): array
    {
        return array_map('intval', $this->db->select('admins', 'user_id'));
    }

    public function count(): int
    {
        return $this->db->count('admins');
    }

    public function has(int $userId): bool
    {
        return $this->db->count('admins', ['user_id' => $userId]) > 0;
    }

    public function add(int $userId): bool
    {
        if ($this->has($userId)) {
            return true;
        }
        return $this->db->insert('admins', ['user_id' => $userId]);
    }

    public function remove(int $userId): bool
    {
        return $this->db->delete('admins', ['user_id' => $userId]);
    }

    /** @return array<int, int> */
    public function allOrdered(): array
    {
        return array_map('intval', $this->db->select('admins', 'user_id', ['ORDER' => ['user_id' => 'ASC']]));
    }
}