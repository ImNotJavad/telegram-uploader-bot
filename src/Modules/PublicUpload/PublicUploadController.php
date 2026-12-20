<?php
declare(strict_types=1);

namespace Uploderbot\Modules\PublicUpload;

use Uploderbot\Core\Auth;
use Uploderbot\Core\Cache;
use Uploderbot\Core\Config;
use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\LogGroupService;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Modules\Upload\UploadService;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Bidi;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\Link;
use Uploderbot\Shared\MediaDetect;
use Uploderbot\Shared\TextHelper;

/**
 * کنترلر آپلود عمومی کاربران با سهمیه روزانه (دوزبانه FA + EN)
 */
final class PublicUploadController
{
    public function __construct(
        private readonly MediaRepository $media,
        private readonly UserRepository $users,
        private readonly Settings $settings,
        private readonly Cache $cache,
        private readonly Config $config,
        private readonly Auth $auth,
        private readonly TelegramAPI $api,
        private readonly UploadService $upload,
        private readonly LogGroupService $logGroup,
    ) {}

    public function start(Context $ctx): void
    {
        $lang = $ctx->lang();
        if (!$this->settings->flag('public_upload')) {
            $this->api->sendText(Lang::t('pub_disabled', $lang), null, null, $ctx->chatId());
            return;
        }
        $isVip = $ctx->isVip();
        $quota = $isVip
            ? $this->settings->int('vip_quota', 50)
            : $this->settings->int('daily_quota', 5);
        $todayStart = strtotime('today') ?: (time() - 86400);
        $used = $this->media->countTodayByUploader($ctx->fromId(), $todayStart);

        if ($quota > 0 && $used >= $quota) {
            $this->api->sendText(
                Lang::t('pub_quota_full', $lang, ['USED' => $used, 'QUOTA' => $quota]),
                null,
                null,
                $ctx->chatId()
            );
            return;
        }

        $ctx->setStep('pub_uplode');
        $remText = $quota > 0
            ? Lang::t('pub_quota_rem', $lang, ['REM' => $quota - $used, 'QUOTA' => $quota])
            : Lang::t('pub_quota_unlimited', $lang);
        $this->api->sendText(
            Lang::t('pub_start_prompt', $lang, ['REM' => $remText]),
            Keyboard::back($lang),
            null,
            $ctx->chatId()
        );
    }

