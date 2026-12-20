<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Analytics;

use Uploderbot\Core\Cache;
use Uploderbot\Core\Database;
use Uploderbot\Core\JobQueue;
use Uploderbot\Core\Logger;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\AdminRepository;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Channel;
use Uploderbot\Shared\Lang;

/**
 * سرویس محاسبه آمار ربات و گزارش سلامت سرور (/health)
 */
final class StatsService
{
    public function __construct(
        private readonly Database $db,
        private readonly Cache $cache,
        private readonly JobQueue $jobs,
        private readonly Logger $logger,
        private readonly Settings $settings,
        private readonly UserRepository $users,
        private readonly MediaRepository $media,
        private readonly AdminRepository $admins,
        private readonly ?TelegramAPI $api = null,
    ) {}

    /** @return array{status: string, total: int, active: int, percent: float, blocked: int, banned: int, admins: int, media_total: int, with_password: int} */
    public function summary(string $lang = 'fa'): array
    {
        $status = Lang::t($this->settings->get('status', 'on') === 'on' ? 'active_label' : 'inactive_label', $lang);
        $userStats = $this->users->statsCounts();
        $mediaStats = $this->media->statsCounts();
        $total = $userStats['total'];
        $banned = $userStats['banned'];
        $blocked = $userStats['blocked'];
        $active = max(0, $total - $blocked);
        $percent = $total > 0 ? round($active / $total * 100, 1) : 0.0;

        return [
            'status'        => $status,
            'total'         => $total,
            'active'        => $active,
            'percent'       => (float)$percent,
            'blocked'       => $blocked,
            'banned'        => $banned,
            'admins'        => $this->admins->count(),
            'media_total'   => $mediaStats['total'],
            'with_password' => $mediaStats['with_password'],
        ];
    }

    /** @return array<string, mixed> */
    public function health(string $diskPath = ''): array
    {
        $root = $diskPath !== ''
            ? $diskPath
            : (defined('UPLODERBOT_ROOT') ? (string)UPLODERBOT_ROOT : dirname(__DIR__, 3));

        $t0 = microtime(true);
        $dbOk = true;
        try {
            $this->db->fetchColumn('SELECT 1');
        } catch (\Throwable $e) {
            $dbOk = false;
            $this->logger->warnThrottled('health_db', 'health: DB check failed: ' . $e->getMessage(), 30);
        }
        $dbMs = round((microtime(true) - $t0) * 1000, 2);

        $cacheOk = false;
        try {
            $probeKey = 'health:probe:' . getmypid();
            $this->cache->set($probeKey, '1', 10);
            $cacheOk = $this->cache->get($probeKey) === '1';
            $this->cache->forget($probeKey);
        } catch (\Throwable $e) {
            $this->logger->warnThrottled('health_cache', 'health: cache probe failed: ' . $e->getMessage(), 30);
        }

        $redisEnabled = $this->cache->isRedisEnabled();
        $redisUp = $this->cache->hasRedis();
        $redisPing = $redisUp ? $this->cache->pingRedis() : false;
        $redisCircuitOpen = $this->cache->isRedisCircuitOpen();
        $redisCooldown = $this->cache->redisCooldownRemaining();

        $totalBytes = @disk_total_space($root);
        $freeBytes = @disk_free_space($root);
        $diskTotalGb = (is_float($totalBytes) && $totalBytes > 0) ? round($totalBytes / 1073741824, 2) : null;
        $diskFreeGb  = (is_float($freeBytes) && $freeBytes >= 0) ? round($freeBytes / 1073741824, 2) : null;
        $diskFreePct = (is_float($totalBytes) && is_float($freeBytes) && $totalBytes > 0)
            ? round(($freeBytes / $totalBytes) * 100, 1)
            : null;

        $channels = Channel::lockedChannels($this->settings);
        $channelsTotal = count($channels);
        $channelsOk = 0;
        $channelsBroken = [];
        if ($channelsTotal > 0 && $this->api !== null) {
            $me = $this->api->getMe();
            if ($me && !empty($me->ok) && isset($me->result->id)) {
                $botId = (int)$me->result->id;
                $requests = [];
                foreach ($channels as $idx => $ch) {
                    $requests[$idx] = [
                        'method' => 'getChatMember',
                        'params' => [
                            'chat_id' => Channel::normalizeChannelId($ch),
                            'user_id' => $botId,
                        ],
                    ];
                }
                $responses = count($requests) === 1
                    ? [0 => $this->api->getChatMember((string)$requests[0]['params']['chat_id'], $botId)]
                    : $this->api->callBatch($requests, min(10, count($requests)));
                foreach ($channels as $idx => $ch) {
                    $res = $responses[$idx] ?? null;
                    $status = ($res && !empty($res->ok)) ? (string)($res->result->status ?? '') : '';
                    if (in_array($status, ['administrator', 'creator'], true)) {
                        $channelsOk++;
                    } else {
                        $channelsBroken[] = $ch;
                    }
                }
            } else {
                $channelsBroken = $channels;
            }
        }

        $jobStats = $this->jobs->statusCounts();
        $hb = $this->cache->get('worker:heartbeat');

        return [
            'php'                => PHP_VERSION,
            'db_ok'              => $dbOk,
            'db_driver'          => $this->db->driver(),
            'db_ms'              => $dbMs,
            'cache_ok'           => $cacheOk,
            'redis_enabled'      => $redisEnabled,
            'redis'              => $redisUp,
            'redis_ping'         => $redisPing,
            'redis_circuit_open' => $redisCircuitOpen,
            'redis_cooldown'     => $redisCooldown,
            'apcu'               => $this->cache->hasApcu(),
            'memory_mb'          => round(memory_get_usage(true) / 1048576, 1),
            'disk_free_gb'       => $diskFreeGb,
            'disk_total_gb'      => $diskTotalGb,
            'disk_free_pct'      => $diskFreePct,
            'channels_total'     => $channelsTotal,
            'channels_ok'        => $channelsOk,
            'channels_broken'    => $channelsBroken,
            'jobs_pending'       => $jobStats['pending'],
            'jobs_done'          => $jobStats['done'],
            'jobs_failed'        => $jobStats['failed'],
            'worker_heartbeat'   => $hb !== null ? (int)$hb : 0,
            'log_errors'         => $this->logger->currentMonthErrorCount(),
            'log_size_kb'        => round($this->logger->activeFileSize() / 1024, 1),
        ];
    }

