<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Logger;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Shared\Lang;

/**
 * سرویس گروه لاگ — ارسال غیرمسدودکننده رخدادهای مهم به گروه لاگ ادمین‌ها
 */
final class LogGroupService
{
    public function __construct(
        private readonly Settings $settings,
        private readonly TelegramAPI $api,
        private readonly ?Logger $logger = null,
    ) {}

    public function logGroupId(): string
    {
        return trim((string)$this->settings->get('log_group', ''));
    }

    public function storageChannelId(): string
    {
        return trim((string)$this->settings->get('storage_channel', ''));
    }

    public function send(string $html, ?string $lang = null): void
    {
        $group = $this->logGroupId();
        if ($group === '') {
            return;
        }
        try {
            if ($lang !== null) {
                $this->api->withLang($lang, fn () => $this->api->sendText($html, null, null, $group));
            } else {
                $this->api->sendText($html, null, null, $group);
            }
        } catch (\Throwable $e) {
            $this->logger?->warnThrottled('log_group_send', 'log_group: ارسال پیام به گروه لاگ ناموفق بود: ' . $e->getMessage(), 60);
        }
    }

    public function logUpload(int $adminId, string $code, string $type, int $itemCount = 1, string $lang = 'fa'): void
    {
        $this->send(Lang::t('log_upload', $lang, [
            'UID'   => $adminId,
            'CODE'  => $code,
            'TYPE'  => $type,
            'COUNT' => $itemCount,
        ]), $lang);
    }

    public function logDelete(int $adminId, string $code, string $lang = 'fa'): void
    {
        $tgt = $code === '*' ? Lang::t('log_delete_all', $lang) : "<code>{$code}</code>";
        $this->send(Lang::t('log_delete', $lang, ['UID' => $adminId, 'TARGET' => $tgt]), $lang);
    }

    public function logBan(int $adminId, int $targetId, bool $banned, string $lang = 'fa'): void
    {
        $this->send(Lang::t($banned ? 'log_ban' : 'log_unban', $lang, ['UID' => $adminId, 'TARGET' => $targetId]), $lang);
    }

    public function logTicket(int $ticketId, int $userId, string $categoryLabel, string $preview = '', string $lang = 'fa'): void
    {
        $safe = htmlspecialchars(mb_substr($preview, 0, 120), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $body = $safe !== '' ? "\n💬 {$safe}" : '';
        $this->send(Lang::t('log_ticket', $lang, [
            'ID'   => $ticketId,
            'CAT'  => $categoryLabel,
            'UID'  => $userId,
            'BODY' => $body,
        ]), $lang);
    }
}