    public function receive(Context $ctx): void
    {
        $lang = $ctx->lang();
        if (!$this->settings->flag('public_upload')) {
            $ctx->clearStep();
            return;
        }
        $media = MediaDetect::detect($ctx->message());
        if ($media === null) {
            $this->api->sendText(Lang::t('pub_invalid_file', $lang), null, null, $ctx->chatId());
            return;
        }
        if ($this->media->byFileId($media['file_id']) !== null) {
            $this->api->sendText(Lang::t('pub_dup_file', $lang), null, null, $ctx->chatId());
            return;
        }

        $isVip = $ctx->isVip();
        $quota = $isVip
            ? $this->settings->int('vip_quota', 50)
            : $this->settings->int('daily_quota', 5);
        $todayStart = strtotime('today') ?: (time() - 86400);
        $used = $this->media->countTodayByUploader($ctx->fromId(), $todayStart);
        if ($quota > 0 && $used >= $quota) {
            $ctx->clearStep();
            $this->api->sendText(
                Lang::t('pub_quota_full', $lang, ['USED' => $used, 'QUOTA' => $quota]),
                null,
                null,
                $ctx->chatId()
            );
            return;
        }

        $code = $this->upload->nextCode();
        $modOn = $this->settings->flag('moderation_active') && !$isVip;
        $status = $modOn ? 'pending' : 'approved';
        $caption = mb_substr(trim((string)($ctx->message()->caption ?? '')), 0, 500);

        $this->media->create([
            'code'           => $code,
            'file_id'        => $media['file_id'],
            'file_unique_id' => $media['file_unique_id'] ?? '',
            'type'           => $media['type'],
            'size'           => TextHelper::humanSize($media['size']),
            'caption'        => $caption !== '' ? $caption : null,
            'created'        => $ctx->date,
            'uploader_id'    => $ctx->fromId(),
            'status'         => $status,
            'created_ts'     => time(),
        ]);
        $ctx->clearStep();

        $link = Link::dlFor($this->api, $this->settings, $this->cache, $this->config, $code, false);
        if ($modOn) {
            $this->api->sendText(
                Lang::t('pub_pending_msg', $lang, ['CODE' => $code, 'LINK' => $link]),
                null,
                null,
                $ctx->chatId()
            );
            $adminIds = $this->auth->configAdminIds();
            if (count($adminIds) === 1) {
                $adminId = $adminIds[0];
                $aLang = $this->users->langOf($adminId);
                $modKb = Keyboard::inline([[
                    ['text' => Lang::t('pub_mod_approve_btn', $aLang), 'callback_data' => "mod_ok|{$code}"],
                    ['text' => Lang::t('pub_mod_reject_btn', $aLang), 'callback_data' => "mod_no|{$code}"],
                ]]);
                $modMsg = Lang::t('pub_mod_req', $aLang, [
                    'CODE' => $code,
                    'UID'  => $ctx->fromId(),
                    'TYPE' => TextHelper::typeLabel($media['type'], $aLang),
                ]);
                $this->api->withLang($aLang, fn () => $this->api->sendMedia($media['type'], $adminId, $media['file_id'], [
                    'caption'      => $modMsg,
                    'parse_mode'   => 'HTML',
                    'reply_markup' => $modKb,
                ]));
            } elseif ($adminIds !== []) {
                $sendMethod = TelegramAPI::sendMethod($media['type']);
                $requests = [];
                foreach ($adminIds as $adminId) {
                    $aLang = $this->users->langOf($adminId);
                    $modKb = Keyboard::inline([[
                        ['text' => Lang::t('pub_mod_approve_btn', $aLang), 'callback_data' => "mod_ok|{$code}"],
                        ['text' => Lang::t('pub_mod_reject_btn', $aLang), 'callback_data' => "mod_no|{$code}"],
                    ]]);
                    $modMsg = Bidi::formatHtml(Lang::t('pub_mod_req', $aLang, [
                        'CODE' => $code,
                        'UID'  => $ctx->fromId(),
                        'TYPE' => TextHelper::typeLabel($media['type'], $aLang),
                    ]), $aLang);
                    $requests[] = [
                        'method' => $sendMethod,
                        'params' => [
                            'chat_id'      => $adminId,
                            $media['type'] => $media['file_id'],
                            'caption'      => $modMsg,
                            'parse_mode'   => 'HTML',
                            'reply_markup' => $modKb,
                        ],
                    ];
                }
                $this->api->callBatch($requests, min(10, count($requests)));
            }
            $logMsg = Lang::t('pub_mod_req', $lang, [
                'CODE' => $code,
                'UID'  => $ctx->fromId(),
                'TYPE' => TextHelper::typeLabel($media['type'], $lang),
            ]);
            $this->logGroup->send($logMsg, $lang);
            return;
        }

        $this->api->sendText(
            Lang::t('pub_uploaded_ok', $lang, ['CODE' => $code, 'LINK' => $link]),
            null,
            null,
            $ctx->chatId()
        );
        $this->logGroup->logUpload($ctx->fromId(), $code, TextHelper::typeLabel($media['type'], $lang), 1, $lang);
    }

    public function myFiles(Context $ctx): void
    {
        $lang = $ctx->lang();
        $rows = $this->media->byUploader($ctx->fromId(), 15);
        if ($rows === []) {
            $this->api->sendText(Lang::t('pub_my_empty', $lang), null, null, $ctx->chatId());
            return;
        }
        $bot = $this->api->botUsername();
        $out = Lang::t('pub_my_header', $lang);
        foreach ($rows as $i => $r) {
            $code = (string)$r['code'];
            $st = ($r['status'] ?? 'approved') === 'approved' ? '✅' : '⏳';
            $out .= ($i + 1) . ") {$st} <code>{$code}</code> — 📥 {$r['downloads']}\n🔗 " . Link::download($bot, $code) . "\n";
        }
        $this->api->sendText($out, null, null, $ctx->chatId());
    }
}