    /** @return array{new_users: int, prev_new_users: int, active_users: int, inactive_users: int, downloads: int, growth_pct: float} */
    public function activitySummary(int $seconds): array
    {
        $sec = max(60, $seconds);
        $useCache = $this->cache->hasRedis() || $this->cache->hasApcu();
        if ($useCache) {
            $cached = $this->cache->get('stats_win:' . $sec);
            if ($cached !== null && $cached !== '') {
                $dec = json_decode($cached, true);
                if (is_array($dec)) {
                    return $dec;
                }
            }
        }

        $now = time();
        $since = $now - $sec;
        $prevSince = $since - $sec;

        $row = $this->db->fetchOne(
            'SELECT '
            . 'COALESCE(SUM(CASE WHEN joined_at >= :s1 THEN 1 ELSE 0 END), 0) AS new_u, '
            . 'COALESCE(SUM(CASE WHEN joined_at >= :ps AND joined_at < :s2 THEN 1 ELSE 0 END), 0) AS prev_u, '
            . 'COALESCE(SUM(CASE WHEN last_seen >= :s3 THEN 1 ELSE 0 END), 0) AS active_u, '
            . 'COALESCE(SUM(CASE WHEN last_seen < :s4 OR last_seen = 0 THEN 1 ELSE 0 END), 0) AS inactive_u '
            . 'FROM users',
            [':s1' => $since, ':ps' => $prevSince, ':s2' => $since, ':s3' => $since, ':s4' => $since]
        );
        $dl = (int)$this->db->fetchColumn(
            'SELECT COUNT(*) FROM download_history WHERE downloaded_at >= :s',
            [':s' => $since]
        );
        $newU = (int)($row['new_u'] ?? 0);
        $prevU = (int)($row['prev_u'] ?? 0);
        $growth = $prevU > 0 ? round((($newU - $prevU) / $prevU) * 100, 1) : ($newU > 0 ? 100.0 : 0.0);

        $res = [
            'new_users'      => $newU,
            'prev_new_users' => $prevU,
            'active_users'   => (int)($row['active_u'] ?? 0),
            'inactive_users' => (int)($row['inactive_u'] ?? 0),
            'downloads'      => $dl,
            'growth_pct'     => $growth,
        ];
        if ($useCache) {
            $this->cache->set('stats_win:' . $sec, (string)json_encode($res), 60);
        }
        return $res;
    }

