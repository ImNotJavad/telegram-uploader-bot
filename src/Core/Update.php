<?php
declare(strict_types=1);

namespace Uploderbot\Core;

use Uploderbot\Shared\Enums\UpdateType;

/**
 * DTO تغییرناپذیر آپدیت تلگرام
 */
final readonly class Update
{
    public function __construct(
        private ?object $raw,
    ) {}

    public function raw(): ?object
    {
        return $this->raw;
    }

    public function isEmpty(): bool
    {
        return $this->raw === null || (array)$this->raw === [];
    }

    public function typeEnum(): UpdateType
    {
        if (isset($this->raw->message)) {
            return UpdateType::Message;
        }
        if (isset($this->raw->edited_message)) {
            return UpdateType::EditedMessage;
        }
        if (isset($this->raw->callback_query)) {
            return UpdateType::CallbackQuery;
        }
        if (isset($this->raw->inline_query)) {
            return UpdateType::InlineQuery;
        }
        if (isset($this->raw->chat_member)) {
            return UpdateType::ChatMember;
        }
        if (isset($this->raw->my_chat_member)) {
            return UpdateType::MyChatMember;
        }
        return UpdateType::Other;
    }

    public function type(): string
    {
        return $this->typeEnum()->value;
    }

    /** پیام (message یا edited_message) */
    public function message(): ?object
    {
        return $this->raw->message ?? ($this->raw->edited_message ?? null);
    }

    public function callbackQuery(): ?object
    {
        return $this->raw->callback_query ?? null;
    }

    public function inlineQuery(): ?object
    {
        return $this->raw->inline_query ?? null;
    }

    public function chatMemberUpdate(): ?object
    {
        return $this->raw->chat_member ?? null;
    }

    public function isCallback(): bool
    {
        return $this->typeEnum() === UpdateType::CallbackQuery;
    }

    public function isInlineQuery(): bool
    {
        return $this->typeEnum() === UpdateType::InlineQuery;
    }

    public function isMessage(): bool
    {
        return match ($this->typeEnum()) {
            UpdateType::Message, UpdateType::EditedMessage => true,
            default => false,
        };
    }

    public function text(): string
    {
        return trim((string)($this->message()->text ?? ''));
    }

    public function chatId(): int
    {
        if ($this->isCallback()) {
            return (int)($this->raw->callback_query->message->chat->id ?? 0);
        }
        return (int)($this->message()->chat->id ?? 0);
    }

    public function chatType(): string
    {
        if ($this->isCallback()) {
            return (string)($this->raw->callback_query->message->chat->type ?? '');
        }
        return (string)($this->message()->chat->type ?? '');
    }

    public function fromId(): int
    {
        return match ($this->typeEnum()) {
            UpdateType::CallbackQuery => (int)($this->raw->callback_query->from->id ?? 0),
            UpdateType::InlineQuery   => (int)($this->raw->inline_query->from->id ?? 0),
            default                   => (int)($this->message()->from->id ?? 0),
        };
    }

    public function messageId(): int
    {
        if ($this->isCallback()) {
            return (int)($this->raw->callback_query->message->message_id ?? 0);
        }
        return (int)($this->message()->message_id ?? 0);
    }

    public function firstName(): ?string
    {
        $from = match ($this->typeEnum()) {
            UpdateType::CallbackQuery => $this->raw->callback_query->from ?? null,
            UpdateType::InlineQuery   => $this->raw->inline_query->from ?? null,
            default                   => $this->message()->from ?? null,
        };
        return $from->first_name ?? null;
    }

    public function username(): ?string
    {
        $from = match ($this->typeEnum()) {
            UpdateType::CallbackQuery => $this->raw->callback_query->from ?? null,
            UpdateType::InlineQuery   => $this->raw->inline_query->from ?? null,
            default                   => $this->message()->from ?? null,
        };
        $u = $from->username ?? null;
        return is_string($u) && $u !== '' ? $u : null;
    }

    public function callbackId(): string
    {
        return (string)($this->raw->callback_query->id ?? '');
    }

    public function callbackData(): string
    {
        return (string)($this->raw->callback_query->data ?? '');
    }

    public function inlineQueryId(): string
    {
        return (string)($this->raw->inline_query->id ?? '');
    }

    public function inlineQueryText(): string
    {
        return trim((string)($this->raw->inline_query->query ?? ''));
    }

    public function inlineQueryOffset(): string
    {
        return trim((string)($this->raw->inline_query->offset ?? ''));
    }
}
