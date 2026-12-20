<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Media;

use Uploderbot\Core\Database;

/**
 * ریپازیتوری رسانه‌ها — مدل نرمال‌شده (bundles + bundle_items + file_likes)
 */
final class MediaRepository
{
    private const string ITEM_JOIN_SELECT =
        'SELECT i.id, i.bundle_id, i.file_id, i.file_unique_id, i.thumb, i.type, i.size, i.caption, '
        . 'i.likes, i.dislikes, i.sort_order, i.storage_msg_id, '
        . 'b.code, b.slug, b.password, b.max_dl, b.downloads, b.expires_at, b.created, '
        . 'b.uploader_id, b.status, b.created_ts '
        . 'FROM bundle_items i INNER JOIN bundles b ON b.id = i.bundle_id';

    public function __construct(
        private readonly Database $db,
    ) {}

    /** @return array<int, array<string, mixed>> */
    public function byCode(string $codeOrSlug): array
    {
        return $this->db->fetchAll(
            self::ITEM_JOIN_SELECT . ' WHERE (b.code = :c1 OR b.slug = :c2) ORDER BY i.sort_order ASC, i.id ASC',
            [':c1' => $codeOrSlug, ':c2' => $codeOrSlug]
        );
    }

    /** @return array<string, mixed>|null */
    public function findBundle(string $codeOrSlug): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM bundles WHERE code = :c1 OR slug = :c2 LIMIT 1',
            [':c1' => $codeOrSlug, ':c2' => $codeOrSlug]
        );
    }

    /** @return array<string, mixed>|null */
    public function firstByCode(string $codeOrSlug): ?array
    {
        return $this->db->fetchOne(
            self::ITEM_JOIN_SELECT . ' WHERE (b.code = :c1 OR b.slug = :c2) ORDER BY i.sort_order ASC, i.id ASC LIMIT 1',
            [':c1' => $codeOrSlug, ':c2' => $codeOrSlug]
        );
    }

    /** @return array<string, mixed>|null */
    public function findByUniqueId(string $fileUniqueId): ?array
    {
        if ($fileUniqueId === '') {
            return null;
        }
        return $this->db->fetchOne(
            self::ITEM_JOIN_SELECT . ' WHERE i.file_unique_id = :uid LIMIT 1',
            [':uid' => $fileUniqueId]
        );
    }

    public function slugExists(string $slug, string $excludeCode = ''): bool
    {
        if ($slug === '') {
            return false;
        }
        $row = $this->db->fetchOne(
            'SELECT code FROM bundles WHERE (slug = :s1 OR code = :s2) LIMIT 1',
            [':s1' => $slug, ':s2' => $slug]
        );
        return $row !== null && (string)$row['code'] !== $excludeCode;
    }

    public function setSlug(string $code, ?string $slug): bool
    {
        return $this->updateByCode($code, ['slug' => $slug]);
    }

    /** @return array<string, mixed>|null */
    public function byId(int $id): ?array
    {
        return $this->db->fetchOne(
            self::ITEM_JOIN_SELECT . ' WHERE i.id = :id LIMIT 1',
            [':id' => $id]
        );
    }

    /** @return array<string, mixed>|null */
    public function byFileId(string $fileId): ?array
    {
        return $this->db->fetchOne(
            self::ITEM_JOIN_SELECT . ' WHERE i.file_id = :fid LIMIT 1',
            [':fid' => $fileId]
        );
    }

    public function setStorageMsgId(string $code, string $fileId, int $msgId): void
    {
        $this->db->query(
            'UPDATE bundle_items SET storage_msg_id = :mid '
            . 'WHERE file_id = :fid AND bundle_id = (SELECT id FROM bundles WHERE code = :code LIMIT 1)',
            [':mid' => $msgId, ':fid' => $fileId, ':code' => $code]
        );
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): bool
    {
        $code = (string)$data['code'];
        return (bool)$this->db->transaction(function (Database $db) use ($code, $data): bool {
            $bundle = $db->first('bundles', ['id'], ['code' => $code]);
            if ($bundle !== null) {
                $bundleId = (int)$bundle['id'];
                $sortOrder = $db->count('bundle_items', ['bundle_id' => $bundleId]);
            } else {
                $db->insert('bundles', [
                    'code'        => $code,
                    'slug'        => $data['slug'] ?? null,
                    'password'    => $data['password'] ?? null,
                    'max_dl'      => (int)($data['max_dl'] ?? 0),
                    'downloads'   => (int)($data['downloads'] ?? 0),
                    'expires_at'  => $data['expires_at'] ?? null,
                    'created'     => $data['created'] ?? null,
                    'uploader_id' => $data['uploader_id'] ?? null,
                    'status'      => (string)($data['status'] ?? 'approved'),
                    'created_ts'  => (int)($data['created_ts'] ?? time()),
                ]);
                $bundleId = $db->lastInsertId();
                $sortOrder = 0;
            }

            return $db->insert('bundle_items', [
                'bundle_id'      => $bundleId,
                'file_id'        => (string)$data['file_id'],
                'file_unique_id' => ($data['file_unique_id'] ?? '') !== '' ? (string)$data['file_unique_id'] : null,
                'thumb'          => $data['thumb'] ?? null,
                'type'           => (string)$data['type'],
                'size'           => $data['size'] ?? null,
                'caption'        => $data['caption'] ?? null,
                'likes'          => (int)($data['likes'] ?? 0),
                'dislikes'       => (int)($data['dislikes'] ?? 0),
                'sort_order'     => $sortOrder,
            ]);
        });
    }

    public function deleteByCode(string $code): bool
    {
        $bundle = $this->db->first('bundles', ['id', 'code'], ['code' => $code]);
        if ($bundle === null) {
            $bundle = $this->db->first('bundles', ['id', 'code'], ['slug' => $code]);
        }
        if ($bundle === null) {
            return false;
        }
        $bundleId = (int)$bundle['id'];
        $canonCode = (string)$bundle['code'];
        return (bool)$this->db->transaction(function (Database $db) use ($bundleId, $canonCode): bool {
            $itemIds = $db->select('bundle_items', 'id', ['bundle_id' => $bundleId]);
            if ($itemIds !== []) {
                $db->delete('file_likes', ['file_id' => array_map('intval', $itemIds)]);
            }
            $db->delete('bundle_items', ['bundle_id' => $bundleId]);
            try {
                $db->delete('bundle_tags', ['bundle_code' => $canonCode]);
                $db->delete('user_favorites', ['bundle_code' => $canonCode]);
            } catch (\PDOException) {
                // جداول اختیاری قبل از مایگریشن ۷
            }
            return $db->delete('bundles', ['id' => $bundleId]);
        });
    }

    public function deleteAll(): bool
    {
        return (bool)$this->db->transaction(function (Database $db): bool {
            $db->query('DELETE FROM file_likes');
            $db->query('DELETE FROM bundle_items');
            try {
                $db->query('DELETE FROM bundle_tags');
                $db->query('DELETE FROM user_favorites');
            } catch (\PDOException) {
                // جداول اختیاری قبل از مایگریشن ۷
            }
            $db->query('DELETE FROM bundles');
            return true;
        });
    }

    /**
     * Atomically reserve one delivery for a bundle.
     *
     * The download limit is enforced in the database predicate instead of by a
     * preceding read. This prevents two simultaneous webhook workers from both
     * observing the final available slot and exceeding max_dl.
     *
     * @return int|null The current counter after reservation, or null when the
     *                  bundle does not exist or its download limit is exhausted.
     */
    public function reserveDownload(string $code): ?int
    {
        $statement = $this->db->query(
            'UPDATE bundles SET downloads = downloads + 1 '
            . 'WHERE code = :code AND (max_dl IS NULL OR max_dl <= 0 OR downloads < max_dl)',
            [':code' => $code]
        );
        if ($statement->rowCount() !== 1) {
            return null;
        }

        return (int)$this->db->fetchColumn(
            'SELECT downloads FROM bundles WHERE code = :code',
            [':code' => $code]
        );
    }

    /** Release a previously reserved delivery when Telegram accepted no media. */
    public function releaseDownload(string $code): void
    {
        $this->db->query(
            'UPDATE bundles SET downloads = downloads - 1 WHERE code = :code AND downloads > 0',
            [':code' => $code]
        );
    }

    /** @return array{status: string, file?: array<string, mixed>, likes?: int, dislikes?: int} */
    public function addLike(int $itemId, int $userId, bool $isLike): array
    {
        return $this->db->transaction(function (Database $db) use ($itemId, $userId, $isLike): array {
            $file = $this->byId($itemId);
            if ($file === null) {
                return ['status' => 'not_found'];
            }
            if ($db->count('file_likes', ['file_id' => $itemId, 'user_id' => $userId]) > 0) {
                return ['status' => 'duplicate'];
            }
            try {
                $db->insert('file_likes', [
                    'file_id' => $itemId,
                    'user_id' => $userId,
                    'created' => time(),
                ]);
            } catch (\PDOException) {
                return ['status' => 'duplicate'];
            }
            $col = $isLike ? 'likes' : 'dislikes';
            $db->update('bundle_items', [$col . '[+]' => 1], ['id' => $itemId]);

            return [
                'status'   => 'ok',
                'file'     => $file,
                'likes'    => (int)$file['likes'] + ($isLike ? 1 : 0),
                'dislikes' => (int)$file['dislikes'] + ($isLike ? 0 : 1),
            ];
        });
    }

    /** @param array<string, mixed> $data */
    public function updateByCode(string $code, array $data): bool
    {
        $bundle = $this->db->first('bundles', ['id'], ['code' => $code]);
        if ($bundle === null) {
            return false;
        }
        $bundleId = (int)$bundle['id'];
        $bundleData = [];
        $itemData = [];

        foreach ($data as $k => $v) {
            if (in_array($k, ['slug', 'password', 'max_dl', 'downloads', 'expires_at', 'created', 'status', 'uploader_id'], true)) {
                $bundleData[$k] = $v;
            } else {
                $itemData[$k] = $v;
            }
        }

        if ($bundleData !== []) {
            $this->db->update('bundles', $bundleData, ['id' => $bundleId]);
        }
        if ($itemData !== []) {
            $this->db->update('bundle_items', $itemData, ['bundle_id' => $bundleId]);
        }
        return true;
    }

    public function countTodayByUploader(int $userId, int $sinceTs): int
    {
        return (int)$this->db->fetchColumn(
            'SELECT COUNT(*) FROM bundles WHERE uploader_id = :uid AND created_ts >= :ts',
            [':uid' => $userId, ':ts' => $sinceTs]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function byUploader(int $userId, int $limit = 15): array
    {
        return $this->db->fetchAll(
            'SELECT code, downloads, status, created FROM bundles WHERE uploader_id = :uid ORDER BY id DESC LIMIT ' . max(1, $limit),
            [':uid' => $userId]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function top(int $limit): array
    {
        return $this->db->fetchAll(
            'SELECT code, downloads FROM bundles ORDER BY downloads DESC, id DESC LIMIT ' . max(1, $limit)
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function latestBundles(int $limit = 10): array
    {
        return $this->db->fetchAll(
            'SELECT b.code, b.downloads, b.created, b.expires_at, COUNT(i.id) AS files '
            . 'FROM bundles b INNER JOIN bundle_items i ON i.bundle_id = b.id '
            . 'GROUP BY b.id, b.code, b.downloads, b.created, b.expires_at '
            . 'ORDER BY b.id DESC LIMIT ' . max(1, $limit)
        );
    }

    /**
     * جستجوی امن بسته‌ها برای Inline Query ادمین (با صفحه‌بندی و فیلتر نوع/تگ)
     * @return array<int, array<string, mixed>>
     */
    public function searchBundles(string $query, int $limit = 10, int $offset = 0): array
    {
        $limit = max(1, min(25, $limit));
        $offset = max(0, $offset);
        $trimmed = trim($query);

        $where = [];
        $bindings = [];
        $tokens = preg_split('/\s+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $textParts = [];
        $typeAliases = [
            '#video' => 'video', '#vid' => 'video',
            '#photo' => 'photo', '#img' => 'photo',
            '#doc'   => 'document', '#document' => 'document', '#pdf' => 'document', '#zip' => 'document',
            '#audio' => 'audio', '#music' => 'audio',
            '#voice' => 'voice',
            '#sticker' => 'sticker',
        ];
        foreach ($tokens as $tok) {
            $low = strtolower($tok);
            if (isset($typeAliases[$low])) {
                $where[] = 'i.type = :ftype';
                $bindings[':ftype'] = $typeAliases[$low];
            } elseif (str_starts_with($tok, '#') && strlen($tok) > 1) {
                $where[] = 'EXISTS (SELECT 1 FROM bundle_tags bt WHERE bt.bundle_code = b.code AND bt.tag = :ftag)';
                $bindings[':ftag'] = ltrim($tok, '#');
            } else {
                $textParts[] = $tok;
            }
        }

        $qText = implode(' ', $textParts);
        if ($qText !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $qText);
            $like = '%' . $escaped . '%';
            $where[] = "(b.code LIKE :q1 ESCAPE '!' OR COALESCE(b.slug, '') LIKE :q2 ESCAPE '!' OR i.caption LIKE :q3 ESCAPE '!')";
            $bindings[':q1'] = $like;
            $bindings[':q2'] = $like;
            $bindings[':q3'] = $like;
        }

        $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';
        return $this->db->fetchAll(
            'SELECT b.code, b.slug, b.downloads, b.created, COUNT(i.id) AS files, '
            . 'MIN(i.caption) AS caption, MIN(i.type) AS type '
            . 'FROM bundles b INNER JOIN bundle_items i ON i.bundle_id = b.id'
            . $whereSql
            . ' GROUP BY b.id, b.code, b.slug, b.downloads, b.created '
            . "ORDER BY b.id DESC LIMIT {$limit} OFFSET {$offset}",
            $bindings
        );
    }

    public function countAll(): int
    {
        return $this->db->count('bundle_items');
    }

    public function countBundles(): int
    {
        return $this->db->count('bundles');
    }

    public function countByCode(string $code): int
    {
        return (int)$this->db->fetchColumn(
            'SELECT COUNT(*) FROM bundle_items i INNER JOIN bundles b ON b.id = i.bundle_id WHERE b.code = :code',
            [':code' => $code]
        );
    }

    public function countWithPassword(): int
    {
        return (int)$this->db->fetchColumn("SELECT COUNT(*) FROM bundles WHERE password IS NOT NULL AND password != ''");
    }

    /** @return array{total: int, with_password: int, bundles: int} */
    public function statsCounts(): array
    {
        $items = $this->countAll();
        $row = $this->db->fetchOne(
            "SELECT COUNT(*) AS bundles, COALESCE(SUM(CASE WHEN password IS NOT NULL AND password != '' THEN 1 ELSE 0 END), 0) AS with_password FROM bundles"
        );
        return [
            'total'         => $items,
            'bundles'       => (int)($row['bundles'] ?? 0),
            'with_password' => (int)($row['with_password'] ?? 0),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function listItems(int $bundleId): array
    {
        return $this->db->select('bundle_items', ['id', 'type', 'sort_order'], [
            'bundle_id' => $bundleId,
            'ORDER'     => ['sort_order' => 'ASC', 'id' => 'ASC'],
        ]);
    }

    public function deleteItem(int $bundleId, int $itemId): void
    {
        $this->db->delete('file_likes', ['file_id' => $itemId]);
        $this->db->delete('bundle_items', ['id' => $itemId, 'bundle_id' => $bundleId]);
    }

    /** @param array<int, int> $orderedItemIds */
    public function reorderItems(array $orderedItemIds): void
    {
        $this->db->transaction(static function (Database $db) use ($orderedItemIds): void {
            foreach (array_values($orderedItemIds) as $pos => $id) {
                $db->update('bundle_items', ['sort_order' => $pos], ['id' => $id]);
            }
        });
    }

    /** @param array<string, mixed> $item */
    public function appendItem(int $bundleId, array $item): void
    {
        $maxPos = (int)$this->db->fetchColumn(
            'SELECT COALESCE(MAX(sort_order), -1) FROM bundle_items WHERE bundle_id = :bid',
            [':bid' => $bundleId]
        );
        $item['bundle_id'] = $bundleId;
        $item['sort_order'] = $maxPos + 1;
        $this->db->insert('bundle_items', $item);
    }

    /** @return array<int, string> */
    public function listTags(string $code): array
    {
        $tags = $this->db->select('bundle_tags', ['tag'], ['bundle_code' => $code]);
        return array_map(static fn (mixed $t): string => (string)$t, array_column($tags, 'tag'));
    }
}