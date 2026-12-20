<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Locks;

use Uploderbot\Core\Database;

/**
 * ریپازیتوری قوانین قفل موقت چنل (زمانی و هدف ممبر)
 */
final class LockRuleRepository
{
    public const string KIND_TIME   = 'time';
    public const string KIND_MEMBER = 'member';

    public function __construct(
        private readonly Database $db,
    ) {}

    public function addTimed(string $channel, int $expiresAt): int
    {
        $this->removeByChannel($channel);
        $this->db->insert('lock_rules', [
            'channel'      => $channel,
            'kind'         => self::KIND_TIME,
            'expires_at'   => $expiresAt,
            'target_count' => 0,
            'start_joins'  => 0,
            'created'      => time(),
        ]);
        return $this->db->lastInsertId();
    }

    public function addMemberGoal(string $channel, int $targetNewMembers, int $currentMembers): int
    {
        $this->removeByChannel($channel);
        $this->db->insert('lock_rules', [
            'channel'      => $channel,
            'kind'         => self::KIND_MEMBER,
            'expires_at'   => 0,
            'target_count' => max(1, $targetNewMembers),
            'start_joins'  => max(0, $currentMembers),
            'created'      => time(),
        ]);
        return $this->db->lastInsertId();
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return $this->db->select('lock_rules', '*', ['ORDER' => ['id' => 'ASC']]);
    }

    public function remove(int $id): bool
    {
        return $this->db->delete('lock_rules', ['id' => $id]);
    }

    public function removeByChannel(string $channel): bool
    {
        return $this->db->delete('lock_rules', ['channel' => $channel]);
    }
}