    /** @return array<int, array<string, mixed>> */
    public function userList(string $type, int $seconds = 86400, int $limit = 20): array
    {
        $limit = max(1, min(5000, $limit));
        $since = time() - max(60, $seconds);

        return match ($type) {
            'active' => $this->db->fetchAll(
                "SELECT user_id, first_name, username, last_seen AS metric FROM users WHERE last_seen >= :s ORDER BY last_seen DESC LIMIT {$limit}",
                [':s' => $since]
            ),
            'inactive' => $this->db->fetchAll(
                "SELECT user_id, first_name, username, last_seen AS metric FROM users WHERE last_seen < :s OR last_seen = 0 ORDER BY last_seen ASC LIMIT {$limit}",
                [':s' => $since]
            ),
            'banned' => $this->db->fetchAll(
                "SELECT user_id, first_name, username, last_seen AS metric FROM users WHERE ban = 'yes' ORDER BY user_id DESC LIMIT {$limit}"
            ),
            'blocked' => $this->db->fetchAll(
                "SELECT user_id, first_name, username, last_seen AS metric FROM users WHERE is_blocked = 1 ORDER BY user_id DESC LIMIT {$limit}"
            ),
            'left' => $this->db->fetchAll(
                "SELECT user_id, first_name, username, left_at AS metric FROM users WHERE left_at > 0 ORDER BY left_at DESC LIMIT {$limit}"
            ),
            'top_dl' => $this->db->fetchAll(
                "SELECT dh.user_id AS user_id, u.first_name, u.username, COUNT(dh.id) AS metric "
                . "FROM download_history dh LEFT JOIN users u ON u.user_id = dh.user_id "
                . "WHERE dh.downloaded_at >= :s "
                . "GROUP BY dh.user_id, u.first_name, u.username ORDER BY metric DESC, dh.user_id ASC LIMIT {$limit}",
                [':s' => $since]
            ),
            'top_up' => $this->db->fetchAll(
                "SELECT b.uploader_id AS user_id, u.first_name, u.username, COUNT(b.id) AS metric "
                . "FROM bundles b LEFT JOIN users u ON u.user_id = b.uploader_id "
                . "WHERE b.uploader_id IS NOT NULL AND b.created_ts >= :s "
                . "GROUP BY b.uploader_id, u.first_name, u.username ORDER BY metric DESC, b.uploader_id ASC LIMIT {$limit}",
                [':s' => $since]
            ),
            default => [],
        };
    }

    /** @return list<int> */
    public function userListIds(string $type, int $seconds = 86400, int $limit = 5000): array
    {
        $rows = $this->userList($type, $seconds, $limit);
        return array_values(array_unique(array_filter(
            array_map(static fn (array $r): int => (int)($r['user_id'] ?? 0), $rows),
            static fn (int $id): bool => $id > 0
        )));
    }

    /** @return list<string> هشدارهای فعال سلامت سرور برای پایش خودکار مالک */
    public function watchdogAlerts(string $diskPath, string $lang = 'fa'): array
    {
        $alerts = [];
        $jobStats = $this->jobs->statusCounts();
        if ($jobStats['failed'] > 0 && $this->cache->get('wd_alert:jobs_failed') === null) {
            $this->cache->set('wd_alert:jobs_failed', '1', 21600);
            $alerts[] = Lang::t('watchdog_jobs_failed', $lang, ['COUNT' => $jobStats['failed']]);
        }
        $total = @disk_total_space($diskPath);
        $free = @disk_free_space($diskPath);
        if (is_float($total) && is_float($free) && $total > 0) {
            $freePct = ($free / $total) * 100.0;
            if ($freePct < 10.0 && $this->cache->get('wd_alert:disk') === null) {
                $this->cache->set('wd_alert:disk', '1', 21600);
                $pctStr = round($freePct, 1);
                $alerts[] = Lang::t('watchdog_disk_low', $lang, ['PCT' => $pctStr]);
            }
        }
        return $alerts;
    }
}
