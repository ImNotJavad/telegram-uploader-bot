<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\App;
use Uploderbot\Core\Cache;
use Uploderbot\Core\Context;
use Uploderbot\Core\Router;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Shared\Enums\Audience;
use Uploderbot\Shared\Lang;

/**
 * هندلرهای generic تنظیمات بر اساس settings-schema (دوزبانه کامل FA + EN)
 */
final class SettingsSchemaController
{
    public function __construct(
        private readonly App $app,
        private readonly Settings $settings,
        private readonly Cache $cache,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
    ) {}

    /** @param array<string, array<string, mixed>> $entries */
    public function registerSchemaRoutes(Router $router, array $entries, bool $includeText = false): void
    {
        foreach ($entries as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $type = (string)($entry['type'] ?? '');
            $keyStr = (string)$key;
            $opts = ['audience' => Audience::Admin];
            if (!empty($entry['ownerOnly'])) {
                $opts['ownerOnly'] = true;
            } elseif (!empty($entry['perm'])) {
                $opts['perm'] = (string)$entry['perm'];
            } elseif ($type !== 'text') {
                $opts['perm'] = in_array($keyStr, ['seen_active', 'seen_time'], true) ? 'locks' : 'settings';
            }
            if (!empty($entry['denyMessage'])) {
                $opts['denyMessage'] = (string)$entry['denyMessage'];
            }

            switch ($type) {
                case 'toggle':
                    if (!empty($entry['toggle_cb'])) {
                        $router->callback((string)$entry['toggle_cb'], static function (App $a, Context $c) use ($keyStr): void {
                            /** @var self $ctrl */
                            $ctrl = $a->make(self::class);
                            $ctrl->toggleCb($c, $keyStr);
                        }, $opts);
                    }
                    $toggleLabels = [];
                    if (!empty($entry['toggle_text'])) {
                        $toggleLabels[] = (string)$entry['toggle_text'];
                    }
                    if (!empty($entry['toggle_text_key'])) {
                        array_push($toggleLabels, ...Lang::all((string)$entry['toggle_text_key']));
                    }
                    if ($toggleLabels !== []) {
                        $router->texts($toggleLabels, static function (App $a, Context $c) use ($keyStr): void {
                            /** @var self $ctrl */
                            $ctrl = $a->make(self::class);
                            $ctrl->toggleText($c, $keyStr);
                        }, $opts);
                    }
                    break;

                case 'number':
                    if (!empty($entry['inc_cb'])) {
                        $router->callback((string)$entry['inc_cb'], static function (App $a, Context $c) use ($keyStr): void {
                            /** @var self $ctrl */
                            $ctrl = $a->make(self::class);
                            $ctrl->numberCb($c, $keyStr, true);
                        }, $opts);
                    }
                    if (!empty($entry['dec_cb'])) {
                        $router->callback((string)$entry['dec_cb'], static function (App $a, Context $c) use ($keyStr): void {
                            /** @var self $ctrl */
                            $ctrl = $a->make(self::class);
                            $ctrl->numberCb($c, $keyStr, false);
                        }, $opts);
                    }
                    break;

                case 'enum':
                    if (!empty($entry['cycle_cb'])) {
                        $router->callback((string)$entry['cycle_cb'], static function (App $a, Context $c) use ($keyStr): void {
                            /** @var self $ctrl */
                            $ctrl = $a->make(self::class);
                            $ctrl->enumCb($c, $keyStr);
                        }, $opts);
                    }
                    break;

                case 'text':
                    if ($includeText && (!empty($entry['button']) || !empty($entry['button_key']))) {
                        $btns = [];
                        if (!empty($entry['button'])) {
                            $btns[] = (string)$entry['button'];
                        }
                        if (!empty($entry['button_key'])) {
                            array_push($btns, ...Lang::all((string)$entry['button_key']));
                        }
                        foreach (array_unique($btns) as $btn) {
                            $router->text($btn, static function (App $a, Context $c) use ($btn): void {
                                /** @var TextsController $texts */
                                $texts = $a->make(TextsController::class);
                                $texts->ask($c, $btn);
                            }, $opts);
                        }
                    }
                    break;
            }
        }
    }

    public function toggleCb(Context $ctx, string $key): void
    {
        $entry = $this->app->schema()[$key] ?? null;
        if ($entry === null || ($entry['type'] ?? '') !== 'toggle') {
            return;
        }
        $lang = $ctx->lang();

        $require = (string)($entry['require'] ?? '');
        if ($require !== '' && (string)$this->settings->get($require, '') === '') {
            $reqMsg = !empty($entry['require_msg_key'])
                ? Lang::t((string)$entry['require_msg_key'], $lang)
                : (string)($entry['require_msg'] ?? Lang::t('schema_require_default', $lang));
            $this->api->answerCallback($ctx->callbackId(), $reqMsg, true);
            return;
        }

        $next = $this->settings->flag($key) ? 'off' : 'on';
        $this->settings->set([$key => $next]);
        if ($key === 'shortlink') {
            $this->cache->deleteByPrefix('top_msg:');
        }
        $this->panel->notifySettingChanged($key, $next);

        $msgKey = $next === 'on' ? (string)($entry['on_msg_key'] ?? '') : (string)($entry['off_msg_key'] ?? '');
        $msg = $msgKey !== ''
            ? Lang::t($msgKey, $lang)
            : ($next === 'on' ? (string)($entry['on_msg'] ?? Lang::t('schema_top_on', $lang)) : (string)($entry['off_msg'] ?? Lang::t('schema_top_off', $lang)));
        $this->api->answerCallback($ctx->callbackId(), $msg, true);
        $this->rerender($ctx, $entry);
    }

