<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Context;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * کنترلر دسترسی ساب‌ادمین‌ها (RBAC) و گزارش ممیزی فعالیت‌ها (دوزبانه FA + EN)
 */
final class RbacController
{
    private const array RBAC_PERM_KEYS = [
        'media'     => 'rbac_perm_media',
        'locks'     => 'rbac_perm_locks',
        'settings'  => 'rbac_perm_settings',
        'channel'   => 'rbac_perm_channel',
        'broadcast' => 'rbac_perm_broadcast',
        'stats'     => 'rbac_perm_stats',
    ];

    public function __construct(
        private readonly TelegramAPI $api,
        private readonly FeatureService $features,
        private readonly AdminRepository $admins,
    ) {}

    public function auditLogMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $logs = $this->features->recentAuditLogs(15);
        $text = Lang::t('audit_header', $lang);
        if ($logs === []) {
            $text .= Lang::t('audit_empty', $lang);
        } else {
            foreach ($logs as $log) {
                $aid = (int)$log['admin_id'];
                $act = htmlspecialchars((string)$log['action'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $tgt = htmlspecialchars((string)($log['target'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $dt = date('m-d H:i', (int)$log['created_at']);
                $text .= "• [{$dt}] <code>{$aid}</code> → <b>{$act}</b>" . ($tgt !== '' ? " ({$tgt})" : '') . "\n";
            }
        }
        $this->api->sendText($text, null, null, $ctx->chatId(), 'HTML');
    }

    public function rbacMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ids = $this->admins->allOrdered();
        if ($ids === []) {
            $this->api->sendText(Lang::t('rbac_empty', $lang), null, null, $ctx->chatId());
            return;
        }
        $rows = array_map(
            static fn (int $uid): array => [['text' => Lang::t('rbac_admin_btn', $lang, ['UID' => $uid]), 'callback_data' => "rbac_sel|{$uid}"]],
            $ids
        );
        $this->api->sendText(Lang::t('rbac_pick', $lang), Keyboard::inline($rows), null, $ctx->chatId());
    }

    public function rbacSelect(Context $ctx): void
    {
        $uid = (int)substr($ctx->data(), 9);
        $this->api->answerCallback($ctx->callbackId());
        if ($uid > 0) {
            $this->sendRbacKeyboard($ctx->chatId(), $uid, $ctx->messageId(), $ctx->lang());
        }
    }

    public function rbacToggle(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = explode('|', substr($ctx->data(), 9), 2);
        $uid = (int)($parts[0] ?? 0);
        $perm = $parts[1] ?? '';
        if ($uid <= 0 || !isset(self::RBAC_PERM_KEYS[$perm])) {
            $this->api->answerCallback($ctx->callbackId());
            return;
        }
        $current = $this->features->hasPermission($uid, $perm, false);
        $perms = $this->features->getEffectivePermissions($uid, array_keys(self::RBAC_PERM_KEYS));
        $perms = $current
            ? array_values(array_diff($perms, [$perm]))
            : array_unique(array_merge($perms, [$perm]));
        $this->features->setPermissions($uid, $perms);
        $this->features->logAdmin($ctx->fromId(), 'rbac_toggle', "{$uid}:{$perm}=" . (!$current ? '1' : '0'));
        $this->api->answerCallback($ctx->callbackId(), Lang::t('ok_updated', $lang));
        $this->sendRbacKeyboard($ctx->chatId(), $uid, $ctx->messageId(), $lang);
    }

    private function sendRbacKeyboard(int $chatId, int $uid, int $messageId, string $lang): void
    {
        $rows = [];
        foreach (self::RBAC_PERM_KEYS as $key => $langKey) {
            $icon = $this->features->hasPermission($uid, $key, false) ? '✅' : '❌';
            $label = Lang::t($langKey, $lang);
            $rows[] = [['text' => "{$icon} {$label}", 'callback_data' => "rbac_tog|{$uid}|{$key}"]];
        }
        $this->api->editText($messageId, Lang::t('rbac_perms_for', $lang, ['UID' => $uid]), Keyboard::inline($rows), $chatId);
    }
}
