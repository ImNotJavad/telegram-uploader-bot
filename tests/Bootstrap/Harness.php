<?php
declare(strict_types=1);

namespace {
    if (PHP_SAPI !== 'cli') {
        http_response_code(403);
        exit('CLI only');
    }

    if (!defined('UPLODERBOT_ROOT')) {
        define('UPLODERBOT_ROOT', dirname(__DIR__, 2));
    }
    require_once UPLODERBOT_ROOT . '/src/bootstrap.php';

    putenv('UPLODERBOT_CONFIG=' . dirname(__DIR__) . '/config.test.php');

    if (!class_exists('TestAPI')) {
        class TestAPI extends \Uploderbot\Core\TelegramAPI
        {
            /** @param array<string, mixed> $params */
            #[\Override]
            public function httpCall(string $method, array $params): ?object
            {
                $GLOBALS['__tg'][] = ['method' => $method, 'params' => $params];
                $mid = ++$GLOBALS['__msg_id'];
                if ($method === 'getMe') {
                    return (object)['ok' => true, 'result' => (object)['id' => 111, 'username' => 'testbot']];
                }
                if ($method === 'getChatMember') {
                    $status = getenv('TEST_FORCE_LEFT')
                        ? 'left'
                        : ((int)($params['user_id'] ?? 0) === 111 ? 'administrator' : 'member');
                    return (object)['ok' => true, 'result' => (object)['status' => $status]];
                }
                if ($method === 'getChatMemberCount') {
                    $cnt = getenv('TEST_MEMBER_COUNT');
                    return (object)['ok' => true, 'result' => $cnt !== false && $cnt !== '' ? (int)$cnt : 100];
                }
                if ($method === 'getChat') {
                    return (object)['ok' => true, 'result' => (object)['invite_link' => 'https://t.me/join/test']];
                }
                if ($method === 'sendMediaGroup') {
                    return (object)['ok' => true, 'result' => [
                        (object)['message_id' => $mid],
                        (object)['message_id' => $mid + 1],
                    ]];
                }
                if (str_starts_with($method, 'send') || str_starts_with($method, 'copy') || str_starts_with($method, 'forward')) {
                    return (object)['ok' => true, 'result' => (object)['message_id' => $mid]];
                }
                return (object)['ok' => true, 'result' => true];
            }
        }
    }

    function harness_db_file(): string
    {
        return UPLODERBOT_ROOT . '/storage/tmp/test.db';
    }

