<?php
declare(strict_types=1);

namespace Uploderbot\Core;

use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Jalali;
use Uploderbot\Shared\TextHelper;

/**
 * بافت اجرای هر آپدیت — شامل آبجکت آپدیت، اطلاعات کاربر و وضعیت مرحله
 */
final class Context
{
    private ?string $dateCache = null;
    private ?string $timeCache = null;

    public string $date {
        get => $this->dateCache ??= ($this->lang() === 'en' ? date('Y-m-d') : Jalali::date('Y/m/d'));
    }

    public string $time {
        get => $this->timeCache ??= ($this->lang() === 'en' ? date('H:i:s') : Jalali::date('H:i:s'));
    }

    /** @param array<string, mixed>|null $user */
    public function __construct(
        public readonly Update $update,
        public ?array $user,
        public readonly bool $isAdmin,
        public readonly bool $isOwner,
        ?string $date,
        ?string $time,
        private readonly Settings $settings,
        private readonly UserRepository $users,
        private string $botUsername = '',
        private readonly ?TelegramAPI $api = null,
    ) {
        $this->dateCache = ($date !== null && $date !== '') ? $date : null;
        $this->timeCache = ($time !== null && $time !== '') ? $time : null;
    }

    public function chatId(): int    { return $this->update->chatId(); }
    public function fromId(): int    { return $this->update->fromId(); }
    public function messageId(): int { return $this->update->messageId(); }
    public function text(): string   { return $this->update->text(); }
    public function message(): ?object { return $this->update->message(); }
    public function isCallback(): bool { return $this->update->isCallback(); }
    public function callbackId(): string { return $this->update->callbackId(); }
    public function data(): string { return $this->update->callbackData(); }

    /** @return list<string> */
    public function cbParts(int $limit = 4, string $separator = '|'): array
    {
        return explode($separator, $this->data(), max(2, $limit));
    }

    public function cbSuffix(string $prefix): string
    {
        $data = $this->data();
        return str_starts_with($data, $prefix) ? substr($data, strlen($prefix)) : '';
    }

    public function firstName(): string
    {
        return (string)($this->update->firstName() ?? '');
    }

    public function isActionable(): bool
    {
        return $this->update->isMessage() || $this->update->isCallback();
    }

    public function userExists(): bool
    {
        return $this->user !== null;
    }

    /** زبان کاربر از ردیف واکشی‌شده (بدون کوئری اضافه به DB) */
    public function lang(): string
    {
        return (($this->user['lang'] ?? 'fa') === 'en') ? 'en' : 'fa';
    }

    /** به‌روزرسانی زبان جاری در حافظه کانتکست (پس از تغییر زبان کاربر) */
    public function setLang(string $lang): void
    {
        $norm = $lang === 'en' ? 'en' : 'fa';
        if ($this->user !== null) {
            $this->user['lang'] = $norm;
        }
        $this->dateCache = null;
        $this->timeCache = null;
    }

    /** وضعیت اشتراک VIP از ردیف واکشی‌شده (بدون کوئری اضافه به DB) */
    public function isVip(): bool
    {
        return $this->user !== null && (int)($this->user['vip_until'] ?? 0) > time();
    }

    // ---------- step / save کاربر ----------

    public function step(): string
    {
        return (string)($this->user['step'] ?? '');
    }

    public function save(): string
    {
        return (string)($this->user['save'] ?? '');
    }

    /** @return array<string, mixed> داده‌های JSON ساخت‌یافته مرحله فعلی */
    public function stateData(): array
    {
        return UserState::decode($this->save());
    }

    /** تنظیم step و payload ساختاریافته (آرایه به‌صورت JSON ذخیره می‌شود) */
    public function setState(?string $step, array|string|null $payload = null): void
    {
        $encoded = is_array($payload) ? UserState::encode($payload) : $payload;
        $this->setStep($step, $encoded);
    }

    public function setStep(?string $step, ?string $save = null): void
    {
        $uid = $this->fromId();
        if ($uid <= 0) {
            return;
        }
        if ($save === null) {
            $this->users->setStep($uid, $step);
        } else {
            $this->users->setStepSave($uid, $step, $save);
        }
        if ($this->user !== null) {
            $this->user['step'] = $step;
            if ($save !== null) {
                $this->user['save'] = $save;
            }
        }
    }

    public function clearStep(): void
    {
        $uid = $this->fromId();
        if ($uid <= 0) {
            return;
        }
        // جلوگیری از نوشتن بی‌مورد روی DB وقتی کاربر از قبل هیچ step/save فعالی ندارد
        if ($this->user !== null && ($this->user['step'] ?? null) === null && ($this->user['save'] ?? null) === null) {
            return;
        }
        $this->users->clearStep($uid);
        if ($this->user !== null) {
            $this->user['step'] = null;
            $this->user['save'] = null;
        }
    }

    public function setSave(string $save): void
    {
        $uid = $this->fromId();
        if ($uid <= 0) {
            return;
        }
        $this->users->setSave($uid, $save);
        if ($this->user !== null) {
            $this->user['save'] = $save;
        }
    }

    /** @param array<string, mixed> $payload */
    public function setStatePayload(array $payload): void
    {
        $this->setSave(UserState::encode($payload));
    }

    public function fill(string $text): string
    {
        if ($this->botUsername === '' && $this->api !== null && str_contains($text, '{BOTUSER}')) {
            $this->botUsername = $this->api->botUsername();
        }
        $date = str_contains($text, '{DATE}') ? $this->date : '';
        $time = str_contains($text, '{TIME}') ? $this->time : '';
        return TextHelper::fillPlaceholders(
            $text,
            $this->fromId(),
            $this->firstName(),
            $date,
            $time,
            $this->botUsername
        );
    }
}
