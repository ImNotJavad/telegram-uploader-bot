<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Tickets;

use Uploderbot\Core\Database;
use Uploderbot\Shared\Lang;

/**
 * ریپازیتوری تیکت‌های پشتیبانی، گزارش باگ و گزارش محتوا
 */
final class TicketRepository
{
    public const string CAT_SUPPORT = 'support';
    public const string CAT_BUG     = 'bug';
    public const string CAT_REPORT  = 'report';

    public const string STATUS_OPEN     = 'open';
    public const string STATUS_ANSWERED = 'answered';
    public const string STATUS_CLOSED   = 'closed';

    public function __construct(
        private readonly Database $db,
    ) {}

    public function create(
        int $userId,
        string $category,
        string $text = '',
        ?string $targetCode = null,
        ?string $fileId = null,
        ?string $fileType = null,
    ): int {
        $now = time();
        $cat = in_array($category, [self::CAT_SUPPORT, self::CAT_BUG, self::CAT_REPORT], true)
            ? $category
            : self::CAT_SUPPORT;

        return (int)$this->db->transaction(function (Database $db) use ($userId, $cat, $targetCode, $text, $fileId, $fileType, $now): int {
            $db->insert('tickets', [
                'user_id'     => $userId,
                'category'    => $cat,
                'target_code' => $targetCode !== '' ? $targetCode : null,
                'status'      => self::STATUS_OPEN,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $ticketId = $db->lastInsertId();
            $db->insert('ticket_messages', [
                'ticket_id'    => $ticketId,
                'sender_id'    => $userId,
                'sender_role'  => 'user',
                'message_text' => $text !== '' ? $text : null,
                'file_id'      => $fileId,
                'file_type'    => $fileType,
                'created_at'   => $now,
            ]);
            return $ticketId;
        });
    }

    public function addMessage(
        int $ticketId,
        int $senderId,
        string $role,
        string $text = '',
        ?string $fileId = null,
        ?string $fileType = null,
    ): bool {
        $ticket = $this->find($ticketId);
        if ($ticket === null) {
            return false;
        }
        $now = time();
        $nextStatus = $role === 'admin' ? self::STATUS_ANSWERED : self::STATUS_OPEN;
        $this->db->transaction(function (Database $db) use ($ticketId, $senderId, $role, $text, $fileId, $fileType, $now, $nextStatus): void {
            $db->insert('ticket_messages', [
                'ticket_id'    => $ticketId,
                'sender_id'    => $senderId,
                'sender_role'  => $role === 'admin' ? 'admin' : 'user',
                'message_text' => $text !== '' ? $text : null,
                'file_id'      => $fileId,
                'file_type'    => $fileType,
                'created_at'   => $now,
            ]);
            $db->update('tickets', ['status' => $nextStatus, 'updated_at' => $now], ['id' => $ticketId]);
        });
        return true;
    }

    /** @return array<string, mixed>|null */
    public function find(int $ticketId): ?array
    {
        if ($ticketId <= 0) {
            return null;
        }
        return $this->db->first('tickets', '*', ['id' => $ticketId]);
    }

    /** @return array<int, array<string, mixed>> */
    public function messages(int $ticketId, int $limit = 15): array
    {
        return $this->db->select('ticket_messages', '*', [
            'ticket_id' => $ticketId,
            'ORDER'     => ['id' => 'ASC'],
            'LIMIT'     => max(1, $limit),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function listOpen(int $limit = 15): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM tickets WHERE status != ? ORDER BY updated_at DESC, id DESC LIMIT ' . max(1, $limit),
            [self::STATUS_CLOSED]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listByUser(int $userId, int $limit = 10): array
    {
        return $this->db->select('tickets', '*', [
            'user_id' => $userId,
            'ORDER'   => ['id' => 'DESC'],
            'LIMIT'   => max(1, $limit),
        ]);
    }

    public function close(int $ticketId): bool
    {
        return $this->db->update('tickets', ['status' => self::STATUS_CLOSED, 'updated_at' => time()], ['id' => $ticketId]);
    }

    public function countOpen(): int
    {
        return (int)$this->db->fetchColumn('SELECT COUNT(*) FROM tickets WHERE status != ?', [self::STATUS_CLOSED]);
    }

    public static function categoryLabel(string $category, string $lang = 'fa'): string
    {
        return Lang::t(match ($category) {
            self::CAT_BUG    => 'tkt_cat_bug',
            self::CAT_REPORT => 'tkt_cat_report',
            default          => 'tkt_cat_support',
        }, $lang);
    }

    public static function statusLabel(string $status, string $lang = 'fa'): string
    {
        return Lang::t(match ($status) {
            self::STATUS_ANSWERED => 'tkt_st_answered',
            self::STATUS_CLOSED   => 'tkt_st_closed',
            default               => 'tkt_st_open',
        }, $lang);
    }
}
