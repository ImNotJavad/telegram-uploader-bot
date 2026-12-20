<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Locks;

use Uploderbot\Core\App;
use Uploderbot\Core\Cache;
use Uploderbot\Core\Context;
use Uploderbot\Core\PluginManager;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Core\UserState;
use Uploderbot\Modules\Locks\LockRuleRepository;
use Uploderbot\Shared\Channel;
use Uploderbot\Shared\Lang;

/**
 * سرویس مدیریت قفل عضویت اجباری (دائمی، زمانی، هدف ممبر) و قفل سین پست
 */
final class LockService
{
    public function __construct(
        private readonly App $app,
        private readonly TelegramAPI $api,
        private readonly Settings $settings,
        private readonly Cache $cache,
        private readonly LockRuleRepository $lockRules,
        private readonly PluginManager $plugins,
    ) {}

    public function joinOk(int $userId): bool
    {
        return Channel::joinOk($this->api, $this->settings, $userId, $this->cache);
    }

    public function joinKeyboard(?string $cbData = null, string $lang = 'fa'): string
    {
        return Channel::joinKeyboard($this->api, $this->settings, $cbData, $lang);
    }

    public function seenEnabled(): bool
    {
        return $this->settings->flag('seen_active')
            && (string)$this->settings->get('seen_channel', '') !== '';
    }

    public function seenState(Context $ctx): string
    {
        if ($ctx->step() !== 'seenwait' || $ctx->save() === '') {
            return 'none';
        }
        $parsed = UserState::parseSeenWait($ctx->save());
        return time() >= $parsed['until'] ? 'done' : 'waiting';
    }

    public function seenCode(Context $ctx): string
    {
        return UserState::parseSeenWait($ctx->save())['code'];
    }

    public function startSeenWait(Context $ctx, string $code): void
    {
        $waitUntil = time() + max(10, $this->settings->int('seen_time', 60));
        $ctx->setState('seenwait', ['code' => $code, 'until' => $waitUntil]);
    }

    public function seenChannelLink(): string
    {
        return Channel::seenChannelLink($this->api, $this->settings);
    }

    /** @return array<int, string> */
    public function lockedChannels(): array
    {
        return Channel::lockedChannels($this->settings);
    }

    public function addPermanentChannel(string $channel): void
    {
        $existing = $this->lockedChannels();
        if (!in_array($channel, $existing, true)) {
            $existing[] = $channel;
            $new = implode('|', $existing);
            $this->settings->set(['channels' => $new]);
            $this->plugins->fire('settings.updated', ['app' => $this->app, 'key' => 'channels', 'value' => $new]);
        }
    }

    public function addTimedChannel(string $channel, int $hours): void
    {
        $this->addPermanentChannel($channel);
        $this->lockRules->addTimed($channel, time() + max(1, $hours) * 3600);
    }

    public function addMemberGoalChannel(string $channel, int $targetCount): int
    {
        $startCount = $this->api->getChatMemberCount($channel);
        $this->addPermanentChannel($channel);
        $this->lockRules->addMemberGoal($channel, $targetCount, $startCount);
        return $startCount;
    }

    public function removeChannel(string $channel): void
    {
        $channels = array_values(array_filter(
            $this->lockedChannels(),
            static fn (string $c): bool => $c !== $channel
        ));
        $this->settings->set(['channels' => $channels !== [] ? implode('|', $channels) : null]);
        $this->lockRules->removeByChannel($channel);
        $this->plugins->fire('settings.updated', ['app' => $this->app, 'key' => 'channels', 'value' => $channels]);
    }

    /** @return array<int, array<string, mixed>> */
    public function rules(): array
    {
        return $this->lockRules->all();
    }

    /** بررسی و پاک‌سازی قفل‌های موقت منقضی‌شده یا تکمیل‌شده */
    public function processExpiredLocks(): int
    {
        $rules = $this->lockRules->all();
        if ($rules === []) {
            return 0;
        }
        $removed = 0;
        $now = time();
        foreach ($rules as $rule) {
            $channel = (string)$rule['channel'];
            $kind = (string)$rule['kind'];
            $expired = false;
            $reasonKey = '';
            $reasonVars = [];

            if ($kind === LockRuleRepository::KIND_TIME && (int)$rule['expires_at'] > 0 && $now >= (int)$rule['expires_at']) {
                $expired = true;
                $reasonKey = 'lock_expired_time';
            } elseif ($kind === LockRuleRepository::KIND_MEMBER && (int)$rule['target_count'] > 0) {
                $currentCount = $this->api->getChatMemberCount($channel);
                $gained = $currentCount - (int)$rule['start_joins'];
                if ($currentCount > 0 && $gained >= (int)$rule['target_count']) {
                    $expired = true;
                    $reasonKey = 'lock_expired_member';
                    $reasonVars = ['N' => (int)$rule['target_count']];
                }
            }

            if ($expired) {
                $this->removeChannel($channel);
                $safeCh = htmlspecialchars($channel, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $this->app->notifyAdminsLocalized(static fn (string $lang): array => [
                    'text' => Lang::t('lock_expired_notify', $lang, [
                        'CH'     => $safeCh,
                        'REASON' => Lang::t($reasonKey, $lang, $reasonVars),
                    ]),
                ]);
                $removed++;
            }
        }
        return $removed;
    }
}
