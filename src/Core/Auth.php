<?php
declare(strict_types=1);

namespace Uploderbot\Core;

use Uploderbot\Modules\Admin\AdminRepository;

/**
 * احراز سطوح ادمین (owner از config و subadmin از جدول admins)
 */
final class Auth
{
    /** @param array<int, int> $configAdmins */
    public function __construct(
        private readonly array $configAdmins,
        private readonly AdminRepository $admins,
    ) {}

    /** @return array<int, int> */
    public function configAdminIds(): array
    {
        return $this->configAdmins;
    }

    public function isOwner(int $userId): bool
    {
        return in_array($userId, $this->configAdmins, true);
    }

    public function isAdmin(int $userId): bool
    {
        return $this->isOwner($userId) || $this->admins->has($userId);
    }
}
