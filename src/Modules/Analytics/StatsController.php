<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Analytics;

use Uploderbot\Core\App;
use Uploderbot\Core\Context;
use Uploderbot\Core\JobQueue;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\BackupJob;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\Broadcast\BroadcastService;
use Uploderbot\Modules\Broadcast\BroadcastView;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\Validator;

/**
 * آمار ربات، آمار بازه‌های زمانی، خروجی لیست‌ها، ارسال هدفمند، سلامت VPS و بکاپ (دوزبانه FA + EN)
 */
final class StatsController
{
    public function __construct(
        private readonly App $app,
        private readonly JobQueue $jobs,
        private readonly StatsService $statsService,
        private readonly BroadcastService $broadcast,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
    ) {}

    public function stats(Context $ctx): void
    {
        $lang = $ctx->lang();
        $s = $this->statsService->summary($lang);
        $this->api->sendText(
            AnalyticsView::statsText(
                $s['status'],
                $s['total'],
                $s['active'],
                $s['percent'],
                $s['blocked'],
                $s['banned'],
                $s['admins'],
                $s['media_total'],
                $s['with_password'],
                $lang
            ),
            $this->analyticsKeyboard(86400, $lang),
            null,
            $ctx->chatId()
        );
    }

    public function statsWindow(Context $ctx): void
    {
        $sec = (int)$ctx->cbSuffix('stats_win|');
        if ($sec <= 0) {
            $this->api->answerCallback($ctx->callbackId());
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $this->sendWindowReport($ctx->chatId(), $sec, $ctx->messageId(), $ctx->lang());
    }

    public function statsCustomAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('stats_custom_win');
        $this->api->sendText(Lang::t('stats_custom_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function statsCustomShow(Context $ctx): void
    {
        $lang = $ctx->lang();
        $raw = strtolower(trim($ctx->text()));
        $seconds = 0;
        if (preg_match('/^(\d+)h$/', $raw, $m)) {
            $seconds = (int)$m[1] * 3600;
        } elseif (preg_match('/^(\d+)d?$/', $raw, $m)) {
            $seconds = (int)$m[1] * 86400;
        }
        if ($seconds < 3600 || $seconds > 3650 * 86400) {
            $this->api->sendText(Lang::t('stats_custom_invalid', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->panel->home($ctx);
        $this->sendWindowReport($ctx->chatId(), $seconds, 0, $lang);
    }

    public function userList(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = explode('|', $ctx->data(), 3);
        $type = $parts[1] ?? 'active';
        $sec = isset($parts[2]) && ctype_digit($parts[2]) ? (int)$parts[2] : 86400;
        $this->api->answerCallback($ctx->callbackId());

        $rows = $this->statsService->userList($type, $sec, 20);
        $title = $this->listTitle($type, $lang);
        if ($rows === []) {
            $this->api->sendText(Lang::t('stats_list_empty', $lang, ['TITLE' => $title]), null, null, $ctx->chatId());
            return;
        }

        $out = Lang::t('stats_list_header', $lang, ['TITLE' => $title]);
        $defUser = Lang::t('stats_default_user', $lang);
        foreach ($rows as $i => $r) {
            $uid = (int)$r['user_id'];
            $name = Validator::escapeHtml((string)($r['first_name'] ?? $defUser), 24);
            $uname = !empty($r['username']) ? ' @' . Validator::escapeHtml((string)$r['username'], 32) : '';
            $extra = match ($type) {
                'top_dl' => ' — 📥 ' . (int)$r['metric'],
                'top_up' => ' — 📤 ' . (int)$r['metric'],
                default  => '',
            };
            $out .= ($i + 1) . ") <code>{$uid}</code> | {$name}{$uname}{$extra}\n";
        }
        $rowsKb = [
            [['text' => Lang::t('stats_export_btn', $lang), 'callback_data' => "uexport|{$type}|{$sec}"]],
        ];
        if (in_array($type, ['active', 'inactive', 'left', 'top_dl', 'top_up'], true)) {
            $rowsKb[] = [['text' => Lang::t('stats_seg_bc_btn', $lang), 'callback_data' => "bc_seg|{$type}|{$sec}"]];
        }
        $kb = Keyboard::inline($rowsKb);
        $this->api->sendText($out, $kb, null, $ctx->chatId());
    }

    public function segmentBroadcastAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = $ctx->cbParts(3);
        $type = $parts[1] ?? 'active';
        $sec = isset($parts[2]) && ctype_digit($parts[2]) ? (int)$parts[2] : 86400;
        if ($this->broadcast->isRunning()) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('bc_other_running', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setState('bc_seg_msg', ['type' => $type, 'sec' => $sec]);
        $title = $this->listTitle($type, $lang);
        $this->api->sendText(Lang::t('stats_seg_ask', $lang, ['TITLE' => $title]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function segmentBroadcastSend(Context $ctx): void
    {
        $lang = $ctx->lang();
        $st = $ctx->stateData();
        $type = (string)($st['type'] ?? 'active');
        $sec = (int)($st['sec'] ?? 86400);
        if ($this->broadcast->isRunning()) {
            $this->panel->home($ctx);
            $this->api->sendText(Lang::t('bc_other_running', $lang), null, null, $ctx->chatId());
            return;
        }
        $ids = $this->statsService->userListIds($type, $sec, 5000);
        $this->panel->home($ctx);
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        if ($ids === []) {
            $this->api->sendText(Lang::t('stats_seg_empty', $lang), $kb, null, $ctx->chatId());
            return;
        }
        $meta = $this->broadcast->enqueueToUserIds('copy', [['from_chat' => $ctx->fromId(), 'message_id' => $ctx->messageId()]], $ids);
        $this->api->sendText(BroadcastView::broadcastQueued($meta['total'], $meta['minutes'], $meta['batch'], $lang), $kb, null, $ctx->chatId());
    }

    public function userExport(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = explode('|', $ctx->data(), 3);
        $rawType = $parts[1] ?? 'active';
        $type = in_array($rawType, ['active', 'inactive', 'banned', 'blocked', 'left', 'top_dl', 'top_up'], true)
            ? $rawType
            : 'active';
        $sec = isset($parts[2]) && ctype_digit($parts[2]) ? (int)$parts[2] : 86400;
        $rows = $this->statsService->userList($type, $sec, 5000);
        if ($rows === []) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('stats_export_empty', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId(), Lang::t('stats_export_prep', $lang));
        $path = sys_get_temp_dir() . "/users_{$type}_" . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.txt';
        $title = $this->listTitle($type, $lang);
        $lines = ["# {$title} (count=" . count($rows) . ')'];
        foreach ($rows as $r) {
            $lines[] = implode(' | ', [
                (string)$r['user_id'],
                (string)($r['first_name'] ?? ''),
                (string)($r['username'] ?? ''),
                (string)($r['metric'] ?? ''),
            ]);
        }
        file_put_contents($path, implode("\n", $lines));
        try {
            $this->api->sendDocumentFile($ctx->chatId(), $path, Lang::t('stats_export_cap', $lang, ['TITLE' => $title, 'COUNT' => count($rows)]));
        } finally {
            @unlink($path);
        }
    }

    private function sendWindowReport(int $chatId, int $seconds, int $editMsgId, string $lang): void
    {
        $a = $this->statsService->activitySummary($seconds);
        $label = $this->windowLabel($seconds, $lang);
        $trend = $a['growth_pct'] >= 0 ? "📈 +{$a['growth_pct']}%" : "📉 {$a['growth_pct']}%";
        $text = Lang::t('stats_win_report', $lang, [
            'LABEL'    => $label,
            'NEW'      => $a['new_users'],
            'TREND'    => $trend,
            'ACTIVE'   => $a['active_users'],
            'INACTIVE' => $a['inactive_users'],
            'DL'       => $a['downloads'],
        ]);
        $kb = $this->analyticsKeyboard($seconds, $lang);
        if ($editMsgId > 0) {
            $this->api->editText($editMsgId, $text, $kb, $chatId);
        } else {
            $this->api->sendText($text, $kb, null, $chatId);
        }
    }

    private function analyticsKeyboard(int $sec = 86400, string $lang = 'fa'): string
    {
        return Keyboard::inline([
            [
                ['text' => Lang::t('stats_btn_24h', $lang), 'callback_data' => 'stats_win|86400'],
                ['text' => Lang::t('stats_btn_48h', $lang), 'callback_data' => 'stats_win|172800'],
                ['text' => Lang::t('stats_btn_72h', $lang), 'callback_data' => 'stats_win|259200'],
            ],
            [
                ['text' => Lang::t('stats_btn_7d', $lang), 'callback_data' => 'stats_win|604800'],
                ['text' => Lang::t('stats_btn_30d', $lang), 'callback_data' => 'stats_win|2592000'],
                ['text' => Lang::t('stats_btn_1y', $lang), 'callback_data' => 'stats_win|31536000'],
            ],
            [['text' => Lang::t('stats_btn_custom', $lang), 'callback_data' => 'stats_custom']],
            [
                ['text' => Lang::t('stats_btn_active', $lang), 'callback_data' => "ulist|active|{$sec}"],
                ['text' => Lang::t('stats_btn_inactive', $lang), 'callback_data' => "ulist|inactive|{$sec}"],
                ['text' => Lang::t('stats_btn_banned', $lang), 'callback_data' => "ulist|banned|{$sec}"],
            ],
            [
                ['text' => Lang::t('stats_btn_blocked', $lang), 'callback_data' => "ulist|blocked|{$sec}"],
                ['text' => Lang::t('stats_btn_left', $lang), 'callback_data' => "ulist|left|{$sec}"],
            ],
            [
                ['text' => Lang::t('stats_btn_top_dl', $lang), 'callback_data' => "ulist|top_dl|{$sec}"],
                ['text' => Lang::t('stats_btn_top_up', $lang), 'callback_data' => "ulist|top_up|{$sec}"],
            ],
        ]);
    }

    private function windowLabel(int $seconds, string $lang): string
    {
        return match ($seconds) {
            86400    => Lang::t('stats_win_24h', $lang),
            172800   => Lang::t('stats_win_48h', $lang),
            259200   => Lang::t('stats_win_72h', $lang),
            604800   => Lang::t('stats_win_7d', $lang),
            2592000  => Lang::t('stats_win_30d', $lang),
            31536000 => Lang::t('stats_win_1y', $lang),
            default  => $seconds >= 86400
                ? Lang::t('stats_win_days', $lang, ['N' => round($seconds / 86400, 1)])
                : Lang::t('stats_win_hours', $lang, ['N' => round($seconds / 3600, 1)]),
        };
    }

    private function listTitle(string $type, string $lang): string
    {
        return Lang::t(match ($type) {
            'active'   => 'stats_title_active',
            'inactive' => 'stats_title_inactive',
            'banned'   => 'stats_title_banned',
            'blocked'  => 'stats_title_blocked',
            'left'     => 'stats_title_left',
            'top_dl'   => 'stats_title_top_dl',
            'top_up'   => 'stats_title_top_up',
            default    => 'stats_title_default',
        }, $lang);
    }

    public function health(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->sendText(
            AnalyticsView::healthText($this->statsService->health(), $lang),
            null,
            null,
            $ctx->chatId()
        );
    }

    public function backup(Context $ctx): void
    {
        $res = BackupJob::handle($this->app, $this->jobs, ['id' => 0], ['chat_id' => $ctx->chatId()]);
        if ($res !== JobQueue::RESULT_DONE) {
            $this->api->sendText(Lang::t('backup_failed', $ctx->lang()), null, null, $ctx->chatId());
        }
    }
}
