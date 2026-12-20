<?php
declare(strict_types=1);

/**
 * نصب و ارتقای جداول دیتابیس — uploderbot (نسخه VPS / PHP 8.4+)
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$key = PHP_SAPI === 'cli' ? ($argv[1] ?? null) : ($_GET['key'] ?? null);
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/html; charset=utf-8');
}

$app = Uploderbot\Core\App::bootCore(UPLODERBOT_ROOT);
$config = $app->config();
$expectedKey = (string)$config->get('install_key', '');
if (PHP_SAPI !== 'cli' && ($expectedKey === '' || $expectedKey === 'CHANGE-ME')) {
    http_response_code(403);
    exit('❌ ابتدا مقدار install_key را در config/app.php یا .env تغییر دهید.');
}
if (!$key || $expectedKey === '' || !hash_equals($expectedKey, (string)$key)) {
    http_response_code(403);
    echo PHP_SAPI === 'cli'
        ? "دسترسی رد شد: کلید نصب را به صورت زیر وارد کنید:\n  php bin/setup.php INSTALL_KEY\n"
        : '❌ کلید نصب نامعتبر است. آدرس را به صورت ?key=INSTALL_KEY باز کنید.';
    exit(1);
}

$db = $app->db();

if ($db->driver() === 'sqlite') {
    $queries = [
        "CREATE TABLE IF NOT EXISTS users (
          user_id INTEGER PRIMARY KEY,
          step TEXT DEFAULT NULL,
          save TEXT DEFAULT NULL,
          ban TEXT DEFAULT NULL,
          flood INTEGER DEFAULT 0,
          created TEXT DEFAULT NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_users_ban ON users (ban)",
        "CREATE TABLE IF NOT EXISTS bundles (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          code TEXT NOT NULL UNIQUE,
          password TEXT DEFAULT NULL,
          max_dl INTEGER NOT NULL DEFAULT 0,
          downloads INTEGER NOT NULL DEFAULT 0,
          expires_at INTEGER DEFAULT NULL,
          created TEXT DEFAULT NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_bundles_downloads ON bundles (downloads, id)",
        "CREATE TABLE IF NOT EXISTS bundle_items (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          bundle_id INTEGER NOT NULL REFERENCES bundles(id) ON DELETE CASCADE,
          file_id TEXT NOT NULL UNIQUE,
          thumb TEXT DEFAULT NULL,
          type TEXT NOT NULL,
          size TEXT DEFAULT NULL,
          caption TEXT DEFAULT NULL,
          likes INTEGER NOT NULL DEFAULT 0,
          dislikes INTEGER NOT NULL DEFAULT 0,
          sort_order INTEGER NOT NULL DEFAULT 0
        )",
        "CREATE INDEX IF NOT EXISTS idx_bundle_items_bundle ON bundle_items (bundle_id, sort_order, id)",
        "CREATE TABLE IF NOT EXISTS file_likes (
          file_id INTEGER NOT NULL,
          user_id INTEGER NOT NULL,
          created INTEGER NOT NULL,
          PRIMARY KEY (file_id, user_id)
        )",
        "CREATE INDEX IF NOT EXISTS idx_file_likes_user ON file_likes (user_id)",
        "CREATE TABLE IF NOT EXISTS settings (
          id INTEGER PRIMARY KEY,
          status TEXT DEFAULT 'on',
          owner INTEGER DEFAULT NULL,
          start_text TEXT DEFAULT NULL,
          caption TEXT DEFAULT NULL,
          lefts TEXT DEFAULT NULL,
          offline_text TEXT DEFAULT NULL,
          getfile TEXT DEFAULT '😍 دریافت فایل 😍',
          channels TEXT DEFAULT NULL,
          media_channel TEXT DEFAULT NULL,
          ad_text TEXT DEFAULT NULL,
          ad_msg_chat INTEGER DEFAULT NULL,
          ad_msg_id INTEGER DEFAULT NULL,
          ad_position TEXT DEFAULT 'after',
          ad_active TEXT DEFAULT 'off',
          del_mode TEXT DEFAULT 'off',
          del_time INTEGER DEFAULT 30,
          like_active TEXT DEFAULT 'off',
          shortlink TEXT DEFAULT 'off',
          top_active TEXT DEFAULT 'off',
          top_limit INTEGER DEFAULT 20,
          contact_active TEXT DEFAULT 'off',
          seen_active TEXT DEFAULT 'off',
          seen_channel TEXT DEFAULT NULL,
          seen_time INTEGER DEFAULT 60,
          album TEXT DEFAULT 'off',
          antispam TEXT DEFAULT 'off',
          antispam_time INTEGER DEFAULT 1,
          left_active TEXT DEFAULT 'off',
          inline_active TEXT DEFAULT 'off',
          sending TEXT DEFAULT 'no',
          blocked INTEGER DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS lock_rules (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          channel TEXT NOT NULL,
          kind TEXT NOT NULL,
          expires_at INTEGER NOT NULL DEFAULT 0,
          target_count INTEGER NOT NULL DEFAULT 0,
          start_joins INTEGER NOT NULL DEFAULT 0,
          created INTEGER NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_lock_rules_kind ON lock_rules (kind, expires_at)",
        "CREATE TABLE IF NOT EXISTS jobs (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          type TEXT NOT NULL,
          payload TEXT NOT NULL,
          due_at INTEGER NOT NULL,
          status TEXT NOT NULL DEFAULT 'pending',
          attempts INTEGER NOT NULL DEFAULT 0,
          created INTEGER NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_jobs_due ON jobs (status, due_at)",
        "CREATE INDEX IF NOT EXISTS idx_jobs_type_status ON jobs (type, status, id)",
        "CREATE TABLE IF NOT EXISTS cache (
          \"key\" TEXT PRIMARY KEY,
          value TEXT NOT NULL,
          expires INTEGER NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_cache_expires ON cache (expires)",
        "CREATE TABLE IF NOT EXISTS admins (
          user_id INTEGER PRIMARY KEY
        )",
    ];
} else {
$queries = [

"CREATE TABLE IF NOT EXISTS `users` (
  `user_id`  BIGINT UNSIGNED PRIMARY KEY,
  `step`     VARCHAR(100) DEFAULT NULL,
  `save`     TEXT,
  `ban`      VARCHAR(10) DEFAULT NULL,
  `flood`    BIGINT DEFAULT 0,
  `created`  VARCHAR(20) DEFAULT NULL,
  KEY `idx_users_ban` (`ban`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

"CREATE TABLE IF NOT EXISTS `bundles` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code`       VARCHAR(12) NOT NULL,
  `password`   VARCHAR(255) DEFAULT NULL,
  `max_dl`     INT UNSIGNED NOT NULL DEFAULT 0,
  `downloads`  INT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` INT DEFAULT NULL,
  `created`    VARCHAR(20) DEFAULT NULL,
  UNIQUE KEY `uk_bundles_code` (`code`),
  KEY `idx_bundles_downloads` (`downloads`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

"CREATE TABLE IF NOT EXISTS `bundle_items` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `bundle_id`  INT UNSIGNED NOT NULL,
  `file_id`    VARCHAR(200) NOT NULL,
  `thumb`      VARCHAR(200) DEFAULT NULL,
  `type`       VARCHAR(20) NOT NULL,
  `size`       VARCHAR(20) DEFAULT NULL,
  `caption`    TEXT,
  `likes`      INT UNSIGNED NOT NULL DEFAULT 0,
  `dislikes`   INT UNSIGNED NOT NULL DEFAULT 0,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY `uk_bundle_items_file_id` (`file_id`),
  KEY `idx_bundle_items_bundle` (`bundle_id`, `sort_order`, `id`),
  CONSTRAINT `fk_bundle_items_bundle` FOREIGN KEY (`bundle_id`) REFERENCES `bundles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

"CREATE TABLE IF NOT EXISTS `settings` (
  `id`             TINYINT UNSIGNED PRIMARY KEY,
  `status`         VARCHAR(10) DEFAULT 'on',
  `owner`          BIGINT DEFAULT NULL,
  `start_text`     TEXT,
  `caption`        TEXT,
  `lefts`          TEXT,
  `offline_text`   TEXT,
  `getfile`        VARCHAR(100) DEFAULT '😍 دریافت فایل 😍',
  `channels`       TEXT,
  `media_channel`  VARCHAR(100) DEFAULT NULL,
  `ad_text`        TEXT,
  `ad_msg_chat`    BIGINT DEFAULT NULL,
  `ad_msg_id`      BIGINT DEFAULT NULL,
  `ad_position`    VARCHAR(10) DEFAULT 'after',
  `ad_active`      VARCHAR(10) DEFAULT 'off',
  `del_mode`       VARCHAR(10) DEFAULT 'off',
  `del_time`       INT DEFAULT 30,
  `like_active`    VARCHAR(10) DEFAULT 'off',
  `shortlink`      VARCHAR(10) DEFAULT 'off',
  `top_active`     VARCHAR(10) DEFAULT 'off',
  `top_limit`      INT DEFAULT 20,
  `contact_active` VARCHAR(10) DEFAULT 'off',
  `seen_active`    VARCHAR(10) DEFAULT 'off',
  `seen_channel`   VARCHAR(100) DEFAULT NULL,
  `seen_time`      INT DEFAULT 60,
  `album`          VARCHAR(10) DEFAULT 'off',
  `antispam`       VARCHAR(10) DEFAULT 'off',
  `antispam_time`  INT DEFAULT 1,
  `left_active`    VARCHAR(10) DEFAULT 'off',
  `inline_active`  VARCHAR(10) DEFAULT 'off',
  `sending`        VARCHAR(10) DEFAULT 'no',
  `blocked`        INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

"CREATE TABLE IF NOT EXISTS `lock_rules` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `channel`      VARCHAR(100) NOT NULL,
  `kind`         VARCHAR(16) NOT NULL,
  `expires_at`   INT NOT NULL DEFAULT 0,
  `target_count` INT NOT NULL DEFAULT 0,
  `start_joins`  INT NOT NULL DEFAULT 0,
  `created`      INT NOT NULL,
  KEY `idx_lock_rules_kind` (`kind`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

"CREATE TABLE IF NOT EXISTS `jobs` (
  `id`       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `type`     VARCHAR(30) NOT NULL,
  `payload`  TEXT NOT NULL,
  `due_at`   INT NOT NULL,
  `status`   VARCHAR(10) NOT NULL DEFAULT 'pending',
  `attempts` INT NOT NULL DEFAULT 0,
  `created`  INT NOT NULL,
  KEY `idx_jobs_due` (`status`, `due_at`),
  KEY `idx_jobs_type_status` (`type`, `status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

"CREATE TABLE IF NOT EXISTS `cache` (
  `key`     VARCHAR(190) NOT NULL PRIMARY KEY,
  `value`   TEXT NOT NULL,
  `expires` INT NOT NULL,
  KEY `idx_cache_expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

"CREATE TABLE IF NOT EXISTS `admins` (
  `user_id` BIGINT UNSIGNED PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

"CREATE TABLE IF NOT EXISTS `file_likes` (
  `file_id` INT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `created` INT NOT NULL,
  PRIMARY KEY (`file_id`, `user_id`),
  KEY `idx_file_likes_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
];
}

foreach ($queries as $q) {
    $db->query($q);
}

if (!$db->select('settings', 'id', ['id' => 1])) {
    $defaultTexts = (array)$config->get('default_texts', []);
    $db->insert('settings', [
        'id'            => 1,
        'status'        => 'on',
        'owner'         => $config->get('owner'),
        'getfile'       => (string)($defaultTexts['getfile'] ?? '😍 دریافت فایل 😍'),
        'start_text'    => (string)($defaultTexts['start'] ?? ''),
        'caption'       => (string)($defaultTexts['caption'] ?? ''),
        'lefts'         => (string)($defaultTexts['lefts'] ?? ''),
        'del_mode'      => 'off',
        'del_time'      => 30,
        'top_limit'     => 20,
        'seen_time'     => 60,
        'antispam_time' => 1,
    ]);
} elseif ((int)$config->get('owner', 0) > 0) {
    $db->update('settings', ['owner' => (int)$config->get('owner')], ['id' => 1]);
}

$migrator = new Uploderbot\Core\Migrator($db, $app->logger());
$applied = $migrator->run(Uploderbot\Core\Migrator::loadDirectory(UPLODERBOT_ROOT . '/database/migrations'));

echo "✅ نصب کامل شد. جداول: users, bundles, bundle_items, lock_rules, settings, jobs, cache, admins, file_likes\n";
if ($applied !== []) {
    echo '🧬 مایگریشن‌های اجراشده: نسخه ' . implode(', ', $applied) . "\n";
}
echo "\nمرحله بعد (VPS):\n";
echo "1) فایل .env یا config/app.php را با توکن، مالک و دیتابیس پر کنید.\n";
echo "2) وب‌هوک را ست کنید: php bin/setwebhook.php INSTALL_KEY set https://domain.tld/webhook.php\n";
echo "3) ورکر پس‌زمینه را تحت Supervisor/systemd روشن کنید: php bin/worker.php\n";
$app->db()->close();
