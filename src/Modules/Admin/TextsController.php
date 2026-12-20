<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\App;
use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Shared\Lang;

/**
 * مدیریت متن‌ها (دوزبانه کامل FA + EN)
 */
final class TextsController
{
    public function __construct(
        private readonly App $app,
        private readonly Settings $settings,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
    ) {}

    public function menu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->sendText(Lang::t('select_section_short', $lang), PanelView::textsMenu($lang), null, $ctx->chatId());
    }

    public function ask(Context $ctx, string $buttonText): void
    {
        $key = $this->findFieldByButton($buttonText);
        if ($key === null) {
            return;
        }
        $lang = $ctx->lang();
        $entry = $this->app->schema()[$key];
        $ctx->setStep('text|' . $key);
        $hint = !empty($entry['hint_key'])
            ? Lang::t((string)$entry['hint_key'], $lang)
            : (string)($entry['hint'] ?? '');
        $this->api->sendText(Lang::t('text_ask', $lang, ['HINT' => $hint]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function save(Context $ctx): void
    {
        if ($ctx->text() === '') {
            return;
        }
        $field = explode('|', $ctx->step())[1] ?? '';
        $schema = $this->app->schema();
        if (($schema[$field]['type'] ?? '') !== 'text') {
            return;
        }
        $lang = $ctx->lang();
        $this->settings->set([$field => $ctx->text()]);
        $this->panel->notifySettingChanged($field, $ctx->text());
        $ctx->clearStep();
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('text_saved', $lang), $kb, null, $ctx->chatId());
    }

    /**
     * @param array<string, mixed> $schema
     * @return array<int, string>
     */
    public static function textButtons(array $schema): array
    {
        $buttons = [];
        foreach ($schema as $entry) {
            if (($entry['type'] ?? '') !== 'text') {
                continue;
            }
            if (!empty($entry['button'])) {
                $buttons[] = (string)$entry['button'];
            }
            if (!empty($entry['button_key'])) {
                array_push($buttons, ...Lang::all((string)$entry['button_key']));
            }
        }
        return array_values(array_unique($buttons));
    }

    private function findFieldByButton(string $buttonText): ?string
    {
        foreach ($this->app->schema() as $key => $entry) {
            if (($entry['type'] ?? '') !== 'text') {
                continue;
            }
            if (($entry['button'] ?? '') === $buttonText) {
                return (string)$key;
            }
            if (!empty($entry['button_key']) && Lang::matches($buttonText, (string)$entry['button_key'])) {
                return (string)$key;
            }
        }
        return null;
    }
}
