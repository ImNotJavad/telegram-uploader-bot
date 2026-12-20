<?php
declare(strict_types=1);

use Uploderbot\Core\Database;

/** نسخه ۴ — جداول نرمال‌شده bundles و bundle_items و مهاجرت جدول files */
return static function (Database $db): void {
    $isMysql = $db->driver() === 'mysql';
    $pk = $isMysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fkDef = $isMysql
        ? 'INT UNSIGNED NOT NULL, CONSTRAINT fk_bundle_items_bundle FOREIGN KEY (bundle_id) REFERENCES bundles(id) ON DELETE CASCADE'
        : 'INTEGER NOT NULL REFERENCES bundles(id) ON DELETE CASCADE';
    $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci' : '';

    $db->query("
        CREATE TABLE IF NOT EXISTS bundles (
            id        {$pk},
            code      VARCHAR(12) NOT NULL,
            password  VARCHAR(255) DEFAULT NULL,
            max_dl    INT UNSIGNED NOT NULL DEFAULT 0,
            downloads INT UNSIGNED NOT NULL DEFAULT 0,
            created   VARCHAR(20) DEFAULT NULL
        ){$engine}
    ");
    $db->query("
        CREATE TABLE IF NOT EXISTS bundle_items (
            id         {$pk},
            bundle_id  {$fkDef},
            file_id    VARCHAR(200) NOT NULL,
            thumb      VARCHAR(200) DEFAULT NULL,
            type       VARCHAR(20) NOT NULL,
            size       VARCHAR(20) DEFAULT NULL,
            caption    TEXT,
            likes      INT UNSIGNED NOT NULL DEFAULT 0,
            dislikes   INT UNSIGNED NOT NULL DEFAULT 0,
            sort_order INT UNSIGNED NOT NULL DEFAULT 0
        ){$engine}
    ");

    foreach ([
        'CREATE UNIQUE INDEX uk_bundles_code ON bundles (code)',
        'CREATE INDEX idx_bundles_downloads ON bundles (downloads, id)',
        'CREATE UNIQUE INDEX uk_bundle_items_file_id ON bundle_items (file_id)',
        'CREATE INDEX idx_bundle_items_bundle ON bundle_items (bundle_id, sort_order, id)',
    ] as $ddl) {
        try {
            $db->query($ddl);
        } catch (\Throwable) {
        }
    }

    $hasLegacyFiles = false;
    try {
        $db->query('SELECT 1 FROM files LIMIT 1');
        $hasLegacyFiles = true;
    } catch (\Throwable) {
    }

    if ($hasLegacyFiles) {
        $db->transaction(static function (Database $db): void {
            $bundleRows = $db->fetchAll(
                'SELECT code, MAX(password) AS password, COALESCE(MAX(max_dl), 0) AS max_dl, '
                . 'COALESCE(MAX(downloads), 0) AS downloads, MIN(created) AS created '
                . 'FROM files GROUP BY code ORDER BY MIN(id) ASC'
            );
            $codeToId = [];
            foreach ($bundleRows as $b) {
                $code = (string)$b['code'];
                $existing = $db->first('bundles', ['id'], ['code' => $code]);
                if ($existing !== null) {
                    $codeToId[$code] = (int)$existing['id'];
                    continue;
                }
                $db->insert('bundles', [
                    'code'      => $code,
                    'password'  => $b['password'] !== '' ? $b['password'] : null,
                    'max_dl'    => (int)$b['max_dl'],
                    'downloads' => (int)$b['downloads'],
                    'created'   => $b['created'],
                ]);
                $codeToId[$code] = $db->lastInsertId();
            }

            $items = $db->fetchAll('SELECT * FROM files ORDER BY id ASC');
            $sortMap = [];
            foreach ($items as $item) {
                $code = (string)$item['code'];
                $bundleId = $codeToId[$code] ?? null;
                if ($bundleId === null) {
                    continue;
                }
                $itemId = (int)$item['id'];
                if ($db->first('bundle_items', ['id'], ['id' => $itemId]) !== null) {
                    continue;
                }
                $sort = $sortMap[$bundleId] ?? 0;
                $sortMap[$bundleId] = $sort + 1;
                $db->insert('bundle_items', [
                    'id'         => $itemId,
                    'bundle_id'  => $bundleId,
                    'file_id'    => (string)$item['file_id'],
                    'thumb'      => $item['thumb'],
                    'type'       => (string)$item['type'],
                    'size'       => $item['size'],
                    'caption'    => $item['caption'],
                    'likes'      => (int)($item['likes'] ?? 0),
                    'dislikes'   => (int)($item['dislikes'] ?? 0),
                    'sort_order' => $sort,
                ]);
            }

            $db->query('DROP TABLE IF EXISTS files');
        });
    }
};