    function harness_reset(): void
    {
        foreach ([harness_db_file(), UPLODERBOT_ROOT . '/storage/logs/test/error.log'] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
    }

    function harness_schema(\PDO $pdo): void
    {
        $pdo->exec('PRAGMA journal_mode=WAL');
        $pdo->exec('PRAGMA busy_timeout=5000');
        $pdo->exec('PRAGMA foreign_keys=ON');
        $pdo->exec("
CREATE TABLE users (
  user_id INTEGER PRIMARY KEY,
  step TEXT, save TEXT, ban TEXT, flood INTEGER DEFAULT 0, created TEXT,
  lang TEXT DEFAULT 'fa', ref_by INTEGER DEFAULT NULL, is_reseller INTEGER NOT NULL DEFAULT 0,
  vip_until INTEGER NOT NULL DEFAULT 0,
  first_name TEXT DEFAULT NULL, username TEXT DEFAULT NULL,
  joined_at INTEGER NOT NULL DEFAULT 0, last_seen INTEGER NOT NULL DEFAULT 0,
  is_blocked INTEGER NOT NULL DEFAULT 0, left_at INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX idx_users_ban ON users (ban);
CREATE INDEX idx_users_created ON users (created);
CREATE INDEX idx_users_reseller ON users (is_reseller);
CREATE INDEX idx_users_last_seen ON users (last_seen);
CREATE INDEX idx_users_joined_at ON users (joined_at);
CREATE INDEX idx_users_blocked ON users (is_blocked);
CREATE INDEX idx_users_left_at ON users (left_at);
CREATE INDEX idx_users_vip_until ON users (vip_until);
CREATE TABLE bundles (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  code TEXT NOT NULL UNIQUE,
  slug TEXT DEFAULT NULL,
  password TEXT,
  max_dl INTEGER DEFAULT 0,
  downloads INTEGER DEFAULT 0,
  expires_at INTEGER DEFAULT NULL,
  created TEXT,
  uploader_id INTEGER DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'approved',
  created_ts INTEGER NOT NULL DEFAULT 0
);
CREATE UNIQUE INDEX idx_bundles_slug ON bundles (slug);
CREATE INDEX idx_bundles_downloads ON bundles (downloads, id);
CREATE INDEX idx_bundles_uploader ON bundles (uploader_id, created_ts);
CREATE INDEX idx_bundles_created_uploader ON bundles (created_ts, uploader_id);
CREATE INDEX idx_bundles_status ON bundles (status);
CREATE TABLE bundle_items (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  bundle_id INTEGER NOT NULL REFERENCES bundles(id) ON DELETE CASCADE,
  file_id TEXT NOT NULL UNIQUE,
  file_unique_id TEXT DEFAULT NULL,
  thumb TEXT,
  type TEXT NOT NULL,
  size TEXT,
  caption TEXT,
  likes INTEGER DEFAULT 0,
  dislikes INTEGER DEFAULT 0,
  sort_order INTEGER DEFAULT 0,
  storage_msg_id INTEGER DEFAULT NULL
);
CREATE INDEX idx_items_unique_id ON bundle_items (file_unique_id);
CREATE INDEX idx_bundle_items_bundle ON bundle_items (bundle_id, sort_order, id);
CREATE TABLE file_likes (
  file_id INTEGER NOT NULL, user_id INTEGER NOT NULL, created INTEGER NOT NULL,
  PRIMARY KEY (file_id, user_id)
);
CREATE TABLE settings (
  id INTEGER PRIMARY KEY, status TEXT DEFAULT 'on', owner INTEGER, start_text TEXT,
  caption TEXT, lefts TEXT, offline_text TEXT, getfile TEXT, channels TEXT, media_channel TEXT,
  ad_text TEXT, ad_msg_chat INTEGER DEFAULT NULL, ad_msg_id INTEGER DEFAULT NULL, ad_position TEXT DEFAULT 'after',
  ad_active TEXT DEFAULT 'off', del_mode TEXT DEFAULT 'off', del_time INTEGER DEFAULT 30,
  like_active TEXT DEFAULT 'off', shortlink TEXT DEFAULT 'off', top_active TEXT DEFAULT 'off',
  top_limit INTEGER DEFAULT 20, contact_active TEXT DEFAULT 'off', seen_active TEXT DEFAULT 'off',
  seen_channel TEXT, seen_time INTEGER DEFAULT 60, album TEXT DEFAULT 'off',
  antispam TEXT DEFAULT 'off', antispam_time INTEGER DEFAULT 1, left_active TEXT DEFAULT 'off',
  inline_active TEXT DEFAULT 'off', sending TEXT DEFAULT 'no', blocked INTEGER DEFAULT 0,
  ref_lock_min INTEGER NOT NULL DEFAULT 0,
  log_group TEXT DEFAULT NULL,
  storage_channel TEXT DEFAULT NULL,
  public_upload TEXT DEFAULT 'off',
  daily_quota INTEGER NOT NULL DEFAULT 5,
  vip_quota INTEGER NOT NULL DEFAULT 50,
  moderation_active TEXT DEFAULT 'off',
  caption_clean TEXT DEFAULT 'off'
);
CREATE TABLE lock_rules (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  channel TEXT NOT NULL,
  kind TEXT NOT NULL,
  expires_at INTEGER DEFAULT 0,
  target_count INTEGER DEFAULT 0,
  start_joins INTEGER DEFAULT 0,
  created INTEGER NOT NULL
);
CREATE INDEX idx_lock_rules_kind ON lock_rules (kind, expires_at);
CREATE TABLE jobs (
  id INTEGER PRIMARY KEY AUTOINCREMENT, type TEXT NOT NULL, payload TEXT NOT NULL,
  due_at INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'pending',
  attempts INTEGER DEFAULT 0, created INTEGER NOT NULL
);
CREATE INDEX idx_jobs_due ON jobs (status, due_at);
CREATE INDEX idx_jobs_type_status ON jobs (type, status, id);
CREATE INDEX idx_jobs_status_created ON jobs (status, created);
CREATE TABLE cache (
  \"key\" TEXT PRIMARY KEY, value TEXT NOT NULL, expires INTEGER NOT NULL
);
CREATE INDEX idx_cache_expires ON cache (expires);
CREATE TABLE migrations (
  version INTEGER PRIMARY KEY, ran_at INTEGER NOT NULL
);
CREATE TABLE admins (user_id INTEGER PRIMARY KEY, permissions TEXT DEFAULT NULL);
CREATE TABLE user_favorites (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  bundle_code TEXT NOT NULL,
  created_at INTEGER NOT NULL
);
CREATE UNIQUE INDEX idx_fav_user_code ON user_favorites (user_id, bundle_code);
CREATE TABLE download_history (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  bundle_code TEXT NOT NULL,
  downloaded_at INTEGER NOT NULL
);
CREATE INDEX idx_dl_history_user ON download_history (user_id, downloaded_at);
CREATE INDEX idx_dl_history_time_user ON download_history (downloaded_at, user_id);
CREATE TABLE bundle_tags (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  bundle_code TEXT NOT NULL,
  tag TEXT NOT NULL
);
CREATE UNIQUE INDEX idx_bundle_tag ON bundle_tags (bundle_code, tag);
CREATE TABLE utm_links (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  slug TEXT NOT NULL,
  label TEXT NOT NULL,
  clicks INTEGER NOT NULL DEFAULT 0,
  created_by INTEGER NOT NULL,
  created_at INTEGER NOT NULL
);
CREATE UNIQUE INDEX idx_utm_slug ON utm_links (slug);
CREATE TABLE referrals (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  referrer_id INTEGER NOT NULL,
  referred_id INTEGER NOT NULL,
  created_at INTEGER NOT NULL
);
CREATE UNIQUE INDEX idx_ref_pair ON referrals (referred_id);
CREATE INDEX idx_ref_referrer ON referrals (referrer_id);
CREATE TABLE audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id INTEGER NOT NULL,
  action TEXT NOT NULL,
  target TEXT NOT NULL DEFAULT '',
  details TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL
);
CREATE INDEX idx_audit_admin ON audit_logs (admin_id, created_at);
CREATE INDEX idx_audit_created ON audit_logs (created_at);
CREATE TABLE tickets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  category TEXT NOT NULL DEFAULT 'support',
  target_code TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'open',
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
);
CREATE INDEX idx_tickets_user_status ON tickets (user_id, status);
CREATE INDEX idx_tickets_status_updated ON tickets (status, updated_at);
CREATE TABLE ticket_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER NOT NULL,
  sender_id INTEGER NOT NULL,
  sender_role TEXT NOT NULL DEFAULT 'user',
  message_text TEXT DEFAULT NULL,
  file_id TEXT DEFAULT NULL,
  file_type TEXT DEFAULT NULL,
  created_at INTEGER NOT NULL
);
CREATE INDEX idx_ticket_msgs_ticket ON ticket_messages (ticket_id, id);
        ");
        $c = require dirname(__DIR__) . '/config.test.php';
        $stmt = $pdo->prepare('INSERT INTO settings (id, status, owner, getfile, start_text, caption, lefts, del_mode, del_time, top_limit, seen_time, antispam_time)
                VALUES (1, :status, :owner, :getfile, :start_text, :caption, :lefts, :del_mode, 30, 20, 60, 1)');
        $stmt->execute([
            'status'     => 'on',
            'owner'      => $c['owner'],
            'getfile'    => (string)$c['default_texts']['getfile'],
            'start_text' => (string)$c['default_texts']['start'],
            'caption'    => '',
            'lefts'      => '',
            'del_mode'   => 'off',
        ]);
    }

    function harness_boot(): \Uploderbot\Core\App
    {
        $dbFile = harness_db_file();
        if (!is_dir(dirname($dbFile))) {
            @mkdir(dirname($dbFile), 0755, true);
        }
        $fresh = !is_file($dbFile);
        $pdo = new \PDO('sqlite:' . $dbFile);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        if ($fresh) {
            harness_schema($pdo);
        }
        $pdo = null;

        $app = \Uploderbot\Core\App::boot(UPLODERBOT_ROOT);
        $app->setApi(new TestAPI('TEST-TOKEN', $app->logger(), $app->cache()));
        if (!isset($GLOBALS['__tg'])) {
            $GLOBALS['__tg'] = [];
        }
        if (!isset($GLOBALS['__msg_id'])) {
            $GLOBALS['__msg_id'] = 100;
        }
        return $app;
    }

    function t_pdo(): \PDO
    {
        $pdo = new \PDO('sqlite:' . harness_db_file());
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA busy_timeout=5000');
        return $pdo;
    }

    function t_msg(int $uid, string $text, ?int $mid = null, string $first = 'علی'): object
    {
        $mid ??= ++$GLOBALS['__msg_id'];
        return (object)[
            'update_id' => $mid,
            'message'   => (object)[
                'message_id' => $mid,
                'from'       => (object)['id' => $uid, 'first_name' => $first],
                'chat'       => (object)['id' => $uid],
                'text'       => $text,
            ],
        ];
    }

    function t_cb(int $uid, string $data, ?int $mid = null): object
    {
        $mid ??= ++$GLOBALS['__msg_id'];
        return (object)[
            'update_id'      => $mid,
            'callback_query' => (object)[
                'id'      => 'cbq' . $mid,
                'from'    => (object)['id' => $uid, 'first_name' => 'علی'],
                'message' => (object)['message_id' => $mid, 'chat' => (object)['id' => $uid]],
                'data'    => $data,
            ],
        ];
    }

    function t_photo(int $uid, string $fileId = 'PHOTO-1', ?int $mid = null): object
    {
        $mid ??= ++$GLOBALS['__msg_id'];
        return (object)[
            'update_id' => $mid,
            'message'   => (object)[
                'message_id' => $mid,
                'from'       => (object)['id' => $uid, 'first_name' => 'علی'],
                'chat'       => (object)['id' => $uid],
                'photo'      => [(object)['file_id' => $fileId, 'file_size' => 12345]],
            ],
        ];
    }

    function t_left(int $uid, string $channelUser = 'testch', ?int $mid = null): object
    {
        $mid ??= ++$GLOBALS['__msg_id'];
        return (object)[
            'update_id'   => $mid,
            'chat_member' => (object)[
                'chat'            => (object)['id' => -100123456, 'type' => 'channel', 'username' => $channelUser],
                'from'            => (object)['id' => $uid],
                'new_chat_member' => (object)[
                    'status' => 'left',
                    'user'   => (object)['id' => $uid, 'first_name' => 'علی'],
                ],
            ],
        ];
    }

    function t_inline(int $uid, string $query, ?int $mid = null): object
    {
        $mid ??= ++$GLOBALS['__msg_id'];
        return (object)[
            'update_id'    => $mid,
            'inline_query' => (object)[
                'id'    => 'iq' . $mid,
                'from'  => (object)['id' => $uid, 'first_name' => 'علی'],
                'query' => $query,
            ],
        ];
    }

    function t_clear(): void { $GLOBALS['__tg'] = []; }

    /** @return array<int, array<string, mixed>> */
    function t_calls(?string $method = null): array
    {
        if ($method === null) {
            return $GLOBALS['__tg'];
        }
        return array_values(array_filter(
            $GLOBALS['__tg'],
            static fn (array $c): bool => $c['method'] === $method
        ));
    }

    function t_hasText(string $needle, ?string $method = null): bool
    {
        foreach (t_calls($method) as $c) {
            if (str_contains((string)($c['params']['text'] ?? ''), $needle)) {
                return true;
            }
        }
        return false;
    }

    function ok(bool $cond, string $name): void
    {
        global $pass, $fail;
        if ($cond) {
            $pass++;
            echo "  ✔ {$name}\n";
        } else {
            $fail++;
            echo "  ✘ {$name}\n";
        }
    }
}