    public function toggleText(Context $ctx, string $key): void
    {
        $entry = $this->app->schema()[$key] ?? null;
        if ($entry === null) {
            return;
        }
        $lang = $ctx->lang();
        $next = $this->settings->flag($key) ? 'off' : 'on';
        $this->settings->set([$key => $next]);
        if ($key === 'shortlink') {
            $this->cache->deleteByPrefix('top_msg:');
        }
        $this->panel->notifySettingChanged($key, $next);
        $msgKey = $next === 'on' ? (string)($entry['on_msg_key'] ?? '') : (string)($entry['off_msg_key'] ?? '');
        $msg = $msgKey !== ''
            ? Lang::t($msgKey, $lang)
            : ($next === 'on' ? (string)($entry['on_msg'] ?? Lang::t('schema_top_on', $lang)) : (string)($entry['off_msg'] ?? Lang::t('schema_top_off', $lang)));
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText($msg, $kb, null, $ctx->chatId());
    }

    public function numberCb(Context $ctx, string $key, bool $increase): void
    {
        $entry = $this->app->schema()[$key] ?? null;
        if ($entry === null || ($entry['type'] ?? '') !== 'number') {
            return;
        }
        $lang = $ctx->lang();
        $step = max(1, (int)($entry['step'] ?? 1));
        $min = (int)($entry['min'] ?? 1);
        $value = $this->settings->int($key, $min) + ($increase ? $step : -$step);
        if ($value < $min) {
            $minMsg = !empty($entry['min_msg_key'])
                ? Lang::t((string)$entry['min_msg_key'], $lang)
                : (string)($entry['min_msg'] ?? Lang::t('schema_min_default', $lang));
            $this->api->answerCallback($ctx->callbackId(), $minMsg, true);
            return;
        }
        $this->settings->set([$key => $value]);
        if ($key === 'top_limit') {
            $this->cache->deleteByPrefix('top_msg:');
        }
        $this->panel->notifySettingChanged($key, $value);
        $this->api->answerCallback($ctx->callbackId());
        $this->rerender($ctx, $entry);
    }

    public function enumCb(Context $ctx, string $key): void
    {
        $entry = $this->app->schema()[$key] ?? null;
        if ($entry === null || ($entry['type'] ?? '') !== 'enum') {
            return;
        }
        $lang = $ctx->lang();
        $values = (array)($entry['values'] ?? []);
        $labels = (array)($entry['labels'] ?? []);
        $labelKeys = (array)($entry['label_keys'] ?? []);
        $current = (string)$this->settings->get($key, $values[0] ?? 'off');
        $index = array_search($current, $values, true);
        $next = $values[($index === false ? 0 : $index + 1) % max(1, count($values))] ?? $current;
        $this->settings->set([$key => $next]);
        $this->panel->notifySettingChanged($key, $next);

        $label = !empty($labelKeys[$next])
            ? Lang::t((string)$labelKeys[$next], $lang)
            : (string)($labels[$next] ?? $next);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('schema_new_mode', $lang, ['LABEL' => $label]), true);
        $this->rerender($ctx, $entry);
    }

    public function botOn(Context $ctx): void
    {
        $lang = $ctx->lang();
        if ($this->settings->get('status', 'on') === 'on') {
            $this->api->sendText(Lang::t('bot_already_on', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->settings->set(['status' => 'on']);
        $this->panel->notifySettingChanged('status', 'on');
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('bot_turned_on', $lang), $kb, null, $ctx->chatId());
    }

    public function botOff(Context $ctx): void
    {
        $lang = $ctx->lang();
        if ($this->settings->get('status', 'on') === 'off') {
            $this->api->sendText(Lang::t('bot_already_off', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->settings->set(['status' => 'off']);
        $this->panel->notifySettingChanged('status', 'off');
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('bot_turned_off', $lang), $kb, null, $ctx->chatId());
    }

    /** @param array<string, mixed> $entry */
    private function rerender(Context $ctx, array $entry): void
    {
        $kbName = (string)($entry['kb'] ?? '');
        if ($kbName === '') {
            return;
        }
        $lang = $ctx->lang();
        $kb = match ($kbName) {
            'delTimer' => PanelView::delTimer($this->settings, $lang),
            'spam'     => PanelView::spam($this->settings, $lang),
            'top'      => PanelView::top($this->settings, $lang),
            'seen'     => PanelView::seen($this->settings, $lang),
            'contact'  => PanelView::contact($this->settings->flag('contact_active'), $lang),
            'like'     => PanelView::like($this->settings->flag('like_active'), $lang),
            'ads'      => PanelView::adsPositionInline((string)$this->settings->get('ad_position', 'after'), $lang),
            'inline'   => PanelView::inlineToggleKb($this->settings->flag('inline_active'), $lang),
            default    => null,
        };
        if ($kb === null) {
            return;
        }
        if (!empty($entry['edit_markup'])) {
            $this->api->editReplyMarkup($ctx->messageId(), $kb, $ctx->chatId());
        } else {
            $this->api->editText($ctx->messageId(), PanelView::schemaMenuText($kbName, $lang), $kb, $ctx->chatId());
        }
    }
}
